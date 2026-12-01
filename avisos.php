<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

// ---------- Caso base (cámbialos cuando tengas estos datos en la base de datos) ----------
$base_ingresos = 3000;
$base_gastos = 2300;
$base_reservas = 450;
$reserva_averias = 400;   // dinero disponible en el fondo de reparaciones
$saldo_inicial = 1450;    // disponible tras reservas

function euros($n) {
    return number_format($n, 2, ",", ".") . " €";
}

// ---------- Simular / restablecer ----------
if (isset($_POST["simular"])) {
    $_SESSION["simulacion"] = [
        (float) $_POST["var_ingresos"],
        (float) $_POST["var_gastos"],
        max(0, (float) $_POST["averia"])
    ];
    header("Location: avisos.php?msg=simulado");
    exit;
}

if (isset($_POST["restablecer"])) {
    unset($_SESSION["simulacion"]);
    header("Location: avisos.php");
    exit;
}

$hay_simulacion = isset($_SESSION["simulacion"]);

// Valores del formulario y del resultado (por defecto, el ejemplo de siempre)
list($var_ingresos, $var_gastos, $averia) = $_SESSION["simulacion"] ?? [-500, 0, 650];

// ---------- Resultado del escenario ----------
$nuevo_resultado = ($base_ingresos + $var_ingresos) - ($base_gastos + $var_gastos);
$nuevo_margen = $nuevo_resultado - $base_reservas;
$averia_sin_cubrir = max(0, $averia - $reserva_averias);

// ---------- Proyección a 12 meses ----------
// Sin simulación guardada se muestra el caso base (sin variaciones ni avería)
list($p_ingresos, $p_gastos, $p_averia) = $_SESSION["simulacion"] ?? [0, 0, 0];
$p_sin_cubrir = max(0, $p_averia - $reserva_averias);

$meses_nombre = ["", "Ene", "Feb", "Mar", "Abr", "May", "Jun", "Jul", "Ago", "Sep", "Oct", "Nov", "Dic"];
$proyeccion = [];
$saldo = $saldo_inicial;

for ($i = 0; $i < 12; $i++) {
    $fecha = new DateTime("first day of this month");
    $fecha->modify("+$i months");
    $mes = (int) $fecha->format("n");

    $ingresos = $base_ingresos + $p_ingresos;
    $gastos = $base_gastos + $p_gastos;
    $notas = [];

    if ($mes == 12) {                       // paga extra
        $ingresos += 1500;
        $notas[] = "Paga extra";
    }
    if ($mes == 12 || $mes == 3 || $mes == 6 || $mes == 9) {   // agua trimestral
        $gastos += 48;
        $notas[] = "Agua trim.";
    }
    if ($mes == 2) {                        // IBI anual
        $gastos += 450;
        $notas[] = "IBI anual";
    }
    if ($i == 0 && $p_sin_cubrir > 0) {     // avería imprevista en el primer mes
        $gastos += $p_sin_cubrir;
        $notas[] = "Avería";
    }

    $saldo += $ingresos - $gastos - $base_reservas;

    $nombre = $meses_nombre[$mes] . " " . $fecha->format("Y");
    if (count($notas) > 0) {
        $nombre .= " (" . implode(", ", $notas) . ")";
    }

    $proyeccion[] = [$nombre, $ingresos, $gastos, $base_reservas, $saldo];
}

$pagina = "avisos";
include "header.php";
?>

<div class="bienvenida">
    <div>
        <h2>Previsión a 12 meses, escenarios y avisos 🔔</h2>
        <p>Anticipa saldos negativos, vencimientos anuales y el impacto de cambios en tu economía.</p>
    </div>
</div>

<?php if (isset($_GET["msg"]) && $_GET["msg"] == "simulado") { ?>
    <div class="aviso aviso-verde" role="status">
        <div class="aviso-icono" aria-hidden="true">✅</div>
        <div><strong>Escenario simulado y guardado. La proyección a 12 meses se ha actualizado.</strong></div>
    </div>
<?php } ?>

<!-- Avisos con icono + etiqueta textual + color (accesible) -->
<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Avisos activos del sistema</h2>
            <p>Alertas automáticas por desviaciones, plazos vencidos o margen negativo</p>
        </div>
    </div>

    <div class="aviso aviso-rojo" role="alert">
        <div class="aviso-icono" aria-hidden="true">⛔</div>
        <div>
            <strong>[CRÍTICO] Plazo vencido en sustitución de Caldera</strong>
            <p>Faltan 300,00 € para cubrir el coste estimado. Define un nuevo plazo en Inventario.</p>
        </div>
    </div>

    <div class="aviso aviso-naranja" role="status">
        <div class="aviso-icono" aria-hidden="true">⚠️</div>
        <div>
            <strong>[ATENCIÓN] Presupuesto de suministros excedido (+25,50 €)</strong>
            <p>El gasto real supera el límite previsto para este mes.</p>
        </div>
    </div>

    <div class="aviso aviso-azul" role="status">
        <div class="aviso-icono" aria-hidden="true">📅</div>
        <div>
            <strong>[PRÓXIMO RECIBO] Agua trimestral (01/12/2026)</strong>
            <p>Importe previsto: 48,00 €.</p>
        </div>
    </div>
