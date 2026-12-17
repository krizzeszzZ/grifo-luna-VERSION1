# Guía de Despliegue por FTP — GRIFO LUNA

Esta guía describe el despliegue en hosting compartido cPanel/GoDaddy bajo el subdirectorio **`https://www.labsistemas.com/kaquino`**.

## 1. Datos de Conexión FTP y Destino
- **URL pública:** `https://www.labsistemas.com/kaquino`
- **Servidor FTP:** `198.12.238.116` (Puerto `21`)
- **Usuario FTP:** `kaquino@labsistemas.com`
- **Contraseña FTP:** *(Solicitar al docente o revisar credenciales asignadas en cPanel; nunca guardar en el código)*.
- **Carpeta remota:** La raíz de la cuenta FTP `kaquino@labsistemas.com` usualmente apunta directo a `/public_html/kaquino` (verificar en FileZilla al conectar que estás dentro de `kaquino/`).

## 2. Crear e Importar la Base de Datos en cPanel
1. Ingresar a **cPanel → Bases de datos MySQL®**.
2. Crear una nueva base de datos (ej. `labsiste_kaquino` o `kaquino_grifo`).
3. Crear un usuario MySQL con contraseña segura y asignarle **Todos los privilegios** sobre esa base de datos.
4. Abrir **cPanel → phpMyAdmin**.
5. Seleccionar la base de datos creada en el panel izquierdo.
6. Ir a la pestaña **Importar**, elegir el archivo local `database/schema.sql` y hacer clic en **Continuar**.
7. Verificar que se crearon las **26 tablas** y que `usuarios` contiene los 5 registros semilla.

## 3. Preparar `config/config.php` para Producción
1. En tu equipo local, tomar `config/config.example.php` como plantilla (o editar `config/config.php` antes de subirlo por FTP, recordando que está excluido de Git).
2. Ajustar los valores reales de cPanel:
   ```php
   define('APP_ENV', 'produccion');
   define('DB_HOST', 'localhost');
   define('DB_PORT', '3306');
   define('DB_NAME', 'NOMBRE_BD_CPANEL');
   define('DB_USER', 'USUARIO_BD_CPANEL');
   define('DB_PASS', 'PASSWORD_SEGURO_BD');
   define('BASE_URL_CUSTOM', '/kaquino'); // O dejar '' para autodetección
   ```
3. **Importante:** No dejar `BASE_URL_CUSTOM` con barra al final (`/`). Con `/kaquino` o `''`, todas las rutas y assets (`css/`, `js/`, `img/`, `index.php?route=...`) resolverán correctamente bajo `https://www.labsistemas.com/kaquino`.

## 4. Subir Archivos por FTP (FileZilla / WinSCP)
1. Conectar al servidor `198.12.238.116` con el usuario `kaquino@labsistemas.com`.
2. Subir todo el contenido de la carpeta del proyecto **excepto** `.git/` y archivos temporales:
   - `.htaccess` (verificar que los archivos ocultos se transfieran!)
   - `index.php`
   - `config/config.php` y `config/Database.php`
   - `controllers/`, `models/`, `helpers/`, `views/`, `css/`, `js/`, `img/`, `logs/`
3. Verificar que la carpeta `logs/` tenga permisos de escritura (`755` o `775`) para que PHP pueda escribir errores internos en `logs/app-YYYY-MM-DD.log`.

## 5. Verificación Post-Despliegue
1. Acceder a `https://www.labsistemas.com/kaquino/` — debe cargar la pantalla de login con el logo SVG y estilos aplicados.
2. Intentar acceder directamente a `https://www.labsistemas.com/kaquino/config/config.php` — Apache debe responder **403 Forbidden** gracias a `.htaccess`.
3. Iniciar sesión con `admin` / `Luna2026!` y comprobar que el dashboard carga los 6 indicadores, alertas de tanque (< 20%) y datos iniciales.
