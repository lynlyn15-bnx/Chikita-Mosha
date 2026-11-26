<?php
require_once __DIR__ . '/cliente_auth.php';
require_once __DIR__ . '/includes/contenido_tienda.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function responder_moshi($estado, $respuesta)
{
    http_response_code($estado);
    echo json_encode(
        $respuesta,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function consultar_datos_negocio_moshi($conexion)
{
    $consulta = $conexion->prepare(
        'SELECT nombre, descripcion, direccion, telefono, horario, mapa_url
         FROM negocios_tienda
         WHERE activo = 1
         ORDER BY id'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo preparar la consulta pública del negocio.');
    }
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudo consultar la información pública del negocio.');
    }

    $resultado = $consulta->get_result();
    $negocios = [];
    while ($negocio = $resultado->fetch_assoc()) {
        foreach (['descripcion', 'direccion'] as $campo) {
            $negocio[$campo] = formatear_texto_publico_negocio($negocio[$campo]);
        }
        $negocios[] = $negocio;
    }
    $consulta->close();

    return $negocios;
}

function respuesta_contacto_moshi($negocios, $mensaje, $configuracion)
{
    if (!$negocios) {
        return ['message' => 'La información de contacto no está disponible en este momento.', 'links' => []];
    }

    $texto = [];
    $pregunta = mb_strtolower($mensaje, 'UTF-8');
    $preguntaUbicacion = preg_match('/\b(direcci[oó]n|ubicaci[oó]n|d[oó]nde|mapa|llegar)\b/u', $pregunta) === 1;
    $preguntaHorario = preg_match('/\b(horario|abren|abierto|cierran)\b/u', $pregunta) === 1;
    $preguntaTelefono = preg_match('/\b(tel[eé]fono|llamar|contacto)\b/u', $pregunta) === 1;

    foreach ($negocios as $negocio) {
        $datosNegocio = [];
        $nombre = trim((string) $negocio['nombre']);
        if ($nombre !== '') {
            $datosNegocio[] = $nombre;
        }
        if ($preguntaUbicacion && trim((string) $negocio['direccion']) !== '') {
            $datosNegocio[] = 'Dirección: ' . $negocio['direccion'];
        }
        if ($preguntaHorario && trim((string) $negocio['horario']) !== '') {
            $datosNegocio[] = 'Horario: ' . $negocio['horario'];
        }
        if ($preguntaTelefono && trim((string) $negocio['telefono']) !== '') {
            $datosNegocio[] = 'Teléfono: ' . $negocio['telefono'];
        }
        if (!$preguntaUbicacion && !$preguntaHorario && !$preguntaTelefono
            && trim((string) $negocio['descripcion']) !== ''
        ) {
            $datosNegocio[] = $negocio['descripcion'];
        }

        if (count($datosNegocio) === 1 && $nombre !== '') {
            foreach (['direccion' => 'Dirección', 'horario' => 'Horario', 'telefono' => 'Teléfono'] as $campo => $etiqueta) {
                if (trim((string) $negocio[$campo]) !== '') {
                    $datosNegocio[] = $etiqueta . ': ' . $negocio[$campo];
                }
            }
        }

        if ($datosNegocio) {
            $texto[] = implode("\n", $datosNegocio);
        }
    }

    $enlaces = [];
    if (isset($configuracion['ubicacion']['latitud'], $configuracion['ubicacion']['longitud'])) {
        $latitud = (float) $configuracion['ubicacion']['latitud'];
        $longitud = (float) $configuracion['ubicacion']['longitud'];
        if ($latitud >= -90 && $latitud <= 90 && $longitud >= -180 && $longitud <= 180) {
            $enlaces[] = [
                'label' => 'Obtener indicaciones en Google Maps',
                'url' => 'https://www.google.com/maps/dir/?api=1&destination='
                    . rawurlencode($latitud . ',' . $longitud),
            ];
        }
    }

    return [
        'message' => $texto
            ? implode("\n", $texto)
            : 'No hay información pública configurada para responder esa pregunta.',
        'links' => $enlaces,
    ];
}

