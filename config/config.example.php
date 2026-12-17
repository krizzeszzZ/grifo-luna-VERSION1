<?php
/**
 * Plantilla de configuración de GRIFO LUNA.
 * Copiar este archivo como config/config.php y completar con las credenciales reales.
 * NUNCA subir config/config.php a Git.
 */

declare(strict_types=1);

// Entorno: 'local' o 'produccion'
define('APP_ENV', 'produccion');

// Zona horaria oficial de Perú
date_default_timezone_set('America/Lima');

// Configuración de Base de Datos MySQL / MariaDB
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'REEMPLAZAR_NOMBRE_BD');
define('DB_USER', 'REEMPLAZAR_USUARIO_BD');
define('DB_PASS', 'REEMPLAZAR_PASSWORD_BD');
define('DB_CHARSET', 'utf8mb4');

// URL base del subdirectorio sin barra final.
// Ejemplo producción: 'https://www.labsistemas.com/kaquino' o '/kaquino'
// Dejar vacío '' para autodetección automática desde SCRIPT_NAME.
define('BASE_URL_CUSTOM', '');

// Tiempo de expiración de sesión por inactividad (segundos). Ej: 1800 = 30 min
define('SESSION_TIMEOUT', 1800);

// Nombre de cookie de sesión
define('SESSION_NAME', 'GRIFO_LUNA_SESS');
