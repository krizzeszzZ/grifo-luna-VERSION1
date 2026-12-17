/**
 * Router SPA por hash y controlador de shell (menú según rol, saludo, tema claro/oscuro, turno activo y logout).
 */
window.App = (function () {
  const THEME_KEY = 'grifo_luna_theme';

  const MENU_ITEMS = [
    { route: 'dashboard',    label: 'Dashboard',        section: 'Principal',    roles: ['admin', 'supervisor', 'grifero', 'cajero_tienda'], icon: 'dashboard' },
    { route: 'despacho',     label: 'Despacho (Playa)', section: 'Operaciones',  roles: ['admin', 'supervisor', 'grifero'], icon: 'fuel' },
    { route: 'tienda',       label: 'Minimarket',       section: 'Operaciones',  roles: ['admin', 'supervisor', 'cajero_tienda'], icon: 'store' },
    { route: 'turnos',       label: 'Turnos y Arqueo',  section: 'Control',      roles: ['admin', 'supervisor', 'grifero'], icon: 'clock' },
    { route: 'recepciones',  label: 'Cisternas',        section: 'Control',      roles: ['admin', 'supervisor'], icon: 'truck' },
    { route: 'kardex',       label: 'Kardex Tanques',   section: 'Control',      roles: ['admin', 'supervisor'], icon: 'inbox' },
    { route: 'creditos',     label: 'Crédito y Vales',  section: 'Facturación',  roles: ['admin', 'supervisor', 'grifero'], icon: 'credit' },
    { route: 'comprobantes', label: 'Comprobantes',     section: 'Facturación',  roles: ['admin', 'supervisor', 'grifero', 'cajero_tienda'], icon: 'receipt' },
    { route: 'precios',      label: 'Precios Galón',    section: 'Gestión',      roles: ['admin', 'supervisor', 'grifero'], icon: 'tag' },
    { route: 'admin',        label: 'Administración',   section: 'Gestión',      roles: ['admin'], icon: 'settings' }
  ];

  function getGreetingText() {
    const h = new Date().getHours();
    let saludo = 'Buenas noches';
    if (h >= 5 && h < 12) saludo = 'Buen día';
    else if (h >= 12 && h < 19) saludo = 'Buenas tardes';

    const fullName = window.GRIFO_CONFIG?.user?.nombre_completo || '';
    const firstName = fullName.trim().split(/\s+/)[0] || 'Usuario';
    const rolNombre = window.GRIFO_CONFIG?.user?.rol_nombre || '';
    return `${saludo}, ${firstName} · ${rolNombre}`;
  }

  function applyTheme(theme) {
    if (theme === 'dark') {
      document.documentElement.setAttribute('data-theme', 'dark');
    } else {
      document.documentElement.removeAttribute('data-theme');
    }
    const btn = document.getElementById('btn-theme-toggle');
    if (btn && window.Icons) {
      btn.innerHTML = theme === 'dark' ? Icons.get('sun', 18) : Icons.get('moon', 18);
      btn.title = theme === 'dark' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro';
    }
  }

  function initTheme() {
    let theme = 'light';
    try {
      const saved = localStorage.getItem(THEME_KEY);
      if (saved === 'dark' || saved === 'light') {
        theme = saved;
      } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        theme = 'dark';
      }
    } catch (_) {
      if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        theme = 'dark';
      }
    }
    applyTheme(theme);

    const btn = document.getElementById('btn-theme-toggle');
    if (btn) {
      btn.addEventListener('click', () => {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const next = isDark ? 'light' : 'dark';
        try {
          localStorage.setItem(THEME_KEY, next);
        } catch (_) {}
        applyTheme(next);
      });
    }
  }

  function getAllowedItems() {
    const rol = window.GRIFO_CONFIG?.user?.rol_codigo || '';
    return MENU_ITEMS.filter((item) => item.roles.includes(rol));
  }

  function defaultRouteForRole() {
    const rol = window.GRIFO_CONFIG?.user?.rol_codigo || '';
    if (rol === 'grifero') return 'despacho';
    if (rol === 'cajero_tienda') return 'tienda';
    return 'dashboard';
  }

  function renderSidebar(activeRoute) {
    const nav = document.getElementById('sidebar-nav');
    const items = getAllowedItems();
    let currentSection = '';
    let html = '';

    items.forEach((it) => {
      if (it.section !== currentSection) {
        currentSection = it.section;
        html += `<div class="nav-section-title">${UI.esc(currentSection)}</div>`;
      }
      const activeClass = it.route === activeRoute ? 'active' : '';
      const iconHtml = window.Icons ? Icons.get(it.icon, 20) : '';
      html += `
        <button type="button" class="nav-item ${activeClass}" data-nav="${it.route}" title="${UI.esc(it.label)}">
          ${iconHtml}
          <span class="nav-label">${UI.esc(it.label)}</span>
        </button>
      `;
    });

    nav.innerHTML = html;
    nav.querySelectorAll('[data-nav]').forEach((btn) => {
      btn.addEventListener('click', () => {
        window.location.hash = '#' + btn.dataset.nav;
        document.getElementById('app-shell').classList.remove('mobile-menu-open');
      });
    });
  }

  async function refreshTurnoPill() {
    const pill = document.getElementById('turno-activo-pill');
    const txt = document.getElementById('turno-pill-text');
    if (!pill || !txt) return;
    try {
      const res = await Api.get('api/turnos/activo');
      const t = res.data.turno;
      if (t) {
        pill.classList.remove('cerrado');
        txt.textContent = `Turno Abierto: ${t.codigo}`;
      } else {
        pill.classList.add('cerrado');
        txt.textContent = 'Sin Turno Abierto';
      }
    } catch (_) {
      txt.textContent = 'Estado no disponible';
    }
  }

  async function navigate() {
    const allowed = getAllowedItems();
    const rawHash = window.location.hash.replace(/^#/, '').trim();
    let target = rawHash || defaultRouteForRole();

    const item = allowed.find((it) => it.route === target);
    if (!item) {
      target = defaultRouteForRole();
      window.location.hash = '#' + target;
      return;
    }

    renderSidebar(target);
    document.getElementById('topbar-title').textContent = item.label;

    const viewEl = document.getElementById('spa-view');
    const mod = window.Modules?.[target];
    if (mod && typeof mod.render === 'function') {
      await mod.render(viewEl);
    } else {
      viewEl.innerHTML = '<div class="alert alert-warning">Módulo no disponible.</div>';
    }
  }

  function init() {
    const shell = document.getElementById('app-shell');
    const toggleBtn = document.getElementById('btn-toggle-sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const logoutBtn = document.getElementById('btn-logout');

    const greetingEl = document.getElementById('topbar-greeting');
    if (greetingEl) {
      greetingEl.textContent = getGreetingText();
    }

    const logoutSlot = document.getElementById('logout-icon-slot');
    if (logoutSlot && window.Icons) {
      logoutSlot.innerHTML = Icons.get('logout', 16);
    }

    initTheme();

    toggleBtn.addEventListener('click', () => {
      if (window.innerWidth <= 768) {
        shell.classList.toggle('mobile-menu-open');
      } else {
        shell.classList.toggle('sidebar-collapsed');
      }
    });

    backdrop.addEventListener('click', () => {
      shell.classList.remove('mobile-menu-open');
    });

    logoutBtn.addEventListener('click', async () => {
      try {
        const res = await Api.post('api/auth/logout', {});
        window.location.href = res.data?.redirect || (window.GRIFO_CONFIG.baseUrl + '/login');
      } catch (_) {
        window.location.href = window.GRIFO_CONFIG.baseUrl + '/login';
      }
    });

    window.addEventListener('hashchange', navigate);
    refreshTurnoPill();
    navigate();
  }

  document.addEventListener('DOMContentLoaded', init);

  return { refreshTurnoPill, navigate };
})();
