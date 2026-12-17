<?php
/**
 * Modelo de clientes de crédito corporativo y placas autorizadas.
 */

declare(strict_types=1);

class CreditoModel extends BaseModel
{
    public function listarClientesCredito(): array
    {
        $clientes = $this->db->query(
            "SELECT cc.id, cc.cliente_id, c.numero_documento AS ruc, c.razon_social_nombre, c.direccion,
                    cc.limite_credito, cc.saldo_actual, cc.dias_credito, cc.activo,
                    (cc.limite_credito - cc.saldo_actual) AS saldo_disponible,
                    (SELECT COUNT(*) FROM vales v WHERE v.cliente_credito_id = cc.id AND v.estado = 'PENDIENTE') AS vales_pendientes,
                    (SELECT COALESCE(SUM(v.monto_total), 0) FROM vales v WHERE v.cliente_credito_id = cc.id AND v.estado = 'PENDIENTE') AS monto_pendiente,
                    (SELECT COUNT(*) FROM comprobantes cp
                     WHERE cp.cliente_id = cc.cliente_id AND cp.origen = 'VALES_QUINCENA'
                       AND cp.estado = 'EMITIDO' AND cp.estado_pago IN ('PENDIENTE', 'PARCIAL')) AS facturas_pendientes,
                    (SELECT COUNT(*) FROM comprobantes cp
                     WHERE cp.cliente_id = cc.cliente_id AND cp.origen = 'VALES_QUINCENA'
                       AND cp.estado = 'EMITIDO' AND cp.estado_pago IN ('PENDIENTE', 'PARCIAL')
                       AND cp.fecha_vencimiento IS NOT NULL AND cp.fecha_vencimiento < CURDATE()) AS facturas_vencidas
             FROM clientes_credito cc
             INNER JOIN clientes c ON c.id = cc.cliente_id
             ORDER BY c.razon_social_nombre ASC"
        )->fetchAll();

        $placas = $this->db->query(
            'SELECT id, cliente_credito_id, placa, vehiculo_descripcion, conductor_habitual, activo
             FROM placas_autorizadas
             ORDER BY placa ASC'
        )->fetchAll();

        $placasPorCliente = [];
        foreach ($placas as $p) {
            $placasPorCliente[(int) $p['cliente_credito_id']][] = $p;
        }

        foreach ($clientes as &$cc) {
            $cc['placas'] = $placasPorCliente[(int) $cc['id']] ?? [];
        }

        return $clientes;
    }

