<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

include "conexion.php";

$id_familia = $_SESSION["id_familia"];

// ---------- GUARDAR NUEVO BIEN ----------
if (isset($_POST["guardar"])) {

    $nombre = $_POST["nombre"];
    $fecha_compra = $_POST["fecha_compra"];
    $coste = $_POST["coste"];
    $vida_util = $_POST["vida_util"];
    $estado = $_POST["estado"];
    $garantia = $_POST["garantia"];
    $mantenimiento = $_POST["mantenimiento"];
    $coste_futuro = $_POST["coste_futuro"];

    if ($garantia == "") {
        $garantia = null;
    }

    // 1) Fondo de sustitución del bien
    $nombre_fondo = "Sustitución " . $nombre;
    $tipo_fondo = "sustitucion";
    $consulta = mysqli_prepare($conexion, "INSERT INTO fondos_reserva (id_familia, nombre, tipo, objetivo) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($consulta, "issd", $id_familia, $nombre_fondo, $tipo_fondo, $coste_futuro);
    mysqli_stmt_execute($consulta);
    $id_fondo = mysqli_insert_id($conexion);

    // 2) El bien
    $consulta = mysqli_prepare($conexion, "INSERT INTO bienes (id_familia, id_fondo, nombre, fecha_compra, coste, vida_util, estado, garantia, coste_futuro) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($consulta, "iissdissd", $id_familia, $id_fondo, $nombre, $fecha_compra, $coste, $vida_util, $estado, $garantia, $coste_futuro);
    mysqli_stmt_execute($consulta);
    $id_bien = mysqli_insert_id($conexion);

    // 3) Mantenimiento (si se ha escrito algo)
    if ($mantenimiento != "") {
        $consulta = mysqli_prepare($conexion, "INSERT INTO mantenimientos (id_bien, fecha, descripcion, coste) VALUES (?, CURDATE(), ?, 0)");
        mysqli_stmt_bind_param($consulta, "is", $id_bien, $mantenimiento);
        mysqli_stmt_execute($consulta);
    }

    header("Location: inventario.php?msg=guardado");
    exit;
}

// ---------- BIENES DE LA FAMILIA ----------
$consulta = mysqli_prepare($conexion, "SELECT b.*,
    (SELECT descripcion FROM mantenimientos m WHERE m.id_bien = b.id_bien ORDER BY m.fecha DESC, m.id_mantenimiento DESC LIMIT 1) AS mantenimiento,
    (SELECT COALESCE(SUM(o.importe), 0) FROM operaciones_reserva o WHERE o.id_fondo = b.id_fondo) AS ahorro
    FROM bienes b WHERE b.id_familia = ? ORDER BY b.id_bien DESC");
mysqli_stmt_bind_param($consulta, "i", $id_familia);
mysqli_stmt_execute($consulta);
$bienes = mysqli_stmt_get_result($consulta);

$meses_nombre = ["", "Ene", "Feb", "Mar", "Abr", "May", "Jun", "Jul", "Ago", "Sep", "Oct", "Nov", "Dic"];

$pagina = "inventario";
include "header.php";
?>

<div class="bienvenida">
    <div>
        <h2>Inventario familiar 📦</h2>
        <p>Control de bienes, vida útil estimada, garantías y planificación de sustitución.</p>
    </div>
</div>

<?php if (isset($_GET["msg"]) && $_GET["msg"] == "guardado") { ?>
    <div class="aviso aviso-verde" role="status">
        <div class="aviso-icono" aria-hidden="true">✅</div>
        <div><strong>Bien guardado correctamente.</strong></div>
    </div>
<?php } ?>

<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Registrar o actualizar bien</h2>
            <p>La fecha estimada de sustitución es una hipótesis de planificación, no una predicción de avería</p>
        </div>
    </div>

    <form action="inventario.php" method="post" class="grid-formulario">
        <div class="campo">
            <label for="bien_nombre">Nombre del bien</label>
            <input type="text" id="bien_nombre" name="nombre" class="campo-input" placeholder="Ej. Lavadora" required>
        </div>
        <div class="campo">
            <label for="bien_fecha">Fecha de compra</label>
            <input type="date" id="bien_fecha" name="fecha_compra" class="campo-input" required>
        </div>
        <div class="campo">
            <label for="bien_coste">Coste de compra (€)</label>
            <input type="number" id="bien_coste" name="coste" step="0.01" min="0" class="campo-input" required>
        </div>
        <div class="campo">
            <label for="bien_vida">Vida útil estimada (años)</label>
            <input type="number" id="bien_vida" name="vida_util" min="1" class="campo-input" required>
        </div>
        <div class="campo">
            <label for="bien_estado">Estado actual</label>
            <select id="bien_estado" name="estado" class="selector selector-ancho">
                <option>Bueno</option>
                <option>Revisar / Mantenimiento</option>
                <option>Desgastado</option>
            </select>
        </div>
        <div class="campo">
            <label for="bien_garantia">Fin de garantía</label>
            <input type="date" id="bien_garantia" name="garantia" class="campo-input">
        </div>
        <div class="campo">
            <label for="bien_mantenimiento">Último / próximo mantenimiento</label>
            <input type="text" id="bien_mantenimiento" name="mantenimiento" class="campo-input" placeholder="Ej. Revisión anual Nov 2026">
        </div>
        <div class="campo">
            <label for="bien_coste_futuro">Coste futuro estimado (€)</label>
            <input type="number" id="bien_coste_futuro" name="coste_futuro" step="0.01" min="0" class="campo-input" required>
        </div>
        <div class="campo-boton">
            <button type="submit" name="guardar" class="boton-principal boton-ancho">+ Guardar bien</button>
        </div>
    </form>
</div>

<div class="panel">
    <div class="panel-cabecera">
        <div>
            <h2>Bienes inventariados</h2>
            <p>Puedes revisar la fecha estimada de sustitución según uso, estado o reparaciones</p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Bien</th>
                <th>Compra / Garantía</th>
                <th>Sustitución (Hipótesis)</th>
                <th>Estado / Mantenimiento</th>
                <th>Coste futuro</th>
                <th>Ahorro asignado</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($b = mysqli_fetch_assoc($bienes)) {
                $compra = new DateTime($b["fecha_compra"]);
                $sustitucion = (clone $compra)->modify("+" . (int) $b["vida_util"] . " years");
                $hoy = new DateTime();
                $meses = ($sustitucion->format("Y") - $hoy->format("Y")) * 12 + ($sustitucion->format("n") - $hoy->format("n"));
                if ($meses < 0) {
                    $meses = 0;
                }
                $falta = max(0, $b["coste_futuro"] - $b["ahorro"]);
            ?>
            <tr>
                <td>📦 <?php echo htmlspecialchars($b["nombre"]); ?></td>
                <td>
                    <?php echo date("d/m/Y", strtotime($b["fecha_compra"])); ?>
                    <?php echo $b["garantia"] ? "(Garantía " . date("m/Y", strtotime($b["garantia"])) . ")" : "(Sin garantía)"; ?>
                </td>
                <td>
                    <?php if ($meses > 0) { ?>
                        <?php echo $meses_nombre[(int) $sustitucion->format("n")] . " " . $sustitucion->format("Y"); ?> (<?php echo $meses; ?> meses rest.)
                    <?php } else { ?>
                        <span class="etiqueta-roja">⛔ Plazo vencido</span>
                    <?php } ?>
                </td>
                <td>
                    <?php if ($b["estado"] == "Bueno") { ?>
                        <span class="etiqueta-verde">✓ Bueno</span>
                    <?php } elseif ($b["estado"] == "Desgastado") { ?>
                        <span class="etiqueta-roja">! Desgastado</span>
                    <?php } else { ?>
                        <span class="etiqueta-naranja">! Revisar</span>
                    <?php } ?>
                    <?php if ($b["mantenimiento"]) echo " · " . htmlspecialchars($b["mantenimiento"]); ?>
                </td>
                <td><?php echo number_format($b["coste_futuro"], 2, ",", "."); ?> €</td>
                <td>
                    <?php echo number_format($b["ahorro"], 2, ",", "."); ?> €
                    <?php if ($meses > 0) { ?>
                        (<?php echo number_format($falta / $meses, 2, ",", "."); ?> €/mes)
                    <?php } else { ?>
                        (Déficit: <?php echo number_format($falta, 2, ",", "."); ?> €)
                    <?php } ?>
                </td>
            </tr>
            <?php } ?>

            <!-- Ejemplos -->
            <tr>
                <td>🧺 Lavadora</td>
                <td>15/11/2020 (Sin garantía)</td>
                <td>Nov 2028 (24 meses rest.)</td>
                <td><span class="etiqueta-verde">✓ Bueno</span> · Filtro limpio</td>
                <td>600,00 €</td>
                <td>120,00 € (20,00 €/mes)</td>
            </tr>
            <tr>
                <td>🧊 Nevera</td>
                <td>10/11/2019 (Sin garantía)</td>
                <td>Nov 2029 (36 meses rest.)</td>
                <td><span class="etiqueta-verde">✓ Bueno</span> · Sin incidencias</td>
                <td>900,00 €</td>
                <td>180,00 € (20,00 €/mes)</td>
            </tr>
            <tr>
                <td>🚗 Cotxe</td>
                <td>01/11/2021 (Garantía 11/2026)</td>
                <td>Nov 2031 (60 meses rest.)</td>
                <td><span class="etiqueta-naranja">! Revisar</span> · ITV + Aceite</td>
                <td>12.000,00 €</td>
                <td>3.000,00 € (150,00 €/mes)</td>
            </tr>
            <tr>
                <td>🔥 Caldera</td>
                <td>12/05/2014 (Sin garantía)</td>
                <td><span class="etiqueta-roja">⛔ Plazo vencido</span></td>
                <td><span class="etiqueta-roja">! Desgastada</span> · Revisión anual</td>
                <td>1.800,00 €</td>
                <td>1.500,00 € (Déficit: 300,00 €)</td>
            </tr>
        </tbody>
    </table>
</div>

<?php include "footer.php"; ?>