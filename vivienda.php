<?php
session_start();

if (!isset($_SESSION["id_usuario"]) || !isset($_SESSION["id_familia"])) {
    header("Location: login.php");
    exit;
}

include "conexion.php";

$id_familia = (int) $_SESSION["id_familia"];
$error = "";
$errorSimulacion = "";
$mensaje = "";

if (isset($_GET["guardado"])) {
    $mensaje = "Datos del préstamo guardados.";
}

$datosReales = array(
    "cuota_real" => "650.00",
    "capital_pendiente" => "120000.00",
    "tin_anual" => "2.80",
    "meses_restantes" => 240
);

// Guardar los datos reales del préstamo.
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["guardar_prestamo"])) {
    $cuotaReal = "";
    $capitalReal = "";
    $tinReal = "";
    $mesesTexto = "";

    if (isset($_POST["cuota_real"]) && is_string($_POST["cuota_real"])) {
        $cuotaReal = trim($_POST["cuota_real"]);
    }
    if (isset($_POST["capital_real"]) && is_string($_POST["capital_real"])) {
        $capitalReal = trim($_POST["capital_real"]);
    }
    if (isset($_POST["tin_real"]) && is_string($_POST["tin_real"])) {
        $tinReal = trim($_POST["tin_real"]);
    }
    if (isset($_POST["meses_real"]) && is_string($_POST["meses_real"])) {
        $mesesTexto = trim($_POST["meses_real"]);
    }

    $mesesReal = filter_var($mesesTexto, FILTER_VALIDATE_INT);

    if (
        !is_numeric($cuotaReal) || (float) $cuotaReal < 0 || !is_finite((float) $cuotaReal)
        || !is_numeric($capitalReal) || (float) $capitalReal < 0 || !is_finite((float) $capitalReal)
        || !is_numeric($tinReal) || (float) $tinReal < 0 || !is_finite((float) $tinReal)
        || $mesesReal === false || $mesesReal < 1
    ) {
        $error = "Introduce importes y tipos válidos, y al menos un mes restante.";
    } else {
        $cuotaReal = (float) $cuotaReal;
        $capitalReal = (float) $capitalReal;
        $tinReal = (float) $tinReal;

        $consulta = mysqli_prepare(
            $conexion,
            "INSERT INTO prestamos_vivienda
                (familia_id, cuota_real, capital_pendiente, tin_anual, meses_restantes)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                cuota_real = VALUES(cuota_real),
                capital_pendiente = VALUES(capital_pendiente),
                tin_anual = VALUES(tin_anual),
                meses_restantes = VALUES(meses_restantes)"
        );

        if ($consulta === false) {
            $error = "No se pudieron preparar los datos del préstamo.";
        } else {
            if (!mysqli_stmt_bind_param($consulta, "idddi", $id_familia, $cuotaReal, $capitalReal, $tinReal, $mesesReal)) {
                $error = "No se pudieron preparar los datos del préstamo.";
            } elseif (!mysqli_stmt_execute($consulta)) {
                $error = "No se pudieron guardar los datos del préstamo.";
            } else {
                header("Location: vivienda.php?guardado=1");
                exit;
            }
        }
    }
}

// Cargar los datos guardados para esta familia.
if ($error == "") {
    $consulta = mysqli_prepare(
        $conexion,
        "SELECT cuota_real, capital_pendiente, tin_anual, meses_restantes
         FROM prestamos_vivienda
         WHERE familia_id = ?"
    );

    if ($consulta === false) {
        $error = "No se pudieron preparar los datos del préstamo.";
    } elseif (!mysqli_stmt_bind_param($consulta, "i", $id_familia)) {
        $error = "No se pudieron preparar los datos del préstamo.";
    } elseif (!mysqli_stmt_execute($consulta)) {
        $error = "No se pudieron cargar los datos del préstamo.";
    } else {
        $resultado = mysqli_stmt_get_result($consulta);
        if ($resultado === false) {
            $error = "No se pudieron leer los datos del préstamo.";
        } else {
            $datosGuardados = mysqli_fetch_assoc($resultado);
            if ($datosGuardados) {
                $datosReales = $datosGuardados;
            }
        }
    }
}

$capitalSimulado = (float) $datosReales["capital_pendiente"];
$tinSimulado = (float) $datosReales["tin_anual"];
$mesesSimulados = (int) $datosReales["meses_restantes"];
$campoCapitalSimulado = number_format($capitalSimulado, 2, ".", "");
$campoTinSimulado = number_format($tinSimulado, 2, ".", "");
$campoMesesSimulados = (string) $mesesSimulados;
$simulacionValida = true;

