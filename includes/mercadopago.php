<?php
require_once __DIR__ . '/../vendor/autoload.php';

use MercadoPago\Client\Common\RequestOptions;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;
use MercadoPago\Webhook\WebhookSignatureValidator;

const MP_TOKEN_CHECKOUT_REGEX = '/^[a-f0-9]{64}$/D';
const MP_ESTADOS_PEDIDO_PAGABLE = ['pendiente', 'pago_rechazado'];

function mp_url_base_automatica(): string
{
    $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : 'localhost';
    if (preg_match('/^[A-Za-z0-9.\-:\[\]]+$/D', $host) !== 1) {
        $host = 'localhost';
    }

    $https = isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $ruta = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '';
    $directorio = rtrim(dirname($ruta), '/');
    if ($directorio === '.' || $directorio === '/') {
        $directorio = '';
    }

    return ($https ? 'https' : 'http') . '://' . $host . $directorio;
}

function mp_configuracion(): array
{
    static $configuracion = null;
    if (is_array($configuracion)) {
        return $configuracion;
    }

    $externa = [];
    $archivo = getenv('CHIKITA_MP_CONFIG_FILE');
    if (is_string($archivo) && $archivo !== '' && is_file($archivo)) {
        $cargada = require $archivo;
        if (is_array($cargada)) {
            $externa = $cargada;
        }
    }

    $leer = static function (string $variable, string $clave, string $defecto = '') use ($externa): string {
        $valor = getenv($variable);
        if (is_string($valor) && $valor !== '') {
            return $valor;
        }

        return array_key_exists($clave, $externa) ? (string) $externa[$clave] : $defecto;
    };

    $token = trim($leer('CHIKITA_MP_ACCESS_TOKEN', 'access_token'));
    $secretoWebhook = trim($leer('CHIKITA_MP_WEBHOOK_SECRET', 'webhook_secret'));
    $modo = strtolower(trim($leer('CHIKITA_MP_MODE', 'mode', 'sandbox')));
    if (!in_array($modo, ['sandbox', 'production'], true)) {
        $modo = 'sandbox';
    }
    $moneda = strtoupper(trim($leer('CHIKITA_MP_CURRENCY', 'currency', 'MXN')));
    if (preg_match('/^[A-Z]{3}$/D', $moneda) !== 1) {
        $moneda = 'MXN';
    }
    $sitio = rtrim(trim($leer('CHIKITA_MP_SITE_URL', 'site_url', mp_url_base_automatica())), '/');
    $partesSitio = parse_url($sitio);
    $sitioValido = is_array($partesSitio)
        && in_array(strtolower((string) ($partesSitio['scheme'] ?? '')), ['http', 'https'], true)
        && isset($partesSitio['host'])
        && !isset($partesSitio['user'], $partesSitio['pass']);

    $tokenValido = ($modo === 'sandbox' && str_starts_with($token, 'TEST-'))
        || ($modo === 'production' && str_starts_with($token, 'APP_USR-'));

    $configuracion = [
        'access_token' => $token,
        'webhook_secret' => $secretoWebhook,
        'mode' => $modo,
        'currency' => $moneda,
        'site_url' => $sitioValido ? $sitio : '',
        'statement_descriptor' => trim($leer('CHIKITA_MP_STATEMENT', 'statement_descriptor', 'CHIKITA MOSHA')),
        'enabled' => $tokenValido && $sitioValido,
        'webhook_listo' => $tokenValido && $sitioValido && $secretoWebhook !== '',
    ];

    return $configuracion;
}

function mp_configurar_sdk(): array
{
    $configuracion = mp_configuracion();
    if (!$configuracion['enabled']) {
        throw new RuntimeException('Mercado Pago no está configurado en este servidor.');
    }

    MercadoPagoConfig::setAccessToken($configuracion['access_token']);
    MercadoPagoConfig::setRuntimeEnviroment(MercadoPagoConfig::SERVER);
    MercadoPagoConfig::setMaxRetries(2);
    MercadoPagoConfig::setConnectionTimeout(10000);

    // Solo permite apuntar a un servidor local de pruebas; en producción siempre se usa la API oficial.
    $baseLocal = getenv('CHIKITA_MP_API_BASE_URL');
    if (is_string($baseLocal)
        && preg_match('#^http://(?:127\.0\.0\.1|localhost)(?::[0-9]{1,5})?$#D', $baseLocal) === 1
    ) {
        MercadoPagoConfig::$BASE_URL = $baseLocal;
    }

    return $configuracion;
}

