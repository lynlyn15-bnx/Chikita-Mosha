SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS checkout_pedidos (
    id INT NOT NULL AUTO_INCREMENT,
    checkout_token CHAR(64) NOT NULL,
    id_usuario INT NOT NULL,
    id_pedido INT NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_checkout_pedidos_token (checkout_token),
    UNIQUE KEY uq_checkout_pedidos_pedido (id_pedido),
    CONSTRAINT fk_checkout_pedidos_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios (id),
    CONSTRAINT fk_checkout_pedidos_pedido
        FOREIGN KEY (id_pedido) REFERENCES pedidos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mercadopago_checkout (
    id_pedido INT NOT NULL,
    checkout_token CHAR(64) NOT NULL,
    clave_idempotencia CHAR(64) NOT NULL,
    preferencia_id VARCHAR(100) DEFAULT NULL,
    url_checkout VARCHAR(1000) DEFAULT NULL,
    estado_preferencia VARCHAR(30) NOT NULL DEFAULT 'creando',
    estado_pago VARCHAR(40) DEFAULT NULL,
    payment_id BIGINT DEFAULT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_pedido),
    UNIQUE KEY uq_mercadopago_checkout_token (checkout_token),
    UNIQUE KEY uq_mercadopago_preferencia (preferencia_id),
    UNIQUE KEY uq_mercadopago_idempotencia (clave_idempotencia),
    UNIQUE KEY uq_mercadopago_payment (payment_id),
    CONSTRAINT fk_mercadopago_checkout_pedido
        FOREIGN KEY (id_pedido) REFERENCES pedidos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mercadopago_pagos (
    payment_id BIGINT NOT NULL,
    id_pedido INT NOT NULL,
    estado VARCHAR(40) NOT NULL,
    estado_detalle VARCHAR(120) DEFAULT NULL,
    importe DECIMAL(10,2) NOT NULL,
    moneda CHAR(3) NOT NULL,
    live_mode TINYINT(1) NOT NULL,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (payment_id),
    KEY idx_mercadopago_pagos_pedido (id_pedido, estado),
    CONSTRAINT fk_mercadopago_pago_pedido
        FOREIGN KEY (id_pedido) REFERENCES pedidos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mercadopago_notificaciones (
    notification_id CHAR(64) NOT NULL,
    topic VARCHAR(40) DEFAULT NULL,
    payment_id BIGINT DEFAULT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'procesando',
    intentos INT NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    KEY idx_mp_notificaciones_estado (estado, actualizado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
