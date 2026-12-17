<?php
/**
 * Controlador de comprobantes electrónicos y notas de crédito.
 */

declare(strict_types=1);

class ComprobanteController extends BaseController
{
    public function listar(): never
    {
        $this->execute('ComprobanteController::listar', function (): void {
            $this->requireAuth();
            $filtros = [
                'tipo'   => $_GET['tipo'] ?? '',
                'estado' => $_GET['estado'] ?? '',
                'desde'  => $_GET['desde'] ?? '',
                'hasta'  => $_GET['hasta'] ?? '',
            ];
            Response::ok('Comprobantes listados.', [
                'comprobantes' => (new ComprobanteModel())->listar($filtros),
                'series'       => (new ComprobanteModel())->listarSeries(),
            ]);
        });
    }

    public function detalle(): never
    {
        $this->execute('ComprobanteController::detalle', function (): void {
            $this->requireAuth();
            $id = (int) ($_GET['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('ID de comprobante inválido.');
            }
            Response::ok('Detalle de comprobante.', (new ComprobanteModel())->obtenerDetalle($id));
        });
    }

    public function anular(): never
    {
        $this->execute('ComprobanteController::anular', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $compId = (int) ($input['comprobante_id'] ?? 0);
            $motivoCod = Validator::limpiarTexto($input['motivo_codigo'] ?? '01', 2);
            $motivoDesc = Validator::limpiarTexto($input['motivo_descripcion'] ?? '', 220);

            if ($compId <= 0 || $motivoDesc === '') {
                throw new InvalidArgumentException('Indique el comprobante y el motivo de la nota de crédito.');
            }

            $res = (new ComprobanteModel())->anularConNotaCredito($compId, $motivoCod, $motivoDesc, (int) $user['id']);
            Response::ok('Comprobante anulado mediante Nota de Crédito.', $res);
        });
    }
}
