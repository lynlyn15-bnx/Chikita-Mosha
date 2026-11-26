<?php
require_once __DIR__ . '/require_admin.php';

function moshi_admin_periodos()
{
    return [
        '30' => 'Últimos 30 días',
        '90' => 'Últimos 90 días',
        'todo' => 'Todo el historial',
    ];
}

function moshi_admin_periodo_valido($periodo)
{
    return is_string($periodo) && array_key_exists($periodo, moshi_admin_periodos());
}

function moshi_admin_periodo_actual($periodo)
{
    $clave = moshi_admin_periodo_valido($periodo) ? $periodo : '30';
    $hasta = new DateTimeImmutable('now');
    $desde = null;

    if ($clave !== 'todo') {
        $desde = $hasta->modify('-' . (int) $clave . ' days')->format('Y-m-d H:i:s');
    }

    $periodos = moshi_admin_periodos();

    return [
        'clave' => $clave,
        'etiqueta' => $periodos[$clave],
        'desde' => $desde,
        'hasta' => $hasta->format('Y-m-d H:i:s'),
        'texto' => $desde === null
            ? 'Todo el historial disponible hasta ' . $hasta->format('Y-m-d H:i:s')
            : 'Desde ' . $desde . ' hasta ' . $hasta->format('Y-m-d H:i:s'),
    ];
}

function moshi_admin_entero($valor)
{
    return (int) $valor;
}

function moshi_admin_decimal($valor)
{
    return round((float) $valor, 2);
}

function moshi_admin_formato_importe($valor)
{
    return '$' . number_format((float) $valor, 2, '.', ',');
}

function moshi_admin_preparar_fecha($conexion, $sqlConFecha, $sqlSinFecha, $desde)
{
    $sql = $desde === null ? $sqlSinFecha : $sqlConFecha;
    $consulta = $conexion->prepare($sql);
    if (!$consulta) {
        throw new RuntimeException('No se pudo preparar una consulta de análisis de Moshi.');
    }
    if ($desde !== null) {
        $consulta->bind_param('s', $desde);
    }

    return $consulta;
}

