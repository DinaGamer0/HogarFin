<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

include "conexion.php";

function formatear_importe_csv($importe) {
    return number_format((float) $importe, 2, ",", "");
}

$vista = "mensual";
if (isset($_GET["vista"]) && $_GET["vista"] == "anual") {
    $vista = "anual";
}

if ($vista == "mensual") {
    $fecha_inicio = date("Y-m-01");
    $fecha_fin = date("Y-m-t");
    $periodo = date("m/Y");
    $nombre_archivo = "presupuesto_mensual_" . date("Y-m") . ".csv";
} else {
    $fecha_inicio = date("Y-01-01");
    $fecha_fin = date("Y-12-31");
    $periodo = date("Y");
    $nombre_archivo = "presupuesto_anual_" . date("Y") . ".csv";
}

$resumen = array();
$total_presupuestado = 0;
$total_real = 0;
$total_ingresos = 0;

$consulta = mysqli_query($conexion, "SELECT categorias.id AS categoria_id, categorias.nombre, presupuestos.importe, presupuestos.periodicidad FROM presupuestos INNER JOIN categorias ON presupuestos.categoria_id = categorias.id ORDER BY categorias.nombre");
if (!$consulta) {
    die("No se pudieron cargar los presupuestos.");
}

while ($presupuesto = mysqli_fetch_assoc($consulta)) {
    $categoria_id = $presupuesto["categoria_id"];

    if (!isset($resumen[$categoria_id])) {
        $resumen[$categoria_id] = array(
            "nombre" => $presupuesto["nombre"],
            "previsto" => 0,
            "real" => 0
        );
    }

    if ($vista == "mensual") {
        if ($presupuesto["periodicidad"] == "mensual") {
            $resumen[$categoria_id]["previsto"] += $presupuesto["importe"];
        } elseif ($presupuesto["periodicidad"] == "trimestral") {
            $resumen[$categoria_id]["previsto"] += $presupuesto["importe"] / 3;
        } elseif ($presupuesto["periodicidad"] == "anual") {
            $resumen[$categoria_id]["previsto"] += $presupuesto["importe"] / 12;
        }
    } else {
        if ($presupuesto["periodicidad"] == "mensual") {
            $resumen[$categoria_id]["previsto"] += $presupuesto["importe"] * 12;
        } elseif ($presupuesto["periodicidad"] == "trimestral") {
            $resumen[$categoria_id]["previsto"] += $presupuesto["importe"] * 4;
        } elseif ($presupuesto["periodicidad"] == "anual") {
            $resumen[$categoria_id]["previsto"] += $presupuesto["importe"];
        }
    }
}

$consulta = mysqli_prepare($conexion, "SELECT categorias.id AS categoria_id, categorias.nombre, SUM(movimientos.importe) AS total FROM movimientos INNER JOIN categorias ON movimientos.categoria_id = categorias.id WHERE movimientos.tipo = 'gasto' AND movimientos.estado = 'real' AND movimientos.fecha BETWEEN ? AND ? GROUP BY categorias.id, categorias.nombre ORDER BY categorias.nombre");
if (!$consulta) {
    die("No se pudieron cargar los gastos reales.");
}

mysqli_stmt_bind_param($consulta, "ss", $fecha_inicio, $fecha_fin);
if (!mysqli_stmt_execute($consulta)) {
    die("No se pudieron cargar los gastos reales.");
}

$resultado = mysqli_stmt_get_result($consulta);
while ($movimiento = mysqli_fetch_assoc($resultado)) {
    $categoria_id = $movimiento["categoria_id"];

    if (!isset($resumen[$categoria_id])) {
        $resumen[$categoria_id] = array(
            "nombre" => $movimiento["nombre"],
            "previsto" => 0,
            "real" => 0
        );
    }

    $resumen[$categoria_id]["real"] = $movimiento["total"];
    $total_real += $movimiento["total"];
}

$consulta = mysqli_prepare($conexion, "SELECT SUM(importe) AS total FROM movimientos WHERE tipo = 'ingreso' AND estado = 'real' AND fecha BETWEEN ? AND ?");
if (!$consulta) {
    die("No se pudieron cargar los ingresos.");
}

mysqli_stmt_bind_param($consulta, "ss", $fecha_inicio, $fecha_fin);
if (!mysqli_stmt_execute($consulta)) {
    die("No se pudieron cargar los ingresos.");
}

$resultado = mysqli_stmt_get_result($consulta);
$ingresos = mysqli_fetch_assoc($resultado);
if ($ingresos["total"] !== null) {
    $total_ingresos = $ingresos["total"];
}

foreach ($resumen as $fila) {
    $total_presupuestado += $fila["previsto"];
}

$margen = $total_presupuestado - $total_real;

header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$nombre_archivo\"");
header("Pragma: no-cache");
header("Expires: 0");

$salida = fopen("php://output", "w");
if (!$salida) {
    die("No se pudo generar el archivo CSV.");
}

fwrite($salida, "\xEF\xBB\xBF");

$separador = ";";
fputcsv($salida, array("Familia", $_SESSION["nombre_familia"]), $separador, '"', "");
fputcsv($salida, array("Fecha de exportación", date("d/m/Y")), $separador, '"', "");
fputcsv($salida, array("Periodo", $vista == "mensual" ? "Mensual (" . $periodo . ")" : "Anual (" . $periodo . ")"), $separador, '"', "");
fputcsv($salida, array(), $separador, '"', "");

fputcsv($salida, array("RESUMEN DEL PERIODO", "Importe (€)"), $separador, '"', "");
fputcsv($salida, array("Ingresos reales", formatear_importe_csv($total_ingresos)), $separador, '"', "");
fputcsv($salida, array("Gastos presupuestados", formatear_importe_csv($total_presupuestado)), $separador, '"', "");
fputcsv($salida, array("Gastos reales", formatear_importe_csv($total_real)), $separador, '"', "");
fputcsv($salida, array("Margen por asignar", formatear_importe_csv($margen)), $separador, '"', "");
fputcsv($salida, array(), $separador, '"', "");

fputcsv($salida, array("Categoría", "Previsto (€)", "Real (€)", "Desviación (€)", "Estado"), $separador, '"', "");
foreach ($resumen as $fila) {
    $desviacion = $fila["previsto"] - $fila["real"];
    $estado = $desviacion < 0 ? "Excedido" : "Dentro del presupuesto";
    fputcsv($salida, array(
        $fila["nombre"],
        formatear_importe_csv($fila["previsto"]),
        formatear_importe_csv($fila["real"]),
        formatear_importe_csv($desviacion),
        $estado
    ), $separador, '"', "");
}

fclose($salida);
exit;
