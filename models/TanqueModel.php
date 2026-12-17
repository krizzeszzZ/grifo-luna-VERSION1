<?php
/**
 * Modelo de tanques de almacenamiento con control transaccional de stock.
 */

declare(strict_types=1);

class TanqueModel extends BaseModel
{
    public function listarTodos(?float $umbralAlerta = null): array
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
            $umbralEfectivo = $umbralAlerta !== null ? $umbralAlerta : (float) $r['alerta_minima_pct'];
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

    public function aplicarMovimiento(
        int $tanqueId,
        float $galonesConSigno,
        string $tipo,
        ?string $refTabla,
        ?int $refId,
        ?string $motivo,
        int $usuarioId
    ): array {
        if (!$this->db->inTransaction()) {
            throw new RuntimeException('aplicarMovimiento() requiere una transacción activa.');
        }

        $tiposPermitidos = ['STOCK_INICIAL', 'RECEPCION', 'DESPACHO', 'AJUSTE_CONTOMETRO', 'AJUSTE_VARILLAJE'];
        if (!in_array($tipo, $tiposPermitidos, true)) {
            throw new InvalidArgumentException('Tipo de movimiento de tanque inválido.');
        }

        $galones = round($galonesConSigno, 3);
        if (abs($galones) < 0.001) {
            throw new InvalidArgumentException('La cantidad de galones del movimiento debe ser distinta de cero.');
        }

        $tanque = $this->bloquearPorId($tanqueId);
        $stockAnterior = round((float) $tanque['stock_actual'], 3);
        $capacidad = round((float) $tanque['capacidad_galones'], 3);
        $nuevoStock = round($stockAnterior + $galones, 3);

        if ($nuevoStock < 0) {
            throw new DomainException(sprintf(
                'Stock insuficiente en %s (disponible: %.3f gln, requerido: %.3f gln).',
                $tanque['nombre'],
                $stockAnterior,
                abs($galones)
            ));
        }

        if ($nuevoStock > $capacidad) {
            $libre = round($capacidad - $stockAnterior, 3);
            throw new DomainException(sprintf(
                'La operación (%.3f gln) supera la capacidad libre del %s (%.3f gln libres).',
                $galones,
                $tanque['nombre'],
                $libre
            ));
        }

        $stmtUpd = $this->db->prepare(
            'UPDATE tanques SET stock_actual = :stock, usuario_id = :usuario_id WHERE id = :id'
        );
        $stmtUpd->execute([
            ':stock'      => $nuevoStock,
            ':usuario_id' => $usuarioId,
            ':id'         => $tanqueId,
        ]);

        $stmtMov = $this->db->prepare(
            'INSERT INTO movimientos_tanque
             (tanque_id, tipo, galones, stock_anterior, stock_resultante, referencia_tabla, referencia_id, motivo, usuario_id, fecha_hora)
             VALUES
             (:tanque_id, :tipo, :galones, :stock_ant, :stock_res, :ref_tabla, :ref_id, :motivo, :usuario_id, NOW())'
        );
        $stmtMov->execute([
            ':tanque_id'  => $tanqueId,
            ':tipo'       => $tipo,
            ':galones'    => $galones,
            ':stock_ant'  => $stockAnterior,
            ':stock_res'  => $nuevoStock,
            ':ref_tabla'  => $refTabla,
            ':ref_id'     => $refId,
            ':motivo'     => $motivo,
            ':usuario_id' => $usuarioId,
        ]);

        $tanque['stock_actual'] = $nuevoStock;
        $tanque['movimiento_id'] = (int) $this->db->lastInsertId();
        return $tanque;
    }

    public function asignarReferenciaMovimiento(int $movimientoId, int $refId): void
    {
        $stmt = $this->db->prepare('UPDATE movimientos_tanque SET referencia_id = :ref_id WHERE id = :id');
        $stmt->execute([':ref_id' => $refId, ':id' => $movimientoId]);
    }

    public function descontarStock(
        int $tanqueId,
        float $galones,
        int $usuarioId,
        string $tipo = 'DESPACHO',
        ?string $refTabla = null,
        ?int $refId = null,
        ?string $motivo = null
    ): array {
        if ($galones <= 0) {
            throw new InvalidArgumentException('Los galones a descontar deben ser mayores a cero.');
        }

        return $this->aplicarMovimiento($tanqueId, -round($galones, 3), $tipo, $refTabla, $refId, $motivo, $usuarioId);
    }

    public function aumentarStock(
        int $tanqueId,
        float $galones,
        int $usuarioId,
        string $tipo = 'RECEPCION',
        ?string $refTabla = null,
        ?int $refId = null,
        ?string $motivo = null
    ): array {
        if ($galones <= 0) {
            throw new InvalidArgumentException('La cantidad ingresada debe ser mayor a cero.');
        }

        return $this->aplicarMovimiento($tanqueId, round($galones, 3), $tipo, $refTabla, $refId, $motivo, $usuarioId);
    }

