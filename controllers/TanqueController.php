<?php
/**
 * Controlador de tanques, surtidores y mangueras.
 */

declare(strict_types=1);

class TanqueController extends BaseController
{
    public function listar(): never
    {
        $this->execute('TanqueController::listar', function (): void {
            $this->requireAuth();
            $paramModel = new ParametroModel();
            $umbral = (float) $paramModel->obtenerValor('alerta_stock_tanque_pct', '20');

            Response::ok('Infraestructura cargada.', [
                'tanques'      => (new TanqueModel())->listarTodos($umbral),
                'surtidores'   => (new SurtidorModel())->listarSurtidores(),
                'mangueras'    => (new SurtidorModel())->listarMangueras(false),
                'combustibles' => (new CombustibleModel())->listarActivos(),
                'umbral'       => $umbral,
            ]);
        });
    }

    public function guardarTanque(): never
    {
        $this->execute('TanqueController::guardarTanque', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $id = !empty($input['id']) ? (int) $input['id'] : null;
            $codigo = strtoupper(Validator::limpiarTexto($input['codigo'] ?? '', 20));
            $nombre = Validator::limpiarTexto($input['nombre'] ?? '', 80);
            $combustibleId = (int) ($input['combustible_id'] ?? 0);
            $capacidad = (float) ($input['capacidad_galones'] ?? 0);
            $stock = (float) ($input['stock_actual'] ?? 0);
            $alerta = (float) ($input['alerta_minima_pct'] ?? 20);
            $activo = isset($input['activo']) ? (int) $input['activo'] : 1;

            if ($codigo === '' || $nombre === '' || $combustibleId <= 0 || $capacidad <= 0) {
                throw new InvalidArgumentException('Complete código, nombre, combustible y capacidad positiva.');
            }
            if ($stock < 0 || $stock > $capacidad) {
                throw new InvalidArgumentException('El stock inicial debe estar entre 0 y la capacidad del tanque.');
            }

            $resId = (new TanqueModel())->guardar($id, [
                'codigo'            => $codigo,
                'nombre'            => $nombre,
                'combustible_id'    => $combustibleId,
                'capacidad_galones' => $capacidad,
                'stock_actual'      => $stock,
                'alerta_minima_pct' => $alerta,
                'activo'            => $activo,
            ], (int) $user['id']);

            (new AuditoriaModel())->registrar((int) $user['id'], $id ? 'EDITAR_TANQUE' : 'CREAR_TANQUE', 'tanques', $resId, [
                'codigo' => $codigo,
            ]);

            Response::ok('Tanque guardado correctamente.', ['id' => $resId]);
        });
    }

    public function guardarSurtidor(): never
    {
        $this->execute('TanqueController::guardarSurtidor', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $id = !empty($input['id']) ? (int) $input['id'] : null;
            $codigo = strtoupper(Validator::limpiarTexto($input['codigo'] ?? '', 20));
            $nombre = Validator::limpiarTexto($input['nombre'] ?? '', 60);
            $isla = Validator::limpiarTexto($input['isla'] ?? '', 30);
            $activo = isset($input['activo']) ? (int) $input['activo'] : 1;

            if ($codigo === '' || $nombre === '' || $isla === '') {
                throw new InvalidArgumentException('Complete código, nombre e isla del surtidor.');
            }

            $resId = (new SurtidorModel())->guardarSurtidor($id, compact('codigo', 'nombre', 'isla', 'activo'));
            (new AuditoriaModel())->registrar((int) $user['id'], 'GUARDAR_SURTIDOR', 'surtidores', $resId, ['codigo' => $codigo]);
            Response::ok('Surtidor guardado correctamente.', ['id' => $resId]);
        });
    }

    public function guardarManguera(): never
    {
        $this->execute('TanqueController::guardarManguera', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $id = !empty($input['id']) ? (int) $input['id'] : null;
            $surtidorId = (int) ($input['surtidor_id'] ?? 0);
            $tanqueId = (int) ($input['tanque_id'] ?? 0);
            $combustibleId = (int) ($input['combustible_id'] ?? 0);
            $numeroManguera = (int) ($input['numero_manguera'] ?? 1);
            $codigo = strtoupper(Validator::limpiarTexto($input['codigo'] ?? '', 25));
            $contometro = (float) ($input['contometro_actual'] ?? 0);
            $activo = isset($input['activo']) ? (int) $input['activo'] : 1;

            if ($surtidorId <= 0 || $tanqueId <= 0 || $combustibleId <= 0 || $codigo === '') {
                throw new InvalidArgumentException('Complete todos los campos obligatorios de la manguera.');
            }
            if ($contometro < 0) {
                throw new InvalidArgumentException('El contómetro no puede ser negativo.');
            }

            $resId = (new SurtidorModel())->guardarManguera($id, [
                'surtidor_id'       => $surtidorId,
                'tanque_id'         => $tanqueId,
                'combustible_id'    => $combustibleId,
                'numero_manguera'   => $numeroManguera,
                'codigo'            => $codigo,
                'contometro_actual' => $contometro,
                'activo'            => $activo,
            ], (int) $user['id']);

            (new AuditoriaModel())->registrar((int) $user['id'], 'GUARDAR_MANGUERA', 'mangueras', $resId, ['codigo' => $codigo]);
            Response::ok('Manguera guardada correctamente.', ['id' => $resId]);
        });
    }
}
