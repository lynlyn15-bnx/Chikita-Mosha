<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/tienda.php';
require_once __DIR__ . '/includes/contenido_tienda.php';
require_once __DIR__ . '/configuracion_whatsapp.php';

$paginaActual = 'contacto';
$categoriasTienda = cargar_categorias_tienda($conexion);
$negocios = cargar_negocios_publicos($conexion);
$enlaceWhatsAppContacto = enlace_whatsapp_publico();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Contacto de Chikita Mosha.">
    <title>Contacto | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
    <script src="js/navegacion.js" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navegacion_tienda.php'; ?>
    <main class="pagina-informativa contacto-pagina">
        <section class="tarjeta-informativa introduccion-informativa">
            <h1>Contacto</h1>
            <p><a href="tel:5530327808">5530327808</a></p>
            <?php if ($enlaceWhatsAppContacto !== ''): ?>
                <p>
                    <a class="boton boton-principal" href="<?= escapar_cliente($enlaceWhatsAppContacto) ?>"
                        target="_blank" rel="noopener noreferrer">Escribir por WhatsApp</a>
                </p>
                <p class="ayuda-configuracion">Número temporal de pruebas escolares; se sustituirá por el definitivo del negocio.</p>
            <?php endif; ?>
        </section>
    </main>
    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
