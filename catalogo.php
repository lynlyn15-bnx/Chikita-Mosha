<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/tienda.php';

$paginaActual = 'catalogo';
$categoriasTienda = cargar_categorias_tienda($conexion);
$busqueda = isset($_GET['buscar']) && is_string($_GET['buscar'])
    ? mb_substr(trim($_GET['buscar']), 0, 100, 'UTF-8')
    : '';
$idFiltro = 0;
$categoriaSeleccionada = null;
if (isset($_GET['categoria'])) {
    $idFiltro = is_string($_GET['categoria'])
        ? filter_var($_GET['categoria'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    if ($idFiltro === false) {
        http_response_code(404);
        exit('No se encontró la categoría solicitada.');
    }

    foreach ($categoriasTienda as $categoria) {
        if ($categoria['id'] === (int) $idFiltro) {
            $categoriaSeleccionada = $categoria;
            break;
        }
    }
    if (!$categoriaSeleccionada) {
        http_response_code(404);
        exit('No se encontró la categoría solicitada.');
    }
    $idFiltro = (int) $idFiltro;
}

$consultaProductos = $conexion->prepare(
    'SELECT p.id, p.nombre, p.precio, p.imagen, p.existencia,
            c.nombre AS etiqueta, c.id AS categoria_id
     FROM productos p
     INNER JOIN categorias c ON p.id_categoria = c.id
     WHERE (? = 0 OR p.id_categoria = ?)
       AND (? = \'\' OR p.nombre LIKE ?)
     ORDER BY p.id'
);
if (!$consultaProductos) {
    throw new RuntimeException('No se pudo preparar la consulta de productos.');
}
$busquedaLike = '%' . $busqueda . '%';
$consultaProductos->bind_param('iiss', $idFiltro, $idFiltro, $busqueda, $busquedaLike);
$consultaProductos->execute();
$resultadoProductos = $consultaProductos->get_result();
$productos = [];
while ($producto = $resultadoProductos->fetch_assoc()) {
    $producto['categoria'] = slug_categoria_tienda($producto['etiqueta']);
    $productos[] = $producto;
}
$consultaProductos->close();

$tituloCatalogo = $categoriaSeleccionada
    ? $categoriaSeleccionada['nombre']
    : 'Todos los productos';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Explora los productos de <?= escapar_cliente($tituloCatalogo) ?> en Chikita Mosha.">
    <title><?= escapar_cliente($tituloCatalogo) ?> | Chikita Mosha</title>
    <link rel="stylesheet" href="css/estilos.css">
    <script src="js/navegacion.js" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navegacion_tienda.php'; ?>
    <main class="catalogo-pagina">
        <p class="sobretitulo">Chikita Mosha</p>
        <h1><?= escapar_cliente($tituloCatalogo) ?></h1>
        <?php if ($busqueda !== ''): ?>
            <p class="catalogo-busqueda">Resultados para “<?= escapar_cliente($busqueda) ?>”</p>
        <?php endif; ?>
        <p class="catalogo-cantidad"><?= count($productos) ?> productos</p>
        <?php if ($productos): ?>
            <?php require __DIR__ . '/includes/tarjetas_productos.php'; ?>
        <?php else: ?>
            <section class="catalogo-vacio">
                <p>No encontramos productos con esos criterios.</p>
                <?php if ($categoriaSeleccionada): ?>
                    <a class="boton boton-principal" href="catalogo.php?categoria=<?= (int) $categoriaSeleccionada['id'] ?>">
                        Ver toda la categoría
                    </a>
                <?php else: ?>
                    <a class="boton boton-principal" href="catalogo.php">Ver todos los productos</a>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>
    <?php require __DIR__ . '/includes/pie_tienda.php'; ?>
</body>
</html>
