<?php
/**
 * Modelo de surtidores y mangueras (contómetros).
 */

declare(strict_types=1);

class SurtidorModel extends BaseModel
{
    public function listarSurtidores(): array
    {
        return $this->db->query(
            'SELECT id, codigo, nombre, isla, activo FROM surtidores ORDER BY id ASC'
        )->fetchAll();
    }

    public function listarMangueras(bool $soloActivas = false): array
    {
        $where = $soloActivas ? 'WHERE m.activo = 1 AND s.activo = 1' : '';
        $sql = "SELECT m.id, m.surtidor_id, s.codigo AS surtidor_codigo, s.nombre AS surtidor_nombre, s.isla,
                       m.tanque_id, t.codigo AS tanque_codigo, t.nombre AS tanque_nombre, t.stock_actual AS tanque_stock,
                       m.combustible_id, c.codigo AS combustible_codigo, c.nombre AS combustible_nombre, c.color_hex,
                       m.numero_manguera, m.codigo, m.contometro_actual, m.activo
                FROM mangueras m
                INNER JOIN surtidores s ON s.id = m.surtidor_id
                INNER JOIN tanques t ON t.id = m.tanque_id
                INNER JOIN combustibles c ON c.id = m.combustible_id
                {$where}
                ORDER BY s.id ASC, m.numero_manguera ASC";
        return $this->db->query($sql)->fetchAll();
    }

    public function bloquearManguera(int $mangueraId): array
    {
        $stmt = $this->db->prepare(
            'SELECT m.id, m.surtidor_id, m.tanque_id, m.combustible_id, m.codigo, m.contometro_actual, m.activo
             FROM mangueras m
             WHERE m.id = :id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $mangueraId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new DomainException('Manguera no encontrada.');
        }
        return $row;
    }

    public function actualizarContometro(int $mangueraId, float $nuevoContometro, int $usuarioId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE mangueras SET contometro_actual = :contometro, usuario_id = :usuario_id WHERE id = :id'
        );
        $stmt->execute([
            ':contometro' => round($nuevoContometro, 3),
            ':usuario_id' => $usuarioId,
            ':id'         => $mangueraId,
        ]);
    }

    public function guardarSurtidor(?int $id, array $datos): int
    {
        if ($id) {
            $stmt = $this->db->prepare(
                'UPDATE surtidores SET codigo = :codigo, nombre = :nombre, isla = :isla, activo = :activo WHERE id = :id'
            );
            $stmt->execute([
                ':codigo' => $datos['codigo'],
                ':nombre' => $datos['nombre'],
                ':isla'   => $datos['isla'],
                ':activo' => (int) $datos['activo'],
                ':id'     => $id,
            ]);
            return $id;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO surtidores (codigo, nombre, isla, activo) VALUES (:codigo, :nombre, :isla, :activo)'
        );
        $stmt->execute([
            ':codigo' => $datos['codigo'],
            ':nombre' => $datos['nombre'],
            ':isla'   => $datos['isla'],
            ':activo' => (int) ($datos['activo'] ?? 1),
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function guardarManguera(?int $id, array $datos, int $usuarioId): int
    {
        if ($id) {
            $stmt = $this->db->prepare(
                'UPDATE mangueras
                 SET surtidor_id = :surtidor_id, tanque_id = :tanque_id, combustible_id = :combustible_id,
                     numero_manguera = :num, codigo = :codigo, activo = :activo, usuario_id = :usuario_id
                 WHERE id = :id'
            );
            $stmt->execute([
                ':surtidor_id'    => (int) $datos['surtidor_id'],
                ':tanque_id'      => (int) $datos['tanque_id'],
                ':combustible_id' => (int) $datos['combustible_id'],
                ':num'            => (int) $datos['numero_manguera'],
                ':codigo'         => $datos['codigo'],
                ':activo'         => (int) $datos['activo'],
                ':usuario_id'     => $usuarioId,
                ':id'             => $id,
            ]);
            return $id;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO mangueras (surtidor_id, tanque_id, combustible_id, numero_manguera, codigo, contometro_actual, activo, usuario_id)
             VALUES (:surtidor_id, :tanque_id, :combustible_id, :num, :codigo, :contometro, :activo, :usuario_id)'
        );
        $stmt->execute([
            ':surtidor_id'    => (int) $datos['surtidor_id'],
            ':tanque_id'      => (int) $datos['tanque_id'],
            ':combustible_id' => (int) $datos['combustible_id'],
            ':num'            => (int) $datos['numero_manguera'],
            ':codigo'         => $datos['codigo'],
            ':contometro'     => round((float) ($datos['contometro_actual'] ?? 0), 3),
            ':activo'         => (int) ($datos['activo'] ?? 1),
            ':usuario_id'     => $usuarioId,
        ]);
        return (int) $this->db->lastInsertId();
    }
}
