<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/tienda.php';
require_once __DIR__ . '/includes/contenido_tienda.php';

$paginaActual = 'formas_pago';
$categoriasTienda = cargar_categorias_tienda($conexion);
$metodosPago = cargar_metodos_pago_publicos($conexion);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Consulta las formas de pago disponibles en la tienda.">
    <title>Formas de pago | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
    <script src="js/navegacion.js" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navegacion_tienda.php'; ?>
    <main class="pagina-informativa">
        <section class="tarjeta-informativa introduccion-informativa">
            <p class="sobretitulo">Información para tu compra</p>
            <h1>Formas de pago</h1>
        </section>
        <section class="lista-metodos-pago" aria-label="Métodos de pago disponibles">
            <?php foreach ($metodosPago as $metodo): ?>
                <article class="tarjeta-informativa metodo-pago-publico">
                    <span class="dato-contacto-icono" aria-hidden="true">♡</span>
                    <h2><?= escapar_cliente($metodo['nombre']) ?></h2>
                    <?php if (trim((string) $metodo['descripcion']) !== ''): ?>
                        <p><?= nl2br(escapar_cliente($metodo['descripcion'])) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    </main>
    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
