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

    public function listarBajoStockMinimo(): array
    {
        return $this->db->query(
            'SELECT id, codigo, nombre, categoria, stock_actual, stock_minimo
             FROM productos_tienda
             WHERE activo = 1 AND stock_actual <= stock_minimo
             ORDER BY stock_actual ASC, nombre ASC'
        )->fetchAll();
    }

    public function aplicarMovimiento(
        int $productoId,
        int $cantidadConSigno,
        string $tipo,
        ?float $costoUnitario,
        ?string $refTabla,
        ?int $refId,
        ?string $motivo,
        int $usuarioId
    ): array {
        if (!$this->db->inTransaction()) {
            throw new RuntimeException('TiendaModel::aplicarMovimiento() requiere una transacción activa.');
        }

        $tiposPermitidos = ['STOCK_INICIAL', 'COMPRA', 'VENTA', 'AJUSTE', 'DEVOLUCION_NC'];
        if (!in_array($tipo, $tiposPermitidos, true)) {
            throw new InvalidArgumentException('Tipo de movimiento de tienda inválido.');
        }
        if ($cantidadConSigno === 0) {
            throw new InvalidArgumentException('La cantidad del movimiento debe ser distinta de cero.');
        }

        $stmtLock = $this->db->prepare('SELECT * FROM productos_tienda WHERE id = :id FOR UPDATE');
        $stmtLock->execute([':id' => $productoId]);
        $prod = $stmtLock->fetch();
        if (!$prod) {
            throw new DomainException('Producto de tienda no encontrado.');
        }

        $stockAnterior = (int) $prod['stock_actual'];
        $nuevoStock = $stockAnterior + $cantidadConSigno;
        if ($nuevoStock < 0) {
            throw new DomainException(sprintf(
                'Stock insuficiente para %s (disponible: %d, requerido: %d).',
                $prod['nombre'],
                $stockAnterior,
                abs($cantidadConSigno)
            ));
        }

        $this->db->prepare('UPDATE productos_tienda SET stock_actual = :s, usuario_id = :u WHERE id = :id')
            ->execute([':s' => $nuevoStock, ':u' => $usuarioId, ':id' => $productoId]);

        $stmtMov = $this->db->prepare(
            'INSERT INTO movimientos_tienda
             (producto_id, tipo, cantidad, stock_anterior, stock_resultante, costo_unitario,
              referencia_tabla, referencia_id, motivo, usuario_id, fecha_hora)
             VALUES
             (:prod_id, :tipo, :cant, :stock_ant, :stock_res, :costo,
              :ref_tabla, :ref_id, :motivo, :usuario_id, NOW())'
        );
        $stmtMov->execute([
            ':prod_id'    => $productoId,
            ':tipo'       => $tipo,
            ':cant'       => $cantidadConSigno,
            ':stock_ant'  => $stockAnterior,
            ':stock_res'  => $nuevoStock,
            ':costo'      => $costoUnitario !== null ? round($costoUnitario, 2) : null,
            ':ref_tabla'  => $refTabla,
            ':ref_id'     => $refId,
            ':motivo'     => $motivo,
            ':usuario_id' => $usuarioId,
        ]);

        $prod['stock_actual'] = $nuevoStock;
        $prod['movimiento_id'] = (int) $this->db->lastInsertId();
        return $prod;
    }

    public function asignarReferenciaMovimiento(int $movimientoId, int $refId): void
    {
        $this->db->prepare('UPDATE movimientos_tienda SET referencia_id = :ref_id WHERE id = :id')
            ->execute([':ref_id' => $refId, ':id' => $movimientoId]);
    }

    public function guardarProducto(?int $id, array $datos, int $usuarioId): int
    {
        $afectId = !empty($datos['tipo_afectacion_id']) ? (int) $datos['tipo_afectacion_id'] : null;

        if ($id) {
            // Al editar un producto existente, nunca se modifica stock_actual desde aquí.
            $stmt = $this->db->prepare(
                'UPDATE productos_tienda
                 SET codigo = :codigo, nombre = :nombre, categoria = :categoria, precio_venta = :precio,
                     stock_minimo = :stock_min, tipo_afectacion_id = :afect_id,
                     activo = :activo, usuario_id = :usuario_id
                 WHERE id = :id'
            );
            $stmt->execute([
                ':codigo'     => $datos['codigo'],
                ':nombre'     => $datos['nombre'],
                ':categoria'  => $datos['categoria'],
                ':precio'     => round((float) $datos['precio_venta'], 2),
                ':stock_min'  => (int) $datos['stock_minimo'],
                ':afect_id'   => $afectId,
                ':activo'     => (int) $datos['activo'],
                ':usuario_id' => $usuarioId,
                ':id'         => $id,
            ]);
            return $id;
        }

        $stockInicial = (int) ($datos['stock_actual'] ?? 0);
        if ($stockInicial < 0) {
            throw new InvalidArgumentException('El stock inicial no puede ser negativo.');
        }

        $this->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO productos_tienda
                 (codigo, nombre, categoria, precio_venta, stock_actual, stock_minimo, tipo_afectacion_id, activo, usuario_id)
                 VALUES
                 (:codigo, :nombre, :categoria, :precio, 0, :stock_min, :afect_id, :activo, :usuario_id)'
            );
            $stmt->execute([
                ':codigo'     => $datos['codigo'],
                ':nombre'     => $datos['nombre'],
                ':categoria'  => $datos['categoria'],
                ':precio'     => round((float) $datos['precio_venta'], 2),
                ':stock_min'  => (int) $datos['stock_minimo'],
                ':afect_id'   => $afectId,
                ':activo'     => (int) ($datos['activo'] ?? 1),
                ':usuario_id' => $usuarioId,
            ]);
            $nuevoId = (int) $this->db->lastInsertId();

            if ($stockInicial > 0) {
                $this->aplicarMovimiento(
                    $nuevoId,
                    $stockInicial,
                    'STOCK_INICIAL',
                    null,
                    'productos_tienda',
                    $nuevoId,
                    'Stock inicial al crear producto',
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

            $opGravadas = 0.0;
            $opExoneradas = 0.0;
            $igvTotal = 0.0;
            $totalVenta = 0.0;
            $lineas = [];
            $movimientosIds = [];

            foreach ($items as $item) {
                $prodId = (int) ($item['producto_id'] ?? 0);
                $cant = (int) ($item['cantidad'] ?? 0);
                if ($prodId <= 0 || $cant <= 0) {
                    throw new InvalidArgumentException('Producto o cantidad inválida.');
                }

                $prodCheck = $this->db->prepare('SELECT id, activo FROM productos_tienda WHERE id = :id LIMIT 1');
                $prodCheck->execute([':id' => $prodId]);
                $prodInfo = $prodCheck->fetch();
                if (!$prodInfo || (int) $prodInfo['activo'] !== 1) {
                    throw new DomainException('Uno de los productos seleccionados no existe o está inactivo.');
                }

                $prod = $this->aplicarMovimiento(
                    $prodId,
                    -$cant,
                    'VENTA',
                    null,
                    'ventas_tienda',
                    null,
                    "Venta tienda ({$tipoComp})",
                    $cajeroId
                );
                $movimientosIds[] = (int) $prod['movimiento_id'];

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

            foreach ($movimientosIds as $movId) {
                $this->asignarReferenciaMovimiento($movId, $ventaId);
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

    public function listarCompras(int $limite = 40): array
    {
        $stmt = $this->db->prepare(
            'SELECT ct.*, u.nombre_completo AS usuario_nombre,
                    (SELECT COUNT(*) FROM detalle_compras_tienda dc WHERE dc.compra_id = ct.id) AS total_items
             FROM compras_tienda ct
             INNER JOIN usuarios u ON u.id = ct.usuario_id
             ORDER BY ct.fecha_compra DESC, ct.id DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function registrarCompra(array $datos, int $usuarioId): array
    {
        $ruc = trim((string) ($datos['proveedor_ruc'] ?? ''));
        if (!Validator::validarRuc($ruc)) {
            throw new InvalidArgumentException('RUC del proveedor inválido (debe tener 11 dígitos y dígito verificador SUNAT válido).');
        }
        $provNombre = Validator::limpiarTexto($datos['proveedor_nombre'] ?? '', 160);
        $compProv = strtoupper(Validator::limpiarTexto($datos['comprobante_proveedor'] ?? '', 30));
        $fechaCompra = trim((string) ($datos['fecha_compra'] ?? date('Y-m-d')));
        $obs = Validator::limpiarTexto($datos['observaciones'] ?? '', 255);
        $items = $datos['items'] ?? [];

        if ($provNombre === '' || $compProv === '') {
            throw new InvalidArgumentException('Complete la razón social del proveedor y el número de comprobante.');
        }
        if (!Validator::validarFecha($fechaCompra)) {
            throw new InvalidArgumentException('Fecha de compra inválida.');
        }
        if (!is_array($items) || empty($items)) {
            throw new InvalidArgumentException('Agregue al menos un producto al detalle de la compra.');
        }

        $this->beginTransaction();
        try {
            $lineas = [];
            $totalCompra = 0.0;

            foreach ($items as $it) {
                $prodId = (int) ($it['producto_id'] ?? 0);
                $cant = (int) ($it['cantidad'] ?? 0);
                $costo = round((float) ($it['costo_unitario'] ?? 0), 2);
                if ($prodId <= 0 || $cant <= 0 || $costo <= 0) {
                    throw new InvalidArgumentException('Cada línea de compra requiere producto, cantidad entera positiva y costo positivo.');
                }
                $sub = round($cant * $costo, 2);
                $totalCompra = round($totalCompra + $sub, 2);
                $lineas[] = [
                    'producto_id'    => $prodId,
                    'cantidad'       => $cant,
                    'costo_unitario' => $costo,
                    'subtotal'       => $sub,
                ];
            }

            $stmtComp = $this->db->prepare(
                'INSERT INTO compras_tienda
                 (proveedor_ruc, proveedor_nombre, comprobante_proveedor, fecha_compra, total, observaciones, usuario_id)
                 VALUES
                 (:ruc, :nombre, :comp, :fecha, :total, :obs, :usuario_id)'
            );
            $stmtComp->execute([
                ':ruc'        => $ruc,
                ':nombre'     => $provNombre,
                ':comp'       => $compProv,
                ':fecha'      => $fechaCompra,
                ':total'      => $totalCompra,
                ':obs'        => $obs !== '' ? $obs : null,
                ':usuario_id' => $usuarioId,
            ]);
            $compraId = (int) $this->db->lastInsertId();

            $stmtDet = $this->db->prepare(
                'INSERT INTO detalle_compras_tienda
                 (compra_id, producto_id, cantidad, costo_unitario, subtotal, usuario_id)
                 VALUES (:compra_id, :prod_id, :cant, :costo, :sub, :u)'
            );

            foreach ($lineas as $l) {
                $stmtDet->execute([
                    ':compra_id' => $compraId,
                    ':prod_id'   => $l['producto_id'],
                    ':cant'      => $l['cantidad'],
                    ':costo'     => $l['costo_unitario'],
                    ':sub'       => $l['subtotal'],
                    ':u'         => $usuarioId,
                ]);

                $this->aplicarMovimiento(
                    $l['producto_id'],
                    $l['cantidad'],
                    'COMPRA',
                    $l['costo_unitario'],
                    'compras_tienda',
                    $compraId,
                    "Compra {$compProv} - {$provNombre}",
                    $usuarioId
                );
            }

            (new AuditoriaModel())->registrar($usuarioId, 'COMPRA_TIENDA', 'compras_tienda', $compraId, [
                'proveedor_ruc' => $ruc,
                'comprobante'   => $compProv,
                'total'         => $totalCompra,
                'items'         => count($lineas),
            ]);

            $this->commit();
            return [
                'id'    => $compraId,
                'total' => $totalCompra,
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function registrarAjuste(int $productoId, int $cantidadConSigno, string $motivo, int $usuarioId): array
    {
        $motivoLimpio = Validator::limpiarTexto($motivo, 255);
        if ($productoId <= 0 || $cantidadConSigno === 0) {
            throw new InvalidArgumentException('Seleccione un producto e ingrese una cantidad de ajuste distinta de cero.');
        }
        if (mb_strlen($motivoLimpio) < 10) {
            throw new InvalidArgumentException('El motivo del ajuste es obligatorio y debe tener al menos 10 caracteres.');
        }

        $this->beginTransaction();
        try {
            $prod = $this->aplicarMovimiento(
                $productoId,
                $cantidadConSigno,
                'AJUSTE',
                null,
                'productos_tienda',
                $productoId,
                $motivoLimpio,
                $usuarioId
            );

            (new AuditoriaModel())->registrar($usuarioId, 'AJUSTE_STOCK_TIENDA', 'movimientos_tienda', $prod['movimiento_id'], [
                'producto_id'      => $productoId,
                'cantidad'         => $cantidadConSigno,
                'stock_resultante' => $prod['stock_actual'],
                'motivo'           => $motivoLimpio,
            ]);

            $this->commit();
            return [
                'producto_id'  => $productoId,
                'codigo'       => $prod['codigo'],
                'nombre'       => $prod['nombre'],
                'stock_actual' => $prod['stock_actual'],
            ];
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function listarKardex(?int $productoId = null, ?string $desde = null, ?string $hasta = null, int $limite = 200): array
    {
        $sql = 'SELECT m.*, p.codigo AS producto_codigo, p.nombre AS producto_nombre,
                       u.nombre_completo AS usuario_nombre
                FROM movimientos_tienda m
                INNER JOIN productos_tienda p ON p.id = m.producto_id
                INNER JOIN usuarios u ON u.id = m.usuario_id
                WHERE 1=1';
        $params = [];

        if ($productoId) {
            $sql .= ' AND m.producto_id = :prod_id';
            $params[':prod_id'] = $productoId;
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

    public function verificarConsistencia(?int $productoId = null): array
    {
        $sql = 'SELECT p.id, p.codigo, p.nombre, p.stock_actual,
                       COALESCE(SUM(m.cantidad), 0) AS suma_kardex
                FROM productos_tienda p
                LEFT JOIN movimientos_tienda m ON m.producto_id = p.id';
        $params = [];
        if ($productoId) {
            $sql .= ' WHERE p.id = :prod_id';
            $params[':prod_id'] = $productoId;
        }
        $sql .= ' GROUP BY p.id, p.codigo, p.nombre, p.stock_actual ORDER BY p.id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $todoConsistente = true;
        foreach ($rows as &$r) {
            $stockActual = (int) $r['stock_actual'];
            $sumaKardex = (int) $r['suma_kardex'];
            $dif = $stockActual - $sumaKardex;
            $consistente = ($dif === 0);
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
            'productos'        => $rows,
        ];
    }
}
