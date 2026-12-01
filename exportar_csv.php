<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

function num($n) {
    return number_format($n, 2, ',', '');
}

$resumen = [
    ["Ingresos previstos",         3000],
    ["Gastos presupuestados",      2300],
    ["Resultado esperado",          700],
    ["Aportaciones a reservas",     450],
    ["Margen por asignar",          250],
];

$categorias = [
    ["Vivienda",                       800, 800],
    ["Suministros",                    200, 225.50],
    ["Alimentación",                   500, 460],
    ["Seguro anual coche (Vence Nov)", 600, 600],
];

$nombre_archivo = "presupuesto_" . date("Y-m") . ".csv";

header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$nombre_archivo\"");
header("Pragma: no-cache");
header("Expires: 0");

$salida = fopen("php://output", "w");

fwrite($salida, "\xEF\xBB\xBF");

$sep = ";";

fputcsv($salida, ["Familia", $_SESSION["nombre_familia"]], $sep, '"', "");
fputcsv($salida, ["Fecha de exportación", date("d/m/Y")], $sep, '"', "");
fputcsv($salida, [], $sep, '"', "");

fputcsv($salida, ["RESUMEN MENSUAL", "Importe (€)"], $sep, '"', "");
foreach ($resumen as $fila) {
    fputcsv($salida, [$fila[0], num($fila[1])], $sep, '"', "");
}
fputcsv($salida, [], $sep, '"', "");

fputcsv($salida, ["Categoría", "Previsto (€)", "Real (€)", "Desviación (€)", "Estado"], $sep, '"', "");
foreach ($categorias as $c) {
    $desv = $c[2] - $c[1];
    $estado = $desv > 0 ? "Excedido" : "En presupuesto";
    fputcsv($salida, [$c[0], num($c[1]), num($c[2]), num($desv), $estado], $sep, '"', "");
}

fclose($salida);
exit;
