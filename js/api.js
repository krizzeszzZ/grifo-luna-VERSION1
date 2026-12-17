/**
 * Cliente HTTP fetch() centralizado para la SPA GRIFO LUNA.
 * Maneja BASE_URL, token CSRF, errores uniformes {ok, message, data} y bloqueo anti doble clic.
 */
window.Api = (function () {
  function buildUrl(route, params = {}) {
    const base = window.GRIFO_CONFIG?.baseUrl || '';
    const url = new URL(base + '/index.php', window.location.origin);
    url.searchParams.set('route', route);
    Object.entries(params).forEach(([k, v]) => {
      if (v !== undefined && v !== null && v !== '') {
        url.searchParams.set(k, String(v));
      }
    });
    return url.toString();
  }

  async function request(method, route, body = null, query = {}) {
    const headers = {
      'Accept': 'application/json',
      'X-CSRF-TOKEN': window.GRIFO_CONFIG?.csrfToken || ''
    };

    const options = { method, headers, credentials: 'same-origin' };
    if (body !== null && method !== 'GET') {
      headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(body);
    }

    const res = await fetch(buildUrl(route, query), options);

    if (res.status === 401) {
      window.location.href = (window.GRIFO_CONFIG?.baseUrl || '') + '/login';
      throw new Error('Sesión expirada. Redirigiendo al login...');
    }

    let json;
    try {
      json = await res.json();
    } catch (_) {
      throw new Error('Respuesta inválida del servidor.');
    }

    if (json?.data?.csrf_token) {
      window.GRIFO_CONFIG.csrfToken = json.data.csrf_token;
    }

    if (!res.ok || !json.ok) {
      throw new Error(json?.message || 'Error al procesar la solicitud.');
    }

    return json;
  }

  async function withLock(buttonEl, asyncFn) {
    if (buttonEl && buttonEl.dataset.busy === '1') {
      return;
    }
    const originalHtml = buttonEl ? buttonEl.innerHTML : '';
    if (buttonEl) {
      buttonEl.dataset.busy = '1';
      buttonEl.disabled = true;
      buttonEl.innerHTML = 'Procesando...';
    }
    try {
      return await asyncFn();
    } finally {
      if (buttonEl) {
        buttonEl.dataset.busy = '0';
        buttonEl.disabled = false;
        buttonEl.innerHTML = originalHtml;
      }
    }
  }

  return {
    get: (route, query = {}) => request('GET', route, null, query),
    post: (route, body = {}, query = {}) => request('POST', route, body, query),
    withLock
  };
})();