function consultar_metodos_pago_moshi($conexion)
{
    $consulta = $conexion->prepare(
        'SELECT nombre, descripcion
         FROM metodos_pago_tienda
         WHERE activo = 1
         ORDER BY orden, id'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo preparar la consulta de métodos de pago.');
    }
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudieron consultar los métodos de pago.');
    }

    $resultado = $consulta->get_result();
    $metodos = [];
    while ($metodo = $resultado->fetch_assoc()) {
        $detalle = trim((string) $metodo['descripcion']);
        $metodos[] = trim($metodo['nombre']) . ($detalle !== '' ? ': ' . $detalle : '');
    }
    $consulta->close();

    return $metodos;
}

function normalizar_texto_busqueda_moshi($texto)
{
    $texto = mb_strtolower(trim((string) $texto), 'UTF-8');

    return strtr($texto, [
        'á' => 'a',
        'é' => 'e',
        'í' => 'i',
        'ó' => 'o',
        'ú' => 'u',
        'ü' => 'u',
    ]);
}

function singularizar_termino_moshi($termino)
{
    if (preg_match('/(?:aje|eje|oje|uje)s$/u', $termino) === 1) {
        return substr($termino, 0, -1);
    }
    if (preg_match('/[bcdfghjklmnñpqrstvwxyz]es$/u', $termino) === 1) {
        return substr($termino, 0, -2);
    }
    if (strlen($termino) > 3 && substr($termino, -1) === 's') {
        return substr($termino, 0, -1);
    }

    return $termino;
}

function variaciones_termino_moshi($termino)
{
    if (in_array($termino, ['labial', 'labio', 'lip'], true)) {
        return ['labial', 'lip'];
    }

    return [$termino];
}

function buscar_coincidencias_termino_moshi($consulta, $termino)
{
    $busqueda = '%' . $termino . '%';
    $consulta->bind_param('sss', $busqueda, $busqueda, $busqueda);
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudieron consultar los productos.');
    }

    $resultado = $consulta->get_result();
    $productos = [];
    while ($producto = $resultado->fetch_assoc()) {
        $idProducto = (int) $producto['id'];
        $producto['id'] = $idProducto;
        $producto['categoria_id'] = (int) $producto['categoria_id'];
        $producto['existencia'] = max(0, (int) $producto['existencia']);
        $producto['descripcion'] = trim((string) $producto['descripcion']);
        $productos[$idProducto] = $producto;
    }

    return $productos;
}

