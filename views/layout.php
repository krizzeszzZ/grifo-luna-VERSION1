<?php
/**
 * Shell principal de la aplicación SPA (sidebar colapsable, barra superior con saludo/tema y contenedor dinámico).
 */

declare(strict_types=1);

$assetUrl = static function (string $path): string {
    $ver = @filemtime(BASE_PATH . $path) ?: 1;
    return Format::esc(BASE_URL . $path . '?v=' . $ver);
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GRIFO LUNA — Sistema Comercial</title>
    <link rel="icon" type="image/svg+xml" href="<?= Format::esc(BASE_URL) ?>/img/favicon.svg">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('grifo_luna_theme');
                if (saved === 'dark' || (!saved && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.setAttribute('data-theme', 'dark');
                }
            } catch (_) {}
        })();
    </script>
    <link rel="stylesheet" href="<?= $assetUrl('/css/variables.css') ?>">
    <link rel="stylesheet" href="<?= $assetUrl('/css/base.css') ?>">
    <link rel="stylesheet" href="<?= $assetUrl('/css/layout.css') ?>">
    <link rel="stylesheet" href="<?= $assetUrl('/css/components.css') ?>">
</head>
<body>
    <div id="app-shell" class="app-shell">
        <div id="sidebar-backdrop" class="sidebar-backdrop"></div>

        <aside class="sidebar" aria-label="Menú principal">
            <div class="sidebar-brand">
                <img src="<?= Format::esc(BASE_URL) ?>/img/favicon.svg" alt="Grifo Luna">
                <div class="sidebar-brand-text">
                    <span class="sidebar-brand-title">GRIFO LUNA</span>
                    <span class="sidebar-brand-sub">ESTACIÓN JACINTILLO</span>
                </div>
            </div>

            <nav id="sidebar-nav" class="sidebar-nav"></nav>

            <div class="sidebar-footer">
                <span class="nav-label">v1.0 · SUNAT · PHP 8.3</span>
            </div>
        </aside>

        <header class="topbar">
            <div class="topbar-left">
                <button type="button" id="btn-toggle-sidebar" class="btn-icon" title="Contraer o expandir menú" aria-label="Alternar menú">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <line x1="3" y1="6" x2="21" y2="6"/>
                        <line x1="3" y1="12" x2="21" y2="12"/>
                        <line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
                <div class="topbar-title-group">
                    <h1 id="topbar-title" class="topbar-title">Panel Principal</h1>
                    <span id="topbar-greeting" class="topbar-greeting"></span>
                </div>
            </div>

            <div class="topbar-right">
                <div id="turno-activo-pill" class="turno-pill cerrado" title="Estado del turno actual">
                    <span class="turno-dot" aria-hidden="true"></span>
                    <span id="turno-pill-text" class="turno-pill-text">Verificando turno...</span>
                </div>

                <div class="user-chip">
                    <div class="user-avatar" id="user-avatar">
                        <?= Format::esc(strtoupper(substr($user['nombre_completo'], 0, 1))) ?>
                    </div>
                    <div class="user-meta">
                        <span class="user-name"><?= Format::esc($user['nombre_completo']) ?></span>
                        <span class="user-role"><?= Format::esc($user['rol_nombre']) ?></span>
                    </div>
                </div>

                <button type="button" id="btn-theme-toggle" class="btn-icon" title="Cambiar modo claro/oscuro" aria-label="Cambiar tema de color"></button>

                <button type="button" id="btn-logout" class="btn btn-outline btn-sm" title="Cerrar sesión">
                    <span id="logout-icon-slot" class="btn-icon-inline"></span>
                    <span class="logout-label">Salir</span>
                </button>
            </div>
        </header>

        <main id="spa-view" class="main-content">
            <?= $contentHtml ?? '' ?>
        </main>
    </div>

    <div id="modal-root"></div>
    <div id="toast-container" class="toast-container" aria-live="polite"></div>

    <script>
        window.GRIFO_CONFIG = <?= json_encode([
            'baseUrl'   => BASE_URL,
            'csrfToken' => $csrfToken,
            'user'      => $user,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>

    <!-- Chart.js por CDN con respaldo automático nativo en ui.js si no hay internet -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
    <script src="<?= $assetUrl('/js/icons.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/api.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/validators.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/ui.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/dashboard.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/despacho.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/turnos.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/recepciones.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/kardex.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/precios.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/creditos.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/tienda.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/comprobantes.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/modules/admin.js') ?>" defer></script>
    <script src="<?= $assetUrl('/js/app.js') ?>" defer></script>
</body>
</html>
