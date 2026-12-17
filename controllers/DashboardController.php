<?php
/**
 * Controlador del Dashboard SPA.
 */

declare(strict_types=1);

class DashboardController extends BaseController
{
    public function index(): never
    {
        if (!Session::isAuthenticated()) {
            header('Location: ' . BASE_URL . '/login');
            exit;
        }

        $user = Session::user();
        $csrfToken = Csrf::token();
        require BASE_PATH . '/views/dashboard.php';
        exit;
    }

    public function datos(): never
    {
        $this->execute('DashboardController::datos', function (): void {
            $this->requireAuth();

            $desde = Validator::validarFecha($_GET['desde'] ?? null)
                ? $_GET['desde']
                : date('Y-m-d', strtotime('-7 days'));
            $hasta = Validator::validarFecha($_GET['hasta'] ?? null)
                ? $_GET['hasta']
                : date('Y-m-d');

            $filtros = [
                'desde'          => $desde,
                'hasta'          => $hasta,
                'combustible_id' => $_GET['combustible_id'] ?? null,
                'turno_id'       => $_GET['turno_id'] ?? null,
            ];

            $datos = (new DashboardModel())->obtenerResumen($filtros);
            Response::ok('Datos del dashboard cargados.', $datos);
        });
    }
}
