-- Migración 06: Compras y Kardex de productos de Minimarket / Tienda
CREATE TABLE IF NOT EXISTS compras_tienda (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proveedor_ruc CHAR(11) NOT NULL,
    proveedor_nombre VARCHAR(160) NOT NULL,
    comprobante_proveedor VARCHAR(30) NOT NULL,
    fecha_compra DATE NOT NULL,
    total DECIMAL(12,2) NOT NULL,
    observaciones VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ct_fecha (fecha_compra),
    CONSTRAINT chk_ct_total CHECK (total > 0),
    CONSTRAINT fk_ct_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS detalle_compras_tienda (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    compra_id INT UNSIGNED NOT NULL,
    producto_id INT UNSIGNED NOT NULL,
    cantidad INT UNSIGNED NOT NULL,
    costo_unitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_dct_cantidad CHECK (cantidad > 0),
    CONSTRAINT chk_dct_costo CHECK (costo_unitario > 0),
    CONSTRAINT fk_dct_compra FOREIGN KEY (compra_id) REFERENCES compras_tienda(id),
    CONSTRAINT fk_dct_prod FOREIGN KEY (producto_id) REFERENCES productos_tienda(id),
    CONSTRAINT fk_dct_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS movimientos_tienda (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    producto_id INT UNSIGNED NOT NULL,
    tipo ENUM('STOCK_INICIAL','COMPRA','VENTA','AJUSTE','DEVOLUCION_NC') NOT NULL,
    cantidad INT NOT NULL,
    stock_anterior INT NOT NULL,
    stock_resultante INT NOT NULL,
    costo_unitario DECIMAL(10,2) NULL,
    referencia_tabla VARCHAR(40) NULL,
    referencia_id INT UNSIGNED NULL,
    motivo VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mov_tienda_prod_fecha (producto_id, fecha_hora),
    CONSTRAINT fk_mt_prod FOREIGN KEY (producto_id) REFERENCES productos_tienda(id),
    CONSTRAINT fk_mt_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inicializar kardex de tienda para productos existentes sin movimientos
INSERT INTO movimientos_tienda (producto_id, tipo, cantidad, stock_anterior, stock_resultante, costo_unitario, referencia_tabla, referencia_id, motivo, usuario_id, fecha_hora)
SELECT p.id, 'STOCK_INICIAL', p.stock_actual, 0, p.stock_actual, NULL, 'productos_tienda', p.id,
       'Saldo inicial al activar Kardex de tienda', p.usuario_id, NOW()
FROM productos_tienda p
WHERE p.stock_actual > 0
  AND NOT EXISTS (SELECT 1 FROM movimientos_tienda m WHERE m.producto_id = p.id);
