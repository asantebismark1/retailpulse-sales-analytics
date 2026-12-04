// Powers the New Sale / Edit Sale form: add/remove line items, auto-calc totals,
// and item-number autocomplete against the products table via api/search.php.

let lineItemIndex = document.querySelectorAll('.line-item-row').length || 0;

function addLineItem() {
  const container = document.getElementById('line-items');
  const template = document.getElementById('line-item-template').innerHTML.replace(/__INDEX__/g, lineItemIndex);
  const wrapper = document.createElement('div');
  wrapper.innerHTML = template;
  container.appendChild(wrapper.firstElementChild);
  lineItemIndex++;
  recalcGrandTotal();
}

function removeLineItem(btn) {
  const row = btn.closest('.line-item-row');
  if (document.querySelectorAll('.line-item-row').length <= 1) return; // keep at least one row
  row.remove();
  recalcGrandTotal();
}

function recalcLineTotal(row) {
  const qty = parseFloat(row.querySelector('.line-qty').value) || 0;
  const price = parseFloat(row.querySelector('.line-price').value) || 0;
  row.querySelector('.line-total').value = (qty * price).toFixed(2);
  recalcGrandTotal();
}

function recalcGrandTotal() {
  let total = 0;
  document.querySelectorAll('.line-total').forEach(el => total += parseFloat(el.value) || 0);
  const grand = document.getElementById('grand-total');
  if (grand) grand.textContent = fmtMoney(total);
}

document.addEventListener('input', (e) => {
  if (e.target.classList.contains('line-qty') || e.target.classList.contains('line-price')) {
    recalcLineTotal(e.target.closest('.line-item-row'));
  }
});

document.addEventListener('DOMContentLoaded', recalcGrandTotal);

// Item-number lookup: fills description/category/price from a previously sold product
let itemLookupTimer = null;
document.addEventListener('input', (e) => {
  if (!e.target.classList.contains('line-item-no')) return;
  const row = e.target.closest('.line-item-row');
  const term = e.target.value.trim();
  clearTimeout(itemLookupTimer);
  if (term.length < 2) return;
  itemLookupTimer = setTimeout(async () => {
    try {
      const results = await fetchJSON(`${BASE_URL}/api/search.php?type=product&q=${encodeURIComponent(term)}`);
      const list = row.querySelector('.item-suggestions');
      if (!list) return;
      list.innerHTML = results.map(p =>
        `<option value="${p.item_no}">${p.item_description} — ${p.category_name || 'Uncategorized'}</option>`
      ).join('');
    } catch (err) { /* silent — suggestions are a convenience, not required */ }
  }, 250);
});
