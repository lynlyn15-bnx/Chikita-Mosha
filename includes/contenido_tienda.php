<?php
function cargar_banners_publicos($conexion)
{
    $consulta = $conexion->prepare(
        'SELECT id, titulo, descripcion, texto_boton, imagen, destino_tipo,
                categoria_id, destino_interno
         FROM banners_tienda
         WHERE activo = 1
           AND (inicia_en IS NULL OR inicia_en <= NOW())
           AND (termina_en IS NULL OR termina_en >= NOW())
         ORDER BY orden, id'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudieron preparar los banners de la tienda.');
    }

    $consulta->execute();
    $resultado = $consulta->get_result();
    $banners = [];
    while ($banner = $resultado->fetch_assoc()) {
        if (!preg_match(
            '#^img/Contenido/[a-f0-9]{32}\.(jpg|png|webp)$#D',
            $banner['imagen']
        )) {
            continue;
        }
        $banners[] = $banner;
    }
    $consulta->close();

    return $banners;
}

function ruta_imagen_banner_para_css($ruta)
{
    $ruta = trim((string) $ruta);
    if ($ruta === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:|/)#i', $ruta) === 1) {
        return $ruta;
    }

    return '../' . $ruta;
}

function cargar_negocios_publicos($conexion)
{
    $consulta = $conexion->prepare(
        'SELECT n.id, n.nombre, n.logotipo, n.descripcion, n.direccion,
                n.telefono, n.whatsapp, n.horario, n.mapa_url,
                f.id AS fotografia_id, f.ruta AS fotografia_ruta
         FROM negocios_tienda AS n
         LEFT JOIN fotografias_negocio AS f ON f.negocio_id = n.id
         WHERE n.activo = 1
         ORDER BY n.id, f.orden, f.id'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudieron preparar los negocios de la tienda.');
    }

    $consulta->execute();
    $resultado = $consulta->get_result();
    $negocios = [];
    while ($fila = $resultado->fetch_assoc()) {
        $id = (int) $fila['id'];
        if (!isset($negocios[$id])) {
            $negocios[$id] = [
                'id' => $id,
                'nombre' => $fila['nombre'],
                'logotipo' => $fila['logotipo'],
                'descripcion' => $fila['descripcion'],
                'direccion' => $fila['direccion'],
                'telefono' => $fila['telefono'],
                'whatsapp' => $fila['whatsapp'],
                'horario' => $fila['horario'],
                'mapa_url' => $fila['mapa_url'],
                'fotografias' => [],
            ];
        }
        if ($fila['fotografia_id'] !== null) {
            $negocios[$id]['fotografias'][] = $fila['fotografia_ruta'];
        }
    }
    $consulta->close();

    return array_values($negocios);
}

function formatear_texto_publico_negocio($texto)
{
    return str_replace(
        ['Lomas de Tecamac', 'Estado de Mexico', 'y mas.'],
        ['Lomas de Tecámac', 'Estado de México', 'y más.'],
        (string) $texto
    );
}

function cargar_metodos_pago_publicos($conexion)
{
    $consulta = $conexion->prepare(
        'SELECT nombre, descripcion
         FROM metodos_pago_tienda
         WHERE activo = 1
         ORDER BY orden, id'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudieron preparar los métodos de pago.');
    }

    $consulta->execute();
    $resultado = $consulta->get_result();
    $metodos = [];
    while ($metodo = $resultado->fetch_assoc()) {
        $metodos[] = $metodo;
    }
    $consulta->close();

    return $metodos;
}

function cargar_temporada_publica($conexion, $id)
{
    $tipoTemporada = 'temporada';
    $consulta = $conexion->prepare(
        'SELECT id, titulo, descripcion, imagen
         FROM banners_tienda
         WHERE id = ?
           AND destino_tipo = ?
           AND activo = 1
           AND (inicia_en IS NULL OR inicia_en <= NOW())
           AND (termina_en IS NULL OR termina_en >= NOW())
         LIMIT 1'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo preparar la temporada solicitada.');
    }

    $consulta->bind_param('is', $id, $tipoTemporada);
    $consulta->execute();
    $temporada = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    return $temporada;
}

function cargar_productos_temporada_publicos($conexion, $id)
{
    $consulta = $conexion->prepare(
        'SELECT p.id, p.nombre, p.precio, p.imagen, p.existencia,
                c.nombre AS etiqueta, c.id AS categoria_id
         FROM productos_temporada AS pt
         INNER JOIN productos AS p ON p.id = pt.producto_id
         INNER JOIN categorias AS c ON c.id = p.id_categoria
         WHERE pt.banner_id = ?
         ORDER BY p.id'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudieron preparar los productos de la temporada.');
    }

    $consulta->bind_param('i', $id);
    $consulta->execute();
    $resultado = $consulta->get_result();
    $productos = [];
    while ($producto = $resultado->fetch_assoc()) {
        $producto['categoria'] = slug_categoria_tienda($producto['etiqueta']);
        $productos[] = $producto;
    }
    $consulta->close();

    return $productos;
}

function temporada_tiene_productos_publicos($conexion, $id)
{
    $consulta = $conexion->prepare(
        'SELECT 1
         FROM productos_temporada AS pt
         INNER JOIN productos AS p ON p.id = pt.producto_id
         WHERE pt.banner_id = ?
           AND p.existencia > 0
         LIMIT 1'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo comprobar los productos de la temporada.');
    }
    $consulta->bind_param('i', $id);
    $consulta->execute();
    $tieneProductos = $consulta->get_result()->num_rows > 0;
    $consulta->close();

    return $tieneProductos;
}

function enlace_banner_publico($banner, $conexion = null)
{
    if ($banner['destino_tipo'] === 'temporada' && (int) $banner['id'] > 0) {
        return 'temporada.php?id=' . (int) $banner['id'];
    }
    if ($banner['destino_tipo'] === 'categoria'
        && (int) $banner['categoria_id'] > 0
    ) {
        return 'catalogo.php?categoria=' . (int) $banner['categoria_id'];
    }
    if ($banner['destino_tipo'] === 'interno'
        && is_string($banner['destino_interno'])
        && preg_match(
            '/^(index|catalogo|nosotros|contacto|negocios|formas_pago|quejas_cliente)\.php(?:#[A-Za-z0-9_-]+)?$/D',
            $banner['destino_interno']
        ) === 1
    ) {
        return $banner['destino_interno'];
    }

    return 'catalogo.php';
}

function url_mapa_publica_valida($url)
{
    $partes = is_string($url) ? parse_url($url) : false;
    return is_array($partes)
        && isset($partes['scheme'], $partes['host'])
        && strtolower($partes['scheme']) === 'https'
        && in_array(strtolower($partes['host']), [
            'maps.app.goo.gl',
            'maps.google.com',
            'google.com',
            'www.google.com',
            'www.openstreetmap.org',
        ], true);
}