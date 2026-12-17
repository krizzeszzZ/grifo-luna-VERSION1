-- Migración 01: Parámetro SUNAT de monto mínimo para exigir identificación en boleta de venta
INSERT INTO parametros_sistema (clave, valor, descripcion, tipo, usuario_id)
VALUES (
    'monto_boleta_identificacion',
    '700.00',
    'Monto mínimo en soles para exigir identificación de cliente en boleta de venta (SUNAT)',
    'NUMERO',
    1
)
ON DUPLICATE KEY UPDATE
    descripcion = VALUES(descripcion),
    tipo = VALUES(tipo);
