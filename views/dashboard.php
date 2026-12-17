<?php
/**
 * Vista inicial SPA: placeholder de carga mientras app.js monta la ruta activa.
 */

declare(strict_types=1);

ob_start();
?>
<div class="card">
    <div class="empty-state">
        <p>Cargando panel de control de <strong>GRIFO LUNA</strong>...</p>
    </div>
</div>
<?php
$contentHtml = ob_get_clean();
require BASE_PATH . '/views/layout.php';
