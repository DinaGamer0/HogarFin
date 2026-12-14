<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

include "conexion.php";

$idUsuario = (int) $_SESSION["id_usuario"];
$idFamilia = 0;
$esAdministrador = false;
$error = "";
$mensaje = "";

function familia_html($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, "UTF-8");
}

$consultaUsuario = mysqli_prepare($conexion, "SELECT familia_id, rol FROM usuarios WHERE id = ?");
if (!$consultaUsuario) {
    error_log("HogarFin: no se pudo comprobar el usuario de la sesión.");
    http_response_code(500);
    $error = "No se pudo comprobar tu acceso a la página.";
} else {
    mysqli_stmt_bind_param($consultaUsuario, "i", $idUsuario);
    if (!mysqli_stmt_execute($consultaUsuario)) {
        error_log("HogarFin: error al comprobar el usuario de la sesión.");
        http_response_code(500);
        $error = "No se pudo comprobar tu acceso a la página.";
    } else {
        $resultadoUsuario = mysqli_stmt_get_result($consultaUsuario);
        $usuarioActual = mysqli_fetch_assoc($resultadoUsuario);
        if (!$usuarioActual) {
            header("Location: login.php");
            exit;
        }
        $idFamilia = (int) $usuarioActual["familia_id"];
        $esAdministrador = $usuarioActual["rol"] === "administrador";
    }
    mysqli_stmt_close($consultaUsuario);
}