// Leer y validar los valores introducidos en el simulador.
if (isset($_GET["calcular"])) {
    $campoCapitalSimulado = "";
    $campoTinSimulado = "";
    $campoMesesSimulados = "";

    if (isset($_GET["capital"]) && is_string($_GET["capital"])) {
        $campoCapitalSimulado = trim($_GET["capital"]);
    }
    if (isset($_GET["tin"]) && is_string($_GET["tin"])) {
        $campoTinSimulado = trim($_GET["tin"]);
    }
    if (isset($_GET["meses"]) && is_string($_GET["meses"])) {
        $campoMesesSimulados = trim($_GET["meses"]);
    }

    $mesesValidados = filter_var($campoMesesSimulados, FILTER_VALIDATE_INT);

    if (
        !is_numeric($campoCapitalSimulado)
        || !is_finite((float) $campoCapitalSimulado)
        || (float) $campoCapitalSimulado <= 0
        || !is_numeric($campoTinSimulado)
        || !is_finite((float) $campoTinSimulado)
        || (float) $campoTinSimulado < 0
        || $mesesValidados === false
        || $mesesValidados < 1
    ) {
        $errorSimulacion = "Introduce un capital mayor que cero, un TIN igual o mayor que cero y un plazo válido.";
        $simulacionValida = false;
    } else {
        $capitalSimulado = (float) $campoCapitalSimulado;
        $tinSimulado = (float) $campoTinSimulado;
        $mesesSimulados = $mesesValidados;
    }
}

$tablaAmortizacion = array();
$cuotaSimulada = 0;
$interesesPrimerMes = 0;
$amortizacionPrimerMes = 0;

if ($simulacionValida && $error === "") {
    $tasaMensual = $tinSimulado / 100 / 12;

    if ($tasaMensual == 0) {
        $cuotaSimulada = round($capitalSimulado / $mesesSimulados, 2);
    } else {
        // Fórmula de cuota fija para un préstamo con interés.
        $cuotaSimulada = round(
            $capitalSimulado * $tasaMensual / (1 - pow(1 + $tasaMensual, -$mesesSimulados)),
            2
        );
    }

    $cuotaSimulada = max(0.01, $cuotaSimulada);
    $capitalRestante = $capitalSimulado;

    for ($mes = 1; $mes <= min(12, $mesesSimulados); $mes++) {
        $intereses = round($capitalRestante * $tasaMensual, 2);
        $cuotaMes = min($cuotaSimulada, round($capitalRestante + $intereses, 2));
        $amortizacion = round($cuotaMes - $intereses, 2);
        $capitalRestante = max(0, round($capitalRestante - $amortizacion, 2));

        if ($mes === 1) {
            $interesesPrimerMes = $intereses;
            $amortizacionPrimerMes = $amortizacion;
        }

        $tablaAmortizacion[] = array(
            "mes" => $mes,
            "cuota" => $cuotaMes,
            "intereses" => $intereses,
            "amortizacion" => $amortizacion,
            "capital_restante" => $capitalRestante
        );
    }
}

$pagina = "vivienda";
include "header.php";
?>

<div class="bienvenida">
    <div>
        <h2>Vivienda y préstamos 🏠</h2>
        <p>Registra la cuota real del contrato o simula escenarios de tipo de interés.</p>
    </div>
    <span class="etiqueta">VIVIENDA EN PROPIEDAD</span>
</div>

<div class="tarjetas-resumen">
    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Cuota real registrada</span><span class="icono azul" aria-hidden="true">€</span></div>
        <h2><?php echo number_format((float) $datosReales["cuota_real"], 2, ",", "."); ?> €</h2>
        <p class="texto-gris">Según recibo bancario</p>
    </article>

    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Capital pendiente</span><span class="icono naranja" aria-hidden="true">⌂</span></div>
        <h2><?php echo number_format((float) $datosReales["capital_pendiente"], 2, ",", "."); ?> €</h2>
        <p class="texto-gris">Deuda actual</p>
    </article>

    <article class="tarjeta">
        <div class="tarjeta-cabecera"><span>Plazo restante</span><span class="icono verde" aria-hidden="true">◷</span></div>
        <h2><?php echo (int) $datosReales["meses_restantes"]; ?> meses</h2>
        <p class="texto-gris"><?php echo number_format((int) $datosReales["meses_restantes"] / 12, 1, ",", "."); ?> años pendientes</p>
    </article>
</div>

<?php if ($mensaje !== "") { ?>
    <div class="aviso aviso-verde" role="status">
        <div class="aviso-icono" aria-hidden="true">✅</div>
        <div><strong><?php echo htmlspecialchars($mensaje, ENT_QUOTES, "UTF-8"); ?></strong></div>
    </div>
<?php } ?>
<?php if ($error !== "") { ?>
    <div class="aviso aviso-rojo" role="alert">
        <div class="aviso-icono" aria-hidden="true">⚠️</div>
        <div><strong><?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?></strong></div>
    </div>
<?php } ?>

