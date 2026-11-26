<?php
require_once __DIR__ . '/require_admin.php';

$mpDisponible = is_file(__DIR__ . '/../vendor/autoload.php');
if ($mpDisponible) {
    require_once __DIR__ . '/../includes/mercadopago.php';
}

$idPedido = isset($_GET['id']) && is_string($_GET['id'])
    ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$pedido = null;
$productosPedido = [];
$pedidos = [];
$mensaje = '';

try {
    if ($idPedido !== false) {
        $consultaPedido = $conexion->prepare(
            'SELECT p.id, p.fecha, p.total, p.estado, u.nombre AS cliente_nombre, u.correo
             FROM pedidos p
             INNER JOIN usuarios u ON u.id = p.id_usuario
             WHERE p.id = ?
             LIMIT 1'
        );
        if (!$consultaPedido) {
            throw new RuntimeException('No se pudo preparar la consulta del pedido.');
        }
        $consultaPedido->bind_param('i', $idPedido);
        $consultaPedido->execute();
        $pedido = $consultaPedido->get_result()->fetch_assoc();
        $consultaPedido->close();
        if ($pedido) {
            $consultaDetalle = $conexion->prepare(
                'SELECT dp.cantidad, dp.precio, dp.subtotal, p.nombre
                 FROM detalle_pedidos dp
                 INNER JOIN productos p ON p.id = dp.id_producto
                 WHERE dp.id_pedido = ?
                 ORDER BY dp.id'
            );
            if (!$consultaDetalle) {
                throw new RuntimeException('No se pudo preparar la consulta del detalle.');
            }
            $consultaDetalle->bind_param('i', $idPedido);
            $consultaDetalle->execute();
            $resultadoDetalle = $consultaDetalle->get_result();
            while ($producto = $resultadoDetalle->fetch_assoc()) {
                $productosPedido[] = $producto;
            }
            $consultaDetalle->close();
        }
    } else {
        $consultaPedidos = $conexion->prepare(
            'SELECT p.id, p.fecha, p.total, p.estado, u.nombre AS cliente_nombre
             FROM pedidos p
             INNER JOIN usuarios u ON u.id = p.id_usuario
             ORDER BY p.fecha DESC, p.id DESC'
        );
        if (!$consultaPedidos) {
            throw new RuntimeException('No se pudo preparar la lista de pedidos.');
        }
        $consultaPedidos->execute();
        $resultadoPedidos = $consultaPedidos->get_result();
        while ($fila = $resultadoPedidos->fetch_assoc()) {
            $pedidos[] = $fila;
        }
        $consultaPedidos->close();
    }
} catch (mysqli_sql_exception $error) {
    error_log('Error al consultar pedidos en administración: ' . $error->getMessage());
    $mensaje = 'No se pudieron cargar los pedidos. Inténtalo nuevamente.';
} catch (RuntimeException $error) {
    error_log('Error al preparar la consulta de pedidos: ' . $error->getMessage());
    $mensaje = 'No se pudieron cargar los pedidos. Inténtalo nuevamente.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedidos | Administración</title>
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
            <a class="activo" href="pedidos.php" aria-current="page"><span aria-hidden="true">♡</span> Pedidos</a>
            <a href="moshi_inteligente.php"><span aria-hidden="true">✧</span> Moshi inteligente</a>
            <a href="quejas.php"><span aria-hidden="true">✉</span> Quejas y sugerencias</a>
            <a href="contenido.php"><span aria-hidden="true">✦</span> Contenido de la tienda</a>
        </nav>
        <a class="enlace-tienda" href="../index.php">← Volver a la tienda</a>
    </aside>

    <div class="admin-principal">
        <header class="barra-panel barra-admin">
            <div>
                <p class="sobretitulo">Administración</p>
                <h1><?= $pedido ? 'Pedido #' . (int) $pedido['id'] : 'Pedidos' ?></h1>
            </div>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                <button class="boton boton-secundario" type="submit">Cerrar sesión <span aria-hidden="true">↗</span></button>
            </form>
        </header>

        <main class="contenido-admin">
            <?php if ($mensaje !== ''): ?>
                <p class="mensaje mensaje-error" role="alert"><?= escapar_admin($mensaje) ?></p>
            <?php elseif ($idPedido !== false && !$pedido): ?>
                <p class="mensaje mensaje-error" role="alert">No se encontró el pedido solicitado.</p>
                <a class="boton boton-secundario" href="pedidos.php">Volver a pedidos</a>
            <?php elseif ($pedido): ?>
                <section class="tarjeta-admin" aria-label="Información del pedido">
                    <div class="encabezado-seccion">
                        <div>
                            <p class="sobretitulo">Detalle del pedido</p>
                            <h2>Pedido #<?= (int) $pedido['id'] ?></h2>
                        </div>
                        <a class="boton boton-secundario" href="pedidos.php">Volver a pedidos</a>
                    </div>
                    <p><strong>Cliente:</strong> <?= escapar_admin($pedido['cliente_nombre']) ?></p>
                    <p><strong>Correo:</strong> <?= escapar_admin($pedido['correo']) ?></p>
                    <p><strong>Fecha:</strong> <?= escapar_admin($pedido['fecha']) ?></p>
                    <p><strong>Estado:</strong> <?= escapar_admin($pedido['estado']) ?></p>
                    <?php if ($mpDisponible): ?>
                        <?php
                        $checkoutMp = mp_datos_checkout_pedido($conexion, (int) $pedido['id']);
                        $pagoMp = mp_datos_pago_pedido($conexion, (int) $pedido['id']);
                        ?>
                        <?php if ($checkoutMp || $pagoMp): ?>
                            <p><strong>Mercado Pago:</strong>
                                <?= escapar_admin($checkoutMp['estado_pago'] ?? 'sin verificar') ?>
                                <?php if (!empty($checkoutMp['preferencia_id'])): ?>
                                    · Preferencia <?= escapar_admin($checkoutMp['preferencia_id']) ?>
                                <?php endif; ?>
                                <?php if (!empty($pagoMp['payment_id'])): ?>
                                    · Pago #<?= (int) $pagoMp['payment_id'] ?>
                                    · <?= escapar_admin($pagoMp['importe'] . ' ' . $pagoMp['moneda']) ?>
                                    · <?= (int) $pagoMp['live_mode'] === 1 ? 'producción' : 'prueba' ?>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <div class="tabla-contenedor">
                        <table class="tabla-productos">
                            <thead><tr><th>Producto</th><th>Cantidad</th><th>Precio unitario</th><th>Subtotal</th></tr></thead>
                            <tbody>
                                <?php foreach ($productosPedido as $producto): ?>
                                    <tr>
                                        <td><?= escapar_admin($producto['nombre']) ?></td>
                                        <td><?= (int) $producto['cantidad'] ?></td>
                                        <td>$<?= escapar_admin($producto['precio']) ?></td>
                                        <td>$<?= escapar_admin($producto['subtotal']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr><td colspan="3"><strong>Total</strong></td><td><strong>$<?= escapar_admin($pedido['total']) ?></strong></td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php else: ?>
                <section class="tarjeta-admin" aria-labelledby="titulo-pedidos">
                    <div class="encabezado-seccion">
                        <div>
                            <p class="sobretitulo">Ventas</p>
                            <h2 id="titulo-pedidos">Pedidos <span class="contador"><?= count($pedidos) ?></span></h2>
                        </div>
                    </div>
                    <div class="tabla-contenedor">
                        <table class="tabla-productos">
                            <thead><tr><th>Número</th><th>Cliente</th><th>Fecha</th><th>Total</th><th>Estado</th><th>Detalle</th></tr></thead>
                            <tbody>
                                <?php if (!$pedidos): ?>
                                    <tr><td class="tabla-vacia" colspan="6">Todavía no hay pedidos registrados.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($pedidos as $fila): ?>
                                        <tr>
                                            <td>#<?= (int) $fila['id'] ?></td>
                                            <td><?= escapar_admin($fila['cliente_nombre']) ?></td>
                                            <td><?= escapar_admin($fila['fecha']) ?></td>
                                            <td>$<?= escapar_admin($fila['total']) ?></td>
                                            <td><?= escapar_admin($fila['estado']) ?></td>
                                            <td><a class="boton boton-secundario boton-pequeno" href="pedidos.php?id=<?= (int) $fila['id'] ?>">Ver detalle</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
