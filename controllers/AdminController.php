<?php
/**
 * Controlador administrativo: usuarios, clientes, parámetros del sistema (IGV/umbrales) y series.
 */

declare(strict_types=1);

class AdminController extends BaseController
{
    public function catalogos(): never
    {
        $this->execute('AdminController::catalogos', function (): void {
            $this->requireRoles(['admin']);
            $paramModel = new ParametroModel();
            Response::ok('Catálogos de administración cargados.', [
                'roles'           => (new UsuarioModel())->listarRoles(),
                'tipos_documento' => (new ClienteModel())->listarTiposDocumento(),
                'afectaciones'    => $paramModel->listarAfectacionesIgv(),
                'parametros'      => $paramModel->obtenerTodos(),
                'series'          => (new ComprobanteModel())->listarSeries(),
            ]);
        });
    }

    public function listarUsuarios(): never
    {
        $this->execute('AdminController::listarUsuarios', function (): void {
            $this->requireRoles(['admin']);
            Response::ok('Usuarios cargados.', [
                'usuarios' => (new UsuarioModel())->listarTodos(),
                'roles'    => (new UsuarioModel())->listarRoles(),
            ]);
        });
    }

    public function guardarUsuario(): never
    {
        $this->execute('AdminController::guardarUsuario', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $id = !empty($input['id']) ? (int) $input['id'] : null;
            $rolId = (int) ($input['rol_id'] ?? 0);
            $username = strtolower(Validator::limpiarTexto($input['username'] ?? '', 50));
            $nombre = Validator::limpiarTexto($input['nombre_completo'] ?? '', 120);
            $dni = trim((string) ($input['dni'] ?? ''));
            $password = (string) ($input['password'] ?? '');
            $activo = isset($input['activo']) ? (int) $input['activo'] : 1;

            if ($rolId <= 0 || $nombre === '' || !Validator::validarDni($dni)) {
                throw new InvalidArgumentException('Verifique rol, nombre completo y DNI de 8 dígitos.');
            }
            if (!$id && ($username === '' || strlen($password) < 6)) {
                throw new InvalidArgumentException('Para un usuario nuevo ingrese username y contraseña (mínimo 6 caracteres).');
            }
            if ($id && $password !== '' && strlen($password) < 6) {
                throw new InvalidArgumentException('La nueva contraseña debe tener al menos 6 caracteres.');
            }

            $usuarioModel = new UsuarioModel();
            if ($id) {
                $usuarioModel->actualizar($id, [
                    'rol_id'          => $rolId,
                    'nombre_completo' => $nombre,
                    'dni'             => $dni,
                    'password'        => $password,
                    'activo'          => $activo,
                ]);
                $resId = $id;
            } else {
                $resId = $usuarioModel->crear([
                    'rol_id'          => $rolId,
                    'username'        => $username,
                    'password'        => $password,
                    'nombre_completo' => $nombre,
                    'dni'             => $dni,
                    'activo'          => $activo,
                ]);
            }

            (new AuditoriaModel())->registrar((int) $user['id'], $id ? 'EDITAR_USUARIO' : 'CREAR_USUARIO', 'usuarios', $resId, [
                'rol_id' => $rolId,
                'activo' => $activo,
            ]);

            Response::ok('Usuario guardado correctamente.', ['id' => $resId]);
        });
    }

    public function listarClientes(): never
    {
        $this->execute('AdminController::listarClientes', function (): void {
            $this->requireAuth();
            $q = Validator::limpiarTexto($_GET['q'] ?? '', 80);
            Response::ok('Clientes cargados.', [
                'clientes'        => (new ClienteModel())->listar($q),
                'tipos_documento' => (new ClienteModel())->listarTiposDocumento(),
            ]);
        });
    }

    public function guardarCliente(): never
    {
        $this->execute('AdminController::guardarCliente', function (): void {
            $user = $this->requireRoles(['admin', 'supervisor', 'grifero', 'cajero_tienda']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $id = !empty($input['id']) ? (int) $input['id'] : null;
            $tipoDocId = (int) ($input['tipo_documento_id'] ?? 1);
            $numDoc = trim((string) ($input['numero_documento'] ?? ''));
            $nombre = Validator::limpiarTexto($input['razon_social_nombre'] ?? '', 160);
            $direccion = Validator::limpiarTexto($input['direccion'] ?? '', 220);
            $telefono = Validator::limpiarTexto($input['telefono'] ?? '', 20);
            $email = Validator::limpiarTexto($input['email'] ?? '', 120);
            $activo = isset($input['activo']) ? (int) $input['activo'] : 1;

            if ($nombre === '' || $numDoc === '') {
                throw new InvalidArgumentException('Complete el número de documento y nombre/razón social.');
            }

            $clienteModel = new ClienteModel();
            $tipos = $clienteModel->listarTiposDocumento();
            $codigoSunat = '';
            foreach ($tipos as $t) {
                if ((int) $t['id'] === $tipoDocId) {
                    $codigoSunat = $t['codigo'];
                    break;
                }
            }

            if ($codigoSunat === '' || !Validator::validarDocumentoPorTipo($codigoSunat, $numDoc)) {
                throw new InvalidArgumentException('El número de documento no cumple el formato SUNAT (DNI 8 dígitos o RUC 11 dígitos válido).');
            }

            $resId = $clienteModel->guardar($id, [
                'tipo_documento_id'   => $tipoDocId,
                'numero_documento'    => $numDoc,
                'razon_social_nombre' => $nombre,
                'direccion'           => $direccion,
                'telefono'            => $telefono,
                'email'               => $email,
                'activo'              => $activo,
            ], (int) $user['id']);

            Response::ok('Cliente guardado correctamente.', ['id' => $resId]);
        });
    }

    public function guardarParametros(): never
    {
        $this->execute('AdminController::guardarParametros', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $paramModel = new ParametroModel();

            $afectId = (int) ($input['tipo_afectacion_igv_defecto'] ?? 1);
            $nuevaAfect = $paramModel->obtenerAfectacionPorId($afectId);
            if (!$nuevaAfect) {
                throw new InvalidArgumentException('Tipo de afectación IGV inválido.');
            }
            $anteriorId = (int) $paramModel->obtenerValor('tipo_afectacion_igv_defecto', '1');
            $anteriorAfect = $paramModel->obtenerAfectacionPorId($anteriorId);

            $umbral = (float) ($input['alerta_stock_tanque_pct'] ?? 20);
            if ($umbral < 5 || $umbral > 80) {
                throw new InvalidArgumentException('El umbral de alerta de tanque debe estar entre 5% y 80%.');
            }

            $paramModel->actualizar('tipo_afectacion_igv_defecto', (string) $afectId, (int) $user['id']);
            $paramModel->actualizar('alerta_stock_tanque_pct', (string) $umbral, (int) $user['id']);

            if (!empty($input['nombre_empresa'])) {
                $paramModel->actualizar('nombre_empresa', Validator::limpiarTexto($input['nombre_empresa'], 120), (int) $user['id']);
            }
            if (!empty($input['direccion_empresa'])) {
                $paramModel->actualizar('direccion_empresa', Validator::limpiarTexto($input['direccion_empresa'], 220), (int) $user['id']);
            }

            $auditoria = new AuditoriaModel();
            if ($anteriorId !== $afectId) {
                $auditoria->registrar((int) $user['id'], 'CAMBIAR_ZONA_OPERACION', 'parametros_sistema', 'tipo_afectacion_igv_defecto', [
                    'valor_anterior' => [
                        'id'     => $anteriorId,
                        'nombre' => $anteriorAfect['nombre'] ?? (string) $anteriorId,
                    ],
                    'valor_nuevo' => [
                        'id'     => $afectId,
                        'nombre' => $nuevaAfect['nombre'],
                    ],
                ]);
            }

            $auditoria->registrar((int) $user['id'], 'ACTUALIZAR_PARAMETROS', 'parametros_sistema', '1', [
                'tipo_afectacion_igv_defecto' => $afectId,
                'alerta_stock_tanque_pct'     => $umbral,
            ]);

            Response::ok('Parámetros del sistema actualizados.');
        });
    }

    public function guardarSerie(): never
    {
        $this->execute('AdminController::guardarSerie', function (): void {
            $user = $this->requireRoles(['admin']);
            $this->requireMethod('POST');
            $this->requireCsrf();

            $input = $this->getJsonInput();
            $id = !empty($input['id']) ? (int) $input['id'] : null;
            $tipo = (string) ($input['tipo_comprobante'] ?? 'BOLETA');
            $serie = (string) ($input['serie'] ?? '');
            $corr = (int) ($input['correlativo_actual'] ?? 0);
            $afectado = !empty($input['tipo_doc_afectado']) ? (string) $input['tipo_doc_afectado'] : null;
            $activo = isset($input['activo']) ? (int) $input['activo'] : 1;

            $resId = (new ComprobanteModel())->guardarSerie($id, $tipo, $serie, $corr, $afectado, $activo);
            (new AuditoriaModel())->registrar((int) $user['id'], 'GUARDAR_SERIE', 'series_comprobante', $resId, [
                'serie' => $serie,
            ]);
            Response::ok('Serie actualizada correctamente.', ['id' => $resId]);
        });
    }
}
