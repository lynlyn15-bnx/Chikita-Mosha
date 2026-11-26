<?php
require_once __DIR__ . '/require_admin.php';

function tipo_filtro_quejas_admin($valor)
{
    return is_string($valor) && in_array($valor, ['', 'queja', 'sugerencia'], true)
        ? $valor
        : '';
}

function estado_filtro_quejas_admin($valor)
{
    return is_string($valor) && in_array($valor, ['', 'pendiente', 'en_revision', 'atendido'], true)
        ? $valor
        : '';
}

function redirigir_quejas_admin($tipo)
{
    $_SESSION['mensaje_quejas_admin'] = 'El estado del mensaje se actualizó correctamente.';
    $parametros = [];

    if ($tipo !== '') {
        $parametros['tipo'] = $tipo;
    }

    header('Location: quejas.php' . ($parametros ? '?' . http_build_query($parametros) : ''));
    exit;
}

$tipoFiltro = tipo_filtro_quejas_admin(isset($_GET['tipo']) ? $_GET['tipo'] : '');
$estadoFiltro = estado_filtro_quejas_admin(isset($_GET['estado']) ? $_GET['estado'] : '');
$mensaje = '';
$tipoMensaje = 'error';
$quejas = [];
$cargaCorrecta = true;

if (isset($_SESSION['mensaje_quejas_admin']) && is_string($_SESSION['mensaje_quejas_admin'])) {
    $mensaje = $_SESSION['mensaje_quejas_admin'];
    $tipoMensaje = 'exito';
    unset($_SESSION['mensaje_quejas_admin']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipoFiltro = tipo_filtro_quejas_admin(campo_post_admin('filtro_tipo'));
    $estadoFiltro = estado_filtro_quejas_admin(campo_post_admin('filtro_estado'));

    if (!token_csrf_admin_valido(campo_post_admin('csrf_token'))) {
        http_response_code(403);
        $mensaje = 'La solicitud no es válida. Recarga la página e inténtalo nuevamente.';
    } else {
        $idQueja = filter_var(campo_post_admin('id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $estadoNuevo = campo_post_admin('estado');

        if ($idQueja === false) {
            $mensaje = 'No se indicó un mensaje válido.';
        } elseif (!in_array($estadoNuevo, ['pendiente', 'en_revision', 'atendido'], true)) {
            $mensaje = 'Selecciona un estado válido.';
        } else {
            try {
                $actualizar = $conexion->prepare('UPDATE quejas SET estado = ? WHERE id = ?');
                if (!$actualizar) {
                    throw new RuntimeException('No se pudo preparar la actualización del estado.');
                }

                $idQueja = (int) $idQueja;
                $actualizar->bind_param('si', $estadoNuevo, $idQueja);
                $actualizar->execute();
                $filasActualizadas = $actualizar->affected_rows;
                $actualizar->close();

                if ($filasActualizadas === 0) {
                    $verificar = $conexion->prepare('SELECT id FROM quejas WHERE id = ? LIMIT 1');
                    if (!$verificar) {
                        throw new RuntimeException('No se pudo verificar el mensaje seleccionado.');
                    }
                    $verificar->bind_param('i', $idQueja);
                    $verificar->execute();
                    $existe = $verificar->get_result()->fetch_assoc();
                    $verificar->close();

                    if (!$existe) {
                        $mensaje = 'El mensaje ya no existe o fue eliminado.';
                    } else {
                        redirigir_quejas_admin($tipoFiltro);
                    }
                } else {
                    redirigir_quejas_admin($tipoFiltro);
                }
            } catch (mysqli_sql_exception $exception) {
                error_log('Error al actualizar el estado de un mensaje: ' . $exception->getMessage());
                $mensaje = 'No se pudo actualizar el estado. Inténtalo nuevamente.';
            } catch (RuntimeException $exception) {
                error_log('Error al preparar la actualización de un mensaje: ' . $exception->getMessage());
                $mensaje = 'No se pudo actualizar el estado. Inténtalo nuevamente.';
            }
        }
    }
}

try {
    $consulta = $conexion->prepare(
        "SELECT q.id, q.id_usuario, q.tipo, q.mensaje, q.fecha, q.estado,
                u.nombre AS nombre_cliente, u.correo AS correo_cliente
         FROM quejas AS q
         LEFT JOIN usuarios AS u ON u.id = q.id_usuario
         WHERE (? = '' OR q.tipo = ?)
           AND (? = '' OR q.estado = ?)
         ORDER BY q.fecha DESC, q.id DESC"
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo preparar la consulta de mensajes.');
    }

    $consulta->bind_param('ssss', $tipoFiltro, $tipoFiltro, $estadoFiltro, $estadoFiltro);
    $consulta->execute();
    $resultado = $consulta->get_result();
    while ($queja = $resultado->fetch_assoc()) {
        $quejas[] = $queja;
    }
    $consulta->close();
} catch (mysqli_sql_exception $exception) {
    error_log('Error al consultar quejas y sugerencias: ' . $exception->getMessage());
    $mensaje = 'No se pudieron cargar los mensajes. Inténtalo nuevamente.';
    $tipoMensaje = 'error';
    $cargaCorrecta = false;
} catch (RuntimeException $exception) {
    error_log('Error al preparar la consulta de quejas y sugerencias: ' . $exception->getMessage());
    $mensaje = 'No se pudieron cargar los mensajes. Inténtalo nuevamente.';
    $tipoMensaje = 'error';
    $cargaCorrecta = false;
}

$etiquetasTipo = [
    'queja' => 'Queja',
    'sugerencia' => 'Sugerencia',
];
$etiquetasEstado = [
    'pendiente' => 'Pendiente',
    'en_revision' => 'En revisión',
    'atendido' => 'Atendido',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quejas y sugerencias | Administración</title>
    <link rel="stylesheet" href="admin.css">
</head>
<body class="admin-app">
    <aside class="menu-lateral">
        <a class="marca" href="index.php" aria-label="Inicio de administración">
            <span class="marca-icono" aria-hidden="true">♡</span>
            <span>Chikita <strong>Mosha</strong></span>
        </a>
        <p class="menu-etiqueta">Administración</p>
        <nav class="menu-enlaces" aria-label="Menú administrativo">
            <a href="index.php"><span aria-hidden="true">⌂</span> Resumen</a>
            <a href="productos.php"><span aria-hidden="true">▦</span> Productos</a>
            <a href="pedidos.php"><span aria-hidden="true">♡</span> Pedidos</a>
            <a href="moshi_inteligente.php"><span aria-hidden="true">✧</span> Moshi inteligente</a>
            <a class="activo" href="quejas.php" aria-current="page"><span aria-hidden="true">✉</span> Quejas y sugerencias</a>
            <a href="contenido.php"><span aria-hidden="true">✦</span> Contenido de la tienda</a>
        </nav>
        <a class="enlace-tienda" href="../index.php">← Volver a la tienda</a>
    </aside>

    <div class="admin-principal">
        <header class="barra-panel barra-admin">
            <div>
                <p class="sobretitulo">Atención a clientes</p>
                <h1>Quejas y sugerencias</h1>
            </div>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                <button class="boton boton-secundario" type="submit">Cerrar sesión <span aria-hidden="true">↗</span></button>
            </form>
        </header>

        <main class="contenido-admin">
            <?php if ($mensaje !== ''): ?>
                <p class="mensaje mensaje-<?= escapar_admin($tipoMensaje) ?>" role="<?= $tipoMensaje === 'error' ? 'alert' : 'status' ?>">
                    <?= escapar_admin($mensaje) ?>
                </p>
            <?php endif; ?>

            <section class="tarjeta-admin" aria-labelledby="titulo-quejas">
                <div class="encabezado-seccion">
                    <div>
                        <p class="sobretitulo">Mensajes recibidos</p>
                        <h2 id="titulo-quejas">Quejas y sugerencias <span class="contador"><?= count($quejas) ?></span></h2>
                    </div>
                </div>

                <form class="filtros-productos" method="get" action="quejas.php">
                    <div>
                        <label for="filtro-tipo">Tipo</label>
                        <select id="filtro-tipo" name="tipo">
                            <option value="">Todos los tipos</option>
                            <option value="queja" <?= $tipoFiltro === 'queja' ? 'selected' : '' ?>>Quejas</option>
                            <option value="sugerencia" <?= $tipoFiltro === 'sugerencia' ? 'selected' : '' ?>>Sugerencias</option>
                        </select>
                    </div>
                    <div>
                        <label for="filtro-estado">Estado</label>
                        <select id="filtro-estado" name="estado">
                            <option value="">Todos los estados</option>
                            <?php foreach ($etiquetasEstado as $valorEstado => $etiquetaEstado): ?>
                                <option value="<?= escapar_admin($valorEstado) ?>" <?= $estadoFiltro === $valorEstado ? 'selected' : '' ?>>
                                    <?= escapar_admin($etiquetaEstado) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="boton boton-secundario" type="submit">Aplicar filtros</button>
                    <?php if ($tipoFiltro !== '' || $estadoFiltro !== ''): ?>
                        <a class="enlace-limpiar" href="quejas.php">Limpiar</a>
                    <?php endif; ?>
                </form>

                <div class="tabla-contenedor">
                    <table class="tabla-productos tabla-quejas">
                        <thead>
                            <tr>
                                <th scope="col">Cliente</th>
                                <th scope="col">Tipo</th>
                                <th scope="col">Mensaje</th>
                                <th scope="col">Fecha</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Actualizar</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$quejas): ?>
                                <tr>
                                    <td class="tabla-vacia" colspan="6">
                                        <?= $cargaCorrecta ? 'No hay mensajes que coincidan con estos filtros.' : 'No fue posible consultar los mensajes.' ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($quejas as $queja): ?>
                                <?php
                                $tipoActual = isset($etiquetasTipo[$queja['tipo']])
                                    ? $etiquetasTipo[$queja['tipo']]
                                    : $queja['tipo'];
                                $estadoActual = isset($etiquetasEstado[$queja['estado']])
                                    ? $etiquetasEstado[$queja['estado']]
                                    : $queja['estado'];
                                $marcaTiempo = strtotime($queja['fecha']);
                                $fechaMostrar = $marcaTiempo === false
                                    ? $queja['fecha']
                                    : date('d/m/Y H:i', $marcaTiempo);
                                ?>
                                <tr>
                                    <td>
                                        <div class="cliente-queja">
                                            <strong><?= escapar_admin($queja['nombre_cliente'] !== null ? $queja['nombre_cliente'] : 'Cliente no disponible') ?></strong>
                                            <?php if ($queja['correo_cliente'] !== null): ?>
                                                <small><?= escapar_admin($queja['correo_cliente']) ?></small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?= escapar_admin($tipoActual) ?></td>
                                    <td><div class="mensaje-queja"><?= escapar_admin($queja['mensaje']) ?></div></td>
                                    <td><time><?= escapar_admin($fechaMostrar) ?></time></td>
                                    <td>
                                        <span class="estado-queja estado-<?= escapar_admin($queja['estado']) ?>">
                                            <?= escapar_admin($estadoActual) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <form class="formulario-estado-queja" method="post" action="quejas.php">
                                            <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $queja['id'] ?>">
                                            <input type="hidden" name="filtro_tipo" value="<?= escapar_admin($tipoFiltro) ?>">
                                            <input type="hidden" name="filtro_estado" value="<?= escapar_admin($estadoFiltro) ?>">
                                            <label class="solo-lectores" for="estado-queja-<?= (int) $queja['id'] ?>">Cambiar estado del mensaje</label>
                                            <select id="estado-queja-<?= (int) $queja['id'] ?>" name="estado" required>
                                                <option value="" disabled <?= !isset($etiquetasEstado[$queja['estado']]) ? 'selected' : '' ?>>Selecciona un estado</option>
                                                <?php foreach ($etiquetasEstado as $valorEstado => $etiquetaEstado): ?>
                                                    <option value="<?= escapar_admin($valorEstado) ?>" <?= $queja['estado'] === $valorEstado ? 'selected' : '' ?>>
                                                        <?= escapar_admin($etiquetaEstado) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="boton boton-secundario boton-pequeno" type="submit">Guardar</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
