<?php
require_once __DIR__ . '/../includes/conexion.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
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

function token_csrf_admin()
{
    if (empty($_SESSION['csrf_admin'])) {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_admin'];
}

function token_csrf_admin_valido($token)
{
    return isset($_SESSION['csrf_admin'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_admin'], $token);
}

function campo_post_admin($campo)
{
    return isset($_POST[$campo]) && is_string($_POST[$campo])
        ? $_POST[$campo]
        : '';
}

function escapar_admin($valor)
{
    return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
}
