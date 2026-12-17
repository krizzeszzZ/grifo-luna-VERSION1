/**
 * Módulo SPA: Administración (Tanques, Surtidores, Mangueras, Clientes, Usuarios, Parámetros SUNAT y Auditoría).
 */
window.Modules = window.Modules || {};

window.Modules.admin = (function () {
  async function render(container) {
    let tab = 'infra';

    async function load() {
      container.innerHTML = UI.loadingHtml('Cargando panel administrativo...');
      try {
        const [tanqRes, cliRes, usrRes, catRes, audRes] = await Promise.all([
          Api.get('api/tanques'),
          Api.get('api/admin/clientes'),
          Api.get('api/admin/usuarios'),
          Api.get('api/admin/catalogos'),
          Api.get('api/reportes/auditoria')
        ]);
        draw({
          tanques: tanqRes.data,
          clientes: cliRes.data,
          usuarios: usrRes.data,
          catalogos: catRes.data,
          auditoria: audRes.data.auditoria
        });
      } catch (err) {
        container.innerHTML = `<div class="alert alert-danger">${UI.esc(err.message)}</div>`;
      }
    }

    function draw(all) {
      container.innerHTML = `
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">Administración y Configuración del Sistema</h2>
          </div>

          <div class="tabs">
            <button type="button" class="tab-btn ${tab === 'infra' ? 'active' : ''}" data-tab="infra">Tanques y Surtidores</button>
            <button type="button" class="tab-btn ${tab === 'clientes' ? 'active' : ''}" data-tab="clientes">Clientes</button>
            <button type="button" class="tab-btn ${tab === 'usuarios' ? 'active' : ''}" data-tab="usuarios">Usuarios y Roles</button>
            <button type="button" class="tab-btn ${tab === 'parametros' ? 'active' : ''}" data-tab="parametros">Parámetros IGV / Series</button>
            <button type="button" class="tab-btn ${tab === 'auditoria' ? 'active' : ''}" data-tab="auditoria">Auditoría</button>
          </div>

          <div id="admin-tab-body"></div>
        </div>
      `;

      container.querySelectorAll('.tab-btn').forEach((b) => {
        b.addEventListener('click', () => {
          tab = b.dataset.tab;
          draw(all);
        });
      });

      const body = document.getElementById('admin-tab-body');
      if (tab === 'infra') renderInfra(body, all.tanques);
      if (tab === 'clientes') renderClientes(body, all.clientes);
      if (tab === 'usuarios') renderUsuarios(body, all.usuarios);
      if (tab === 'parametros') renderParametros(body, all.catalogos);
      if (tab === 'auditoria') renderAuditoria(body, all.auditoria);
    }

    function renderInfra(body, tData) {
      body.innerHTML = `
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.65rem;">
          <h3 style="margin:0;">Tanques</h3>
          <button type="button" id="btn-add-tanque" class="btn btn-primary btn-sm">+ Nuevo Tanque</button>
        </div>
        <div class="table-wrap" style="margin-bottom:1.25rem;">
          <table class="table">
            <thead><tr><th>Código</th><th>Nombre</th><th>Combustible</th><th class="text-right">Capacidad</th><th class="text-right">Stock Actual</th><th>%</th><th>Acción</th></tr></thead>
            <tbody>
              ${tData.tanques.map((t) => `
                <tr>
                  <td class="mono"><strong>${UI.esc(t.codigo)}</strong></td>
                  <td>${UI.esc(t.nombre)}</td>
                  <td>${UI.esc(t.combustible_nombre)}</td>
                  <td class="text-right mono">${UI.galones(t.capacidad_galones)}</td>
                  <td class="text-right mono">${UI.galones(t.stock_actual)}</td>
                  <td><span class="badge ${t.en_alerta ? 'badge-danger' : 'badge-success'}">${t.porcentaje_stock}%</span></td>
                  <td><button type="button" class="btn btn-outline btn-sm" data-edit-tanque="${t.id}">Editar</button></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.65rem;">
          <h3 style="margin:0;">Surtidores y Mangueras</h3>
          <div style="display:flex; gap:0.5rem;">
            <button type="button" id="btn-add-surtidor" class="btn btn-outline btn-sm">+ Surtidor</button>
            <button type="button" id="btn-add-manguera" class="btn btn-primary btn-sm">+ Manguera</button>
          </div>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Manguera</th><th>Surtidor</th><th>Tanque</th><th>Combustible</th><th class="text-right">Contómetro Actual</th><th>Estado</th></tr></thead>
            <tbody>
              ${tData.mangueras.map((m) => `
                <tr>
                  <td class="mono"><strong>${UI.esc(m.codigo)}</strong></td>
                  <td>${UI.esc(m.surtidor_codigo)} (${UI.esc(m.isla)})</td>
                  <td class="mono">${UI.esc(m.tanque_codigo)}</td>
                  <td>${UI.esc(m.combustible_nombre)}</td>
                  <td class="text-right mono">${UI.galones(m.contometro_actual)}</td>
                  <td><span class="badge ${m.activo ? 'badge-success' : 'badge-neutral'}">${m.activo ? 'Activa' : 'Inactiva'}</span></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;

      function openTanqueModal(tanque = null) {
        const esEdicion = Boolean(tanque);
        const combOpts = tData.combustibles.map((c) =>
          `<option value="${c.id}" ${esEdicion && Number(c.id) === Number(tanque.combustible_id) ? 'selected' : ''}>${UI.esc(c.nombre)}</option>`
        ).join('');

        const modal = UI.showModal(esEdicion ? `Editar Tanque ${UI.esc(tanque.codigo)}` : 'Nuevo Tanque', `
          <form id="f-tk">
            <div class="form-grid">
              <div class="form-group"><label class="form-label">Código</label><input id="tk-cod" class="form-control mono" placeholder="TK-04" value="${esEdicion ? UI.esc(tanque.codigo) : ''}" required></div>
              <div class="form-group"><label class="form-label">Combustible</label><select id="tk-comb" class="form-control">${combOpts}</select></div>
            </div>
            <div class="form-group"><label class="form-label">Nombre</label><input id="tk-nom" class="form-control" value="${esEdicion ? UI.esc(tanque.nombre) : ''}" required></div>
            <div class="form-grid">
              <div class="form-group"><label class="form-label">Capacidad (gln)</label><input id="tk-cap" type="number" step="0.001" class="form-control mono" value="${esEdicion ? UI.esc(tanque.capacidad_galones) : '3000'}" required></div>
              ${esEdicion
                ? `<div class="form-group"><label class="form-label">Alerta Mínima (%)</label><input id="tk-alerta" type="number" step="0.01" min="1" max="90" class="form-control mono" value="${UI.esc(tanque.alerta_minima_pct)}" required></div>`
                : `<div class="form-group"><label class="form-label">Stock Inicial (gln)</label><input id="tk-stk" type="number" step="0.001" min="0" class="form-control mono" value="0" required></div>`
              }
            </div>
            ${esEdicion ? `<small class="form-hint">El stock actual (${UI.galones(tanque.stock_actual)} gln) solo cambia por movimientos del Kardex (recepciones, despachos o ajustes).</small>` : ''}
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Guardar Tanque</button></div>
          </form>
        `);

        modal.querySelector('#f-tk').addEventListener('submit', async (e) => {
          e.preventDefault();
          await Api.withLock(modal.querySelector('button[type="submit"]'), async () => {
            try {
              const payload = {
                ...(esEdicion ? { id: Number(tanque.id) } : {}),
                codigo: modal.querySelector('#tk-cod').value.trim(),
                nombre: modal.querySelector('#tk-nom').value.trim(),
                combustible_id: Number(modal.querySelector('#tk-comb').value),
                capacidad_galones: Number(modal.querySelector('#tk-cap').value),
                alerta_minima_pct: esEdicion ? Number(modal.querySelector('#tk-alerta').value) : 20,
                activo: esEdicion ? Number(tanque.activo) : 1
              };
              if (!esEdicion) {
                payload.stock_actual = Number(modal.querySelector('#tk-stk').value);
              }
              await Api.post('api/tanques/guardar', payload);
              UI.toast(esEdicion ? 'Tanque actualizado.' : 'Tanque registrado.');
              modal.remove();
              load();
            } catch (err) { UI.toast(err.message, 'error'); }
          });
        });
      }

      body.querySelector('#btn-add-tanque').addEventListener('click', () => openTanqueModal(null));
      body.querySelectorAll('[data-edit-tanque]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const t = tData.tanques.find((item) => Number(item.id) === Number(btn.dataset.editTanque));
          if (t) openTanqueModal(t);
        });
      });

      body.querySelector('#btn-add-surtidor').addEventListener('click', () => {
        const modal = UI.showModal('Nuevo Surtidor', `
          <form id="f-surt">
            <div class="form-group"><label class="form-label">Código</label><input id="su-cod" class="form-control mono" placeholder="SURT-03" required></div>
            <div class="form-group"><label class="form-label">Nombre</label><input id="su-nom" class="form-control" required></div>
            <div class="form-group"><label class="form-label">Isla</label><input id="su-isla" class="form-control" value="Isla C" required></div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Guardar Surtidor</button></div>
          </form>
        `);
        modal.querySelector('#f-surt').addEventListener('submit', async (e) => {
          e.preventDefault();
          await Api.withLock(modal.querySelector('button[type="submit"]'), async () => {
            try {
              await Api.post('api/surtidores/guardar', {
                codigo: modal.querySelector('#su-cod').value.trim(),
                nombre: modal.querySelector('#su-nom').value.trim(),
                isla: modal.querySelector('#su-isla').value.trim(),
                activo: 1
              });
              UI.toast('Surtidor registrado.');
              modal.remove();
              load();
            } catch (err) { UI.toast(err.message, 'error'); }
          });
        });
      });

      body.querySelector('#btn-add-manguera').addEventListener('click', () => {
        const surtOpts = tData.surtidores.map((s) => `<option value="${s.id}">${UI.esc(s.codigo)} - ${UI.esc(s.nombre)}</option>`).join('');
        const tkOpts = tData.tanques.map((t) => `<option value="${t.id}">${UI.esc(t.codigo)} (${UI.esc(t.combustible_nombre)})</option>`).join('');
        const combOpts = tData.combustibles.map((c) => `<option value="${c.id}">${UI.esc(c.nombre)}</option>`).join('');
        const modal = UI.showModal('Nueva Manguera', `
          <form id="f-mang">
            <div class="form-grid">
              <div class="form-group"><label class="form-label">Código</label><input id="mg-cod" class="form-control mono" placeholder="M5-DB5" required></div>
              <div class="form-group"><label class="form-label">N° Manguera</label><input id="mg-num" type="number" min="1" class="form-control mono" value="1" required></div>
            </div>
            <div class="form-group"><label class="form-label">Surtidor</label><select id="mg-surt" class="form-control">${surtOpts}</select></div>
            <div class="form-group"><label class="form-label">Tanque</label><select id="mg-tk" class="form-control">${tkOpts}</select></div>
            <div class="form-group"><label class="form-label">Combustible</label><select id="mg-comb" class="form-control">${combOpts}</select></div>
            <div class="form-group"><label class="form-label">Contómetro Inicial</label><input id="mg-cont" type="number" step="0.001" class="form-control mono" value="0.000" required></div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Guardar Manguera</button></div>
          </form>
        `);
        modal.querySelector('#f-mang').addEventListener('submit', async (e) => {
          e.preventDefault();
          await Api.withLock(modal.querySelector('button[type="submit"]'), async () => {
            try {
              await Api.post('api/mangueras/guardar', {
                codigo: modal.querySelector('#mg-cod').value.trim(),
                numero_manguera: Number(modal.querySelector('#mg-num').value),
                surtidor_id: Number(modal.querySelector('#mg-surt').value),
                tanque_id: Number(modal.querySelector('#mg-tk').value),
                combustible_id: Number(modal.querySelector('#mg-comb').value),
                contometro_actual: Number(modal.querySelector('#mg-cont').value),
                activo: 1
              });
              UI.toast('Manguera registrada.');
              modal.remove();
              load();
            } catch (err) { UI.toast(err.message, 'error'); }
          });
        });
      });
    }

    function renderClientes(body, cData) {
      body.innerHTML = `
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.65rem;">
          <h3 style="margin:0;">Clientes (Catálogo 06 SUNAT)</h3>
          <button type="button" id="btn-add-cli" class="btn btn-primary btn-sm">+ Nuevo Cliente</button>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Tipo Doc.</th><th>Número</th><th>Nombre / Razón Social</th><th>Dirección</th><th>Teléfono</th></tr></thead>
            <tbody>
              ${cData.clientes.map((c) => `
                <tr>
                  <td><span class="badge badge-neutral">${UI.esc(c.tipo_doc_abrev)}</span></td>
                  <td class="mono">${UI.esc(c.numero_documento)}</td>
                  <td><strong>${UI.esc(c.razon_social_nombre)}</strong></td>
                  <td>${UI.esc(c.direccion || '-')}</td>
                  <td>${UI.esc(c.telefono || '-')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;

      body.querySelector('#btn-add-cli').addEventListener('click', () => {
        const tipoOpts = cData.tipos_documento.map((t) => `<option value="${t.id}">${UI.esc(t.codigo)} - ${UI.esc(t.nombre)}</option>`).join('');
        const modal = UI.showModal('Nuevo Cliente SUNAT', `
          <form id="f-cli">
            <div class="form-grid">
              <div class="form-group"><label class="form-label">Tipo Documento</label><select id="cl-tipo" class="form-control">${tipoOpts}</select></div>
              <div class="form-group"><label class="form-label">Número Documento</label><input id="cl-num" class="form-control mono" required></div>
            </div>
            <div class="form-group"><label class="form-label">Razón Social / Nombre Completo</label><input id="cl-nom" class="form-control" required></div>
            <div class="form-group"><label class="form-label">Dirección</label><input id="cl-dir" class="form-control"></div>
            <div class="form-grid">
              <div class="form-group"><label class="form-label">Teléfono</label><input id="cl-tel" class="form-control"></div>
              <div class="form-group"><label class="form-label">Email</label><input id="cl-mail" type="email" class="form-control"></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Guardar Cliente</button></div>
          </form>
        `);
        modal.querySelector('#f-cli').addEventListener('submit', async (e) => {
          e.preventDefault();
          await Api.withLock(modal.querySelector('button[type="submit"]'), async () => {
            try {
              await Api.post('api/admin/clientes/guardar', {
                tipo_documento_id: Number(modal.querySelector('#cl-tipo').value),
                numero_documento: modal.querySelector('#cl-num').value.trim(),
                razon_social_nombre: modal.querySelector('#cl-nom').value.trim(),
                direccion: modal.querySelector('#cl-dir').value.trim(),
                telefono: modal.querySelector('#cl-tel').value.trim(),
                email: modal.querySelector('#cl-mail').value.trim()
              });
              UI.toast('Cliente registrado.');
              modal.remove();
              load();
            } catch (err) { UI.toast(err.message, 'error'); }
          });
        });
      });
    }

    function renderUsuarios(body, uData) {
      body.innerHTML = `
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.65rem;">
          <h3 style="margin:0;">Usuarios y Roles del Sistema</h3>
          <button type="button" id="btn-add-usr" class="btn btn-primary btn-sm">+ Nuevo Usuario</button>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Usuario</th><th>Nombre Completo</th><th>DNI</th><th>Rol</th><th>Último Acceso</th><th>Estado</th></tr></thead>
            <tbody>
              ${uData.usuarios.map((u) => `
                <tr>
                  <td class="mono"><strong>${UI.esc(u.username)}</strong></td>
                  <td>${UI.esc(u.nombre_completo)}</td>
                  <td class="mono">${UI.esc(u.dni)}</td>
                  <td><span class="badge badge-info">${UI.esc(u.rol_nombre)}</span></td>
                  <td>${UI.esc(u.ultimo_login || 'Nunca')}</td>
                  <td><span class="badge ${u.activo ? 'badge-success' : 'badge-danger'}">${u.activo ? 'Activo' : 'Inactivo'}</span></td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;

      body.querySelector('#btn-add-usr').addEventListener('click', () => {
        const rolOpts = uData.roles.map((r) => `<option value="${r.id}">${UI.esc(r.nombre)}</option>`).join('');
        const modal = UI.showModal('Nuevo Usuario', `
          <form id="f-usr">
            <div class="form-grid">
              <div class="form-group"><label class="form-label">Usuario (login)</label><input id="us-user" class="form-control" required></div>
              <div class="form-group"><label class="form-label">Rol</label><select id="us-rol" class="form-control">${rolOpts}</select></div>
            </div>
            <div class="form-group"><label class="form-label">Nombre Completo</label><input id="us-nom" class="form-control" required></div>
            <div class="form-grid">
              <div class="form-group"><label class="form-label">DNI (8 dígitos)</label><input id="us-dni" maxlength="8" class="form-control mono" required></div>
              <div class="form-group"><label class="form-label">Contraseña (mín. 6)</label><input id="us-pwd" type="password" minlength="6" class="form-control" required></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Crear Usuario</button></div>
          </form>
        `);
        modal.querySelector('#f-usr').addEventListener('submit', async (e) => {
          e.preventDefault();
          await Api.withLock(modal.querySelector('button[type="submit"]'), async () => {
            try {
              await Api.post('api/admin/usuarios/guardar', {
                username: modal.querySelector('#us-user').value.trim(),
                rol_id: Number(modal.querySelector('#us-rol').value),
                nombre_completo: modal.querySelector('#us-nom').value.trim(),
                dni: modal.querySelector('#us-dni').value.trim(),
                password: modal.querySelector('#us-pwd').value,
                activo: 1
              });
              UI.toast('Usuario creado.');
              modal.remove();
              load();
            } catch (err) { UI.toast(err.message, 'error'); }
          });
        });
      });
    }

    function renderParametros(body, cat) {
      const p = cat.parametros;
      const afectId = p.tipo_afectacion_igv_defecto?.valor || '1';
      const umbral = p.alerta_stock_tanque_pct?.valor || '20';
      const empresa = p.nombre_empresa?.valor || '';
      const dir = p.direccion_empresa?.valor || '';

      body.innerHTML = `
        <div class="grid-2">
          <div>
            <h3>Parámetros Tributarios (IGV / Amazonía) y Alertas</h3>
            <form id="f-params">
              <div class="form-group">
                <label class="form-label" for="pm-afect">Zona de operación</label>
                <select id="pm-afect" class="form-control">
                  ${cat.afectaciones.map((a) => {
                    let etiqueta = a.nombre;
                    if (String(a.codigo_sunat) === '10') etiqueta = `Gravado IGV ${Number(a.porcentaje_igv)}%`;
                    else if (String(a.codigo_sunat) === '20') etiqueta = 'Exonerado Amazonía (Ley 27037)';
                    return `<option value="${a.id}" ${String(a.id) === String(afectId) ? 'selected' : ''}>${UI.esc(etiqueta)}</option>`;
                  }).join('')}
                </select>
                <small class="form-hint">Fuente única para el cálculo de IGV en combustibles y productos sin excepción.</small>
              </div>
              <div class="form-group">
                <label class="form-label">Umbral de Alerta de Tanques (%)</label>
                <input id="pm-umbral" type="number" min="5" max="80" class="form-control mono" value="${UI.esc(umbral)}">
              </div>
              <div class="form-group">
                <label class="form-label">Razón Social Empresa</label>
                <input id="pm-emp" type="text" class="form-control" value="${UI.esc(empresa)}">
              </div>
              <div class="form-group">
                <label class="form-label">Dirección Fiscal</label>
                <input id="pm-dir" type="text" class="form-control" value="${UI.esc(dir)}">
              </div>
              <button type="submit" id="btn-save-params" class="btn btn-primary">Guardar Parámetros</button>
            </form>
          </div>

          <div>
            <h3>Series de Comprobantes SUNAT</h3>
            <div class="table-wrap">
              <table class="table">
                <thead><tr><th>Tipo</th><th>Serie</th><th class="text-right">Correlativo Actual</th><th>Estado</th></tr></thead>
                <tbody>
                  ${cat.series.map((s) => `
                    <tr>
                      <td>${UI.esc(s.tipo_comprobante)}</td>
                      <td class="mono"><strong>${UI.esc(s.serie)}</strong></td>
                      <td class="text-right mono">${String(s.correlativo_actual).padStart(8, '0')}</td>
                      <td><span class="badge ${s.activo ? 'badge-success' : 'badge-neutral'}">${s.activo ? 'Activa' : 'Inactiva'}</span></td>
                    </tr>
                  `).join('')}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      `;

      body.querySelector('#f-params').addEventListener('submit', async (e) => {
        e.preventDefault();
        await Api.withLock(body.querySelector('#btn-save-params'), async () => {
          try {
            await Api.post('api/admin/parametros/guardar', {
              tipo_afectacion_igv_defecto: Number(body.querySelector('#pm-afect').value),
              alerta_stock_tanque_pct: Number(body.querySelector('#pm-umbral').value),
              nombre_empresa: body.querySelector('#pm-emp').value.trim(),
              direccion_empresa: body.querySelector('#pm-dir').value.trim()
            });
            UI.toast('Parámetros del sistema actualizados.');
            load();
          } catch (err) { UI.toast(err.message, 'error'); }
        });
      });
    }

    function renderAuditoria(body, rows) {
      body.innerHTML = `
        <h3>Bitácora de Auditoría (Últimas 100 acciones)</h3>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Fecha/Hora</th><th>Usuario</th><th>Acción</th><th>Tabla / ID</th><th>Detalle</th><th>IP</th></tr></thead>
            <tbody>
              ${rows.map((a) => `
                <tr>
                  <td class="mono">${UI.esc(a.created_at)}</td>
                  <td>${UI.esc(a.nombre_completo || a.username || 'Sistema')}</td>
                  <td><span class="badge badge-info">${UI.esc(a.accion)}</span></td>
                  <td class="mono">${UI.esc(a.tabla)} #${UI.esc(a.registro_id || '-')}</td>
                  <td><small class="mono">${UI.esc(a.detalle_json || '')}</small></td>
                  <td class="mono">${UI.esc(a.ip_address || '')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    await load();
  }

  return { render };
})();
