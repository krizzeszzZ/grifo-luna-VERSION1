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
            $stock = (int) ($input['stock_actual'] ?? 0);
            $stockMin = (int) ($input['stock_minimo'] ?? 5);
            $afectId = !empty($input['tipo_afectacion_id']) ? (int) $input['tipo_afectacion_id'] : null;
            $activo = isset($input['activo']) ? (int) $input['activo'] : 1;

            if ($codigo === '' || $nombre === '' || $categoria === '' || $precio <= 0 || $stock < 0) {
                throw new InvalidArgumentException('Complete código, nombre, categoría, precio positivo y stock no negativo.');
            }

            $resId = (new TiendaModel())->guardarProducto($id, [
                'codigo'             => $codigo,
                'nombre'             => $nombre,
                'categoria'          => $categoria,
                'precio_venta'       => $precio,
                'stock_actual'       => $stock,
                'stock_minimo'       => $stockMin,
                'tipo_afectacion_id' => $afectId,
                'activo'             => $activo,
            ], (int) $user['id']);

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
}
