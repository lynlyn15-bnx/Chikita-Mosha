<?php
require_once __DIR__ . '/redes_sociales.php';
$redesSocialesValidas = redes_sociales_publicas(isset($conexion) ? $conexion : null);
?>
<footer class="pie pie-tienda">
    <a class="marca" href="index.php" aria-label="Chikita Mosha, inicio">
        <img class="marca-logo marca-logo-pie" src="img/logo/logo-chikita-mosha.png.jpeg" alt="" width="28" height="28">
        <span>Chikita <strong>Mosha</strong></span>
    </a>
    <p>Cositas lindas para momentos felices <span aria-hidden="true">♡</span></p>
    <section class="redes-sociales-tienda" aria-labelledby="titulo-redes-sociales">
        <h2 id="titulo-redes-sociales">Redes sociales</h2>
        <?php if ($redesSocialesValidas): ?>
            <ul>
                <?php foreach ($redesSocialesValidas as $redSocial): ?>
                    <li>
                        <a href="<?= escapar_cliente($redSocial['url']) ?>"
                            target="_blank" rel="noopener noreferrer">
                            <?php if (mb_strtolower($redSocial['nombre'], 'UTF-8') === 'tiktok'): ?>
                                <span aria-hidden="true">♪</span>
                            <?php endif; ?>
                            <?= escapar_cliente($redSocial['nombre']) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p><span aria-hidden="true">♪</span> TikTok: enlace oficial pendiente de configuración.</p>
        <?php endif; ?>
    </section>
</footer>
