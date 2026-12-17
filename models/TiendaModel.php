<?php
/**
 * Modelo de productos de minimarket y ventas de tienda.
 */

declare(strict_types=1);

class TiendaModel extends BaseModel
{
    public function listarProductos(bool $soloActivos = false): array
    {
        $where = $soloActivos ? 'WHERE p.activo = 1' : '';
        return $this->db->query(
            "SELECT p.*, ta.nombre AS afectacion_nombre, ta.porcentaje_igv, ta.es_gravado
             FROM productos_tienda p
             LEFT JOIN tipos_afectacion_igv ta ON ta.id = p.tipo_afectacion_id
             {$where}
             ORDER BY p.categoria ASC, p.nombre ASC"
        )->fetchAll();
    }

    public function guardarProducto(?int $id, array $datos, int $usuarioId): int
    {
        $afectId = !empty($datos['tipo_afectacion_id']) ? (int) $datos['tipo_afectacion_id'] : null;

        if ($id) {
            $stmt = $this->db->prepare(
                'UPDATE productos_tienda
                 SET codigo = :codigo, nombre = :nombre, categoria = :categoria, precio_venta = :precio,
                     stock_actual = :stock, stock_minimo = :stock_min, tipo_afectacion_id = :afect_id,
                     activo = :activo, usuario_id = :usuario_id
                 WHERE id = :id'
            );
            $stmt->execute([
                ':codigo'     => $datos['codigo'],
                ':nombre'     => $datos['nombre'],
                ':categoria'  => $datos['categoria'],
                ':precio'     => round((float) $datos['precio_venta'], 2),
                ':stock'      => (int) $datos['stock_actual'],
                ':stock_min'  => (int) $datos['stock_minimo'],
                ':afect_id'   => $afectId,
                ':activo'     => (int) $datos['activo'],
                ':usuario_id' => $usuarioId,
                ':id'         => $id,
            ]);
            return $id;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO productos_tienda
             (codigo, nombre, categoria, precio_venta, stock_actual, stock_minimo, tipo_afectacion_id, activo, usuario_id)
             VALUES
             (:codigo, :nombre, :categoria, :precio, :stock, :stock_min, :afect_id, :activo, :usuario_id)'
        );
        $stmt->execute([
            ':codigo'     => $datos['codigo'],
            ':nombre'     => $datos['nombre'],
            ':categoria'  => $datos['categoria'],
            ':precio'     => round((float) $datos['precio_venta'], 2),
            ':stock'      => (int) $datos['stock_actual'],
            ':stock_min'  => (int) $datos['stock_minimo'],
            ':afect_id'   => $afectId,
            ':activo'     => (int) ($datos['activo'] ?? 1),
            ':usuario_id' => $usuarioId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function listarVentas(int $limite = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT vt.*, u.nombre_completo AS cajero_nombre,
                    c.razon_social_nombre AS cliente_nombre,
                    cp.serie AS comp_serie, cp.numero AS comp_numero, cp.tipo_comprobante
             FROM ventas_tienda vt
             INNER JOIN usuarios u ON u.id = vt.cajero_id
             LEFT JOIN clientes c ON c.id = vt.cliente_id
             LEFT JOIN comprobantes cp ON cp.id = vt.comprobante_id
             ORDER BY vt.id DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function registrarVenta(array $items, string $medioPago, string $tipoComp, int $clienteId, ?string $placa, int $cajeroId): array
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Agregue al menos un producto al carrito.');
        }
        if (!in_array($tipoComp, ['BOLETA', 'FACTURA'], true)) {
            throw new InvalidArgumentException('Tipo de comprobante inválido. Debe emitir BOLETA o FACTURA.');
        }

        $this->beginTransaction();
        try {
            $turnoActivo = (new TurnoModel())->obtenerActivo();
            $paramModel = new ParametroModel();
            $afectDefecto = $paramModel->obtenerAfectacionPorDefecto();
            $afectacionesUsadas = [];

            $stmtLock = $this->db->prepare('SELECT * FROM productos_tienda WHERE id = :id FOR UPDATE');
            $stmtUpdStock = $this->db->prepare('UPDATE productos_tienda SET stock_actual = :s, usuario_id = :u WHERE id = :id');

            $opGravadas = 0.0;
            $opExoneradas = 0.0;
            $igvTotal = 0.0;
            $totalVenta = 0.0;
            $lineas = [];

            foreach ($items as $item) {
                $prodId = (int) ($item['producto_id'] ?? 0);
                $cant = (int) ($item['cantidad'] ?? 0);
                if ($prodId <= 0 || $cant <= 0) {
                    throw new InvalidArgumentException('Producto o cantidad inválida.');
                }

                $stmtLock->execute([':id' => $prodId]);
                $prod = $stmtLock->fetch();
                if (!$prod || (int) $prod['activo'] !== 1) {
                    throw new DomainException('Uno de los productos seleccionados no existe o está inactivo.');
                }
                if ((int) $prod['stock_actual'] < $cant) {
                    throw new DomainException("Stock insuficiente para {$prod['nombre']} (disponible: {$prod['stock_actual']}).");
                }

                $nuevoStock = (int) $prod['stock_actual'] - $cant;
                $stmtUpdStock->execute([':s' => $nuevoStock, ':u' => $cajeroId, ':id' => $prodId]);

                $afectProdId = $prod['tipo_afectacion_id'] !== null ? (int) $prod['tipo_afectacion_id'] : null;
                $afectLinea = $paramModel->resolverAfectacion($afectProdId);
                $afectacionesUsadas[(int) $afectLinea['id']] = $afectLinea;

                $subtotal = round((float) $prod['precio_venta'] * $cant, 2);
                $desglose = SunatHelper::desglosarDesdeTotal(
                    $subtotal,
                    (float) $afectLinea['porcentaje_igv'],
                    (bool) $afectLinea['es_gravado']
                );

                $opGravadas = round($opGravadas + $desglose['op_gravadas'], 2);
                $opExoneradas = round($opExoneradas + $desglose['op_exoneradas'], 2);
                $igvTotal = round($igvTotal + $desglose['igv'], 2);
                $totalVenta = round($totalVenta + $subtotal, 2);

                $lineas[] = [
                    'producto_id'     => $prodId,
                    'cantidad'        => $cant,
                    'precio_unitario' => (float) $prod['precio_venta'],
                    'valor_venta'     => $desglose['valor_venta'],
                    'igv'             => $desglose['igv'],
                    'subtotal'        => $subtotal,
                ];
            }

            $afectComprobante = count($afectacionesUsadas) === 1 ? reset($afectacionesUsadas) : $afectDefecto;

            $comprobante = (new ComprobanteModel())->generarEnTransaccion(
                $tipoComp,
                $clienteId,
                $placa,
                $afectComprobante,
                [
                    'op_gravadas'   => $opGravadas,
                    'op_exoneradas' => $opExoneradas,
                    'igv'           => $igvTotal,
                    'total'         => $totalVenta,
                ],
                'TIENDA',
                $cajeroId
            );

            $stmtVt = $this->db->prepare(
                'INSERT INTO ventas_tienda
                 (turno_id, cajero_id, cliente_id, comprobante_id, medio_pago,
                  op_gravadas, op_exoneradas, igv, total, fecha_hora, usuario_id)
                 VALUES
                 (:turno_id, :cajero_id, :cliente_id, :comp_id, :medio_pago,
                  :op_grav, :op_exo, :igv, :total, NOW(), :usuario_id)'
            );
            $stmtVt->execute([
                ':turno_id'   => $turnoActivo['id'] ?? null,
                ':cajero_id'  => $cajeroId,
                ':cliente_id' => $clienteId,
                ':comp_id'    => $comprobante['id'] ?? null,
                ':medio_pago' => $medioPago,
                ':op_grav'    => $opGravadas,
                ':op_exo'     => $opExoneradas,
                ':igv'        => $igvTotal,
                ':total'      => $totalVenta,
                ':usuario_id' => $cajeroId,
            ]);
            $ventaId = (int) $this->db->lastInsertId();

            $stmtDet = $this->db->prepare(
                'INSERT INTO detalle_ventas_tienda
                 (venta_tienda_id, producto_id, cantidad, precio_unitario, valor_venta, igv, subtotal, usuario_id)
                 VALUES (:vt_id, :prod_id, :cant, :precio, :vv, :igv, :sub, :u)'
            );
            foreach ($lineas as $l) {
                $stmtDet->execute([
                    ':vt_id'   => $ventaId,
                    ':prod_id' => $l['producto_id'],
                    ':cant'    => $l['cantidad'],
                    ':precio'  => $l['precio_unitario'],
                    ':vv'      => $l['valor_venta'],
                    ':igv'     => $l['igv'],
                    ':sub'     => $l['subtotal'],
                    ':u'       => $cajeroId,
                ]);
            }

            (new AuditoriaModel())->registrar($cajeroId, 'VENTA_TIENDA', 'ventas_tienda', $ventaId, [
                'total'       => $totalVenta,
                'comprobante' => $comprobante['numero_completo'] ?? null,
            ]);

            $this->commit();
            return [
                'id'          => $ventaId,
                'total'       => $totalVenta,
                'comprobante' => $comprobante,
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }
}
