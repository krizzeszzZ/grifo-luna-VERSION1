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
                       c.color_hex, p.precio_galon, p.vigente_desde, u.nombre_completo AS usuario_nombre
                FROM combustibles c
                INNER JOIN precios_combustible p ON p.id = (
                    SELECT p2.id
                    FROM precios_combustible p2
                    WHERE p2.combustible_id = c.id AND p2.vigente_desde <= NOW()
                    ORDER BY p2.vigente_desde DESC, p2.id DESC
                    LIMIT 1
                )
                INNER JOIN usuarios u ON u.id = p.usuario_id
                WHERE c.activo = 1
                ORDER BY c.id ASC';

        return $this->db->query($sql)->fetchAll();
    }

    public function obtenerVigenteEnMomento(int $combustibleId, string $fechaHora): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.combustible_id, p.precio_galon, p.vigente_desde
             FROM precios_combustible p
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
            "SELECT p.id, p.combustible_id, c.nombre AS combustible_nombre, c.codigo AS combustible_codigo,
                    p.precio_galon, p.vigente_desde, p.created_at,
                    u.nombre_completo AS usuario_nombre,
                    CASE
                        WHEN p.vigente_desde > NOW() THEN 'Programado'
                        WHEN p.id = (
                            SELECT p2.id
                            FROM precios_combustible p2
                            WHERE p2.combustible_id = p.combustible_id
                              AND p2.vigente_desde <= NOW()
                            ORDER BY p2.vigente_desde DESC, p2.id DESC
                            LIMIT 1
                        ) THEN 'Vigente'
                        ELSE 'Histórico'
                    END AS estado
             FROM precios_combustible p
             INNER JOIN combustibles c ON c.id = p.combustible_id
             INNER JOIN usuarios u ON u.id = p.usuario_id
             ORDER BY p.vigente_desde DESC, p.id DESC
             LIMIT :limite"
        );
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function crear(int $combustibleId, float $precioGalon, string $vigenteDesde, int $usuarioId): array
    {
        $vigenteTs = strtotime($vigenteDesde);
        if ($vigenteTs === false) {
            throw new InvalidArgumentException('Formato de fecha y hora de vigencia inválido.');
        }

        // Tolerancia de 5 minutos por posible desfase de reloj respecto a NOW()
        if ($vigenteTs < (time() - 300)) {
            throw new InvalidArgumentException('La fecha de vigencia no puede ser anterior a la hora actual (tolerancia máxima: 5 minutos).');
        }

        $precioNuevo = round($precioGalon, 3);

        $this->beginTransaction();
        try {
            $stmtComb = $this->db->prepare('SELECT id, nombre FROM combustibles WHERE id = :id AND activo = 1 LIMIT 1');
            $stmtComb->execute([':id' => $combustibleId]);
            $comb = $stmtComb->fetch();
            if (!$comb) {
                throw new DomainException('El combustible seleccionado no existe o está inactivo.');
            }

            $stmtUlt = $this->db->prepare(
                'SELECT id, precio_galon, vigente_desde
                 FROM precios_combustible
                 WHERE combustible_id = :combustible_id
                 ORDER BY vigente_desde DESC, id DESC
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmtUlt->execute([':combustible_id' => $combustibleId]);
            $ultimo = $stmtUlt->fetch();

            if ($ultimo && $vigenteTs <= strtotime((string) $ultimo['vigente_desde'])) {
                throw new DomainException(sprintf(
                    'La vigencia (%s) debe ser posterior a la última vigencia registrada para %s (%s).',
                    $vigenteDesde,
                    $comb['nombre'],
                    $ultimo['vigente_desde']
                ));
            }

            $stmt = $this->db->prepare(
                'INSERT INTO precios_combustible (combustible_id, precio_galon, vigente_desde, usuario_id)
                 VALUES (:combustible_id, :precio_galon, :vigente_desde, :usuario_id)'
            );
            $stmt->execute([
                ':combustible_id' => $combustibleId,
                ':precio_galon'   => $precioNuevo,
                ':vigente_desde'  => $vigenteDesde,
                ':usuario_id'     => $usuarioId,
            ]);
            $nuevoId = (int) $this->db->lastInsertId();

            $this->commit();
            return [
                'id'                     => $nuevoId,
                'precio_anterior'        => $ultimo ? (float) $ultimo['precio_galon'] : null,
                'vigente_desde_anterior' => $ultimo['vigente_desde'] ?? null,
                'precio_nuevo'           => $precioNuevo,
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }
}
