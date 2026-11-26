<?php
// Servidor local de pruebas: simula únicamente los endpoints del SDK usados por Chikita Mosha.
// No contacta a Mercado Pago y no acepta credenciales reales.

function estadoArchivo(): string
{
    $archivo = getenv('CM_MP_FAKE_STATE');
    if (!is_string($archivo) || $archivo === '') {
        $archivo = sys_get_temp_dir() . '/chikita_mp_fake_state.json';
    }

    return $archivo;
}

function leerEstado(): array
{
    $archivo = estadoArchivo();
    if (!is_file($archivo)) {
        return ['preferencias' => [], 'pagos' => []];
    }
    $datos = json_decode((string) file_get_contents($archivo), true);

    return is_array($datos) ? $datos : ['preferencias' => [], 'pagos' => []];
}

function guardarEstado(array $estado): void
{
    file_put_contents(estadoArchivo(), json_encode($estado), LOCK_EX);
}

function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos);
    exit;
}

$ruta = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$metodo = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$estado = leerEstado();

if ($ruta === '/_control' && $metodo === 'POST') {
    $cuerpo = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($cuerpo) || !isset($cuerpo['id'])) {
        responder(400, ['error' => 'id requerido']);
    }
    $id = (int) $cuerpo['id'];
    $estado['pagos'][(string) $id] = [
        'id' => $id,
        'status' => (string) ($cuerpo['status'] ?? 'pending'),
        'status_detail' => (string) ($cuerpo['status_detail'] ?? 'test'),
        'external_reference' => (string) ($cuerpo['external_reference'] ?? ''),
        'transaction_amount' => (float) ($cuerpo['transaction_amount'] ?? 0),
        'currency_id' => (string) ($cuerpo['currency_id'] ?? 'MXN'),
        'live_mode' => (bool) ($cuerpo['live_mode'] ?? false),
    ];
    guardarEstado($estado);
    responder(200, ['ok' => true]);
}

if ($ruta === '/_state' && $metodo === 'GET') {
    responder(200, $estado);
}

if ($ruta === '/checkout/preferences' && $metodo === 'POST') {
    $cuerpo = json_decode((string) file_get_contents('php://input'), true);
    $cuerpo = is_array($cuerpo) ? $cuerpo : [];
    $clave = '';
    foreach ($_SERVER as $nombre => $valor) {
        if (strtolower((string) $nombre) === 'http_x_idempotency_key') {
            $clave = (string) $valor;
            break;
        }
    }
    if ($clave !== '' && isset($estado['preferencias'][$clave])) {
        responder(200, $estado['preferencias'][$clave]);
    }
    $numero = count($estado['preferencias']) + 1;
    $id = 'PREF-TEST-' . str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    $pref = [
        'id' => $id,
        'init_point' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=' . $id,
        'sandbox_init_point' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=' . $id . '&sandbox=1',
        'external_reference' => (string) ($cuerpo['external_reference'] ?? ''),
        'solicitud' => $cuerpo,
    ];
    $estado['preferencias'][$clave] = $pref;
    guardarEstado($estado);
    responder(201, $pref);
}

if (preg_match('#^/v1/payments/([0-9]+)$#D', $ruta, $partes) === 1 && $metodo === 'GET') {
    $id = $partes[1];
    if (!isset($estado['pagos'][$id])) {
        responder(404, ['error' => 'pago no configurado']);
    }
    responder(200, $estado['pagos'][$id]);
}

responder(404, ['error' => 'endpoint no simulado']);