<div class="fila-dashboard">
    <article class="panel">
        <div class="panel-cabecera">
            <div>
                <h2>Registrar cuota real del préstamo</h2>
                <p>El simulador no sustituye la cuota real del contrato</p>
            </div>
        </div>

        <form action="vivienda.php" method="post">
            <div class="campo">
                <label for="cuota_real">Cuota mensual real (€)</label>
                <input type="number" id="cuota_real" name="cuota_real" step="0.01" min="0" value="<?php echo htmlspecialchars((string) $datosReales["cuota_real"], ENT_QUOTES, "UTF-8"); ?>" class="campo-input" required>
            </div>
            <div class="campo">
                <label for="capital_real">Capital pendiente actual (€)</label>
                <input type="number" id="capital_real" name="capital_real" step="0.01" min="0" value="<?php echo htmlspecialchars((string) $datosReales["capital_pendiente"], ENT_QUOTES, "UTF-8"); ?>" class="campo-input" required>
            </div>
            <div class="campo">
                <label for="tin_real">TIN anual actual (%)</label>
                <input type="number" id="tin_real" name="tin_real" step="0.01" min="0" value="<?php echo htmlspecialchars((string) $datosReales["tin_anual"], ENT_QUOTES, "UTF-8"); ?>" class="campo-input" required>
            </div>
            <div class="campo">
                <label for="meses_real">Meses restantes</label>
                <input type="number" id="meses_real" name="meses_real" min="1" value="<?php echo (int) $datosReales["meses_restantes"]; ?>" class="campo-input" required>
            </div>
            <button type="submit" name="guardar_prestamo" value="1" class="boton-secundario boton-ancho">Actualizar datos reales</button>
        </form>
    </article>

    <article class="panel">
        <div class="panel-cabecera">
            <div>
                <h2>Simulador hipotecario (Cuota constante)</h2>
                <p>Prueba cambios de TIN (admite 0 % sin asumir tipos futuros)</p>
            </div>
        </div>

        <form action="vivienda.php" method="get">
            <div class="campo">
                <label for="sim_capital">Capital pendiente (€)</label>
                <input type="number" id="sim_capital" name="capital" step="0.01" min="0.01" value="<?php echo htmlspecialchars($campoCapitalSimulado, ENT_QUOTES, "UTF-8"); ?>" class="campo-input" required>
            </div>

            <div class="campo">
                <label for="sim_tin">TIN anual simulado (%)</label>
                <input type="number" id="sim_tin" name="tin" step="0.01" min="0" value="<?php echo htmlspecialchars($campoTinSimulado, ENT_QUOTES, "UTF-8"); ?>" class="campo-input" required>
            </div>

            <div class="campo">
                <label for="sim_meses">Plazo restante (meses)</label>
                <input type="number" id="sim_meses" name="meses" min="1" value="<?php echo htmlspecialchars($campoMesesSimulados, ENT_QUOTES, "UTF-8"); ?>" class="campo-input" required>
            </div>

            <button type="submit" name="calcular" value="1" class="boton-principal boton-ancho">Calcular simulación</button>
        </form>

        <?php if ($errorSimulacion !== "") { ?>
            <p role="alert"><?php echo htmlspecialchars($errorSimulacion, ENT_QUOTES, "UTF-8"); ?></p>
        <?php } ?>

        <?php if ($simulacionValida && $error === "") { ?>
            <div class="resultado-simulador">
                <span>Cuota mensual simulada</span>
                <h2><?php echo number_format($cuotaSimulada, 2, ",", "."); ?> €</h2>
                <p>Mes 1: <?php echo number_format($interesesPrimerMes, 2, ",", "."); ?> € intereses · <?php echo number_format($amortizacionPrimerMes, 2, ",", "."); ?> € amortización</p>
            </div>
        <?php } ?>

        <p class="nota">Aviso: La simulación supone cuota mensual y tipo constante sin comisiones ni seguros, y no sustituye la cuota real del contrato.</p>
    </article>
</div>

<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Desglose de amortización e intereses (Primeros meses)</h2>
            <p>Actualización mensual del capital pendiente y ajuste por redondeo en la última cuota</p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Mes</th>
                <th>Cuota</th>
                <th>Intereses</th>
                <th>Amortización</th>
                <th>Capital pendiente</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($tablaAmortizacion as $fila) { ?>
                <tr>
                    <td>Mes <?php echo $fila["mes"]; ?></td>
                    <td><?php echo number_format($fila["cuota"], 2, ",", "."); ?> €</td>
                    <td><?php echo number_format($fila["intereses"], 2, ",", "."); ?> €</td>
                    <td><?php echo number_format($fila["amortizacion"], 2, ",", "."); ?> €</td>
                    <td><?php echo number_format($fila["capital_restante"], 2, ",", "."); ?> €</td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<?php include "footer.php"; ?>