<?php
/**
 * Controlador de Minimarket / Tienda: catálogo de productos y ventas.
 */

declare(strict_types=1);

class TiendaController extends BaseController
{
    public function listarProductos(): never
    {
        $this->execute('TiendaController::listarProductos', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'cajero_tienda']);
            $tiendaModel = new TiendaModel();
            Response::ok('Productos de tienda cargados.', [
                'productos'    => $tiendaModel->listarProductos(false),
                'clientes'     => (new ClienteModel())->listar(''),
                'afectaciones' => (new ParametroModel())->listarAfectacionesIgv(),
            ]);
        });
    }

    public function guardarProducto(): never
    {
        $this->execute('TiendaController::guardarProducto', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $id = !empty($input['id']) ? (int) $input['id'] : null;
            $codigo = strtoupper(Validator::limpiarTexto($input['codigo'] ?? '', 25));
            $nombre = Validator::limpiarTexto($input['nombre'] ?? '', 120);
            $categoria = Validator::limpiarTexto($input['categoria'] ?? '', 60);
            $precio = (float) ($input['precio_venta'] ?? 0);
            $stockMin = (int) ($input['stock_minimo'] ?? 5);
            $afectId = !empty($input['tipo_afectacion_id']) ? (int) $input['tipo_afectacion_id'] : null;
            $activo = isset($input['activo']) ? (int) $input['activo'] : 1;

            if ($codigo === '' || $nombre === '' || $categoria === '' || $precio <= 0 || $stockMin < 0) {
                throw new InvalidArgumentException('Complete código, nombre, categoría, precio positivo y stock mínimo no negativo.');
            }

            $datos = [
                'codigo'             => $codigo,
                'nombre'             => $nombre,
                'categoria'          => $categoria,
                'precio_venta'       => $precio,
                'stock_minimo'       => $stockMin,
                'tipo_afectacion_id' => $afectId,
                'activo'             => $activo,
            ];

            if (!$id) {
                $stock = (int) ($input['stock_actual'] ?? 0);
                if ($stock < 0) {
                    throw new InvalidArgumentException('El stock inicial no puede ser negativo.');
                }
                $datos['stock_actual'] = $stock;
            }

            $resId = (new TiendaModel())->guardarProducto($id, $datos, (int) $user['id']);

            (new AuditoriaModel())->registrar((int) $user['id'], 'GUARDAR_PRODUCTO_TIENDA', 'productos_tienda', $resId, [
                'codigo' => $codigo,
            ]);

            Response::ok('Producto guardado correctamente.', ['id' => $resId]);
        });
    }

    public function listarVentas(): never
    {
        $this->execute('TiendaController::listarVentas', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'cajero_tienda']);
            Response::ok('Ventas de tienda cargadas.', [
                'ventas' => (new TiendaModel())->listarVentas(60),
            ]);
        });
    }

    public function vender(): never
    {
        $this->execute('TiendaController::vender', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor', 'cajero_tienda']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $items = $input['items'] ?? [];
            $medioPago = (string) ($input['medio_pago'] ?? 'EFECTIVO');
            $tipoComp = (string) ($input['tipo_comprobante'] ?? 'BOLETA');
            $clienteId = !empty($input['cliente_id']) ? (int) $input['cliente_id'] : 1;
            $placa = !empty($input['placa']) ? (string) $input['placa'] : null;

            if (!in_array($medioPago, ['EFECTIVO', 'TARJETA', 'YAPE_PLIN'], true)) {
                throw new InvalidArgumentException('Medio de pago inválido para tienda.');
            }

            $res = (new TiendaModel())->registrarVenta($items, $medioPago, $tipoComp, $clienteId, $placa, (int) $user['id']);
            Response::ok('Venta de tienda registrada.', $res);
        });
    }

    public function compras(): never
    {
        $this->execute('TiendaController::compras', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $res = (new TiendaModel())->registrarCompra($input, (int) $user['id']);
            Response::ok('Compra de tienda registrada e inventario actualizado.', $res);
        });
    }

    public function ajuste(): never
    {
        $this->execute('TiendaController::ajuste', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $productoId = (int) ($input['producto_id'] ?? 0);
            $cantidad = (int) ($input['cantidad'] ?? 0);
            $motivo = (string) ($input['motivo'] ?? '');

            $res = (new TiendaModel())->registrarAjuste($productoId, $cantidad, $motivo, (int) $user['id']);
            Response::ok('Ajuste de stock registrado en el kardex.', $res);
        });
    }

    public function kardex(): never
    {
        $this->execute('TiendaController::kardex', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'cajero_tienda']);
            $productoId = !empty($_GET['producto_id']) ? (int) $_GET['producto_id'] : null;
            $desde = !empty($_GET['desde']) ? trim((string) $_GET['desde']) : null;
            $hasta = !empty($_GET['hasta']) ? trim((string) $_GET['hasta']) : null;

            if ($desde !== null && !Validator::validarFecha($desde)) {
                throw new InvalidArgumentException('Fecha "desde" inválida (formato YYYY-MM-DD).');
            }
            if ($hasta !== null && !Validator::validarFecha($hasta)) {
                throw new InvalidArgumentException('Fecha "hasta" inválida (formato YYYY-MM-DD).');
            }

            $tiendaModel = new TiendaModel();
            Response::ok('Kardex de tienda cargado.', [
                'productos'    => $tiendaModel->listarProductos(false),
                'movimientos'  => $tiendaModel->listarKardex($productoId, $desde, $hasta),
                'consistencia' => $tiendaModel->verificarConsistencia($productoId),
                'compras'      => $tiendaModel->listarCompras(30),
            ]);
        });
    }
}
