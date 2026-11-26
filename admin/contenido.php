<?php
require_once __DIR__ . '/require_admin.php';

const TAMANO_MAXIMO_IMAGEN_CONTENIDO = 5242880;

function redirigir_contenido_admin($seccion)
{
    $_SESSION['mensaje_contenido_admin'] = 'Los cambios se guardaron correctamente.';
    header('Location: contenido.php?seccion=' . rawurlencode($seccion));
    exit;
}

function leer_fecha_contenido($valor)
{
    if ($valor === '') {
        return null;
    }

    $fecha = DateTime::createFromFormat('!Y-m-d\TH:i', $valor);
    $errores = DateTime::getLastErrors();
    if (!$fecha || ($errores && ($errores['warning_count'] || $errores['error_count']))
        || $fecha->format('Y-m-d\TH:i') !== $valor
    ) {
        throw new RuntimeException('Escribe una fecha y hora válidas.');
    }

    return $fecha->format('Y-m-d H:i:s');
}

function subir_imagen_contenido($archivo)
{
    if (!is_array($archivo) || !isset($archivo['error'])
        || $archivo['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se pudo recibir la imagen. Inténtalo nuevamente.');
    }
    if (!isset($archivo['name'], $archivo['tmp_name'], $archivo['size'])
        || !is_uploaded_file($archivo['tmp_name'])
    ) {
        throw new RuntimeException('El archivo de imagen no es válido.');
    }
    $extension = strtolower(pathinfo(basename((string) $archivo['name']), PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        throw new RuntimeException('La extensión de la imagen debe ser JPG, JPEG, PNG o WEBP.');
    }
    if ((int) $archivo['size'] <= 0
        || (int) $archivo['size'] > TAMANO_MAXIMO_IMAGEN_CONTENIDO
    ) {
        throw new RuntimeException('Cada imagen debe pesar como máximo 5 MB.');
    }

    $tiposPermitidos = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $informacion = new finfo(FILEINFO_MIME_TYPE);
    $tipoReal = $informacion->file($archivo['tmp_name']);
    $datosImagen = @getimagesize($archivo['tmp_name']);
    if (!isset($tiposPermitidos[$tipoReal])
        || ($tipoReal === 'image/jpeg' && !in_array($extension, ['jpg', 'jpeg'], true))
        || ($tipoReal === 'image/png' && $extension !== 'png')
        || ($tipoReal === 'image/webp' && $extension !== 'webp')
        || !$datosImagen
        || !isset($datosImagen['mime'])
        || $datosImagen['mime'] !== $tipoReal
        || $datosImagen[0] > 12000
        || $datosImagen[1] > 12000
        || $datosImagen[0] * $datosImagen[1] > 50000000
    ) {
        throw new RuntimeException('Sube una imagen JPG, PNG o WEBP válida.');
    }

    $directorio = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'img'
        . DIRECTORY_SEPARATOR . 'Contenido';
    if (!is_dir($directorio)
        && !mkdir($directorio, 0755, true)
        && !is_dir($directorio)
    ) {
        throw new RuntimeException('No se pudo preparar la carpeta para las imágenes.');
    }

    try {
        do {
            $nombre = bin2hex(random_bytes(16)) . '.' . $tiposPermitidos[$tipoReal];
            $destino = $directorio . DIRECTORY_SEPARATOR . $nombre;
        } while (file_exists($destino));
    } catch (Exception $error) {
        throw new RuntimeException('No se pudo crear un nombre seguro para la imagen.');
    }

    if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
        throw new RuntimeException('No se pudo guardar la imagen en el servidor.');
    }

    return 'img/Contenido/' . $nombre;
}

function borrar_imagen_contenido($ruta)
{
    if (!is_string($ruta)
        || !preg_match('#^img/Contenido/[a-f0-9]{32}\.(jpg|png|webp)$#D', $ruta)
    ) {
        return;
    }

    $archivo = dirname(__DIR__) . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $ruta);
    if (is_file($archivo) && !unlink($archivo)) {
        error_log('No se pudo eliminar una imagen de contenido.');
    }
}

function fecha_formulario_contenido($fecha)
{
    return $fecha === null || $fecha === ''
        ? ''
        : str_replace(' ', 'T', substr($fecha, 0, 16));
}

function validar_enlace_interno_contenido($enlace)
{
    return in_array($enlace, [
        'index.php',
        'catalogo.php',
        'nosotros.php',
        'contacto.php',
        'negocios.php',
        'formas_pago.php',
        'quejas_cliente.php',
    ], true) || preg_match(
        '/^(index|catalogo|nosotros|contacto|negocios|formas_pago|quejas_cliente)\.php#[A-Za-z0-9_-]+$/D',
        $enlace
    ) === 1;
}

function validar_enlace_mapa_contenido($enlace)
{
    if ($enlace === '') {
        return true;
    }

    $partes = parse_url($enlace);
    if (!is_array($partes) || !isset($partes['scheme'], $partes['host'])
        || strtolower($partes['scheme']) !== 'https'
    ) {
        return false;
    }

    return in_array(strtolower($partes['host']), [
        'maps.app.goo.gl',
        'maps.google.com',
        'google.com',
        'www.google.com',
        'www.openstreetmap.org',
    ], true);
}

function url_red_social_admin_valida($url)
{
    if (!is_string($url) || strlen($url) > 500) {
        return false;
    }
    $partesUrl = parse_url($url);
    return is_array($partesUrl)
        && isset($partesUrl['scheme'], $partesUrl['host'])
        && strtolower($partesUrl['scheme']) === 'https'
        && !isset($partesUrl['user'])
        && !isset($partesUrl['pass'])
        && filter_var($url, FILTER_VALIDATE_URL) !== false;
}

$seccionActual = isset($_GET['seccion']) && is_string($_GET['seccion'])
    && in_array($_GET['seccion'], ['banners', 'negocios', 'pagos', 'redes'], true)
    ? $_GET['seccion']
    : 'banners';
$mensaje = isset($_SESSION['mensaje_contenido_admin'])
    && is_string($_SESSION['mensaje_contenido_admin'])
    ? $_SESSION['mensaje_contenido_admin']
    : '';
