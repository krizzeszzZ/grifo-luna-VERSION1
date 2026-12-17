<?php
/**
 * Modelo de despachos de combustible con cálculo galones <-> soles,
 * precio vigente en el momento, descuento atómico de tanque y emisión SUNAT/Vale.
 */

declare(strict_types=1);

class DespachoModel extends BaseModel
{
    public function listar(?int $turnoId = null, int $limite = 60): array
    {
        $sql = 'SELECT d.*, c.nombre AS combustible_nombre, c.color_hex,
                       m.codigo AS manguera_codigo, s.nombre AS surtidor_nombre,
                       u.nombre_completo AS grifero_nombre,
                       cp.serie AS comp_serie, cp.numero AS comp_numero, cp.tipo_comprobante, cp.estado AS comp_estado,
                       v.numero_vale
                FROM despachos d
                INNER JOIN combustibles c ON c.id = d.combustible_id
                INNER JOIN mangueras m ON m.id = d.manguera_id
                INNER JOIN surtidores s ON s.id = m.surtidor_id
                INNER JOIN usuarios u ON u.id = d.grifero_id
                LEFT JOIN comprobantes cp ON cp.id = d.comprobante_id
                LEFT JOIN vales v ON v.id = d.vale_id';
        $params = [];
        if ($turnoId) {
            $sql .= ' WHERE d.turno_id = :turno_id';
            $params[':turno_id'] = $turnoId;
        }
        $sql .= ' ORDER BY d.id DESC LIMIT :limite';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function registrar(array $datos, int $usuarioId, string $rolCodigo = 'grifero'): array
    {
        $this->beginTransaction();
        try {
            // 1. Verificar turno abierto
            $turno = (new TurnoModel())->obtenerActivo();
            if (!$turno) {
                throw new DomainException('No hay ningún turno abierto. Un supervisor debe abrir el turno antes de despachar.');
            }
            $turnoId = (int) $turno['id'];

            // 2. Bloquear manguera y obtener su tanque/combustible/surtidor
            $mangueraId = (int) $datos['manguera_id'];
            $manguera = (new SurtidorModel())->bloquearManguera($mangueraId);
            if ((int) $manguera['activo'] !== 1) {
                throw new DomainException('La manguera seleccionada está inactiva.');
            }
            $surtidorId = (int) $manguera['surtidor_id'];
            $combustibleId = (int) $manguera['combustible_id'];
            $tanqueId = (int) $manguera['tanque_id'];

            // 2b. Resolver grifero según rol y validar asignación al surtidor en este turno
            $griferoId = $this->resolverYValidarGrifero($turnoId, $surtidorId, $datos, $usuarioId, $rolCodigo);

            // 3. Precio vigente EN ESTE MOMENTO (historial) y afectación IGV parametrizable
            $ahora = date('Y-m-d H:i:s');
            $precioVigente = (new PrecioModel())->obtenerVigenteEnMomento($combustibleId, $ahora);
            if (!$precioVigente) {
                throw new DomainException('No existe precio vigente configurado para este combustible.');
            }
            $precioGalon = (float) $precioVigente['precio_galon'];

            // Afectación IGV parametrizable desde parametros_sistema (soporta Gravado 18% o Exonerado Amazonía 0%)
            $afectacion = (new ParametroModel())->obtenerAfectacionPorDefecto();

            // 4. Calcular galones <-> soles
            $modo = $datos['modo'] ?? 'MONTO';
            if ($modo === 'MONTO') {
                $total = round((float) ($datos['monto'] ?? 0), 2);
                if ($total <= 0) {
                    throw new InvalidArgumentException('El monto en soles debe ser mayor a cero.');
                }
                $galones = round($total / $precioGalon, 3);
                if ($galones <= 0) {
                    throw new InvalidArgumentException('El monto ingresado es demasiado bajo para generar galones.');
                }
            } else {
                $galones = round((float) ($datos['galones'] ?? 0), 3);
                if ($galones <= 0) {
                    throw new InvalidArgumentException('La cantidad de galones debe ser mayor a cero.');
                }
                $total = round($galones * $precioGalon, 2);
            }

            $desglose = SunatHelper::desglosarDesdeTotal(
                $total,
                (float) $afectacion['porcentaje_igv'],
                (bool) $afectacion['es_gravado']
            );

            // 5. Descontar stock del tanque con bloqueo FOR UPDATE y registrar movimiento en kardex
            $tanqueModel = new TanqueModel();
            $tanqueActualizado = $tanqueModel->descontarStock(
                $tanqueId,
                $galones,
                $usuarioId,
                'DESPACHO',
                'despachos',
                null,
                "Despacho manguera {$manguera['codigo']}"
            );

            // 6. Validar medio de pago y emitir Vale o Comprobante SUNAT según corresponda
            $medioPago = $datos['medio_pago'] ?? 'EFECTIVO';
            if (!in_array($medioPago, ['EFECTIVO', 'TARJETA', 'YAPE_PLIN', 'VALE_CREDITO'], true)) {
                throw new InvalidArgumentException('Medio de pago inválido.');
            }

            $placaNorm = !empty($datos['placa']) ? Validator::normalizarPlaca((string) $datos['placa']) : null;
            if ($placaNorm !== null && !Validator::validarPlaca($placaNorm)) {
                throw new InvalidArgumentException('Formato de placa inválido (ej. A1B-234).');
            }

            $valeId = null;
            $numeroVale = null;
            $comprobante = null;

            if ($medioPago === 'VALE_CREDITO') {
                if (!$placaNorm) {
                    throw new InvalidArgumentException('Para despacho con Vale de Crédito debe ingresar una placa autorizada.');
                }
                $ccIdInput = !empty($datos['cliente_credito_id']) ? (int) $datos['cliente_credito_id'] : null;
                $aut = (new CreditoModel())->buscarAutorizacionPorPlaca($placaNorm, $ccIdInput);
                if (!$aut) {
                    throw new DomainException("La placa {$placaNorm} no está autorizada para crédito corporativo.");
                }

                // Bloquear línea de crédito para validar límite y morosidad sin condiciones de carrera
                $stmtCc = $this->db->prepare(
                    'SELECT id, cliente_id, limite_credito, saldo_actual FROM clientes_credito WHERE id = :id FOR UPDATE'
                );
                $stmtCc->execute([':id' => (int) $aut['cliente_credito_id']]);
                $ccRow = $stmtCc->fetch();

                $stmtVenc = $this->db->prepare(
                    "SELECT COUNT(*)
                     FROM comprobantes
                     WHERE cliente_id = :cli_id
                       AND estado = 'EMITIDO'
                       AND estado_pago NOT IN ('PAGADO', 'NO_APLICA')
                       AND fecha_vencimiento IS NOT NULL
                       AND fecha_vencimiento < CURDATE()"
                );
                $stmtVenc->execute([':cli_id' => (int) $ccRow['cliente_id']]);
                if ((int) $stmtVenc->fetchColumn() > 0) {
                    throw new DomainException('Cliente con facturas vencidas: regularice su pago');
                }

                $nuevoSaldo = round((float) $ccRow['saldo_actual'] + $total, 2);
                if ($nuevoSaldo > (float) $ccRow['limite_credito']) {
                    $disp = round((float) $ccRow['limite_credito'] - (float) $ccRow['saldo_actual'], 2);
                    throw new DomainException(sprintf(
                        'Límite de crédito excedido para %s. Disponible: S/ %.2f, requerido: S/ %.2f.',
                        $aut['razon_social_nombre'],
                        $disp,
                        $total
                    ));
                }

                $conductor = Validator::limpiarTexto($datos['conductor'] ?? $aut['conductor_habitual'] ?? 'Conductor autorizado', 100);
                if ($conductor === '') {
                    $conductor = 'Conductor autorizado';
                }

                $numeroVale = 'VAL-' . date('Ymd-His') . '-' . random_int(10, 99);
                $stmtVale = $this->db->prepare(
                    "INSERT INTO vales
                     (numero_vale, cliente_credito_id, placa_autorizada_id, turno_id, conductor,
                      fecha_emision, galones_total, monto_total, estado, periodo_quincena, usuario_id)
                     VALUES
                     (:num, :cc_id, :pa_id, :turno_id, :conductor,
                      NOW(), :galones, :monto, 'PENDIENTE', :periodo, :usuario_id)"
                );
                $stmtVale->execute([
                    ':num'        => $numeroVale,
                    ':cc_id'      => (int) $ccRow['id'],
                    ':pa_id'      => (int) $aut['placa_autorizada_id'],
                    ':turno_id'   => $turnoId,
                    ':conductor'  => $conductor,
                    ':galones'    => $galones,
                    ':monto'      => $total,
                    ':periodo'    => SunatHelper::periodoQuincena($ahora),
                    ':usuario_id' => $usuarioId,
                ]);
                $valeId = (int) $this->db->lastInsertId();

                $this->db->prepare('UPDATE clientes_credito SET saldo_actual = :saldo, usuario_id = :u WHERE id = :id')
                    ->execute([':saldo' => $nuevoSaldo, ':u' => $usuarioId, ':id' => (int) $ccRow['id']]);
            } else {
                // Emisión de comprobante obligatorio (BOLETA o FACTURA)
                $tipoComp = (string) ($datos['tipo_comprobante'] ?? 'BOLETA');
                if (!in_array($tipoComp, ['BOLETA', 'FACTURA'], true)) {
                    throw new InvalidArgumentException('Tipo de comprobante inválido. Debe emitir BOLETA o FACTURA.');
                }
                $clienteId = !empty($datos['cliente_id']) ? (int) $datos['cliente_id'] : 1;
                $comprobante = (new ComprobanteModel())->generarEnTransaccion(
                    $tipoComp,
                    $clienteId,
                    $placaNorm,
                    $afectacion,
                    $desglose,
                    'DESPACHO',
                    $usuarioId
                );
            }

            // 7. Guardar despacho con precio histórico usado y desglose IGV
            $stmtDesp = $this->db->prepare(
                'INSERT INTO despachos
                 (turno_id, manguera_id, grifero_id, combustible_id, precio_combustible_id, precio_unitario,
                  tipo_afectacion_id, tasa_igv, galones, valor_venta, igv, total, medio_pago, placa,
                  comprobante_id, vale_id, fecha_hora, usuario_id)
                 VALUES
                 (:turno_id, :manguera_id, :grifero_id, :comb_id, :precio_id, :precio_unit,
                  :afect_id, :tasa_igv, :galones, :valor_venta, :igv, :total, :medio_pago, :placa,
                  :comp_id, :vale_id, :fecha_hora, :usuario_id)'
            );
            $stmtDesp->execute([
                ':turno_id'    => $turnoId,
                ':manguera_id' => $mangueraId,
                ':grifero_id'  => $griferoId,
                ':comb_id'     => $combustibleId,
                ':precio_id'   => (int) $precioVigente['id'],
                ':precio_unit' => $precioGalon,
                ':afect_id'    => (int) $afectacion['id'],
                ':tasa_igv'    => (float) $afectacion['porcentaje_igv'],
                ':galones'     => $galones,
                ':valor_venta' => $desglose['valor_venta'],
                ':igv'         => $desglose['igv'],
                ':total'       => $total,
                ':medio_pago'  => $medioPago,
                ':placa'       => $placaNorm,
                ':comp_id'     => $comprobante['id'] ?? null,
                ':vale_id'     => $valeId,
                ':fecha_hora'  => $ahora,
                ':usuario_id'  => $usuarioId,
            ]);

            $despachoId = (int) $this->db->lastInsertId();
            $tanqueModel->asignarReferenciaMovimiento((int) $tanqueActualizado['movimiento_id'], $despachoId);
            (new AuditoriaModel())->registrar($usuarioId, 'DESPACHO', 'despachos', $despachoId, [
                'manguera_id' => $mangueraId,
                'grifero_id'  => $griferoId,
                'galones'     => $galones,
                'total'       => $total,
                'medio_pago'  => $medioPago,
                'comprobante' => $comprobante['numero_completo'] ?? null,
                'vale'        => $numeroVale,
            ]);

            $this->commit();

            return [
                'id'           => $despachoId,
                'galones'      => $galones,
                'precio'       => $precioGalon,
                'total'        => $total,
                'valor_venta'  => $desglose['valor_venta'],
                'igv'          => $desglose['igv'],
                'comprobante'  => $comprobante,
                'numero_vale'  => $numeroVale,
                'stock_tanque' => $tanqueActualizado['stock_actual'],
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    private function resolverYValidarGrifero(
        int $turnoId,
        int $surtidorId,
        array $datos,
        int $usuarioId,
        string $rolCodigo
    ): int {
        if ($rolCodigo === 'grifero') {
            $griferoId = $usuarioId;
        } elseif (in_array($rolCodigo, ['supervisor', 'admin'], true)) {
            $griferoId = (int) ($datos['grifero_id'] ?? 0);
            if ($griferoId <= 0) {
                throw new InvalidArgumentException('Debe seleccionar el grifero que realiza el despacho.');
            }
        } else {
            throw new DomainException('Su rol no está autorizado para registrar despachos.');
        }

        $stmtAsig = $this->db->prepare(
            'SELECT id
             FROM turno_griferos
             WHERE turno_id = :turno_id
               AND grifero_id = :grifero_id
               AND surtidor_id = :surtidor_id
             LIMIT 1'
        );
        $stmtAsig->execute([
            ':turno_id'    => $turnoId,
            ':grifero_id'  => $griferoId,
            ':surtidor_id' => $surtidorId,
        ]);

        if (!$stmtAsig->fetch()) {
            $stmtGrif = $this->db->prepare('SELECT nombre_completo FROM usuarios WHERE id = :id LIMIT 1');
            $stmtGrif->execute([':id' => $griferoId]);
            $nombreGrifero = $stmtGrif->fetchColumn() ?: "#{$griferoId}";

            $stmtSurt = $this->db->prepare('SELECT nombre FROM surtidores WHERE id = :id LIMIT 1');
            $stmtSurt->execute([':id' => $surtidorId]);
            $nombreSurtidor = $stmtSurt->fetchColumn() ?: "#{$surtidorId}";

            throw new DomainException("El grifero {$nombreGrifero} no está asignado al surtidor {$nombreSurtidor} en este turno.");
        }

        return $griferoId;
    }
}
