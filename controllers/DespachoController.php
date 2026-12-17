<?php
/**
 * Controlador de despachos de combustible (pantalla operativa del grifero).
 */

declare(strict_types=1);

class DespachoController extends BaseController
{
    public function inicial(): never
    {
        $this->execute('DespachoController::inicial', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'grifero']);
            $turnoModel = new TurnoModel();
            $turno = $turnoModel->obtenerActivo();
            $asignaciones = $turno ? $turnoModel->listarAsignaciones((int) $turno['id']) : [];
            $mangueras = (new SurtidorModel())->listarMangueras(true);
            $precios = (new PrecioModel())->listarVigentesActuales();
            $clientes = (new ClienteModel())->listar('');
            $creditos = (new CreditoModel())->listarClientesCredito();
            $afectacion = (new ParametroModel())->obtenerAfectacionPorDefecto();
            $despachos = $turno ? (new DespachoModel())->listar((int) $turno['id'], 30) : [];

            Response::ok('Datos de despacho cargados.', [
                'turno_activo' => $turno,
                'asignaciones' => $asignaciones,
                'mangueras'    => $mangueras,
                'precios'      => $precios,
                'clientes'     => $clientes,
                'creditos'     => $creditos,
                'afectacion'   => $afectacion,
                'despachos'    => $despachos,
            ]);
        });
    }

    public function listar(): never
    {
        $this->execute('DespachoController::listar', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'grifero']);
            $turnoId = !empty($_GET['turno_id']) ? (int) $_GET['turno_id'] : null;
            Response::ok('Despachos listados.', [
                'despachos' => (new DespachoModel())->listar($turnoId, 80),
            ]);
        });
    }

    public function registrar(): never
    {
        $this->execute('DespachoController::registrar', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor', 'grifero']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $mangueraId = (int) ($input['manguera_id'] ?? 0);
            if ($mangueraId <= 0) {
                throw new InvalidArgumentException('Seleccione una manguera.');
            }

            $res = (new DespachoModel())->registrar($input, (int) $user['id'], (string) $user['rol_codigo']);
            Response::ok('Despacho registrado correctamente.', $res);
        });
    }
}
