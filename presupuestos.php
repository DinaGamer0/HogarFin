<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

include "conexion.php";

$categorias_base = array(
    "Vivienda",
    "Suministros",
    "Alimentación",
    "Transporte",
    "Seguros",
    "Educación",
    "Salud",
    "Impuestos",
    "Ocio"
);

foreach ($categorias_base as $nombre_categoria) {
    $consulta = mysqli_prepare($conexion, "SELECT id FROM categorias WHERE nombre = ?");
    if (!$consulta) {
        die("No se pudieron cargar las categorías.");
    }

    mysqli_stmt_bind_param($consulta, "s", $nombre_categoria);
    if (!mysqli_stmt_execute($consulta)) {
        die("No se pudieron cargar las categorías.");
    }

    $resultado = mysqli_stmt_get_result($consulta);

    if (mysqli_num_rows($resultado) == 0) {
        $consulta = mysqli_prepare($conexion, "INSERT INTO categorias (nombre, tipo) VALUES (?, 'gasto')");
        if (!$consulta) {
            die("No se pudieron crear las categorías iniciales.");
        }

        mysqli_stmt_bind_param($consulta, "s", $nombre_categoria);
        if (!mysqli_stmt_execute($consulta)) {
            die("No se pudieron crear las categorías iniciales.");
        }
    }
}

$error = "";
$mensaje = "";
$periodicidades = array("mensual", "trimestral", "anual");

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST["categoria_id"]) && isset($_POST["periodicidad"]) && isset($_POST["importe"])) {
        $categoria_id = (int) $_POST["categoria_id"];
        $periodicidad = $_POST["periodicidad"];
        $importe = $_POST["importe"];

        if (!is_numeric($importe) || $importe <= 0) {
            $error = "Introduce un importe mayor que cero.";
        } elseif (!in_array($periodicidad, $periodicidades)) {
            $error = "Selecciona una periodicidad válida.";
        } else {
            $consulta = mysqli_prepare($conexion, "SELECT id FROM categorias WHERE id = ?");
            if (!$consulta) {
                die("No se pudo comprobar la categoría.");
            }

            mysqli_stmt_bind_param($consulta, "i", $categoria_id);
            if (!mysqli_stmt_execute($consulta)) {
                die("No se pudo comprobar la categoría.");
            }

            $resultado = mysqli_stmt_get_result($consulta);

            if (mysqli_num_rows($resultado) == 0) {
                $error = "Selecciona una categoría válida.";
            } else {
                $consulta = mysqli_prepare($conexion, "SELECT id FROM presupuestos WHERE categoria_id = ? AND periodicidad = ?");
                if (!$consulta) {
                    die("No se pudo comprobar el presupuesto.");
                }

                mysqli_stmt_bind_param($consulta, "is", $categoria_id, $periodicidad);
                if (!mysqli_stmt_execute($consulta)) {
                    die("No se pudo comprobar el presupuesto.");
                }

                $resultado = mysqli_stmt_get_result($consulta);

                if (mysqli_num_rows($resultado) > 0) {
                    $presupuesto = mysqli_fetch_assoc($resultado);
                    $presupuesto_id = $presupuesto["id"];

                    $consulta = mysqli_prepare($conexion, "UPDATE presupuestos SET importe = ? WHERE id = ?");
                    if (!$consulta) {
                        die("No se pudo actualizar el presupuesto.");
                    }

                    mysqli_stmt_bind_param($consulta, "di", $importe, $presupuesto_id);
                    if (!mysqli_stmt_execute($consulta)) {
                        die("No se pudo actualizar el presupuesto.");
                    }
                } else {
                    $consulta = mysqli_prepare($conexion, "INSERT INTO presupuestos (categoria_id, importe, periodicidad) VALUES (?, ?, ?)");
                    if (!$consulta) {
                        die("No se pudo guardar el presupuesto.");
                    }

                    mysqli_stmt_bind_param($consulta, "ids", $categoria_id, $importe, $periodicidad);
                    if (!mysqli_stmt_execute($consulta)) {
                        die("No se pudo guardar el presupuesto.");
                    }
                }

                $mensaje = "Presupuesto guardado correctamente.";
            }
        }
    } else {
        $error = "Completa todos los campos del presupuesto.";
    }
}

$vista = "mensual";
if (isset($_GET["vista"])) {
    $vista = $_GET["vista"];
}

if ($vista != "mensual" && $vista != "anual") {
    $vista = "mensual";
}

if ($vista == "mensual") {
    $fecha_inicio = date("Y-m-01");
    $fecha_fin = date("Y-m-t");
} else {
    $fecha_inicio = date("Y-01-01");
    $fecha_fin = date("Y-12-31");
}

