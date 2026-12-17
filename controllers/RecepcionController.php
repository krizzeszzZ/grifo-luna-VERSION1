<?php
/**
 * Controlador de recepciones de cisterna (guía de remisión vs. varillaje).
 */

declare(strict_types=1);

class RecepcionController extends BaseController
{
    public function listar(): never
    {
        $this->execute('RecepcionController::listar', function (): void {
            $this->requireRoles(['admin', 'supervisor']);
            $umbral = (float) (new ParametroModel())->obtenerValor('alerta_stock_tanque_pct', '20');

            Response::ok('Recepciones cargadas.', [
                'recepciones' => (new RecepcionModel())->listar(60),
                'tanques'     => (new TanqueModel())->listarTodos($umbral),
            ]);
        });
    }

    public function registrar(): never
    {
        $this->execute('RecepcionController::registrar', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $tanqueId = (int) ($input['tanque_id'] ?? 0);
            $provNombre = Validator::limpiarTexto($input['proveedor_nombre'] ?? '', 140);
            $provRuc = trim((string) ($input['proveedor_ruc'] ?? ''));
            $guia = strtoupper(Validator::limpiarTexto($input['guia_remision'] ?? '', 30));
            $fecha = str_replace('T', ' ', trim((string) ($input['fecha_recepcion'] ?? date('Y-m-d H:i:s'))));
            if (strlen($fecha) === 16) {
                $fecha .= ':00';
            }

            $galonesGuia = (float) ($input['galones_guia'] ?? 0);
            $varIni = (float) ($input['varillaje_inicial'] ?? 0);
            $varFin = (float) ($input['varillaje_final'] ?? 0);
            $obs = Validator::limpiarTexto($input['observaciones'] ?? '', 255);

            if ($tanqueId <= 0 || $provNombre === '' || $guia === '') {
                throw new InvalidArgumentException('Complete tanque, proveedor y número de guía de remisión.');
            }
            if (!Validator::validarRuc($provRuc)) {
                throw new InvalidArgumentException('El RUC del proveedor debe tener 11 dígitos válidos.');
            }
            if ($galonesGuia <= 0 || $varIni < 0 || $varFin <= $varIni) {
                throw new InvalidArgumentException('Verifique los galones de guía y que el varillaje final sea mayor al inicial.');
            }

            $res = (new RecepcionModel())->registrar([
                'tanque_id'         => $tanqueId,
                'proveedor_nombre'  => $provNombre,
                'proveedor_ruc'     => $provRuc,
                'guia_remision'     => $guia,
                'fecha_recepcion'   => $fecha,
                'galones_guia'      => $galonesGuia,
                'varillaje_inicial' => $varIni,
                'varillaje_final'   => $varFin,
                'observaciones'     => $obs,
            ], (int) $user['id']);

            Response::ok('Recepción de cisterna registrada y stock actualizado según varillaje.', $res);
        });
    }
}
