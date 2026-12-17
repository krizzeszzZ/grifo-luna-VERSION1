# GRIFO LUNA — Sistema Comercial y Facturación Electrónica (Jacintillo)

Sistema web comercial tipo **SPA (Single Page Application)** desarrollado para el examen final del curso **Construcción de Software I**, orientado a la gestión operativa, inventario de tanques, control de turnos/arqueos, crédito corporativo y comprobantes electrónicos SUNAT de la estación de servicio ficticia **GRIFO LUNA S.A.C.** (Jacintillo, Leoncio Prado, Huánuco).

## Arquitectura y Stack Tecnológico
- **Backend:** PHP 8.3.37 puro con arquitectura **MVC propia** (sin frameworks, sin Composer obligatorio).
- **Base de datos:** MySQL 8.x / MariaDB 10.4+ (motor `InnoDB`, `utf8mb4_unicode_ci`, consultas 100% preparadas con PDO y bloqueo transaccional `SELECT ... FOR UPDATE`).
- **Frontend:** HTML5 + CSS3 (Grid y Flexbox, responsive) + JavaScript ES6+ vanilla con `fetch()` JSON. Gráficos con Chart.js vía CDN y respaldo automático en HTML/CSS si no hay acceso externo.
- **Seguridad:** `password_hash` (Bcrypt), `session_regenerate_id(true)`, cookies `HttpOnly`/`SameSite=Lax`, expiración por inactividad, token CSRF en toda petición mutante, escape HTML y bloqueo `.htaccess` sobre carpetas internas.

## Requisitos
- PHP >= 8.2 (probado en PHP 8.3.37) con las extensiones **`pdo_mysql`**, **`mbstring`** y **`json`** habilitadas *(nota: sin `mbstring` falla el login y el saneamiento de texto UTF-8 en `Validator::limpiarTexto()`)*.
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

## Migraciones (Base de Datos Existente en Hosting / Producción)
Si la base de datos ya fue importada previamente y no se desea perder datos, aplicar los scripts incrementales de `database/migraciones/` **estrictamente en orden numérico** desde phpMyAdmin o CLI MySQL:

1. `database/migraciones/01_parametro_monto_boleta.sql` — Agrega el parámetro `monto_boleta_identificacion` (`700.00`) para boletas SUNAT.
2. `database/migraciones/02_unificar_afectacion_igv.sql` — Elimina `tipo_afectacion_id` de `precios_combustible` y vuelve `NULL` (heredable) el campo en `productos_tienda`.
3. `database/migraciones/03_kardex_movimientos_tanque.sql` — Crea `movimientos_tanque` e inicializa saldos `STOCK_INICIAL`.
4. `database/migraciones/04_cierre_turno_varillaje.sql` — Crea `varillajes_turno` y agrega `lecturas.grifero_responsable_id`.
5. `database/migraciones/05_credito_pagos_vencimientos.sql` — Agrega `fecha_vencimiento` y `estado_pago` a `comprobantes`, y crea `pagos_credito`.
6. `database/migraciones/06_kardex_compras_tienda.sql` — Crea `compras_tienda`, `detalle_compras_tienda` y `movimientos_tienda` con saldos iniciales.

*(Si se realiza una instalación limpia desde cero, basta con importar `database/schema.sql`, que ya consolida todas las tablas y semillas coherentes).*

## Credenciales y Permisos por Rol
Todos los usuarios semilla comparten la contraseña: **`Luna2026!`**

| Usuario | Rol | Permisos Principales |
|---|---|---|
| `admin` | Administrador | Control total: precios históricos, tanques/surtidores/mangueras, **kardex de tanques**, apertura y **cierre de turno con varillaje**, crédito, **pagos de crédito**, facturación quincenal, anulación con NC, **compras, ajustes de stock y kardex de tienda**, usuarios, parámetros IGV/umbrales y auditoría |
| `supervisor` | Supervisor de Turno | Abrir y **cerrar turnos con varillaje de tanques**, lecturas de contómetros, arqueos de caja, recepciones de cisterna, **kardex de tanques**, despacho por grifero asignado, facturación quincenal, **registro de pagos de crédito**, anulación con NC, **compras y kardex de tienda**, dashboard |
| `grifero1` | Grifero (Playero) | Despacho en playa únicamente a su nombre y en los surtidores asignados en el turno activo (contado con Boleta/Factura o Vale de Crédito), consulta de turnos, comprobantes y precios |
| `grifero2` | Grifero (Playero) | Segundo grifero de prueba para validar filtro de surtidores asignados, bloqueo de despacho cruzado (422) y arqueos independientes |
| `cajero1` | Cajero de Tienda | POS de minimarket, emisión de Boleta/Factura de tienda, consulta de **kardex de tienda** y comprobantes (sin acceso a ajustes ni compras) |

## Despliegue en Producción (Subdirectorio FTP)
Consultar la guía detallada en [docs/DEPLOY_FTP.md](docs/DEPLOY_FTP.md) para publicar bajo `https://www.labsistemas.com/kaquino`.

## Repositorio
- Código fuente en GitHub: `[URL de GitHub]`
