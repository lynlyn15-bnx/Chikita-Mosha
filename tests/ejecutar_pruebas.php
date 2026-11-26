<?php
// Pruebas locales de extremo a extremo con una API de Mercado Pago simulada.
// No usan credenciales reales y limpian los datos temporales que crean.

$raiz = dirname(__DIR__);
$siteUrl = 'http://127.0.0.1:8123';
$apiFalsa = 'http://127.0.0.1:8129';
$tokenPrueba = 'TEST-token-falso-solo-pruebas-locales';
$secretoPrueba = 'secreto-falso-solo-pruebas-locales';
$correoPrueba = 'prueba.mp.' . date('His') . '@ejemplo.invalid';
$contrasenaPrueba = 'Prueba123!';
$archivoEstado = sys_get_temp_dir() . '/chikita_mp_estado_' . getmypid() . '.json';
$archivoCookies = sys_get_temp_dir() . '/chikita_mp_cookies_' . getmypid() . '.txt';
$logApp = sys_get_temp_dir() . '/chikita_mp_app_' . getmypid() . '.log';
$logApi = sys_get_temp_dir() . '/chikita_mp_api_' . getmypid() . '.log';
$idCliente = 0;
$idProducto = 0;
$pedidosCreados = [];
$procesos = [];
$comprobaciones = 0;

function verificar(bool $condicion, string $descripcion): void
{
    global $comprobaciones;
    if (!$condicion) {
        throw new RuntimeException('FALLO: ' . $descripcion);
    }
    $comprobaciones++;
    echo "OK: " . $descripcion . PHP_EOL;
}

function httpLlamada(string $url, array $opciones = []): array
{
    $ch = curl_init($url);
    $porDefecto = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 25,
    ];
    curl_setopt_array($ch, $opciones + $porDefecto);
    $respuesta = curl_exec($ch);
    if ($respuesta === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('Error HTTP al llamar ' . $url . ': ' . $error);
    }
    $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $tamanoCabecera = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    return [
        'codigo' => $codigo,
        'cabeceras' => substr((string) $respuesta, 0, $tamanoCabecera),
        'cuerpo' => substr((string) $respuesta, $tamanoCabecera),
    ];
}

function campoOculto(string $html, string $nombre): string
{
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);
    $nodos = $xpath->query('//input[@type="hidden" and @name="' . $nombre . '"]');
    if (!$nodos || $nodos->length === 0) {
        return '';
    }

    return (string) $nodos->item(0)->getAttribute('value');
}

function iniciarServidor(string $comando, array $variables, string $log)
{
    $descriptores = [
        0 => ['pipe', 'r'],
        1 => ['file', $log, 'a'],
        2 => ['file', $log, 'a'],
    ];
    $proceso = proc_open($comando, $descriptores, $tuberias, $GLOBALS['raiz'], $variables);
    if (!is_resource($proceso)) {
        throw new RuntimeException('No se pudo iniciar: ' . $comando);
    }
    fclose($tuberias[0]);
    $GLOBALS['procesos'][] = $proceso;

    return $proceso;
}

function esperarServidor(string $url): void
{
    for ($intento = 0; $intento < 60; $intento++) {
        try {
            $respuesta = httpLlamada($url);
            if ($respuesta['codigo'] > 0) {
                return;
            }
        } catch (Throwable $error) {
            usleep(150000);
        }
    }
    throw new RuntimeException('El servidor local no respondió: ' . $url);
}

function estadoFake(): array
{
    global $archivoEstado;
    if (!is_file($archivoEstado)) {
        return ['preferencias' => [], 'pagos' => []];
    }
    $datos = json_decode((string) file_get_contents($archivoEstado), true);

    return is_array($datos) ? $datos : ['preferencias' => [], 'pagos' => []];
}

