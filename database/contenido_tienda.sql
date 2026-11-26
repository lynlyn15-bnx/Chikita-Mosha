SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS negocios_tienda (
    id INT NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(150) NOT NULL,
    logotipo VARCHAR(255) DEFAULT NULL,
    descripcion TEXT DEFAULT NULL,
    direccion TEXT DEFAULT NULL,
    telefono VARCHAR(25) DEFAULT NULL,
    whatsapp VARCHAR(25) DEFAULT NULL,
    horario VARCHAR(255) DEFAULT NULL,
    mapa_url VARCHAR(500) DEFAULT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fotografias_negocio (
    id INT NOT NULL AUTO_INCREMENT,
    negocio_id INT NOT NULL,
    ruta VARCHAR(255) NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_fotografias_negocio_orden (negocio_id, orden, id),
    CONSTRAINT fk_fotografias_negocio
        FOREIGN KEY (negocio_id) REFERENCES negocios_tienda (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS banners_tienda (
    id INT NOT NULL AUTO_INCREMENT,
    titulo VARCHAR(180) NOT NULL,
    descripcion TEXT DEFAULT NULL,
    texto_boton VARCHAR(80) NOT NULL,
    imagen VARCHAR(255) NOT NULL,
    destino_tipo ENUM('catalogo', 'categoria', 'interno') NOT NULL DEFAULT 'catalogo',
    categoria_id INT DEFAULT NULL,
    destino_interno VARCHAR(100) DEFAULT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    inicia_en DATETIME DEFAULT NULL,
    termina_en DATETIME DEFAULT NULL,
    orden INT NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_banners_vigencia_orden (activo, inicia_en, termina_en, orden, id),
    KEY fk_banner_categoria (categoria_id),
    CONSTRAINT fk_banner_categoria
        FOREIGN KEY (categoria_id) REFERENCES categorias (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE banners_tienda
    MODIFY destino_tipo ENUM('catalogo', 'categoria', 'interno', 'temporada')
    NOT NULL DEFAULT 'catalogo';

CREATE TABLE IF NOT EXISTS productos_temporada (
    banner_id INT NOT NULL,
    producto_id INT NOT NULL,
    PRIMARY KEY (banner_id, producto_id),
    KEY idx_productos_temporada_producto (producto_id, banner_id),
    CONSTRAINT fk_productos_temporada_banner
        FOREIGN KEY (banner_id) REFERENCES banners_tienda (id) ON DELETE CASCADE,
    CONSTRAINT fk_productos_temporada_producto
        FOREIGN KEY (producto_id) REFERENCES productos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS metodos_pago_tienda (
    id INT NOT NULL AUTO_INCREMENT,
    codigo VARCHAR(40) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    descripcion TEXT DEFAULT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    orden INT NOT NULL DEFAULT 0,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_metodos_pago_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS redes_sociales_tienda (
    id INT NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(40) NOT NULL,
    url VARCHAR(500) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    orden INT NOT NULL DEFAULT 0,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reservas_carrito (
    id INT NOT NULL AUTO_INCREMENT,
    id_usuario INT NOT NULL,
    id_producto INT NOT NULL,
    cantidad INT NOT NULL,
    expira_en DATETIME NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'activa',
    creada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reserva_usuario_producto (id_usuario, id_producto),
    KEY idx_reservas_expiracion (estado, expira_en, id),
    KEY idx_reservas_producto_estado (id_producto, estado),
    CONSTRAINT fk_reservas_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT fk_reservas_producto FOREIGN KEY (id_producto) REFERENCES productos (id) ON DELETE CASCADE,
    CONSTRAINT chk_reservas_cantidad CHECK (cantidad > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO negocios_tienda (id, nombre, descripcion, direccion, telefono, horario, mapa_url)
SELECT 1, 'Chikita Mosha',
       'Venta de productos de novedad, maquillaje, perfumes y mas.',
       'Luis Donaldo Colosio Murrieta 11, Lomas de Tecamac, 55765, Fraccionamiento Social Progresivo, Estado de Mexico.',
       '5530327808',
       NULL,
       'https://maps.app.goo.gl/4RW3wnhCZ95MrVX56?g_st=aw'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM negocios_tienda WHERE id = 1);

INSERT IGNORE INTO metodos_pago_tienda (codigo, nombre, orden) VALUES
    ('efectivo', 'Efectivo', 1),
    ('transferencia_banco_azteca', 'Transferencia bancaria mediante Banco Azteca', 2),
    ('mercado_pago', 'Mercado Pago', 3),
    ('terminal_mercado_pago', 'Terminal de Mercado Pago', 4);

INSERT INTO redes_sociales_tienda (nombre, url, activo, orden)
SELECT 'TikTok', 'https://www.tiktok.com/@chikitamosha8', 1, 0
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM redes_sociales_tienda);

UPDATE negocios_tienda
SET descripcion = 'Venta de productos de novedad, maquillaje, perfumes y más.',
    direccion = 'Luis Donaldo Colosio Murrieta 11, Lomas de Tecámac, 55765 Fraccionamiento Social Progresivo Santo Tomás Chiconautla, Estado de México.',
    telefono = '5530327808',
    horario = NULL,
    activo = 1,
    mapa_url = 'https://maps.app.goo.gl/4RW3wnhCZ95MrVX56?g_st=aw'
WHERE id = 1
  AND nombre = 'Chikita Mosha';