<?php
$entornoTienda = getenv('CHIKITA_ENV');
if ($entornoTienda === false || $entornoTienda === '') {
    $hostSolicitud = isset($_SERVER['HTTP_HOST'])
        ? strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']))
        : '';
    $entornoTienda = PHP_SAPI === 'cli'
        || in_array($hostSolicitud, ['localhost', '127.0.0.1', '::1'], true)
        ? 'development'
        : 'production';
}

if ($entornoTienda === 'development') {
    $servidor = getenv('CHIKITA_DB_HOST') ?: 'localhost';
    $usuario = getenv('CHIKITA_DB_USER');
    $contrasena = getenv('CHIKITA_DB_PASSWORD');
    $basedatos = getenv('CHIKITA_DB_NAME') ?: 'chikita_mosha';

    if ($usuario === false) {
        $usuario = 'root';
    }
    if ($contrasena === false) {
        $contrasena = '';
    }
} else {
    $archivoConfiguracion = dirname(__DIR__) . '/configuracion_servidor.php';
    if (!is_file($archivoConfiguracion)) {
        error_log('No existe la configuración de producción.');
        http_response_code(500);
        exit('La configuración de la tienda está incompleta.');
    }

    $configuracion = require $archivoConfiguracion;

    $servidor = $configuracion['host'] ?? '';
    $usuario = $configuracion['usuario'] ?? '';
    $contrasena = $configuracion['contrasena'] ?? '';
    $basedatos = $configuracion['basedatos'] ?? '';

    if ($servidor === '' || $usuario === ''
        || $contrasena === '' || $basedatos === ''
    ) {
        error_log('La configuración de producción está incompleta.');
        http_response_code(500);
        exit('La configuración de la tienda está incompleta.');
    }
}

$conexion = new mysqli(
    $servidor,
    $usuario,
    $contrasena,
    $basedatos
);

if ($conexion->connect_error) {
    error_log('No se pudo conectar a MariaDB: ' . $conexion->connect_error);
    http_response_code(500);
    exit('No se pudo conectar con la base de datos.');
}

if (!$conexion->set_charset('utf8mb4')) {
    error_log('No se pudo configurar la conexión MariaDB en utf8mb4.');
    http_response_code(500);
    exit('No se pudo preparar la conexión con la base de datos.');
}
?>