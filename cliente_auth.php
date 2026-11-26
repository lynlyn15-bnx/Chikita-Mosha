<?php
require_once __DIR__ . '/includes/conexion.php';

const NOMBRE_SESION_CLIENTE = 'CMCLIENTESESSID';

if (session_status() === PHP_SESSION_ACTIVE && session_name() !== NOMBRE_SESION_CLIENTE) {
    http_response_code(500);
    exit('No se pudo iniciar una sesión de cliente independiente.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name(NOMBRE_SESION_CLIENTE);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    $conexionSegura = isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower($_SERVER['HTTPS']) !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $conexionSegura,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function token_csrf_cliente()
{
    if (empty($_SESSION['csrf_cliente'])) {
        $_SESSION['csrf_cliente'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_cliente'];
}

function token_csrf_cliente_valido($token)
{
    return isset($_SESSION['csrf_cliente'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_cliente'], $token);
}

function campo_post_cliente($campo)
{
    return isset($_POST[$campo]) && is_string($_POST[$campo])
        ? $_POST[$campo]
        : '';
}

function escapar_cliente($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cliente_autenticado()
{
    return isset($_SESSION['cliente_id'], $_SESSION['cliente_nombre'])
        && is_int($_SESSION['cliente_id'])
        && $_SESSION['cliente_id'] > 0
        && is_string($_SESSION['cliente_nombre']);
}

function destruir_sesion_cliente()
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $parametrosCookie = session_get_cookie_params();
        $cookie = [
            'expires' => time() - 42000,
            'path' => $parametrosCookie['path'],
            'domain' => $parametrosCookie['domain'],
            'secure' => $parametrosCookie['secure'],
            'httponly' => $parametrosCookie['httponly'],
            'samesite' => isset($parametrosCookie['samesite'])
                ? $parametrosCookie['samesite']
                : 'Lax',
        ];
        setcookie(session_name(), '', $cookie);
    }

    session_destroy();
}
