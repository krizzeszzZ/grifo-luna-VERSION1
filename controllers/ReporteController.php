<?php
/**
 * Controlador de reportes operativos y bitácora de auditoría.
 */

declare(strict_types=1);

class ReporteController extends BaseController
{
    public function general(): never
    {
        $this->execute('ReporteController::general', function (): void {
            $this->requireRoles(['admin', 'supervisor']);
            $desde = Validator::validarFecha($_GET['desde'] ?? null) ? $_GET['desde'] : date('Y-m-d', strtotime('-15 days'));
            $hasta = Validator::validarFecha($_GET['hasta'] ?? null) ? $_GET['hasta'] : date('Y-m-d');

            $dash = (new DashboardModel())->obtenerResumen([
                'desde' => $desde,
                'hasta' => $hasta,
            ]);

            Response::ok('Reporte generado.', $dash);
        });
    }

    public function auditoria(): never
    {
        $this->execute('ReporteController::auditoria', function (): void {
            $this->requireRoles(['admin']);
            Response::ok('Auditoría cargada.', [
                'auditoria' => (new AuditoriaModel())->listarRecientes(100),
            ]);
        });
    }
}