    public function guardar(?int $id, array $datos, int $usuarioId): int
    {
        if ($id) {
            $nuevaCap = round((float) $datos['capacidad_galones'], 3);
            $actual = $this->bloquearPorId($id);
            if ($nuevaCap < (float) $actual['stock_actual']) {
                throw new DomainException(sprintf(
                    'La capacidad (%.3f gln) no puede ser menor al stock actual del tanque (%.3f gln).',
                    $nuevaCap,
                    (float) $actual['stock_actual']
                ));
            }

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
                ':capacidad'      => $nuevaCap,
                ':alerta'         => round((float) $datos['alerta_minima_pct'], 2),
                ':activo'         => (int) $datos['activo'],
                ':usuario_id'     => $usuarioId,
                ':id'             => $id,
            ]);
            return $id;
        }

        $stockInicial = round((float) ($datos['stock_actual'] ?? 0), 3);

        $this->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO tanques (codigo, nombre, combustible_id, capacidad_galones, stock_actual, alerta_minima_pct, activo, usuario_id)
                 VALUES (:codigo, :nombre, :combustible_id, :capacidad, 0.000, :alerta, :activo, :usuario_id)'
            );
            $stmt->execute([
                ':codigo'         => $datos['codigo'],
                ':nombre'         => $datos['nombre'],
                ':combustible_id' => (int) $datos['combustible_id'],
                ':capacidad'      => round((float) $datos['capacidad_galones'], 3),
                ':alerta'         => round((float) ($datos['alerta_minima_pct'] ?? 20), 2),
                ':activo'         => (int) ($datos['activo'] ?? 1),
                ':usuario_id'     => $usuarioId,
            ]);
            $nuevoId = (int) $this->db->lastInsertId();

            if ($stockInicial > 0) {
                $this->aplicarMovimiento(
                    $nuevoId,
                    $stockInicial,
                    'STOCK_INICIAL',
                    'tanques',
                    $nuevoId,
                    'Stock inicial al crear tanque',
                    $usuarioId
                );
            }

            $this->commit();
            return $nuevoId;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function listarKardex(?int $tanqueId = null, ?string $desde = null, ?string $hasta = null, int $limite = 200): array
    {
        $sql = 'SELECT m.*, t.codigo AS tanque_codigo, t.nombre AS tanque_nombre,
                       c.nombre AS combustible_nombre, u.nombre_completo AS usuario_nombre
                FROM movimientos_tanque m
                INNER JOIN tanques t ON t.id = m.tanque_id
                INNER JOIN combustibles c ON c.id = t.combustible_id
                INNER JOIN usuarios u ON u.id = m.usuario_id
                WHERE 1=1';
        $params = [];

        if ($tanqueId) {
            $sql .= ' AND m.tanque_id = :tanque_id';
            $params[':tanque_id'] = $tanqueId;
        }
        if ($desde) {
            $sql .= ' AND DATE(m.fecha_hora) >= :desde';
            $params[':desde'] = $desde;
        }
        if ($hasta) {
            $sql .= ' AND DATE(m.fecha_hora) <= :hasta';
            $params[':hasta'] = $hasta;
        }

        $sql .= ' ORDER BY m.fecha_hora DESC, m.id DESC LIMIT :limite';
        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function verificarConsistencia(?int $tanqueId = null): array
    {
        $sql = 'SELECT t.id, t.codigo, t.nombre, c.nombre AS combustible_nombre,
                       t.stock_actual, COALESCE(SUM(m.galones), 0) AS suma_kardex
                FROM tanques t
                INNER JOIN combustibles c ON c.id = t.combustible_id
                LEFT JOIN movimientos_tanque m ON m.tanque_id = t.id';
        $params = [];
        if ($tanqueId) {
            $sql .= ' WHERE t.id = :tanque_id';
            $params[':tanque_id'] = $tanqueId;
        }
        $sql .= ' GROUP BY t.id, t.codigo, t.nombre, c.nombre, t.stock_actual ORDER BY t.id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $todoConsistente = true;
        foreach ($rows as &$r) {
            $stockActual = round((float) $r['stock_actual'], 3);
            $sumaKardex = round((float) $r['suma_kardex'], 3);
            $dif = round($stockActual - $sumaKardex, 3);
            $consistente = abs($dif) < 0.001;
            if (!$consistente) {
                $todoConsistente = false;
            }
            $r['stock_actual'] = $stockActual;
            $r['suma_kardex'] = $sumaKardex;
            $r['diferencia'] = $dif;
            $r['consistente'] = $consistente;
        }

        return [
            'todo_consistente' => $todoConsistente,
            'tanques'          => $rows,
        ];
    }
}