</div>

<!-- Simulador de escenarios -->
<div class="fila-dashboard">
    <article class="panel">
        <div class="panel-cabecera">
            <div>
                <h2>Simulador de escenarios ("¿Qué pasa si...?")</h2>
                <p>Modifica ingresos, gastos, cuota hipotecaria o simula una avería</p>
            </div>
        </div>

        <form action="avisos.php" method="post">
            <div class="campo">
                <label for="esc_ingresos">Variación mensual de ingresos (€)</label>
                <input type="number" id="esc_ingresos" name="var_ingresos" step="0.01" value="<?php echo $var_ingresos; ?>" class="campo-input">
            </div>
            <div class="campo">
                <label for="esc_gastos">Variación mensual de gastos (€)</label>
                <input type="number" id="esc_gastos" name="var_gastos" step="0.01" value="<?php echo $var_gastos; ?>" class="campo-input">
            </div>
            <div class="campo">
                <label for="esc_averia">Avería puntual imprevista (€)</label>
                <input type="number" id="esc_averia" name="averia" step="0.01" min="0" value="<?php echo $averia; ?>" class="campo-input">
            </div>
            <button type="submit" name="simular" class="boton-principal boton-ancho">Simular escenario</button>
            <?php if ($hay_simulacion) { ?>
                <button type="submit" name="restablecer" class="boton-secundario boton-ancho">Restablecer caso base</button>
            <?php } ?>
        </form>
    </article>

    <article class="panel">
        <div class="panel-cabecera">
            <div>
                <h2>Resultado del escenario simulado</h2>
                <p>Comparado con el caso base (<?php echo euros($base_ingresos); ?> ingresos / <?php echo euros($base_gastos); ?> gastos / <?php echo euros($base_reservas); ?> reservas)</p>
            </div>
        </div>

        <div class="dato-linea"><span>Nuevo resultado mensual</span><strong><?php echo euros($nuevo_resultado); ?></strong></div>
        <div class="dato-linea"><span>Aportaciones planificadas</span><strong><?php echo euros($base_reservas); ?></strong></div>
        <div class="dato-linea"><span>Nuevo margen por asignar</span><strong class="<?php echo $nuevo_margen < 0 ? "importe-negativo" : "importe-positivo"; ?>"><?php echo euros($nuevo_margen); ?></strong></div>
        <div class="dato-linea"><span>Cobertura avería (<?php echo euros($averia); ?> con <?php echo euros($reserva_averias); ?> reserva)</span>
            <?php if ($averia_sin_cubrir > 0) { ?>
                <strong class="importe-negativo"><?php echo euros($averia_sin_cubrir); ?> sin cubrir</strong>
            <?php } else { ?>
                <strong class="importe-positivo">Cubierta con la reserva</strong>
            <?php } ?>
        </div>

        <?php if ($nuevo_margen < 0) { ?>
            <div class="aviso aviso-rojo" role="alert">
                <div class="aviso-icono" aria-hidden="true">⛔</div>
                <div>
                    <strong>[AVISO DE ESCENARIO] Margen mensual negativo (<?php echo euros($nuevo_margen); ?>)</strong>
                    <p>No se puede cubrir el plan de aportaciones actual sin reducir gastos o ajustar reservas.</p>
                </div>
            </div>
        <?php } elseif ($averia_sin_cubrir > 0) { ?>
            <div class="aviso aviso-naranja" role="status">
                <div class="aviso-icono" aria-hidden="true">⚠️</div>
                <div>
                    <strong>[ATENCIÓN] La avería no queda cubierta por la reserva</strong>
                    <p>Faltarían <?php echo euros($averia_sin_cubrir); ?> que saldrían del dinero disponible.</p>
                </div>
            </div>
        <?php } else { ?>
            <div class="aviso aviso-verde" role="status">
                <div class="aviso-icono" aria-hidden="true">✅</div>
                <div>
                    <strong>[OK] Escenario viable</strong>
                    <p>El margen mensual sigue siendo positivo y la avería queda cubierta.</p>
                </div>
            </div>
        <?php } ?>
    </article>
</div>

<!-- Proyección a 12 meses -->
<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Proyección a 12 meses</h2>
            <p>Incluye pagas extras y recibos trimestrales/anuales en su mes exacto de vencimiento<?php echo $hay_simulacion ? " · <strong>Mostrando el escenario simulado</strong>" : " · Caso base"; ?></p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Mes</th>
                <th>Ingresos prev.</th>
                <th>Gastos prev. (con vencimientos)</th>
                <th>Aport. reservas</th>
                <th>Saldo acumulado</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($proyeccion as $fila) { ?>
                <tr>
                    <td><?php echo $fila[0]; ?></td>
                    <td><?php echo euros($fila[1]); ?></td>
                    <td><?php echo euros($fila[2]); ?></td>
                    <td><?php echo euros($fila[3]); ?></td>
                    <td class="<?php echo $fila[4] < 0 ? "importe-negativo" : ""; ?>"><?php echo euros($fila[4]); ?></td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<?php include "footer.php"; ?>