if (!$esAdministrador) {
    if ($error === "") {
        http_response_code(403);
    }
} elseif ($_SERVER["REQUEST_METHOD"] === "POST") {
    $accion = "";
    if (isset($_POST["accion"]) && is_string($_POST["accion"])) {
        $accion = $_POST["accion"];
    }

    if ($accion === "agregar_miembro") {
        $nombre = "";
        $email = "";
        $password = "";
        $rol = "";

        if (isset($_POST["miembro_nombre"]) && is_string($_POST["miembro_nombre"])) {
            $nombre = trim($_POST["miembro_nombre"]);
        }
        if (isset($_POST["miembro_email"]) && is_string($_POST["miembro_email"])) {
            $email = trim($_POST["miembro_email"]);
        }
        if (isset($_POST["miembro_password"]) && is_string($_POST["miembro_password"])) {
            $password = $_POST["miembro_password"];
        }
        if (isset($_POST["miembro_rol"]) && is_string($_POST["miembro_rol"])) {
            $rol = $_POST["miembro_rol"];
        }

        if ($nombre === "" || strlen($nombre) > 100) {
            $error = "Introduce un nombre de hasta 100 caracteres.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $error = "Introduce un correo electrónico válido de hasta 100 caracteres.";
        } elseif (strlen($password) < 8) {
            $error = "La contraseña debe tener al menos 8 caracteres.";
        } elseif (!in_array($rol, array("miembro", "administrador"), true)) {
            $error = "Selecciona un rol válido.";
        } else {
            $passwordSegura = password_hash($password, PASSWORD_DEFAULT);
            $consulta = mysqli_prepare($conexion, "INSERT INTO usuarios (familia_id, nombre, email, password, rol) VALUES (?, ?, ?, ?, ?)");

            if ($consulta) {
                mysqli_stmt_bind_param($consulta, "issss", $idFamilia, $nombre, $email, $passwordSegura, $rol);
                if (mysqli_stmt_execute($consulta)) {
                    $mensaje = "Miembro añadido correctamente.";
                } else {
                    error_log("HogarFin: no se pudo añadir un miembro.");
                    $error = "No se pudo añadir el miembro. Comprueba que el correo no esté ya registrado e inténtalo de nuevo.";
                }
                mysqli_stmt_close($consulta);
            } else {
                error_log("HogarFin: no se pudo preparar el alta de un miembro.");
                $error = "No se pudo preparar el alta del miembro.";
            }
        }
    } elseif ($accion === "cambiar_rol") {
        $miembroId = 0;
        $nuevoRol = "";
        if (isset($_POST["miembro_id"])) {
            $miembroId = (int) $_POST["miembro_id"];
        }
        if (isset($_POST["nuevo_rol"]) && is_string($_POST["nuevo_rol"])) {
            $nuevoRol = $_POST["nuevo_rol"];
        }

        if ($miembroId <= 0 || !in_array($nuevoRol, array("miembro", "administrador"), true)) {
            $error = "La solicitud para cambiar el rol no es válida.";
        } elseif ($miembroId === $idUsuario) {
            $error = "No puedes cambiar tu propio rol.";
        } elseif (!mysqli_begin_transaction($conexion)) {
            error_log("HogarFin: no se pudo iniciar el cambio de rol.");
            $error = "No se pudo cambiar el rol.";
        } else {
            $consultaFamilia = mysqli_prepare($conexion, "SELECT id FROM familias WHERE id = ? FOR UPDATE");
            $consultaMiembro = mysqli_prepare($conexion, "SELECT rol FROM usuarios WHERE id = ? AND familia_id = ?");

            if (!$consultaFamilia || !$consultaMiembro) {
                error_log("HogarFin: no se pudo preparar el cambio de rol.");
                mysqli_rollback($conexion);
                $error = "No se pudo cambiar el rol.";
            } else {
                mysqli_stmt_bind_param($consultaFamilia, "i", $idFamilia);
                $familiaBloqueada = mysqli_stmt_execute($consultaFamilia);
                mysqli_stmt_store_result($consultaFamilia);
                mysqli_stmt_bind_param($consultaMiembro, "ii", $miembroId, $idFamilia);
                $miembroConsultado = mysqli_stmt_execute($consultaMiembro);

                if (!$familiaBloqueada || !$miembroConsultado) {
                    error_log("HogarFin: error al comprobar el cambio de rol.");
                    mysqli_rollback($conexion);
                    $error = "No se pudo comprobar el miembro y no se cambió su rol.";
                } else {
                    $resultadoMiembro = mysqli_stmt_get_result($consultaMiembro);
                    $miembro = mysqli_fetch_assoc($resultadoMiembro);

                    if (!$miembro) {
                        mysqli_rollback($conexion);
                        $error = "El miembro seleccionado no pertenece a esta familia.";
                    } elseif ($miembro["rol"] === "administrador" && $nuevoRol !== "administrador") {
                        $consultaAdministradores = mysqli_prepare($conexion, "SELECT COUNT(*) AS total FROM usuarios WHERE familia_id = ? AND rol = 'administrador'");
                        if (!$consultaAdministradores) {
                            error_log("HogarFin: no se pudo comprobar el número de administradores.");
                            mysqli_rollback($conexion);
                            $error = "No se pudo comprobar el número de administradores.";
                        } else {
                            mysqli_stmt_bind_param($consultaAdministradores, "i", $idFamilia);
                            if (!mysqli_stmt_execute($consultaAdministradores)) {
                                error_log("HogarFin: error al contar administradores.");
                                mysqli_rollback($conexion);
                                $error = "No se pudo comprobar el número de administradores.";
                            } else {
                                $resultadoAdministradores = mysqli_stmt_get_result($consultaAdministradores);
                                $administradores = mysqli_fetch_assoc($resultadoAdministradores);

                                if ((int) $administradores["total"] <= 1) {
                                    mysqli_rollback($conexion);
                                    $error = "La familia debe conservar al menos un administrador.";
                                }
                            }
                            mysqli_stmt_close($consultaAdministradores);
                        }
                    }

                    if ($error === "") {
                        $consultaActualizar = mysqli_prepare($conexion, "UPDATE usuarios SET rol = ? WHERE id = ? AND familia_id = ?");
                        if (!$consultaActualizar) {
                            error_log("HogarFin: no se pudo preparar la actualización del rol.");
                            mysqli_rollback($conexion);
                            $error = "No se pudo cambiar el rol.";
                        } else {
                            mysqli_stmt_bind_param($consultaActualizar, "sii", $nuevoRol, $miembroId, $idFamilia);
                            if (!mysqli_stmt_execute($consultaActualizar) || !mysqli_commit($conexion)) {
                                error_log("HogarFin: no se pudo guardar el cambio de rol.");
                                mysqli_rollback($conexion);
                                $error = "No se pudo guardar el cambio de rol.";
                            } else {
                                $mensaje = "Rol actualizado correctamente.";
                            }
                            mysqli_stmt_close($consultaActualizar);
                        }
                    }
                }

                mysqli_stmt_close($consultaFamilia);
                mysqli_stmt_close($consultaMiembro);
            }
        }
    } elseif ($accion === "agregar_categoria") {
        $nombreCategoria = "";
        if (isset($_POST["nueva_categoria"]) && is_string($_POST["nueva_categoria"])) {
            $nombreCategoria = trim($_POST["nueva_categoria"]);
        }

        if ($nombreCategoria === "" || strlen($nombreCategoria) > 100) {
            $error = "Introduce un nombre de categoría de hasta 100 caracteres.";
        } else {
            $consulta = mysqli_prepare($conexion, "SELECT id FROM categorias WHERE nombre = ?");
            if (!$consulta) {
                error_log("HogarFin: no se pudo comprobar la categoría.");
                $error = "No se pudo comprobar si la categoría ya existe.";
            } else {
                mysqli_stmt_bind_param($consulta, "s", $nombreCategoria);
                if (!mysqli_stmt_execute($consulta)) {
                    error_log("HogarFin: error al comprobar la categoría.");
                    $error = "No se pudo comprobar si la categoría ya existe.";
                } else {
                    $resultado = mysqli_stmt_get_result($consulta);
                    if (mysqli_num_rows($resultado) > 0) {
                        $error = "Ya existe una categoría con ese nombre.";
                    }
                }
                mysqli_stmt_close($consulta);
            }

            if ($error === "") {
                $consulta = mysqli_prepare($conexion, "INSERT INTO categorias (nombre, tipo) VALUES (?, 'gasto')");
                if (!$consulta) {
                    error_log("HogarFin: no se pudo preparar la creación de la categoría.");
                    $error = "No se pudo crear la categoría.";
                } else {
                    mysqli_stmt_bind_param($consulta, "s", $nombreCategoria);
                    if (mysqli_stmt_execute($consulta)) {
                        $mensaje = "Categoría añadida correctamente.";
                    } else {
                        error_log("HogarFin: no se pudo crear la categoría.");
                        $error = "No se pudo crear la categoría.";
                    }
                    mysqli_stmt_close($consulta);
                }
            }
        }
    } else {
        $error = "La acción solicitada no es válida.";
    }
}