function mp_opciones_solicitud(string $claveIdempotencia): RequestOptions
{
    $opciones = new RequestOptions();
    $opciones->setConnectionTimeout(10000);
    $opciones->setMaxRetries(2);
    $opciones->setCustomHeaders(['X-Idempotency-Key: ' . $claveIdempotencia]);

    return $opciones;
}

function mp_tabla_disponible(mysqli $conexion, string $tabla): bool
{
    $permitidas = ['checkout_pedidos', 'mercadopago_checkout', 'mercadopago_pagos', 'mercadopago_notificaciones'];
    if (!in_array($tabla, $permitidas, true)) {
        return false;
    }

    static $disponibilidad = [];
    if (array_key_exists($tabla, $disponibilidad)) {
        return $disponibilidad[$tabla];
    }

    $resultado = $conexion->query("SHOW TABLES LIKE '" . $tabla . "'");
    $disponibilidad[$tabla] = $resultado instanceof mysqli_result && $resultado->num_rows > 0;
    if ($resultado instanceof mysqli_result) {
        $resultado->close();
    }

    return $disponibilidad[$tabla];
}

function mp_url_checkout_valida(string $url): bool
{
    $partes = parse_url($url);

    return is_array($partes)
        && strtolower((string) ($partes['scheme'] ?? '')) === 'https'
        && isset($partes['host'])
        && preg_match('/(^|\.)mercadopago\.com(\.[a-z]{2})?$/i', (string) $partes['host']) === 1;
}

function mp_datos_checkout_pedido(mysqli $conexion, int $idPedido): array
{
    if (!mp_tabla_disponible($conexion, 'mercadopago_checkout')) {
        return [];
    }

    try {
        $consulta = $conexion->prepare(
            'SELECT mc.preferencia_id, mc.estado_preferencia, mc.estado_pago, mc.payment_id,
                    mc.creado_en, mc.actualizado_en, cp.checkout_token
             FROM mercadopago_checkout mc
             LEFT JOIN checkout_pedidos cp ON cp.id_pedido = mc.id_pedido
             WHERE mc.id_pedido = ?
             LIMIT 1'
        );
        if (!$consulta) {
            return [];
        }
        $consulta->bind_param('i', $idPedido);
        $consulta->execute();
        $datos = $consulta->get_result()->fetch_assoc();
        $consulta->close();

        return is_array($datos) ? $datos : [];
    } catch (Throwable $error) {
        error_log('No se pudo consultar el checkout de Mercado Pago: ' . $error->getMessage());
        return [];
    }
}

function mp_datos_pago_pedido(mysqli $conexion, int $idPedido): array
{
    if (!mp_tabla_disponible($conexion, 'mercadopago_pagos')) {
        return [];
    }

    try {
        $consulta = $conexion->prepare(
            'SELECT payment_id, estado, estado_detalle, importe, moneda, live_mode, actualizado_en
             FROM mercadopago_pagos
             WHERE id_pedido = ?
             ORDER BY actualizado_en DESC
             LIMIT 1'
        );
        if (!$consulta) {
            return [];
        }
        $consulta->bind_param('i', $idPedido);
        $consulta->execute();
        $datos = $consulta->get_result()->fetch_assoc();
        $consulta->close();

        return is_array($datos) ? $datos : [];
    } catch (Throwable $error) {
        error_log('No se pudo consultar el pago de Mercado Pago: ' . $error->getMessage());
        return [];
    }
}

