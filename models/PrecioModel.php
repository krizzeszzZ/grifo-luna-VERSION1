<?php
/**
 * Modelo de historial de precios de combustible con fecha/hora de vigencia.
 * Actualizar un precio siempre inserta un nuevo registro inmutable.
 */

declare(strict_types=1);

class PrecioModel extends BaseModel
{
    public function listarVigentesActuales(): array
    {
        $sql = 'SELECT p.id, p.combustible_id, c.codigo AS combustible_codigo, c.nombre AS combustible_nombre,
                       c.color_hex, p.precio_galon, p.tipo_afectacion_id,
                       ta.codigo_sunat, ta.nombre AS afectacion_nombre, ta.porcentaje_igv, ta.es_gravado,
                       p.vigente_desde, u.nombre_completo AS usuario_nombre
                FROM combustibles c
                INNER JOIN precios_combustible p ON p.id = (
                    SELECT p2.id
                    FROM precios_combustible p2
                    WHERE p2.combustible_id = c.id AND p2.vigente_desde <= NOW()
                    ORDER BY p2.vigente_desde DESC, p2.id DESC
                    LIMIT 1
                )
                INNER JOIN tipos_afectacion_igv ta ON ta.id = p.tipo_afectacion_id
                INNER JOIN usuarios u ON u.id = p.usuario_id
                WHERE c.activo = 1
                ORDER BY c.id ASC';

        return $this->db->query($sql)->fetchAll();
    }

    public function obtenerVigenteEnMomento(int $combustibleId, string $fechaHora): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.combustible_id, p.precio_galon, p.tipo_afectacion_id, p.vigente_desde,
                    ta.codigo_sunat, ta.nombre AS afectacion_nombre, ta.porcentaje_igv, ta.es_gravado
             FROM precios_combustible p
             INNER JOIN tipos_afectacion_igv ta ON ta.id = p.tipo_afectacion_id
             WHERE p.combustible_id = :combustible_id
               AND p.vigente_desde <= :fecha_hora
             ORDER BY p.vigente_desde DESC, p.id DESC
             LIMIT 1'
        );
        $stmt->execute([
            ':combustible_id' => $combustibleId,
            ':fecha_hora'     => $fechaHora,
        ]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listarHistorial(int $limite = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.combustible_id, c.nombre AS combustible_nombre, c.codigo AS combustible_codigo,
                    p.precio_galon, p.vigente_desde, p.created_at,
                    ta.nombre AS afectacion_nombre, ta.porcentaje_igv,
                    u.nombre_completo AS usuario_nombre
             FROM precios_combustible p
             INNER JOIN combustibles c ON c.id = p.combustible_id
             INNER JOIN tipos_afectacion_igv ta ON ta.id = p.tipo_afectacion_id
             INNER JOIN usuarios u ON u.id = p.usuario_id
             ORDER BY p.vigente_desde DESC, p.id DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function crear(int $combustibleId, float $precioGalon, int $tipoAfectacionId, string $vigenteDesde, int $usuarioId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO precios_combustible (combustible_id, precio_galon, tipo_afectacion_id, vigente_desde, usuario_id)
             VALUES (:combustible_id, :precio_galon, :tipo_afectacion_id, :vigente_desde, :usuario_id)'
        );
        $stmt->execute([
            ':combustible_id'     => $combustibleId,
            ':precio_galon'       => round($precioGalon, 3),
            ':tipo_afectacion_id' => $tipoAfectacionId,
            ':vigente_desde'      => $vigenteDesde,
            ':usuario_id'         => $usuarioId,
        ]);
        return (int) $this->db->lastInsertId();
    }
}