$miembros = array();
$miembrosCargados = false;
$categorias = array();
$categoriasCargadas = false;

if ($esAdministrador) {
    $consultaMiembros = mysqli_prepare($conexion, "SELECT id, nombre, email, rol FROM usuarios WHERE familia_id = ? ORDER BY nombre");
    if (!$consultaMiembros) {
        error_log("HogarFin: no se pudo preparar la consulta de miembros.");
        if ($error === "") {
            $error = "No se pudieron cargar los miembros de la familia.";
        }
    } else {
        mysqli_stmt_bind_param($consultaMiembros, "i", $idFamilia);
        if (!mysqli_stmt_execute($consultaMiembros)) {
            error_log("HogarFin: no se pudieron cargar los miembros.");
            if ($error === "") {
                $error = "No se pudieron cargar los miembros de la familia.";
            }
        } else {
            $miembrosCargados = true;
            $resultadoMiembros = mysqli_stmt_get_result($consultaMiembros);
            while ($fila = mysqli_fetch_assoc($resultadoMiembros)) {
                $miembros[] = $fila;
            }
        }
        mysqli_stmt_close($consultaMiembros);
    }

    $resultadoCategorias = mysqli_query($conexion, "SELECT id, nombre FROM categorias ORDER BY nombre");
    if (!$resultadoCategorias) {
        error_log("HogarFin: no se pudieron cargar las categorías.");
        if ($error === "") {
            $error = "No se pudieron cargar las categorías.";
        }
    } else {
        $categoriasCargadas = true;
        while ($fila = mysqli_fetch_assoc($resultadoCategorias)) {
            $categorias[] = $fila;
        }
        mysqli_free_result($resultadoCategorias);
    }
}

$mensajeAcceso = "Solo un administrador puede gestionar la familia.";
if ($error !== "") {
    $mensajeAcceso = $error;
}

$pagina = "familia";
include "header.php";
?>

<div class="bienvenida">
    <div>
        <h2>Familia y configuración 👨‍👩‍👧‍👦</h2>
        <p>Gestiona los miembros del hogar y las categorías de gastos.</p>
    </div>
    <?php if ($esAdministrador) { ?>
        <span class="etiqueta">ROL: ADMINISTRADOR</span>
    <?php } ?>
</div>

