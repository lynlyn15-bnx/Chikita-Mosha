<article class="tarjeta-informativa ficha-negocio">
    <h2><?= escapar_cliente($negocio['nombre']) ?></h2>
    <dl class="datos-negocio-publicos">
        <?php if (trim((string) $negocio['direccion']) !== ''): ?>
            <div>
                <dt>Dirección</dt>
                <dd><?= escapar_cliente(formatear_texto_publico_negocio($negocio['direccion'])) ?></dd>
            </div>
        <?php endif; ?>
    </dl>

    <?php
    $configuracionTienda = require __DIR__ . '/../configuracion_tienda.php';
    $ubicacionTienda = isset($configuracionTienda['ubicacion']) && is_array($configuracionTienda['ubicacion'])
        ? $configuracionTienda['ubicacion']
        : [];
    $latitudTienda = isset($ubicacionTienda['latitud']) ? (float) $ubicacionTienda['latitud'] : null;
    $longitudTienda = isset($ubicacionTienda['longitud']) ? (float) $ubicacionTienda['longitud'] : null;
    $ubicacionValida = (int) $negocio['id'] === 1
        && $latitudTienda !== null
        && $longitudTienda !== null
        && $latitudTienda >= -90 && $latitudTienda <= 90
        && $longitudTienda >= -180 && $longitudTienda <= 180;
    ?>
    <?php if ($ubicacionValida): ?>
        <section class="ubicacion-negocio" aria-label="Mapa de Chikita Mosha">
            <h3>Cómo llegar</h3>
            <div class="mapa-leaflet" data-mapa-negocio
                data-latitud="<?= escapar_cliente($latitudTienda) ?>"
                data-longitud="<?= escapar_cliente($longitudTienda) ?>"
                role="application" aria-label="Mapa interactivo con la ubicación de Chikita Mosha"></div>
            <a class="enlace-mapa-negocio"
                href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= rawurlencode($latitudTienda . ',' . $longitudTienda) ?>"
                target="_blank" rel="noopener noreferrer">
                Abrir ubicación en Google Maps <span aria-hidden="true">↗</span>
            </a>
        </section>
    <?php endif; ?>
</article>
