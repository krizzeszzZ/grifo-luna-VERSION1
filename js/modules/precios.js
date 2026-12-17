/**
 * Módulo SPA: Precios Históricos de Combustibles (sin sobrescribir registros anteriores).
 */
window.Modules = window.Modules || {};

window.Modules.precios = (function () {
  async function render(container) {
    const esAdmin = window.GRIFO_CONFIG.user.rol_codigo === 'admin';

    async function load() {
      container.innerHTML = UI.loadingHtml('Cargando historial de precios...');
      try {
        const res = await Api.get('api/precios');
        draw(res.data);
      } catch (err) {
        container.innerHTML = `<div class="alert alert-danger">${UI.esc(err.message)}</div>`;
      }
    }

    function draw(data) {
      const nowLocal = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16);
      const combOpts = data.combustibles.map((c) => `<option value="${c.id}">${UI.esc(c.nombre)}</option>`).join('');
      const afectOpts = data.afectaciones.map((a) => `<option value="${a.id}">${UI.esc(a.nombre)}</option>`).join('');

      container.innerHTML = `
        <section class="grid-3" style="margin-bottom:1.1rem;">
          ${data.vigentes.map((v) => `
            <div class="kpi-card" style="border-left-color:${UI.esc(v.color_hex)};">
              <span class="kpi-label">${UI.esc(v.combustible_nombre)}</span>
              <span class="kpi-value mono">${UI.moneda(v.precio_galon)} <small style="font-size:0.8rem;">/ gln</small></span>
              <span class="kpi-sub">Vigente desde: ${UI.esc(v.vigente_desde)}</span>
            </div>
          `).join('')}
        </section>

        ${esAdmin ? `
          <div class="card">
            <div class="card-header">
              <h2 class="card-title">Publicar Nuevo Precio por Galón</h2>
              <span class="badge badge-info">Crea nuevo registro histórico (no modifica ventas pasadas)</span>
            </div>
            <form id="form-nuevo-precio" class="form-grid">
              <div class="form-group">
                <label class="form-label" for="pr-comb">Combustible</label>
                <select id="pr-comb" class="form-control">${combOpts}</select>
              </div>
              <div class="form-group">
                <label class="form-label" for="pr-monto">Nuevo Precio (S/ por gln)</label>
                <input id="pr-monto" type="number" step="0.001" min="0.100" class="form-control mono" placeholder="18.200" required>
              </div>
              <div class="form-group">
                <label class="form-label" for="pr-afect">Afectación IGV</label>
                <select id="pr-afect" class="form-control">${afectOpts}</select>
              </div>
              <div class="form-group">
                <label class="form-label" for="pr-fecha">Vigente Desde</label>
                <input id="pr-fecha" type="datetime-local" class="form-control" value="${nowLocal}" required>
              </div>
              <div class="form-group" style="justify-content:flex-end;">
                <button type="submit" id="btn-guardar-precio" class="btn btn-primary">Registrar Nuevo Precio</button>
              </div>
            </form>
          </div>
        ` : ''}

        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Historial de Vigencia de Precios</h3>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr><th>Combustible</th><th class="text-right">Precio / Gln</th><th>Afectación IGV</th><th>Vigente Desde</th><th>Registrado Por</th></tr>
              </thead>
              <tbody>
                ${data.historial.map((h) => `
                  <tr>
                    <td><strong>${UI.esc(h.combustible_nombre)}</strong></td>
                    <td class="text-right mono"><strong>${UI.moneda(h.precio_galon)}</strong></td>
                    <td>${UI.esc(h.afectacion_nombre)}</td>
                    <td class="mono">${UI.esc(h.vigente_desde)}</td>
                    <td>${UI.esc(h.usuario_nombre)}</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      `;

      const form = document.getElementById('form-nuevo-precio');
      if (form) {
        form.addEventListener('submit', async (e) => {
          e.preventDefault();
          const btn = document.getElementById('btn-guardar-precio');
          await Api.withLock(btn, async () => {
            try {
              await Api.post('api/precios/crear', {
                combustible_id: Number(document.getElementById('pr-comb').value),
                precio_galon: Number(document.getElementById('pr-monto').value),
                tipo_afectacion_id: Number(document.getElementById('pr-afect').value),
                vigente_desde: document.getElementById('pr-fecha').value
              });
              UI.toast('Nuevo precio registrado en el historial.');
              load();
            } catch (err) {
              UI.toast(err.message, 'error');
            }
          });
        });
      }
    }

    await load();
  }

  return { render };
})();