<?php if (!$esAdministrador) { ?>
    <div class="panel">
        <p role="alert"><?php echo familia_html($mensajeAcceso); ?></p>
    </div>
<?php } else { ?>
    <?php if ($error !== "") { ?>
        <div class="aviso aviso-rojo" role="alert"><?php echo familia_html($error); ?></div>
    <?php } ?>
    <?php if ($mensaje !== "") { ?>
        <div class="aviso aviso-verde" role="status"><?php echo familia_html($mensaje); ?></div>
    <?php } ?>

    <div class="fila-dashboard">
        <article class="panel">
            <div class="panel-cabecera">
                <div>
                    <h2>Miembros de la familia</h2>
                    <p>Solo los usuarios de esta familia tienen acceso a sus datos.</p>
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Correo</th>
                        <th>Rol</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($miembrosCargados && count($miembros) === 0) { ?>
                        <tr><td colspan="4">No hay miembros para mostrar.</td></tr>
                    <?php } ?>
                    <?php foreach ($miembros as $miembro) { ?>
                        <tr>
                            <td><?php echo familia_html($miembro["nombre"]); ?></td>
                            <td><?php echo familia_html($miembro["email"]); ?></td>
                            <td>
                                <?php if ($miembro["rol"] === "administrador") { ?>
                                    <span class="etiqueta-verde">Administrador</span>
                                <?php } else { ?>
                                    <span class="etiqueta-naranja">Miembro</span>
                                <?php } ?>
                            </td>
                            <td>
                                <?php if ((int) $miembro["id"] !== $idUsuario) { ?>
                                    <?php
                                    $rolDestino = "administrador";
                                    $textoBoton = "Hacer administrador";
                                    if ($miembro["rol"] === "administrador") {
                                        $rolDestino = "miembro";
                                        $textoBoton = "Hacer miembro";
                                    }
                                    ?>
                                    <form action="familia.php" method="post">
                                        <input type="hidden" name="accion" value="cambiar_rol">
                                        <input type="hidden" name="miembro_id" value="<?php echo (int) $miembro["id"]; ?>">
                                        <input type="hidden" name="nuevo_rol" value="<?php echo $rolDestino; ?>">
                                        <button type="submit" class="boton-secundario">
                                            <?php echo $textoBoton; ?>
                                        </button>
                                    </form>
                                <?php } else { ?>
                                    —
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </article>

        <article class="panel">
            <div class="panel-cabecera">
                <div>
                    <h2>Añadir miembro</h2>
                    <p>Crea una cuenta para un integrante del hogar.</p>
                </div>
            </div>

            <form action="familia.php" method="post">
                <input type="hidden" name="accion" value="agregar_miembro">
                <div class="campo">
                    <label for="miembro_nombre">Nombre</label>
                    <input type="text" id="miembro_nombre" name="miembro_nombre" class="campo-input" maxlength="100" required>
                </div>
                <div class="campo">
                    <label for="miembro_email">Correo electrónico</label>
                    <input type="email" id="miembro_email" name="miembro_email" class="campo-input" maxlength="100" required>
                </div>
                <div class="campo">
                    <label for="miembro_password">Contraseña inicial</label>
                    <input type="password" id="miembro_password" name="miembro_password" class="campo-input" minlength="8" autocomplete="new-password" required>
                </div>
                <div class="campo">
                    <label for="miembro_rol">Rol en el hogar</label>
                    <select id="miembro_rol" name="miembro_rol" class="selector selector-ancho">
                        <option value="miembro">Miembro (registrar movimientos y consultar)</option>
                        <option value="administrador">Administrador (gestión total)</option>
                    </select>
                </div>
                <button type="submit" class="boton-principal boton-ancho">+ Añadir miembro</button>
            </form>
        </article>
    </div>

    <section class="panel" aria-labelledby="categorias-titulo">
        <div class="panel-cabecera">
            <div>
                <h2 id="categorias-titulo">Categorías de gastos</h2>
                <p>Organiza las categorías disponibles para los movimientos del hogar.</p>
            </div>
        </div>

        <div class="categorias-contenido">
            <form action="familia.php" method="post" class="categorias-formulario">
                <input type="hidden" name="accion" value="agregar_categoria">
                <div>
                    <h3>Añadir categoría</h3>
                    <p>Se guardará como una categoría de gasto.</p>
                </div>
                <div class="campo">
                    <label for="nueva_categoria">Nombre de la categoría</label>
                    <input type="text" id="nueva_categoria" name="nueva_categoria" class="campo-input" maxlength="100" placeholder="Ej. Mascotas" required>
                </div>
                <button type="submit" class="boton-principal">+ Guardar categoría</button>
            </form>

            <div class="categorias-listado">
                <div class="categorias-listado-cabecera">
                    <h3>Categorías disponibles</h3>
                    <?php if ($categoriasCargadas) { ?>
                        <span class="categorias-contador"><?php echo count($categorias); ?></span>
                    <?php } ?>
                </div>
                <?php if ($categoriasCargadas && count($categorias) > 0) { ?>
                    <ul class="categorias-lista" aria-label="Categorías de gasto existentes">
                        <?php foreach ($categorias as $categoria) { ?>
                            <li class="categoria-elemento categoria-color-<?php echo ((int) $categoria["id"] - 1) % 10; ?>">
                                <span class="categoria-punto" aria-hidden="true"></span>
                                <?php echo familia_html($categoria["nombre"]); ?>
                            </li>
                        <?php } ?>
                    </ul>
                <?php } elseif ($categoriasCargadas) { ?>
                    <p class="categorias-vacio">Todavía no hay categorías. Añade la primera con el formulario.</p>
                <?php } ?>
            </div>
        </div>
        <p class="categorias-nota">Las categorías se comparten entre todas las familias en la base de datos actual.</p>
    </section>
<?php } ?>

<?php include "footer.php"; ?>
