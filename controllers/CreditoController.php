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
            Response::ok('Clientes de crédito cargados.', [
                'creditos' => (new CreditoModel())->listarClientesCredito(),
                'clientes' => (new ClienteModel())->listar(''),
                'vales'    => (new ValeModel())->listar(null, null),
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
            $liberarSaldo = isset($input['liberar_saldo']) ? (bool) $input['liberar_saldo'] : true;

            if ($ccId <= 0) {
                throw new InvalidArgumentException('Seleccione el cliente de crédito a facturar.');
            }

            $res = (new ValeModel())->facturarQuincena($ccId, $periodo !== '' ? $periodo : null, $liberarSaldo, (int) $user['id']);
            Response::ok('Factura quincenal emitida agrupando los vales pendientes.', $res);
        });
    }
}