    public function guardarClienteCredito(?int $id, int $clienteId, float $limiteCredito, int $diasCredito, int $activo, int $usuarioId): int
    {
        $cliente = (new ClienteModel())->obtenerPorId($clienteId);
        if (!$cliente || $cliente['tipo_doc_codigo'] !== '6' || !Validator::validarRuc($cliente['numero_documento'])) {
            throw new InvalidArgumentException('Solo se puede habilitar crédito a clientes con RUC válido de 11 dígitos.');
        }

        if ($id) {
            $stmt = $this->db->prepare(
                'UPDATE clientes_credito
                 SET limite_credito = :limite, dias_credito = :dias, activo = :activo, usuario_id = :usuario_id
                 WHERE id = :id'
            );
            $stmt->execute([
                ':limite'     => round($limiteCredito, 2),
                ':dias'       => $diasCredito,
                ':activo'     => $activo,
                ':usuario_id' => $usuarioId,
                ':id'         => $id,
            ]);
            return $id;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO clientes_credito (cliente_id, limite_credito, saldo_actual, dias_credito, activo, usuario_id)
             VALUES (:cliente_id, :limite, 0.00, :dias, :activo, :usuario_id)'
        );
        $stmt->execute([
            ':cliente_id' => $clienteId,
            ':limite'     => round($limiteCredito, 2),
            ':dias'       => $diasCredito,
            ':activo'     => $activo,
            ':usuario_id' => $usuarioId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function agregarPlaca(int $clienteCreditoId, string $placa, string $vehiculo, string $conductor, int $usuarioId): int
    {
        $placaNorm = Validator::normalizarPlaca($placa);
        if (!Validator::validarPlaca($placaNorm)) {
            throw new InvalidArgumentException('Formato de placa inválido (ej. W4K-812).');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO placas_autorizadas (cliente_credito_id, placa, vehiculo_descripcion, conductor_habitual, activo, usuario_id)
             VALUES (:cc_id, :placa, :vehiculo, :conductor, 1, :usuario_id)'
        );
        $stmt->execute([
            ':cc_id'      => $clienteCreditoId,
            ':placa'      => $placaNorm,
            ':vehiculo'   => $vehiculo,
            ':conductor'  => $conductor,
            ':usuario_id' => $usuarioId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function cambiarEstadoPlaca(int $placaId, int $activo, int $usuarioId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE placas_autorizadas SET activo = :activo, usuario_id = :usuario_id WHERE id = :id'
        );
        $stmt->execute([
            ':activo'     => $activo ? 1 : 0,
            ':usuario_id' => $usuarioId,
            ':id'         => $placaId,
        ]);
    }

    /**
     * Valida si una placa está autorizada para crédito y devuelve su cliente y saldo disponible.
     */
    public function buscarAutorizacionPorPlaca(string $placa, ?int $clienteCreditoId = null): ?array
    {
        $placaNorm = Validator::normalizarPlaca($placa);
        $sql = 'SELECT pa.id AS placa_autorizada_id, pa.placa, pa.vehiculo_descripcion, pa.conductor_habitual,
                       cc.id AS cliente_credito_id, cc.cliente_id, cc.limite_credito, cc.saldo_actual,
                       (cc.limite_credito - cc.saldo_actual) AS saldo_disponible,
                       c.numero_documento AS ruc, c.razon_social_nombre
                FROM placas_autorizadas pa
                INNER JOIN clientes_credito cc ON cc.id = pa.cliente_credito_id
                INNER JOIN clientes c ON c.id = cc.cliente_id
                WHERE pa.placa = :placa AND pa.activo = 1 AND cc.activo = 1';
        $params = [':placa' => $placaNorm];

        if ($clienteCreditoId !== null) {
            $sql .= ' AND cc.id = :cc_id';
            $params[':cc_id'] = $clienteCreditoId;
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listarFacturasPendientes(?int $clienteCreditoId = null): array
    {
        $sql = "SELECT cp.id, cp.serie, cp.numero, cp.cliente_id, cc.id AS cliente_credito_id,
                       c.numero_documento AS ruc, c.razon_social_nombre,
                       cp.total, cp.fecha_emision, cp.fecha_vencimiento, cp.estado_pago,
                       COALESCE(SUM(pc.monto), 0) AS monto_pagado,
                       ROUND(cp.total - COALESCE(SUM(pc.monto), 0), 2) AS saldo_pendiente,
                       CASE
                           WHEN cp.fecha_vencimiento IS NOT NULL AND cp.fecha_vencimiento < CURDATE() THEN 1
                           ELSE 0
                       END AS vencida
                FROM comprobantes cp
                INNER JOIN clientes c ON c.id = cp.cliente_id
                INNER JOIN clientes_credito cc ON cc.cliente_id = cp.cliente_id
                LEFT JOIN pagos_credito pc ON pc.comprobante_id = cp.id
                WHERE cp.origen = 'VALES_QUINCENA'
                  AND cp.estado = 'EMITIDO'
                  AND cp.estado_pago IN ('PENDIENTE', 'PARCIAL')";
        $params = [];
        if ($clienteCreditoId !== null) {
            $sql .= ' AND cc.id = :cc_id';
            $params[':cc_id'] = $clienteCreditoId;
        }
        $sql .= ' GROUP BY cp.id, cp.serie, cp.numero, cp.cliente_id, cc.id, c.numero_documento,
                           c.razon_social_nombre, cp.total, cp.fecha_emision, cp.fecha_vencimiento, cp.estado_pago
                  ORDER BY cp.fecha_vencimiento ASC, cp.id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listarPagos(?int $clienteCreditoId = null, int $limite = 100): array
    {
        $sql = 'SELECT pc.*, cp.serie, cp.numero, cp.total AS factura_total, cp.estado_pago,
                       c.numero_documento AS ruc, c.razon_social_nombre, u.nombre_completo AS usuario_nombre
                FROM pagos_credito pc
                INNER JOIN comprobantes cp ON cp.id = pc.comprobante_id
                INNER JOIN clientes_credito cc ON cc.id = pc.cliente_credito_id
                INNER JOIN clientes c ON c.id = cc.cliente_id
                INNER JOIN usuarios u ON u.id = pc.usuario_id
                WHERE 1=1';
        $params = [];
        if ($clienteCreditoId !== null) {
            $sql .= ' AND pc.cliente_credito_id = :cc_id';
            $params[':cc_id'] = $clienteCreditoId;
        }
        $sql .= ' ORDER BY pc.fecha_pago DESC, pc.id DESC LIMIT :limite';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function registrarPago(
        int $comprobanteId,
        float $monto,
        string $medioPago,
        ?string $numeroOperacion,
        int $usuarioId
    ): array {
        $monto = round($monto, 2);
        if ($monto <= 0) {
            throw new InvalidArgumentException('El monto del pago debe ser mayor a cero.');
        }
        if (!in_array($medioPago, ['EFECTIVO', 'TRANSFERENCIA', 'DEPOSITO', 'YAPE_PLIN'], true)) {
            throw new InvalidArgumentException('Medio de pago inválido para abono de crédito.');
        }
        $numOp = $numeroOperacion !== null ? Validator::limpiarTexto($numeroOperacion, 40) : null;
        if ($numOp === '') {
            $numOp = null;
        }

        $this->beginTransaction();
        try {
            $stmtComp = $this->db->prepare(
                'SELECT id, serie, numero, cliente_id, total, origen, estado, estado_pago
                 FROM comprobantes
                 WHERE id = :id
                 FOR UPDATE'
            );
            $stmtComp->execute([':id' => $comprobanteId]);
            $comp = $stmtComp->fetch();
            if (!$comp) {
                throw new DomainException('Factura de crédito no encontrada.');
            }
            if ($comp['origen'] !== 'VALES_QUINCENA') {
                throw new DomainException('Solo se pueden registrar pagos sobre facturas quincenales de crédito.');
            }
            if ($comp['estado'] !== 'EMITIDO') {
                throw new DomainException('No se puede registrar un pago sobre una factura anulada.');
            }
            if ($comp['estado_pago'] === 'PAGADO') {
                throw new DomainException('Esta factura ya se encuentra pagada en su totalidad.');
            }

            $stmtCc = $this->db->prepare(
                'SELECT id, saldo_actual FROM clientes_credito WHERE cliente_id = :cli_id LIMIT 1 FOR UPDATE'
            );
            $stmtCc->execute([':cli_id' => (int) $comp['cliente_id']]);
            $cc = $stmtCc->fetch();
            if (!$cc) {
                throw new DomainException('El cliente de la factura no posee una línea de crédito asociada.');
            }

            $stmtSum = $this->db->prepare(
                'SELECT COALESCE(SUM(monto), 0) FROM pagos_credito WHERE comprobante_id = :comp_id'
            );
            $stmtSum->execute([':comp_id' => $comprobanteId]);
            $pagadoPrevio = round((float) $stmtSum->fetchColumn(), 2);

            $totalFactura = round((float) $comp['total'], 2);
            $saldoPendienteFactura = round($totalFactura - $pagadoPrevio, 2);
            if ($monto > $saldoPendienteFactura) {
                throw new InvalidArgumentException(sprintf(
                    'El monto (S/ %.2f) supera el saldo pendiente de la factura (S/ %.2f).',
                    $monto,
                    $saldoPendienteFactura
                ));
            }

            $stmtIns = $this->db->prepare(
                'INSERT INTO pagos_credito
                 (cliente_credito_id, comprobante_id, monto, medio_pago, numero_operacion, fecha_pago, usuario_id)
                 VALUES
                 (:cc_id, :comp_id, :monto, :medio_pago, :num_op, NOW(), :usuario_id)'
            );
            $stmtIns->execute([
                ':cc_id'      => (int) $cc['id'],
                ':comp_id'    => $comprobanteId,
                ':monto'      => $monto,
                ':medio_pago' => $medioPago,
                ':num_op'     => $numOp,
                ':usuario_id' => $usuarioId,
            ]);
            $pagoId = (int) $this->db->lastInsertId();

            $nuevoPagado = round($pagadoPrevio + $monto, 2);
            $nuevoEstadoPago = ($nuevoPagado >= $totalFactura) ? 'PAGADO' : 'PARCIAL';
            $this->db->prepare('UPDATE comprobantes SET estado_pago = :ep, usuario_id = :u WHERE id = :id')
                ->execute([':ep' => $nuevoEstadoPago, ':u' => $usuarioId, ':id' => $comprobanteId]);

            $nuevoSaldoCliente = max(0.0, round((float) $cc['saldo_actual'] - $monto, 2));
            $this->db->prepare('UPDATE clientes_credito SET saldo_actual = :saldo, usuario_id = :u WHERE id = :id')
                ->execute([':saldo' => $nuevoSaldoCliente, ':u' => $usuarioId, ':id' => (int) $cc['id']]);

            $numComp = Format::numeroComprobante($comp['serie'], (int) $comp['numero']);
            (new AuditoriaModel())->registrar($usuarioId, 'PAGO_CREDITO', 'pagos_credito', $pagoId, [
                'cliente_credito_id' => (int) $cc['id'],
                'comprobante_id'     => $comprobanteId,
                'comprobante'        => $numComp,
                'monto'              => $monto,
                'medio_pago'         => $medioPago,
                'numero_operacion'   => $numOp,
                'estado_pago'        => $nuevoEstadoPago,
                'saldo_restante'     => round($totalFactura - $nuevoPagado, 2),
            ]);

            $this->commit();
            return [
                'pago_id'         => $pagoId,
                'comprobante'     => $numComp,
                'estado_pago'     => $nuevoEstadoPago,
                'saldo_pendiente' => round($totalFactura - $nuevoPagado, 2),
                'saldo_cliente'   => $nuevoSaldoCliente,
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }
}
