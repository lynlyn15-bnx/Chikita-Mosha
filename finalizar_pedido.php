<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/pedidos_cliente.php';
require_once __DIR__ . '/includes/reservas.php';

if (!cliente_autenticado()) {
    header('Location: login_cliente.php');
    exit;
}

function carrito_checkout_cliente()
{
    if (!isset($_SESSION['carrito']) || !is_array($_SESSION['carrito'])) {
        return [];
    }

    $carrito = [];
    foreach ($_SESSION['carrito'] as $idProducto => $cantidad) {
        if ((!is_int($idProducto) && !is_string($idProducto))
            || (!is_int($cantidad) && !is_string($cantidad))
            || !preg_match('/^[0-9]+$/D', (string) $idProducto)
            || !preg_match('/^[0-9]+$/D', (string) $cantidad)
        ) {
            continue;
        }
        $idProducto = filter_var($idProducto, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $cantidad = filter_var($cantidad, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($idProducto !== false && $cantidad !== false) {
            $carrito[(int) $idProducto] = (int) $cantidad;
        }
    }

    return $carrito;
}

function cargar_productos_checkout($conexion, $carrito)
{
    $productos = [];
    $totalCentavos = 0;
    $consulta = $conexion->prepare(
        'SELECT id, nombre, precio, existencia
         FROM productos
         WHERE id = ?
         LIMIT 1'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo preparar la consulta de los productos.');
    }

    foreach ($carrito as $idProducto => $cantidad) {
        $consulta->bind_param('i', $idProducto);
        $consulta->execute();
        $producto = $consulta->get_result()->fetch_assoc();
        if (!$producto) {
            throw new DomainException('Uno de los productos ya no está disponible. Revisa tu carrito.');
        }
        $precioCentavos = importe_pedido_en_centavos($producto['precio']);
        if ($precioCentavos > intdiv(PHP_INT_MAX, $cantidad)) {
            throw new DomainException('El importe del pedido excede el límite permitido.');
        }
        $subtotalCentavos = $precioCentavos * $cantidad;
        if ($subtotalCentavos > 9999999999 - $totalCentavos) {
            throw new DomainException('El importe del pedido excede el límite permitido.');
        }
        $totalCentavos += $subtotalCentavos;
        $productos[] = [
            'id' => (int) $producto['id'],
            'nombre' => $producto['nombre'],
            'cantidad' => $cantidad,
            'precio_centavos' => $precioCentavos,
            'subtotal_centavos' => $subtotalCentavos,
            'existencia' => (int) $producto['existencia'],
        ];
    }
    $consulta->close();

    return ['productos' => $productos, 'total_centavos' => $totalCentavos];
}

function redirigir_confirmacion_pedido($idPedido)
{
    header('Location: pedido_confirmado.php?id=' . (int) $idPedido, true, 303);
    exit;
}

cargar_reservas_cliente($conexion, (int) $_SESSION['cliente_id']);
$carrito = carrito_checkout_cliente();
$mensaje = '';
$tipoMensaje = 'error';
$tokenPedido = isset($_SESSION['token_pedido_checkout'])
    && is_string($_SESSION['token_pedido_checkout'])
    ? $_SESSION['token_pedido_checkout']
    : '';
$datosCheckout = ['productos' => [], 'total_centavos' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!token_csrf_cliente_valido(campo_post_cliente('csrf_token'))) {
        http_response_code(403);
        $mensaje = 'La solicitud no es válida. Recarga la página e inténtalo nuevamente.';
    } else {
        $tokenEnviado = campo_post_cliente('token_pedido');
        $pedidosCompletados = isset($_SESSION['pedidos_checkout_completados'])
            && is_array($_SESSION['pedidos_checkout_completados'])
            ? $_SESSION['pedidos_checkout_completados']
            : [];
        if (preg_match('/^[a-f0-9]{64}$/D', $tokenEnviado)
            && isset($pedidosCompletados[$tokenEnviado])
        ) {
            redirigir_confirmacion_pedido($pedidosCompletados[$tokenEnviado]);
        }

        if ($tokenPedido === ''
            || !preg_match('/^[a-f0-9]{64}$/D', $tokenEnviado)
            || !hash_equals($tokenPedido, $tokenEnviado)
        ) {
            $mensaje = 'Esta confirmación ya fue utilizada o venció. Revisa nuevamente tu pedido.';
        } else {
            try {
                $pedido = registrar_pedido_cliente(
                    $conexion,
                    (int) $_SESSION['cliente_id'],
                    $carrito,
                    $tokenEnviado
                );
                $completados = isset($_SESSION['pedidos_checkout_completados'])
                    && is_array($_SESSION['pedidos_checkout_completados'])
                    ? $_SESSION['pedidos_checkout_completados']
                    : [];
                $completados[$tokenEnviado] = $pedido['id'];
                $_SESSION['pedidos_checkout_completados'] = array_slice($completados, -5, null, true);
                unset($_SESSION['token_pedido_checkout'], $_SESSION['carrito']);
                redirigir_confirmacion_pedido($pedido['id']);
            } catch (DomainException $error) {
                $mensaje = $error->getMessage();
            } catch (mysqli_sql_exception $error) {
                error_log('Error al registrar un pedido: ' . $error->getMessage());
                $mensaje = 'No se pudo registrar el pedido. No se realizó ningún cambio en las existencias.';
            } catch (RuntimeException $error) {
                error_log('Error al preparar el pedido: ' . $error->getMessage());
                $mensaje = 'No se pudo preparar el pedido. Inténtalo nuevamente.';
            }
        }
    }
}

