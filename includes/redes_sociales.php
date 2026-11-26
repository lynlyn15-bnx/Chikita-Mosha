<?php
function redes_sociales_validar_publicas($redes)
{
    $validas = [];
    if (!is_array($redes)) {
        return $validas;
    }

    foreach ($redes as $red) {
        if (!is_array($red)
            || !isset($red['nombre'], $red['url'])
            || !is_string($red['nombre'])
            || !is_string($red['url'])
        ) {
            error_log('Se omitió una red social con configuración incompleta.');
            continue;
        }

        $nombre = trim($red['nombre']);
        $url = $red['url'];
        $partesUrl = parse_url($url);
        if ($nombre === ''
            || mb_strlen($nombre, 'UTF-8') > 40
            || strlen($url) > 500
            || !is_array($partesUrl)
            || !isset($partesUrl['scheme'], $partesUrl['host'])
            || strtolower($partesUrl['scheme']) !== 'https'
            || isset($partesUrl['user'])
            || isset($partesUrl['pass'])
            || filter_var($url, FILTER_VALIDATE_URL) === false
        ) {
            error_log('Se omitió un enlace de red social que no es HTTPS válido.');
            continue;
        }

        $validas[] = [
            'nombre' => $nombre,
            'url' => $url,
        ];
    }

    return $validas;
}

function redes_sociales_publicas($conexion)
{
    $configPieTienda = require __DIR__ . '/../configuracion_tienda.php';
    $respaldo = redes_sociales_validar_publicas(
        isset($configPieTienda['redes_sociales']) ? $configPieTienda['redes_sociales'] : []
    );

    if (!($conexion instanceof mysqli)) {
        return $respaldo;
    }

    try {
        $consulta = $conexion->prepare(
            'SELECT nombre, url FROM redes_sociales_tienda
             WHERE activo = 1 ORDER BY orden, id'
        );
        if (!$consulta) {
            return $respaldo;
        }
        $consulta->execute();
        $resultado = $consulta->get_result();
        $redes = [];
        while ($fila = $resultado->fetch_assoc()) {
            $redes[] = [
                'nombre' => $fila['nombre'],
                'url' => $fila['url'],
            ];
        }
        $consulta->close();
        return redes_sociales_validar_publicas($redes);
    } catch (Throwable $error) {
        error_log('No se pudieron cargar las redes sociales desde la base de datos: ' . $error->getMessage());
        return $respaldo;
    }
}
