<?php
/**
 * Modelo de comprobantes electrónicos simulados (SUNAT): series correlativas
 * con bloqueo transaccional y anulación mediante Nota de Crédito.
 */

declare(strict_types=1);

class ComprobanteModel extends BaseModel
{
    public function listarSeries(): array
    {
        return $this->db->query(
            'SELECT id, tipo_comprobante, serie, correlativo_actual, tipo_doc_afectado, activo, updated_at
             FROM series_comprobante
             ORDER BY id ASC'
        )->fetchAll();
    }

    public function guardarSerie(?int $id, string $tipo, string $serie, int $correlativo, ?string $afectado, int $activo): int
    {
        $serie = strtoupper(trim($serie));
        if (!preg_match('/^[BF][A-Z0-9]{3}$/', $serie)) {
            throw new InvalidArgumentException('La serie debe tener 4 caracteres iniciando con B o F (ej. B001, F001, BC01, FC01).');
        }

        if ($id) {
            $stmt = $this->db->prepare(
                'UPDATE series_comprobante SET activo = :activo WHERE id = :id'
            );
            $stmt->execute([':activo' => $activo ? 1 : 0, ':id' => $id]);
            return $id;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO series_comprobante (tipo_comprobante, serie, correlativo_actual, tipo_doc_afectado, activo)
             VALUES (:tipo, :serie, :corr, :afectado, :activo)'
        );
        $stmt->execute([
            ':tipo'     => $tipo,
            ':serie'    => $serie,
            ':corr'     => max(0, $correlativo),
            ':afectado' => $afectado,
            ':activo'   => $activo ? 1 : 0,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Genera un comprobante BOLETA o FACTURA dentro de la transacción activa,
     * reservando correlativo con SELECT ... FOR UPDATE para evitar saltos o duplicados.
     */
    public function generarEnTransaccion(
        string $tipoComprobante,
        int $clienteId,
        ?string $placaVehiculo,
        array $afectacion,
        array $desglose,
        string $origen,
        int $usuarioId,
        ?string $fechaVencimiento = null,
        string $estadoPago = 'NO_APLICA'
    ): array {
        if (!in_array($tipoComprobante, ['BOLETA', 'FACTURA'], true)) {
            throw new InvalidArgumentException('Tipo de comprobante inválido.');
        }

        $cliente = (new ClienteModel())->obtenerPorId($clienteId);
        if (!$cliente) {
            throw new DomainException('Cliente no encontrado.');
        }

        $placaNorm = $placaVehiculo !== null && trim($placaVehiculo) !== ''
            ? Validator::normalizarPlaca($placaVehiculo)
            : null;

        if ($tipoComprobante === 'BOLETA') {
            if ($cliente['tipo_doc_codigo'] === '6') {
                throw new InvalidArgumentException('Para clientes con RUC corresponde emitir FACTURA (serie F001)');
            }
            if (!in_array($cliente['tipo_doc_codigo'], ['1', '4', '7'], true)) {
                throw new InvalidArgumentException('Para emitir BOLETA el cliente debe contar con DNI, Carné de Extranjería o Pasaporte.');
            }

            $paramMonto = (new ParametroModel())->obtenerValor('monto_boleta_identificacion');
            if ($paramMonto === '' || !is_numeric($paramMonto)) {
                throw new DomainException('No se encuentra configurado el parámetro monto_boleta_identificacion en el sistema.');
            }
            $montoIdent = (float) $paramMonto;
            $esClienteGenerico = ((int) $cliente['id'] === 1 || trim((string) $cliente['numero_documento']) === '00000000');
            if ($montoIdent > 0 && round((float) ($desglose['total'] ?? 0), 2) >= $montoIdent && $esClienteGenerico) {
                throw new DomainException(sprintf(
                    'Las boletas de S/ %.2f o más exigen identificar al cliente (no se permite CLIENTES VARIOS).',
                    $montoIdent
                ));
            }
        } elseif ($tipoComprobante === 'FACTURA') {
            if ($cliente['tipo_doc_codigo'] !== '6' || !Validator::validarRuc($cliente['numero_documento'])) {
                throw new InvalidArgumentException('Para emitir FACTURA el cliente debe tener RUC válido de 11 dígitos.');
            }
            if ($placaNorm === null || !Validator::validarPlaca($placaNorm)) {
                throw new InvalidArgumentException('La FACTURA exige registrar una placa de vehículo válida (ej. W4K-812).');
            }
        }

        // Bloqueo de serie activa para correlativo sin saltos ni colisiones
        $stmtSerie = $this->db->prepare(
            "SELECT id, serie, correlativo_actual
             FROM series_comprobante
             WHERE tipo_comprobante = :tipo AND activo = 1
             ORDER BY id ASC
             LIMIT 1
             FOR UPDATE"
        );
        $stmtSerie->execute([':tipo' => $tipoComprobante]);
        $serieRow = $stmtSerie->fetch();
        if (!$serieRow) {
            throw new DomainException("No existe una serie activa configurada para {$tipoComprobante}.");
        }

        $nuevoNumero = (int) $serieRow['correlativo_actual'] + 1;
        $stmtUpdSerie = $this->db->prepare(
            'UPDATE series_comprobante SET correlativo_actual = :num WHERE id = :id'
        );
        $stmtUpdSerie->execute([
            ':num' => $nuevoNumero,
            ':id'  => (int) $serieRow['id'],
        ]);

        $stmtIns = $this->db->prepare(
            'INSERT INTO comprobantes
             (serie_id, tipo_comprobante, serie, numero, cliente_id, placa_vehiculo,
              tipo_afectacion_id, tasa_igv, op_gravadas, op_exoneradas, igv, total,
              origen, estado, fecha_emision, fecha_vencimiento, estado_pago, usuario_id)
             VALUES
             (:serie_id, :tipo, :serie, :numero, :cliente_id, :placa,
              :afect_id, :tasa, :op_grav, :op_exo, :igv, :total,
              :origen, "EMITIDO", NOW(), :fecha_venc, :estado_pago, :usuario_id)'
        );
        $stmtIns->execute([
            ':serie_id'    => (int) $serieRow['id'],
            ':tipo'        => $tipoComprobante,
            ':serie'       => $serieRow['serie'],
            ':numero'      => $nuevoNumero,
            ':cliente_id'  => $clienteId,
            ':placa'       => $placaNorm,
            ':afect_id'    => (int) $afectacion['id'],
            ':tasa'        => (float) $afectacion['porcentaje_igv'],
            ':op_grav'     => $desglose['op_gravadas'],
            ':op_exo'      => $desglose['op_exoneradas'],
            ':igv'         => $desglose['igv'],
            ':total'       => $desglose['total'],
            ':origen'      => $origen,
            ':fecha_venc'  => $fechaVencimiento,
            ':estado_pago' => $estadoPago,
            ':usuario_id'  => $usuarioId,
        ]);

        $compId = (int) $this->db->lastInsertId();
        return [
            'id'              => $compId,
            'tipo_comprobante'=> $tipoComprobante,
            'serie'           => $serieRow['serie'],
            'numero'          => $nuevoNumero,
            'numero_completo' => Format::numeroComprobante($serieRow['serie'], $nuevoNumero),
        ];
    }

    public function listar(array $filtros = []): array
    {
        $sql = 'SELECT cp.*, c.numero_documento, c.razon_social_nombre, td.abreviatura AS tipo_doc_abrev,
                       ta.nombre AS afectacion_nombre, u.nombre_completo AS usuario_nombre,
                       nc.serie AS nc_serie, nc.numero AS nc_numero, nc.motivo_descripcion AS nc_motivo
                FROM comprobantes cp
                INNER JOIN clientes c ON c.id = cp.cliente_id
                INNER JOIN tipos_documento td ON td.id = c.tipo_documento_id
                INNER JOIN tipos_afectacion_igv ta ON ta.id = cp.tipo_afectacion_id
                INNER JOIN usuarios u ON u.id = cp.usuario_id
                LEFT JOIN notas_credito nc ON nc.comprobante_afectado_id = cp.id
                WHERE 1=1';
        $params = [];

        if (!empty($filtros['tipo'])) {
            $sql .= ' AND cp.tipo_comprobante = :tipo';
            $params[':tipo'] = $filtros['tipo'];
        }
        if (!empty($filtros['estado'])) {
            $sql .= ' AND cp.estado = :estado';
            $params[':estado'] = $filtros['estado'];
        }
        if (!empty($filtros['desde'])) {
            $sql .= ' AND DATE(cp.fecha_emision) >= :desde';
            $params[':desde'] = $filtros['desde'];
        }
        if (!empty($filtros['hasta'])) {
            $sql .= ' AND DATE(cp.fecha_emision) <= :hasta';
            $params[':hasta'] = $filtros['hasta'];
        }

        $sql .= ' ORDER BY cp.id DESC LIMIT 120';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function obtenerDetalle(int $id): array
    {
        $stmt = $this->db->prepare(
            'SELECT cp.*, c.numero_documento, c.razon_social_nombre, c.direccion AS cliente_direccion,
                    td.abreviatura AS tipo_doc_abrev, ta.nombre AS afectacion_nombre,
                    u.nombre_completo AS usuario_nombre,
                    nc.serie AS nc_serie, nc.numero AS nc_numero, nc.motivo_descripcion AS nc_motivo, nc.fecha_emision AS nc_fecha
             FROM comprobantes cp
             INNER JOIN clientes c ON c.id = cp.cliente_id
             INNER JOIN tipos_documento td ON td.id = c.tipo_documento_id
             INNER JOIN tipos_afectacion_igv ta ON ta.id = cp.tipo_afectacion_id
             INNER JOIN usuarios u ON u.id = cp.usuario_id
             LEFT JOIN notas_credito nc ON nc.comprobante_afectado_id = cp.id
             WHERE cp.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $comp = $stmt->fetch();
        if (!$comp) {
            throw new DomainException('Comprobante no encontrado.');
        }

        $items = [];
        if ($comp['origen'] === 'DESPACHO') {
            $st = $this->db->prepare(
                'SELECT d.galones AS cantidad, cb.nombre AS descripcion, d.precio_unitario, d.total AS subtotal, d.placa
                 FROM despachos d
                 INNER JOIN combustibles cb ON cb.id = d.combustible_id
                 WHERE d.comprobante_id = :id'
            );
            $st->execute([':id' => $id]);
            $items = $st->fetchAll();
        } elseif ($comp['origen'] === 'TIENDA') {
            $st = $this->db->prepare(
                'SELECT dt.cantidad, pt.nombre AS descripcion, dt.precio_unitario, dt.subtotal
                 FROM ventas_tienda vt
                 INNER JOIN detalle_ventas_tienda dt ON dt.venta_tienda_id = vt.id
                 INNER JOIN productos_tienda pt ON pt.id = dt.producto_id
                 WHERE vt.comprobante_id = :id'
            );
            $st->execute([':id' => $id]);
            $items = $st->fetchAll();
        } elseif ($comp['origen'] === 'VALES_QUINCENA') {
            $st = $this->db->prepare(
                'SELECT v.galones_total AS cantidad,
                        CONCAT("Vale ", v.numero_vale, " (", pa.placa, " - ", v.conductor, ")") AS descripcion,
                        ROUND(v.monto_total / v.galones_total, 3) AS precio_unitario,
                        v.monto_total AS subtotal
                 FROM vales v
                 INNER JOIN placas_autorizadas pa ON pa.id = v.placa_autorizada_id
                 WHERE v.comprobante_id = :id'
            );
            $st->execute([':id' => $id]);
            $items = $st->fetchAll();
        }

        $paramModel = new ParametroModel();
        $empresa = [
            'nombre'    => $paramModel->obtenerValor('nombre_empresa', 'GRIFO LUNA S.A.C.'),
            'ruc'       => $paramModel->obtenerValor('ruc_empresa', '20601234565'),
            'direccion' => $paramModel->obtenerValor('direccion_empresa', 'Av. Jacintillo Km 2.5'),
        ];

        return [
            'comprobante' => $comp,
            'items'       => $items,
            'empresa'     => $empresa,
        ];
    }

    /**
     * Anula un comprobante emitido creando su Nota de Crédito correlativa (nunca elimina el registro).
     * Decisión de diseño: los galones de un despacho anulado NO vuelven al tanque ni generan movimiento
     * de reposición en movimientos_tanque, porque el combustible ya salió físicamente por la manguera.
     */
    public function anularConNotaCredito(int $comprobanteId, string $motivoCodigo, string $motivoDescripcion, int $usuarioId): array
    {
        $this->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT * FROM comprobantes WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $comprobanteId]);
            $comp = $stmt->fetch();
            if (!$comp) {
                throw new DomainException('Comprobante no encontrado.');
            }
            if ($comp['estado'] === 'ANULADO') {
                throw new DomainException('El comprobante ya fue anulado mediante nota de crédito.');
            }
            if ($comp['origen'] === 'VALES_QUINCENA') {
                $stmtPagos = $this->db->prepare('SELECT COUNT(*) FROM pagos_credito WHERE comprobante_id = :comp_id');
                $stmtPagos->execute([':comp_id' => $comprobanteId]);
                if ((int) $stmtPagos->fetchColumn() > 0) {
                    throw new DomainException('No se puede anular una factura quincenal que ya tiene pagos registrados.');
                }
            }

            $stmtSerie = $this->db->prepare(
                "SELECT id, serie, correlativo_actual
                 FROM series_comprobante
                 WHERE tipo_comprobante = 'NOTA_CREDITO' AND tipo_doc_afectado = :afectado AND activo = 1
                 ORDER BY id ASC
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmtSerie->execute([':afectado' => $comp['tipo_comprobante']]);
            $serieNc = $stmtSerie->fetch();
            if (!$serieNc) {
                throw new DomainException('No existe serie de Nota de Crédito activa para este tipo de comprobante.');
            }

            $nuevoNum = (int) $serieNc['correlativo_actual'] + 1;
            $this->db->prepare('UPDATE series_comprobante SET correlativo_actual = :n WHERE id = :id')
                ->execute([':n' => $nuevoNum, ':id' => (int) $serieNc['id']]);

            $stmtNc = $this->db->prepare(
                'INSERT INTO notas_credito
                 (comprobante_afectado_id, serie_id, serie, numero, motivo_codigo, motivo_descripcion,
                  op_gravadas, op_exoneradas, igv, total, fecha_emision, usuario_id)
                 VALUES
                 (:comp_id, :serie_id, :serie, :numero, :mot_cod, :mot_desc,
                  :op_grav, :op_exo, :igv, :total, NOW(), :usuario_id)'
            );
            $stmtNc->execute([
                ':comp_id'    => $comprobanteId,
                ':serie_id'   => (int) $serieNc['id'],
                ':serie'      => $serieNc['serie'],
                ':numero'     => $nuevoNum,
                ':mot_cod'    => $motivoCodigo,
                ':mot_desc'   => $motivoDescripcion,
                ':op_grav'    => $comp['op_gravadas'],
                ':op_exo'     => $comp['op_exoneradas'],
                ':igv'        => $comp['igv'],
                ':total'      => $comp['total'],
                ':usuario_id' => $usuarioId,
            ]);

            $ncId = (int) $this->db->lastInsertId();
            $this->db->prepare("UPDATE comprobantes SET estado = 'ANULADO', usuario_id = :u WHERE id = :id")
                ->execute([':u' => $usuarioId, ':id' => $comprobanteId]);

            // Si era factura quincenal de vales, devolver vales a PENDIENTE y restaurar saldo si corresponde
            if ($comp['origen'] === 'VALES_QUINCENA') {
                $this->db->prepare(
                    "UPDATE vales SET estado = 'PENDIENTE', comprobante_id = NULL, usuario_id = :u WHERE comprobante_id = :comp_id"
                )->execute([':u' => $usuarioId, ':comp_id' => $comprobanteId]);
            } elseif ($comp['origen'] === 'TIENDA') {
                // Devolver stock de minimarket mediante movimientos DEVOLUCION_NC en el kardex
                $stmtVt = $this->db->prepare('SELECT id FROM ventas_tienda WHERE comprobante_id = :comp_id LIMIT 1');
                $stmtVt->execute([':comp_id' => $comprobanteId]);
                $ventaId = $stmtVt->fetchColumn();
                if ($ventaId) {
                    $stmtDet = $this->db->prepare(
                        'SELECT producto_id, cantidad FROM detalle_ventas_tienda WHERE venta_tienda_id = :vt_id'
                    );
                    $stmtDet->execute([':vt_id' => (int) $ventaId]);
                    $detalles = $stmtDet->fetchAll();
                    $tiendaModel = new TiendaModel();
                    $numCompStr = Format::numeroComprobante($comp['serie'], (int) $comp['numero']);
                    $numNcStr = Format::numeroComprobante($serieNc['serie'], $nuevoNum);
                    foreach ($detalles as $det) {
                        $tiendaModel->aplicarMovimiento(
                            (int) $det['producto_id'],
                            (int) $det['cantidad'],
                            'DEVOLUCION_NC',
                            null,
                            'notas_credito',
                            $ncId,
                            "Devolución por NC {$numNcStr} de {$numCompStr}",
                            $usuarioId
                        );
                    }
                }
            }

            (new AuditoriaModel())->registrar($usuarioId, 'ANULAR_COMPROBANTE_NC', 'comprobantes', $comprobanteId, [
                'comprobante'  => $comp['serie'] . '-' . $comp['numero'],
                'nota_credito' => $serieNc['serie'] . '-' . $nuevoNum,
                'motivo'       => $motivoDescripcion,
            ]);

            $this->commit();
            return [
                'nota_credito' => Format::numeroComprobante($serieNc['serie'], $nuevoNum),
                'comprobante'  => Format::numeroComprobante($comp['serie'], (int) $comp['numero']),
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }
}