if (!$carrito) {
    $mensaje = $mensaje !== '' ? $mensaje : 'Tu carrito está vacío.';
} else {
    try {
        $datosCheckout = cargar_productos_checkout($conexion, $carrito);
    } catch (DomainException $error) {
        $mensaje = $error->getMessage();
    } catch (mysqli_sql_exception $error) {
        error_log('Error al consultar el resumen del pedido: ' . $error->getMessage());
        $mensaje = 'No se pudo consultar el resumen del pedido. Inténtalo nuevamente.';
    } catch (RuntimeException $error) {
        error_log('Error al preparar el resumen del pedido: ' . $error->getMessage());
        $mensaje = 'No se pudo cargar el resumen del pedido. Inténtalo nuevamente.';
    }
}

$hayProductos = count($datosCheckout['productos']) > 0;
$tokenValidoParaPedido = $tokenPedido !== ''
    && preg_match('/^[a-f0-9]{64}$/D', $tokenPedido);
if ($hayProductos && !$tokenValidoParaPedido) {
    $tokenPedido = bin2hex(random_bytes(32));
    $_SESSION['token_pedido_checkout'] = $tokenPedido;
    $tokenValidoParaPedido = true;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finalizar pedido | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
</head>
<body class="pagina-carrito">
    <div class="barra-superior">
        <span>✦ &nbsp; ¡Bienvenida a Chikita Mosha! &nbsp;♡&nbsp; Compra fácil, bonita y segura &nbsp;♡</span>
    </div>
    <header class="encabezado encabezado-carrito">
        <a class="marca" href="index.php" aria-label="Volver a Chikita Mosha">
            <span class="marca-icono" aria-hidden="true">♡</span>
            <span class="marca-nombre">Chikita<br><strong>Mosha</strong></span>
        </a>
        <a class="boton boton-principal" href="carrito.php">Regresar al carrito</a>
    </header>

    <main class="carrito-contenedor">
        <p class="sobretitulo">Chikita Mosha</p>
        <h1 class="carrito-titulo">Finalizar pedido</h1>

        <?php if ($mensaje !== ''): ?>
            <p class="mensaje-auth-cliente error-auth-cliente" role="alert">
                <?= escapar_cliente($mensaje) ?>
            </p>
        <?php endif; ?>

        <?php if (!$hayProductos): ?>
            <section class="carrito-vacio">
                <p>No hay productos disponibles para confirmar.</p>
                <a class="boton boton-principal" href="carrito.php">Volver al carrito</a>
            </section>
        <?php else: ?>
            <section class="carrito-lista" aria-label="Resumen del pedido">
                <?php foreach ($datosCheckout['productos'] as $producto): ?>
                    <article class="carrito-articulo">
                        <div class="carrito-detalle">
                            <h2><?= escapar_cliente($producto['nombre']) ?></h2>
                            <p>Cantidad: <?= $producto['cantidad'] ?></p>
                            <p>Precio unitario: <?= formato_importe_pedido($producto['precio_centavos']) ?></p>
                            <p>Subtotal: <strong><?= formato_importe_pedido($producto['subtotal_centavos']) ?></strong></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>

            <section class="carrito-resumen" aria-label="Total del pedido">
                <p>Total del pedido <strong><?= formato_importe_pedido($datosCheckout['total_centavos']) ?></strong></p>
            </section>

            <div class="carrito-resumen">
                <a class="boton boton-principal" href="carrito.php">Regresar al carrito</a>
                <?php if ($tokenValidoParaPedido): ?>
                    <form method="post" action="finalizar_pedido.php">
                        <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">
                        <input type="hidden" name="token_pedido" value="<?= escapar_cliente($tokenPedido) ?>">
                        <button class="boton boton-principal" type="submit">Confirmar pedido</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
