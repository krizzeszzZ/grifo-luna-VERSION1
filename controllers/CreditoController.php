<?php
/**
 * Controlador de clientes de crédito, placas autorizadas, vales y facturación quincenal.
 */

declare(strict_types=1);

class CreditoController extends BaseController
{
    public function listar(): never
    {
        $this->execute('CreditoController::listar', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'grifero']);
            $creditoModel = new CreditoModel();
            Response::ok('Clientes de crédito cargados.', [
                'creditos'            => $creditoModel->listarClientesCredito(),
                'clientes'            => (new ClienteModel())->listar(''),
                'vales'               => (new ValeModel())->listar(null, null),
                'facturas_pendientes' => $creditoModel->listarFacturasPendientes(null),
                'pagos'               => $creditoModel->listarPagos(null, 100),
            ]);
        });
    }

    public function guardarClienteCredito(): never
    {
        $this->execute('CreditoController::guardarClienteCredito', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $id = !empty($input['id']) ? (int) $input['id'] : null;
            $clienteId = (int) ($input['cliente_id'] ?? 0);
            $limite = (float) ($input['limite_credito'] ?? 0);
            $dias = (int) ($input['dias_credito'] ?? 15);
            $activo = isset($input['activo']) ? (int) $input['activo'] : 1;

            if ($clienteId <= 0 || $limite <= 0 || $dias <= 0) {
                throw new InvalidArgumentException('Seleccione un cliente con RUC e ingrese límite y días positivos.');
            }

            $resId = (new CreditoModel())->guardarClienteCredito($id, $clienteId, $limite, $dias, $activo, (int) $user['id']);
            (new AuditoriaModel())->registrar((int) $user['id'], 'GUARDAR_CREDITO', 'clientes_credito', $resId, [
                'limite_credito' => $limite,
            ]);

            Response::ok('Línea de crédito guardada correctamente.', ['id' => $resId]);
        });
    }

    public function agregarPlaca(): never
    {
        $this->execute('CreditoController::agregarPlaca', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $ccId = (int) ($input['cliente_credito_id'] ?? 0);
            $placa = (string) ($input['placa'] ?? '');
            $vehiculo = Validator::limpiarTexto($input['vehiculo_descripcion'] ?? '', 100);
            $conductor = Validator::limpiarTexto($input['conductor_habitual'] ?? '', 100);

            if ($ccId <= 0 || trim($placa) === '') {
                throw new InvalidArgumentException('Seleccione un cliente de crédito e ingrese la placa.');
            }

            $id = (new CreditoModel())->agregarPlaca($ccId, $placa, $vehiculo, $conductor, (int) $user['id']);
            (new AuditoriaModel())->registrar((int) $user['id'], 'AUTORIZAR_PLACA', 'placas_autorizadas', $id, [
                'cliente_credito_id' => $ccId,
                'placa'              => Validator::normalizarPlaca($placa),
            ]);

            Response::ok('Placa autorizada registrada.', ['id' => $id]);
        });
    }

    public function cambiarEstadoPlaca(): never
    {
        $this->execute('CreditoController::cambiarEstadoPlaca', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $id = (int) ($input['id'] ?? 0);
            $activo = (int) ($input['activo'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('ID de placa inválido.');
            }

            (new CreditoModel())->cambiarEstadoPlaca($id, $activo, (int) $user['id']);
            Response::ok('Estado de placa actualizado.');
        });
    }

    public function validarPlaca(): never
    {
        $this->execute('CreditoController::validarPlaca', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'grifero']);
            $placa = (string) ($_GET['placa'] ?? '');
            $ccId = !empty($_GET['cliente_credito_id']) ? (int) $_GET['cliente_credito_id'] : null;

            if (trim($placa) === '') {
                throw new InvalidArgumentException('Ingrese una placa para validar.');
            }

            $aut = (new CreditoModel())->buscarAutorizacionPorPlaca($placa, $ccId);
            if (!$aut) {
                Response::error('La placa no está autorizada para crédito.', 404);
            }

            Response::ok('Placa autorizada.', ['autorizacion' => $aut]);
        });
    }

    public function listarVales(): never
    {
        $this->execute('CreditoController::listarVales', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'grifero']);
            $ccId = !empty($_GET['cliente_credito_id']) ? (int) $_GET['cliente_credito_id'] : null;
            $estado = !empty($_GET['estado']) ? (string) $_GET['estado'] : null;

            Response::ok('Vales listados.', [
                'vales' => (new ValeModel())->listar($ccId, $estado),
            ]);
        });
    }

    public function facturarQuincena(): never
    {
        $this->execute('CreditoController::facturarQuincena', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $ccId = (int) ($input['cliente_credito_id'] ?? 0);
            $periodo = Validator::limpiarTexto($input['periodo_quincena'] ?? '', 20);

            if ($ccId <= 0) {
                throw new InvalidArgumentException('Seleccione el cliente de crédito a facturar.');
            }

            $res = (new ValeModel())->facturarQuincena($ccId, $periodo !== '' ? $periodo : null, (int) $user['id']);
            Response::ok('Factura quincenal emitida agrupando los vales pendientes.', $res);
        });
    }

    public function pagar(): never
    {
        $this->execute('CreditoController::pagar', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $comprobanteId = (int) ($input['comprobante_id'] ?? 0);
            $monto = (float) ($input['monto'] ?? 0);
            $medioPago = (string) ($input['medio_pago'] ?? 'EFECTIVO');
            $numOp = isset($input['numero_operacion']) ? (string) $input['numero_operacion'] : null;

            if ($comprobanteId <= 0 || $monto <= 0) {
                throw new InvalidArgumentException('Seleccione la factura e ingrese un monto de pago mayor a cero.');
            }

            $res = (new CreditoModel())->registrarPago($comprobanteId, $monto, $medioPago, $numOp, (int) $user['id']);
            Response::ok('Pago de crédito registrado correctamente.', $res);
        });
    }
}
