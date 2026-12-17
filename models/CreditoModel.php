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
                    (SELECT COALESCE(SUM(v.monto_total), 0) FROM vales v WHERE v.cliente_credito_id = cc.id AND v.estado = 'PENDIENTE') AS monto_pendiente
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
}
