-- Migración 05: Vencimiento y estado de pago en comprobantes + tabla pagos_credito
ALTER TABLE comprobantes
    ADD COLUMN fecha_vencimiento DATE NULL AFTER fecha_emision,
    ADD COLUMN estado_pago ENUM('NO_APLICA','PENDIENTE','PARCIAL','PAGADO') NOT NULL DEFAULT 'NO_APLICA' AFTER fecha_vencimiento,
    ADD INDEX idx_comp_pago_venc (cliente_id, estado_pago, fecha_vencimiento);

CREATE TABLE IF NOT EXISTS pagos_credito (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_credito_id INT UNSIGNED NOT NULL,
    comprobante_id INT UNSIGNED NOT NULL,
    monto DECIMAL(12,2) NOT NULL,
    medio_pago ENUM('EFECTIVO','TRANSFERENCIA','DEPOSITO','YAPE_PLIN') NOT NULL,
    numero_operacion VARCHAR(40) NULL,
    fecha_pago DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pagos_cc_fecha (cliente_credito_id, fecha_pago),
    INDEX idx_pagos_comp (comprobante_id),
    CONSTRAINT chk_pago_monto_positivo CHECK (monto > 0),
    CONSTRAINT fk_pago_cc FOREIGN KEY (cliente_credito_id) REFERENCES clientes_credito(id),
    CONSTRAINT fk_pago_comp FOREIGN KEY (comprobante_id) REFERENCES comprobantes(id),
    CONSTRAINT fk_pago_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inicializar estado_pago y fecha_vencimiento para facturas quincenales emitidas previamente
UPDATE comprobantes cp
INNER JOIN clientes_credito cc ON cc.cliente_id = cp.cliente_id
SET cp.fecha_vencimiento = DATE_ADD(DATE(cp.fecha_emision), INTERVAL cc.dias_credito DAY),
    cp.estado_pago = 'PENDIENTE'
WHERE cp.origen = 'VALES_QUINCENA'
  AND cp.estado = 'EMITIDO'
  AND cp.estado_pago = 'NO_APLICA';
