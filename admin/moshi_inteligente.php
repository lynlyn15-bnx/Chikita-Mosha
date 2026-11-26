<?php
require_once __DIR__ . '/require_admin.php';
define('MOSHI_ADMIN_SOLO_LOGICA', true);
require_once __DIR__ . '/moshi_recomendaciones.php';

$periodoSolicitado = isset($_GET['periodo']) && is_string($_GET['periodo'])
    ? $_GET['periodo']
    : '30';
if (!moshi_admin_periodo_valido($periodoSolicitado)) {
    $periodoSolicitado = '30';
}

$errorAnalisis = '';
$analisis = null;
try {
    $analisis = moshi_admin_analizar($conexion, $periodoSolicitado);
} catch (Throwable $error) {
    error_log('Error al renderizar Moshi inteligente: ' . $error->getMessage());
    $errorAnalisis = 'No se pudo generar el análisis en este momento. Inténtalo nuevamente.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Moshi inteligente | Administración Chikita Mosha</title>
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
            <a class="activo" href="moshi_inteligente.php" aria-current="page"><span aria-hidden="true">✧</span> Moshi inteligente</a>
            <a href="quejas.php"><span aria-hidden="true">✉</span> Quejas y sugerencias</a>
            <a href="contenido.php"><span aria-hidden="true">✦</span> Contenido de la tienda</a>
        </nav>
        <a class="enlace-tienda" href="../index.php">← Volver a la tienda</a>
    </aside>

    <div class="admin-principal">
        <header class="barra-panel barra-admin">
            <div>
                <p class="sobretitulo">Análisis basado en datos reales</p>
                <h1>Moshi inteligente</h1>
            </div>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                <button class="boton boton-secundario" type="submit">Cerrar sesión <span aria-hidden="true">↗</span></button>
            </form>
        </header>

        <main class="contenido-admin">
            <?php if ($errorAnalisis !== ''): ?>
                <p class="mensaje mensaje-error" role="alert"><?= escapar_admin($errorAnalisis) ?></p>
            <?php else: ?>
                <p class="mensaje">
                    Moshi separa los datos consultados de sus sugerencias. No modifica precios, existencias, pedidos,
                    clientes ni promociones. Las recomendaciones requieren revisión y decisión de la administradora.
                </p>

                <section class="tarjeta-admin" aria-labelledby="titulo-periodo">
                    <div class="encabezado-seccion">
                        <div>
                            <p class="sobretitulo">Periodo de análisis</p>
                            <h2 id="titulo-periodo">Datos consultados</h2>
                        </div>
                    </div>
                    <form class="filtros-productos" method="get" action="moshi_inteligente.php">
                        <div>
                            <label for="periodo">Periodo</label>
                            <select id="periodo" name="periodo">
                                <?php foreach (moshi_admin_periodos() as $clave => $etiqueta): ?>
                                    <option value="<?= escapar_admin($clave) ?>"
                                        <?= $clave === $analisis['periodo']['clave'] ? 'selected' : '' ?>>
                                        <?= escapar_admin($etiqueta) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="boton boton-principal" type="submit">Analizar</button>
                    </form>
                    <p class="mensaje">
                        Periodo aplicado: <?= escapar_admin($analisis['periodo']['texto']) ?>.
                        Pedidos confirmados: <?= (int) $analisis['resumen']['pedidos_confirmados'] ?>.
                        Unidades registradas: <?= (int) $analisis['resumen']['unidades_confirmadas'] ?>.
                        Importe registrado: <?= escapar_admin(moshi_admin_formato_importe($analisis['resumen']['importe_registrado'])) ?>.
                    </p>
                    <p class="mensaje">
                        El importe registrado incluye pendientes y pagados. No equivale a dinero cobrado.
                        Líneas de detalle analizadas: <?= (int) $analisis['precios']['lineas'] ?>.
                        Líneas con precio histórico distinto al precio actual:
                        <?= (int) $analisis['precios']['precios_distintos'] ?>.
                    </p>
                </section>

                <section class="tarjeta-admin" aria-labelledby="titulo-estados">
                    <div class="encabezado-seccion">
                        <div>
                            <p class="sobretitulo">Datos reales</p>
                            <h2 id="titulo-estados">Estado de los pedidos</h2>
                        </div>
                    </div>
                    <div class="tabla-contenedor">
                        <table class="tabla-productos">
                            <thead>
                                <tr>
                                    <th>Estado</th>
                                    <th>Pedidos</th>
                                    <th>Importe</th>
                                    <th>Significado</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($analisis['estados'] as $estado): ?>
                                    <tr>
                                        <td><?= escapar_admin($estado['etiqueta']) ?></td>
                                        <td><?= (int) $estado['pedidos'] ?></td>
                                        <td><?= escapar_admin(moshi_admin_formato_importe($estado['importe'])) ?></td>
                                        <td><?= escapar_admin($estado['significado']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="tarjeta-admin" aria-labelledby="titulo-movimiento">
                    <div class="encabezado-seccion">
                        <div>
                            <p class="sobretitulo">Datos reales</p>
                            <h2 id="titulo-movimiento">Productos con movimiento registrado</h2>
                        </div>
                    </div>
                    <?php if (!$analisis['productos_con_movimiento']): ?>
                        <p class="mensaje">No hay productos con pedidos confirmados en el periodo seleccionado.</p>
                    <?php else: ?>
                        <div class="tabla-contenedor">
                            <table class="tabla-productos">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>Categoría</th>
                                        <th>Unidades (pend/pag)</th>
                                        <th>Pedidos</th>
                                        <th>Importe registrado</th>
                                        <th>Precio actual</th>
                                        <th>Existencias</th>
                                        <th>Última fecha</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($analisis['productos_con_movimiento'] as $producto): ?>
                                        <tr>
                                            <td><?= escapar_admin($producto['nombre']) ?></td>
                                            <td><?= escapar_admin($producto['categoria']) ?></td>
                                            <td>
                                                <?= (int) $producto['unidades'] ?>
                                                (<?= (int) $producto['unidades_pendientes'] ?>/<?= (int) $producto['unidades_pagadas'] ?>)
                                            </td>
                                            <td><?= (int) $producto['pedidos'] ?></td>
                                            <td>
                                                <?= escapar_admin(moshi_admin_formato_importe($producto['importe_registrado'])) ?>
                                                <small>
                                                    (<?= escapar_admin(moshi_admin_formato_importe($producto['importe_pendiente'])) ?>
                                                    / <?= escapar_admin(moshi_admin_formato_importe($producto['importe_pagado'])) ?>)
                                                </small>
                                            </td>
                                            <td><?= escapar_admin(moshi_admin_formato_importe($producto['precio_actual'])) ?></td>
                                            <td><?= (int) $producto['stock_actual'] ?></td>
                                            <td><?= escapar_admin($producto['ultima_fecha'] !== '' ? $producto['ultima_fecha'] : 'Sin fecha') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="tarjeta-admin" aria-labelledby="titulo-sin-movimiento">
                    <div class="encabezado-seccion">
                        <div>
                            <p class="sobretitulo">Datos reales</p>
                            <h2 id="titulo-sin-movimiento">Productos sin movimiento confirmado</h2>
                        </div>
                    </div>
                    <p class="mensaje">
                        Total en el periodo: <?= count($analisis['productos_sin_movimiento']) ?> productos.
                        Existencias reunidas: <?= (int) $analisis['resumen']['unidades_en_productos_sin_movimiento'] ?> unidades.
                        Se muestran los primeros 8 ordenados por existencias.
                    </p>
                    <?php if (!$analisis['productos_sin_movimiento']): ?>
                        <p class="mensaje">Todos los productos tienen pedidos confirmados en el periodo.</p>
                    <?php else: ?>
                        <div class="tabla-contenedor">
                            <table class="tabla-productos">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>Categoría</th>
                                        <th>Existencias</th>
                                        <th>Precio actual</th>
                                        <th>Unidades confirmadas</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (array_slice($analisis['productos_sin_movimiento'], 0, 8) as $producto): ?>
                                        <tr>
                                            <td><?= escapar_admin($producto['nombre']) ?></td>
                                            <td><?= escapar_admin($producto['categoria']) ?></td>
                                            <td><?= (int) $producto['stock_actual'] ?></td>
                                            <td><?= escapar_admin(moshi_admin_formato_importe($producto['precio_actual'])) ?></td>
                                            <td><?= (int) $producto['unidades'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="tarjeta-admin" aria-labelledby="titulo-combinaciones">
                    <div class="encabezado-seccion">
                        <div>
                            <p class="sobretitulo">Datos reales</p>
                            <h2 id="titulo-combinaciones">Combinaciones observadas</h2>
                        </div>
                    </div>
                    <p class="mensaje">
                        Pedidos confirmados con más de un producto distinto:
                        <?= (int) $analisis['combinaciones']['pedidos_multi_producto'] ?>.
                    </p>
                    <?php if (!$analisis['combinaciones']['pares']): ?>
                        <p class="mensaje">No hay pares de productos comprados juntos en el periodo.</p>
                    <?php else: ?>
                        <div class="tabla-contenedor">
                            <table class="tabla-productos">
                                <thead>
                                    <tr>
                                        <th>Combinación</th>
                                        <th>Pedidos</th>
                                        <th>Unidades</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($analisis['combinaciones']['pares'] as $par): ?>
                                        <tr>
                                            <td><?= escapar_admin($par['producto_a'] . ' + ' . $par['producto_b']) ?></td>
                                            <td><?= (int) $par['pedidos'] ?></td>
                                            <td><?= (int) $par['unidades'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="tarjeta-admin" aria-labelledby="titulo-sugerencias">
                    <div class="encabezado-seccion">
                        <div>
                            <p class="sobretitulo">Sugerencias de Moshi</p>
                            <h2 id="titulo-sugerencias">Recomendaciones para revisar</h2>
                        </div>
                    </div>
                    <p class="mensaje">
                        Cada sugerencia indica los datos que la respaldan, por qué aparece y qué debe revisar la
                        administradora antes de aplicarla. Ninguna se ejecuta automáticamente.
                    </p>
                </section>

                <?php foreach ($analisis['recomendaciones'] as $recomendacion): ?>
                    <article class="tarjeta-admin">
                        <div class="encabezado-seccion">
                            <div>
                                <p class="sobretitulo">Sugerencia</p>
                                <h2><?= escapar_admin($recomendacion['titulo']) ?></h2>
                            </div>
                        </div>
                        <p><strong>Datos que la respaldan:</strong> <?= escapar_admin($recomendacion['respaldo']) ?></p>
                        <p><strong>Por qué la menciona Moshi:</strong> <?= escapar_admin($recomendacion['por_que']) ?></p>
                        <p><strong>Qué propone:</strong> <?= escapar_admin($recomendacion['recomendacion']) ?></p>
                        <p><strong>Revisa antes de aplicar:</strong> <?= escapar_admin($recomendacion['revision']) ?></p>
                    </article>
                <?php endforeach; ?>

                <section class="tarjeta-admin" aria-labelledby="titulo-limitaciones">
                    <div class="encabezado-seccion">
                        <div>
                            <p class="sobretitulo">Lectura responsable</p>
                            <h2 id="titulo-limitaciones">Limitaciones de este análisis</h2>
                        </div>
                    </div>
                    <ul>
                        <?php foreach ($analisis['limitaciones'] as $limitacion): ?>
                            <li><?= escapar_admin($limitacion) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
