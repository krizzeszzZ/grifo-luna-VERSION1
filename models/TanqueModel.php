<?php
/**
 * Modelo de tanques de almacenamiento con control transaccional de stock.
 */

declare(strict_types=1);

class TanqueModel extends BaseModel
{
    public function listarTodos(float $umbralAlerta = 20.0): array
    {
        $rows = $this->db->query(
            'SELECT t.id, t.codigo, t.nombre, t.combustible_id, c.nombre AS combustible_nombre, c.color_hex,
                    t.capacidad_galones, t.stock_actual, t.alerta_minima_pct, t.activo, t.updated_at
             FROM tanques t
             INNER JOIN combustibles c ON c.id = t.combustible_id
             ORDER BY t.id ASC'
        )->fetchAll();

        foreach ($rows as &$r) {
            $cap = (float) $r['capacidad_galones'];
            $stk = (float) $r['stock_actual'];
            $pct = $cap > 0 ? round(($stk / $cap) * 100, 2) : 0.0;
            $umbralEfectivo = max($umbralAlerta, (float) $r['alerta_minima_pct']);
            $r['porcentaje_stock'] = $pct;
            $r['capacidad_libre'] = round($cap - $stk, 3);
            $r['en_alerta'] = $pct < $umbralEfectivo;
        }
        return $rows;
    }

    public function bloquearPorId(int $tanqueId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, codigo, nombre, combustible_id, capacidad_galones, stock_actual, activo
             FROM tanques
             WHERE id = :id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $tanqueId]);
        $tanque = $stmt->fetch();
        if (!$tanque) {
            throw new DomainException('Tanque no encontrado.');
        }
        return $tanque;
    }

    public function descontarStock(int $tanqueId, float $galones, int $usuarioId): array
    {
        $tanque = $this->bloquearPorId($tanqueId);
        $stockActual = (float) $tanque['stock_actual'];
        if ($galones <= 0) {
            throw new InvalidArgumentException('Los galones a descontar deben ser mayores a cero.');
        }
        if ($stockActual < $galones) {
            throw new DomainException(sprintf(
                'Stock insuficiente en %s (disponible: %.3f gln, requerido: %.3f gln).',
                $tanque['nombre'],
                $stockActual,
                $galones
            ));
        }

        $nuevoStock = round($stockActual - $galones, 3);
        $stmt = $this->db->prepare(
            'UPDATE tanques SET stock_actual = :stock, usuario_id = :usuario_id WHERE id = :id'
        );
        $stmt->execute([
            ':stock'      => $nuevoStock,
            ':usuario_id' => $usuarioId,
            ':id'         => $tanqueId,
        ]);

        $tanque['stock_actual'] = $nuevoStock;
        return $tanque;
    }

    public function aumentarStock(int $tanqueId, float $galones, int $usuarioId): array
    {
        $tanque = $this->bloquearPorId($tanqueId);
        $stockActual = (float) $tanque['stock_actual'];
        $capacidad = (float) $tanque['capacidad_galones'];
        $libre = round($capacidad - $stockActual, 3);

        if ($galones <= 0) {
            throw new InvalidArgumentException('La cantidad ingresada debe ser mayor a cero.');
        }
        if ($galones > $libre) {
            throw new DomainException(sprintf(
                'La descarga (%.3f gln) supera la capacidad libre del %s (%.3f gln libres).',
                $galones,
                $tanque['nombre'],
                $libre
            ));
        }

        $nuevoStock = round($stockActual + $galones, 3);
        $stmt = $this->db->prepare(
            'UPDATE tanques SET stock_actual = :stock, usuario_id = :usuario_id WHERE id = :id'
        );
        $stmt->execute([
            ':stock'      => $nuevoStock,
            ':usuario_id' => $usuarioId,
            ':id'         => $tanqueId,
        ]);

        $tanque['stock_actual'] = $nuevoStock;
        return $tanque;
    }

    public function guardar(?int $id, array $datos, int $usuarioId): int
    {
        if ($id) {
            $stmt = $this->db->prepare(
                'UPDATE tanques
                 SET codigo = :codigo, nombre = :nombre, combustible_id = :combustible_id,
                     capacidad_galones = :capacidad, alerta_minima_pct = :alerta, activo = :activo,
                     usuario_id = :usuario_id
                 WHERE id = :id'
            );
            $stmt->execute([
                ':codigo'         => $datos['codigo'],
                ':nombre'         => $datos['nombre'],
                ':combustible_id' => (int) $datos['combustible_id'],
                ':capacidad'      => round((float) $datos['capacidad_galones'], 3),
                ':alerta'         => round((float) $datos['alerta_minima_pct'], 2),
                ':activo'         => (int) $datos['activo'],
                ':usuario_id'     => $usuarioId,
                ':id'             => $id,
            ]);
            return $id;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO tanques (codigo, nombre, combustible_id, capacidad_galones, stock_actual, alerta_minima_pct, activo, usuario_id)
             VALUES (:codigo, :nombre, :combustible_id, :capacidad, :stock_actual, :alerta, :activo, :usuario_id)'
        );
        $stmt->execute([
            ':codigo'         => $datos['codigo'],
            ':nombre'         => $datos['nombre'],
            ':combustible_id' => (int) $datos['combustible_id'],
            ':capacidad'      => round((float) $datos['capacidad_galones'], 3),
            ':stock_actual'   => round((float) ($datos['stock_actual'] ?? 0), 3),
            ':alerta'         => round((float) ($datos['alerta_minima_pct'] ?? 20), 2),
            ':activo'         => (int) ($datos['activo'] ?? 1),
            ':usuario_id'     => $usuarioId,
        ]);
        return (int) $this->db->lastInsertId();
    }
}
