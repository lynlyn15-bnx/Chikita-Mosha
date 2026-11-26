<?php
require_once __DIR__ . '/auth.php';

$idAdminSesion = isset($_SESSION['admin_id']) && is_int($_SESSION['admin_id'])
    ? $_SESSION['admin_id']
    : 0;

if ($idAdminSesion < 1) {
    header('Location: login.php');
    exit;
}

$consultaAdmin = $conexion->prepare(
    'SELECT nombre, contrasena FROM usuarios WHERE id = ? AND rol = ? LIMIT 1'
);
if (!$consultaAdmin) {
    http_response_code(500);
    exit('No se pudo validar la sesión de administración.');
}

$rolAdmin = 'admin';
$consultaAdmin->bind_param('is', $idAdminSesion, $rolAdmin);
$consultaAdmin->execute();
$resultadoAdmin = $consultaAdmin->get_result();
$administradora = $resultadoAdmin->fetch_assoc();
$consultaAdmin->close();

if (!$administradora
    || !isset($_SESSION['admin_hash'])
    || !is_string($_SESSION['admin_hash'])
    || !hash_equals($administradora['contrasena'], $_SESSION['admin_hash'])
) {
    unset($_SESSION['admin_id'], $_SESSION['admin_nombre'], $_SESSION['admin_hash']);
    header('Location: login.php');
    exit;
}

$_SESSION['admin_nombre'] = $administradora['nombre'];
