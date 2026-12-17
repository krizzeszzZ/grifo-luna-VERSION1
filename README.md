# GRIFO LUNA — Sistema Comercial y Facturación Electrónica (Jacintillo)

Sistema web comercial tipo **SPA (Single Page Application)** desarrollado para el examen final del curso **Construcción de Software I**, orientado a la gestión operativa, inventario de tanques, control de turnos/arqueos, crédito corporativo y comprobantes electrónicos SUNAT de la estación de servicio ficticia **GRIFO LUNA S.A.C.** (Jacintillo, Leoncio Prado, Huánuco).

## Arquitectura y Stack Tecnológico
- **Backend:** PHP 8.3.37 puro con arquitectura **MVC propia** (sin frameworks, sin Composer obligatorio).
- **Base de datos:** MySQL 8.x / MariaDB 10.4+ (motor `InnoDB`, `utf8mb4_unicode_ci`, consultas 100% preparadas con PDO y bloqueo transaccional `SELECT ... FOR UPDATE`).
- **Frontend:** HTML5 + CSS3 (Grid y Flexbox, responsive) + JavaScript ES6+ vanilla con `fetch()` JSON. Gráficos con Chart.js vía CDN y respaldo automático en HTML/CSS si no hay acceso externo.
- **Seguridad:** `password_hash` (Bcrypt), `session_regenerate_id(true)`, cookies `HttpOnly`/`SameSite=Lax`, expiración por inactividad, token CSRF en toda petición mutante, escape HTML y bloqueo `.htaccess` sobre carpetas internas.

## Requisitos
- PHP >= 8.2 (probado en PHP 8.3.37) con extensión `pdo_mysql`.
- MySQL 8.0+ o MariaDB 10.4+.
- Servidor Apache con `mod_rewrite` habilitado (Laragon, XAMPP o hosting compartido cPanel/GoDaddy).

## Instalación Local (Laragon / XAMPP)
1. Colocar el proyecto en `C:\laragon\www\Grifo_Luna` (o `C:\xampp\htdocs\Grifo_Luna`).
2. Iniciar Apache y MySQL desde Laragon / XAMPP.
3. Crear la base de datos `grifo_luna` con collation `utf8mb4_unicode_ci` e importar el script completo:
   ```bash
   mysql -u root -e "CREATE DATABASE IF NOT EXISTS grifo_luna CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root grifo_luna < database/schema.sql
   ```
   *(También puede importarse directamente desde phpMyAdmin seleccionando la base de datos).*
4. Verificar `config/config.php` (copiar desde `config/config.example.php` si no existe) con las credenciales locales (`DB_HOST='localhost'`, `DB_NAME='grifo_luna'`, `DB_USER='root'`, `DB_PASS=''`).
5. Abrir en el navegador: `http://localhost/Grifo_Luna/`.

## Credenciales de Prueba
Todos los usuarios semilla comparten la contraseña: **`Luna2026!`**

| Usuario | Rol | Permisos Principales |
|---|---|---|
| `admin` | Administrador | Control total: precios, tanques, surtidores, mangueras, crédito, usuarios, parámetros IGV/Amazonía y auditoría |
| `supervisor` | Supervisor de Turno | Abrir/cerrar turnos, lecturas de contómetros, arqueos de caja, recepciones de cisterna, facturación quincenal, anulación con NC |
| `grifero1` | Grifero (Playero) | Despacho en playa (por soles o galones), emisión de boletas/facturas/vales, consulta de su turno |
| `grifero2` | Grifero (Playero) | Segundo grifero de prueba para validar asignaciones y arqueos independientes |
| `cajero1` | Cajero de Tienda | Ventas de minimarket, control de stock de productos y emisión de comprobantes de tienda |

## Despliegue en Producción (Subdirectorio FTP)
Consultar la guía detallada en [docs/DEPLOY_FTP.md](docs/DEPLOY_FTP.md) para publicar bajo `https://www.labsistemas.com/kaquino`.