function buscar_productos_moshi($conexion, $mensaje)
{
    $textoNormalizado = normalizar_texto_busqueda_moshi($mensaje);
    $palabras = preg_split('/[^\p{L}\p{N}]+/u', $textoNormalizado, -1, PREG_SPLIT_NO_EMPTY);
    $ignoradas = [
        'cuanto', 'cuantos', 'cuantas', 'cuesta', 'cuestan', 'precio', 'precios', 'costar',
        'producto', 'productos', 'tienes', 'tienen', 'tiene', 'hay', 'estan', 'esta',
        'disponible', 'disponibles', 'disponibilidad', 'existencia', 'existencias', 'stock',
        'busco', 'buscar', 'quiero', 'quisiera', 'necesito', 'saber', 'dime', 'muestrame',
        'venden', 'vender', 'ofrecen', 'manejan', 'que', 'cual', 'cuales', 'es', 'son',
        'de', 'del', 'la', 'el', 'los', 'las', 'un', 'una', 'unos', 'unas', 'por', 'favor',
        'me', 'en', 'para', 'con', 'a', 'y', 'categoria', 'determinada', 'determinado',
        'tipo', 'tipos',
    ];
    $terminosMostrados = [];
    $gruposTerminos = [];
    foreach ($palabras as $palabra) {
        if (mb_strlen($palabra, 'UTF-8') <= 1 || in_array($palabra, $ignoradas, true)) {
            continue;
        }

        $termino = singularizar_termino_moshi($palabra);
        if (in_array($termino, $ignoradas, true)) {
            continue;
        }
        $variaciones = variaciones_termino_moshi($termino);
        $claveGrupo = implode('|', $variaciones);
        if (!isset($gruposTerminos[$claveGrupo])) {
            $terminosMostrados[] = $palabra;
            $gruposTerminos[$claveGrupo] = $variaciones;
        }
        if (count($gruposTerminos) >= 5) {
            break;
        }
    }

    if (!$gruposTerminos) {
        return [
            'consulta' => '',
            'termino_principal' => '',
            'productos' => [],
            'coincidencia_exacta' => false,
            'hay_mas' => false,
            'total' => 0,
            'disponibles' => 0,
            'categoria_id' => 0,
            'categoria' => '',
        ];
    }

    $consulta = $conexion->prepare(
        'SELECT p.id, p.nombre, p.descripcion, p.precio, p.existencia,
                c.id AS categoria_id, c.nombre AS categoria
         FROM productos AS p
         INNER JOIN categorias AS c ON c.id = p.id_categoria
         WHERE p.nombre LIKE ?
            OR COALESCE(p.descripcion, \'\') LIKE ?
            OR c.nombre LIKE ?
         ORDER BY p.existencia DESC, p.nombre, p.id
         LIMIT 100'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo preparar la búsqueda pública de productos.');
    }

    $coincidenciasPorTermino = [];
    foreach ($gruposTerminos as $variaciones) {
        $coincidencias = [];
        foreach ($variaciones as $variacion) {
            $coincidencias += buscar_coincidencias_termino_moshi($consulta, $variacion);
        }
        $coincidenciasPorTermino[] = $coincidencias;
    }
    $consulta->close();

    $coincidenciasExactas = $coincidenciasPorTermino[0];
    foreach (array_slice($coincidenciasPorTermino, 1) as $coincidencias) {
        $coincidenciasExactas = array_intersect_key($coincidenciasExactas, $coincidencias);
    }

    $coincidenciasRelacionadas = [];
    if (!$coincidenciasExactas && count($coincidenciasPorTermino) > 1) {
        foreach ($coincidenciasPorTermino as $coincidencias) {
            if (count($coincidencias) > count($coincidenciasRelacionadas)) {
                $coincidenciasRelacionadas = $coincidencias;
            }
        }
    }

    $coincidenciasFinales = $coincidenciasExactas ?: $coincidenciasRelacionadas;
    $productos = array_values($coincidenciasFinales);
    usort($productos, function ($primero, $segundo) {
        if ($primero['existencia'] !== $segundo['existencia']) {
            return $primero['existencia'] > $segundo['existencia'] ? -1 : 1;
        }

        return strcmp($primero['nombre'], $segundo['nombre']);
    });

    $categoriaIds = [];
    $nombresCategorias = [];
    $productosDisponibles = 0;
    foreach ($productos as $producto) {
        $categoriaIds[$producto['categoria_id']] = true;
        $nombresCategorias[$producto['categoria']] = true;
        if ($producto['existencia'] > 0) {
            $productosDisponibles++;
        }
    }
    $categoriaUnica = count($categoriaIds) === 1
        ? (int) array_key_first($categoriaIds)
        : 0;
    $nombreCategoriaUnica = count($nombresCategorias) === 1
        ? (string) array_key_first($nombresCategorias)
        : '';

    return [
        'consulta' => implode(' ', $terminosMostrados),
        'termino_principal' => isset($gruposTerminos[array_key_first($gruposTerminos)][0])
            ? $gruposTerminos[array_key_first($gruposTerminos)][0]
            : '',
        'productos' => array_slice($productos, 0, 8),
        'coincidencia_exacta' => (bool) $coincidenciasExactas,
        'hay_mas' => count($productos) > 8,
        'total' => count($productos),
        'disponibles' => $productosDisponibles,
        'categoria_id' => $categoriaUnica,
        'categoria' => $nombreCategoriaUnica,
    ];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_moshi(405, ['message' => 'Método no permitido.']);
}

