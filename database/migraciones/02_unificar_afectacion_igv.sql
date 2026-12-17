-- Migración 02: Unificación de parametrización del IGV
-- 1. Eliminar tipo_afectacion_id de precios_combustible (la afectación depende del parámetro global)
ALTER TABLE precios_combustible DROP FOREIGN KEY fk_precios_afectacion;
ALTER TABLE precios_combustible DROP COLUMN tipo_afectacion_id;

-- 2. Permitir NULL en productos_tienda.tipo_afectacion_id (NULL = hereda parámetro global; valor = excepción)
ALTER TABLE productos_tienda MODIFY COLUMN tipo_afectacion_id TINYINT UNSIGNED NULL DEFAULT NULL;
UPDATE productos_tienda SET tipo_afectacion_id = NULL;
