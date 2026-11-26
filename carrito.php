<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/reservas.php';

function normalizar_carrito_cliente()
{
    if (!isset($_SESSION['carrito']) || !is_array($_SESSION['carrito'])) {
        $_SESSION['carrito'] = [];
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

    $_SESSION['carrito'] = $carrito;
    return $carrito;
}

function cantidad_post_carrito($valor)
{
    if (!preg_match('/^[0-9]+$/D', $valor)) {
        return false;
    }

    return filter_var($valor, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
}

function buscar_producto_carrito($conexion, $idProducto)
{
    $consulta = $conexion->prepare(
        'SELECT id, nombre, precio, existencia, imagen
         FROM productos
         WHERE id = ?
         LIMIT 1'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo preparar la consulta del producto.');
    }

    $consulta->bind_param('i', $idProducto);
    $consulta->execute();
    $producto = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    return $producto;
}

function precio_carrito_en_centavos($precio)
{
    $precio = (string) $precio;
    if (!preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D', $precio)) {
        throw new RuntimeException('El precio de un producto no tiene un formato válido.');
    }

    $partes = explode('.', $precio, 2);
    $centavos = isset($partes[1]) ? str_pad($partes[1], 2, '0') : '00';

    return ((int) $partes[0] * 100) + (int) $centavos;
}

function formato_importe_carrito($centavos)
{
    return '$' . number_format(intdiv($centavos, 100), 0, '.', ',') . '.'
        . str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
}

function redirigir_carrito($mensaje, $tipo)
{
    $_SESSION['mensaje_carrito'] = ['texto' => $mensaje, 'tipo' => $tipo];
    header('Location: carrito.php');
    exit;
}

if (!cliente_autenticado()) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && campo_post_cliente('accion') === 'agregar'
        && token_csrf_cliente_valido(campo_post_cliente('csrf_token'))
    ) {
        $idPendiente = filter_var(campo_post_cliente('id_producto'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $cantidadPendiente = cantidad_post_carrito(campo_post_cliente('cantidad'));
        $productoPendiente = $idPendiente === false || $cantidadPendiente === false
            ? null
            : buscar_producto_carrito($conexion, (int) $idPendiente);

        if ($productoPendiente && (int) $productoPendiente['existencia'] >= $cantidadPendiente) {
            $_SESSION['carrito_pendiente'] = [
                'id_producto' => (int) $idPendiente,
                'cantidad' => (int) $cantidadPendiente,
            ];
            $_SESSION['aviso_login_cliente'] = 'Inicia sesión para guardar el producto en tu carrito.';
        }
    }

    header('Location: login_cliente.php?next=carrito.php');
    exit;
}

$carrito = cargar_reservas_cliente($conexion, (int) $_SESSION['cliente_id']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    && isset($_SESSION['carrito_pendiente'])
    && is_array($_SESSION['carrito_pendiente'])
) {
    $pendiente = $_SESSION['carrito_pendiente'];
    $idPendiente = isset($pendiente['id_producto'])
        ? filter_var($pendiente['id_producto'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    $cantidadPendiente = isset($pendiente['cantidad'])
        ? filter_var($pendiente['cantidad'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    $productoPendiente = $idPendiente === false || $cantidadPendiente === false
        ? null
        : buscar_producto_carrito($conexion, (int) $idPendiente);

    unset($_SESSION['carrito_pendiente']);

    if ($productoPendiente && (int) $productoPendiente['existencia'] >= $cantidadPendiente) {
        try {
            reservar_unidades_cliente(
                $conexion,
                (int) $_SESSION['cliente_id'],
                (int) $idPendiente,
                (int) $cantidadPendiente
            );
            redirigir_carrito('El producto se agregó al carrito.', 'exito');
        } catch (DomainException $error) {
            redirigir_carrito($error->getMessage(), 'error');
        } catch (Throwable $error) {
            error_log('Error al recuperar el carrito pendiente: ' . $error->getMessage());
            redirigir_carrito('No se pudo agregar el producto al carrito.', 'error');
        }
    }

    redirigir_carrito('El producto ya no está disponible en la cantidad solicitada.', 'error');
}
$advertenciaExistencias = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!token_csrf_cliente_valido(campo_post_cliente('csrf_token'))) {
        http_response_code(403);
        $mensaje = 'La solicitud no es válida. Recarga la página e inténtalo nuevamente.';
        $tipoMensaje = 'error';
    } else {
        $accion = campo_post_cliente('accion');
        $idProducto = filter_var(campo_post_cliente('id_producto'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($idProducto === false) {
            redirigir_carrito('Selecciona un producto válido.', 'error');
        }

        $idProducto = (int) $idProducto;
        $cantidadActual = isset($carrito[$idProducto]) ? $carrito[$idProducto] : 0;

        if ($accion === 'eliminar') {
            if ($cantidadActual === 0) {
                redirigir_carrito('Ese producto ya no está en tu carrito.', 'error');
            }
            try {
                devolver_unidades_reserva(
                    $conexion,
                    (int) $_SESSION['cliente_id'],
                    $idProducto,
                    $cantidadActual
                );
                redirigir_carrito('El producto se eliminó del carrito.', 'exito');
            } catch (DomainException $error) {
                redirigir_carrito($error->getMessage(), 'error');
            } catch (Throwable $error) {
                error_log('Error al liberar unidades del carrito: ' . $error->getMessage());
                redirigir_carrito('No se pudo actualizar el carrito.', 'error');
            }
        }

        if (!in_array($accion, ['agregar', 'aumentar', 'disminuir'], true)) {
            redirigir_carrito('La operación solicitada no es válida.', 'error');
        }

        if ($accion === 'disminuir') {
            if ($cantidadActual === 0) {
                redirigir_carrito('Ese producto ya no está en tu carrito.', 'error');
            }
            try {
                devolver_unidades_reserva(
                    $conexion,
                    (int) $_SESSION['cliente_id'],
                    $idProducto,
                    1
                );
                redirigir_carrito(
                    $cantidadActual === 1
                        ? 'El producto se quitó del carrito al reducir su cantidad a cero.'
                        : 'La cantidad se actualizó.',
                    'exito'
                );
            } catch (DomainException $error) {
                redirigir_carrito($error->getMessage(), 'error');
            } catch (Throwable $error) {
                error_log('Error al reducir una reserva: ' . $error->getMessage());
                redirigir_carrito('No se pudo actualizar el carrito.', 'error');
            }
        }

        $producto = buscar_producto_carrito($conexion, $idProducto);
        if (!$producto) {
            redirigir_carrito('El producto ya no está disponible en el catálogo.', 'error');
        }

        $existencia = (int) $producto['existencia'];
        if ($existencia < 1) {
            redirigir_carrito('Este producto no tiene existencias y no se puede agregar.', 'error');
        }

        $cantidadSolicitada = 1;
        if ($accion === 'agregar') {
            $cantidadSolicitada = cantidad_post_carrito(campo_post_cliente('cantidad'));
            if ($cantidadSolicitada === false) {
                redirigir_carrito('La cantidad debe ser un entero mayor que cero.', 'error');
            }
        } elseif ($cantidadActual === 0) {
            redirigir_carrito('Ese producto ya no está en tu carrito.', 'error');
        }

        try {
            reservar_unidades_cliente(
                $conexion,
                (int) $_SESSION['cliente_id'],
                $idProducto,
                $cantidadSolicitada
            );
            redirigir_carrito('El producto se agregó al carrito.', 'exito');
        } catch (DomainException $error) {
            redirigir_carrito($error->getMessage(), 'error');
        } catch (Throwable $error) {
            error_log('Error al reservar unidades: ' . $error->getMessage());
            redirigir_carrito('No se pudo reservar el producto.', 'error');
        }
    }
}

$mensaje = isset($mensaje) ? $mensaje : '';
$tipoMensaje = isset($tipoMensaje) ? $tipoMensaje : '';
if (isset($_SESSION['mensaje_carrito']) && is_array($_SESSION['mensaje_carrito'])) {
    $mensaje = $_SESSION['mensaje_carrito']['texto'];
    $tipoMensaje = $_SESSION['mensaje_carrito']['tipo'];
    unset($_SESSION['mensaje_carrito']);
}

$productosCarrito = [];
$totalCentavos = 0;
$idProductoConsulta = 0;
$consultaProducto = null;
if ($carrito) {
    $consultaProducto = $conexion->prepare(
        'SELECT id, nombre, precio, existencia, imagen
         FROM productos
         WHERE id = ?
         LIMIT 1'
    );
    if (!$consultaProducto) {
        throw new RuntimeException('No se pudo preparar la consulta del carrito.');
    }
    $consultaProducto->bind_param('i', $idProductoConsulta);

    foreach ($carrito as $idProducto => $cantidad) {
        $idProductoConsulta = $idProducto;
        $consultaProducto->execute();
        $producto = $consultaProducto->get_result()->fetch_assoc();
        if (!$producto) {
            unset($_SESSION['carrito'][$idProducto]);
            $advertenciaExistencias = true;
            continue;
        }

        $precioUnitarioCentavos = precio_carrito_en_centavos($producto['precio']);

        if ($cantidad > 0 && $precioUnitarioCentavos > intdiv(PHP_INT_MAX, $cantidad)) {
            throw new RuntimeException('El importe de un producto excede el límite que puede calcularse.');
        }

        $subtotalCentavos = $precioUnitarioCentavos * $cantidad;
        if ($subtotalCentavos > PHP_INT_MAX - $totalCentavos) {
            throw new RuntimeException('El total del carrito excede el límite que puede calcularse.');
        }
        $totalCentavos += $subtotalCentavos;
        $producto['id'] = (int) $producto['id'];
        $producto['existencia'] = (int) $producto['existencia'];
        $producto['cantidad'] = $cantidad;
        $producto['precio_centavos'] = $precioUnitarioCentavos;
        $producto['subtotal_centavos'] = $subtotalCentavos;
        $productosCarrito[] = $producto;
    }
    $consultaProducto->close();
}

$hayProductos = count($productosCarrito) > 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi carrito | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
    <script src="js/carrito.js" defer></script>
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
        <a class="boton boton-principal" href="index.php#productos">Seguir comprando</a>
    </header>

    <main class="carrito-contenedor">
        <p class="sobretitulo">Chikita Mosha</p>
        <h1 class="carrito-titulo">Mi carrito</h1>

        <?php if ($mensaje !== ''): ?>
            <p class="mensaje-auth-cliente <?= $tipoMensaje === 'exito' ? 'exito-auth-cliente' : 'error-auth-cliente' ?>"
                role="<?= $tipoMensaje === 'exito' ? 'status' : 'alert' ?>">
                <?= escapar_cliente($mensaje) ?>
            </p>
        <?php endif; ?>

        <?php if ($advertenciaExistencias): ?>
            <p class="mensaje-auth-cliente error-auth-cliente" role="status">
                Las existencias cambiaron y el carrito se ajustó a la disponibilidad actual.
            </p>
        <?php endif; ?>

        <?php if (!$hayProductos): ?>
            <section class="carrito-vacio">
                <p>Tu carrito está vacío.</p>
                <a class="boton boton-principal" href="index.php#productos">Explorar productos</a>
            </section>
        <?php else: ?>
            <section class="carrito-lista" aria-label="Productos seleccionados">
                <?php foreach ($productosCarrito as $producto): ?>
                    <article class="carrito-articulo">
                        <?php if (!empty($producto['imagen'])): ?>
                            <img class="carrito-imagen"
                                src="<?= escapar_cliente($producto['imagen']) ?>"
                                alt="<?= escapar_cliente($producto['nombre']) ?>">
                        <?php endif; ?>
                        <div class="carrito-detalle">
                            <h2><?= escapar_cliente($producto['nombre']) ?></h2>
                            <p>Precio unitario: <?= formato_importe_carrito($producto['precio_centavos']) ?></p>
                            <p>Subtotal: <strong><?= formato_importe_carrito($producto['subtotal_centavos']) ?></strong></p>
                            <?php if ($producto['existencia'] < $producto['cantidad']): ?>
                                <p class="carrito-aviso-existencia">
                                    Disponibles actualmente: <?= $producto['existencia'] ?>.
                                    Reduce la cantidad o elimina este producto.
                                </p>
                            <?php else: ?>
                                <p class="carrito-disponibilidad">Existencias: <?= $producto['existencia'] ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="carrito-controles">
                            <div class="carrito-cantidad" aria-label="Cantidad: <?= $producto['cantidad'] ?>">
                                <form method="post" action="carrito.php">
                                    <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">
                                    <input type="hidden" name="accion" value="disminuir">
                                    <input type="hidden" name="id_producto" value="<?= $producto['id'] ?>">
                                    <button type="submit" aria-label="Disminuir cantidad de <?= escapar_cliente($producto['nombre']) ?>">−</button>
                                </form>
                                <span><?= $producto['cantidad'] ?></span>
                                <form method="post" action="carrito.php">
                                    <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">
                                    <input type="hidden" name="accion" value="aumentar">
                                    <input type="hidden" name="id_producto" value="<?= $producto['id'] ?>">
                                    <button type="submit"
                                        aria-label="Aumentar cantidad de <?= escapar_cliente($producto['nombre']) ?>"
                                        <?= $producto['cantidad'] >= $producto['existencia'] ? 'disabled' : '' ?>>+</button>
                                </form>
                            </div>
                            <form class="formulario-eliminar-carrito" method="post" action="carrito.php">
                                <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">
                                <input type="hidden" name="accion" value="eliminar">
                                <input type="hidden" name="id_producto" value="<?= $producto['id'] ?>">
                                <button class="carrito-eliminar" type="button" data-iniciar-confirmacion>
                                    Eliminar
                                </button>
                                <div class="confirmacion-eliminar-carrito" data-confirmacion-eliminar
                                    role="alertdialog" aria-label="Confirmar eliminación" hidden>
                                    <p>¿Estás segura de que deseas eliminar este producto del carrito?</p>
                                    <div class="acciones-confirmacion-carrito">
                                        <button class="boton-cancelar-eliminacion" type="button" data-cancelar-eliminacion>
                                            Cancelar
                                        </button>
                                        <button class="boton-confirmar-eliminacion" type="submit" data-confirmar-eliminacion>
                                            Confirmar
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>

            <section class="carrito-resumen" aria-label="Resumen del carrito">
                <p>Total general <strong><?= formato_importe_carrito($totalCentavos) ?></strong></p>
                <a class="boton boton-principal" href="finalizar_pedido.php">Continuar con el pedido</a>
                <a class="boton boton-principal" href="index.php#productos">Seguir comprando</a>
            </section>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
