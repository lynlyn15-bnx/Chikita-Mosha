-- =====================================================================
-- Chikita Mosha - instalación completa de base de datos
-- =====================================================================
-- Generado desde la estructura real de la base `chikita_mosha`
-- (MariaDB 10.4.32) el 2026-11-25.
--
-- Uso: importar en una base de datos VACÍA.
-- Si el hosting usa otro nombre de base, cambia SOLO las dos líneas
-- CREATE DATABASE / USE de esta sección.
--
-- Seguridad:
--  * No incluye usuarios, contraseñas, correos ni teléfonos de clientes.
--  * No incluye pedidos, detalles de pedidos, reservas, checkout ni pagos.
--  * No incluye sesiones ni tokens.
--  * No incluye movimientos de inventario reales.
--  * No incluye banners ni productos: se cargan desde el panel admin.
--
-- Archivos complementarios NO incluidos en este SQL:
--  * configuracion_servidor.php (credenciales de BD del hosting)
--  * configuracion_tienda.php (coordenadas del mapa Leaflet)
--  * configuracion_whatsapp.php (número/mensaje de WhatsApp)
--  * variables de entorno de Mercado Pago y registro del webhook
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `chikita_mosha`
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `chikita_mosha`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- A. ESTRUCTURA (17 tablas, ordenada por dependencias de claves foráneas)
-- ---------------------------------------------------------------------
-- Estructura: categorias
CREATE TABLE IF NOT EXISTS `categorias` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Estructura: usuarios
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(280) NOT NULL,
  `correo` varchar(200) NOT NULL,
  `contrasena` varchar(255) NOT NULL,
  `telefono` varchar(25) DEFAULT NULL,
  `rol` varchar(20) NOT NULL DEFAULT 'cliente',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuarios_correo` (`correo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Estructura: productos
CREATE TABLE IF NOT EXISTS `productos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(200) NOT NULL,
  `descripcion` varchar(400) DEFAULT NULL,
  `precio` decimal(10,2) NOT NULL,
  `existencia` int(11) NOT NULL DEFAULT 0,
  `imagen` varchar(255) DEFAULT NULL,
  `id_categoria` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_producto_categoria` (`id_categoria`),
  CONSTRAINT `fk_producto_categoria` FOREIGN KEY (`id_categoria`) REFERENCES `categorias` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Estructura: negocios_tienda
CREATE TABLE IF NOT EXISTS `negocios_tienda` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(150) NOT NULL,
  `logotipo` varchar(255) DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `direccion` text DEFAULT NULL,
  `telefono` varchar(25) DEFAULT NULL,
  `whatsapp` varchar(25) DEFAULT NULL,
  `horario` varchar(255) DEFAULT NULL,
  `mapa_url` varchar(500) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: metodos_pago_tienda
CREATE TABLE IF NOT EXISTS `metodos_pago_tienda` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `codigo` varchar(40) NOT NULL,
  `nombre` varchar(120) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `orden` int(11) NOT NULL DEFAULT 0,
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_metodos_pago_codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: redes_sociales_tienda
CREATE TABLE IF NOT EXISTS `redes_sociales_tienda` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(40) NOT NULL,
  `url` varchar(500) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `orden` int(11) NOT NULL DEFAULT 0,
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: pedidos
CREATE TABLE IF NOT EXISTS `pedidos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_usuario` int(11) NOT NULL,
  `fecha` datetime NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `estado` varchar(30) NOT NULL DEFAULT 'pendiente',
  PRIMARY KEY (`id`),
  KEY `fk_pedido_usuario` (`id_usuario`),
  CONSTRAINT `fk_pedido_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Estructura: detalle_pedidos
CREATE TABLE IF NOT EXISTS `detalle_pedidos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_pedido` int(11) NOT NULL,
  `id_producto` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `precio` decimal(10,2) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_detalle_pedido` (`id_pedido`),
  KEY `fk_detalle_producto` (`id_producto`),
  CONSTRAINT `fk_detalle_pedido` FOREIGN KEY (`id_pedido`) REFERENCES `pedidos` (`id`),
  CONSTRAINT `fk_detalle_producto` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Estructura: movimientos_inventario
CREATE TABLE IF NOT EXISTS `movimientos_inventario` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_producto` int(11) NOT NULL,
  `tipo` varchar(20) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `fecha` datetime NOT NULL,
  `motivo` varchar(150) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_movimiento_producto` (`id_producto`),
  CONSTRAINT `fk_movimiento_producto` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Estructura: quejas
