<?php
require_once __DIR__ . '/require_admin.php';

const TAMANO_MAXIMO_IMAGEN = 5242880;

function redirigir_productos($mensaje, $tipo, $busqueda, $categoria)
{
    $_SESSION['mensaje_productos'] = ['texto' => $mensaje, 'tipo' => $tipo];
    $parametros = [];

    if ($busqueda !== '') {
        $parametros['buscar'] = $busqueda;
    }
    if ($categoria > 0) {
        $parametros['categoria'] = $categoria;
    }

    header('Location: productos.php' . ($parametros ? '?' . http_build_query($parametros) : ''));
    exit;
}

function cargar_producto_admin($conexion, $id)
{
    $consulta = $conexion->prepare(
        'SELECT id, nombre, descripcion, precio, existencia, imagen, id_categoria
         FROM productos WHERE id = ? LIMIT 1'
    );
    if (!$consulta) {
        throw new RuntimeException('No se pudo preparar la consulta del producto.');
    }

    $consulta->bind_param('i', $id);
    $consulta->execute();
    $producto = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    return $producto;
}

function procesar_imagen_producto()
{
    if (!isset($_FILES['fotografia']) || $_FILES['fotografia']['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ruta' => null, 'error' => ''];
    }

    $archivo = $_FILES['fotografia'];
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        $errores = [
            UPLOAD_ERR_INI_SIZE => 'La fotografía excede el límite permitido por el servidor.',
            UPLOAD_ERR_FORM_SIZE => 'La fotografía excede el tamaño permitido.',
            UPLOAD_ERR_PARTIAL => 'La fotografía no se cargó completa. Intenta nuevamente.',
            UPLOAD_ERR_NO_TMP_DIR => 'El servidor no tiene disponible la carpeta temporal de carga.',
            UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo guardar la fotografía.',
            UPLOAD_ERR_EXTENSION => 'Una extensión del servidor impidió cargar la fotografía.',
        ];
        return [
            'ruta' => null,
            'error' => $errores[$archivo['error']] ?? 'No se pudo recibir la fotografía.',
        ];
    }

    if (!is_uploaded_file($archivo['tmp_name'])) {
        return ['ruta' => null, 'error' => 'El archivo de fotografía no es válido.'];
    }
    if ($archivo['size'] <= 0 || $archivo['size'] > TAMANO_MAXIMO_IMAGEN) {
        return ['ruta' => null, 'error' => 'La fotografía debe pesar como máximo 5 MB.'];
    }

    $tiposPermitidos = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $informacion = new finfo(FILEINFO_MIME_TYPE);
    $tipoReal = $informacion->file($archivo['tmp_name']);
    if (!isset($tiposPermitidos[$tipoReal])) {
        return ['ruta' => null, 'error' => 'El archivo debe ser una imagen JPG, JPEG, PNG o WEBP válida.'];
    }

    $directorio = dirname(__DIR__) . '/img/Productos/administracion';
    if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
        return ['ruta' => null, 'error' => 'No se pudo preparar la carpeta para guardar fotografías.'];
    }

    try {
        do {
            $nombreArchivo = bin2hex(random_bytes(16)) . '.' . $tiposPermitidos[$tipoReal];
            $destino = $directorio . DIRECTORY_SEPARATOR . $nombreArchivo;
        } while (file_exists($destino));
    } catch (Exception $error) {
        return ['ruta' => null, 'error' => 'No se pudo crear un nombre seguro para la fotografía.'];
    }

    if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
        return ['ruta' => null, 'error' => 'No se pudo guardar la fotografía en el servidor.'];
    }

    return [
        'ruta' => 'img/Productos/administracion/' . $nombreArchivo,
        'error' => '',
    ];
}

function borrar_fotografia_nueva($ruta)
{
    if ($ruta === null || strpos($ruta, 'img/Productos/administracion/') !== 0) {
        return;
    }

    $archivo = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $ruta);
    if (is_file($archivo) && !unlink($archivo)) {
        error_log('No se pudo limpiar una fotografía nueva después de fallar la operación de producto.');
    }
}