function configurarPagoFake(int $idPago, string $estado, string $referencia, float $importe): void
{
    global $apiFalsa;
    $cuerpo = json_encode([
        'id' => $idPago,
        'status' => $estado,
        'status_detail' => $estado === 'approved' ? 'acc-approved' : 'cc-rejected',
        'external_reference' => $referencia,
        'transaction_amount' => $importe,
        'currency_id' => 'MXN',
        'live_mode' => false,
    ]);
    $respuesta = httpLlamada($apiFalsa . '/_control', [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $cuerpo,
    ]);
    verificar($respuesta['codigo'] === 200, 'Se configuró el pago simulado ' . $idPago . ' (' . $estado . ')');
}

function firmarNotificacion(string $secreto, int $idPago, string $requestId, int $ts): string
{
    $manifiesto = 'id:' . $idPago . ';request-id:' . $requestId . ';ts:' . $ts . ';';

    return 'ts=' . $ts . ',v1=' . hash_hmac('sha256', $manifiesto, $secreto);
}

function enviarWebhook(int $idPago, string $requestId, string $firma): array
{
    global $siteUrl;
    $url = $siteUrl . '/webhook_mercadopago.php?type=payment&data.id=' . $idPago;

    return httpLlamada($url, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-Signature: ' . $firma,
            'X-Request-Id: ' . $requestId,
        ],
        CURLOPT_POSTFIELDS => json_encode(['type' => 'payment', 'data' => ['id' => $idPago]]),
    ]);
}

function enviarWebhookIncompleto(string $url, array $cabeceras): array
{
    return httpLlamada($url, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $cabeceras),
        CURLOPT_POSTFIELDS => json_encode(['type' => 'payment', 'data' => ['id' => 900001]]),
    ]);
}

function estadoPedido(mysqli $conexion, int $idPedido): string
{
    $consulta = $conexion->prepare('SELECT estado FROM pedidos WHERE id = ? LIMIT 1');
    $consulta->bind_param('i', $idPedido);
    $consulta->execute();
    $estado = (string) $consulta->get_result()->fetch_assoc()['estado'];
    $consulta->close();

    return $estado;
}

function crearPedidoHttp(string $siteUrl, string $archivoCookies): int
{
    $opcionesCookie = [
        CURLOPT_COOKIEFILE => $archivoCookies,
        CURLOPT_COOKIEJAR => $archivoCookies,
    ];
    $carrito = httpLlamada($siteUrl . '/carrito.php', $opcionesCookie);
    verificar($carrito['codigo'] === 200 && strpos($carrito['cuerpo'], 'Mi carrito') !== false,
        'El carrito muestra el producto reservado');

    $checkout = httpLlamada($siteUrl . '/finalizar_pedido.php', $opcionesCookie);
    $csrf = campoOculto($checkout['cuerpo'], 'csrf_token');
    $tokenPedido = campoOculto($checkout['cuerpo'], 'token_pedido');
    verificar($csrf !== '' && preg_match('/^[a-f0-9]{64}$/D', $tokenPedido) === 1,
        'Finalizar pedido entregó token CSRF y token de un solo uso');

    $confirmacion = httpLlamada($siteUrl . '/finalizar_pedido.php', $opcionesCookie + [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'csrf_token' => $csrf,
            'token_pedido' => $tokenPedido,
        ]),
    ]);
    verificar($confirmacion['codigo'] === 303, 'La confirmación del pedido redirige (303)');
    preg_match('/pedido_confirmado\.php\?id=([0-9]+)/', $confirmacion['cabeceras'], $coincidencias);

    return isset($coincidencias[1]) ? (int) $coincidencias[1] : 0;
}

