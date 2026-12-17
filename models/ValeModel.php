<?php
/**
 * Modelo de vales de crédito y facturación quincenal acumulada.
 */

declare(strict_types=1);

class ValeModel extends BaseModel
{
    public function listar(?int $clienteCreditoId = null, ?string $estado = null): array
    {
        $sql = 'SELECT v.*, c.razon_social_nombre, c.numero_documento AS ruc,
                       pa.placa, t.codigo AS turno_codigo,
                       cp.serie AS comp_serie, cp.numero AS comp_numero
                FROM vales v
                INNER JOIN clientes_credito cc ON cc.id = v.cliente_credito_id
                INNER JOIN clientes c ON c.id = cc.cliente_id
                INNER JOIN placas_autorizadas pa ON pa.id = v.placa_autorizada_id
                INNER JOIN turnos t ON t.id = v.turno_id
                LEFT JOIN comprobantes cp ON cp.id = v.comprobante_id
                WHERE 1=1';
        $params = [];

        if ($clienteCreditoId) {
            $sql .= ' AND v.cliente_credito_id = :cc_id';
            $params[':cc_id'] = $clienteCreditoId;
        }
        if ($estado) {
            $sql .= ' AND v.estado = :estado';
            $params[':estado'] = $estado;
        }

        $sql .= ' ORDER BY v.id DESC LIMIT 120';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Emite una sola factura por todos los vales pendientes de un cliente en la quincena.
     * No libera saldo_actual; la deuda permanece vigente hasta registrar los pagos de la factura.
     */
    public function facturarQuincena(int $clienteCreditoId, ?string $periodoQuincena, int $usuarioId): array
    {
        $this->beginTransaction();
        try {
            $stmtCc = $this->db->prepare(
                'SELECT cc.*, c.id AS cliente_id, c.razon_social_nombre
                 FROM clientes_credito cc
                 INNER JOIN clientes c ON c.id = cc.cliente_id
                 WHERE cc.id = :id FOR UPDATE'
            );
            $stmtCc->execute([':id' => $clienteCreditoId]);
            $cc = $stmtCc->fetch();
            if (!$cc) {
                throw new DomainException('Cliente de crédito no encontrado.');
            }

            $sqlVales = "SELECT v.*, pa.placa
                         FROM vales v
                         INNER JOIN placas_autorizadas pa ON pa.id = v.placa_autorizada_id
                         WHERE v.cliente_credito_id = :cc_id AND v.estado = 'PENDIENTE'";
            $params = [':cc_id' => $clienteCreditoId];
            if ($periodoQuincena !== null && $periodoQuincena !== '') {
                $sqlVales .= ' AND v.periodo_quincena = :periodo';
                $params[':periodo'] = $periodoQuincena;
            }
            $sqlVales .= ' FOR UPDATE';

            $stmtVales = $this->db->prepare($sqlVales);
            $stmtVales->execute($params);
            $vales = $stmtVales->fetchAll();

            if (empty($vales)) {
                throw new DomainException('No hay vales pendientes por facturar para el cliente y período seleccionados.');
            }

            $montoTotal = 0.0;
            $galonesTotal = 0.0;
            $placaReferencia = $vales[0]['placa'];
            $valeIds = [];

            foreach ($vales as $v) {
                $montoTotal += (float) $v['monto_total'];
                $galonesTotal += (float) $v['galones_total'];
                $valeIds[] = (int) $v['id'];
            }
            $montoTotal = round($montoTotal, 2);
            $galonesTotal = round($galonesTotal, 3);

            $afectacion = (new ParametroModel())->obtenerAfectacionPorDefecto();
            $desglose = SunatHelper::desglosarDesdeTotal(
                $montoTotal,
                (float) $afectacion['porcentaje_igv'],
                (bool) $afectacion['es_gravado']
            );

            $diasCredito = max(1, (int) $cc['dias_credito']);
            $fechaVencimiento = date('Y-m-d', strtotime("+{$diasCredito} days"));

            $comp = (new ComprobanteModel())->generarEnTransaccion(
                'FACTURA',
                (int) $cc['cliente_id'],
                $placaReferencia,
                $afectacion,
                $desglose,
                'VALES_QUINCENA',
                $usuarioId,
                $fechaVencimiento,
                'PENDIENTE'
            );

            $placeholders = implode(',', array_fill(0, count($valeIds), '?'));
            $stmtUpdVales = $this->db->prepare(
                "UPDATE vales SET estado = 'FACTURADO', comprobante_id = ?, usuario_id = ? WHERE id IN ({$placeholders})"
            );
            $stmtUpdVales->execute(array_merge([$comp['id'], $usuarioId], $valeIds));

            (new AuditoriaModel())->registrar($usuarioId, 'FACTURAR_VALES_QUINCENA', 'comprobantes', $comp['id'], [
                'cliente_credito_id' => $clienteCreditoId,
                'cantidad_vales'     => count($valeIds),
                'galones_total'      => $galonesTotal,
                'monto_total'        => $montoTotal,
                'fecha_vencimiento'  => $fechaVencimiento,
                'comprobante'        => $comp['numero_completo'],
            ]);

            $this->commit();
            return [
                'comprobante'       => $comp,
                'cantidad_vales'    => count($valeIds),
                'galones_total'     => $galonesTotal,
                'monto_total'       => $montoTotal,
                'fecha_vencimiento' => $fechaVencimiento,
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }
}
