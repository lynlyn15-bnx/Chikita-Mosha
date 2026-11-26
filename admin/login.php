<?php
require_once __DIR__ . '/auth.php';

$error = '';
$correo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correo = trim(campo_post_admin('correo'));
    $contrasena = campo_post_admin('contrasena');
    $token = campo_post_admin('csrf_token');

    if (!token_csrf_admin_valido($token)) {
        $error = 'La sesión del formulario venció. Intenta nuevamente.';
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $contrasena === '') {
        $error = 'Escribe un correo y una contraseña válidos.';
    } else {
        $consulta = $conexion->prepare(
            'SELECT id, nombre, contrasena FROM usuarios WHERE correo = ? AND rol = ? LIMIT 1'
        );

        if (!$consulta) {
            http_response_code(500);
            exit('No se pudo procesar el inicio de sesión.');
        }

        $rol = 'admin';
        $consulta->bind_param('ss', $correo, $rol);
        $consulta->execute();
        $resultado = $consulta->get_result();
        $administradora = $resultado->fetch_assoc();
        $consulta->close();

        if ($administradora && password_verify($contrasena, $administradora['contrasena'])) {
            if (!session_regenerate_id(true)) {
                error_log('No se pudo renovar la sesión administrativa al iniciar sesión.');
                http_response_code(500);
                $error = 'No se pudo iniciar sesión en este momento. Inténtalo nuevamente.';
            } else {
                unset($_SESSION['csrf_admin']);
                $_SESSION['admin_id'] = (int) $administradora['id'];
                $_SESSION['admin_nombre'] = $administradora['nombre'];
                $_SESSION['admin_hash'] = $administradora['contrasena'];
                header('Location: index.php');
                exit;
            }
        } else {
            $error = 'El correo o la contraseña no son correctos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión | Administración Chikita Mosha</title>
    <link rel="stylesheet" href="admin.css">
</head>
<body>
    <main class="contenedor-autenticacion">
        <section class="tarjeta-autenticacion" aria-labelledby="titulo">
            <a class="marca" href="../index.php" aria-label="Volver a Chikita Mosha">
                <span class="marca-icono" aria-hidden="true">♡</span>
                <span>Chikita <strong>Mosha</strong></span>
            </a>
            <span class="adorno" aria-hidden="true">✦ ♡ ✦</span>
            <p class="sobretitulo">Espacio de administración</p>
            <h1 id="titulo">¡Hola de nuevo!</h1>
            <p class="texto-intro">Inicia sesión para entrar al panel de Chikita Mosha.</p>

            <?php if ($error !== ''): ?>
                <p class="mensaje mensaje-error" role="alert"><?= escapar_admin($error) ?></p>
            <?php endif; ?>

            <form method="post" action="login.php">
                <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                <label for="correo">Correo electrónico</label>
                <input id="correo" name="correo" type="email" autocomplete="username" required
                    value="<?= escapar_admin($correo) ?>">

                <label for="contrasena">Contraseña</label>
                <input id="contrasena" name="contrasena" type="password"
                    autocomplete="current-password" required>

                <button class="boton boton-principal" type="submit">Entrar al panel <span aria-hidden="true">♡</span></button>
            </form>

            <a class="enlace-secundario" href="../index.php">← Volver a la tienda</a>
        </section>
    </main>
</body>
</html>
