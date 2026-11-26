<?php
require_once __DIR__ . '/../includes/reservas.php';

function cargar_categorias_tienda($conexion)
{
    $categorias = [];
    $resultado = $conexion->query('SELECT id, nombre FROM categorias ORDER BY nombre');
    if (!$resultado) {
        throw new RuntimeException('No se pudieron consultar las categorías.');
    }

    while ($categoria = $resultado->fetch_assoc()) {
        $categoria['id'] = (int) $categoria['id'];
        $categoria['slug'] = slug_categoria_tienda($categoria['nombre']);
        $categorias[] = $categoria;
    }
    $prioridadCategorias = [
        'maquillaje' => 0,
        'cocina' => 1,
        'papeleria' => 2,
        'otros' => 3,
    ];
    usort($categorias, function ($primera, $segunda) use ($prioridadCategorias) {
        $prioridadPrimera = isset($prioridadCategorias[$primera['slug']])
            ? $prioridadCategorias[$primera['slug']]
            : 4;
        $prioridadSegunda = isset($prioridadCategorias[$segunda['slug']])
            ? $prioridadCategorias[$segunda['slug']]
            : 4;
        if ($prioridadPrimera === $prioridadSegunda) {
            return strcmp($primera['nombre'], $segunda['nombre']);
        }

        return $prioridadPrimera < $prioridadSegunda ? -1 : 1;
    });

    return $categorias;
}

function slug_categoria_tienda($nombre)
{
    $nombre = mb_strtolower(trim((string) $nombre), 'UTF-8');
    $nombre = strtr($nombre, [
        'á' => 'a',
        'é' => 'e',
        'í' => 'i',
        'ó' => 'o',
        'ú' => 'u',
        'ñ' => 'n',
    ]);

    return trim(preg_replace('/[^a-z0-9]+/', '-', $nombre), '-');
}

function cantidad_articulos_carrito_tienda()
{
    if (!isset($_SESSION['carrito']) || !is_array($_SESSION['carrito'])) {
        return 0;
    }

    $cantidadTotal = 0;
    foreach ($_SESSION['carrito'] as $cantidad) {
        if ((!is_int($cantidad) && !is_string($cantidad))
            || !preg_match('/^[0-9]+$/D', (string) $cantidad)
        ) {
            continue;
        }

        $cantidad = filter_var($cantidad, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($cantidad !== false) {
            $cantidadTotal = min(100, $cantidadTotal + min($cantidad, 100));
        }
    }

    return $cantidadTotal;
}
