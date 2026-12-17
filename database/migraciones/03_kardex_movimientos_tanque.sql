-- Migración 03: Kardex de combustible por tanque (movimientos_tanque)
CREATE TABLE IF NOT EXISTS movimientos_tanque (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tanque_id INT UNSIGNED NOT NULL,
    tipo ENUM('STOCK_INICIAL','RECEPCION','DESPACHO','AJUSTE_CONTOMETRO','AJUSTE_VARILLAJE') NOT NULL,
    galones DECIMAL(12,3) NOT NULL,
    stock_anterior DECIMAL(12,3) NOT NULL,
    stock_resultante DECIMAL(12,3) NOT NULL,
    referencia_tabla VARCHAR(40) NULL,
    referencia_id INT UNSIGNED NULL,
    motivo VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mov_tanque_fecha (tanque_id, fecha_hora),
    CONSTRAINT fk_mov_tanque FOREIGN KEY (tanque_id) REFERENCES tanques(id),
    CONSTRAINT fk_mov_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inicializar kardex para tanques existentes sin movimientos registrados
INSERT INTO movimientos_tanque (tanque_id, tipo, galones, stock_anterior, stock_resultante, referencia_tabla, referencia_id, motivo, usuario_id, fecha_hora)
SELECT t.id, 'STOCK_INICIAL', t.stock_actual, 0.000, t.stock_actual, 'tanques', t.id,
       'Saldo inicial al activar Kardex de tanques', t.usuario_id, NOW()
FROM tanques t
WHERE t.stock_actual > 0
  AND NOT EXISTS (SELECT 1 FROM movimientos_tanque m WHERE m.tanque_id = t.id);
