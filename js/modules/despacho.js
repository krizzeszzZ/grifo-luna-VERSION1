/**
 * Módulo SPA: Despacho de Combustible (optimizado táctil con colores fijos por combustible).
 */
window.Modules = window.Modules || {};

window.Modules.despacho = (function () {
  async function render(container) {
    container.innerHTML = UI.loadingHtml('Cargando isla de despacho...');
    let data;
    try {
      const res = await Api.get('api/despachos/inicial');
      data = res.data;
    } catch (err) {
      container.innerHTML = `<div class="alert alert-danger">${Icons.get('xCircle', 18)}<span>${UI.esc(err.message)}</span></div>`;
      return;
    }

    if (!data.turno_activo) {
      container.innerHTML = `
        <div class="card">
          <div class="alert alert-warning">
            ${Icons.get('alert', 18)}
            <div><strong>Sin turno abierto:</strong> Un supervisor o administrador debe abrir el turno con las lecturas iniciales de contómetros antes de registrar despachos.</div>
          </div>
          <a href="#turnos" class="btn btn-primary">${Icons.get('clock', 16)} Ir a Control de Turnos</a>
        </div>
      `;
      return;
    }

    const user = window.GRIFO_CONFIG?.user || {};
    const rolCodigo = user.rol_codigo || '';
    const esGrifero = rolCodigo === 'grifero';
    const esSupervisorOAdmin = rolCodigo === 'supervisor' || rolCodigo === 'admin';

    const precioPorComb = {};
    data.precios.forEach((p) => {
      precioPorComb[p.combustible_id] = p;
    });

    function getManguerasVisibles() {
      if (!esGrifero) return data.mangueras;
      const asignaciones = Array.isArray(data.asignaciones) ? data.asignaciones : [];
      const surtidoresAsignados = new Set(
        asignaciones
          .filter((a) => Number(a.grifero_id) === Number(user.id))
          .map((a) => Number(a.surtidor_id))
      );
      return data.mangueras.filter((m) => surtidoresAsignados.has(Number(m.surtidor_id)));
    }

    function getGriferosParaManguera(manguera) {
      if (!manguera) return [];
      const asignaciones = Array.isArray(data.asignaciones) ? data.asignaciones : [];
      const vistos = new Set();
      return asignaciones.filter((a) => {
        if (Number(a.surtidor_id) !== Number(manguera.surtidor_id)) return false;
        const gId = Number(a.grifero_id);
        if (vistos.has(gId)) return false;
        vistos.add(gId);
        return true;
      });
    }

    let selectedManguera = getManguerasVisibles()[0] || null;
    let selectedGriferoId = null;
    let selectedTipoComp = 'BOLETA';
    let modo = 'MONTO';
    let validacionCredito = null;

    function filtrarClientesPorComprobante(clientes, tipoComp) {
      if (tipoComp === 'FACTURA') {
        return clientes.filter((c) => String(c.tipo_doc_codigo) === '6');
      }
      return clientes.filter((c) => ['1', '4', '7'].includes(String(c.tipo_doc_codigo)));
    }

    function renderClienteOptions(clientes, tipoComp) {
      const lista = filtrarClientesPorComprobante(clientes, tipoComp);
      if (!lista.length) {
        return '<option value="">Sin clientes compatibles registrados</option>';
      }
      return lista.map((c) =>
        `<option value="${c.id}" data-doc-tipo="${c.tipo_doc_abrev}" data-doc-num="${UI.esc(c.numero_documento)}">${UI.esc(c.tipo_doc_abrev)} ${UI.esc(c.numero_documento)} - ${UI.esc(c.razon_social_nombre)}</option>`
      ).join('');
    }

    function getPrecioActual() {
      if (!selectedManguera) return 0;
      const p = precioPorComb[selectedManguera.combustible_id];
      return p ? Number(p.precio_galon) : 0;
    }

    function renderView() {
      const afect = data.afectacion;
      const tasa = Number(afect.porcentaje_igv || 0);
      const esGravado = Number(afect.es_gravado) === 1;
      const manguerasVisibles = getManguerasVisibles();
      if (!selectedManguera || !manguerasVisibles.some((m) => Number(m.id) === Number(selectedManguera.id))) {
        selectedManguera = manguerasVisibles[0] || null;
      }
      const griferosSurtidor = esSupervisorOAdmin ? getGriferosParaManguera(selectedManguera) : [];
      if (esSupervisorOAdmin) {
        if (!griferosSurtidor.some((g) => Number(g.grifero_id) === Number(selectedGriferoId))) {
          selectedGriferoId = griferosSurtidor[0] ? Number(griferosSurtidor[0].grifero_id) : null;
        }
      }

      const mangueraTiles = manguerasVisibles.length
        ? manguerasVisibles.map((m) => {
          const p = precioPorComb[m.combustible_id];
          const sel = selectedManguera && selectedManguera.id === m.id ? 'selected' : '';
          const fKey = UI.fuelKey(m.combustible_nombre);
          return `
            <button type="button" class="touch-tile fuel-${fKey} ${sel}" data-manguera-id="${m.id}">
              <div class="touch-tile-top">
                <span class="badge badge-fuel-${fKey}">${UI.esc(m.surtidor_codigo)} · ${UI.esc(m.codigo)}</span>
                <span style="color:${UI.fuelColor(m.combustible_nombre)};">${Icons.get('fuel', 19)}</span>
              </div>
              <strong style="font-size:1.08rem;">${UI.esc(m.combustible_nombre)}</strong>
              <span class="mono touch-tile-price">
                ${p ? UI.moneda(p.precio_galon) : 'Sin precio'} <small class="text-muted" style="font-size:0.75rem;">/ gln</small>
              </span>
              <small class="text-muted mono">Tanque: ${UI.galones(m.tanque_stock)} gln</small>
            </button>
          `;
        }).join('')
        : `<div class="alert alert-warning" style="grid-column:1 / -1;">${Icons.get('alert', 18)}<span>No tienes surtidores asignados en el turno activo. Solicita al supervisor que te asigne un surtidor.</span></div>`;

      const clienteOptions = renderClienteOptions(data.clientes, selectedTipoComp);

      const creditoOptions = data.creditos.map((cc) =>
        `<option value="${cc.id}">${UI.esc(cc.razon_social_nombre)} (Disp: ${UI.moneda(cc.saldo_disponible)})</option>`
      ).join('');

      container.innerHTML = `
        <div class="alert alert-info" style="justify-content:space-between; align-items:center; flex-wrap:wrap;">
          <div style="display:flex; align-items:center; gap:0.5rem;">
            ${Icons.get('clock', 18)}
            <span><strong>Turno activo:</strong> <span class="mono">${UI.esc(data.turno_activo.codigo)}</span> · Supervisor: ${UI.esc(data.turno_activo.supervisor_nombre)}</span>
          </div>
          <span class="badge badge-neutral">IGV vigente: ${UI.esc(afect.nombre)}</span>
        </div>

        <div class="grid-despacho">
          <div class="card">
            <div class="card-header">
              <h2 class="card-title">${Icons.get('fuel', 20)}1. Seleccione Manguera y Monto / Galones</h2>
            </div>

            <div class="touch-grid" id="desp-mangueras">
              ${mangueraTiles}
            </div>

            <hr style="border:none; border-top:1px solid var(--color-border); margin:1.1rem 0;">

            <div style="display:flex; gap:0.55rem; margin-bottom:0.9rem;">
              <button type="button" id="modo-monto" class="btn ${modo === 'MONTO' ? 'btn-accent' : 'btn-outline'}" style="flex:1;">Por Monto (S/)</button>
              <button type="button" id="modo-galones" class="btn ${modo === 'GALONES' ? 'btn-accent' : 'btn-outline'}" style="flex:1;">Por Galones (GLN)</button>
            </div>

            <div class="quick-amounts" id="quick-pills" style="margin-bottom:0.95rem;">
              ${modo === 'MONTO'
                ? [10, 20, 30, 50, 100, 150].map((v) => `<button type="button" class="quick-pill" data-val="${v}">S/ ${v}</button>`).join('')
                : [2, 5, 10, 15, 20, 50].map((v) => `<button type="button" class="quick-pill" data-val="${v}">${v} GLN</button>`).join('')
              }
            </div>

            <div class="form-grid">
              <div class="form-group">
                <label class="form-label" for="desp-valor">${modo === 'MONTO' ? 'Monto a cobrar (S/)' : 'Cantidad de galones (3 dec.)'}</label>
                <input id="desp-valor" type="number" step="${modo === 'MONTO' ? '0.10' : '0.001'}" min="0.001" class="form-control mono" style="font-size:1.45rem; font-weight:800; padding:0.72rem 0.9rem;" value="${modo === 'MONTO' ? '50.00' : '3.000'}">
              </div>

              <div class="form-group">
                <label class="form-label">Cálculo en vivo</label>
                <div class="calc-live-panel">
                  <div class="calc-live-row"><span>Galones:</span><strong id="calc-galones" class="mono">0.000 gln</strong></div>
                  <div class="calc-live-row"><span>Valor Venta:</span><span id="calc-vv" class="mono">S/ 0.00</span></div>
                  <div class="calc-live-row"><span>IGV (${tasa}%):</span><span id="calc-igv" class="mono">S/ 0.00</span></div>
                  <div class="calc-live-row calc-live-total"><span>Total:</span><strong id="calc-total" class="mono">S/ 0.00</strong></div>
                </div>
              </div>
            </div>
          </div>

          <div class="card">
            <div class="card-header">
              <h2 class="card-title">${Icons.get('receipt', 20)}2. Pago y Comprobante</h2>
            </div>

            <form id="desp-form">
              ${esSupervisorOAdmin ? `
                <div class="form-group">
                  <label class="form-label" for="desp-grifero">Grifero que Despacha</label>
                  <select id="desp-grifero" class="form-control" ${griferosSurtidor.length ? '' : 'disabled'}>
                    ${griferosSurtidor.length
                      ? griferosSurtidor.map((g) => `<option value="${g.grifero_id}" ${Number(g.grifero_id) === Number(selectedGriferoId) ? 'selected' : ''}>${UI.esc(g.grifero_nombre)} (${UI.esc(g.surtidor_codigo)})</option>`).join('')
                      : '<option value="">Sin grifero asignado a este surtidor</option>'}
                  </select>
                </div>
              ` : ''}

              <div class="form-group">
                <label class="form-label" for="desp-medio">Medio de Pago</label>
                <select id="desp-medio" class="form-control">
                  <option value="EFECTIVO">Efectivo (S/)</option>
                  <option value="TARJETA">Tarjeta Débito / Crédito</option>
                  <option value="YAPE_PLIN">Yape / Plin</option>
                  <option value="VALE_CREDITO">Vale de Crédito Corporativo</option>
                </select>
              </div>

              <div id="bloque-contado">
                <div class="form-group">
                  <label class="form-label" for="desp-tipo-comp">Comprobante SUNAT</label>
                  <select id="desp-tipo-comp" class="form-control">
                    <option value="BOLETA" ${selectedTipoComp === 'BOLETA' ? 'selected' : ''}>Boleta Electrónica (B001)</option>
                    <option value="FACTURA" ${selectedTipoComp === 'FACTURA' ? 'selected' : ''}>Factura Electrónica (F001 - RUC + Placa)</option>
                  </select>
                </div>

                <div class="form-group">
                  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.2rem;">
                    <label class="form-label" for="desp-cliente" style="margin:0;">Cliente</label>
                    <button type="button" id="btn-nuevo-cliente-rapido" class="btn btn-outline btn-sm">${Icons.get('plus', 14)} Nuevo</button>
                  </div>
                  <select id="desp-cliente" class="form-control">${clienteOptions}</select>
                </div>
              </div>

              <div id="bloque-vale" class="hidden">
                <div class="form-group">
                  <label class="form-label" for="desp-cc-id">Empresa Crédito (opcional si valida por placa)</label>
                  <select id="desp-cc-id" class="form-control">
                    <option value="">Buscar por placa automáticamente</option>
                    ${creditoOptions}
                  </select>
                </div>
                <div class="form-group">
                  <label class="form-label" for="desp-conductor">Conductor</label>
                  <input id="desp-conductor" type="text" class="form-control" placeholder="Nombre del conductor">
                </div>
                <div id="vale-validacion-box" class="alert alert-info hidden"></div>
              </div>

              <div class="form-group">
                <label class="form-label" for="desp-placa">Placa del Vehículo <span id="placa-req-hint" class="text-muted">(Obligatoria en Factura y Vale)</span></label>
                <div style="display:flex; gap:0.5rem;">
                  <input id="desp-placa" type="text" class="form-control mono" placeholder="Ej. W4K-812" maxlength="10" style="text-transform:uppercase;">
                  <button type="button" id="btn-validar-placa" class="btn btn-outline hidden">Validar</button>
                </div>
              </div>

              <button type="submit" id="btn-registrar-despacho" class="btn btn-accent btn-lg" style="width:100%; margin-top:0.6rem;" ${!selectedManguera || (esSupervisorOAdmin && !griferosSurtidor.length) ? 'disabled' : ''}>
                ${Icons.get('checkCircle', 20)} Registrar Despacho
              </button>
            </form>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <h3 class="card-title">${Icons.get('clock', 18)}Últimos Despachos del Turno Activo</h3>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <th>Hora</th><th>Manguera</th><th>Combustible</th>
                  <th class="text-right">Galones</th><th class="text-right">P.U.</th>
                  <th class="text-right">Total</th><th>Medio Pago</th>
                  <th>Placa</th><th>Comprobante / Vale</th>
                </tr>
              </thead>
              <tbody>
                ${data.despachos.length ? data.despachos.map((d) => {
                  const fKey = UI.fuelKey(d.combustible_nombre);
                  return `
                    <tr>
                      <td class="mono">${UI.esc((d.fecha_hora || '').slice(11, 19))}</td>
                      <td class="mono">${UI.esc(d.manguera_codigo)}</td>
                      <td><span class="badge badge-fuel-${fKey}">${UI.esc(d.combustible_nombre)}</span></td>
                      <td class="text-right mono">${UI.galones(d.galones)}</td>
                      <td class="text-right mono">${UI.moneda(d.precio_unitario)}</td>
                      <td class="text-right mono"><strong>${UI.moneda(d.total)}</strong></td>
                      <td><span class="badge badge-neutral">${UI.esc(d.medio_pago)}</span></td>
                      <td class="mono">${UI.esc(d.placa || '-')}</td>
                      <td class="mono">
                        ${d.comp_serie
                          ? `${UI.esc(d.comp_serie)}-${String(d.comp_numero).padStart(8, '0')}`
                          : (d.numero_vale ? `<span class="badge badge-warning">${UI.esc(d.numero_vale)}</span>` : 'Ticket')}
                      </td>
                    </tr>
                  `;
                }).join('') : `<tr><td colspan="9">${UI.emptyState('Sin despachos en este turno', 'Registra el primer despacho usando los surtidores de arriba.', 'fuel')}</td></tr>`}
              </tbody>
            </table>
          </div>
        </div>
      `;

      const valorInput = document.getElementById('desp-valor');
      const medioSelect = document.getElementById('desp-medio');
      const placaInput = document.getElementById('desp-placa');
      const btnValidarPlaca = document.getElementById('btn-validar-placa');

      function recalcular() {
        const precio = getPrecioActual();
        const raw = Number(valorInput.value || 0);
        let gln = 0;
        let tot = 0;
        if (precio > 0 && raw > 0) {
          if (modo === 'MONTO') {
            tot = Math.round(raw * 100) / 100;
            gln = Math.round((tot / precio) * 1000) / 1000;
          } else {
            gln = Math.round(raw * 1000) / 1000;
            tot = Math.round(gln * precio * 100) / 100;
          }
        }
        let vv = tot;
        let igv = 0;
        if (esGravado && tasa > 0) {
          vv = Math.round((tot / (1 + tasa / 100)) * 100) / 100;
          igv = Math.round((tot - vv) * 100) / 100;
        }
        document.getElementById('calc-galones').textContent = UI.galones(gln) + ' gln';
        document.getElementById('calc-vv').textContent = UI.moneda(vv);
        document.getElementById('calc-igv').textContent = UI.moneda(igv);
        document.getElementById('calc-total').textContent = UI.moneda(tot);
      }

      recalcular();

      container.querySelectorAll('[data-manguera-id]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const id = Number(btn.dataset.mangueraId);
          selectedManguera = manguerasVisibles.find((m) => Number(m.id) === id) || selectedManguera;
          renderView();
        });
      });

      const griferoSelect = document.getElementById('desp-grifero');
      if (griferoSelect) {
        griferoSelect.addEventListener('change', () => {
          selectedGriferoId = griferoSelect.value ? Number(griferoSelect.value) : null;
        });
      }

      document.getElementById('modo-monto').addEventListener('click', () => {
        modo = 'MONTO';
        renderView();
      });
      document.getElementById('modo-galones').addEventListener('click', () => {
        modo = 'GALONES';
        renderView();
      });

      container.querySelectorAll('.quick-pill').forEach((pill) => {
        pill.addEventListener('click', () => {
          valorInput.value = pill.dataset.val;
          recalcular();
        });
      });

      valorInput.addEventListener('input', recalcular);

      const tipoCompSelect = document.getElementById('desp-tipo-comp');
      const clienteSelect = document.getElementById('desp-cliente');
      if (tipoCompSelect && clienteSelect) {
        tipoCompSelect.addEventListener('change', () => {
          selectedTipoComp = tipoCompSelect.value;
          clienteSelect.innerHTML = renderClienteOptions(data.clientes, selectedTipoComp);
        });
      }

      medioSelect.addEventListener('change', () => {
        const esVale = medioSelect.value === 'VALE_CREDITO';
        document.getElementById('bloque-contado').classList.toggle('hidden', esVale);
        document.getElementById('bloque-vale').classList.toggle('hidden', !esVale);
        btnValidarPlaca.classList.toggle('hidden', !esVale);
      });

      btnValidarPlaca.addEventListener('click', async () => {
        const placa = placaInput.value.trim();
        if (!Validators.validarPlaca(placa)) {
          UI.toast('Ingrese una placa válida (ej. W4K-812).', 'warning');
          return;
        }
        try {
          const ccId = document.getElementById('desp-cc-id').value;
          const res = await Api.get('api/creditos/validar-placa', { placa, cliente_credito_id: ccId });
          validacionCredito = res.data.autorizacion;
          const box = document.getElementById('vale-validacion-box');
          box.classList.remove('hidden');
          box.innerHTML = `${Icons.get('checkCircle', 18)}<div><strong>${UI.esc(validacionCredito.razon_social_nombre)}</strong><br>Disponible: <strong>${UI.moneda(validacionCredito.saldo_disponible)}</strong> / Límite: ${UI.moneda(validacionCredito.limite_credito)}</div>`;
          if (validacionCredito.conductor_habitual && !document.getElementById('desp-conductor').value) {
            document.getElementById('desp-conductor').value = validacionCredito.conductor_habitual;
          }
        } catch (err) {
          validacionCredito = null;
          UI.toast(err.message, 'error');
        }
      });

      document.getElementById('btn-nuevo-cliente-rapido').addEventListener('click', () => {
        const modal = UI.showModal('Registrar Cliente Rápido', `
          <form id="modal-cli-form">
            <div class="form-group">
              <label class="form-label">Tipo Documento</label>
              <select id="mc-tipo" class="form-control">
                <option value="1">DNI (8 dígitos)</option>
                <option value="3">RUC (11 dígitos)</option>
                <option value="2">Carné de Extranjería</option>
                <option value="4">Pasaporte</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Número de Documento</label>
              <input id="mc-num" type="text" class="form-control" required>
            </div>
            <div class="form-group">
              <label class="form-label">Nombre o Razón Social</label>
              <input id="mc-nombre" type="text" class="form-control" required>
            </div>
            <div class="form-group">
              <label class="form-label">Dirección</label>
              <input id="mc-dir" type="text" class="form-control">
            </div>
            <div class="modal-footer">
              <button type="submit" class="btn btn-primary">Guardar Cliente</button>
            </div>
          </form>
        `);

        modal.querySelector('#modal-cli-form').addEventListener('submit', async (e) => {
          e.preventDefault();
          const btn = modal.querySelector('button[type="submit"]');
          await Api.withLock(btn, async () => {
            try {
              const payload = {
                tipo_documento_id: Number(modal.querySelector('#mc-tipo').value),
                numero_documento: modal.querySelector('#mc-num').value.trim(),
                razon_social_nombre: modal.querySelector('#mc-nombre').value.trim(),
                direccion: modal.querySelector('#mc-dir').value.trim()
              };
              if (payload.tipo_documento_id === 3 && !Validators.validarRuc(payload.numero_documento)) {
                throw new Error('RUC inválido (debe tener 11 dígitos y dígito verificador SUNAT válido).');
              }
              if (payload.tipo_documento_id === 1 && !Validators.validarDni(payload.numero_documento)) {
                throw new Error('El DNI debe tener 8 dígitos.');
              }
              const res = await Api.post('api/admin/clientes/guardar', payload);
              UI.toast('Cliente registrado.');
              modal.remove();
              selectedTipoComp = payload.tipo_documento_id === 3 ? 'FACTURA' : 'BOLETA';
              const fresh = await Api.get('api/despachos/inicial');
              data = fresh.data;
              renderView();
              const sel = document.getElementById('desp-cliente');
              if (sel && res.data?.id) sel.value = String(res.data.id);
            } catch (err) {
              UI.toast(err.message, 'error');
            }
          });
        });
      });

      document.getElementById('desp-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!selectedManguera) {
          UI.toast('Seleccione una manguera.', 'warning');
          return;
        }
        let griferoIdPayload = null;
        if (esSupervisorOAdmin) {
          const griferoEl = document.getElementById('desp-grifero');
          griferoIdPayload = griferoEl ? Number(griferoEl.value || 0) : 0;
          if (!griferoIdPayload) {
            UI.toast('Seleccione un grifero asignado al surtidor.', 'warning');
            return;
          }
        }
        const medio = medioSelect.value;
        const tipoComp = document.getElementById('desp-tipo-comp').value;
        const clienteIdVal = Number(document.getElementById('desp-cliente').value || 0);
        const placa = placaInput.value.trim();

        if (medio !== 'VALE_CREDITO' && !clienteIdVal) {
          UI.toast('Seleccione un cliente válido para emitir el comprobante.', 'warning');
          return;
        }

        if (medio !== 'VALE_CREDITO' && tipoComp === 'FACTURA') {
          if (!Validators.validarPlaca(placa)) {
            UI.toast('La Factura exige ingresar una placa válida (ej. W4K-812).', 'warning');
            return;
          }
        }
        if (medio === 'VALE_CREDITO' && !Validators.validarPlaca(placa)) {
          UI.toast('Para Vale de Crédito ingrese una placa autorizada.', 'warning');
          return;
        }

        const btn = document.getElementById('btn-registrar-despacho');
        await Api.withLock(btn, async () => {
          try {
            const payload = {
              manguera_id: selectedManguera.id,
              ...(esSupervisorOAdmin ? { grifero_id: griferoIdPayload } : {}),
              modo,
              monto: modo === 'MONTO' ? Number(valorInput.value) : null,
              galones: modo === 'GALONES' ? Number(valorInput.value) : null,
              medio_pago: medio,
              tipo_comprobante: tipoComp,
              cliente_id: clienteIdVal || 1,
              cliente_credito_id: document.getElementById('desp-cc-id').value || null,
              conductor: document.getElementById('desp-conductor').value.trim(),
              placa
            };
            const res = await Api.post('api/despachos/registrar', payload);
            const r = res.data;
            const docMsg = r.comprobante
              ? ` · ${r.comprobante.numero_completo}`
              : (r.numero_vale ? ` · Vale ${r.numero_vale}` : '');
            UI.toast(`Despacho ${UI.galones(r.galones)} gln (${UI.moneda(r.total)})${docMsg}`);

            const fresh = await Api.get('api/despachos/inicial');
            data = fresh.data;
            const visibles = getManguerasVisibles();
            selectedManguera = visibles.find((m) => selectedManguera && Number(m.id) === Number(selectedManguera.id)) || visibles[0] || null;
            renderView();
          } catch (err) {
            UI.toast(err.message, 'error');
          }
        });
      });
    }

    renderView();
  }

  return { render };
})();
