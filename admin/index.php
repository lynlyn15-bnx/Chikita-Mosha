<?php
require_once __DIR__ . '/require_admin.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de administración | Chikita Mosha</title>
    <link rel="stylesheet" href="admin.css">
</head>
<body>
    <div class="admin-app">
        <aside class="menu-lateral">
            <a class="marca" href="index.php" aria-label="Inicio de administración">
                <span class="marca-icono" aria-hidden="true">♡</span>
                <span>Chikita <strong>Mosha</strong></span>
            </a>
            <p class="menu-etiqueta">Administración</p>
            <nav class="menu-enlaces" aria-label="Menú administrativo">
                <a class="activo" href="index.php" aria-current="page"><span aria-hidden="true">⌂</span> Resumen</a>
                <a href="productos.php"><span aria-hidden="true">▦</span> Productos</a>
                <a href="pedidos.php"><span aria-hidden="true">♡</span> Pedidos</a>
                <a href="moshi_inteligente.php"><span aria-hidden="true">✧</span> Moshi inteligente</a>
                <a href="quejas.php"><span aria-hidden="true">✉</span> Quejas y sugerencias</a>
                <a href="contenido.php"><span aria-hidden="true">✦</span> Contenido de la tienda</a>
            </nav>
            <a class="enlace-tienda" href="../index.php">← Volver a la tienda</a>
        </aside>
        <div class="admin-principal">
            <header class="barra-panel barra-admin">
                <div>
                    <p class="sobretitulo">Panel de administración</p>
                    <h1>¡Bienvenida, <?= escapar_admin($_SESSION['admin_nombre']) ?>!</h1>
                </div>
                <form method="post" action="logout.php">
                    <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                    <button class="boton boton-secundario" type="submit">Cerrar sesión <span aria-hidden="true">↗</span></button>
                </form>
            </header>
            <main class="contenido-admin">
                <section class="tarjeta-admin bienvenida-admin">
                    <p class="sobretitulo">Chikita Mosha</p>
                    <h2>Administra tu catálogo con facilidad</h2>
                    <p class="texto-intro">Actualiza productos, precios y existencias desde un solo lugar.</p>
                    <a class="boton boton-principal boton-ajustado" href="productos.php">Gestionar productos <span aria-hidden="true">→</span></a>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
