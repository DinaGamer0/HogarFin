<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

include "conexion.php";

$id_familia = $_SESSION["id_familia"];

// ---------- GUARDAR NUEVO MOVIMIENTO ----------
if (isset($_POST["guardar"])) {

    $tipo = $_POST["tipo"];
    $concepto = $_POST["concepto"];
    $id_categoria = $_POST["categoria"];
    $importe = $_POST["importe"];
    $fecha = $_POST["fecha"];
    $periodicidad = $_POST["periodicidad"];
    $estado = $_POST["estado"];

    // titular: 0 = Hogar compartido (se guarda sin usuario)
    $id_usuario = $_POST["titular"];
    if ($id_usuario == 0) {
        $id_usuario = null;
    }

    $consulta = mysqli_prepare($conexion, "INSERT INTO movimientos (id_familia, id_usuario, id_categoria, tipo, concepto, importe, fecha, periodicidad, estado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($consulta, "iiissdsss", $id_familia, $id_usuario, $id_categoria, $tipo, $concepto, $importe, $fecha, $periodicidad, $estado);
    mysqli_stmt_execute($consulta);

    header("Location: ingresos_gastos.php?msg=guardado");
    exit;
}

// ---------- CONFIRMAR MOVIMIENTO PREVISTO ----------
if (isset($_POST["confirmar"])) {

    $id_movimiento = $_POST["id_movimiento"];

    $consulta = mysqli_prepare($conexion, "UPDATE movimientos SET estado = 'real' WHERE id_movimiento = ? AND id_familia = ?");
    mysqli_stmt_bind_param($consulta, "ii", $id_movimiento, $id_familia);
    mysqli_stmt_execute($consulta);

    header("Location: ingresos_gastos.php?msg=confirmado");
    exit;
}

// ---------- DATOS PARA LOS DESPLEGABLES ----------
$consulta = mysqli_prepare($conexion, "SELECT id_categoria, nombre FROM categorias WHERE id_familia = ? ORDER BY nombre");
mysqli_stmt_bind_param($consulta, "i", $id_familia);
mysqli_stmt_execute($consulta);
$categorias = mysqli_stmt_get_result($consulta);

$consulta = mysqli_prepare($conexion, "SELECT id_usuario, nombre FROM usuarios WHERE id_familia = ?");
mysqli_stmt_bind_param($consulta, "i", $id_familia);
mysqli_stmt_execute($consulta);
$usuarios = mysqli_stmt_get_result($consulta);

// ---------- PENDIENTES ----------
$consulta = mysqli_prepare($conexion, "SELECT m.id_movimiento, m.concepto, m.tipo, m.importe, m.fecha, c.nombre AS categoria, u.nombre AS titular
    FROM movimientos m
    LEFT JOIN categorias c ON c.id_categoria = m.id_categoria
    LEFT JOIN usuarios u ON u.id_usuario = m.id_usuario
    WHERE m.id_familia = ? AND m.estado = 'previsto'
    ORDER BY m.fecha");
mysqli_stmt_bind_param($consulta, "i", $id_familia);
mysqli_stmt_execute($consulta);
$pendientes = mysqli_stmt_get_result($consulta);

// ---------- HISTORIAL CON FILTROS ----------
$desde = $_GET["desde"] ?? "";
$hasta = $_GET["hasta"] ?? "";
$filtro_cat = $_GET["categoria"] ?? "";

$sql = "SELECT m.concepto, m.tipo, m.importe, m.fecha, c.nombre AS categoria, u.nombre AS titular
    FROM movimientos m
    LEFT JOIN categorias c ON c.id_categoria = m.id_categoria
    LEFT JOIN usuarios u ON u.id_usuario = m.id_usuario
    WHERE m.id_familia = ? AND m.estado = 'real'";
$tipos = "i";
$valores = [$id_familia];

if ($desde != "") {
    $sql .= " AND m.fecha >= ?";
    $tipos .= "s";
    $valores[] = $desde;
}
if ($hasta != "") {
    $sql .= " AND m.fecha <= ?";
    $tipos .= "s";
    $valores[] = $hasta;
}
if ($filtro_cat != "") {
    $sql .= " AND m.id_categoria = ?";
    $tipos .= "i";
    $valores[] = $filtro_cat;
}
$sql .= " ORDER BY m.fecha DESC";

$consulta = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($consulta, $tipos, ...$valores);
mysqli_stmt_execute($consulta);
$historial = mysqli_stmt_get_result($consulta);

$pagina = "movimientos";
include "header.php";
?>

<div class="bienvenida">
    <div>
        <h2>Ingresos y gastos 💰</h2>
        <p>Registra movimientos reales o previstos y vincula recibos sin duplicarlos.</p>
    </div>
</div>

<?php if (isset($_GET["msg"]) && $_GET["msg"] == "guardado") { ?>
    <div class="aviso aviso-verde" role="status">
        <div class="aviso-icono" aria-hidden="true">✅</div>
        <div><strong>Movimiento guardado correctamente.</strong></div>
    </div>
<?php } ?>
<?php if (isset($_GET["msg"]) && $_GET["msg"] == "confirmado") { ?>
    <div class="aviso aviso-verde" role="status">
        <div class="aviso-icono" aria-hidden="true">✅</div>
        <div><strong>✓ Confirmado. El movimiento ya consta como real.</strong></div>
    </div>
<?php } ?>

<!-- Registrar movimiento -->
<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Registrar nuevo movimiento</h2>
            <p>Nóminas, pensiones, ayudas, pagas extras o gastos del hogar</p>
        </div>
    </div>

    <form action="ingresos_gastos.php" method="post" class="grid-formulario">

        <div class="campo">
            <label for="mov_tipo">Tipo</label>
            <select id="mov_tipo" name="tipo" class="selector selector-ancho">
                <option value="gasto">Gasto</option>
                <option value="ingreso">Ingreso</option>
            </select>
        </div>

        <div class="campo">
            <label for="mov_concepto">Concepto</label>
            <input type="text" id="mov_concepto" name="concepto" class="campo-input" placeholder="Ej. Nómina, Paga extra, Luz..." required>
        </div>

        <div class="campo">
            <label for="mov_categoria">Categoría</label>
            <select id="mov_categoria" name="categoria" class="selector selector-ancho">
                <?php while ($c = mysqli_fetch_assoc($categorias)) { ?>
                    <option value="<?php echo $c["id_categoria"]; ?>"><?php echo htmlspecialchars($c["nombre"]); ?></option>
                <?php } ?>
            </select>
        </div>

        <div class="campo">
            <label for="mov_importe">Importe neto (€)</label>
            <input type="number" id="mov_importe" name="importe" step="0.01" min="0.01" class="campo-input" placeholder="0,00" required>
        </div>

        <div class="campo">
            <label for="mov_fecha">Fecha (o mes de paga extra)</label>
            <input type="date" id="mov_fecha" name="fecha" value="<?php echo date("Y-m-d"); ?>" class="campo-input" required>
        </div>

        <div class="campo">
            <label for="mov_titular">Titular</label>
            <select id="mov_titular" name="titular" class="selector selector-ancho">
                <?php while ($u = mysqli_fetch_assoc($usuarios)) { ?>
                    <option value="<?php echo $u["id_usuario"]; ?>"><?php echo htmlspecialchars($u["nombre"]); ?></option>
                <?php } ?>
                <option value="0">Hogar (Compartido)</option>
            </select>
        </div>

        <div class="campo">
            <label for="mov_periodicidad">Periodicidad</label>
            <select id="mov_periodicidad" name="periodicidad" class="selector selector-ancho">
                <option value="puntual">Puntual</option>
                <option value="mensual">Mensual</option>
                <option value="trimestral">Trimestral</option>
                <option value="anual">Anual</option>
            </select>
        </div>

        <div class="campo">
            <label for="mov_estado">Estado</label>
            <select id="mov_estado" name="estado" class="selector selector-ancho">
                <option value="real">Cobrado / Pagado (Real)</option>
                <option value="previsto">Previsto (Pendiente)</option>
            </select>
        </div>

        <div class="campo-boton">
            <button type="submit" name="guardar" class="boton-principal boton-ancho">+ Guardar movimiento</button>
        </div>
    </form>
</div>

<!-- Pendientes -->
<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Recibos e ingresos previstos (Pendientes)</h2>
            <p>Al confirmar un movimiento previsto, pasa a real sin duplicar el importe</p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Concepto</th>
                <th>Categoría</th>
                <th>Fecha prevista</th>
                <th>Titular</th>
                <th>Importe</th>
                <th>Acción</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($p = mysqli_fetch_assoc($pendientes)) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($p["concepto"]); ?></td>
                    <td><?php echo htmlspecialchars($p["categoria"] ?? ""); ?></td>
                    <td><?php echo date("d/m/Y", strtotime($p["fecha"])); ?></td>
                    <td><?php echo htmlspecialchars($p["titular"] ?? "Hogar"); ?></td>
                    <?php if ($p["tipo"] == "ingreso") { ?>
                        <td class="importe-positivo">+<?php echo number_format($p["importe"], 2, ",", "."); ?> €</td>
                    <?php } else { ?>
                        <td class="importe-negativo">-<?php echo number_format($p["importe"], 2, ",", "."); ?> €</td>
                    <?php } ?>
                    <td>
                        <form action="ingresos_gastos.php" method="post">
                            <input type="hidden" name="id_movimiento" value="<?php echo $p["id_movimiento"]; ?>">
                            <button type="submit" name="confirmar" class="boton-principal">
                                <?php echo $p["tipo"] == "ingreso" ? "✓ Confirmar cobro" : "✓ Confirmar pago real"; ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php } ?>

            <!-- Ejemplos -->
            <tr>
                <td>Recibo Agua (Trimestral)</td>
                <td>Suministros</td>
                <td>01/12/2026</td>
                <td>Hogar</td>
                <td class="importe-negativo">-48,00 €</td>
                <td><button type="button" class="boton-principal">✓ Confirmar pago real</button></td>
            </tr>
            <tr>
                <td>Paga extra Navidad</td>
                <td>Nómina</td>
                <td>20/12/2026</td>
                <td>Laura García</td>
                <td class="importe-positivo">+1.500,00 €</td>
                <td><button type="button" class="boton-principal">✓ Confirmar cobro</button></td>
            </tr>
        </tbody>
    </table>
</div>

<!-- Historial -->
<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Historial de movimientos</h2>
            <p>Filtra por fechas y categoría</p>
        </div>
        <form class="filtros-linea" method="get" action="ingresos_gastos.php">
            <label for="filtro_desde" class="sr-only">Desde</label>
            <input type="date" id="filtro_desde" name="desde" class="selector" value="<?php echo htmlspecialchars($desde); ?>">

            <label for="filtro_hasta" class="sr-only">Hasta</label>
            <input type="date" id="filtro_hasta" name="hasta" class="selector" value="<?php echo htmlspecialchars($hasta); ?>">

            <label for="filtro_cat" class="sr-only">Categoría</label>
            <select id="filtro_cat" name="categoria" class="selector">
                <option value="">Todas las categorías</option>
                <?php
                mysqli_data_seek($categorias, 0);
                while ($c = mysqli_fetch_assoc($categorias)) { ?>
                    <option value="<?php echo $c["id_categoria"]; ?>" <?php echo $filtro_cat == $c["id_categoria"] ? "selected" : ""; ?>>
                        <?php echo htmlspecialchars($c["nombre"]); ?>
                    </option>
                <?php } ?>
            </select>

            <button type="submit" class="boton-secundario">Filtrar</button>
            <a href="ingresos_gastos.php" class="enlace">Limpiar</a>
        </form>
    </div>

    <table>
        <thead>
            <tr>
                <th>Concepto</th>
                <th>Categoría</th>
                <th>Titular</th>
                <th>Fecha</th>
                <th>Estado</th>
                <th>Importe</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($h = mysqli_fetch_assoc($historial)) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($h["concepto"]); ?></td>
                    <td><?php echo htmlspecialchars($h["categoria"] ?? ""); ?></td>
                    <td><?php echo htmlspecialchars($h["titular"] ?? "Hogar"); ?></td>
                    <td><?php echo date("d/m/Y", strtotime($h["fecha"])); ?></td>
                    <td><span class="etiqueta-verde">Real</span></td>
                    <?php if ($h["tipo"] == "ingreso") { ?>
                        <td class="importe-positivo">+<?php echo number_format($h["importe"], 2, ",", "."); ?> €</td>
                    <?php } else { ?>
                        <td class="importe-negativo">-<?php echo number_format($h["importe"], 2, ",", "."); ?> €</td>
                    <?php } ?>
                </tr>
            <?php } ?>

            <!-- Ejemplos (solo se ven si no hay filtros aplicados) -->
            <?php if ($desde == "" && $hasta == "" && $filtro_cat == "") { ?>
                <tr>
                    <td>Supermercado</td>
                    <td>Alimentación</td>
                    <td>Carlos García</td>
                    <td>22/11/2026</td>
                    <td><span class="etiqueta-verde">Real</span></td>
                    <td class="importe-negativo">-85,40 €</td>
                </tr>
                <tr>
                    <td>Nómina mensual</td>
                    <td>Nómina</td>
                    <td>Laura García</td>
                    <td>15/11/2026</td>
                    <td><span class="etiqueta-verde">Real</span></td>
                    <td class="importe-positivo">+1.800,00 €</td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<?php include "footer.php"; ?>