$consulta = mysqli_query($conexion, "SELECT id, nombre FROM categorias ORDER BY nombre");
if (!$consulta) {
    die("No se pudieron cargar las categorías.");
}
$categorias = mysqli_fetch_all($consulta, MYSQLI_ASSOC);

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
            $resumen[$categoria_id]["previsto"] = $resumen[$categoria_id]["previsto"] + $presupuesto["importe"];
        }
        if ($presupuesto["periodicidad"] == "trimestral") {
            $resumen[$categoria_id]["previsto"] = $resumen[$categoria_id]["previsto"] + ($presupuesto["importe"] / 3);
        }
        if ($presupuesto["periodicidad"] == "anual") {
            $resumen[$categoria_id]["previsto"] = $resumen[$categoria_id]["previsto"] + ($presupuesto["importe"] / 12);
        }
    } else {
        if ($presupuesto["periodicidad"] == "mensual") {
            $resumen[$categoria_id]["previsto"] = $resumen[$categoria_id]["previsto"] + ($presupuesto["importe"] * 12);
        }
        if ($presupuesto["periodicidad"] == "trimestral") {
            $resumen[$categoria_id]["previsto"] = $resumen[$categoria_id]["previsto"] + ($presupuesto["importe"] * 4);
        }
        if ($presupuesto["periodicidad"] == "anual") {
            $resumen[$categoria_id]["previsto"] = $resumen[$categoria_id]["previsto"] + $presupuesto["importe"];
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
    $total_real = $total_real + $movimiento["total"];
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
if ($ingresos["total"] != null) {
    $total_ingresos = $ingresos["total"];
}

foreach ($resumen as $fila) {
    $total_presupuestado = $total_presupuestado + $fila["previsto"];
}

$margen = $total_presupuestado - $total_real;

$pagina = "presupuestos";
include "header.php";
?>

<div class="bienvenida">
    <div>
        <h2>Control de presupuestos 📊</h2>
        <?php if ($vista == "mensual") { ?>
            <p>Vista mensual (<?php echo date("m/Y"); ?>)</p>
        <?php } else { ?>
            <p>Vista anual (<?php echo date("Y"); ?>)</p>
        <?php } ?>
    </div>
    <div class="acciones-cabecera">
        <form action="presupuestos.php" method="get">
            <select class="selector" name="vista" aria-label="Periodo del presupuesto">
                <option value="mensual" <?php if ($vista == "mensual") { echo "selected"; } ?>>Vista mensual</option>
                <option value="anual" <?php if ($vista == "anual") { echo "selected"; } ?>>Vista anual</option>
            </select>
            <button type="submit" class="boton-secundario">Ver periodo</button>
        </form>
        <a href="exportar_csv.php?vista=<?php echo urlencode($vista); ?>" class="boton-secundario">⬇ Exportar CSV</a>
    </div>
</div>

<div class="tarjetas-resumen">
    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Ingresos reales</span><span class="icono verde" aria-hidden="true">↗</span></div>
        <h2><?php echo number_format($total_ingresos, 2, ",", "."); ?> €</h2>
        <p class="texto-gris">En el periodo seleccionado</p>
    </article>

    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Gastos presupuestados</span><span class="icono azul" aria-hidden="true">€</span></div>
        <h2><?php echo number_format($total_presupuestado, 2, ",", "."); ?> €</h2>
        <p class="texto-gris">Total equivalente del periodo</p>
    </article>

    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Gastos reales</span><span class="icono naranja" aria-hidden="true">↘</span></div>
        <h2><?php echo number_format($total_real, 2, ",", "."); ?> €</h2>
        <p class="texto-gris">Movimientos marcados como reales</p>
    </article>

    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Margen por asignar</span><span class="icono verde" aria-hidden="true">✓</span></div>
        <h2><?php echo number_format($margen, 2, ",", "."); ?> €</h2>
        <p class="texto-verde">Presupuesto menos gastos reales</p>
    </article>
</div>

<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Asignar presupuesto por categoría</h2>
            <p>Si ya existe esa categoría y periodicidad, se actualizará el importe.</p>
        </div>
    </div>

    <form action="presupuestos.php" method="post" class="fila-formulario">
        <div class="campo">
            <label for="pres_categoria">Categoría</label>
            <select id="pres_categoria" name="categoria_id" class="selector selector-ancho" required>
                <?php foreach ($categorias as $categoria) { ?>
                    <option value="<?php echo (int) $categoria["id"]; ?>"><?php echo htmlspecialchars($categoria["nombre"], ENT_QUOTES, "UTF-8"); ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="campo">
            <label for="pres_periodicidad">Periodicidad</label>
            <select id="pres_periodicidad" name="periodicidad" class="selector selector-ancho">
                <option value="mensual">Mensual</option>
                <option value="trimestral">Trimestral</option>
                <option value="anual">Anual (al mes de vencimiento)</option>
            </select>
        </div>
        <div class="campo">
            <label for="pres_importe">Importe previsto (€)</label>
            <input type="number" id="pres_importe" name="importe" step="0.01" min="0.01" class="campo-input" placeholder="0,00" required>
        </div>
        <div class="campo-boton">
            <button type="submit" class="boton-principal">Guardar presupuesto</button>
        </div>
    </form>
    <?php if ($error != "") { ?>
        <p><?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?></p>
    <?php } ?>
    <?php if ($mensaje != "") { ?>
        <p><?php echo htmlspecialchars($mensaje, ENT_QUOTES, "UTF-8"); ?></p>
    <?php } ?>
</div>

<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Desviaciones por categoría</h2>
            <p>Comparación entre presupuesto previsto y gasto real ejecutado</p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Categoría</th>
                <th>Previsto</th>
                <th>Real</th>
                <th>Desviación</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($resumen) == 0) { ?>
                <tr>
                    <td colspan="5">Todavía no hay presupuestos ni gastos reales para mostrar.</td>
                </tr>
            <?php } ?>
            <?php foreach ($resumen as $fila) { ?>
                <?php $desviacion = $fila["previsto"] - $fila["real"]; ?>
                <tr>
                    <td><?php echo htmlspecialchars($fila["nombre"], ENT_QUOTES, "UTF-8"); ?></td>
                    <td><?php echo number_format($fila["previsto"], 2, ",", "."); ?> €</td>
                    <td><?php echo number_format($fila["real"], 2, ",", "."); ?> €</td>
                    <td><?php echo number_format($desviacion, 2, ",", "."); ?> €</td>
                    <?php if ($desviacion < 0) { ?>
                        <td><span class="etiqueta-roja">Excedido</span></td>
                    <?php } else { ?>
                        <td><span class="etiqueta-verde">Dentro del presupuesto</span></td>
                    <?php } ?>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<?php include "footer.php"; ?>