$tokenCsrf = campo_post_cliente('csrf_token');
if (!token_csrf_cliente_valido($tokenCsrf)) {
    responder_moshi(403, ['message' => 'La sesión expiró. Recarga la página e inténtalo nuevamente.']);
}

$mensaje = trim(campo_post_cliente('message'));
if ($mensaje === '' || mb_strlen($mensaje, 'UTF-8') > 500) {
    responder_moshi(422, ['message' => 'Escribe una pregunta de hasta 500 caracteres.']);
}

$ahora = time();
$solicitudesRecientes = isset($_SESSION['moshi_solicitudes'])
    && is_array($_SESSION['moshi_solicitudes'])
    ? array_values(array_filter(
        $_SESSION['moshi_solicitudes'],
        function ($marcaTiempo) use ($ahora) {
            return is_int($marcaTiempo) && $marcaTiempo > $ahora - 60;
        }
    ))
    : [];
if (count($solicitudesRecientes) >= 12) {
    responder_moshi(429, ['message' => 'Has enviado varias preguntas. Espera un minuto antes de intentarlo nuevamente.']);
}
$solicitudesRecientes[] = $ahora;
$_SESSION['moshi_solicitudes'] = $solicitudesRecientes;

$mensajeNormalizado = normalizar_texto_busqueda_moshi($mensaje);
if (preg_match(
    '/\b(panel administrativo|administrador|administraci[oó]n|gestionar|gesti[oó]n de|editar|eliminar|borrar|activar|desactivar|datos de clientes|contraseñas|credenciales)\b/u',
    $mensajeNormalizado
) === 1 || preg_match(
    '/\b(?:crear|editar|eliminar|borrar|activar|desactivar|modificar|actualizar|programar|administrar)\s+(?:mi |mis |un |una |el |la |los |las )?(?:banner(?:s|es)?|temporada(?:s)?|producto(?:s)?|pedido(?:s)?|cliente(?:s)?|usuario(?:s)?|queja(?:s)?|contenido|m[eé]todo(?:s)? de pago)\b/u',
    $mensajeNormalizado
) === 1) {
    responder_moshi(200, [
        'message' => 'Moshi solo comparte información pública de la tienda. Las tareas administrativas requieren iniciar sesión en el panel autorizado.',
        'products' => [],
        'links' => [],
    ]);
}