function ejecutar_eliminacion_producto($conexion, $id)
{
    $conexion->begin_transaction();

    try {
        $bloqueo = $conexion->prepare('SELECT id FROM productos WHERE id = ? FOR UPDATE');
        if (!$bloqueo) {
            throw new RuntimeException('No se pudo preparar la validación del producto.');
        }
        $bloqueo->bind_param('i', $id);
        $bloqueo->execute();
        $productoExiste = $bloqueo->get_result()->fetch_assoc();
        $bloqueo->close();

        if (!$productoExiste) {
            $conexion->rollback();
            return 'El producto ya no existe o fue eliminado anteriormente.';
        }

        $conteos = [];
        foreach ([
            'detalle_pedidos' => 'pedidos anteriores',
            'movimientos_inventario' => 'movimientos de inventario',
        ] as $tabla => $descripcion) {
            $consulta = $conexion->prepare("SELECT COUNT(*) AS total FROM {$tabla} WHERE id_producto = ?");
            if (!$consulta) {
                throw new RuntimeException('No se pudo preparar la validación del historial.');
            }
            $consulta->bind_param('i', $id);
            $consulta->execute();
            $conteos[$descripcion] = (int) $consulta->get_result()->fetch_assoc()['total'];
            $consulta->close();
        }

        if ($conteos['pedidos anteriores'] > 0 || $conteos['movimientos de inventario'] > 0) {
            $conexion->rollback();
            $detalles = [];
            foreach ($conteos as $descripcion => $total) {
                if ($total > 0) {
                    $detalles[] = $total . ' ' . $descripcion;
                }
            }
            return 'No se puede eliminar este producto porque conserva historial (' .
                implode(' y ', $detalles) . '). Puedes editarlo o dejar su existencia en cero.';
        }

        $eliminar = $conexion->prepare('DELETE FROM productos WHERE id = ?');
        if (!$eliminar) {
            throw new RuntimeException('No se pudo preparar la eliminación del producto.');
        }
        $eliminar->bind_param('i', $id);
        $eliminar->execute();
        $eliminar->close();
        $conexion->commit();

        return '';
    } catch (mysqli_sql_exception $error) {
        $conexion->rollback();
        error_log('Error al eliminar un producto: ' . $error->getMessage());
        return 'No se pudo eliminar el producto. Si tiene historial de pedidos o inventario, consérvalo y actualiza sus existencias a cero.';
    } catch (RuntimeException $error) {
        $conexion->rollback();
        error_log('Error al preparar la eliminación de un producto: ' . $error->getMessage());
        return 'No se pudo validar la eliminación del producto. Intenta nuevamente.';
    }
}

$busqueda = isset($_GET['buscar']) && is_string($_GET['buscar'])
    ? trim($_GET['buscar'])
    : '';
