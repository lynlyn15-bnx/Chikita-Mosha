<?php
$cantidadArticulosCarrito = cantidad_articulos_carrito_tienda();
$busquedaNavegacion = isset($busqueda) && is_string($busqueda) ? $busqueda : '';
$paginaNavegacionActual = isset($paginaActual) && is_string($paginaActual)
    ? $paginaActual
    : '';
?>
<div class="barra-superior">
    <span>✦ &nbsp; ¡Bienvenida a Chikita Mosha! &nbsp;♡&nbsp; Compra fácil, bonita y segura &nbsp;♡</span>
    <nav class="accesos-cliente" aria-label="Cuenta de cliente">
        <?php if (cliente_autenticado()): ?>
            <span class="saludo-cliente">Hola, <?= escapar_cliente($_SESSION['cliente_nombre']) ?></span>
            <a href="mis_pedidos.php">Mis pedidos</a>
            <form method="post" action="logout_cliente.php">
                <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">
                <button class="boton-cerrar-sesion-cliente" type="submit">Cerrar sesión</button>
            </form>
        <?php else: ?>
            <a href="login_cliente.php">Iniciar sesión</a>
            <a href="registro.php">Crear cuenta</a>
        <?php endif; ?>
    </nav>
</div>

<header class="encabezado">
    <a class="marca" href="index.php" aria-label="Chikita Mosha, inicio">
        <img class="marca-logo" src="img/logo/logo-chikita-mosha.png.jpeg" alt="" width="43" height="43">
        <span class="marca-nombre">Chikita<br><strong>Mosha</strong></span>
    </a>

    <button class="menu-boton" type="button" aria-expanded="false" aria-controls="navegacion">
        <span class="solo-lectores">Abrir menú</span>
        <span aria-hidden="true">☰</span>
    </button>

    <nav class="navegacion" id="navegacion" aria-label="Navegación principal">
        <a class="enlace-nav <?= $paginaNavegacionActual === 'inicio' ? 'enlace-inicio' : '' ?>"
            href="index.php" <?= $paginaNavegacionActual === 'inicio' ? 'aria-current="page"' : '' ?>>
            <span aria-hidden="true">⌂</span> Inicio
        </a>
        <details class="nav-desplegable">
            <summary class="enlace-nav <?= $paginaNavegacionActual === 'catalogo' ? 'enlace-inicio' : '' ?>">
                <span aria-hidden="true">▦</span> Categorías <span aria-hidden="true">⌄</span>
            </summary>
            <div class="submenu-categorias">
                <?php foreach ($categoriasTienda as $categoria): ?>
                    <a href="catalogo.php?categoria=<?= (int) $categoria['id'] ?>">
                        <?= escapar_cliente($categoria['nombre']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </details>
        <a class="enlace-nav <?= $paginaNavegacionActual === 'nosotros' ? 'enlace-inicio' : '' ?>"
            href="nosotros.php" <?= $paginaNavegacionActual === 'nosotros' ? 'aria-current="page"' : '' ?>>
            <span aria-hidden="true">♡</span> Nosotros
        </a>
        <a class="enlace-nav <?= $paginaNavegacionActual === 'contacto' ? 'enlace-inicio' : '' ?>"
            href="contacto.php" <?= $paginaNavegacionActual === 'contacto' ? 'aria-current="page"' : '' ?>>
            <span aria-hidden="true">✉</span> Contacto
        </a>
        <a class="enlace-nav <?= $paginaNavegacionActual === 'negocios' ? 'enlace-inicio' : '' ?>"
            href="negocios.php" <?= $paginaNavegacionActual === 'negocios' ? 'aria-current="page"' : '' ?>>
            <span aria-hidden="true">⌖</span> Nuestro negocio
        </a>
        <a class="enlace-nav <?= $paginaNavegacionActual === 'formas_pago' ? 'enlace-inicio' : '' ?>"
            href="formas_pago.php" <?= $paginaNavegacionActual === 'formas_pago' ? 'aria-current="page"' : '' ?>>
            <span aria-hidden="true">$</span> Formas de pago
        </a>
        <a class="enlace-nav" href="quejas_cliente.php"><span aria-hidden="true">♡</span> Quejas y sugerencias</a>
    </nav>

    <form class="buscador" id="buscador" role="search" method="get" action="catalogo.php">
        <label class="solo-lectores" for="buscar-productos">Buscar productos</label>
        <input id="buscar-productos" name="buscar" type="search" placeholder="Buscar productos..."
            autocomplete="off" value="<?= escapar_cliente($busquedaNavegacion) ?>">
        <?php if (isset($categoriaSeleccionada) && is_array($categoriaSeleccionada)): ?>
            <input type="hidden" name="categoria" value="<?= (int) $categoriaSeleccionada['id'] ?>">
        <?php endif; ?>
        <button type="submit" aria-label="Buscar"><span aria-hidden="true">⌕</span></button>
    </form>

    <a class="icono-encabezado bolsa-encabezado" href="carrito.php"
        aria-label="Ver carrito, <?= $cantidadArticulosCarrito ?> artículos">
        <svg viewBox="0 0 32 32" role="img" aria-hidden="true">
            <path d="M5 11h22l-2 17H7L5 11Z" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-width="2"/>
            <path d="M11 12V8a5 5 0 0 1 10 0v4M11 17v.5M21 17v.5" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2"/>
        </svg>
        <?php if ($cantidadArticulosCarrito > 0): ?>
            <span class="indicador-carrito" aria-hidden="true">
                <?= $cantidadArticulosCarrito > 99 ? '99+' : $cantidadArticulosCarrito ?>
            </span>
        <?php endif; ?>
    </a>
</header>

<aside class="asistente-moshi" data-asistente-moshi
    data-endpoint="asistente_moshi.php"
    data-csrf="<?= escapar_cliente(token_csrf_cliente()) ?>">
    <button class="moshi-boton-flotante" type="button" data-moshi-abrir
        aria-expanded="false" aria-controls="panel-asistente-moshi">
        <span aria-hidden="true">♡</span> Moshi
    </button>
    <section class="moshi-panel" id="panel-asistente-moshi" data-moshi-panel
        role="dialog" aria-labelledby="titulo-asistente-moshi" hidden>
        <header class="moshi-encabezado">
            <div>
                <p class="moshi-sobretitulo">Asistente local</p>
                <h2 id="titulo-asistente-moshi">Moshi</h2>
            </div>
            <button class="moshi-cerrar" type="button" data-moshi-cerrar aria-label="Cerrar asistente">×</button>
        </header>
        <div class="moshi-conversacion" data-moshi-conversacion role="log"
            aria-live="polite" aria-relevant="additions">
            <p class="moshi-mensaje moshi-mensaje-asistente">
                ¡Hola! Puedo consultar el catálogo, precios, existencias, horarios, ubicación y formas de pago.
            </p>
        </div>
        <form class="moshi-formulario" data-moshi-formulario>
            <label for="mensaje-asistente-moshi">¿Qué te gustaría saber?</label>
            <textarea id="mensaje-asistente-moshi" data-moshi-mensaje maxlength="500"
                rows="2" required></textarea>
            <button class="boton boton-principal" type="submit">Enviar pregunta</button>
        </form>
        <p class="moshi-aviso">Respuestas automáticas basadas en la información disponible de la tienda.</p>
    </section>
</aside>
<script src="js/asistente_moshi.js" defer></script>
