/**
 * Módulo SPA: Recepción de Cisterna (guía de remisión vs. varillaje físico).
 */
window.Modules = window.Modules || {};

window.Modules.recepciones = (function () {
  async function render(container) {
    async function load() {
      container.innerHTML = UI.loadingHtml('Cargando recepciones de cisterna...');
      try {
        const res = await Api.get('api/recepciones');
        draw(res.data);
      } catch (err) {
        container.innerHTML = `<div class="alert alert-danger">${UI.esc(err.message)}</div>`;
      }
    }

    function draw(data) {
      const nowLocal = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16);
      const tanqueOpts = data.tanques.map((t) =>
        `<option value="${t.id}" data-libre="${t.capacidad_libre}" data-stock="${t.stock_actual}">${UI.esc(t.codigo)} - ${UI.esc(t.combustible_nombre)} (Libre: ${UI.galones(t.capacidad_libre)} gln)</option>`
      ).join('');

      container.innerHTML = `
        <div class="grid-2">
          <div class="card">
            <div class="card-header">
              <h2 class="card-title">Registrar Descarga de Cisterna</h2>
            </div>
            <form id="form-recepcion">
              <div class="form-group">
                <label class="form-label" for="rec-tanque">Tanque Destino</label>
                <select id="rec-tanque" class="form-control" required>${tanqueOpts}</select>
              </div>
              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label" for="rec-ruc">RUC Proveedor</label>
                  <input id="rec-ruc" type="text" maxlength="11" class="form-control mono" value="20100047218" required>
                </div>
                <div class="form-group">
                  <label class="form-label" for="rec-prov">Razón Social Proveedor</label>
                  <input id="rec-prov" type="text" class="form-control" value="PETRÓLEOS DEL PERÚ - PETROPERÚ S.A." required>
                </div>
              </div>
              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label" for="rec-guia">Guía de Remisión</label>
                  <input id="rec-guia" type="text" class="form-control mono" placeholder="T001-00045900" required>
                </div>
                <div class="form-group">
                  <label class="form-label" for="rec-fecha">Fecha y Hora</label>
                  <input id="rec-fecha" type="datetime-local" class="form-control" value="${nowLocal}" required>
                </div>
              </div>
              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label" for="rec-gal-guia">Galones según Guía</label>
                  <input id="rec-gal-guia" type="number" step="0.001" min="1" class="form-control mono" value="1000.000" required>
                </div>
                <div class="form-group">
                  <label class="form-label" for="rec-vini">Varillaje Inicial (gln)</label>
                  <input id="rec-vini" type="number" step="0.001" min="0" class="form-control mono" required>
                </div>
                <div class="form-group">
                  <label class="form-label" for="rec-vfin">Varillaje Final (gln)</label>
                  <input id="rec-vfin" type="number" step="0.001" min="0" class="form-control mono" required>
                </div>
              </div>
              <div id="rec-preview" class="alert alert-info">Ingrese varillaje inicial y final para calcular el volumen recibido real.</div>
              <div class="form-group">
                <label class="form-label" for="rec-obs">Observaciones</label>
                <input id="rec-obs" type="text" class="form-control" placeholder="Ej. Descarga verificada con wincha">
              </div>
              <button type="submit" id="btn-guardar-rec" class="btn btn-primary" style="width:100%;">Registrar Recepción y Actualizar Stock</button>
            </form>
          </div>

          <div class="card">
            <div class="card-header">
              <h2 class="card-title">Capacidad Actual de Tanques</h2>
            </div>
            <div style="display:flex; flex-direction:column; gap:0.9rem;">
              ${data.tanques.map((t) => `
                <div>
                  <div style="display:flex; justify-content:space-between;">
                    <strong>${UI.esc(t.codigo)} · ${UI.esc(t.nombre)}</strong>
                    <span class="mono">${t.porcentaje_stock}%</span>
                  </div>
                  <div class="tank-bar" style="margin:0.3rem 0;">
                    <div class="tank-bar-fill" style="width:${Math.min(100, t.porcentaje_stock)}%; background:${t.en_alerta ? '#ef4444' : '#0f2744'};"></div>
                  </div>
                  <small class="text-muted mono">Actual: ${UI.galones(t.stock_actual)} gln · Libre: <strong>${UI.galones(t.capacidad_libre)} gln</strong> · Cap: ${UI.galones(t.capacidad_galones)} gln</small>
                </div>
              `).join('')}
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Historial de Recepciones de Cisterna</h3>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <th>Fecha</th><th>Tanque</th><th>Guía</th><th>Proveedor</th>
                  <th class="text-right">Guía (gln)</th><th class="text-right">Medido Varillaje</th>
                  <th class="text-right">Diferencia</th><th>Tipo</th>
                </tr>
              </thead>
              <tbody>
                ${data.recepciones.map((r) => {
                  const cls = r.tipo_diferencia === 'MERMA' ? 'badge-danger' : (r.tipo_diferencia === 'SOBRANTE' ? 'badge-info' : 'badge-success');
                  return `
                    <tr>
                      <td>${UI.esc(r.fecha_recepcion)}</td>
                      <td class="mono">${UI.esc(r.tanque_codigo)}</td>
                      <td class="mono">${UI.esc(r.guia_remision)}</td>
                      <td>${UI.esc(r.proveedor_nombre)}</td>
                      <td class="text-right mono">${UI.galones(r.galones_guia)}</td>
                      <td class="text-right mono"><strong>${UI.galones(r.galones_medidos)}</strong></td>
                      <td class="text-right mono">${Number(r.diferencia_galones) > 0 ? '+' : ''}${UI.galones(r.diferencia_galones)}</td>
                      <td><span class="badge ${cls}">${UI.esc(r.tipo_diferencia)}</span></td>
                    </tr>
                  `;
                }).join('')}
              </tbody>
            </table>
          </div>
        </div>
      `;

      const selTanque = document.getElementById('rec-tanque');
      const vIni = document.getElementById('rec-vini');
      const vFin = document.getElementById('rec-vfin');
      const gGuia = document.getElementById('rec-gal-guia');
      const preview = document.getElementById('rec-preview');

      function syncVarillajeBase() {
        const opt = selTanque.options[selTanque.selectedIndex];
        if (opt) {
          vIni.value = Number(opt.dataset.stock).toFixed(3);
          vFin.value = (Number(opt.dataset.stock) + Number(gGuia.value || 0)).toFixed(3);
        }
        calcPreview();
      }

      function calcPreview() {
        const opt = selTanque.options[selTanque.selectedIndex];
        const libre = opt ? Number(opt.dataset.libre) : 0;
        const med = Number(vFin.value || 0) - Number(vIni.value || 0);
        const guia = Number(gGuia.value || 0);
        const dif = med - guia;
        const tipo = dif < 0 ? 'MERMA' : (dif > 0 ? 'SOBRANTE' : 'EXACTO');
        const exceso = med > libre ? '<br><strong style="color:#b91c1c;">¡Excede la capacidad libre del tanque!</strong>' : '';
        preview.innerHTML = `Medido por varillaje: <strong>${UI.galones(med)} gln</strong> · Diferencia vs guía: <strong>${dif > 0 ? '+' : ''}${UI.galones(dif)} gln (${tipo})</strong> · Capacidad libre: ${UI.galones(libre)} gln${exceso}`;
      }

      selTanque.addEventListener('change', syncVarillajeBase);
      [vIni, vFin, gGuia].forEach((el) => el.addEventListener('input', calcPreview));
      syncVarillajeBase();

      document.getElementById('form-recepcion').addEventListener('submit', async (e) => {
        e.preventDefault();
        const ruc = document.getElementById('rec-ruc').value.trim();
        if (!Validators.validarRuc(ruc)) {
          UI.toast('El RUC del proveedor debe tener 11 dígitos válidos.', 'error');
          return;
        }
        const btn = document.getElementById('btn-guardar-rec');
        await Api.withLock(btn, async () => {
          try {
            await Api.post('api/recepciones/registrar', {
              tanque_id: Number(selTanque.value),
              proveedor_ruc: ruc,
              proveedor_nombre: document.getElementById('rec-prov').value.trim(),
              guia_remision: document.getElementById('rec-guia').value.trim(),
              fecha_recepcion: document.getElementById('rec-fecha').value,
              galones_guia: Number(gGuia.value),
              varillaje_inicial: Number(vIni.value),
              varillaje_final: Number(vFin.value),
              observaciones: document.getElementById('rec-obs').value.trim()
            });
            UI.toast('Recepción registrada y stock actualizado según varillaje.');
            load();
          } catch (err) {
            UI.toast(err.message, 'error');
          }
        });
      });
    }

    await load();
  }

  return { render };
})();