$busqueda = mb_substr($busqueda, 0, 100, 'UTF-8');
$categoriaFiltro = isset($_GET['categoria']) && is_string($_GET['categoria'])
    ? filter_var($_GET['categoria'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : 0;
$categoriaFiltro = $categoriaFiltro === false ? 0 : (int) $categoriaFiltro;

$mensaje = '';
$tipoMensaje = 'error';
if (isset($_SESSION['mensaje_productos'])) {
    $mensaje = $_SESSION['mensaje_productos']['texto'];
    $tipoMensaje = $_SESSION['mensaje_productos']['tipo'];
    unset($_SESSION['mensaje_productos']);
}

$categorias = [];
try {
    $consultaCategorias = $conexion->prepare('SELECT id, nombre FROM categorias ORDER BY nombre');
    if (!$consultaCategorias) {
        throw new RuntimeException('No se pudo preparar la consulta de categorías.');
    }
    $consultaCategorias->execute();
    $resultadoCategorias = $consultaCategorias->get_result();
    while ($categoria = $resultadoCategorias->fetch_assoc()) {
        $categorias[] = $categoria;
    }
    $consultaCategorias->close();
} catch (mysqli_sql_exception $error) {
    error_log('Error al consultar categorías: ' . $error->getMessage());
    $mensaje = 'No se pudieron cargar las categorías. Intenta nuevamente.';
} catch (RuntimeException $error) {
    error_log('Error al preparar las categorías: ' . $error->getMessage());
    $mensaje = 'No se pudieron cargar las categorías. Intenta nuevamente.';
}

$idEdicion = isset($_GET['editar']) && is_string($_GET['editar'])
    ? filter_var($_GET['editar'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : 0;
$idEdicion = $idEdicion === false ? 0 : (int) $idEdicion;
$productoEdicion = null;
$valoresFormulario = [
    'nombre' => '',
    'descripcion' => '',
    'precio' => '',
    'existencia' => '0',
    'id_categoria' => '',
];

if ($idEdicion > 0) {
    try {
        $productoEdicion = cargar_producto_admin($conexion, $idEdicion);
        if ($productoEdicion) {
            $valoresFormulario = $productoEdicion;
        } else {
            $mensaje = 'No se encontró el producto que deseas editar.';
            $idEdicion = 0;
        }
    } catch (mysqli_sql_exception $error) {
        error_log('Error al consultar el producto para editar: ' . $error->getMessage());
        $mensaje = 'No se pudo cargar el producto para editar.';
        $idEdicion = 0;
    } catch (RuntimeException $error) {
        error_log('Error al preparar el producto para editar: ' . $error->getMessage());
        $mensaje = 'No se pudo cargar el producto para editar.';
        $idEdicion = 0;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = campo_post_admin('csrf_token');
    if (!token_csrf_admin_valido($token)) {
        http_response_code(403);
        $mensaje = 'La sesión del formulario venció o la solicitud no es válida. Recarga la página e inténtalo nuevamente.';
        $tipoMensaje = 'error';
    } else {
        $accion = campo_post_admin('accion');
        $idProducto = filter_var(campo_post_admin('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($accion === 'eliminar') {
            if ($idProducto === false) {
                $mensaje = 'No se indicó un producto válido para eliminar.';
            } else {
                $errorEliminacion = ejecutar_eliminacion_producto($conexion, (int) $idProducto);
                if ($errorEliminacion === '') {
                    redirigir_productos('El producto se eliminó correctamente.', 'exito', $busqueda, $categoriaFiltro);
                }
                $mensaje = $errorEliminacion;
            }
        } elseif ($accion === 'guardar') {
            $valoresFormulario = [
                'nombre' => trim(campo_post_admin('nombre')),
                'descripcion' => trim(campo_post_admin('descripcion')),
                'precio' => trim(campo_post_admin('precio')),
                'existencia' => trim(campo_post_admin('existencia')),
                'id_categoria' => trim(campo_post_admin('id_categoria')),
            ];
            $idEdicion = $idProducto === false ? 0 : (int) $idProducto;
            $productoEdicion = null;

            if ($idEdicion > 0) {
                try {
                    $productoEdicion = cargar_producto_admin($conexion, $idEdicion);
                    if (!$productoEdicion) {
                        $mensaje = 'El producto que intentas editar ya no existe.';
                    }
                } catch (mysqli_sql_exception $error) {
                    error_log('Error al validar el producto para editar: ' . $error->getMessage());
                    $mensaje = 'No se pudo validar el producto que intentas editar.';
                } catch (RuntimeException $error) {
                    error_log('Error al preparar la validación del producto: ' . $error->getMessage());
                    $mensaje = 'No se pudo validar el producto que intentas editar.';
                }
            }

            $nombre = $valoresFormulario['nombre'];
            $descripcion = $valoresFormulario['descripcion'];
            $precio = $valoresFormulario['precio'];
            $existencia = filter_var($valoresFormulario['existencia'], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => 2147483647],
            ]);
            $categoriaId = filter_var($valoresFormulario['id_categoria'], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);

            if ($mensaje === '' && ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 200)) {
                $mensaje = 'El nombre es obligatorio y no puede superar 200 caracteres.';
            } elseif ($mensaje === '' && mb_strlen($descripcion, 'UTF-8') > 400) {
                $mensaje = 'La descripción no puede superar 400 caracteres.';
            } elseif ($mensaje === '' && !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $precio)) {
                $mensaje = 'Escribe un precio válido, no negativo y con hasta dos decimales.';
            } elseif ($mensaje === '' && $existencia === false) {
                $mensaje = 'La existencia debe ser un número entero entre 0 y 2,147,483,647.';
            } elseif ($mensaje === '' && $categoriaId === false) {
                $mensaje = 'Selecciona una categoría válida.';
            }

            if ($mensaje === '') {
                $categoriaValida = false;
                foreach ($categorias as $categoria) {
                    if ((int) $categoria['id'] === (int) $categoriaId) {
                        $categoriaValida = true;
                        break;
                    }
                }
                if (!$categoriaValida) {
                    $mensaje = 'La categoría seleccionada no existe. Actualiza la página e inténtalo nuevamente.';
                }
            }

            $imagenNueva = null;
            if ($mensaje === '') {
                $resultadoImagen = procesar_imagen_producto();
                if ($resultadoImagen['error'] !== '') {
                    $mensaje = $resultadoImagen['error'];
                } else {
                    $imagenNueva = $resultadoImagen['ruta'];
                }
            }

            if ($mensaje === '') {
                $imagenActual = $productoEdicion ? $productoEdicion['imagen'] : null;
                $imagen = $imagenNueva !== null ? $imagenNueva : $imagenActual;
                $descripcion = $descripcion === '' ? null : $descripcion;

                try {
                    if ($idEdicion > 0) {
                        $consulta = $conexion->prepare(
                            'UPDATE productos
                             SET nombre = ?, descripcion = ?, precio = ?, existencia = ?, imagen = ?, id_categoria = ?
                             WHERE id = ?'
                        );
                        if (!$consulta) {
                            throw new RuntimeException('No se pudo preparar la actualización del producto.');
                        }
                        $consulta->bind_param(
                            'sssisii',
                            $nombre,
                            $descripcion,
                            $precio,
                            $existencia,
                            $imagen,
                            $categoriaId,
                            $idEdicion
                        );
                    } else {
                        $consulta = $conexion->prepare(
                            'INSERT INTO productos (nombre, descripcion, precio, existencia, imagen, id_categoria)
                             VALUES (?, ?, ?, ?, ?, ?)'
                        );
                        if (!$consulta) {
                            throw new RuntimeException('No se pudo preparar el registro del producto.');
                        }
                        $consulta->bind_param(
                            'sssisi',
                            $nombre,
                            $descripcion,
                            $precio,
                            $existencia,
                            $imagen,
                            $categoriaId
                        );
                    }
                    $consulta->execute();
                    $consulta->close();
                    redirigir_productos(
                        $idEdicion > 0 ? 'Los cambios del producto se guardaron correctamente.' : 'El producto se agregó correctamente.',
                        'exito',
                        $busqueda,
                        $categoriaFiltro
                    );
                } catch (mysqli_sql_exception $error) {
                    borrar_fotografia_nueva($imagenNueva);
                    error_log('Error al guardar un producto: ' . $error->getMessage());
                    $mensaje = 'No se pudieron guardar los cambios. Revisa los datos e inténtalo nuevamente.';
                } catch (RuntimeException $error) {
                    borrar_fotografia_nueva($imagenNueva);
                    error_log('Error al preparar el guardado del producto: ' . $error->getMessage());
                    $mensaje = 'No se pudieron guardar los cambios. Inténtalo nuevamente.';
                }
            }
            $tipoMensaje = 'error';
        } else {
            $mensaje = 'La operación solicitada no es válida.';
            $tipoMensaje = 'error';
        }
    }
}

$productos = [];
try {
    $consultaProductos = $conexion->prepare(
        'SELECT p.id, p.nombre, p.descripcion, p.precio, p.existencia, p.imagen,
                c.nombre AS categoria_nombre
         FROM productos p
         INNER JOIN categorias c ON c.id = p.id_categoria
         WHERE (? = \'\' OR p.nombre LIKE ?)
           AND (? = 0 OR p.id_categoria = ?)
         ORDER BY p.id DESC'
    );
    if (!$consultaProductos) {
        throw new RuntimeException('No se pudo preparar la lista de productos.');
    }
    $terminoBusqueda = '%' . $busqueda . '%';
    $consultaProductos->bind_param('ssii', $busqueda, $terminoBusqueda, $categoriaFiltro, $categoriaFiltro);
    $consultaProductos->execute();
    $resultadoProductos = $consultaProductos->get_result();
    while ($producto = $resultadoProductos->fetch_assoc()) {
        $productos[] = $producto;
    }
    $consultaProductos->close();
} catch (mysqli_sql_exception $error) {
    error_log('Error al consultar productos: ' . $error->getMessage());
    $mensaje = 'No se pudieron cargar los productos. Intenta nuevamente.';
    $tipoMensaje = 'error';
} catch (RuntimeException $error) {
    error_log('Error al preparar la lista de productos: ' . $error->getMessage());
    $mensaje = 'No se pudieron cargar los productos. Intenta nuevamente.';
    $tipoMensaje = 'error';
}

function url_fotografia_admin($ruta)
{
    if (!is_string($ruta) || strpos($ruta, 'img/Productos/') !== 0) {
        return '';
    }

    return '../' . $ruta;
}

function clave_icono_categoria_admin($nombre)
{
    $nombre = mb_strtolower(trim((string) $nombre), 'UTF-8');
    $iconos = [
        'maquillaje' => 'maquillaje',
        'cocina' => 'cocina',
        'papelería' => 'papeleria',
        'papeleria' => 'papeleria',
        'otros' => 'otros',
    ];

    return isset($iconos[$nombre]) ? $iconos[$nombre] : 'otros';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de productos | Chikita Mosha</title>
    <link rel="stylesheet" href="admin.css">
</head>
<body class="admin-app">
    <aside class="menu-lateral">
        <a class="marca" href="index.php" aria-label="Inicio de administración">
            <span class="marca-icono" aria-hidden="true">♡</span>
            <span>Chikita <strong>Mosha</strong></span>
        </a>
        <p class="menu-etiqueta">Administración</p>
        <nav class="menu-enlaces" aria-label="Menú administrativo">
            <a href="index.php"><span aria-hidden="true">⌂</span> Resumen</a>
            <a class="activo" href="productos.php" aria-current="page"><span aria-hidden="true">▦</span> Productos</a>
            <a href="pedidos.php"><span aria-hidden="true">♡</span> Pedidos</a>
            <a href="moshi_inteligente.php"><span aria-hidden="true">✧</span> Moshi inteligente</a>
            <a href="contenido.php"><span aria-hidden="true">✦</span> Contenido de la tienda</a>
        </nav>
        <a class="enlace-tienda" href="../index.php">← Volver a la tienda</a>
    </aside>

    <div class="admin-principal">
        <header class="barra-panel barra-admin">
            <div>
                <p class="sobretitulo">Catálogo</p>
                <h1>Gestión de productos</h1>
            </div>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                <button class="boton boton-secundario" type="submit">Cerrar sesión <span aria-hidden="true">↗</span></button>
            </form>
        </header>

        <main class="contenido-admin">
            <?php if ($mensaje !== ''): ?>
                <p class="mensaje mensaje-<?= escapar_admin($tipoMensaje) ?>" role="<?= $tipoMensaje === 'error' ? 'alert' : 'status' ?>">
                    <?= escapar_admin($mensaje) ?>
                </p>
            <?php endif; ?>

            <section class="tarjeta-admin" id="formulario">
                <div class="encabezado-seccion">
                    <div>
                        <p class="sobretitulo"><?= $idEdicion > 0 ? 'Editar registro' : 'Nuevo registro' ?></p>
                        <h2><?= $idEdicion > 0 ? 'Editar producto' : 'Agregar producto' ?></h2>
                    </div>
                    <?php if ($idEdicion > 0): ?>
                        <a class="boton boton-secundario" href="productos.php">Cancelar edición</a>
                    <?php endif; ?>
                </div>

                <form class="formulario-producto" method="post" action="productos.php" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                    <input type="hidden" name="accion" value="guardar">
                    <input type="hidden" name="id" value="<?= $idEdicion > 0 ? (int) $idEdicion : '' ?>">
                    <input type="hidden" name="MAX_FILE_SIZE" value="<?= TAMANO_MAXIMO_IMAGEN ?>">

                    <div class="campo-producto campo-amplio">
                        <label for="nombre">Nombre</label>
                        <input id="nombre" name="nombre" type="text" maxlength="200" required
                            value="<?= escapar_admin((string) $valoresFormulario['nombre']) ?>">
                    </div>
                    <div class="campo-producto campo-amplio">
                        <label for="descripcion">Descripción</label>
                        <textarea id="descripcion" name="descripcion" maxlength="400" rows="3"><?= escapar_admin((string) $valoresFormulario['descripcion']) ?></textarea>
                    </div>
                    <div class="campo-producto">
                        <label for="precio">Precio</label>
                        <input id="precio" name="precio" type="number" min="0" max="99999999.99" step="0.01"
                            inputmode="decimal" required value="<?= escapar_admin((string) $valoresFormulario['precio']) ?>">
                    </div>
                    <div class="campo-producto">
                        <label for="existencia">Existencia</label>
                        <input id="existencia" name="existencia" type="number" min="0" max="2147483647" step="1"
                            required value="<?= escapar_admin((string) $valoresFormulario['existencia']) ?>">
                    </div>
                    <div class="campo-producto">
                        <label for="id_categoria">Categoría</label>
                        <div class="select-con-icono">
                            <span class="categoria-admin-icono selector-categoria-icono" aria-hidden="true" hidden>
                                <svg viewBox="0 0 48 48"><use href="../img/identidad/iconos-categorias.svg#otros"></use></svg>
                            </span>
                            <select id="id_categoria" name="id_categoria" required>
                                <option value="">Selecciona una categoría</option>
                                <?php foreach ($categorias as $categoria): ?>
                                    <option value="<?= (int) $categoria['id'] ?>"
                                        data-icon="<?= escapar_admin(clave_icono_categoria_admin($categoria['nombre'])) ?>"
                                        <?= (string) $categoria['id'] === (string) $valoresFormulario['id_categoria'] ? 'selected' : '' ?>>
                                        <?= escapar_admin($categoria['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="campo-producto campo-fotografia">
                        <label for="fotografia">Fotografía <span>(JPG, JPEG, PNG o WEBP; máximo 5 MB)</span></label>
                        <input id="fotografia" name="fotografia" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                        <?php if ($idEdicion > 0 && !empty($productoEdicion['imagen'])): ?>
                            <?php $urlImagenActual = url_fotografia_admin($productoEdicion['imagen']); ?>
                            <?php if ($urlImagenActual !== ''): ?>
                                <div class="fotografia-actual">
                                    <img src="<?= escapar_admin($urlImagenActual) ?>" alt="Fotografía actual de <?= escapar_admin($productoEdicion['nombre']) ?>">
                                    <span>Fotografía actual. Selecciona otra solo si deseas reemplazarla.</span>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <div class="campo-amplio acciones-formulario">
                        <button class="boton boton-principal boton-ajustado" type="submit">
                            <?= $idEdicion > 0 ? 'Guardar cambios' : 'Agregar producto' ?>
                        </button>
                    </div>
                </form>
            </section>

            <section class="tarjeta-admin" aria-labelledby="titulo-listado">
                <div class="encabezado-seccion">
                    <div>
                        <p class="sobretitulo">Inventario</p>
                        <h2 id="titulo-listado">Productos registrados <span class="contador"><?= count($productos) ?></span></h2>
                    </div>
                </div>

                <form class="filtros-productos" method="get" action="productos.php">
                    <div>
                        <label for="buscar">Buscar por nombre</label>
                        <input id="buscar" name="buscar" type="search" maxlength="100"
                            placeholder="Ej. Gloss, brochas..." value="<?= escapar_admin($busqueda) ?>">
                    </div>
                    <div>
                        <label for="filtro-categoria">Categoría</label>
                        <div class="select-con-icono">
                            <span class="categoria-admin-icono selector-categoria-icono" aria-hidden="true" hidden>
                                <svg viewBox="0 0 48 48"><use href="../img/identidad/iconos-categorias.svg#otros"></use></svg>
                            </span>
                            <select id="filtro-categoria" name="categoria">
                                <option value="0">Todas las categorías</option>
                                <?php foreach ($categorias as $categoria): ?>
                                    <option value="<?= (int) $categoria['id'] ?>"
                                        data-icon="<?= escapar_admin(clave_icono_categoria_admin($categoria['nombre'])) ?>"
                                        <?= (int) $categoria['id'] === $categoriaFiltro ? 'selected' : '' ?>>
                                        <?= escapar_admin($categoria['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <button class="boton boton-secundario" type="submit">Aplicar filtros</button>
                    <?php if ($busqueda !== '' || $categoriaFiltro > 0): ?>
                        <a class="enlace-limpiar" href="productos.php">Limpiar</a>
                    <?php endif; ?>
                </form>

                <div class="tabla-contenedor">
                    <table class="tabla-productos">
                        <thead>
                            <tr>
                                <th scope="col">Producto</th>
                                <th scope="col">Categoría</th>
                                <th scope="col">Precio</th>
                                <th scope="col">Existencia</th>
                                <th scope="col">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$productos): ?>
                                <tr>
                                    <td class="tabla-vacia" colspan="5">No hay productos que coincidan con estos filtros.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($productos as $producto): ?>
                                <?php $urlImagen = url_fotografia_admin($producto['imagen']); ?>
                                <?php $iconoCategoria = clave_icono_categoria_admin($producto['categoria_nombre']); ?>
                                <tr>
                                    <td>
                                        <div class="producto-resumen">
                                            <?php if ($urlImagen !== ''): ?>
                                                <img class="miniatura-producto" src="<?= escapar_admin($urlImagen) ?>" alt="">
                                            <?php else: ?>
                                                <span class="miniatura-vacia" aria-hidden="true">♡</span>
                                            <?php endif; ?>
                                            <span>
                                                <strong><?= escapar_admin($producto['nombre']) ?></strong>
                                                <?php if (!empty($producto['descripcion'])): ?>
                                                    <small><?= escapar_admin($producto['descripcion']) ?></small>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="categoria-admin categoria-admin-<?= escapar_admin($iconoCategoria) ?>">
                                            <span class="categoria-admin-icono" aria-hidden="true">
                                                <svg viewBox="0 0 48 48">
                                                    <use href="../img/identidad/iconos-categorias.svg#<?= escapar_admin($iconoCategoria) ?>"></use>
                                                </svg>
                                            </span>
                                            <?= escapar_admin($producto['categoria_nombre']) ?>
                                        </span>
                                    </td>
                                    <td>$<?= escapar_admin(number_format((float) $producto['precio'], 2)) ?></td>
                                    <td>
                                        <span class="etiqueta-existencia <?= (int) $producto['existencia'] === 0 ? 'sin-existencia' : '' ?>">
                                            <?= (int) $producto['existencia'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="acciones-tabla">
                                            <a class="boton boton-secundario boton-pequeno"
                                                href="productos.php?editar=<?= (int) $producto['id'] ?><?= $busqueda !== '' ? '&amp;buscar=' . rawurlencode($busqueda) : '' ?><?= $categoriaFiltro > 0 ? '&amp;categoria=' . $categoriaFiltro : '' ?>#formulario">
                                                Editar
                                            </a>
                                            <form method="post" action="productos.php"
                                                onsubmit="return confirm('¿Eliminar este producto? Esta acción no se puede deshacer. Si tiene pedidos o movimientos de inventario, se conservará para proteger el historial.');">
                                                <input type="hidden" name="csrf_token" value="<?= escapar_admin(token_csrf_admin()) ?>">
                                                <input type="hidden" name="accion" value="eliminar">
                                                <input type="hidden" name="id" value="<?= (int) $producto['id'] ?>">
                                                <button class="boton boton-peligro boton-pequeno" type="submit">Eliminar</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
<script>
document.querySelectorAll('.select-con-icono select').forEach(function (select) {
    var contenedor = select.closest('.select-con-icono');
    var vistaPrevia = contenedor.querySelector('.selector-categoria-icono');
    var simbolo = vistaPrevia.querySelector('use');

    function actualizarIcono() {
        var opcion = select.options[select.selectedIndex];
        var icono = opcion ? opcion.getAttribute('data-icon') : '';
        vistaPrevia.hidden = !icono;
        vistaPrevia.classList.remove(
            'categoria-admin-maquillaje',
            'categoria-admin-cocina',
            'categoria-admin-papeleria',
            'categoria-admin-otros'
        );
        if (icono) {
            vistaPrevia.classList.add('categoria-admin-' + icono);
            simbolo.setAttribute('href', '../img/identidad/iconos-categorias.svg#' + icono);
        }
    }

    select.addEventListener('change', actualizarIcono);
    actualizarIcono();
});
</script>
</body>
</html>