function mp_crear_preferencia_mercadopago(mysqli $conexion, int $idPedido, int $idCliente = 0): array
{
    $configuracion = mp_configuracion();
    if (!$configuracion['enabled']) {
        throw new RuntimeException('Mercado Pago no está configurado en este servidor.');
    }
    if (!mp_tabla_disponible($conexion, 'checkout_pedidos') || !mp_tabla_disponible($conexion, 'mercadopago_checkout')) {
        throw new RuntimeException('Falta aplicar la migración de Mercado Pago en la base de datos.');
    }

    $conexion->begin_transaction();
    try {
        $sqlPedido = 'SELECT p.id, p.total, p.estado, cp.checkout_token, u.correo, u.nombre
                      FROM pedidos p
                      INNER JOIN checkout_pedidos cp ON cp.id_pedido = p.id
                      INNER JOIN usuarios u ON u.id = p.id_usuario
                      WHERE p.id = ?';
        if ($idCliente > 0) {
            $sqlPedido .= ' AND p.id_usuario = ?';
        }
        $sqlPedido .= ' LIMIT 1 FOR UPDATE';

        $consultaPedido = $conexion->prepare($sqlPedido);
        if (!$consultaPedido) {
            throw new RuntimeException('No se pudo preparar la consulta del pedido.');
        }
        if ($idCliente > 0) {
            $consultaPedido->bind_param('ii', $idPedido, $idCliente);
        } else {
            $consultaPedido->bind_param('i', $idPedido);
        }
        $consultaPedido->execute();
        $pedido = $consultaPedido->get_result()->fetch_assoc();
        $consultaPedido->close();

        if (!$pedido) {
            throw new DomainException('No se encontró el pedido solicitado.');
        }
        $checkoutToken = (string) $pedido['checkout_token'];
        if (preg_match(MP_TOKEN_CHECKOUT_REGEX, $checkoutToken) !== 1) {
            throw new RuntimeException('El pedido no tiene un token de checkout válido.');
        }
        if ($pedido['estado'] === 'pagado') {
            throw new DomainException('Este pedido ya fue pagado.');
        }
        if (!in_array($pedido['estado'], ['pendiente', 'pago_rechazado'], true)) {
            throw new DomainException('Este pedido ya no admite pago en línea.');
        }

        $consultaCheckout = $conexion->prepare(
            'SELECT checkout_token, clave_idempotencia, preferencia_id, url_checkout,
                    estado_preferencia, actualizado_en
             FROM mercadopago_checkout
             WHERE id_pedido = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$consultaCheckout) {
            throw new RuntimeException('No se pudo consultar el checkout.');
        }
        $consultaCheckout->bind_param('i', $idPedido);
        $consultaCheckout->execute();
        $checkout = $consultaCheckout->get_result()->fetch_assoc();
        $consultaCheckout->close();

        if (is_array($checkout)) {
            $claveIdempotencia = (string) $checkout['clave_idempotencia'];
            $preferenciaId = (string) ($checkout['preferencia_id'] ?? '');
            $urlCheckout = (string) ($checkout['url_checkout'] ?? '');
            if ($checkout['estado_preferencia'] === 'creada'
                && $preferenciaId !== ''
                && mp_url_checkout_valida($urlCheckout)
            ) {
                $conexion->commit();
                return [
                    'preferencia_id' => $preferenciaId,
                    'url' => $urlCheckout,
                    'external_reference' => $checkoutToken,
                    'reutilizada' => true,
                ];
            }
            if ($checkout['estado_preferencia'] === 'creando'
                && (int) $checkout['actualizado_en'] > 0
                && time() - strtotime((string) $checkout['actualizado_en']) < 60
            ) {
                $conexion->commit();
                throw new RuntimeException('El pago de este pedido se está iniciando. Espera un momento e inténtalo nuevamente.');
            }

            $actualizar = $conexion->prepare(
                "UPDATE mercadopago_checkout
                 SET estado_preferencia = 'creando', checkout_token = ?
                 WHERE id_pedido = ?"
            );
            if (!$actualizar) {
                throw new RuntimeException('No se pudo actualizar el checkout.');
            }
            $actualizar->bind_param('si', $checkoutToken, $idPedido);
            $actualizar->execute();
            $actualizar->close();
        } else {
            $claveIdempotencia = hash('sha256', $configuracion['mode'] . '|' . $idPedido . '|' . $checkoutToken);
            $preferenciaId = '';
            $urlCheckout = '';
            $insertar = $conexion->prepare(
                "INSERT INTO mercadopago_checkout
                    (id_pedido, checkout_token, clave_idempotencia, estado_preferencia)
                 VALUES (?, ?, ?, 'creando')"
            );
            if (!$insertar) {
                throw new RuntimeException('No se pudo registrar el checkout.');
            }
            $insertar->bind_param('iss', $idPedido, $checkoutToken, $claveIdempotencia);
            $insertar->execute();
            $insertar->close();
        }

        $consultaDetalle = $conexion->prepare(
            'SELECT id_producto, cantidad, precio, subtotal
             FROM detalle_pedidos
             WHERE id_pedido = ?
             ORDER BY id'
        );
        if (!$consultaDetalle) {
            throw new RuntimeException('No se pudo consultar el detalle del pedido.');
        }
        $consultaDetalle->bind_param('i', $idPedido);
        $consultaDetalle->execute();
        $resultadoDetalle = $consultaDetalle->get_result();
        $items = [];
        $sumaCentavos = 0;
        while ($fila = $resultadoDetalle->fetch_assoc()) {
            $cantidad = (int) $fila['cantidad'];
            $precioCentavos = mp_importe_centavos((string) $fila['precio']);
            $subtotalCentavos = mp_importe_centavos((string) $fila['subtotal']);
            if ($cantidad < 1 || $subtotalCentavos !== $precioCentavos * $cantidad) {
                throw new RuntimeException('El detalle del pedido no es consistente.');
            }
            $items[] = [
                'id' => (string) (int) $fila['id_producto'],
                'title' => 'Pedido #' . $idPedido . ' - producto #' . (int) $fila['id_producto'],
                'quantity' => $cantidad,
                'unit_price' => $precioCentavos / 100,
                'currency_id' => $configuracion['currency'],
            ];
            $sumaCentavos += $subtotalCentavos;
        }
        $consultaDetalle->close();

        if (!$items || $sumaCentavos !== mp_importe_centavos((string) $pedido['total'])) {
            throw new RuntimeException('El total del pedido no coincide con su detalle.');
        }

        $conexion->commit();
    } catch (Throwable $error) {
        $conexion->rollback();
        if ($error instanceof DomainException || $error instanceof RuntimeException) {
            throw $error;
        }
        error_log('Error al preparar la preferencia de Mercado Pago: ' . $error->getMessage());
        throw new RuntimeException('No se pudo preparar el pago. Inténtalo nuevamente.');
    }

    $urlBase = $configuracion['site_url'];
    $urlRetorno = $urlBase . '/pedido_confirmado.php?id=' . $idPedido . '&pago=retorno';
    $solicitud = [
        'items' => $items,
        'payer' => [
            'name' => mb_substr(trim((string) $pedido['nombre']), 0, 60),
            'email' => trim((string) $pedido['correo']),
        ],
        'external_reference' => $checkoutToken,
        'notification_url' => $urlBase . '/webhook_mercadopago.php',
        'back_urls' => [
            'success' => $urlRetorno,
            'pending' => $urlRetorno,
            'failure' => $urlRetorno,
        ],
        'auto_return' => 'approved',
        'statement_descriptor' => mb_substr($configuracion['statement_descriptor'], 0, 22),
        'binary_mode' => false,
    ];

    try {
        mp_configurar_sdk();
        $opciones = mp_opciones_solicitud($claveIdempotencia);
        $cliente = new PreferenceClient();
        $preferencia = null;
        if ($preferenciaId !== '') {
            try {
                $preferencia = $cliente->get($preferenciaId, $opciones);
            } catch (Throwable $error) {
                error_log('No se pudo recuperar la preferencia de Mercado Pago: ' . $error->getMessage());
            }
        }
        if (!$preferencia) {
            $preferencia = $cliente->create($solicitud, $opciones);
        }

        $idPreferencia = isset($preferencia->id) ? (string) $preferencia->id : '';
        $urlSandbox = isset($preferencia->sandbox_init_point) ? (string) $preferencia->sandbox_init_point : '';
        $urlProduccion = isset($preferencia->init_point) ? (string) $preferencia->init_point : '';
        $urlCheckout = $configuracion['mode'] === 'sandbox' && $urlSandbox !== ''
            ? $urlSandbox
            : $urlProduccion;

        if ($idPreferencia === '' || !mp_url_checkout_valida($urlCheckout)) {
            throw new RuntimeException('Mercado Pago devolvió una preferencia o un enlace no válidos.');
        }

        $guardar = $conexion->prepare(
            "UPDATE mercadopago_checkout
             SET checkout_token = ?, preferencia_id = ?, url_checkout = ?, estado_preferencia = 'creada'
             WHERE id_pedido = ?"
        );
        if (!$guardar) {
            throw new RuntimeException('No se pudo guardar la preferencia.');
        }
        $guardar->bind_param('sssi', $checkoutToken, $idPreferencia, $urlCheckout, $idPedido);
        $guardar->execute();
        $guardar->close();

        return [
            'preferencia_id' => $idPreferencia,
            'url' => $urlCheckout,
            'external_reference' => $checkoutToken,
            'reutilizada' => isset($checkout) && $checkout['estado_preferencia'] === 'creada',
        ];
    } catch (Throwable $error) {
        $marcarError = $conexion->prepare(
            "UPDATE mercadopago_checkout SET estado_preferencia = 'error' WHERE id_pedido = ?"
        );
        if ($marcarError) {
            $marcarError->bind_param('i', $idPedido);
            $marcarError->execute();
            $marcarError->close();
        }
        error_log('Error al crear la preferencia de Mercado Pago: ' . $error->getMessage());
        throw new RuntimeException('No se pudo iniciar el pago con Mercado Pago. Inténtalo nuevamente.');
    }
}