function moshi_admin_analizar($conexion, $periodo)
{
    $periodoInfo = moshi_admin_periodo_actual($periodo);
    $desde = $periodoInfo['desde'];

    $grupos = [
        'pendientes' => [
            'etiqueta' => 'Pendientes',
            'significado' => 'Pedidos confirmados registrados. No implican cobro.',
            'pedidos' => 0,
            'importe' => 0.0,
            'desglose' => [],
        ],
        'pagados' => [
            'etiqueta' => 'Pagados',
            'significado' => 'Pedidos con pago verificado. Sí representan cobro registrado.',
            'pedidos' => 0,
            'importe' => 0.0,
            'desglose' => [],
        ],
        'cancelados' => [
            'etiqueta' => 'Rechazados/cancelados',
            'significado' => 'Pedidos rechazados o cancelados. No cuentan como venta.',
            'pedidos' => 0,
            'importe' => 0.0,
            'desglose' => [],
        ],
        'otros' => [
            'etiqueta' => 'Otros estados',
            'significado' => 'Estados no clasificados. Requieren revisión manual.',
            'pedidos' => 0,
            'importe' => 0.0,
            'desglose' => [],
        ],
    ];

    $consulta = moshi_admin_preparar_fecha(
        $conexion,
        'SELECT estado, COUNT(*) AS pedidos, COALESCE(SUM(total), 0) AS importe
           FROM pedidos
          WHERE fecha >= ?
          GROUP BY estado
          ORDER BY estado',
        'SELECT estado, COUNT(*) AS pedidos, COALESCE(SUM(total), 0) AS importe
           FROM pedidos
          GROUP BY estado
          ORDER BY estado',
        $desde
    );
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudo consultar el resumen de estados.');
    }
    $resultado = $consulta->get_result();
    while ($fila = $resultado->fetch_assoc()) {
        $estado = (string) $fila['estado'];
        if ($estado === 'pendiente') {
            $grupo = 'pendientes';
        } elseif ($estado === 'pagado') {
            $grupo = 'pagados';
        } elseif (in_array($estado, ['pago_rechazado', 'cancelado'], true)) {
            $grupo = 'cancelados';
        } else {
            $grupo = 'otros';
        }

        $grupos[$grupo]['pedidos'] += moshi_admin_entero($fila['pedidos']);
        $grupos[$grupo]['importe'] += moshi_admin_decimal($fila['importe']);
        $grupos[$grupo]['desglose'][] = [
            'estado' => $estado,
            'pedidos' => moshi_admin_entero($fila['pedidos']),
            'importe' => moshi_admin_decimal($fila['importe']),
        ];
    }
    $consulta->close();

    foreach ($grupos as &$grupo) {
        $grupo['importe'] = moshi_admin_decimal($grupo['importe']);
    }
    unset($grupo);

    $consulta = moshi_admin_preparar_fecha(
        $conexion,
        'SELECT p.id, p.nombre, c.nombre AS categoria, p.precio AS precio_actual, p.existencia AS stock_actual,
                SUM(dp.cantidad) AS unidades,
                COUNT(DISTINCT dp.id_pedido) AS pedidos,
                SUM(dp.subtotal) AS importe_registrado,
                SUM(CASE WHEN pe.estado = \'pendiente\' THEN dp.cantidad ELSE 0 END) AS unidades_pendientes,
                SUM(CASE WHEN pe.estado = \'pendiente\' THEN dp.subtotal ELSE 0 END) AS importe_pendiente,
                SUM(CASE WHEN pe.estado = \'pagado\' THEN dp.cantidad ELSE 0 END) AS unidades_pagadas,
                SUM(CASE WHEN pe.estado = \'pagado\' THEN dp.subtotal ELSE 0 END) AS importe_pagado,
                MAX(pe.fecha) AS ultima_fecha
           FROM detalle_pedidos dp
          INNER JOIN pedidos pe ON pe.id = dp.id_pedido
          INNER JOIN productos p ON p.id = dp.id_producto
          INNER JOIN categorias c ON c.id = p.id_categoria
          WHERE pe.estado IN (\'pendiente\', \'pagado\')
            AND pe.fecha >= ?
          GROUP BY p.id, p.nombre, c.nombre, p.precio, p.existencia
          ORDER BY unidades DESC, importe_registrado DESC, p.nombre, p.id',
        'SELECT p.id, p.nombre, c.nombre AS categoria, p.precio AS precio_actual, p.existencia AS stock_actual,
                SUM(dp.cantidad) AS unidades,
                COUNT(DISTINCT dp.id_pedido) AS pedidos,
                SUM(dp.subtotal) AS importe_registrado,
                SUM(CASE WHEN pe.estado = \'pendiente\' THEN dp.cantidad ELSE 0 END) AS unidades_pendientes,
                SUM(CASE WHEN pe.estado = \'pendiente\' THEN dp.subtotal ELSE 0 END) AS importe_pendiente,
                SUM(CASE WHEN pe.estado = \'pagado\' THEN dp.cantidad ELSE 0 END) AS unidades_pagadas,
                SUM(CASE WHEN pe.estado = \'pagado\' THEN dp.subtotal ELSE 0 END) AS importe_pagado,
                MAX(pe.fecha) AS ultima_fecha
           FROM detalle_pedidos dp
          INNER JOIN pedidos pe ON pe.id = dp.id_pedido
          INNER JOIN productos p ON p.id = dp.id_producto
          INNER JOIN categorias c ON c.id = p.id_categoria
          WHERE pe.estado IN (\'pendiente\', \'pagado\')
          GROUP BY p.id, p.nombre, c.nombre, p.precio, p.existencia
          ORDER BY unidades DESC, importe_registrado DESC, p.nombre, p.id',
        $desde
    );
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudo consultar el movimiento de productos.');
    }
    $resultado = $consulta->get_result();
    $productosMovimiento = [];
    while ($fila = $resultado->fetch_assoc()) {
        $productosMovimiento[] = [
            'id' => moshi_admin_entero($fila['id']),
            'nombre' => (string) $fila['nombre'],
            'categoria' => (string) $fila['categoria'],
            'precio_actual' => moshi_admin_decimal($fila['precio_actual']),
            'stock_actual' => moshi_admin_entero($fila['stock_actual']),
            'unidades' => moshi_admin_entero($fila['unidades']),
            'pedidos' => moshi_admin_entero($fila['pedidos']),
            'importe_registrado' => moshi_admin_decimal($fila['importe_registrado']),
            'unidades_pendientes' => moshi_admin_entero($fila['unidades_pendientes']),
            'importe_pendiente' => moshi_admin_decimal($fila['importe_pendiente']),
            'unidades_pagadas' => moshi_admin_entero($fila['unidades_pagadas']),
            'importe_pagado' => moshi_admin_decimal($fila['importe_pagado']),
            'ultima_fecha' => $fila['ultima_fecha'] === null ? '' : (string) $fila['ultima_fecha'],
        ];
    }
    $consulta->close();

    $consulta = moshi_admin_preparar_fecha(
        $conexion,
        'SELECT p.id, p.nombre, c.nombre AS categoria, p.precio AS precio_actual, p.existencia AS stock_actual
           FROM productos p
          INNER JOIN categorias c ON c.id = p.id_categoria
           LEFT JOIN detalle_pedidos dp ON dp.id_producto = p.id
           LEFT JOIN pedidos pe ON pe.id = dp.id_pedido
                               AND pe.estado IN (\'pendiente\', \'pagado\')
                               AND pe.fecha >= ?
          WHERE pe.id IS NULL
          ORDER BY p.existencia DESC, p.nombre, p.id',
        'SELECT p.id, p.nombre, c.nombre AS categoria, p.precio AS precio_actual, p.existencia AS stock_actual
           FROM productos p
          INNER JOIN categorias c ON c.id = p.id_categoria
           LEFT JOIN detalle_pedidos dp ON dp.id_producto = p.id
           LEFT JOIN pedidos pe ON pe.id = dp.id_pedido
                               AND pe.estado IN (\'pendiente\', \'pagado\')
          WHERE pe.id IS NULL
          ORDER BY p.existencia DESC, p.nombre, p.id',
        $desde
    );
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudo consultar los productos sin movimiento.');
    }
    $resultado = $consulta->get_result();
    $productosSinMovimiento = [];
    $unidadesSinMovimiento = 0;
    while ($fila = $resultado->fetch_assoc()) {
        $stock = moshi_admin_entero($fila['stock_actual']);
        $unidadesSinMovimiento += $stock;
        $productosSinMovimiento[] = [
            'id' => moshi_admin_entero($fila['id']),
            'nombre' => (string) $fila['nombre'],
            'categoria' => (string) $fila['categoria'],
            'precio_actual' => moshi_admin_decimal($fila['precio_actual']),
            'stock_actual' => $stock,
            'unidades' => 0,
            'importe_registrado' => 0.0,
            'ultima_fecha' => '',
        ];
    }
    $consulta->close();

    $consulta = moshi_admin_preparar_fecha(
        $conexion,
        'SELECT COUNT(*) AS pedidos_multi
           FROM (
                  SELECT dp.id_pedido
                    FROM detalle_pedidos dp
                   INNER JOIN pedidos pe ON pe.id = dp.id_pedido
                   WHERE pe.estado IN (\'pendiente\', \'pagado\')
                     AND pe.fecha >= ?
                   GROUP BY dp.id_pedido
                  HAVING COUNT(DISTINCT dp.id_producto) > 1
                ) AS pedidos_combinados',
        'SELECT COUNT(*) AS pedidos_multi
           FROM (
                  SELECT dp.id_pedido
                    FROM detalle_pedidos dp
                   INNER JOIN pedidos pe ON pe.id = dp.id_pedido
                   WHERE pe.estado IN (\'pendiente\', \'pagado\')
                   GROUP BY dp.id_pedido
                  HAVING COUNT(DISTINCT dp.id_producto) > 1
                ) AS pedidos_combinados',
        $desde
    );
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudo consultar la evidencia de combinaciones.');
    }
    $pedidosMultiProducto = moshi_admin_entero($consulta->get_result()->fetch_assoc()['pedidos_multi']);
    $consulta->close();

    $consulta = moshi_admin_preparar_fecha(
        $conexion,
        'SELECT pa.nombre AS nombre_a, pb.nombre AS nombre_b,
                COUNT(DISTINCT pe.id) AS pedidos,
                SUM(a.cantidad + b.cantidad) AS unidades
           FROM detalle_pedidos a
          INNER JOIN detalle_pedidos b ON b.id_pedido = a.id_pedido AND b.id_producto > a.id_producto
          INNER JOIN pedidos pe ON pe.id = a.id_pedido
          INNER JOIN productos pa ON pa.id = a.id_producto
          INNER JOIN productos pb ON pb.id = b.id_producto
          WHERE pe.estado IN (\'pendiente\', \'pagado\')
            AND pe.fecha >= ?
          GROUP BY a.id_producto, pa.nombre, b.id_producto, pb.nombre
          ORDER BY pedidos DESC, unidades DESC, nombre_a, nombre_b
          LIMIT 10',
        'SELECT pa.nombre AS nombre_a, pb.nombre AS nombre_b,
                COUNT(DISTINCT pe.id) AS pedidos,
                SUM(a.cantidad + b.cantidad) AS unidades
           FROM detalle_pedidos a
          INNER JOIN detalle_pedidos b ON b.id_pedido = a.id_pedido AND b.id_producto > a.id_producto
          INNER JOIN pedidos pe ON pe.id = a.id_pedido
          INNER JOIN productos pa ON pa.id = a.id_producto
          INNER JOIN productos pb ON pb.id = b.id_producto
          WHERE pe.estado IN (\'pendiente\', \'pagado\')
          GROUP BY a.id_producto, pa.nombre, b.id_producto, pb.nombre
          ORDER BY pedidos DESC, unidades DESC, nombre_a, nombre_b
          LIMIT 10',
        $desde
    );
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudo consultar las combinaciones observadas.');
    }
    $resultado = $consulta->get_result();
    $pares = [];
    while ($fila = $resultado->fetch_assoc()) {
        $pares[] = [
            'producto_a' => (string) $fila['nombre_a'],
            'producto_b' => (string) $fila['nombre_b'],
            'pedidos' => moshi_admin_entero($fila['pedidos']),
            'unidades' => moshi_admin_entero($fila['unidades']),
        ];
    }
    $consulta->close();

    $consulta = moshi_admin_preparar_fecha(
        $conexion,
        'SELECT COUNT(*) AS lineas,
                COALESCE(SUM(CASE WHEN dp.precio <> p.precio THEN 1 ELSE 0 END), 0) AS precios_distintos
           FROM detalle_pedidos dp
          INNER JOIN pedidos pe ON pe.id = dp.id_pedido
          INNER JOIN productos p ON p.id = dp.id_producto
          WHERE pe.estado IN (\'pendiente\', \'pagado\')
            AND pe.fecha >= ?',
        'SELECT COUNT(*) AS lineas,
                COALESCE(SUM(CASE WHEN dp.precio <> p.precio THEN 1 ELSE 0 END), 0) AS precios_distintos
           FROM detalle_pedidos dp
          INNER JOIN pedidos pe ON pe.id = dp.id_pedido
          INNER JOIN productos p ON p.id = dp.id_producto
          WHERE pe.estado IN (\'pendiente\', \'pagado\')',
        $desde
    );
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudo consultar el historial de precios.');
    }
    $filaPrecios = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    $consulta = moshi_admin_preparar_fecha(
        $conexion,
        'SELECT COUNT(*) AS pedidos_umbral, COALESCE(MAX(total), 0) AS max_total
           FROM pedidos
          WHERE estado IN (\'pendiente\', \'pagado\')
            AND total >= 200
            AND fecha >= ?',
        'SELECT COUNT(*) AS pedidos_umbral, COALESCE(MAX(total), 0) AS max_total
           FROM pedidos
          WHERE estado IN (\'pendiente\', \'pagado\')
            AND total >= 200',
        $desde
    );
    if (!$consulta->execute()) {
        throw new RuntimeException('No se pudo consultar el umbral propuesto de $200.');
    }
    $filaUmbral = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    $unidadesConfirmadas = 0;
    $importeConfirmado = 0.0;
    foreach ($productosMovimiento as $producto) {
        $unidadesConfirmadas += $producto['unidades'];
        $importeConfirmado += $producto['importe_registrado'];
    }

    $analisis = [
        'ok' => true,
        'periodo' => $periodoInfo,
        'resumen' => [
            'pedidos_confirmados' => $grupos['pendientes']['pedidos'] + $grupos['pagados']['pedidos'],
            'unidades_confirmadas' => $unidadesConfirmadas,
            'importe_registrado' => moshi_admin_decimal($importeConfirmado),
            'productos_con_movimiento' => count($productosMovimiento),
            'productos_sin_movimiento' => count($productosSinMovimiento),
            'unidades_en_productos_sin_movimiento' => $unidadesSinMovimiento,
        ],
        'estados' => $grupos,
        'productos_con_movimiento' => $productosMovimiento,
        'productos_sin_movimiento' => $productosSinMovimiento,
        'combinaciones' => [
            'pedidos_multi_producto' => $pedidosMultiProducto,
            'pares' => $pares,
        ],
        'precios' => [
            'lineas' => moshi_admin_entero($filaPrecios['lineas']),
            'precios_distintos' => moshi_admin_entero($filaPrecios['precios_distintos']),
        ],
        'umbral_regalo' => [
            'monto' => 200.0,
            'pedidos' => moshi_admin_entero($filaUmbral['pedidos_umbral']),
            'max_total' => moshi_admin_decimal($filaUmbral['max_total']),
        ],
    ];

    $analisis['recomendaciones'] = moshi_admin_recomendaciones($analisis);
    $analisis['limitaciones'] = moshi_admin_limitaciones($analisis);

    return $analisis;
}

function moshi_admin_recomendaciones($analisis)
{
    $periodo = $analisis['periodo'];
    $prefijo = 'Periodo: ' . $periodo['etiqueta'] . '. ' . $periodo['texto'] . '. ';
    $recomendaciones = [];

    foreach (array_slice($analisis['productos_con_movimiento'], 0, 3) as $producto) {
        $respaldo = $prefijo
            . 'Producto: ' . $producto['nombre'] . '. Unidades: ' . $producto['unidades']
            . ' en ' . $producto['pedidos'] . ' pedidos confirmados. Importe registrado: '
            . moshi_admin_formato_importe($producto['importe_registrado'])
            . ' (pendiente: ' . moshi_admin_formato_importe($producto['importe_pendiente'])
            . '; pagado: ' . moshi_admin_formato_importe($producto['importe_pagado']) . '). '
            . 'Última fecha: ' . ($producto['ultima_fecha'] !== '' ? $producto['ultima_fecha'] : 'sin fecha') . '.';

        $recomendaciones[] = [
            'titulo' => 'Evaluar popularidad de ' . $producto['nombre'],
            'respaldo' => $respaldo,
            'por_que' => 'Es uno de los productos con más unidades registradas en pedidos confirmados del periodo. '
                . 'El importe mostrado no supone que el pedido haya sido cobrado.',
            'recomendacion' => 'Evaluar destacarlo en el catálogo y revisar si el precio actual sigue siendo adecuado. '
                . 'Moshi no propone un precio concreto.',
            'revision' => 'Antes de aplicar cualquier cambio, revisar el costo y margen reales (no registrados), '
                . 'las existencias actuales y cuántos de esos pedidos están pagados.',
        ];
    }

    $candidatos = [];
    foreach ($analisis['productos_con_movimiento'] as $producto) {
        if ($producto['unidades'] <= 1 && $producto['stock_actual'] >= 30) {
            $candidatos[] = $producto;
        }
    }
    foreach ($analisis['productos_sin_movimiento'] as $producto) {
        if ($producto['stock_actual'] >= 30) {
            $candidatos[] = $producto;
        }
    }
    usort($candidatos, function ($a, $b) {
        if ($a['stock_actual'] !== $b['stock_actual']) {
            return $a['stock_actual'] > $b['stock_actual'] ? -1 : 1;
        }

        return strcmp($a['nombre'], $b['nombre']);
    });

    foreach (array_slice($candidatos, 0, 4) as $producto) {
        $respaldo = $prefijo
            . 'Producto: ' . $producto['nombre'] . '. Existencias actuales: ' . $producto['stock_actual']
            . '. Unidades en pedidos confirmados: ' . $producto['unidades']
            . '. Importe registrado: ' . moshi_admin_formato_importe($producto['importe_registrado']) . '. '
            . ($producto['ultima_fecha'] !== ''
                ? 'Última fecha: ' . $producto['ultima_fecha'] . '.'
                : 'Sin pedidos confirmados en el periodo.');

        $recomendaciones[] = [
            'titulo' => 'Candidato a promoción: ' . $producto['nombre'],
            'respaldo' => $respaldo,
            'por_que' => 'Tiene existencias elevadas y poco movimiento registrado en el periodo. '
                . 'No se afirma que sea poco rentable ni que tenga una tendencia.',
            'recomendacion' => 'Evaluar incluirlo como promoción o como regalo en compras superiores a $200. '
                . 'Solo es una propuesta: sin descuentos numéricos ni activación automática.',
            'revision' => 'Revisar costo y margen reales (no registrados), existencias disponibles y si conviene '
                . 'el umbral de $200 antes de decidir. Pedidos confirmados que superan $200: '
                . $analisis['umbral_regalo']['pedidos'] . '; importe máximo registrado: '
                . moshi_admin_formato_importe($analisis['umbral_regalo']['max_total']) . '.',
        ];
    }

    $umbral = $analisis['umbral_regalo'];
    $recomendaciones[] = [
        'titulo' => 'Regalo desde $200: propuesta condicionada',
        'respaldo' => $prefijo . 'Pedidos confirmados que superan $200: ' . $umbral['pedidos']
            . '. Importe máximo registrado: ' . moshi_admin_formato_importe($umbral['max_total']) . '.',
        'por_que' => $umbral['pedidos'] > 0
            ? 'Existen pedidos confirmados que alcanzan el umbral propuesto, por lo que la regla puede evaluarse.'
            : 'No hay pedidos confirmados que alcancen el umbral propuesto en el periodo, así que no hay evidencia '
                . 'para activarlo.',
        'recomendacion' => 'Mantener la regla como idea para revisión. No activar promociones ni regalos de forma '
            . 'automática y no definir descuentos numéricos.',
        'revision' => 'Definir primero el margen real de cada producto, la condición exacta del regalo y si el umbral '
            . 'debe mantenerse, ajustarse o descartarse.',
    ];

    $combinaciones = $analisis['combinaciones'];
    if ($combinaciones['pedidos_multi_producto'] === 0) {
        $respaldoCombos = $prefijo . 'Pedidos confirmados con más de un producto distinto: 0. '
            . 'Líneas de detalle analizadas: ' . $analisis['precios']['lineas'] . '.';
        $porQueCombos = 'No hay evidencia real de productos comprados juntos en el periodo.';
        $recomendacionCombos = 'No proponer combinaciones concretas por ahora. Esperar a que existan pedidos con '
            . 'dos o más productos distintos antes de sugerir paquetes.';
    } else {
        $detalles = [];
        foreach ($combinaciones['pares'] as $par) {
            $detalles[] = $par['producto_a'] . ' + ' . $par['producto_b'] . ': '
                . $par['pedidos'] . ' pedidos y ' . $par['unidades'] . ' unidades.';
        }
        $respaldoCombos = $prefijo . 'Pedidos confirmados con más de un producto distinto: '
            . $combinaciones['pedidos_multi_producto'] . '. Pares observados: ' . implode(' ', $detalles);
        $porQueCombos = 'Estas combinaciones aparecieron juntas en pedidos confirmados del periodo.';
        $recomendacionCombos = 'Evaluar destacar esos pares como sugerencia de compra. No crear paquetes ni '
            . 'promociones automáticas.';
    }

    $recomendaciones[] = [
        'titulo' => 'Combinaciones de productos',
        'respaldo' => $respaldoCombos,
        'por_que' => $porQueCombos,
        'recomendacion' => $recomendacionCombos,
        'revision' => 'Si aparece evidencia, revisar margen de cada producto, existencias y que los pedidos usados '
            . 'no sean solo pendientes antes de decidir cualquier acción comercial.',
    ];

    return $recomendaciones;
}

function moshi_admin_limitaciones($analisis)
{
    $limitaciones = [
        'No hay costos ni márgenes registrados en la base de datos. Moshi no calcula ganancias, no afirma que un '
            . 'producto sea rentable y no sugiere precios ni descuentos concretos.',
        'Los importes de pedidos pendientes son importes registrados, no dinero cobrado. Solo el estado pagado '
            . 'representa un cobro verificado.',
        'La muestra disponible es pequeña: ' . $analisis['resumen']['pedidos_confirmados']
            . ' pedidos confirmados. Las sugerencias son orientativas y no constituyen tendencias.',
        'Los productos sin pedidos confirmados en el periodo pueden tener pedidos cancelados o ningún pedido; '
            . 'se muestran como sin movimiento confirmado.',
    ];

    if ($analisis['estados']['pendientes']['pedidos'] > 0
        && $analisis['estados']['pagados']['pedidos'] === 0
    ) {
        $limitaciones[] = 'Todos los pedidos del periodo están pendientes. No se presentan como ventas cobradas.';
    }

    if ($analisis['combinaciones']['pedidos_multi_producto'] === 0) {
        $limitaciones[] = 'No hay pedidos con múltiples productos distintos; no se inventan combinaciones.';
    }

    if ($analisis['umbral_regalo']['pedidos'] === 0) {
        $limitaciones[] = 'Ningún pedido confirmado supera $200; la regla de regalo queda como propuesta sin evidencia '
            . 'de uso del umbral.';
    }

    return $limitaciones;
}

if (!defined('MOSHI_ADMIN_SOLO_LOGICA')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(
            ['message' => 'Método no permitido.'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    if (!token_csrf_admin_valido(campo_post_admin('csrf_token'))) {
        http_response_code(403);
        echo json_encode(
            ['message' => 'La sesión administrativa expiró. Recarga el panel e inténtalo nuevamente.'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    $periodoSolicitado = campo_post_admin('periodo');
    if (!moshi_admin_periodo_valido($periodoSolicitado)) {
        http_response_code(422);
        echo json_encode(
            ['message' => 'Selecciona un periodo válido: 30, 90 o todo.'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    try {
        $analisis = moshi_admin_analizar($conexion, $periodoSolicitado);
        http_response_code(200);
        echo json_encode(
            $analisis,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
    } catch (Throwable $error) {
        error_log('Error en Moshi administrativo: ' . $error->getMessage());
        http_response_code(500);
        echo json_encode(
            ['message' => 'No se pudo generar el análisis ahora. Inténtalo más tarde.'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }
    exit;
}
