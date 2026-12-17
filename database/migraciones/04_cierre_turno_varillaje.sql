-- Migración 04: Varillaje de cierre de turno y atribución de diferencias en lecturas
CREATE TABLE IF NOT EXISTS varillajes_turno (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    turno_id INT UNSIGNED NOT NULL,
    tanque_id INT UNSIGNED NOT NULL,
    stock_sistema DECIMAL(12,3) NOT NULL,
    stock_medido DECIMAL(12,3) NOT NULL,
    diferencia DECIMAL(12,3) NOT NULL COMMENT 'stock_medido - stock_sistema',
    usuario_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_varillaje_turno_tanque (turno_id, tanque_id),
    CONSTRAINT fk_var_turno FOREIGN KEY (turno_id) REFERENCES turnos(id),
    CONSTRAINT fk_var_tanque FOREIGN KEY (tanque_id) REFERENCES tanques(id),
    CONSTRAINT fk_var_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE lecturas
    ADD COLUMN grifero_responsable_id INT UNSIGNED NULL AFTER diferencia_galones,
    ADD CONSTRAINT fk_lecturas_grifero_resp FOREIGN KEY (grifero_responsable_id) REFERENCES usuarios(id);

-- Completar grifero_responsable_id en lecturas de turnos ya cerrados desde turno_griferos
UPDATE lecturas l
INNER JOIN turnos t ON t.id = l.turno_id
INNER JOIN mangueras m ON m.id = l.manguera_id
SET l.grifero_responsable_id = (
    SELECT tg.grifero_id
    FROM turno_griferos tg
    WHERE tg.turno_id = l.turno_id
      AND tg.surtidor_id = m.surtidor_id
    ORDER BY tg.id ASC
    LIMIT 1
)
WHERE t.estado = 'CERRADO'
  AND l.grifero_responsable_id IS NULL;
