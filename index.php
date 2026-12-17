<?php
/**
 * Front Controller / Router único de GRIFO LUNA.
 * Funciona tanto bajo subdirectorio (/kaquino, /Grifo_Luna) como en raíz.
 */

declare(strict_types=1);

define('BASE_PATH', __DIR__);

$configFile = BASE_PATH . '/config/config.php';
if (!file_exists($configFile)) {
    http_response_code(500);
    echo 'Falta configurar config/config.php. Copie config/config.example.php a config/config.php.';
    exit;
}
require_once $configFile;
require_once BASE_PATH . '/config/Database.php';

// Detección segura de BASE_URL (nunca termina en "/")
$customBase = defined('BASE_URL_CUSTOM') ? trim((string) BASE_URL_CUSTOM) : '';
if ($customBase !== '') {
    $resolvedBase = rtrim($customBase, '/');
} else {
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $resolvedBase = ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '\\')
        ? ''
        : rtrim($scriptDir, '/');
}
define('BASE_URL', $resolvedBase);

// Autocarga de clases MVC
spl_autoload_register(static function (string $className): void {
    $dirs = [
        BASE_PATH . '/controllers/',
        BASE_PATH . '/models/',
        BASE_PATH . '/helpers/',
        BASE_PATH . '/config/',
    ];
    foreach ($dirs as $dir) {
        $file = $dir . $className . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});

Session::init();

// Determinar ruta solicitada (?route=... o URI limpia)
$route = $_GET['route'] ?? '';
if ($route === '') {
    $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (BASE_URL !== '' && str_starts_with($reqPath, BASE_URL)) {
        $reqPath = substr($reqPath, strlen(BASE_URL));
    }
    $route = trim($reqPath, '/');
}
$route = trim((string) $route, '/');

// Mapeo de rutas: [Controlador, Método]
$routes = [
    // Vistas HTML
    ''                                 => [AuthController::class, 'showLogin'],
    'login'                            => [AuthController::class, 'showLogin'],
    'dashboard'                        => [DashboardController::class, 'index'],

    // Autenticación
    'api/auth/login'                   => [AuthController::class, 'login'],
    'api/auth/logout'                  => [AuthController::class, 'logout'],
    'api/auth/me'                      => [AuthController::class, 'me'],

    // Dashboard y reportes
    'api/dashboard'                    => [DashboardController::class, 'datos'],
    'api/reportes/general'             => [ReporteController::class, 'general'],
    'api/reportes/auditoria'           => [ReporteController::class, 'auditoria'],

    // Precios históricos
    'api/precios'                      => [PrecioController::class, 'listar'],
    'api/precios/crear'                => [PrecioController::class, 'crear'],

    // Tanques, surtidores y mangueras
    'api/tanques'                      => [TanqueController::class, 'listar'],
    'api/tanques/kardex'               => [TanqueController::class, 'kardex'],
    'api/tanques/guardar'              => [TanqueController::class, 'guardarTanque'],
    'api/surtidores/guardar'           => [TanqueController::class, 'guardarSurtidor'],
    'api/mangueras/guardar'            => [TanqueController::class, 'guardarManguera'],

    // Recepción de cisterna
    'api/recepciones'                  => [RecepcionController::class, 'listar'],
    'api/recepciones/registrar'        => [RecepcionController::class, 'registrar'],

    // Turnos, lecturas y arqueo
    'api/turnos'                       => [TurnoController::class, 'listar'],
    'api/turnos/activo'                => [TurnoController::class, 'activo'],
    'api/turnos/abrir'                 => [TurnoController::class, 'abrir'],
    'api/turnos/detalle'               => [TurnoController::class, 'detalle'],
    'api/turnos/cerrar'                => [TurnoController::class, 'cerrar'],

    // Despachos
    'api/despachos/inicial'            => [DespachoController::class, 'inicial'],
    'api/despachos/listar'             => [DespachoController::class, 'listar'],
    'api/despachos/registrar'          => [DespachoController::class, 'registrar'],

    // Crédito, placas y vales quincenales
    'api/creditos'                     => [CreditoController::class, 'listar'],
    'api/creditos/guardar'             => [CreditoController::class, 'guardarClienteCredito'],
    'api/creditos/placa'               => [CreditoController::class, 'agregarPlaca'],
    'api/creditos/placa/estado'        => [CreditoController::class, 'cambiarEstadoPlaca'],
    'api/creditos/validar-placa'       => [CreditoController::class, 'validarPlaca'],
    'api/creditos/vales'               => [CreditoController::class, 'listarVales'],
    'api/creditos/facturar-quincena'   => [CreditoController::class, 'facturarQuincena'],
    'api/creditos/pagar'               => [CreditoController::class, 'pagar'],

    // Tienda / Minimarket
    'api/tienda/productos'             => [TiendaController::class, 'listarProductos'],
    'api/tienda/productos/guardar'     => [TiendaController::class, 'guardarProducto'],
    'api/tienda/ventas'                => [TiendaController::class, 'listarVentas'],
    'api/tienda/vender'                => [TiendaController::class, 'vender'],
    'api/tienda/compras'               => [TiendaController::class, 'compras'],
    'api/tienda/ajuste'                => [TiendaController::class, 'ajuste'],
    'api/tienda/kardex'                => [TiendaController::class, 'kardex'],

    // Comprobantes y Notas de Crédito
    'api/comprobantes'                 => [ComprobanteController::class, 'listar'],
    'api/comprobantes/detalle'         => [ComprobanteController::class, 'detalle'],
    'api/comprobantes/anular'          => [ComprobanteController::class, 'anular'],

    // Administración (usuarios, clientes, parámetros, series)
    'api/admin/catalogos'              => [AdminController::class, 'catalogos'],
    'api/admin/usuarios'               => [AdminController::class, 'listarUsuarios'],
    'api/admin/usuarios/guardar'       => [AdminController::class, 'guardarUsuario'],
    'api/admin/clientes'               => [AdminController::class, 'listarClientes'],
    'api/admin/clientes/guardar'       => [AdminController::class, 'guardarCliente'],
    'api/admin/parametros/guardar'     => [AdminController::class, 'guardarParametros'],
    'api/admin/series/guardar'         => [AdminController::class, 'guardarSerie'],
];

if (!isset($routes[$route])) {
    if (str_starts_with($route, 'api/')) {
        Response::error('Endpoint no encontrado.', 404);
    }
    if (Session::isAuthenticated()) {
        header('Location: ' . BASE_URL . '/dashboard');
    } else {
        header('Location: ' . BASE_URL . '/login');
    }
    exit;
}

[$controllerClass, $method] = $routes[$route];
$controller = new $controllerClass();
$controller->$method();