CREATE TABLE IF NOT EXISTS `quejas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_usuario` int(11) DEFAULT NULL,
  `tipo` varchar(30) NOT NULL,
  `mensaje` text NOT NULL,
  `fecha` datetime NOT NULL,
  `estado` varchar(30) NOT NULL DEFAULT 'pendiente',
  PRIMARY KEY (`id`),
  KEY `fk_queja_usuario` (`id_usuario`),
  CONSTRAINT `fk_queja_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Estructura: checkout_pedidos
CREATE TABLE IF NOT EXISTS `checkout_pedidos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `checkout_token` char(64) NOT NULL,
  `id_usuario` int(11) NOT NULL,
  `id_pedido` int(11) NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_checkout_pedidos_token` (`checkout_token`),
  UNIQUE KEY `uq_checkout_pedidos_pedido` (`id_pedido`),
  KEY `fk_checkout_pedidos_usuario` (`id_usuario`),
  CONSTRAINT `fk_checkout_pedidos_pedido` FOREIGN KEY (`id_pedido`) REFERENCES `pedidos` (`id`),
  CONSTRAINT `fk_checkout_pedidos_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: mercadopago_checkout
CREATE TABLE IF NOT EXISTS `mercadopago_checkout` (
  `id_pedido` int(11) NOT NULL,
  `checkout_token` char(64) NOT NULL,
  `clave_idempotencia` char(64) NOT NULL,
  `preferencia_id` varchar(100) DEFAULT NULL,
  `url_checkout` varchar(1000) DEFAULT NULL,
  `estado_preferencia` varchar(30) NOT NULL DEFAULT 'creando',
  `estado_pago` varchar(40) DEFAULT NULL,
  `payment_id` bigint(20) DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_pedido`),
  UNIQUE KEY `uq_mercadopago_checkout_token` (`checkout_token`),
  UNIQUE KEY `uq_mercadopago_idempotencia` (`clave_idempotencia`),
  UNIQUE KEY `uq_mercadopago_preferencia` (`preferencia_id`),
  UNIQUE KEY `uq_mercadopago_payment` (`payment_id`),
  CONSTRAINT `fk_mercadopago_checkout_pedido` FOREIGN KEY (`id_pedido`) REFERENCES `pedidos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: mercadopago_pagos
CREATE TABLE IF NOT EXISTS `mercadopago_pagos` (
  `payment_id` bigint(20) NOT NULL,
  `id_pedido` int(11) NOT NULL,
  `estado` varchar(40) NOT NULL,
  `estado_detalle` varchar(120) DEFAULT NULL,
  `importe` decimal(10,2) NOT NULL,
  `moneda` char(3) NOT NULL,
  `live_mode` tinyint(1) NOT NULL,
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`payment_id`),
  KEY `idx_mercadopago_pagos_pedido` (`id_pedido`,`estado`),
  CONSTRAINT `fk_mercadopago_pago_pedido` FOREIGN KEY (`id_pedido`) REFERENCES `pedidos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: mercadopago_notificaciones
CREATE TABLE IF NOT EXISTS `mercadopago_notificaciones` (
  `notification_id` char(64) NOT NULL,
  `topic` varchar(40) DEFAULT NULL,
  `payment_id` bigint(20) DEFAULT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'procesando',
  `intentos` int(11) NOT NULL DEFAULT 1,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`notification_id`),
  KEY `idx_mp_notificaciones_estado` (`estado`,`actualizado_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: fotografias_negocio
CREATE TABLE IF NOT EXISTS `fotografias_negocio` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `negocio_id` int(11) NOT NULL,
  `ruta` varchar(255) NOT NULL,
  `orden` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_fotografias_negocio_orden` (`negocio_id`,`orden`,`id`),
  CONSTRAINT `fk_fotografias_negocio` FOREIGN KEY (`negocio_id`) REFERENCES `negocios_tienda` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: banners_tienda
CREATE TABLE IF NOT EXISTS `banners_tienda` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `titulo` varchar(180) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `texto_boton` varchar(80) NOT NULL,
  `imagen` varchar(255) NOT NULL,
  `destino_tipo` enum('catalogo','categoria','interno','temporada') NOT NULL DEFAULT 'catalogo',
  `categoria_id` int(11) DEFAULT NULL,
  `destino_interno` varchar(100) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `inicia_en` datetime DEFAULT NULL,
  `termina_en` datetime DEFAULT NULL,
  `orden` int(11) NOT NULL DEFAULT 0,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_banners_vigencia_orden` (`activo`,`inicia_en`,`termina_en`,`orden`,`id`),
  KEY `fk_banner_categoria` (`categoria_id`),
  CONSTRAINT `fk_banner_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categorias` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: productos_temporada
CREATE TABLE IF NOT EXISTS `productos_temporada` (
  `banner_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  PRIMARY KEY (`banner_id`,`producto_id`),
  KEY `idx_productos_temporada_producto` (`producto_id`,`banner_id`),
  CONSTRAINT `fk_productos_temporada_banner` FOREIGN KEY (`banner_id`) REFERENCES `banners_tienda` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_productos_temporada_producto` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estructura: reservas_carrito
CREATE TABLE IF NOT EXISTS `reservas_carrito` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_usuario` int(11) NOT NULL,
  `id_producto` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `expira_en` datetime NOT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'activa',
  `creada_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `actualizada_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reserva_usuario_producto` (`id_usuario`,`id_producto`),
  KEY `idx_reservas_expiracion` (`estado`,`expira_en`,`id`),
  KEY `idx_reservas_producto_estado` (`id_producto`,`estado`),
  CONSTRAINT `fk_reservas_producto` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reservas_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_reservas_cantidad` CHECK (`cantidad` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- B. DATOS INICIALES NECESARIOS (separados de la estructura)
-- ---------------------------------------------------------------------
-- Solo catálogo base público: categorías, métodos de pago y fichas de
-- negocio. No se insertan productos, clientes, pedidos ni credenciales.

-- B.1 Categorías usadas por productos, filtros y banners.
INSERT INTO `categorias` (`id`, `nombre`) VALUES
    (1, 'Maquillaje'),
    (2, 'Cocina'),
    (3, 'Papelería'),
    (4, 'Otros')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);

-- B.2 Métodos de pago informativos mostrados en formas_pago.php.
INSERT INTO `metodos_pago_tienda` (`codigo`, `nombre`, `activo`, `orden`) VALUES
    ('efectivo', 'Efectivo', 1, 1),
    ('transferencia_banco_azteca', 'Transferencia bancaria mediante Banco Azteca', 1, 2),
    ('mercado_pago', 'Mercado Pago', 1, 3),
    ('terminal_mercado_pago', 'Terminal de Mercado Pago', 1, 4)
ON DUPLICATE KEY UPDATE
    `nombre` = VALUES(`nombre`),
    `activo` = VALUES(`activo`),
    `orden` = VALUES(`orden`);

-- B.2.1 Redes sociales mostradas en el pie de página; se pueden editar desde admin.
INSERT INTO `redes_sociales_tienda` (`nombre`, `url`, `activo`, `orden`)
SELECT 'TikTok', 'https://www.tiktok.com/@chikitamosha8', 1, 0
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `redes_sociales_tienda`);

-- B.3 Fichas públicas de negocio. Se usan INSERT ... WHERE NOT EXISTS
-- para no sobrescribir contenido editado después de una reinstallación.
INSERT INTO `negocios_tienda`
    (`id`, `nombre`, `descripcion`, `direccion`, `telefono`, `mapa_url`, `activo`)
SELECT
    1,
    'Chikita Mosha',
    'Venta de productos de novedad, maquillaje, perfumes y más.',
    'Luis Donaldo Colosio Murrieta 11, Lomas de Tecámac, 55765 Fraccionamiento Social Progresivo Santo Tomás Chiconautla, Estado de México.',
    '5530327808',
    'https://maps.app.goo.gl/4RW3wnhCZ95MrVX56?g_st=aw',
    1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `negocios_tienda` WHERE `id` = 1);

INSERT INTO `negocios_tienda` (`id`, `nombre`, `activo`)
SELECT 2, 'El Mundo de las Novedades', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `negocios_tienda` WHERE `id` = 2);

-- ---------------------------------------------------------------------
-- C. DATOS QUE DEBEN CREARSE MANUALMENTE DESPUÉS DE IMPORTAR
-- ---------------------------------------------------------------------
-- Usuario administrador: NO se incluye por seguridad. Créalo con una
-- contraseña nueva usando el mismo flujo de password_hash() que usa
-- registro.php / admin/login.php. No reutilices contraseñas reales.
--
-- Productos e imágenes: cargar desde admin/productos.php.
-- Banners y temporadas: cargar desde admin/contenido.php.
-- Coordenadas del mapa, WhatsApp y credenciales de Mercado Pago:
-- configurar en los archivos/variables indicados en la cabecera.
-- =====================================================================