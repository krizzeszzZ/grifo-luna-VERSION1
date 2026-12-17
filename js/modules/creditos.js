/**
 * Módulo SPA: Crédito Corporativo, Placas Autorizadas y Facturación Quincenal de Vales.
 */
window.Modules = window.Modules || {};

window.Modules.creditos = (function () {
  async function render(container) {
    const rol = window.GRIFO_CONFIG.user.rol_codigo;
    const esAdmin = rol === 'admin';
    const puedeFacturar = rol === 'admin' || rol === 'supervisor';

    async function load() {
      container.innerHTML = UI.loadingHtml('Cargando clientes de crédito y vales...');
      try {
        const res = await Api.get('api/creditos');
        draw(res.data);
      } catch (err) {
        container.innerHTML = `<div class="alert alert-danger">${UI.esc(err.message)}</div>`;
      }
    }

    function draw(data) {
      const clientesRuc = data.clientes.filter((c) => c.tipo_doc_abrev === 'RUC');

      container.innerHTML = `
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">Clientes de Crédito Corporativo y Placas Autorizadas</h2>
            ${esAdmin ? `<button type="button" id="btn-nuevo-cc" class="btn btn-primary">+ Habilitar Línea de Crédito</button>` : ''}
          </div>

          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <th>RUC / Empresa</th><th class="text-right">Límite</th><th class="text-right">Saldo Usado</th>
                  <th class="text-right">Disponible</th><th>Vales Pendientes</th><th>Placas Autorizadas</th><th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                ${data.creditos.map((cc) => `
                  <tr>
                    <td>
                      <strong>${UI.esc(cc.razon_social_nombre)}</strong><br>
                      <small class="mono text-muted">RUC ${UI.esc(cc.ruc)}</small>
                    </td>
                    <td class="text-right mono">${UI.moneda(cc.limite_credito)}</td>
                    <td class="text-right mono">${UI.moneda(cc.saldo_actual)}</td>
                    <td class="text-right mono"><strong>${UI.moneda(cc.saldo_disponible)}</strong></td>
                    <td>
                      <span class="badge ${cc.vales_pendientes > 0 ? 'badge-warning' : 'badge-neutral'}">
                        ${cc.vales_pendientes} (${UI.moneda(cc.monto_pendiente)})
                      </span>
                    </td>
                    <td>
                      <div style="display:flex; flex-wrap:wrap; gap:0.3rem;">
                        ${cc.placas.map((p) => `
                          <span class="badge ${p.activo ? 'badge-info' : 'badge-neutral'} mono" title="${UI.esc(p.vehiculo_descripcion || '')}">
                            ${UI.esc(p.placa)}
                            ${esAdmin ? `<button type="button" data-toggle-placa="${p.id}" data-estado="${p.activo ? 0 : 1}" style="border:none;background:none;cursor:pointer;margin-left:4px;font-weight:800;" title="Activar/Desactivar">${p.activo ? '×' : '+'}</button>` : ''}
                          </span>
                        `).join('')}
                        ${esAdmin ? `<button type="button" class="btn btn-outline btn-sm" data-add-placa="${cc.id}">+ Placa</button>` : ''}
                      </div>
                    </td>
                    <td>
                      ${puedeFacturar && Number(cc.vales_pendientes) > 0 ? `
                        <button type="button" class="btn btn-accent btn-sm" data-facturar-cc="${cc.id}" data-nombre="${UI.esc(cc.razon_social_nombre)}" data-monto="${cc.monto_pendiente}">
                          Facturar Quincena
                        </button>
                      ` : '<span class="text-muted">Al día</span>'}
                    </td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Registro de Vales de Crédito</h3>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <th>N° Vale</th><th>Empresa</th><th>Placa</th><th>Conductor</th>
                  <th>Quincena</th><th class="text-right">Galones</th><th class="text-right">Monto</th>
                  <th>Estado</th><th>Factura Emitida</th>
                </tr>
              </thead>
              <tbody>
                ${data.vales.length ? data.vales.map((v) => `
                  <tr>
                    <td class="mono"><strong>${UI.esc(v.numero_vale)}</strong></td>
                    <td>${UI.esc(v.razon_social_nombre)}</td>
                    <td class="mono">${UI.esc(v.placa)}</td>
                    <td>${UI.esc(v.conductor)}</td>
                    <td class="mono">${UI.esc(v.periodo_quincena)}</td>
                    <td class="text-right mono">${UI.galones(v.galones_total)}</td>
                    <td class="text-right mono">${UI.moneda(v.monto_total)}</td>
                    <td><span class="badge ${v.estado === 'PENDIENTE' ? 'badge-warning' : 'badge-success'}">${UI.esc(v.estado)}</span></td>
                    <td class="mono">${v.comp_serie ? `${UI.esc(v.comp_serie)}-${String(v.comp_numero).padStart(8, '0')}` : '-'}</td>
                  </tr>
                `).join('') : '<tr><td colspan="9" class="text-center text-muted">Sin vales registrados.</td></tr>'}
              </tbody>
            </table>
          </div>
        </div>
      `;

      const btnNuevoCc = document.getElementById('btn-nuevo-cc');
      if (btnNuevoCc) {
        btnNuevoCc.addEventListener('click', () => {
          const opts = clientesRuc.map((c) => `<option value="${c.id}">${UI.esc(c.numero_documento)} - ${UI.esc(c.razon_social_nombre)}</option>`).join('');
          const modal = UI.showModal('Habilitar / Editar Línea de Crédito', `
            <form id="form-cc">
              <div class="form-group">
                <label class="form-label">Cliente (Solo RUC 11 dígitos)</label>
                <select id="cc-cli" class="form-control" required>${opts}</select>
              </div>
              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label">Límite de Crédito (S/)</label>
                  <input id="cc-lim" type="number" step="0.01" min="100" class="form-control mono" value="3000.00" required>
                </div>
                <div class="form-group">
                  <label class="form-label">Días de Crédito</label>
                  <input id="cc-dias" type="number" min="1" max="60" class="form-control mono" value="15" required>
                </div>
              </div>
              <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Guardar Línea de Crédito</button>
              </div>
            </form>
          `);
          modal.querySelector('#form-cc').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = modal.querySelector('button[type="submit"]');
            await Api.withLock(btn, async () => {
              try {
                await Api.post('api/creditos/guardar', {
                  cliente_id: Number(modal.querySelector('#cc-cli').value),
                  limite_credito: Number(modal.querySelector('#cc-lim').value),
                  dias_credito: Number(modal.querySelector('#cc-dias').value),
                  activo: 1
                });
                UI.toast('Línea de crédito guardada.');
                modal.remove();
                load();
              } catch (err) {
                UI.toast(err.message, 'error');
              }
            });
          });
        });
      }

      container.querySelectorAll('[data-add-placa]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const ccId = Number(btn.dataset.addPlaca);
          const modal = UI.showModal('Autorizar Placa de Vehículo', `
            <form id="form-placa">
              <div class="form-group">
                <label class="form-label">Placa (ej. W4K-812)</label>
                <input id="pl-num" type="text" class="form-control mono" maxlength="10" style="text-transform:uppercase;" required>
              </div>
              <div class="form-group">
                <label class="form-label">Vehículo / Marca</label>
                <input id="pl-veh" type="text" class="form-control" placeholder="Ej. Camioneta Hilux">
              </div>
              <div class="form-group">
                <label class="form-label">Conductor Habitual</label>
                <input id="pl-cond" type="text" class="form-control">
              </div>
              <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Autorizar Placa</button>
              </div>
            </form>
          `);
          modal.querySelector('#form-placa').addEventListener('submit', async (e) => {
            e.preventDefault();
            const submit = modal.querySelector('button[type="submit"]');
            await Api.withLock(submit, async () => {
              try {
                await Api.post('api/creditos/placa', {
                  cliente_credito_id: ccId,
                  placa: modal.querySelector('#pl-num').value.trim(),
                  vehiculo_descripcion: modal.querySelector('#pl-veh').value.trim(),
                  conductor_habitual: modal.querySelector('#pl-cond').value.trim()
                });
                UI.toast('Placa autorizada correctamente.');
                modal.remove();
                load();
              } catch (err) {
                UI.toast(err.message, 'error');
              }
            });
          });
        });
      });

      container.querySelectorAll('[data-toggle-placa]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          try {
            await Api.post('api/creditos/placa/estado', {
              id: Number(btn.dataset.togglePlaca),
              activo: Number(btn.dataset.estado)
            });
            UI.toast('Estado de placa actualizado.');
            load();
          } catch (err) {
            UI.toast(err.message, 'error');
          }
        });
      });

      container.querySelectorAll('[data-facturar-cc]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const ccId = Number(btn.dataset.facturarCc);
          const nombre = btn.dataset.nombre;
          const monto = btn.dataset.monto;
          const ok = await UI.confirmModal(
            'Emitir Factura Quincenal Agrupada',
            `<p>Se agruparán todos los vales pendientes de <strong>${UI.esc(nombre)}</strong> por un total de <strong>${UI.moneda(monto)}</strong> en una sola Factura Electrónica (F001) y se liberará el saldo de su línea de crédito.</p>`,
            'Emitir Factura Única'
          );
          if (!ok) return;

          await Api.withLock(btn, async () => {
            try {
              const res = await Api.post('api/creditos/facturar-quincena', {
                cliente_credito_id: ccId,
                liberar_saldo: true
              });
              UI.toast(`Factura ${res.data.comprobante.numero_completo} emitida por ${UI.moneda(res.data.monto_total)}.`);
              load();
            } catch (err) {
              UI.toast(err.message, 'error');
            }
          });
        });
      });
    }

    await load();
  }

  return { render };
})();