$fallo = null;
try {
    @unlink($archivoEstado);
    @unlink($archivoCookies);

    $variables = getenv();
    if (!is_array($variables)) {
        $variables = [];
    }
    $variables['CHIKITA_ENV'] = 'development';
    $variables['CHIKITA_MP_MODE'] = 'sandbox';
    $variables['CHIKITA_MP_ACCESS_TOKEN'] = $tokenPrueba;
    $variables['CHIKITA_MP_WEBHOOK_SECRET'] = $secretoPrueba;
    $variables['CHIKITA_MP_SITE_URL'] = $siteUrl;
    $variables['CHIKITA_MP_API_BASE_URL'] = $apiFalsa;
    $variables['CM_MP_FAKE_STATE'] = $archivoEstado;

    putenv('CHIKITA_ENV=development');
    putenv('CHIKITA_MP_MODE=sandbox');
    putenv('CHIKITA_MP_ACCESS_TOKEN=' . $tokenPrueba);
    putenv('CHIKITA_MP_WEBHOOK_SECRET=' . $secretoPrueba);
    putenv('CHIKITA_MP_SITE_URL=' . $siteUrl);
    putenv('CHIKITA_MP_API_BASE_URL=' . $apiFalsa);

    require_once $raiz . '/cliente_auth.php';
    require_once $raiz . '/includes/reservas.php';
    require_once $raiz . '/pedidos_cliente.php';
    require_once $raiz . '/includes/mercadopago.php';

    $php = 'C:\\xampp\\php\\php.exe';
    iniciarServidor('"' . $php . '" -S 127.0.0.1:8123 -t "' . $raiz . '"', $variables, $logApp);
    iniciarServidor(
        '"' . $php . '" -S 127.0.0.1:8129 "' . $raiz . '\\tests\\fake_mercadopago_api.php"',
        $variables,
        $logApi
    );
    esperarServidor($siteUrl . '/index.php');
    esperarServidor($apiFalsa . '/_state');
    verificar(true, 'Se iniciaron los servidores locales de tienda y API simulada');
    verificar($conexion instanceof mysqli, 'La tienda se conectó a la base de datos local de pruebas');

    $consultaCategoria = $conexion->query('SELECT id FROM categorias ORDER BY id LIMIT 1');
    $categoria = $consultaCategoria->fetch_assoc();
    $consultaCategoria->close();
    verificar(is_array($categoria), 'Existe una categoría para el producto temporal');

    $insertarCliente = $conexion->prepare(
        "INSERT INTO usuarios (nombre, correo, contrasena, rol) VALUES ('Cliente prueba MP', ?, ?, 'cliente')"
    );
    $hash = password_hash($contrasenaPrueba, PASSWORD_DEFAULT);
    $insertarCliente->bind_param('ss', $correoPrueba, $hash);
    $insertarCliente->execute();
    $idCliente = (int) $conexion->insert_id;
    $insertarCliente->close();

    $insertarProducto = $conexion->prepare(
        "INSERT INTO productos (nombre, precio, existencia, id_categoria)
         VALUES ('Producto temporal prueba MP', '15.00', 10, ?)"
    );
    $insertarProducto->bind_param('i', $categoria['id']);
    $insertarProducto->execute();
    $idProducto = (int) $conexion->insert_id;
    $insertarProducto->close();
    verificar($idCliente > 0 && $idProducto > 0, 'Se crearon cliente y producto temporales');

    $opcionesCookie = [
        CURLOPT_COOKIEFILE => $archivoCookies,
        CURLOPT_COOKIEJAR => $archivoCookies,
    ];
    $paginaLogin = httpLlamada($siteUrl . '/login_cliente.php', $opcionesCookie);
    $csrfLogin = campoOculto($paginaLogin['cuerpo'], 'csrf_token');
    $login = httpLlamada($siteUrl . '/login_cliente.php', $opcionesCookie + [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'csrf_token' => $csrfLogin,
            'correo' => $correoPrueba,
            'contrasena' => $contrasenaPrueba,
        ]),
    ]);
    verificar($login['codigo'] === 302, 'Inicio de sesión HTTP del cliente de prueba');

    // Pedido aprobado.
    reservar_unidades_cliente($conexion, $idCliente, $idProducto, 2);
    $idPedidoAprobado = crearPedidoHttp($siteUrl, $archivoCookies);
    $pedidosCreados[] = $idPedidoAprobado;
    verificar($idPedidoAprobado > 0, 'Se creó el pedido #' . $idPedidoAprobado . ' desde el flujo web');
    verificar(estadoPedido($conexion, $idPedidoAprobado) === 'pendiente', 'El pedido nuevo queda pendiente');

    $consultaCheckout = $conexion->prepare('SELECT checkout_token FROM checkout_pedidos WHERE id_pedido = ?');
    $consultaCheckout->bind_param('i', $idPedidoAprobado);
    $consultaCheckout->execute();
    $tokenCheckout = (string) $consultaCheckout->get_result()->fetch_assoc()['checkout_token'];
    $consultaCheckout->close();
    verificar(preg_match('/^[a-f0-9]{64}$/D', $tokenCheckout) === 1,
        'El pedido quedó vinculado a un token de checkout único');

    $consultaReserva = $conexion->prepare(
        "SELECT COUNT(*) AS activas FROM reservas_carrito
         WHERE id_usuario = ? AND id_producto = ? AND estado = 'activa'"
    );
    $consultaReserva->bind_param('ii', $idCliente, $idProducto);
    $consultaReserva->execute();
    $reservasActivas = (int) $consultaReserva->get_result()->fetch_assoc()['activas'];
    $consultaReserva->close();
    verificar($reservasActivas === 0, 'La reserva se consumió al crear el pedido (flujo original intacto)');

    $inicioPago = httpLlamada($siteUrl . '/pago_mercadopago.php?id=' . $idPedidoAprobado, $opcionesCookie);
    verificar($inicioPago['codigo'] === 303, 'El inicio de pago redirige al checkout (303)');
    preg_match('/^Location:\s*(\S+)/mi', $inicioPago['cabeceras'], $ubicacion);
    $urlCheckout = isset($ubicacion[1]) ? trim($ubicacion[1]) : '';
    verificar(strpos($urlCheckout, 'mercadopago.com') !== false,
        'La redirección apunta al checkout de Mercado Pago (simulado)');

    $estadoFake = estadoFake();
    $preferencias = array_values($estadoFake['preferencias'] ?? []);
    verificar(count($preferencias) === 1, 'Se creó una sola preferencia de pago');
    $preferencia = $preferencias[0];
    verificar(($preferencia['external_reference'] ?? '') === $tokenCheckout,
        'La preferencia referencia el token del pedido correcto');
    verificar(abs((float) ($preferencia['solicitud']['items'][0]['unit_price'] ?? 0) - 15.0) < 0.01,
        'El importe enviado a Mercado Pago coincide con el producto');

    $reintentoPago = httpLlamada($siteUrl . '/pago_mercadopago.php?id=' . $idPedidoAprobado, $opcionesCookie);
    verificar($reintentoPago['codigo'] === 303, 'Un segundo intento de pago reutiliza el checkout');
    verificar(count(estadoFake()['preferencias'] ?? []) === 1, 'No se creó una preferencia duplicada');

    $consultaCheckoutMp = $conexion->prepare('SELECT COUNT(*) AS total FROM mercadopago_checkout WHERE id_pedido = ?');
    $consultaCheckoutMp->bind_param('i', $idPedidoAprobado);
    $consultaCheckoutMp->execute();
    $filasCheckout = (int) $consultaCheckoutMp->get_result()->fetch_assoc()['total'];
    $consultaCheckoutMp->close();
    verificar($filasCheckout === 1, 'Solo existe un registro de checkout para el pedido');

    $idPagoAprobado = 900001;
    configurarPagoFake($idPagoAprobado, 'approved', $tokenCheckout, 30.00);

    $ts = time();
    $requestIdAprobado = 'req-aprobado-' . $ts;
    $firmaCorrecta = firmarNotificacion($secretoPrueba, $idPagoAprobado, $requestIdAprobado, $ts);
    verificar(mp_validar_firma_webhook($firmaCorrecta, $requestIdAprobado, (string) $idPagoAprobado),
        'La firma válida del webhook se acepta');
    verificar(!mp_validar_firma_webhook($firmaCorrecta, 'otro-request', (string) $idPagoAprobado),
        'Una firma con otro request-id se rechaza');

    $urlWebhookFirmado = $siteUrl . '/webhook_mercadopago.php?type=payment&data.id=' . $idPagoAprobado;
    $respuestasIncompletas = [
        'firma' => enviarWebhookIncompleto($urlWebhookFirmado, [
            'X-Request-Id: ' . $requestIdAprobado,
        ]),
        'request-id' => enviarWebhookIncompleto($urlWebhookFirmado, [
            'X-Signature: ' . $firmaCorrecta,
        ]),
        'data.id' => enviarWebhookIncompleto($siteUrl . '/webhook_mercadopago.php?type=payment', [
            'X-Signature: ' . $firmaCorrecta,
            'X-Request-Id: ' . $requestIdAprobado,
        ]),
    ];
    foreach ($respuestasIncompletas as $campo => $respuesta) {
        verificar($respuesta['codigo'] === 400 && trim($respuesta['cuerpo']) === 'Notificación incompleta.',
            'El webhook responde 400 genérico cuando falta ' . $campo);
    }
    verificar(estadoPedido($conexion, $idPedidoAprobado) === 'pendiente',
        'Las notificaciones incompletas no cambian el estado del pedido');

    $webhookInvalido = enviarWebhook(
        $idPagoAprobado,
        'firma-mala',
        firmarNotificacion('secreto-incorrecto', $idPagoAprobado, 'firma-mala', $ts)
    );
    verificar($webhookInvalido['codigo'] === 401, 'El webhook rechaza firmas inválidas con 401');
    verificar(estadoPedido($conexion, $idPedidoAprobado) === 'pendiente',
        'Una notificación inválida no cambia el estado del pedido');

    $retorno = httpLlamada($siteUrl . '/pedido_confirmado.php?id=' . $idPedidoAprobado . '&pago=retorno', $opcionesCookie);
    verificar($retorno['codigo'] === 200 && strpos($retorno['cuerpo'], 'Estamos verificando tu pago') !== false,
        'El regreso del cliente muestra aviso de verificación');
    verificar(estadoPedido($conexion, $idPedidoAprobado) === 'pendiente',
        'El regreso del cliente NO marca el pedido como pagado');

    $webhookAprobado = enviarWebhook($idPagoAprobado, $requestIdAprobado, $firmaCorrecta);
    verificar($webhookAprobado['codigo'] === 200, 'Se recibió y aceptó la notificación aprobada');
    verificar(estadoPedido($conexion, $idPedidoAprobado) === 'pagado',
        'El pedido se marca como pagado solo después de verificar el pago');

    $webhookRepetido = enviarWebhook($idPagoAprobado, $requestIdAprobado, $firmaCorrecta);
    verificar($webhookRepetido['codigo'] === 200, 'Una notificación repetida responde 200');
    $consultaPagos = $conexion->prepare('SELECT COUNT(*) AS total FROM mercadopago_pagos WHERE payment_id = ?');
    $consultaPagos->bind_param('i', $idPagoAprobado);
    $consultaPagos->execute();
    $filasPago = (int) $consultaPagos->get_result()->fetch_assoc()['total'];
    $consultaPagos->close();
    verificar($filasPago === 1, 'El pago aprobado quedó registrado una sola vez');

    // Pedido rechazado.
    reservar_unidades_cliente($conexion, $idCliente, $idProducto, 2);
    $idPedidoRechazado = crearPedidoHttp($siteUrl, $archivoCookies);
    $pedidosCreados[] = $idPedidoRechazado;
    verificar($idPedidoRechazado > 0, 'Se creó el pedido #' . $idPedidoRechazado . ' para la prueba de rechazo');

    $consultaTokenRechazo = $conexion->prepare('SELECT checkout_token FROM checkout_pedidos WHERE id_pedido = ?');
    $consultaTokenRechazo->bind_param('i', $idPedidoRechazado);
    $consultaTokenRechazo->execute();
    $tokenRechazo = (string) $consultaTokenRechazo->get_result()->fetch_assoc()['checkout_token'];
    $consultaTokenRechazo->close();

    $inicioPagoRechazo = httpLlamada($siteUrl . '/pago_mercadopago.php?id=' . $idPedidoRechazado, $opcionesCookie);
    verificar($inicioPagoRechazo['codigo'] === 303, 'Se inició el pago del pedido que será rechazado');

    $idPagoRechazado = 900002;
    configurarPagoFake($idPagoRechazado, 'rejected', $tokenRechazo, 30.00);
    $requestIdRechazo = 'req-rechazado-' . $ts;
    $webhookRechazado = enviarWebhook(
        $idPagoRechazado,
        $requestIdRechazo,
        firmarNotificacion($secretoPrueba, $idPagoRechazado, $requestIdRechazo, $ts)
    );
    verificar($webhookRechazado['codigo'] === 200, 'Se recibió la notificación de pago rechazado');
    verificar(estadoPedido($conexion, $idPedidoRechazado) === 'pago_rechazado',
        'El pedido pasa a pago_rechazado tras verificar el rechazo');

    $nuevoIntento = httpLlamada($siteUrl . '/pedido_confirmado.php?id=' . $idPedidoRechazado, $opcionesCookie);
    verificar(strpos($nuevoIntento['cuerpo'], 'Pagar con Mercado Pago') !== false,
        'Después de un rechazo se conserva la opción de volver a pagar');
    $estadoWhatsappConservado = strpos($nuevoIntento['cuerpo'], 'Continuar por WhatsApp') !== false
        || strpos($nuevoIntento['cuerpo'], 'pendiente de configurar en configuracion_whatsapp.php') !== false;
    verificar($estadoWhatsappConservado, 'El estado del método WhatsApp se conserva sin cambios');

    $consultaMetodos = $conexion->query('SELECT nombre FROM metodos_pago_tienda ORDER BY id');
    $metodosPago = [];
    if ($consultaMetodos instanceof mysqli_result) {
        while ($metodo = $consultaMetodos->fetch_assoc()) {
            $metodosPago[] = (string) $metodo['nombre'];
        }
        $consultaMetodos->close();
    }
    verificar(count($metodosPago) > 0, 'Existen métodos de pago informativos configurados');

    $formasPago = httpLlamada($siteUrl . '/formas_pago.php', $opcionesCookie);
    $metodosAusentes = array_values(array_filter(
        $metodosPago,
        static fn (string $nombre): bool => strpos($formasPago['cuerpo'], $nombre) === false
    ));
    verificar($formasPago['codigo'] === 200
        && strpos($formasPago['cuerpo'], 'Formas de pago') !== false
        && $metodosAusentes === [],
        'La página de formas de pago sigue mostrando todos los métodos existentes');

    // Protección de credenciales y enlace de TikTok.
    $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz));
    $fugas = [];
    foreach ($archivos as $archivo) {
        $ruta = str_replace('\\', '/', $archivo->getPathname());
        if (!$archivo->isFile() || strpos($ruta, '/vendor/') !== false
            || strpos($ruta, '/tests/') !== false
        ) {
            continue;
        }
        $contenido = (string) file_get_contents($archivo->getPathname());
        if (strpos($contenido, $tokenPrueba) !== false || strpos($contenido, $secretoPrueba) !== false) {
            $fugas[] = $ruta;
        }
    }
    verificar($fugas === [], 'No hay credenciales de prueba dentro de archivos públicos o de configuración');
    $htaccess = (string) file_get_contents($raiz . '/.htaccess');
    verificar(strpos($htaccess, 'Require all denied') !== false
        && strpos($htaccess, 'configuracion_servidor') !== false,
        'La configuración privada sigue bloqueada desde HTTP');

    foreach ([
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0' => 'escritorio',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Safari/605' => 'móvil',
    ] as $agente => $dispositivo) {
        $pagina = httpLlamada($siteUrl . '/index.php', [
            CURLOPT_USERAGENT => $agente,
        ]);
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($pagina['cuerpo']);
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);
        $enlaces = $xpath->query('//a[@href="https://www.tiktok.com/@chikitamosha8"]');
        verificar($pagina['codigo'] === 200 && $enlaces && $enlaces->length === 1,
            'El enlace oficial de TikTok aparece en ' . $dispositivo);
        if ($enlaces && $enlaces->length === 1) {
            $enlace = $enlaces->item(0);
            verificar($enlace->getAttribute('target') === '_blank'
                && strpos($enlace->getAttribute('rel'), 'noopener') !== false,
                'El enlace de TikTok abre en pestaña nueva con rel seguro en ' . $dispositivo);
        }
    }

    echo PHP_EOL . 'Todas las comprobaciones pasaron: ' . $comprobaciones . PHP_EOL;
} catch (Throwable $error) {
    $fallo = $error;
    echo 'ERROR: ' . $error->getMessage() . PHP_EOL;
    echo 'Traza: ' . $error->getFile() . ':' . $error->getLine() . PHP_EOL;
} finally {
    if (isset($conexion) && $conexion instanceof mysqli) {
        foreach ($pedidosCreados as $idPedido) {
            $conexion->query('DELETE FROM mercadopago_notificaciones WHERE payment_id IN (900001, 900002)');
            $consulta = $conexion->prepare('DELETE FROM mercadopago_pagos WHERE id_pedido = ?');
            $consulta->bind_param('i', $idPedido);
            $consulta->execute();
            $consulta->close();
            $consulta = $conexion->prepare('DELETE FROM mercadopago_checkout WHERE id_pedido = ?');
            $consulta->bind_param('i', $idPedido);
            $consulta->execute();
            $consulta->close();
            $consulta = $conexion->prepare('DELETE FROM checkout_pedidos WHERE id_pedido = ?');
            $consulta->bind_param('i', $idPedido);
            $consulta->execute();
            $consulta->close();
            $consulta = $conexion->prepare('DELETE FROM detalle_pedidos WHERE id_pedido = ?');
            $consulta->bind_param('i', $idPedido);
            $consulta->execute();
            $consulta->close();
            $consulta = $conexion->prepare('DELETE FROM pedidos WHERE id = ?');
            $consulta->bind_param('i', $idPedido);
            $consulta->execute();
            $consulta->close();
        }
        if ($idProducto > 0) {
            $consulta = $conexion->prepare('DELETE FROM movimientos_inventario WHERE id_producto = ?');
            $consulta->bind_param('i', $idProducto);
            $consulta->execute();
            $consulta->close();
        }
        if ($idCliente > 0) {
            $consulta = $conexion->prepare('DELETE FROM reservas_carrito WHERE id_usuario = ?');
            $consulta->bind_param('i', $idCliente);
            $consulta->execute();
            $consulta->close();
        }
        if ($idProducto > 0) {
            $conexion->query('DELETE FROM productos WHERE id = ' . $idProducto);
        }
        if ($idCliente > 0) {
            $conexion->query('DELETE FROM usuarios WHERE id = ' . $idCliente);
        }
    }
    foreach ($procesos as $proceso) {
        if (!is_resource($proceso)) {
            continue;
        }
        $estadoProceso = proc_get_status($proceso);
        $pid = isset($estadoProceso['pid']) ? (int) $estadoProceso['pid'] : 0;
        if ($pid > 0) {
            // En Windows el proceso hijo puede quedar con el puerto abierto; mata el árbol completo.
            exec('taskkill /PID ' . $pid . ' /T /F > NUL 2>&1');
        }
        proc_terminate($proceso);
        proc_close($proceso);
    }
    @unlink($archivoEstado);
    @unlink($archivoCookies);
}

if ($fallo instanceof Throwable) {
    exit(1);
}
