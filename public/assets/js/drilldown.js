// Renders drill-down detail into a Bootstrap modal when a branch/product/category is clicked.
// Each analytics page wires its own chart's onClick to one of these functions.

function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function ensureDrilldownModal() {
  if (document.getElementById('drilldownModal')) return;
  const html = `
  <div class="modal fade" id="drilldownModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="drilldownTitle">Details</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body" id="drilldownBody">Loading…</div>
      </div>
    </div>
  </div>`;
  document.body.insertAdjacentHTML('beforeend', html);
}

async function openDrilldown(type, id, label) {
  ensureDrilldownModal();
  const modalEl = document.getElementById('drilldownModal');
  const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
  document.getElementById('drilldownTitle').textContent = label;
  document.getElementById('drilldownBody').innerHTML = '<p class="text-muted mb-0">Loading…</p>';
  modal.show();

  try {
    let url = `${BASE_URL}/api/drilldown_${type}.php?id=${encodeURIComponent(id)}`;
    if (typeof DASHBOARD_START !== 'undefined' && typeof DASHBOARD_END !== 'undefined') {
      url += `&date_from=${encodeURIComponent(DASHBOARD_START)}&date_to=${encodeURIComponent(DASHBOARD_END)}`;
    } else {
      const params = new URLSearchParams(window.location.search);
      if (params.get('date_from')) url += `&date_from=${encodeURIComponent(params.get('date_from'))}`;
      if (params.get('date_to')) url += `&date_to=${encodeURIComponent(params.get('date_to'))}`;
    }
    const data = await fetchJSON(url);
    document.getElementById('drilldownBody').innerHTML = renderDrilldown(type, data);
  } catch (err) {
    document.getElementById('drilldownBody').innerHTML = '<p class="text-danger mb-0">Could not load details.</p>';
  }
}

function renderDrilldown(type, data) {
  const rows = (title, list, cols) => `
    <h6 class="mt-4 mb-2">${escapeHtml(title)}</h6>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead><tr>${cols.map(c => `<th>${escapeHtml(c)}</th>`).join('')}</tr></thead>
        <tbody>${list.map(r => `<tr>${Object.values(r).map(v => `<td>${escapeHtml(v)}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${cols.length}" class="text-muted">No data</td></tr>`}</tbody>
      </table>
    </div>`;

  const summary = data.summary || {};
  const stats = `
    <div class="stat-strip mb-2">
      <div class="stat"><div class="kpi-label">Revenue</div><div class="kpi-value">${fmtMoney(summary.revenue || 0)}</div></div>
      <div class="stat"><div class="kpi-label">Units</div><div class="kpi-value">${escapeHtml(summary.units || 0)}</div></div>
      <div class="stat"><div class="kpi-label">Transactions</div><div class="kpi-value">${escapeHtml(summary.transactions || 0)}</div></div>
    </div>`;

  if (type === 'branch') {
    return stats + rows('Top Products', data.top_products || [], ['Item', 'Revenue', 'Units']);
  }
  if (type === 'product') {
    return stats + rows('Branches Selling It', data.branches || [], ['Branch', 'Revenue', 'Units']);
  }
  if (type === 'category') {
    return stats + rows('Products in Category', data.products || [], ['Item', 'Revenue', 'Units']);
  }
  return stats;
}