try {
    $preguntaPagos = preg_match('/\b(pago|pagos|efectivo|transferencia|banco|mercado|terminal)\b/u', $mensajeNormalizado) === 1;
    $preguntaGeneralQueVenden = trim(preg_replace(
        '/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u',
        '',
        $mensajeNormalizado
    )) === 'que venden';
    $preguntaNegocio = $preguntaGeneralQueVenden || preg_match(
        '/\b(negocio|tienda|descripci[oó]n|direcci[oó]n|ubicaci[oó]n|d[oó]nde|mapa|llegar|horario|abren|abierto|cierran|tel[eé]fono|llamar|contacto)\b/u',
        $mensajeNormalizado
    ) === 1;

    if ($preguntaPagos) {
        $metodos = consultar_metodos_pago_moshi($conexion);
        responder_moshi(200, [
            'message' => $metodos
                ? "Métodos de pago informativos disponibles:\n- " . implode("\n- ", $metodos)
                    . "\nNo se procesan pagos en línea desde Moshi."
                : 'No hay métodos de pago activos configurados.',
            'products' => [],
            'links' => [],
        ]);
    }

    if ($preguntaNegocio) {
        $datosNegocio = consultar_datos_negocio_moshi($conexion);
        responder_moshi(200, array_merge(
            respuesta_contacto_moshi(
                $datosNegocio,
                $mensaje,
                require __DIR__ . '/configuracion_tienda.php'
            ),
            ['products' => []]
        ));
    }

    $busquedaProductos = buscar_productos_moshi($conexion, $mensaje);
    if ($busquedaProductos['coincidencia_exacta']) {
        $enlaces = [];
        if ($busquedaProductos['hay_mas'] && $busquedaProductos['categoria_id'] > 0) {
            $enlaces[] = [
                'label' => 'Ver todos los productos de ' . $busquedaProductos['categoria'],
                'url' => 'catalogo.php?categoria=' . $busquedaProductos['categoria_id'],
            ];
        }
        $cantidadResultados = $busquedaProductos['total'];
        $mensajeResultados = 'Encontré ' . $cantidadResultados . ' '
            . ($cantidadResultados === 1 ? 'resultado' : 'resultados')
            . ' en el catálogo. Los precios y las existencias mostrados son los registrados en la tienda.';
        $preguntaListaCatalogo = preg_match('/\b(que|cual|cuales)\b/u', $mensajeNormalizado) === 1;
        $preguntaDisponibilidad = preg_match(
            '/\b(hay|disponible|disponibles|disponibilidad|existencia|existencias|stock)\b/u',
            $mensajeNormalizado
        ) === 1 || (
            !$preguntaListaCatalogo
            && preg_match('/\b(tiene|tienen)\b/u', $mensajeNormalizado) === 1
        );
        if ($preguntaDisponibilidad) {
            $mensajeResultados .= $busquedaProductos['disponibles'] > 0
                ? ' Hay ' . $busquedaProductos['disponibles'] . ' '
                    . ($busquedaProductos['disponibles'] === 1 ? 'producto con' : 'productos con')
                    . ' existencias registradas.'
                : ' No hay existencias registradas para estas coincidencias.';
        }
        if ($busquedaProductos['hay_mas']) {
            $mensajeResultados .= ' Te muestro los primeros 8.';
        }
        responder_moshi(200, [
            'message' => $mensajeResultados,
            'products' => $busquedaProductos['productos'],
            'links' => $enlaces,
        ]);
    }

    if ($busquedaProductos['consulta'] !== '') {
        $mensajeSinCoincidencias = 'Por el momento no encontré “'
            . $busquedaProductos['consulta'] . '” en nuestro catálogo.';
        if ($busquedaProductos['productos']) {
            $sugerencia = in_array($busquedaProductos['termino_principal'], ['labial', 'lip'], true)
                ? ' ¿Te gustaría consultar otros labiales?'
                : ' ¿Te gustaría consultar otros productos relacionados?';
            $mensajeSinCoincidencias .= $sugerencia;
        } else {
            $mensajeSinCoincidencias .= ' ¿Te gustaría consultar otra categoría o producto?';
        }
        responder_moshi(200, [
            'message' => $mensajeSinCoincidencias,
            'products' => $busquedaProductos['productos'],
            'links' => [],
        ]);
    }

    responder_moshi(200, [
        'message' => 'Puedo ayudarte con productos, precios, existencias, horarios, ubicación y formas de pago. Escribe el nombre de un producto o una categoría.',
        'products' => [],
        'links' => [],
    ]);
} catch (mysqli_sql_exception $error) {
    error_log('Error de consulta en Moshi: ' . $error->getMessage());
    responder_moshi(500, ['message' => 'No pude consultar la información ahora. Inténtalo más tarde.']);
} catch (RuntimeException $error) {
    error_log('Error de preparación en Moshi: ' . $error->getMessage());
    responder_moshi(500, ['message' => 'No pude consultar la información ahora. Inténtalo más tarde.']);
}
