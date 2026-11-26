<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/tienda.php';
require_once __DIR__ . '/includes/contenido_tienda.php';

$bannersPortada = cargar_banners_publicos($conexion);
$categoriasTienda = cargar_categorias_tienda($conexion);
$paginaActual = 'inicio';

$consultaProductos = $conexion->prepare(
    'SELECT p.id, p.nombre, p.precio, p.imagen, p.existencia,
            c.nombre AS etiqueta, c.id AS categoria_id
     FROM productos p
     INNER JOIN categorias c ON p.id_categoria = c.id
     ORDER BY p.id'
);
if (!$consultaProductos) {
    throw new RuntimeException('No se pudo preparar la consulta de productos.');
}
$consultaProductos->execute();
$resultado = $consultaProductos->get_result();
$productos = [];
while ($producto = $resultado->fetch_assoc()) {
    $producto['categoria'] = slug_categoria_tienda($producto['etiqueta']);
    $productos[] = $producto;
}
$consultaProductos->close();

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Descubre maquillaje, papelería, artículos de cocina y más en Chikita Mosha.">
    <title>Chikita Mosha | Cositas lindas para ti</title>
    <link rel="stylesheet" href="css/estilos.css">
    <script src="js/navegacion.js" defer></script>
    <script src="js/inicio.js" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navegacion_tienda.php'; ?>

    <main>
        <section class="portada" id="inicio" aria-label="Banners de temporada">
            <?php if ($bannersPortada): ?>
                <div class="portada-carrusel" data-carrusel aria-roledescription="carrusel">
                    <div class="portada-diapositivas" aria-live="polite">
                        <?php foreach ($bannersPortada as $indice => $banner): ?>
                            <article class="portada-diapositiva <?= $indice === 0 ? 'activa' : '' ?>"
                                data-diapositiva aria-hidden="<?= $indice === 0 ? 'false' : 'true' ?>"
                                <?= $indice === 0 ? '' : 'hidden' ?>
                                style="--imagen-portada: url('<?= escapar_cliente(ruta_imagen_banner_para_css($banner['imagen'])) ?>')">
                                <div class="portada-contenido">
                                    <p class="sobretitulo">Chikita Mosha</p>
                                    <h1><?= escapar_cliente($banner['titulo']) ?></h1>
                                    <?php if (trim((string) $banner['descripcion']) !== ''): ?>
                                        <p class="portada-texto"><?= nl2br(escapar_cliente($banner['descripcion'])) ?></p>
                                    <?php endif; ?>
                                    <a class="boton boton-principal" href="<?= escapar_cliente(enlace_banner_publico($banner, $conexion)) ?>">
                                        <?= escapar_cliente($banner['texto_boton']) ?> <span aria-hidden="true">→</span>
                                    </a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($bannersPortada) > 1): ?>
                        <button class="carrusel-flecha carrusel-anterior" type="button"
                            aria-label="Mostrar banner anterior" data-carrusel-anterior>‹</button>
                        <button class="carrusel-flecha carrusel-siguiente" type="button"
                            aria-label="Mostrar banner siguiente" data-carrusel-siguiente>›</button>
                        <div class="carrusel-indicadores" role="group" aria-label="Elegir banner">
                            <?php foreach ($bannersPortada as $indice => $banner): ?>
                                <button type="button" data-carrusel-ir="<?= $indice ?>"
                                    aria-label="Mostrar banner <?= $indice + 1 ?>"
                                    aria-current="<?= $indice === 0 ? 'true' : 'false' ?>"></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="portada-vacia">
                    <p class="sobretitulo">Temporadas y novedades</p>
                    <h1>Chikita <span>Mosha</span></h1>
                    <p>Un espacio para la próxima imagen de temporada.</p>
                </div>
            <?php endif; ?>
        </section>

        <section class="categorias seccion" id="categorias">
            <div class="titulo-categorias">
                <span aria-hidden="true">♡</span>
                <h2>Categorías</h2>
                <span aria-hidden="true">♡</span>
            </div>
            <div class="categorias-lista">
                <?php foreach ($categoriasTienda as $categoria): ?>
                    <a class="categoria" href="catalogo.php?categoria=<?= (int) $categoria['id'] ?>">
                        <span class="categoria-icono" aria-hidden="true">
                            <svg viewBox="0 0 48 48">
                                <use href="img/identidad/iconos-categorias.svg#<?= escapar_cliente($categoria['slug']) ?>"></use>
                            </svg>
                        </span>
                        <span><?= escapar_cliente($categoria['nombre']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="productos seccion" id="productos">
            <div class="titulo-productos">
                <h2><span aria-hidden="true">☆</span> Nuestros Productos</h2>
                <span class="linea-titulo" aria-hidden="true"></span>
                <button class="ver-todos" type="button" data-filtro="todos">Ver todos <span aria-hidden="true">→</span></button>
            </div>
            <div class="filtros" role="group" aria-label="Filtrar productos por categoría">
                <button class="filtro activo" type="button" data-filtro="todos" aria-pressed="true">Todo</button>
                <?php foreach ($categoriasTienda as $categoria): ?>
                    <button class="filtro" type="button" data-filtro="<?= escapar_cliente($categoria['slug']) ?>"
                        aria-pressed="false">
                        <span class="filtro-icono" aria-hidden="true">
                            <svg viewBox="0 0 48 48">
                                <use href="img/identidad/iconos-categorias.svg#<?= escapar_cliente($categoria['slug']) ?>"></use>
                            </svg>
                        </span>
                        <?= escapar_cliente($categoria['nombre']) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <?php require __DIR__ . '/includes/tarjetas_productos.php'; ?>
            <p class="nota-precios">La disponibilidad se basa en las existencias registradas.</p>
        </section>

        <section class="historia seccion" id="historia">
            <span class="historia-corazon" aria-hidden="true">♡</span>
            <div>
                <p class="sobretitulo">Hecho con mucho cariño</p>
                <h2>¡Qué bonito que estés aquí!</h2>
                <p>Chikita Mosha es una tiendita llena de detalles para hacer más lindo tu día.</p>
                <a class="boton boton-principal" href="nosotros.php">Conoce nuestra historia</a>
            </div>
            <span class="historia-estrellas" aria-hidden="true">✦ ✧</span>
        </section>
    </main>

    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