function mp_importe_centavos($importe): int
{
    $importe = (string) $importe;
    if (preg_match('/^([0-9]+)(?:\.([0-9]{1,2}))?$/D', $importe, $partes) !== 1) {
        throw new RuntimeException('El importe del pedido no tiene un formato válido.');
    }

    return ((int) $partes[1] * 100) + (int) str_pad($partes[2] ?? '', 2, '0');
}

function mp_estado_pedido_segun_pago(string $estadoPago): string
{
    return match ($estadoPago) {
        'approved' => 'pagado',
        'rejected', 'cancelled', 'refunded', 'charged_back' => 'pago_rechazado',
        default => '',
    };
}

function mp_procesar_pago_notificado(mysqli $conexion, int $idPago): array
{
    $configuracion = mp_configuracion();
    if (!$configuracion['webhook_listo']) {
        throw new RuntimeException('La firma del webhook de Mercado Pago no está configurada.');
    }
    if (!mp_tabla_disponible($conexion, 'mercadopago_checkout')
        || !mp_tabla_disponible($conexion, 'mercadopago_pagos')
    ) {
        throw new RuntimeException('Falta aplicar la migración de Mercado Pago en la base de datos.');
    }

    mp_configurar_sdk();
    $pago = (new PaymentClient())->get($idPago);
    $estadoPago = isset($pago->status) ? (string) $pago->status : '';
    $referencia = isset($pago->external_reference) ? (string) $pago->external_reference : '';
    $detalle = isset($pago->status_detail) ? mb_substr((string) $pago->status_detail, 0, 120) : null;
    $importe = isset($pago->transaction_amount) ? (float) $pago->transaction_amount : 0.0;
    $moneda = isset($pago->currency_id) ? strtoupper((string) $pago->currency_id) : '';
    $liveMode = isset($pago->live_mode) ? (bool) $pago->live_mode : null;
    $modoEsperado = $configuracion['mode'] === 'production';

    if (preg_match(MP_TOKEN_CHECKOUT_REGEX, $referencia) !== 1) {
        return ['resultado' => 'ignorado', 'motivo' => 'referencia_invalida', 'estado_pago' => $estadoPago];
    }
    if ($moneda !== $configuracion['currency'] || $liveMode !== $modoEsperado) {
        return ['resultado' => 'ignorado', 'motivo' => 'moneda_o_modo_distinto', 'estado_pago' => $estadoPago];
    }

    $conexion->begin_transaction();
    try {
        $consultaCheckout = $conexion->prepare(
            'SELECT mc.id_pedido, mc.payment_id AS payment_id_registrado, p.total, p.estado AS estado_pedido
             FROM mercadopago_checkout mc
             INNER JOIN pedidos p ON p.id = mc.id_pedido
             WHERE mc.checkout_token = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$consultaCheckout) {
            throw new RuntimeException('No se pudo consultar el checkout del pago.');
        }
        $consultaCheckout->bind_param('s', $referencia);
        $consultaCheckout->execute();
        $checkout = $consultaCheckout->get_result()->fetch_assoc();
        $consultaCheckout->close();
        if (!$checkout) {
            $conexion->commit();
            return ['resultado' => 'ignorado', 'motivo' => 'pedido_no_encontrado', 'estado_pago' => $estadoPago];
        }

        $idPedido = (int) $checkout['id_pedido'];
        $paymentRegistrado = isset($checkout['payment_id_registrado']) ? (int) $checkout['payment_id_registrado'] : 0;
        if ($paymentRegistrado !== 0 && $paymentRegistrado !== $idPago) {
            $conexion->commit();
            return [
                'resultado' => 'duplicado',
                'motivo' => 'ya_hay_un_pago_asociado',
                'id_pedido' => $idPedido,
                'estado_pago' => $estadoPago,
            ];
        }

        if (abs($importe - (float) $checkout['total']) > 0.01) {
            $conexion->commit();
            return [
                'resultado' => 'ignorado',
                'motivo' => 'importe_distinto',
                'id_pedido' => $idPedido,
                'estado_pago' => $estadoPago,
            ];
        }

        $registrarPago = $conexion->prepare(
            'INSERT INTO mercadopago_pagos
                (payment_id, id_pedido, estado, estado_detalle, importe, moneda, live_mode)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                estado = VALUES(estado), estado_detalle = VALUES(estado_detalle),
                importe = VALUES(importe), moneda = VALUES(moneda), live_mode = VALUES(live_mode)'
        );
        if (!$registrarPago) {
            throw new RuntimeException('No se pudo registrar el pago.');
        }
        $importeTexto = number_format($importe, 2, '.', '');
        $liveModeEntero = $liveMode ? 1 : 0;
        $registrarPago->bind_param(
            'iissssi',
            $idPago,
            $idPedido,
            $estadoPago,
            $detalle,
            $importeTexto,
            $moneda,
            $liveModeEntero
        );
        $registrarPago->execute();
        $registrarPago->close();

        $nuevoEstado = mp_estado_pedido_segun_pago($estadoPago);
        $estadoActual = (string) $checkout['estado_pedido'];
        $cambioEstado = '';
        if ($nuevoEstado !== '' && in_array($estadoActual, MP_ESTADOS_PEDIDO_PAGABLE, true) && $estadoActual !== $nuevoEstado) {
            $actualizarPedido = $conexion->prepare(
                "UPDATE pedidos SET estado = ? WHERE id = ? AND estado IN ('pendiente', 'pago_rechazado')"
            );
            if (!$actualizarPedido) {
                throw new RuntimeException('No se pudo actualizar el estado del pedido.');
            }
            $actualizarPedido->bind_param('si', $nuevoEstado, $idPedido);
            $actualizarPedido->execute();
            if ($actualizarPedido->affected_rows === 1) {
                $cambioEstado = $nuevoEstado;
            }
            $actualizarPedido->close();
        }

        $actualizarCheckout = $conexion->prepare(
            'UPDATE mercadopago_checkout
             SET estado_pago = ?, payment_id = ?
             WHERE id_pedido = ? AND (payment_id IS NULL OR payment_id = ?)'
        );
        if (!$actualizarCheckout) {
            throw new RuntimeException('No se pudo actualizar el checkout.');
        }
        $actualizarCheckout->bind_param('siii', $estadoPago, $idPago, $idPedido, $idPago);
        $actualizarCheckout->execute();
        $actualizarCheckout->close();

        $conexion->commit();

        return [
            'resultado' => $cambioEstado !== '' ? $cambioEstado : 'registrado',
            'id_pedido' => $idPedido,
            'estado_pago' => $estadoPago,
            'estado_pedido' => $cambioEstado !== '' ? $cambioEstado : $estadoActual,
        ];
    } catch (Throwable $error) {
        $conexion->rollback();
        throw $error;
    }
}

function mp_validar_firma_webhook(string $firma, string $requestId, string $dataId): bool
{
    $configuracion = mp_configuracion();
    if ($configuracion['webhook_secret'] === '') {
        throw new RuntimeException('No hay una clave secreta de firma configurada para el webhook.');
    }

    try {
        WebhookSignatureValidator::validate(
            $firma,
            $requestId !== '' ? $requestId : null,
            $dataId !== '' ? $dataId : null,
            $configuracion['webhook_secret'],
            300
        );
        return true;
    } catch (Throwable $error) {
        error_log('Firma de webhook de Mercado Pago rechazada: ' . $error->getMessage());
        return false;
    }
}
