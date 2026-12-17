<?php
/**
 * Vista de inicio de sesión - GRIFO LUNA (diseño en dos columnas responsivo).
 */

declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión — GRIFO LUNA</title>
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
    <link rel="stylesheet" href="<?= Format::esc(BASE_URL) ?>/css/variables.css">
    <link rel="stylesheet" href="<?= Format::esc(BASE_URL) ?>/css/base.css">
    <link rel="stylesheet" href="<?= Format::esc(BASE_URL) ?>/css/layout.css">
    <link rel="stylesheet" href="<?= Format::esc(BASE_URL) ?>/css/components.css">
</head>
<body class="login-page">
    <div class="login-shell fade-in-up">
        <!-- Panel izquierdo: identidad, ilustración SVG y lema -->
        <section class="login-hero" aria-hidden="true">
            <div class="login-hero-brand">
                <img src="<?= Format::esc(BASE_URL) ?>/img/favicon.svg" alt="Grifo Luna">
                <div>
                    <span class="login-hero-title">GRIFO LUNA</span>
                    <span class="login-hero-sub">ESTACIÓN JACINTILLO</span>
                </div>
            </div>

            <div class="login-hero-art">
                <svg viewBox="0 0 260 210" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Ilustración surtidor de combustible">
                    <circle cx="130" cy="105" r="88" fill="rgba(245,158,11,0.12)"/>
                    <circle cx="130" cy="105" r="64" fill="rgba(255,255,255,0.06)"/>
                    <!-- Base y cuerpo del surtidor -->
                    <rect x="68" y="42" width="88" height="128" rx="14" fill="#18365C" stroke="#F59E0B" stroke-width="3"/>
                    <rect x="60" y="170" width="104" height="14" rx="5" fill="#F59E0B"/>
                    <!-- Pantalla digital -->
                    <rect x="82" y="58" width="60" height="36" rx="6" fill="#071426" stroke="rgba(255,255,255,0.22)" stroke-width="1.5"/>
                    <rect x="90" y="68" width="28" height="6" rx="3" fill="#FBBF24"/>
                    <rect x="90" y="79" width="42" height="5" rx="2.5" fill="#60A5FA"/>
                    <!-- Gota de combustible central -->
                    <path d="M112 108c0 0 16 18 16 28a16 16 0 1 1-32 0c0-10 16-28 16-28z" fill="#F59E0B"/>
                    <path d="M107 134a6 6 0 0 0 5 6" stroke="#FEF3C7" stroke-width="2.5" stroke-linecap="round"/>
                    <!-- Manguera y pistola -->
                    <path d="M156 84h14a14 14 0 0 1 14 14v38a12 12 0 0 0 24 0V78l-10-12" stroke="#FBBF24" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
                    <rect x="190" y="56" width="18" height="10" rx="3" transform="rotate(-35 190 56)" fill="#FFFFFF"/>
                </svg>
            </div>

            <div class="login-hero-copy">
                <h2>Energía, control y precisión en cada despacho</h2>
                <p>Gestión integral de playa, tanques, turnos, crédito corporativo y facturación electrónica SUNAT.</p>
                <div class="login-hero-badges">
                    <span>Diésel B5</span>
                    <span>Gasohol 90</span>
                    <span>Gasohol 95</span>
                </div>
            </div>
        </section>

        <!-- Panel derecho: formulario de acceso (preserva todos los IDs) -->
        <main class="login-card login-panel">
            <div class="login-header">
                <img src="<?= Format::esc(BASE_URL) ?>/img/logo.svg" alt="Logo Grifo Luna">
                <h1>Bienvenido de vuelta</h1>
                <p>Ingresa con tus credenciales asignadas para continuar</p>
            </div>

            <div id="login-alert" class="alert alert-danger hidden" role="alert"></div>

            <form id="login-form" novalidate>
                <input type="hidden" id="csrf-token" value="<?= Format::esc($csrfToken) ?>">

                <div class="form-group">
                    <label class="form-label" for="username">Usuario</label>
                    <input
                        class="form-control"
                        type="text"
                        id="username"
                        name="username"
                        autocomplete="username"
                        placeholder="Ej. grifero1, supervisor, admin"
                        required
                        autofocus
                    >
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Contraseña</label>
                    <div class="input-password-wrap">
                        <input
                            class="form-control"
                            type="password"
                            id="password"
                            name="password"
                            autocomplete="current-password"
                            placeholder="Ingrese su contraseña"
                            required
                        >
                        <button
                            type="button"
                            class="toggle-password-btn"
                            id="toggle-password"
                            aria-label="Mostrar u ocultar contraseña"
                            title="Mostrar u ocultar contraseña"
                        >
                            <svg id="eye-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" id="login-submit" class="btn btn-accent btn-lg" style="width:100%; margin-top:0.65rem;">
                    Ingresar al Sistema
                </button>
            </form>

            <p class="text-muted text-center" style="font-size:0.78rem; margin-top:1.4rem; margin-bottom:0;">
                GRIFO LUNA S.A.C. · Jacintillo, Leoncio Prado · SUNAT
            </p>
        </main>
    </div>

    <script>
        (function () {
            const BASE_URL = <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>;
            const form = document.getElementById('login-form');
            const alertBox = document.getElementById('login-alert');
            const submitBtn = document.getElementById('login-submit');
            const pwdInput = document.getElementById('password');
            const toggleBtn = document.getElementById('toggle-password');
            const eyeIcon = document.getElementById('eye-icon');

            toggleBtn.addEventListener('click', function () {
                const isPassword = pwdInput.type === 'password';
                pwdInput.type = isPassword ? 'text' : 'password';
                if (eyeIcon) {
                    eyeIcon.innerHTML = isPassword
                        ? '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/>'
                        : '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
                }
            });

            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                alertBox.classList.add('hidden');
                alertBox.textContent = '';

                const username = document.getElementById('username').value.trim();
                const password = pwdInput.value;

                if (!username || !password) {
                    alertBox.textContent = 'Por favor ingrese su usuario y contraseña.';
                    alertBox.classList.remove('hidden');
                    return;
                }

                submitBtn.disabled = true;
                submitBtn.textContent = 'Verificando...';

                try {
                    const res = await fetch(BASE_URL + '/index.php?route=api/auth/login', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.getElementById('csrf-token').value
                        },
                        body: JSON.stringify({ username, password })
                    });

                    const json = await res.json();
                    if (!res.ok || !json.ok) {
                        throw new Error(json.message || 'No se pudo iniciar sesión.');
                    }

                    window.location.href = json.data?.redirect || (BASE_URL + '/dashboard');
                } catch (err) {
                    alertBox.textContent = err.message || 'Error de conexión con el servidor.';
                    alertBox.classList.remove('hidden');
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Ingresar al Sistema';
                }
            });
        })();
    </script>
</body>
</html>
