<?php
/**
 * Controlador de precios históricos de combustible.
 */

declare(strict_types=1);

class PrecioController extends BaseController
{
    public function listar(): never
    {
        $this->execute('PrecioController::listar', function (): void {
            $this->requireAuth();
            $precioModel = new PrecioModel();
            $combModel = new CombustibleModel();

            Response::ok('Precios obtenidos.', [
                'vigentes'     => $precioModel->listarVigentesActuales(),
                'historial'    => $precioModel->listarHistorial(60),
                'combustibles' => $combModel->listarActivos(),
            ]);
        });
    }

    public function crear(): never
    {
        $this->execute('PrecioController::crear', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $combustibleId = (int) ($input['combustible_id'] ?? 0);
            $precio = (float) ($input['precio_galon'] ?? 0);
            $vigenteDesde = trim((string) ($input['vigente_desde'] ?? date('Y-m-d H:i:s')));
            $vigenteDesde = str_replace('T', ' ', $vigenteDesde);
            if (strlen($vigenteDesde) === 16) {
                $vigenteDesde .= ':00';
            }

            if ($combustibleId <= 0 || $precio <= 0) {
                throw new InvalidArgumentException('Seleccione un combustible e ingrese un precio por galón mayor a cero.');
            }
            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $vigenteDesde);
            if (!$dt || $dt->format('Y-m-d H:i:s') !== $vigenteDesde) {
                throw new InvalidArgumentException('Formato de fecha y hora de vigencia inválido.');
            }

            $precioModel = new PrecioModel();
            $res = $precioModel->crear($combustibleId, $precio, $vigenteDesde, (int) $user['id']);

            (new AuditoriaModel())->registrar((int) $user['id'], 'CREAR_PRECIO', 'precios_combustible', $res['id'], [
                'combustible_id'         => $combustibleId,
                'precio_anterior'        => $res['precio_anterior'],
                'precio_nuevo'           => $res['precio_nuevo'],
                'vigente_desde_anterior' => $res['vigente_desde_anterior'],
                'vigente_desde'          => $vigenteDesde,
            ]);

            Response::ok('Nuevo precio registrado en el historial.', ['id' => $res['id']]);
        });
    }
}