unset($_SESSION['mensaje_contenido_admin']);
$tipoMensaje = $mensaje !== '' ? 'exito' : 'error';
$imagenesNuevas = [];
$transaccionActiva = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!token_csrf_admin_valido(campo_post_admin('csrf_token'))) {
        http_response_code(403);
        $mensaje = 'La solicitud no es válida. Recarga la página e inténtalo nuevamente.';
    } else {
        $accion = campo_post_admin('accion');
        $seccionActual = in_array(campo_post_admin('seccion'), ['banners', 'negocios', 'pagos', 'redes'], true)
            ? campo_post_admin('seccion')
            : 'banners';

        try {
            if ($accion === 'guardar_banner') {
                $idBanner = filter_var(campo_post_admin('id'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                $idBanner = $idBanner === false ? 0 : (int) $idBanner;
                $titulo = trim(campo_post_admin('titulo'));
                $descripcion = trim(campo_post_admin('descripcion'));
                $textoBoton = trim(campo_post_admin('texto_boton'));
                $destinoTipo = campo_post_admin('destino_tipo');
                $categoriaId = filter_var(campo_post_admin('categoria_id'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                $productosTemporada = [];
                if (isset($_POST['productos_temporada'])) {
                    if (!is_array($_POST['productos_temporada'])
                        || count($_POST['productos_temporada']) > 1000
                    ) {
                        throw new RuntimeException('La selección de productos de temporada no es válida.');
                    }
                    $validarProducto = $conexion->prepare(
                        'SELECT id FROM productos WHERE id = ? LIMIT 1'
                    );
                    if (!$validarProducto) {
                        throw new RuntimeException('No se pudieron validar los productos de la temporada.');
                    }
                    foreach ($_POST['productos_temporada'] as $productoSeleccionado) {
                        if (!is_string($productoSeleccionado)
                            && !is_int($productoSeleccionado)
                        ) {
                            $validarProducto->close();
                            throw new RuntimeException('La selección de productos contiene un identificador inválido.');
                        }
                        $idProductoTemporada = filter_var($productoSeleccionado, FILTER_VALIDATE_INT, [
                            'options' => ['min_range' => 1],
                        ]);
                        if ($idProductoTemporada === false) {
                            $validarProducto->close();
                            throw new RuntimeException('La selección de productos contiene un identificador inválido.');
                        }
                        $idProductoTemporada = (int) $idProductoTemporada;
                        $validarProducto->bind_param('i', $idProductoTemporada);
                        $validarProducto->execute();
                        if (!$validarProducto->get_result()->fetch_assoc()) {
                            $validarProducto->close();
                            throw new RuntimeException('Uno de los productos seleccionados ya no existe.');
                        }
                        $productosTemporada[$idProductoTemporada] = $idProductoTemporada;
                    }
                    $validarProducto->close();
                    $productosTemporada = array_values($productosTemporada);
                }
                $destinoInterno = trim(campo_post_admin('destino_interno'));
                $activo = isset($_POST['activo']) ? 1 : 0;
                $inicio = leer_fecha_contenido(campo_post_admin('inicia_en'));
                $fin = leer_fecha_contenido(campo_post_admin('termina_en'));
                $orden = filter_var(campo_post_admin('orden'), FILTER_VALIDATE_INT);

                if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 180
                    || mb_strlen($descripcion, 'UTF-8') > 5000
                    || $textoBoton === '' || mb_strlen($textoBoton, 'UTF-8') > 80
                ) {
                    throw new RuntimeException('Completa el título y el botón; revisa también los límites de texto.');
                }
                if (!in_array($destinoTipo, ['catalogo', 'categoria', 'interno', 'temporada'], true)) {
                    throw new RuntimeException('Selecciona un destino válido para el botón.');
                }
                if ($destinoTipo === 'categoria') {
                    if ($categoriaId === false) {
                        throw new RuntimeException('Selecciona una categoría existente.');
                    }
                    $validarCategoria = $conexion->prepare('SELECT id FROM categorias WHERE id = ? LIMIT 1');
                    if (!$validarCategoria) {
                        throw new RuntimeException('No se pudo validar la categoría del banner.');
                    }
                    $categoriaId = (int) $categoriaId;
                    $validarCategoria->bind_param('i', $categoriaId);
                    $validarCategoria->execute();
                    $categoriaExiste = $validarCategoria->get_result()->fetch_assoc();
                    $validarCategoria->close();
                    if (!$categoriaExiste) {
                        throw new RuntimeException('La categoría seleccionada ya no existe.');
                    }
                } else {
                    $categoriaId = 0;
                }
                if ($destinoTipo === 'interno'
                    && !validar_enlace_interno_contenido($destinoInterno)
                ) {
                    throw new RuntimeException('El enlace debe apuntar a una página interna permitida de la tienda.');
                }
                if ($destinoTipo !== 'interno') {
                    $destinoInterno = '';
                }
                if ($inicio !== null && $fin !== null && $fin <= $inicio) {
                    throw new RuntimeException('La fecha de finalización debe ser posterior al inicio.');
                }
                if ($orden === false || $orden < 0 || $orden > 1000000) {
                    throw new RuntimeException('Escribe un orden válido entre 0 y 1000000.');
                }

                $imagenNueva = subir_imagen_contenido(isset($_FILES['banner_imagen'])
                    ? $_FILES['banner_imagen']
                    : null);
                if ($imagenNueva !== null) {
                    $imagenesNuevas[] = $imagenNueva;
                }
                $imagenAnterior = '';
                $conexion->begin_transaction();
                $transaccionActiva = true;
                if ($idBanner > 0) {
                    $consultaBanner = $conexion->prepare('SELECT imagen FROM banners_tienda WHERE id = ? LIMIT 1');
                    if (!$consultaBanner) {
                        throw new RuntimeException('No se pudo consultar el banner seleccionado.');
                    }
                    $consultaBanner->bind_param('i', $idBanner);
                    $consultaBanner->execute();
                    $bannerExistente = $consultaBanner->get_result()->fetch_assoc();
                    $consultaBanner->close();
                    if (!$bannerExistente) {
                        throw new RuntimeException('El banner seleccionado ya no existe.');
                    }
                    $imagenAnterior = $bannerExistente['imagen'];
                    $imagen = $imagenNueva !== null ? $imagenNueva : $imagenAnterior;
                } else {
                    if ($imagenNueva === null) {
                        throw new RuntimeException('Selecciona la imagen de fondo del banner.');
                    }
                    $imagen = $imagenNueva;
                }

                if ($idBanner > 0) {
                    $guardar = $conexion->prepare(
                        'UPDATE banners_tienda
                         SET titulo = ?, descripcion = ?, texto_boton = ?, imagen = ?,
                             destino_tipo = ?, categoria_id = NULLIF(?, 0),
                             destino_interno = NULLIF(?, \'\'), activo = ?,
                             inicia_en = NULLIF(?, \'\'), termina_en = NULLIF(?, \'\'),
                             orden = ?
                         WHERE id = ?'
                    );
                    if (!$guardar) {
                        throw new RuntimeException('No se pudo preparar la actualización del banner.');
                    }
                    $guardar->bind_param(
                        'sssssisissii',
                        $titulo,
                        $descripcion,
                        $textoBoton,
                        $imagen,
                        $destinoTipo,
                        $categoriaId,
                        $destinoInterno,
                        $activo,
                        $inicio,
                        $fin,
                        $orden,
                        $idBanner
                    );
                } else {
                    $guardar = $conexion->prepare(
                        'INSERT INTO banners_tienda
                            (titulo, descripcion, texto_boton, imagen, destino_tipo,
                             categoria_id, destino_interno, activo, inicia_en, termina_en, orden)
                         VALUES (?, ?, ?, ?, ?, NULLIF(?, 0), NULLIF(?, \'\'), ?,
                                 NULLIF(?, \'\'), NULLIF(?, \'\'), ?)'
                    );
                    if (!$guardar) {
                        throw new RuntimeException('No se pudo preparar la creación del banner.');
                    }
                    $guardar->bind_param(
                        'sssssisissi',
                        $titulo,
                        $descripcion,
                        $textoBoton,
                        $imagen,
                        $destinoTipo,
                        $categoriaId,
                        $destinoInterno,
                        $activo,
                        $inicio,
                        $fin,
                        $orden
                    );
                }
                $guardar->execute();
                $guardar->close();
                if ($idBanner === 0) {
                    $idBanner = (int) $conexion->insert_id;
                }
                if ($destinoTipo === 'temporada') {
                    $quitarProductos = $conexion->prepare(
                        'DELETE FROM productos_temporada WHERE banner_id = ?'
                    );
                    if (!$quitarProductos) {
                        throw new RuntimeException('No se pudo actualizar la selección de productos.');
                    }
                    $quitarProductos->bind_param('i', $idBanner);
                    $quitarProductos->execute();
                    $quitarProductos->close();

                    if ($productosTemporada) {
                        $asociarProducto = $conexion->prepare(
                            'INSERT INTO productos_temporada (banner_id, producto_id) VALUES (?, ?)'
                        );
                        if (!$asociarProducto) {
                            throw new RuntimeException('No se pudo preparar la selección de productos.');
                        }
                        foreach ($productosTemporada as $idProductoTemporada) {
                            $asociarProducto->bind_param('ii', $idBanner, $idProductoTemporada);
                            $asociarProducto->execute();
                        }
                        $asociarProducto->close();
                    }
                }
                $conexion->commit();
                $transaccionActiva = false;
                redirigir_contenido_admin('banners');
            }

            if ($accion === 'eliminar_banner' || $accion === 'alternar_banner') {
                $idBanner = filter_var(campo_post_admin('id'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($idBanner === false) {
                    throw new RuntimeException('Selecciona un banner válido.');
                }
                $idBanner = (int) $idBanner;
                $consultaBanner = $conexion->prepare('SELECT activo FROM banners_tienda WHERE id = ? LIMIT 1');
                if (!$consultaBanner) {
                    throw new RuntimeException('No se pudo consultar el banner seleccionado.');
                }
                $consultaBanner->bind_param('i', $idBanner);
                $consultaBanner->execute();
                $bannerExistente = $consultaBanner->get_result()->fetch_assoc();
                $consultaBanner->close();
                if (!$bannerExistente) {
                    throw new RuntimeException('El banner seleccionado ya no existe.');
                }

                if ($accion === 'eliminar_banner') {
                    $eliminar = $conexion->prepare('DELETE FROM banners_tienda WHERE id = ?');
                    if (!$eliminar) {
                        throw new RuntimeException('No se pudo preparar la eliminación del banner.');
                    }
                    $eliminar->bind_param('i', $idBanner);
                    $eliminar->execute();
                    $eliminar->close();
                } else {
                    $activoNuevo = (int) $bannerExistente['activo'] === 1 ? 0 : 1;
                    $alternar = $conexion->prepare('UPDATE banners_tienda SET activo = ? WHERE id = ?');
                    if (!$alternar) {
                        throw new RuntimeException('No se pudo preparar el cambio de estado del banner.');
                    }
                    $alternar->bind_param('ii', $activoNuevo, $idBanner);
                    $alternar->execute();
                    $alternar->close();
                }
                redirigir_contenido_admin('banners');
            }

            if ($accion === 'guardar_pago') {
                $idMetodo = filter_var(campo_post_admin('id'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                $descripcion = trim(campo_post_admin('descripcion'));
                $orden = filter_var(campo_post_admin('orden'), FILTER_VALIDATE_INT);
                if ($idMetodo === false || mb_strlen($descripcion, 'UTF-8') > 2000
                    || $orden === false || $orden < 0 || $orden > 1000000
                ) {
                    throw new RuntimeException('Revisa la descripción y el orden del método de pago.');
                }
                $idMetodo = (int) $idMetodo;
                $activo = isset($_POST['activo']) ? 1 : 0;
                $guardar = $conexion->prepare(
                    'UPDATE metodos_pago_tienda SET descripcion = ?, activo = ?, orden = ? WHERE id = ?'
                );
                if (!$guardar) {
                    throw new RuntimeException('No se pudo preparar la actualización del método de pago.');
                }
                $guardar->bind_param('siii', $descripcion, $activo, $orden, $idMetodo);
                $guardar->execute();
                if ($guardar->affected_rows === 0) {
                    $verificar = $conexion->prepare('SELECT id FROM metodos_pago_tienda WHERE id = ? LIMIT 1');
                    if (!$verificar) {
                        throw new RuntimeException('No se pudo verificar el método de pago.');
                    }
                    $verificar->bind_param('i', $idMetodo);
                    $verificar->execute();
                    $existe = $verificar->get_result()->fetch_assoc();
                    $verificar->close();
                    if (!$existe) {
                        throw new RuntimeException('El método de pago seleccionado ya no existe.');
                    }
                }
                $guardar->close();
                redirigir_contenido_admin('pagos');
            }

            if ($accion === 'guardar_negocio') {
                $idNegocio = filter_var(campo_post_admin('id'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                $nombre = trim(campo_post_admin('nombre'));
                $descripcion = trim(campo_post_admin('descripcion'));
                $direccion = trim(campo_post_admin('direccion'));
                $telefono = trim(campo_post_admin('telefono'));
                $whatsapp = trim(campo_post_admin('whatsapp'));
                $horario = trim(campo_post_admin('horario'));
                $mapa = trim(campo_post_admin('mapa_url'));
                if ($idNegocio === false || $nombre === ''
                    || mb_strlen($nombre, 'UTF-8') > 150
                    || mb_strlen($descripcion, 'UTF-8') > 5000
                    || mb_strlen($direccion, 'UTF-8') > 1000
                    || mb_strlen($telefono, 'UTF-8') > 25
                    || mb_strlen($whatsapp, 'UTF-8') > 25
                    || mb_strlen($horario, 'UTF-8') > 255
                    || mb_strlen($mapa, 'UTF-8') > 500
                ) {
                    throw new RuntimeException('Revisa el nombre y la longitud de los datos del negocio.');
                }
                $idNegocio = (int) $idNegocio;
                if ($telefono !== ''
                    && (!preg_match('/^[0-9+().\-\s]{7,25}$/D', $telefono)
                        || preg_match_all('/[0-9]/', $telefono) < 7)
                ) {
                    throw new RuntimeException('Escribe un teléfono válido o deja el campo vacío.');
                }
                if ($whatsapp !== '' && !preg_match('/^[0-9]{8,15}$/D', $whatsapp)) {
                    throw new RuntimeException('WhatsApp debe contener de 8 a 15 dígitos, sin espacios ni símbolos.');
                }
                if (!validar_enlace_mapa_contenido($mapa)) {
                    throw new RuntimeException('El mapa debe ser un enlace HTTPS de Google Maps u OpenStreetMap.');
                }

                $logoNuevo = subir_imagen_contenido(isset($_FILES['logotipo'])
                    ? $_FILES['logotipo']
                    : null);
                if ($logoNuevo !== null) {
                    $imagenesNuevas[] = $logoNuevo;
                }

                $fotografiasNuevas = [];
                if (isset($_FILES['fotografias']['name'], $_FILES['fotografias']['type'],
                    $_FILES['fotografias']['tmp_name'], $_FILES['fotografias']['error'],
                    $_FILES['fotografias']['size'])
                    && is_array($_FILES['fotografias']['name'])
                    && is_array($_FILES['fotografias']['type'])
                    && is_array($_FILES['fotografias']['tmp_name'])
                    && is_array($_FILES['fotografias']['error'])
                    && is_array($_FILES['fotografias']['size'])
                ) {
                    foreach ($_FILES['fotografias']['name'] as $indice => $nombreArchivo) {
                        if ($nombreArchivo === '') {
                            continue;
                        }
                        $archivoFotografia = [
                            'name' => $nombreArchivo,
                            'type' => $_FILES['fotografias']['type'][$indice],
                            'tmp_name' => $_FILES['fotografias']['tmp_name'][$indice],
                            'error' => $_FILES['fotografias']['error'][$indice],
                            'size' => $_FILES['fotografias']['size'][$indice],
                        ];
                        $rutaFotografia = subir_imagen_contenido($archivoFotografia);
                        if ($rutaFotografia !== null) {
                            $fotografiasNuevas[] = $rutaFotografia;
                            $imagenesNuevas[] = $rutaFotografia;
                        }
                    }
                }

                $consultaNegocio = $conexion->prepare(
                    'SELECT logotipo FROM negocios_tienda WHERE id = ? LIMIT 1'
                );
                if (!$consultaNegocio) {
                    throw new RuntimeException('No se pudo consultar el negocio seleccionado.');
                }
                $consultaNegocio->bind_param('i', $idNegocio);
                $consultaNegocio->execute();
                $negocioExistente = $consultaNegocio->get_result()->fetch_assoc();
                $consultaNegocio->close();
                if (!$negocioExistente) {
                    throw new RuntimeException('El negocio seleccionado ya no existe.');
                }
                $logotipoAnterior = $negocioExistente['logotipo'];
                $logotipo = $logoNuevo !== null ? $logoNuevo : $logotipoAnterior;
                $activo = isset($_POST['activo']) ? 1 : 0;

                $conexion->begin_transaction();
                $transaccionActiva = true;
                $guardar = $conexion->prepare(
                    'UPDATE negocios_tienda
                     SET nombre = ?, logotipo = ?, descripcion = NULLIF(?, \'\'),
                         direccion = NULLIF(?, \'\'), telefono = NULLIF(?, \'\'),
                         whatsapp = NULLIF(?, \'\'), horario = NULLIF(?, \'\'),
                         mapa_url = NULLIF(?, \'\'), activo = ?
                     WHERE id = ?'
                );
                if (!$guardar) {
                    throw new RuntimeException('No se pudo preparar la actualización del negocio.');
                }
                $guardar->bind_param(
                    'ssssssssii',
                    $nombre,
                    $logotipo,
                    $descripcion,
                    $direccion,
                    $telefono,
                    $whatsapp,
                    $horario,
                    $mapa,
                    $activo,
                    $idNegocio
                );
                $guardar->execute();
                $guardar->close();

                if ($fotografiasNuevas) {
                    $siguienteOrden = 0;
                    $ordenConsulta = $conexion->prepare(
                        'SELECT COALESCE(MAX(orden), -1) + 1 AS siguiente
                         FROM fotografias_negocio WHERE negocio_id = ?'
                    );
                    if (!$ordenConsulta) {
                        throw new RuntimeException('No se pudo preparar el orden de las fotografías.');
                    }
                    $ordenConsulta->bind_param('i', $idNegocio);
                    $ordenConsulta->execute();
                    $siguienteOrden = (int) $ordenConsulta->get_result()->fetch_assoc()['siguiente'];
                    $ordenConsulta->close();
                    $insertarFoto = $conexion->prepare(
                        'INSERT INTO fotografias_negocio (negocio_id, ruta, orden) VALUES (?, ?, ?)'
                    );
                    if (!$insertarFoto) {
                        throw new RuntimeException('No se pudo preparar el registro de las fotografías.');
                    }
                    foreach ($fotografiasNuevas as $rutaFotografia) {
                        $insertarFoto->bind_param('isi', $idNegocio, $rutaFotografia, $siguienteOrden);
                        $insertarFoto->execute();
                        $siguienteOrden++;
                    }
                    $insertarFoto->close();
                }
                $conexion->commit();
                $transaccionActiva = false;
                if ($logoNuevo !== null && $logotipoAnterior !== null) {
                    borrar_imagen_contenido($logotipoAnterior);
                }
                redirigir_contenido_admin('negocios');
            }

            if ($accion === 'eliminar_fotografia') {
                $idNegocio = filter_var(campo_post_admin('negocio_id'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                $idFotografia = filter_var(campo_post_admin('fotografia_id'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($idNegocio === false || $idFotografia === false) {
                    throw new RuntimeException('Selecciona una fotografía válida.');
                }
                $idNegocio = (int) $idNegocio;
                $idFotografia = (int) $idFotografia;
                $consultarFoto = $conexion->prepare(
                    'SELECT ruta FROM fotografias_negocio WHERE id = ? AND negocio_id = ? LIMIT 1'
                );
                if (!$consultarFoto) {
                    throw new RuntimeException('No se pudo consultar la fotografía seleccionada.');
                }
                $consultarFoto->bind_param('ii', $idFotografia, $idNegocio);
                $consultarFoto->execute();
                $foto = $consultarFoto->get_result()->fetch_assoc();
                $consultarFoto->close();
                if (!$foto) {
                    throw new RuntimeException('La fotografía ya no existe.');
                }
                $eliminarFoto = $conexion->prepare(
                    'DELETE FROM fotografias_negocio WHERE id = ? AND negocio_id = ?'
                );
                if (!$eliminarFoto) {
                    throw new RuntimeException('No se pudo preparar la eliminación de la fotografía.');
                }
                $eliminarFoto->bind_param('ii', $idFotografia, $idNegocio);
                $eliminarFoto->execute();
                $eliminarFoto->close();
                borrar_imagen_contenido($foto['ruta']);
                redirigir_contenido_admin('negocios');
            }

            if ($accion === 'guardar_red') {
                $idRed = filter_var(campo_post_admin('id'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 0],
                ]);
                $nombreRed = trim(campo_post_admin('nombre'));
                $urlRed = trim(campo_post_admin('url'));
                $ordenRed = filter_var(campo_post_admin('orden'), FILTER_VALIDATE_INT);
                if ($idRed === false || $nombreRed === '' || mb_strlen($nombreRed, 'UTF-8') > 40
                    || !url_red_social_admin_valida($urlRed)
                    || $ordenRed === false || $ordenRed < 0 || $ordenRed > 1000000
                ) {
                    throw new RuntimeException('Revisa el nombre, el enlace HTTPS y el orden de la red social.');
                }
                $idRed = (int) $idRed;
                $activoRed = isset($_POST['activo']) ? 1 : 0;

                if ($idRed > 0) {
                    $guardarRed = $conexion->prepare(
                        'UPDATE redes_sociales_tienda SET nombre = ?, url = ?, activo = ?, orden = ? WHERE id = ?'
                    );
                    if (!$guardarRed) {
                        throw new RuntimeException('No se pudo preparar la actualización de la red social.');
                    }
                    $guardarRed->bind_param('ssiii', $nombreRed, $urlRed, $activoRed, $ordenRed, $idRed);
                    $guardarRed->execute();
                    if ($guardarRed->affected_rows === 0) {
                        $verificarRed = $conexion->prepare('SELECT id FROM redes_sociales_tienda WHERE id = ? LIMIT 1');
                        if (!$verificarRed) {
                            throw new RuntimeException('No se pudo verificar la red social.');
                        }
                        $verificarRed->bind_param('i', $idRed);
                        $verificarRed->execute();
                        $existeRed = $verificarRed->get_result()->fetch_assoc();
                        $verificarRed->close();
                        if (!$existeRed) {
                            throw new RuntimeException('La red social seleccionada ya no existe.');
                        }
                    }
                    $guardarRed->close();
                } else {
                    $guardarRed = $conexion->prepare(
                        'INSERT INTO redes_sociales_tienda (nombre, url, activo, orden) VALUES (?, ?, ?, ?)'
                    );
                    if (!$guardarRed) {
                        throw new RuntimeException('No se pudo preparar la creación de la red social.');
                    }
                    $guardarRed->bind_param('ssii', $nombreRed, $urlRed, $activoRed, $ordenRed);
                    $guardarRed->execute();
                    $guardarRed->close();
                }
                redirigir_contenido_admin('redes');
            }

            if ($accion === 'eliminar_red') {
                $idRed = filter_var(campo_post_admin('id'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($idRed === false) {
                    throw new RuntimeException('No se pudo identificar la red social que se va a eliminar.');
                }
                $idRed = (int) $idRed;
                $eliminarRed = $conexion->prepare('DELETE FROM redes_sociales_tienda WHERE id = ?');
                if (!$eliminarRed) {
                    throw new RuntimeException('No se pudo preparar la eliminación de la red social.');
                }
                $eliminarRed->bind_param('i', $idRed);
                $eliminarRed->execute();
                $eliminarRed->close();
                redirigir_contenido_admin('redes');
            }

            throw new RuntimeException('La acción solicitada no es válida.');
        } catch (mysqli_sql_exception $error) {
            if ($transaccionActiva) {
                $conexion->rollback();
                $transaccionActiva = false;
            }
            foreach ($imagenesNuevas as $rutaImagenNueva) {
                borrar_imagen_contenido($rutaImagenNueva);
            }
            error_log('Error al guardar contenido de la tienda: ' . $error->getMessage());
            $mensaje = 'No se pudieron guardar los cambios. Inténtalo nuevamente.';
        } catch (RuntimeException $error) {
            if ($transaccionActiva) {
                $conexion->rollback();
                $transaccionActiva = false;
            }
            foreach ($imagenesNuevas as $rutaImagenNueva) {
                borrar_imagen_contenido($rutaImagenNueva);
            }
            $mensaje = $error->getMessage();
        }
    }
}

$categorias = [];
$banners = [];
$productosTemporadaDisponibles = [];
$productosPorBanner = [];
$negocios = [];
$metodosPago = [];
$redesSociales = [];
$mensajeErrorRedes = false;
$bannerEdicion = null;
try {
    $consultaCategorias = $conexion->prepare('SELECT id, nombre FROM categorias ORDER BY nombre');
    if (!$consultaCategorias) {
        throw new RuntimeException('No se pudieron preparar las categorías.');
    }
    $consultaCategorias->execute();
    $resultadoCategorias = $consultaCategorias->get_result();
    while ($categoria = $resultadoCategorias->fetch_assoc()) {
        $categorias[] = $categoria;
    }
    $consultaCategorias->close();

    $consultaBanners = $conexion->prepare(
        'SELECT b.id, b.titulo, b.descripcion, b.texto_boton, b.imagen, b.destino_tipo,
                b.categoria_id, b.destino_interno, b.activo, b.inicia_en, b.termina_en,
                b.orden, c.nombre AS categoria_nombre
         FROM banners_tienda AS b
         LEFT JOIN categorias AS c ON c.id = b.categoria_id
         ORDER BY b.orden, b.id'
    );
    if (!$consultaBanners) {
        throw new RuntimeException('No se pudieron preparar los banners.');
    }
    $consultaBanners->execute();
    $resultadoBanners = $consultaBanners->get_result();
    while ($banner = $resultadoBanners->fetch_assoc()) {
        $banners[] = $banner;
    }
    $consultaBanners->close();

    $consultaProductosTemporada = $conexion->prepare(
        'SELECT id, nombre, precio, existencia FROM productos ORDER BY nombre, id'
    );
    if (!$consultaProductosTemporada) {
        throw new RuntimeException('No se pudieron preparar los productos disponibles.');
    }
    $consultaProductosTemporada->execute();
    $resultadoProductosTemporada = $consultaProductosTemporada->get_result();
    while ($producto = $resultadoProductosTemporada->fetch_assoc()) {
        $productosTemporadaDisponibles[] = $producto;
    }
    $consultaProductosTemporada->close();

    $consultaRelacionesTemporada = $conexion->prepare(
        'SELECT banner_id, producto_id FROM productos_temporada ORDER BY banner_id, producto_id'
    );
    if (!$consultaRelacionesTemporada) {
        throw new RuntimeException('No se pudo preparar la selección de productos por temporada.');
    }
    $consultaRelacionesTemporada->execute();
    $resultadoRelacionesTemporada = $consultaRelacionesTemporada->get_result();
    while ($relacion = $resultadoRelacionesTemporada->fetch_assoc()) {
        $idBannerRelacion = (int) $relacion['banner_id'];
        $productosPorBanner[$idBannerRelacion][] = (int) $relacion['producto_id'];
    }
    $consultaRelacionesTemporada->close();

    $consultaNegocios = $conexion->prepare(
        'SELECT id, nombre, logotipo, descripcion, direccion, telefono, whatsapp,
                horario, mapa_url, activo
         FROM negocios_tienda ORDER BY id'
    );
    if (!$consultaNegocios) {
        throw new RuntimeException('No se pudieron preparar los negocios.');
    }
    $consultaNegocios->execute();
    $resultadoNegocios = $consultaNegocios->get_result();
    while ($negocio = $resultadoNegocios->fetch_assoc()) {
        $consultaFotos = $conexion->prepare(
            'SELECT id, ruta FROM fotografias_negocio
             WHERE negocio_id = ? ORDER BY orden, id'
        );
        if (!$consultaFotos) {
            throw new RuntimeException('No se pudieron preparar las fotografías de los negocios.');
        }
        $idNegocio = (int) $negocio['id'];
        $consultaFotos->bind_param('i', $idNegocio);
        $consultaFotos->execute();
        $fotos = $consultaFotos->get_result();
        $negocio['fotografias'] = [];
        while ($foto = $fotos->fetch_assoc()) {
            $negocio['fotografias'][] = $foto;
        }
        $consultaFotos->close();
        $negocios[] = $negocio;
    }
    $consultaNegocios->close();

    $consultaPagos = $conexion->prepare(
        'SELECT id, nombre, descripcion, activo, orden
         FROM metodos_pago_tienda ORDER BY orden, id'
    );
    if (!$consultaPagos) {
        throw new RuntimeException('No se pudieron preparar los métodos de pago.');
    }
    $consultaPagos->execute();
    $resultadoPagos = $consultaPagos->get_result();
    while ($metodo = $resultadoPagos->fetch_assoc()) {
        $metodosPago[] = $metodo;
    }
    $consultaPagos->close();

    try {
        $consultaRedes = $conexion->prepare(
            'SELECT id, nombre, url, activo, orden
             FROM redes_sociales_tienda ORDER BY orden, id'
        );
        if (!$consultaRedes) {
            throw new RuntimeException('No se pudieron preparar las redes sociales.');
        }
        $consultaRedes->execute();
        $resultadoRedes = $consultaRedes->get_result();
        while ($redSocial = $resultadoRedes->fetch_assoc()) {
            $redesSociales[] = $redSocial;
        }
        $consultaRedes->close();
    } catch (Throwable $error) {
        error_log('No se pudieron cargar las redes sociales del panel: ' . $error->getMessage());
        $mensajeErrorRedes = true;
    }
} catch (mysqli_sql_exception $error) {
    error_log('Error al consultar contenido de la tienda: ' . $error->getMessage());
    $mensaje = 'No se pudo cargar el contenido. Verifica que la migración database/contenido_tienda.sql esté aplicada.';
    $tipoMensaje = 'error';
} catch (RuntimeException $error) {
    error_log('Error al preparar contenido de la tienda: ' . $error->getMessage());
    $mensaje = 'No se pudo cargar el contenido. Inténtalo nuevamente.';
    $tipoMensaje = 'error';
}

$idEdicion = isset($_GET['editar_banner']) && is_string($_GET['editar_banner'])
    ? filter_var($_GET['editar_banner'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : 0;
if ($idEdicion !== false && $idEdicion > 0) {
    foreach ($banners as $banner) {
        if ((int) $banner['id'] === (int) $idEdicion) {
            $bannerEdicion = $banner;
            break;
        }
    }
}

$valoresBanner = $bannerEdicion ?: [
    'id' => 0,
    'titulo' => '',
    'descripcion' => '',
    'texto_boton' => '',
    'imagen' => '',
    'destino_tipo' => 'catalogo',
    'categoria_id' => '',
    'destino_interno' => '',
    'activo' => 1,
    'inicia_en' => null,
    'termina_en' => null,
    'orden' => count($banners),
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contenido de la tienda | Administración</title>
    <link rel="stylesheet" href="admin.css">
    <script src="contenido.js" defer></script>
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
            <a href="moshi_inteligente.php"><span aria-hidden="true">✧</span> Moshi inteligente</a>
            <a href="quejas.php"><span aria-hidden="true">✉</span> Quejas y sugerencias</a>
            <a class="activo" href="contenido.php" aria-current="page"><span aria-hidden="true">✦</span> Contenido de la tienda</a>
        </nav>
        <a class="enlace-tienda" href="../index.php">← Volver a la tienda</a>
    </aside>

    <div class="admin-principal">
        <header class="barra-panel barra-admin">
            <div>
                <p class="sobretitulo">Administración</p>
                <h1>Contenido de la tienda</h1>
            </div>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                <button class="boton boton-secundario" type="submit">Cerrar sesión <span aria-hidden="true">↗</span></button>
            </form>
        </header>

        <main class="contenido-admin">
            <?php if ($mensaje !== ''): ?>
                <p class="mensaje mensaje-<?= escapar_admin($tipoMensaje) ?>" role="<?= $tipoMensaje === 'error' ? 'alert' : 'status' ?>">
                    <?= escapar_admin($mensaje) ?>
                </p>
            <?php endif; ?>

            <nav class="pestanas-contenido" aria-label="Secciones de contenido">
                <a class="<?= $seccionActual === 'banners' ? 'activa' : '' ?>" href="contenido.php?seccion=banners">Banners y temporadas</a>
                <a class="<?= $seccionActual === 'pagos' ? 'activa' : '' ?>" href="contenido.php?seccion=pagos">Formas de pago</a>
                <a class="<?= $seccionActual === 'negocios' ? 'activa' : '' ?>" href="contenido.php?seccion=negocios">Nuestros negocios</a>
                <a class="<?= $seccionActual === 'redes' ? 'activa' : '' ?>" href="contenido.php?seccion=redes">Redes sociales</a>
            </nav>

            <?php if ($seccionActual === 'banners'): ?>
                <details class="tarjeta-admin editor-banner" id="editor-banner"
                    <?= $bannerEdicion ? 'open' : '' ?>>
                    <summary class="encabezado-seccion editor-banner-resumen">
                        <div>
                            <p class="sobretitulo">Temporadas</p>
                            <h2 id="titulo-banner"><?= $bannerEdicion ? 'Editar banner o temporada' : 'Nuevo banner o temporada' ?></h2>
                            <p class="texto-ayuda-contenido">Formulario compacto: imagen, destino y productos asociados.</p>
                        </div>
                        <span class="editor-banner-indicador" aria-hidden="true">⌄</span>
                    </summary>
                    <div class="editor-banner-contenido">
                        <?php if ($bannerEdicion): ?>
                            <a class="boton boton-secundario boton-pequeno editor-banner-cancelar"
                                href="contenido.php?seccion=banners">Cancelar edición</a>
                        <?php endif; ?>
                        <p class="texto-ayuda-contenido">Usa una imagen propia para la portada. Las imágenes anteriores se conservan al reemplazar o eliminar un banner.</p>
                        <form class="formulario-producto formulario-contenido" method="post" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                        <input type="hidden" name="accion" value="guardar_banner">
                        <input type="hidden" name="seccion" value="banners">
                        <input type="hidden" name="id" value="<?= (int) $valoresBanner['id'] ?>">
                        <div class="campo-producto">
                            <label for="titulo">Título</label>
                            <input id="titulo" name="titulo" maxlength="180" required value="<?= escapar_admin($valoresBanner['titulo']) ?>">
                        </div>
                        <div class="campo-producto">
                            <label for="texto_boton">Texto del botón</label>
                            <input id="texto_boton" name="texto_boton" maxlength="80" required value="<?= escapar_admin($valoresBanner['texto_boton']) ?>">
                        </div>
                        <div class="campo-producto campo-amplio">
                            <label for="descripcion">Descripción</label>
                            <textarea id="descripcion" name="descripcion" maxlength="5000"><?= escapar_admin($valoresBanner['descripcion']) ?></textarea>
                        </div>
                        <div class="campo-producto campo-amplio">
                            <label for="banner_imagen">Imagen de fondo <span>(JPG, JPEG, PNG o WEBP; máximo 5 MB)</span></label>
                            <input id="banner_imagen" name="banner_imagen" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" <?= $bannerEdicion ? '' : 'required' ?>>
                            <div class="previa-banner-contenedor" aria-label="Vista previa del banner">
                                <img
                                    id="previa-banner-imagen"
                                    class="previa-banner-imagen"
                                    <?= $valoresBanner['imagen'] !== '' ? 'src="../' . escapar_admin($valoresBanner['imagen']) . '"' : '' ?>
                                    data-imagen-actual="<?= $valoresBanner['imagen'] !== '' ? '../' . escapar_admin($valoresBanner['imagen']) : '' ?>"
                                    alt="Vista previa de la imagen de fondo del banner"
                                    <?= $valoresBanner['imagen'] !== '' ? '' : 'hidden' ?>>
                                <p id="previa-banner-vacia" class="previa-banner-vacia"
                                    <?= $valoresBanner['imagen'] !== '' ? 'hidden' : '' ?>>
                                    La imagen seleccionada se mostrará aquí
                                </p>
                            </div>
                            <p class="texto-ayuda-contenido">Se recorta para cubrir el banner sin deformarse. Si la imagen tiene otra proporción, algunos bordes podrían no verse.</p>
                        </div>
                        <div class="campo-producto">
                            <label for="destino_tipo">Destino del botón</label>
                            <select id="destino_tipo" name="destino_tipo" required>
                                <option value="catalogo" <?= $valoresBanner['destino_tipo'] === 'catalogo' ? 'selected' : '' ?>>Catálogo</option>
                                <option value="categoria" <?= $valoresBanner['destino_tipo'] === 'categoria' ? 'selected' : '' ?>>Categoría</option>
                                <option value="interno" <?= $valoresBanner['destino_tipo'] === 'interno' ? 'selected' : '' ?>>Enlace interno</option>
                                <option value="temporada" <?= $valoresBanner['destino_tipo'] === 'temporada' ? 'selected' : '' ?>>Página de temporada</option>
                            </select>
                        </div>
                        <div class="campo-producto destino-condicional"
                            data-destino-grupo="categoria"
                            <?= $valoresBanner['destino_tipo'] === 'categoria' ? '' : 'hidden' ?>>
                            <label for="categoria_id">Categoría (si corresponde)</label>
                            <select id="categoria_id" name="categoria_id">
                                <option value="">Selecciona una categoría</option>
                                <?php foreach ($categorias as $categoria): ?>
                                    <option value="<?= (int) $categoria['id'] ?>" <?= (string) $valoresBanner['categoria_id'] === (string) $categoria['id'] ? 'selected' : '' ?>>
                                        <?= escapar_admin($categoria['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo-producto destino-condicional"
                            data-destino-grupo="interno"
                            <?= $valoresBanner['destino_tipo'] === 'interno' ? '' : 'hidden' ?>>
                            <label for="destino_interno">Página interna (si corresponde)</label>
                            <select id="destino_interno" name="destino_interno">
                                <option value="">Selecciona una página</option>
                                <?php foreach ([
                                    'index.php' => 'Inicio',
                                    'catalogo.php' => 'Catálogo',
                                    'nosotros.php' => 'Nosotros',
                                    'contacto.php' => 'Contacto',
                                    'negocios.php' => 'Nuestros negocios',
                                    'formas_pago.php' => 'Formas de pago',
                                    'quejas_cliente.php' => 'Quejas y sugerencias',
                                ] as $destino => $etiquetaDestino): ?>
                                    <option value="<?= escapar_admin($destino) ?>" <?= $valoresBanner['destino_interno'] === $destino ? 'selected' : '' ?>>
                                        <?= escapar_admin($etiquetaDestino) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo-producto campo-amplio destino-condicional"
                            data-destino-grupo="temporada"
                            <?= $valoresBanner['destino_tipo'] === 'temporada' ? '' : 'hidden' ?>>
                            <details class="seleccion-productos-temporada"
                                <?= $valoresBanner['destino_tipo'] === 'temporada' ? 'open' : '' ?>>
                                <summary>
                                    Seleccionar productos para la temporada
                                    <span>(<?= count($productosPorBanner[(int) $valoresBanner['id']] ?? []) ?> seleccionados)</span>
                                </summary>
                                <p class="texto-ayuda-contenido">Solo se mostrarán los productos marcados. Puedes elegirlos o quitarlos cuando quieras; el catálogo y el inventario no se modifican.</p>
                                <?php if (!$productosTemporadaDisponibles): ?>
                                    <p class="texto-ayuda-contenido">Aún no hay productos en el catálogo para seleccionar.</p>
                                <?php else: ?>
                                    <div class="productos-temporada-opciones">
                                        <?php foreach ($productosTemporadaDisponibles as $productoTemporada): ?>
                                            <?php $productoSeleccionado = in_array(
                                                (int) $productoTemporada['id'],
                                                $productosPorBanner[(int) $valoresBanner['id']] ?? [],
                                                true
                                            ); ?>
                                            <label class="producto-temporada-opcion">
                                                <input
                                                    type="checkbox"
                                                    name="productos_temporada[]"
                                                    value="<?= (int) $productoTemporada['id'] ?>"
                                                    <?= $productoSeleccionado ? 'checked' : '' ?>>
                                                <span>
                                                    <strong><?= escapar_admin($productoTemporada['nombre']) ?></strong>
                                                    <small>$<?= number_format((float) $productoTemporada['precio'], 2, '.', ',') ?>
                                                        · Existencias: <?= (int) $productoTemporada['existencia'] ?></small>
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </details>
                        </div>
                        <div class="campo-producto">
                            <label for="orden">Orden</label>
                            <input id="orden" name="orden" type="number" min="0" max="1000000" required value="<?= (int) $valoresBanner['orden'] ?>">
                        </div>
                        <div class="campo-producto">
                            <label for="inicia_en">Inicio de vigencia</label>
                            <input id="inicia_en" name="inicia_en" type="datetime-local" value="<?= escapar_admin(fecha_formulario_contenido($valoresBanner['inicia_en'])) ?>">
                        </div>
                        <div class="campo-producto">
                            <label for="termina_en">Fin de vigencia</label>
                            <input id="termina_en" name="termina_en" type="datetime-local" value="<?= escapar_admin(fecha_formulario_contenido($valoresBanner['termina_en'])) ?>">
                        </div>
                        <div class="campo-producto campo-amplio">
                            <label class="control-check">
                                <input name="activo" type="checkbox" value="1" <?= (int) $valoresBanner['activo'] === 1 ? 'checked' : '' ?>>
                                Banner activo
                            </label>
                            <p class="texto-ayuda-contenido">Si se indica un periodo, solo aparecerá cuando la fecha y hora actuales estén dentro de ese periodo.</p>
                        </div>
                        <div class="campo-producto campo-amplio acciones-formulario">
                            <button class="boton boton-principal" type="submit"><?= $bannerEdicion ? 'Guardar cambios' : 'Crear banner' ?></button>
                        </div>
                        </form>
                    </div>
                </details>

                <section class="tarjeta-admin" aria-labelledby="lista-banners">
                    <div class="encabezado-seccion">
                        <div><p class="sobretitulo">Portada</p><h2 id="lista-banners">Banners existentes <span class="contador"><?= count($banners) ?></span></h2></div>
                    </div>
                    <div class="lista-banners-admin">
                        <?php if (!$banners): ?>
                            <p class="banners-admin-vacios">Todavía no hay banners. El espacio de temporada está listo para cargar la primera imagen navideña.</p>
                        <?php else: ?>
                            <?php foreach ($banners as $banner): ?>
                                <?php
                                $destinoBanner = 'Catálogo';
                                if ($banner['destino_tipo'] === 'categoria') {
                                    $destinoBanner = $banner['categoria_nombre'] ?: 'Categoría';
                                } elseif ($banner['destino_tipo'] === 'interno') {
                                    $destinoBanner = $banner['destino_interno'];
                                } elseif ($banner['destino_tipo'] === 'temporada') {
                                    $destinoBanner = 'Temporada · '
                                        . count($productosPorBanner[(int) $banner['id']] ?? [])
                                        . ' productos';
                                }
                                ?>
                                <article class="tarjeta-banner-admin">
                                    <img class="miniatura-banner-admin"
                                        src="../<?= escapar_admin($banner['imagen']) ?>"
                                        alt="Miniatura de <?= escapar_admin($banner['titulo']) ?>"
                                        loading="lazy">
                                    <div class="datos-banner-admin">
                                        <div class="titulo-banner-admin">
                                            <h3><?= escapar_admin($banner['titulo']) ?></h3>
                                            <?php if ($banner['destino_tipo'] === 'temporada'): ?>
                                                <span class="etiqueta-temporada-admin">Temporada</span>
                                            <?php endif; ?>
                                            <span class="estado-contenido <?= (int) $banner['activo'] === 1 ? 'publicado' : '' ?>">
                                                <?= (int) $banner['activo'] === 1 ? 'Activo' : 'Desactivado' ?>
                                            </span>
                                        </div>
                                        <p class="detalle-banner-admin">
                                            <?= $banner['inicia_en'] ? 'Desde ' . escapar_admin($banner['inicia_en']) : 'Sin inicio programado' ?>
                                            <?= $banner['termina_en'] ? ' · Hasta ' . escapar_admin($banner['termina_en']) : ' · Sin finalización programada' ?>
                                        </p>
                                        <p class="destino-banner-admin"><?= escapar_admin($destinoBanner) ?> · Orden <?= (int) $banner['orden'] ?></p>
                                    </div>
                                    <div class="acciones-banner-admin">
                                        <a class="boton boton-secundario boton-pequeno"
                                            href="contenido.php?seccion=banners&amp;editar_banner=<?= (int) $banner['id'] ?>">Editar</a>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                                            <input type="hidden" name="accion" value="alternar_banner">
                                            <input type="hidden" name="seccion" value="banners">
                                            <input type="hidden" name="id" value="<?= (int) $banner['id'] ?>">
                                            <button class="boton boton-secundario boton-pequeno" type="submit"><?= (int) $banner['activo'] === 1 ? 'Desactivar' : 'Activar' ?></button>
                                        </form>
                                        <form method="post" onsubmit="return confirm('¿Eliminar este banner? La imagen se conservará en el servidor.');">
                                            <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                                            <input type="hidden" name="accion" value="eliminar_banner">
                                            <input type="hidden" name="seccion" value="banners">
                                            <input type="hidden" name="id" value="<?= (int) $banner['id'] ?>">
                                            <button class="boton boton-peligro boton-pequeno" type="submit">Eliminar</button>
                                        </form>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            <?php elseif ($seccionActual === 'pagos'): ?>
                <section class="tarjeta-admin" aria-labelledby="titulo-pagos">
                    <div class="encabezado-seccion">
                        <div><p class="sobretitulo">Información pública</p><h2 id="titulo-pagos">Formas de pago</h2></div>
                    </div>
                    <p class="texto-ayuda-contenido">Aquí solo se publica la descripción informativa. No ingreses contraseñas, NIP, CVV ni credenciales bancarias; el sitio no procesa pagos.</p>
                    <div class="lista-edicion-contenido">
                        <?php foreach ($metodosPago as $metodo): ?>
                            <form class="metodo-edicion-contenido" method="post">
                                <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                                <input type="hidden" name="accion" value="guardar_pago">
                                <input type="hidden" name="seccion" value="pagos">
                                <input type="hidden" name="id" value="<?= (int) $metodo['id'] ?>">
                                <div class="encabezado-seccion">
                                    <div><h3><?= escapar_admin($metodo['nombre']) ?></h3></div>
                                    <label class="control-check">
                                        <input name="activo" type="checkbox" value="1" <?= (int) $metodo['activo'] === 1 ? 'checked' : '' ?>>
                                        Activo
                                    </label>
                                </div>
                                <label for="descripcion-pago-<?= (int) $metodo['id'] ?>">Descripción para clientes</label>
                                <textarea id="descripcion-pago-<?= (int) $metodo['id'] ?>" name="descripcion" maxlength="2000"><?= escapar_admin($metodo['descripcion']) ?></textarea>
                                <label for="orden-pago-<?= (int) $metodo['id'] ?>">Orden</label>
                                <input id="orden-pago-<?= (int) $metodo['id'] ?>" name="orden" type="number" min="0" max="1000000" required value="<?= (int) $metodo['orden'] ?>">
                                <button class="boton boton-principal boton-ajustado" type="submit">Guardar método</button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php elseif ($seccionActual === 'redes'): ?>
                <section class="tarjeta-admin" aria-labelledby="titulo-redes">
                    <div class="encabezado-seccion">
                        <div><p class="sobretitulo">Enlaces públicos</p><h2 id="titulo-redes">Redes sociales</h2></div>
                    </div>
                    <p class="texto-ayuda-contenido">Agrega, edita o quita enlaces. Solo se publican los que estén activos, en el orden indicado, en el pie de la tienda.</p>
                    <?php if ($mensajeErrorRedes): ?>
                        <p class="mensaje mensaje-error" role="alert">Aplica la migración database/contenido_tienda.sql para poder gestionar las redes sociales.</p>
                    <?php endif; ?>
                    <form class="formulario-producto formulario-contenido" method="post">
                        <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                        <input type="hidden" name="accion" value="guardar_red">
                        <input type="hidden" name="seccion" value="redes">
                        <input type="hidden" name="id" value="0">
                        <div class="campo-producto">
                            <label for="nombre-red-nueva">Nombre de la red</label>
                            <input id="nombre-red-nueva" name="nombre" maxlength="40" required placeholder="Ej. Instagram">
                        </div>
                        <div class="campo-producto">
                            <label for="orden-red-nueva">Orden</label>
                            <input id="orden-red-nueva" name="orden" type="number" min="0" max="1000000" required value="<?= (int) count($redesSociales) ?>">
                        </div>
                        <div class="campo-producto campo-amplio">
                            <label for="url-red-nueva">Enlace HTTPS</label>
                            <input id="url-red-nueva" name="url" type="url" maxlength="500" required placeholder="https://...">
                        </div>
                        <div class="campo-producto campo-amplio">
                            <label class="control-check">
                                <input name="activo" type="checkbox" value="1" checked>
                                Publicar en la tienda
                            </label>
                        </div>
                        <div class="campo-producto campo-amplio acciones-formulario">
                            <button class="boton boton-principal" type="submit">Agregar red social</button>
                        </div>
                    </form>
                </section>

                <section class="tarjeta-admin" aria-labelledby="titulo-redes-actuales">
                    <div class="encabezado-seccion">
                        <div><p class="sobretitulo">Configuración actual</p><h2 id="titulo-redes-actuales">Enlaces publicados</h2></div>
                    </div>
                    <div class="lista-edicion-contenido">
                        <?php if (!$redesSociales): ?>
                            <p class="tabla-vacia">Todavía no hay redes sociales configuradas.</p>
                        <?php else: ?>
                            <?php foreach ($redesSociales as $redSocial): ?>
                                <section class="metodo-edicion-contenido red-edicion-contenido" aria-labelledby="red-<?= (int) $redSocial['id'] ?>">
                                    <div class="encabezado-seccion">
                                        <div><h3 id="red-<?= (int) $redSocial['id'] ?>"><?= escapar_admin($redSocial['nombre']) ?></h3></div>
                                        <span class="estado-contenido <?= (int) $redSocial['activo'] === 1 ? 'publicado' : '' ?>"><?= (int) $redSocial['activo'] === 1 ? 'Publicada' : 'Oculta' ?></span>
                                    </div>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                                        <input type="hidden" name="accion" value="guardar_red">
                                        <input type="hidden" name="seccion" value="redes">
                                        <input type="hidden" name="id" value="<?= (int) $redSocial['id'] ?>">
                                        <div class="campos-red-edicion">
                                            <div class="campo-producto">
                                                <label for="nombre-red-<?= (int) $redSocial['id'] ?>">Nombre</label>
                                                <input id="nombre-red-<?= (int) $redSocial['id'] ?>" name="nombre" maxlength="40" required value="<?= escapar_admin($redSocial['nombre']) ?>">
                                            </div>
                                            <div class="campo-producto">
                                                <label for="orden-red-<?= (int) $redSocial['id'] ?>">Orden</label>
                                                <input id="orden-red-<?= (int) $redSocial['id'] ?>" name="orden" type="number" min="0" max="1000000" required value="<?= (int) $redSocial['orden'] ?>">
                                            </div>
                                            <div class="campo-producto campo-amplio">
                                                <label for="url-red-<?= (int) $redSocial['id'] ?>">Enlace HTTPS</label>
                                                <input id="url-red-<?= (int) $redSocial['id'] ?>" name="url" type="url" maxlength="500" required value="<?= escapar_admin($redSocial['url']) ?>">
                                            </div>
                                            <div class="campo-producto campo-amplio">
                                                <label class="control-check">
                                                    <input name="activo" type="checkbox" value="1" <?= (int) $redSocial['activo'] === 1 ? 'checked' : '' ?>>
                                                    Publicar en la tienda
                                                </label>
                                            </div>
                                        </div>
                                        <div class="acciones-formulario">
                                            <button class="boton boton-principal boton-ajustado" type="submit">Guardar red</button>
                                        </div>
                                    </form>
                                    <form method="post" onsubmit="return confirm('¿Eliminar esta red social?');">
                                        <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                                        <input type="hidden" name="accion" value="eliminar_red">
                                        <input type="hidden" name="seccion" value="redes">
                                        <input type="hidden" name="id" value="<?= (int) $redSocial['id'] ?>">
                                        <button class="boton boton-peligro boton-pequeno" type="submit">Eliminar</button>
                                    </form>
                                </section>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            <?php else: ?>
                <section class="tarjeta-admin" aria-labelledby="titulo-negocios">
                    <div class="encabezado-seccion">
                        <div><p class="sobretitulo">Fichas independientes</p><h2 id="titulo-negocios">Nuestros negocios</h2></div>
                    </div>
                    <p class="texto-ayuda-contenido">El segundo registro está creado para completarlo después. Solo se publicarán los campos que tengan información configurada.</p>
                    <div class="lista-edicion-contenido">
                        <?php foreach ($negocios as $negocio): ?>
                            <section class="negocio-edicion-contenido" aria-labelledby="negocio-<?= (int) $negocio['id'] ?>">
                                <div class="encabezado-seccion">
                                    <div><p class="sobretitulo">Negocio #<?= (int) $negocio['id'] ?></p><h3 id="negocio-<?= (int) $negocio['id'] ?>"><?= escapar_admin($negocio['nombre']) ?></h3></div>
                                    <?php if ($negocio['logotipo']): ?>
                                        <img class="miniatura-contenido logotipo-contenido" src="../<?= escapar_admin($negocio['logotipo']) ?>" alt="Logotipo de <?= escapar_admin($negocio['nombre']) ?>">
                                    <?php endif; ?>
                                </div>
                                <form class="formulario-producto formulario-contenido" method="post" enctype="multipart/form-data">
                                    <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                                    <input type="hidden" name="accion" value="guardar_negocio">
                                    <input type="hidden" name="seccion" value="negocios">
                                    <input type="hidden" name="id" value="<?= (int) $negocio['id'] ?>">
                                    <div class="campo-producto">
                                        <label for="nombre-negocio-<?= (int) $negocio['id'] ?>">Nombre</label>
                                        <input id="nombre-negocio-<?= (int) $negocio['id'] ?>" name="nombre" maxlength="150" required value="<?= escapar_admin($negocio['nombre']) ?>">
                                    </div>
                                    <div class="campo-producto">
                                        <label for="telefono-negocio-<?= (int) $negocio['id'] ?>">Teléfono</label>
                                        <input id="telefono-negocio-<?= (int) $negocio['id'] ?>" name="telefono" maxlength="25" value="<?= escapar_admin($negocio['telefono']) ?>">
                                    </div>
                                    <div class="campo-producto campo-amplio">
                                        <label for="descripcion-negocio-<?= (int) $negocio['id'] ?>">Descripción</label>
                                        <textarea id="descripcion-negocio-<?= (int) $negocio['id'] ?>" name="descripcion" maxlength="5000"><?= escapar_admin($negocio['descripcion']) ?></textarea>
                                    </div>
                                    <div class="campo-producto campo-amplio">
                                        <label for="direccion-negocio-<?= (int) $negocio['id'] ?>">Dirección</label>
                                        <textarea id="direccion-negocio-<?= (int) $negocio['id'] ?>" name="direccion" maxlength="1000"><?= escapar_admin($negocio['direccion']) ?></textarea>
                                    </div>
                                    <div class="campo-producto">
                                        <label for="whatsapp-negocio-<?= (int) $negocio['id'] ?>">WhatsApp (opcional; si coincide con el teléfono, se usa ese número)</label>
                                        <input id="whatsapp-negocio-<?= (int) $negocio['id'] ?>" name="whatsapp" inputmode="numeric" maxlength="25" value="<?= escapar_admin($negocio['whatsapp']) ?>">
                                    </div>
                                    <div class="campo-producto">
                                        <label for="horario-negocio-<?= (int) $negocio['id'] ?>">Horario</label>
                                        <input id="horario-negocio-<?= (int) $negocio['id'] ?>" name="horario" maxlength="255" value="<?= escapar_admin($negocio['horario']) ?>">
                                    </div>
                                    <div class="campo-producto campo-amplio">
                                        <label for="mapa-negocio-<?= (int) $negocio['id'] ?>">Enlace de Google Maps u OpenStreetMap</label>
                                        <input id="mapa-negocio-<?= (int) $negocio['id'] ?>" name="mapa_url" type="url" maxlength="500" value="<?= escapar_admin($negocio['mapa_url']) ?>">
                                    </div>
                                    <div class="campo-producto campo-fotografia">
                                        <label for="logotipo-<?= (int) $negocio['id'] ?>">Logotipo <span>(JPG, PNG o WEBP; máximo 5 MB)</span></label>
                                        <input id="logotipo-<?= (int) $negocio['id'] ?>" name="logotipo" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                                    </div>
                                    <div class="campo-producto campo-fotografia">
                                        <label for="fotografias-<?= (int) $negocio['id'] ?>">Fotografías <span>(puedes seleccionar varias)</span></label>
                                        <input id="fotografias-<?= (int) $negocio['id'] ?>" name="fotografias[]" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple>
                                    </div>
                                    <div class="campo-producto campo-amplio">
                                        <label class="control-check">
                                            <input name="activo" type="checkbox" value="1" <?= (int) $negocio['activo'] === 1 ? 'checked' : '' ?>>
                                            Mostrar este negocio en la tienda
                                        </label>
                                    </div>
                                    <div class="campo-producto campo-amplio acciones-formulario">
                                        <button class="boton boton-principal" type="submit">Guardar negocio</button>
                                    </div>
                                </form>
                                <?php if ($negocio['fotografias']): ?>
                                    <div class="galeria-contenido" aria-label="Fotografías actuales">
                                        <?php foreach ($negocio['fotografias'] as $foto): ?>
                                            <div>
                                                <img class="miniatura-contenido" src="../<?= escapar_admin($foto['ruta']) ?>" alt="Fotografía de <?= escapar_admin($negocio['nombre']) ?>">
                                                <form method="post" onsubmit="return confirm('¿Eliminar esta fotografía?');">
                                                    <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                                                    <input type="hidden" name="accion" value="eliminar_fotografia">
                                                    <input type="hidden" name="seccion" value="negocios">
                                                    <input type="hidden" name="negocio_id" value="<?= (int) $negocio['id'] ?>">
                                                    <input type="hidden" name="fotografia_id" value="<?= (int) $foto['id'] ?>">
                                                    <button class="boton boton-peligro boton-pequeno" type="submit">Quitar foto</button>
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </section>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>