<?php
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}

$token = campo_post_admin('csrf_token');
if (!token_csrf_admin_valido($token)) {
    http_response_code(403);
    exit('La solicitud para cerrar sesión no es válida. Vuelve al panel e inténtalo nuevamente.');
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $parametrosCookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $parametrosCookie['path'],
        'domain' => $parametrosCookie['domain'],
        'secure' => $parametrosCookie['secure'],
        'httponly' => $parametrosCookie['httponly'],
        'samesite' => isset($parametrosCookie['samesite']) ? $parametrosCookie['samesite'] : 'Lax',
    ]);
}

session_destroy();

header('Location: login.php');
exit;
