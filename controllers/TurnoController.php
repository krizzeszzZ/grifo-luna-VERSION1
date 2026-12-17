<?php
/**
 * Controlador de turnos: apertura con lecturas iniciales, detalle, arqueo y cierre.
 */

declare(strict_types=1);

class TurnoController extends BaseController
{
    public function activo(): never
    {
        $this->execute('TurnoController::activo', function (): void {
            $this->requireAuth();
            $turno = (new TurnoModel())->obtenerActivo();
            Response::ok('Estado de turno obtenido.', ['turno' => $turno]);
        });
    }

    public function listar(): never
    {
        $this->execute('TurnoController::listar', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'grifero']);
            $turnoModel = new TurnoModel();

            Response::ok('Turnos cargados.', [
                'turnos'     => $turnoModel->listar(30),
                'activo'     => $turnoModel->obtenerActivo(),
                'griferos'   => (new UsuarioModel())->listarGriferosActivos(),
                'surtidores' => (new SurtidorModel())->listarSurtidores(),
                'mangueras'  => (new SurtidorModel())->listarMangueras(true),
            ]);
        });
    }

    public function detalle(): never
    {
        $this->execute('TurnoController::detalle', function (): void {
            $this->requireRoles(['admin', 'supervisor', 'grifero']);
            $turnoId = (int) ($_GET['id'] ?? 0);
            if ($turnoId <= 0) {
                throw new InvalidArgumentException('ID de turno inválido.');
            }
            $detalle = (new TurnoModel())->obtenerDetalle($turnoId);
            Response::ok('Detalle de turno cargado.', $detalle);
        });
    }

    public function abrir(): never
    {
        $this->execute('TurnoController::abrir', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $fecha = trim((string) ($input['fecha'] ?? date('Y-m-d')));
            $numTurno = (int) ($input['numero_turno'] ?? 1);
            $asignaciones = $input['asignaciones'] ?? [];
            $lecturas = $input['lecturas_iniciales'] ?? [];
            $obs = Validator::limpiarTexto($input['observaciones'] ?? '', 255);

            if (!Validator::validarFecha($fecha) || $numTurno < 1 || $numTurno > 3) {
                throw new InvalidArgumentException('Fecha o número de turno inválido (1, 2 o 3).');
            }
            if (!is_array($asignaciones) || empty($asignaciones)) {
                throw new InvalidArgumentException('Asigne al menos un grifero a un surtidor.');
            }

            $turnoId = (new TurnoModel())->abrirTurno([
                'fecha'              => $fecha,
                'numero_turno'       => $numTurno,
                'asignaciones'       => $asignaciones,
                'lecturas_iniciales' => $lecturas,
                'observaciones'      => $obs,
            ], (int) $user['id']);

            Response::ok('Turno abierto correctamente con lecturas iniciales registradas.', ['turno_id' => $turnoId]);
        });
    }

    public function cerrar(): never
    {
        $this->execute('TurnoController::cerrar', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $turnoId = (int) ($input['turno_id'] ?? 0);
            $lecturas = $input['lecturas_finales'] ?? [];
            $varillajes = $input['varillajes'] ?? [];
            $arqueos = $input['arqueos'] ?? [];
            $obs = Validator::limpiarTexto($input['observaciones'] ?? '', 255);

            if ($turnoId <= 0 || !is_array($lecturas) || empty($lecturas)) {
                throw new InvalidArgumentException('Debe ingresar las lecturas finales de todas las mangueras.');
            }
            if (!is_array($varillajes) || empty($varillajes)) {
                throw new InvalidArgumentException('Debe ingresar el varillaje de cierre de todos los tanques activos.');
            }

            $res = (new TurnoModel())->cerrarTurno($turnoId, $lecturas, $varillajes, $arqueos, $obs, (int) $user['id']);
            Response::ok('Turno cerrado, contómetros y arqueo de caja registrados.', $res);
        });
    }
}
