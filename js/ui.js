/**
 * Utilidades de interfaz: toasts con icono, modales animados, skeletons,
 * contadores animados, paleta fija de combustibles y gráficos con respaldo.
 */
window.UI = (function () {
  const chartRegistry = new Map();

  function esc(str) {
    const div = document.createElement('div');
    div.textContent = str === null || str === undefined ? '' : String(str);
    return div.innerHTML;
  }

  function moneda(val) {
    const n = Number(val || 0);
    return 'S/ ' + n.toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function galones(val) {
    const n = Number(val || 0);
    return n.toLocaleString('es-PE', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
  }

  /**
   * Colores fijos por combustible (Diésel B5 = azul, Gasohol 90 = ámbar, Gasohol 95 = violeta).
   */
  function fuelKey(nombreOCodigo) {
    const txt = String(nombreOCodigo || '').toUpperCase();
    if (txt.includes('95')) return 'g95';
    if (txt.includes('90')) return 'g90';
    return 'diesel';
  }

  function fuelColor(nombreOCodigo) {
    const key = fuelKey(nombreOCodigo);
    if (key === 'g95') return '#7C3AED';
    if (key === 'g90') return '#F59E0B';
    return '#2563EB';
  }

  function toast(message, type = 'success') {
    const container = document.getElementById('toast-container');
    if (!container) return;
    const iconMap = {
      success: 'checkCircle',
      error: 'xCircle',
      warning: 'alert',
      info: 'info'
    };
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    const iconHtml = window.Icons ? Icons.get(iconMap[type] || 'info', 18) : '';
    el.innerHTML = `${iconHtml}<span>${esc(message)}</span>`;
    container.appendChild(el);
    setTimeout(() => {
      el.remove();
    }, 3800);
  }

  function confirmModal(title, messageHtml, confirmText = 'Confirmar', danger = false) {
    return new Promise((resolve) => {
      const root = document.getElementById('modal-root');
      const wrap = document.createElement('div');
      wrap.className = 'modal-overlay';
      wrap.innerHTML = `
        <div class="modal-box" role="dialog" aria-modal="true">
          <div class="modal-header">
            <h3 class="card-title">${esc(title)}</h3>
            <button type="button" class="btn-icon" data-act="cancel" aria-label="Cerrar">✕</button>
          </div>
          <div>${messageHtml}</div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline" data-act="cancel">Cancelar</button>
            <button type="button" class="btn ${danger ? 'btn-danger' : 'btn-primary'}" data-act="ok">${esc(confirmText)}</button>
          </div>
        </div>
      `;
      root.appendChild(wrap);

      const close = (result) => {
        wrap.remove();
        resolve(result);
      };

      wrap.querySelectorAll('[data-act="cancel"]').forEach((b) => b.addEventListener('click', () => close(false)));
      wrap.querySelector('[data-act="ok"]').addEventListener('click', () => close(true));
    });
  }

  function showModal(title, bodyHtml) {
    const root = document.getElementById('modal-root');
    const wrap = document.createElement('div');
    wrap.className = 'modal-overlay';
    wrap.innerHTML = `
      <div class="modal-box" role="dialog" aria-modal="true">
        <div class="modal-header">
          <h3 class="card-title">${esc(title)}</h3>
          <button type="button" class="btn-icon" data-close="1" aria-label="Cerrar">✕</button>
        </div>
        <div class="modal-body">${bodyHtml}</div>
      </div>
    `;
    root.appendChild(wrap);
    wrap.querySelector('[data-close="1"]').addEventListener('click', () => wrap.remove());
    wrap.addEventListener('click', (e) => {
      if (e.target === wrap) wrap.remove();
    });
    return wrap;
  }

  function loadingHtml(text = 'Cargando datos...') {
    return `
      <div class="card" aria-busy="true" aria-label="${esc(text)}">
        <div class="skeleton skeleton-title"></div>
        <div class="grid-kpi">
          <div class="skeleton skeleton-block"></div>
          <div class="skeleton skeleton-block"></div>
          <div class="skeleton skeleton-block"></div>
          <div class="skeleton skeleton-block"></div>
        </div>
        <div class="skeleton skeleton-line" style="width:85%;"></div>
        <div class="skeleton skeleton-line" style="width:65%;"></div>
        <p class="text-muted" style="font-size:0.84rem; margin:0.5rem 0 0;">${esc(text)}</p>
      </div>
    `;
  }

  function emptyState(title, subtitle = '', iconName = 'inbox') {
    const iconHtml = window.Icons ? Icons.get(iconName, 24) : '';
    return `
      <div class="empty-state">
        <div class="empty-state-icon">${iconHtml}</div>
        <strong>${esc(title)}</strong>
        ${subtitle ? `<small class="text-muted">${esc(subtitle)}</small>` : ''}
      </div>
    `;
  }

  /**
   * Anima contadores KPI respetando prefers-reduced-motion.
   */
  function animateCounters(root) {
    if (!root) return;
    const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const els = root.querySelectorAll('[data-count-to]');
    els.forEach((el) => {
      const target = Number(el.dataset.countTo || 0);
      const decimals = Number(el.dataset.decimals || 0);
      const prefix = el.dataset.prefix || '';
      const suffix = el.dataset.suffix || '';

      const formatVal = (val) => prefix + val.toLocaleString('es-PE', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals
      }) + suffix;

      if (reduce || target === 0) {
        el.textContent = formatVal(target);
        return;
      }

      const duration = 520;
      const start = performance.now();
      function tick(now) {
        const progress = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - progress, 3);
        el.textContent = formatVal(target * eased);
        if (progress < 1) {
          requestAnimationFrame(tick);
        } else {
          el.textContent = formatVal(target);
        }
      }
      requestAnimationFrame(tick);
    });
  }

  /**
   * Renderiza un gráfico con Chart.js adaptado al tema actual, o barras HTML de respaldo.
   */
  function renderChartOrFallback(containerEl, key, type, labels, datasets, unitPrefix = '') {
    if (!containerEl) return;

    if (chartRegistry.has(key)) {
      chartRegistry.get(key).destroy();
      chartRegistry.delete(key);
    }

    if (!labels.length) {
      containerEl.innerHTML = emptyState('Sin datos en el rango', 'Ajusta las fechas o filtros para visualizar resultados.', 'chart');
      return;
    }

    if (typeof window.Chart === 'function') {
      const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
      const textColor = isDark ? '#cbd5e1' : '#475569';
      const gridColor = isDark ? 'rgba(148,163,184,0.14)' : 'rgba(15,23,42,0.07)';

      containerEl.innerHTML = '<canvas></canvas>';
      const ctx = containerEl.querySelector('canvas').getContext('2d');
      const chart = new window.Chart(ctx, {
        type,
        data: { labels, datasets },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: {
              position: 'bottom',
              labels: { color: textColor, boxWidth: 12, padding: 14 }
            }
          },
          scales: type === 'doughnut' ? {} : {
            x: { ticks: { color: textColor }, grid: { color: gridColor } },
            y: { ticks: { color: textColor }, grid: { color: gridColor } }
          }
        }
      });
      chartRegistry.set(key, chart);
      return;
    }

    const values = datasets[0]?.data || [];
    const maxVal = Math.max(...values.map((v) => Number(v) || 0), 1);
    const itemsHtml = labels.map((lbl, idx) => {
      const val = Number(values[idx] || 0);
      const pct = Math.min(100, Math.round((val / maxVal) * 100));
      const color = Array.isArray(datasets[0]?.backgroundColor)
        ? datasets[0].backgroundColor[idx] || '#0f2744'
        : datasets[0]?.backgroundColor || '#0f2744';
      return `
        <div class="fallback-bar-item">
          <div class="fallback-bar-head">
            <span>${esc(lbl)}</span>
            <span class="mono">${esc(unitPrefix)}${val.toLocaleString('es-PE', { maximumFractionDigits: 2 })}</span>
          </div>
          <div class="tank-bar">
            <div class="tank-bar-fill" style="width:${pct}%; background:${esc(color)};"></div>
          </div>
        </div>
      `;
    }).join('');
    containerEl.innerHTML = `<div class="fallback-bar-list">${itemsHtml}</div>`;
  }

  return {
    esc,
    moneda,
    galones,
    fuelKey,
    fuelColor,
    toast,
    confirmModal,
    showModal,
    loadingHtml,
    emptyState,
    animateCounters,
    renderChartOrFallback
  };
})();
