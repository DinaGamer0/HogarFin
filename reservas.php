<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

include "conexion.php";

$id_familia = (int) $_SESSION["id_familia"];
$id_usuario = (int) $_SESSION["id_usuario"];
$error = "";

function euros_reserva($importe)
{
    return number_format((float) $importe, 2, ",", ".") . " €";
}

function texto_reserva($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, "UTF-8");
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // Inventario crea los fondos de sustitución; estos dos fondos generales
    // se inicializan aquí para que una familia nueva también pueda usarlos.
    $fondos_base = [
        ["Fondo de emergencia", "emergencia", 6000],
        ["Fondo de reparaciones", "reparaciones", 1500]
    ];

    foreach ($fondos_base as $fondo_base) {
        $nombre_base = $fondo_base[0];
        $tipo_base = $fondo_base[1];
        $objetivo_base = (float) $fondo_base[2];
        $consulta = mysqli_prepare($conexion, "SELECT id_fondo FROM fondos_reserva WHERE id_familia = ? AND tipo = ? LIMIT 1");
        mysqli_stmt_bind_param($consulta, "is", $id_familia, $tipo_base);
        mysqli_stmt_execute($consulta);
        $resultado = mysqli_stmt_get_result($consulta);

        if (mysqli_num_rows($resultado) == 0) {
            $consulta = mysqli_prepare($conexion, "INSERT INTO fondos_reserva (id_familia, nombre, tipo, objetivo) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($consulta, "issd", $id_familia, $nombre_base, $tipo_base, $objetivo_base);
            mysqli_stmt_execute($consulta);
        }
    }

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $accion = $_POST["accion"] ?? "";

        if ($accion == "actualizar_objetivo") {
            $id_fondo = isset($_POST["fondo"]) ? (int) $_POST["fondo"] : 0;
            $objetivo = $_POST["objetivo"] ?? "";

            if ($id_fondo < 1 || !is_numeric($objetivo) || !is_finite((float) $objetivo) || (float) $objetivo < 0) {
                $error = "Indica un objetivo válido, igual o superior a cero.";
            } else {
                $objetivo = round((float) $objetivo, 2);
                $consulta = mysqli_prepare($conexion, "SELECT id_fondo FROM fondos_reserva WHERE id_fondo = ? AND id_familia = ? AND tipo IN ('emergencia', 'reparaciones')");
                mysqli_stmt_bind_param($consulta, "ii", $id_fondo, $id_familia);
                mysqli_stmt_execute($consulta);
                if (!mysqli_fetch_assoc(mysqli_stmt_get_result($consulta))) {
                    $error = "El fondo seleccionado no pertenece a esta familia.";
                } else {
                    $consulta = mysqli_prepare($conexion, "UPDATE fondos_reserva SET objetivo = ? WHERE id_fondo = ? AND id_familia = ? AND tipo IN ('emergencia', 'reparaciones')");
                    mysqli_stmt_bind_param($consulta, "dii", $objetivo, $id_fondo, $id_familia);
                    mysqli_stmt_execute($consulta);
                    header("Location: reservas.php?msg=objetivo");
                    exit;
                }
            }
        } elseif ($accion == "aportar" || $accion == "gastar_reparacion") {
            $id_fondo = isset($_POST["fondo"]) ? (int) $_POST["fondo"] : 0;
            $importe = $_POST["importe"] ?? "";
            $id_categoria = isset($_POST["categoria"]) ? (int) $_POST["categoria"] : 0;

            if ($id_fondo < 1 || !is_numeric($importe) || !is_finite((float) $importe) || round((float) $importe, 2) <= 0) {
                $error = "Selecciona un fondo e introduce un importe de al menos un céntimo.";
            } else {
                $importe = round((float) $importe, 2);
                mysqli_begin_transaction($conexion);

                try {
                    $consulta = mysqli_prepare($conexion, "SELECT id_fondo, nombre, tipo FROM fondos_reserva WHERE id_fondo = ? AND id_familia = ? FOR UPDATE");
                    mysqli_stmt_bind_param($consulta, "ii", $id_fondo, $id_familia);
                    mysqli_stmt_execute($consulta);
                    $fondo = mysqli_fetch_assoc(mysqli_stmt_get_result($consulta));

                    if (!$fondo) {
                        throw new RuntimeException("El fondo seleccionado no pertenece a esta familia.");
                    }

                    $consulta = mysqli_prepare($conexion, "SELECT COALESCE(SUM(importe), 0) AS saldo FROM operaciones_reserva WHERE id_fondo = ?");
                    mysqli_stmt_bind_param($consulta, "i", $id_fondo);
                    mysqli_stmt_execute($consulta);
                    $saldo = (float) mysqli_fetch_assoc(mysqli_stmt_get_result($consulta))["saldo"];

                    if ($accion == "gastar_reparacion") {
                        if ($fondo["tipo"] != "reparaciones" && $fondo["tipo"] != "emergencia") {
                            throw new RuntimeException("El pago de reparaciones solo puede utilizar un fondo de reparaciones o de emergencia.");
                        }
                        if ($importe > $saldo) {
                            throw new RuntimeException("El importe supera el saldo disponible en ese fondo.");
                        }

                        $consulta = mysqli_prepare($conexion, "SELECT id_categoria FROM categorias WHERE id_categoria = ? AND id_familia = ?");
                        mysqli_stmt_bind_param($consulta, "ii", $id_categoria, $id_familia);
                        mysqli_stmt_execute($consulta);
                        if (!mysqli_fetch_assoc(mysqli_stmt_get_result($consulta))) {
                            throw new RuntimeException("Selecciona una categoría válida para registrar el gasto.");
                        }

                        $importe_operacion = -$importe;
                        $consulta = mysqli_prepare($conexion, "INSERT INTO operaciones_reserva (id_fondo, importe) VALUES (?, ?)");
                        mysqli_stmt_bind_param($consulta, "id", $id_fondo, $importe_operacion);
                        mysqli_stmt_execute($consulta);

                        $tipo = "gasto";
                        $concepto = "Reparación pagada con " . $fondo["nombre"];
                        $fecha = date("Y-m-d");
                        $periodicidad = "puntual";
                        $estado = "real";
                        $consulta = mysqli_prepare($conexion, "INSERT INTO movimientos (id_familia, id_usuario, id_categoria, tipo, concepto, importe, fecha, periodicidad, estado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        mysqli_stmt_bind_param($consulta, "iiissdsss", $id_familia, $id_usuario, $id_categoria, $tipo, $concepto, $importe, $fecha, $periodicidad, $estado);
                        mysqli_stmt_execute($consulta);

                        mysqli_commit($conexion);
                        header("Location: reservas.php?msg=gasto");
                        exit;
                    }

                    $consulta = mysqli_prepare($conexion, "INSERT INTO operaciones_reserva (id_fondo, importe) VALUES (?, ?)");
                    mysqli_stmt_bind_param($consulta, "id", $id_fondo, $importe);
                    mysqli_stmt_execute($consulta);
                    mysqli_commit($conexion);

                    header("Location: reservas.php?msg=aportacion");
                    exit;
                } catch (RuntimeException $excepcion) {
                    mysqli_rollback($conexion);
                    $error = $excepcion->getMessage();
                } catch (mysqli_sql_exception $excepcion) {
                    mysqli_rollback($conexion);
                    $error = "No se pudo completar la operación. Comprueba la base de datos e inténtalo de nuevo.";
                }
            }
        } else {
            $error = "La operación seleccionada no es válida.";
        }
    }

    $consulta = mysqli_prepare($conexion, "SELECT f.id_fondo, f.nombre, f.tipo, f.objetivo, COALESCE(SUM(o.importe), 0) AS saldo
        FROM fondos_reserva f
        LEFT JOIN operaciones_reserva o ON o.id_fondo = f.id_fondo
        WHERE f.id_familia = ?
        GROUP BY f.id_fondo, f.nombre, f.tipo, f.objetivo
        ORDER BY f.tipo, f.nombre");
    mysqli_stmt_bind_param($consulta, "i", $id_familia);
    mysqli_stmt_execute($consulta);
    $resultado_fondos = mysqli_stmt_get_result($consulta);
    $fondos = [];
    $saldo_total = 0;
    $saldos_tipo = ["emergencia" => 0, "reparaciones" => 0, "sustitucion" => 0];

    while ($fondo = mysqli_fetch_assoc($resultado_fondos)) {
        $fondo["saldo"] = (float) $fondo["saldo"];
        $fondo["objetivo"] = (float) $fondo["objetivo"];
        $fondos[] = $fondo;
        $saldo_total += $fondo["saldo"];
        if (isset($saldos_tipo[$fondo["tipo"]])) {
            $saldos_tipo[$fondo["tipo"]] += $fondo["saldo"];
        }
    }

    $consulta = mysqli_prepare($conexion, "SELECT b.id_fondo, b.nombre, b.coste_futuro, b.fecha_compra, b.vida_util,
        COALESCE((SELECT SUM(o.importe) FROM operaciones_reserva o WHERE o.id_fondo = b.id_fondo), 0) AS saldo
        FROM bienes b
        WHERE b.id_familia = ?
        ORDER BY b.nombre");
    mysqli_stmt_bind_param($consulta, "i", $id_familia);
    mysqli_stmt_execute($consulta);
    $resultado_bienes = mysqli_stmt_get_result($consulta);
    $bienes = [];

    while ($bien = mysqli_fetch_assoc($resultado_bienes)) {
        $bien["saldo"] = (float) $bien["saldo"];
        $bien["coste_futuro"] = (float) $bien["coste_futuro"];
        $compra = new DateTime($bien["fecha_compra"]);
        $sustitucion = (clone $compra)->modify("+" . (int) $bien["vida_util"] . " years");
        $hoy = new DateTime();
        $bien["meses_restantes"] = max(0, ($sustitucion->format("Y") - $hoy->format("Y")) * 12 + ($sustitucion->format("n") - $hoy->format("n")));
        $bien["sustitucion"] = $sustitucion;
        $bienes[(int) $bien["id_fondo"]] = $bien;
    }

    $consulta = mysqli_prepare($conexion, "SELECT id_categoria, nombre FROM categorias WHERE id_familia = ? ORDER BY nombre");
    mysqli_stmt_bind_param($consulta, "i", $id_familia);
    mysqli_stmt_execute($consulta);
    $resultado_categorias = mysqli_stmt_get_result($consulta);
    $categorias = [];
    while ($categoria = mysqli_fetch_assoc($resultado_categorias)) {
        $categorias[] = $categoria;
    }
} catch (mysqli_sql_exception $excepcion) {
    $error = "No se pudieron cargar las reservas. Comprueba que las tablas de fondos y operaciones están creadas.";
    $fondos = [];
    $bienes = [];
    $categorias = [];
    $saldo_total = 0;
    $saldos_tipo = ["emergencia" => 0, "reparaciones" => 0, "sustitucion" => 0];
}

$pagina = "reservas";
include "header.php";
?>

<div class="bienvenida">
    <div>
        <h2>Fondos de reserva 🛡️</h2>
        <p>Las aportaciones se registran como traspasos internos; al pagar una reparación se descuenta el fondo y se registra un único gasto.</p>
    </div>
</div>

<?php if ($error != "") { ?>
    <div class="aviso aviso-rojo" role="alert">
        <div class="aviso-icono" aria-hidden="true">⚠️</div>
        <div><strong><?php echo texto_reserva($error); ?></strong></div>
    </div>
<?php } ?>

<?php if (isset($_GET["msg"])) { ?>
    <?php
    $mensajes = [
        "aportacion" => "Aportación registrada correctamente.",
        "gasto" => "Reparación registrada como gasto y descontada del fondo.",
        "objetivo" => "Objetivo actualizado correctamente."
    ];
    $mensaje = is_string($_GET["msg"]) && isset($mensajes[$_GET["msg"]]) ? $mensajes[$_GET["msg"]] : "";
    if ($mensaje != "") {
    ?>
        <div class="aviso aviso-verde" role="status">
            <div class="aviso-icono" aria-hidden="true">✅</div>
            <div><strong><?php echo texto_reserva($mensaje); ?></strong></div>
        </div>
    <?php } ?>
<?php } ?>

<div class="tarjetas-resumen">
    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Total reservado real</span><span class="icono verde" aria-hidden="true">€</span></div>
        <h2><?php echo euros_reserva($saldo_total); ?></h2>
        <p class="texto-verde">Saldo neto de las operaciones registradas</p>
    </article>

    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Fondo de emergencia</span><span class="icono azul" aria-hidden="true">◉</span></div>
        <h2><?php echo euros_reserva($saldos_tipo["emergencia"]); ?></h2>
        <p class="texto-gris">Suma de los fondos de emergencia de la familia</p>
    </article>

    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Fondo de reparaciones</span><span class="icono naranja" aria-hidden="true">🔧</span></div>
        <h2><?php echo euros_reserva($saldos_tipo["reparaciones"]); ?></h2>
        <p class="texto-gris">Suma de los fondos de reparaciones de la familia</p>
    </article>

    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Fondos de sustitución</span><span class="icono morado" aria-hidden="true">📦</span></div>
        <h2><?php echo euros_reserva($saldos_tipo["sustitucion"]); ?></h2>
        <p class="texto-gris">Vinculados a bienes del inventario</p>
    </article>
</div>

<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Fondos de sustitución (vinculados al inventario)</h2>
            <p>Aportación necesaria = máximo(0, coste futuro − saldo reservado) / meses restantes</p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Bien</th>
                <th>Objetivo</th>
                <th>Saldo reservado</th>
                <th>Plazo</th>
                <th>Aportación necesaria</th>
                <th>Déficit / Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $hay_bienes = false;
            foreach ($fondos as $fondo) {
                if ($fondo["tipo"] != "sustitucion") {
                    continue;
                }
                $hay_bienes = true;
                $bien = $bienes[(int) $fondo["id_fondo"]] ?? null;
                $objetivo = $bien ? $bien["coste_futuro"] : $fondo["objetivo"];
                $saldo = $bien ? $bien["saldo"] : $fondo["saldo"];
                $deficit = max(0, $objetivo - $saldo);
            ?>
                <tr>
                    <td><?php echo texto_reserva($bien ? $bien["nombre"] : $fondo["nombre"]); ?></td>
                    <td><?php echo euros_reserva($objetivo); ?></td>
                    <td><?php echo euros_reserva($saldo); ?></td>
                    <td>
                        <?php if ($bien && $bien["meses_restantes"] > 0) { ?>
                            <?php echo (int) $bien["meses_restantes"]; ?> meses
                        <?php } elseif ($bien) { ?>
                            <span class="etiqueta-roja">Plazo vencido</span>
                        <?php } else { ?>
                            Sin bien vinculado
                        <?php } ?>
                    </td>
                    <td>
                        <?php if ($bien && $bien["meses_restantes"] > 0) { ?>
                            <?php echo euros_reserva($deficit / $bien["meses_restantes"]); ?>/mes
                        <?php } else { ?>
                            —
                        <?php } ?>
                    </td>
                    <td>
                        <?php if ($bien && $bien["meses_restantes"] == 0) { ?>
                            <span class="importe-negativo">Déficit inmediato: <?php echo euros_reserva($deficit); ?></span>
                        <?php } else { ?>
                            Faltan <?php echo euros_reserva($deficit); ?>
                        <?php } ?>
                    </td>
                </tr>
            <?php } ?>
            <?php if (!$hay_bienes) { ?>
                <tr><td colspan="6">Todavía no hay fondos de sustitución. Añade bienes desde Inventario.</td></tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<div class="fila-dashboard">
    <article class="panel">
        <div class="panel-cabecera">
            <div>
                <h2>Emergencias y reparaciones</h2>
                <p>Objetivos independientes; ajusta el objetivo de cada fondo general.</p>
            </div>
        </div>

        <?php foreach ($fondos as $fondo) {
            if ($fondo["tipo"] != "emergencia" && $fondo["tipo"] != "reparaciones") {
                continue;
            }
            $porcentaje = $fondo["objetivo"] > 0 ? min(100, max(0, $fondo["saldo"] / $fondo["objetivo"] * 100)) : 0;
            $clase_barra = $fondo["tipo"] == "emergencia" ? "barra-verde" : "barra-azul";
        ?>
            <div class="presupuesto">
                <div class="presupuesto-cabecera">
                    <span><?php echo texto_reserva($fondo["nombre"]); ?></span>
                    <strong><?php echo euros_reserva($fondo["saldo"]); ?> / <?php echo euros_reserva($fondo["objetivo"]); ?></strong>
                </div>
                <div class="barra"><div class="<?php echo $clase_barra; ?>" style="width: <?php echo $porcentaje; ?>%"></div></div>
                <form action="reservas.php" method="post" class="fila-formulario">
                    <input type="hidden" name="accion" value="actualizar_objetivo">
                    <input type="hidden" name="fondo" value="<?php echo (int) $fondo["id_fondo"]; ?>">
                    <label class="sr-only" for="objetivo_<?php echo (int) $fondo["id_fondo"]; ?>">Nuevo objetivo para <?php echo texto_reserva($fondo["nombre"]); ?></label>
                    <input type="number" id="objetivo_<?php echo (int) $fondo["id_fondo"]; ?>" name="objetivo" step="0.01" min="0" value="<?php echo number_format($fondo["objetivo"], 2, ".", ""); ?>" class="campo-input" required>
                    <button type="submit" class="boton-secundario">Actualizar objetivo</button>
                </form>
            </div>
        <?php } ?>
    </article>

    <article class="panel">
        <div class="panel-cabecera">
            <div>
                <h2>Registrar aportación o pagar reparación</h2>
                <p>Una aportación no altera ingresos/gastos. Un pago se guarda como un solo gasto real.</p>
            </div>
        </div>

        <?php if (count($fondos) > 0) { ?>
            <form action="reservas.php" method="post">
                <div class="campo">
                    <label for="res_accion">Operación</label>
                    <select id="res_accion" name="accion" class="selector selector-ancho">
                        <option value="aportar">Aportación efectuada a reserva (traspaso interno)</option>
                        <option value="gastar_reparacion">Pagar reparación usando fondo (un solo gasto)</option>
                    </select>
                </div>
                <div class="campo">
                    <label for="res_fondo">Fondo destino / origen</label>
                    <select id="res_fondo" name="fondo" class="selector selector-ancho" required>
                        <?php foreach ($fondos as $fondo) { ?>
                            <option value="<?php echo (int) $fondo["id_fondo"]; ?>">
                                <?php echo texto_reserva($fondo["nombre"]); ?> (Saldo: <?php echo euros_reserva($fondo["saldo"]); ?>)
                            </option>
                        <?php } ?>
                    </select>
                </div>
                <div class="campo">
                    <label for="res_categoria">Categoría (necesaria para registrar una reparación)</label>
                    <select id="res_categoria" name="categoria" class="selector selector-ancho">
                        <option value="">Selecciona una categoría</option>
                        <?php foreach ($categorias as $categoria) { ?>
                            <option value="<?php echo (int) $categoria["id_categoria"]; ?>"><?php echo texto_reserva($categoria["nombre"]); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="campo">
                    <label for="res_importe">Importe (€)</label>
                    <input type="number" id="res_importe" name="importe" step="0.01" min="0.01" class="campo-input" required>
                </div>
                <button type="submit" class="boton-principal boton-ancho">Ejecutar movimiento de reserva</button>
            </form>
        <?php } else { ?>
            <p>No hay fondos disponibles para registrar una operación.</p>
        <?php } ?>
    </article>
</div>

<?php include "footer.php"; ?>
