function hideBanner() {
  const banner = document.getElementById('banner') || document.querySelector('.banner, .hero');
  if (banner) {
    banner.style.display = 'none';
  }
}
async function searchProducts(event) {
  event.preventDefault();
  hideBanner();

  const params = new URLSearchParams({
    q: document.getElementById('q').value,
    category_id: document.getElementById('category_id').value
  });

  const res = await apiFetch('/api/catalog/products?' + params.toString());
  if (!res) return;

  const body = await res.json();
  const list = document.getElementById('product-list');

  if (!body.data || body.data.length === 0) {
    list.innerHTML = '<p>No products found.</p>';
    return;
  }

  let html = '';
  for (let i = 0; i < body.data.length; i++) {
    const p = body.data[i];
    html += '<div class="card"><h3>' + escapeHtml(p.name) + '</h3><p>$' + Number(p.price).toFixed(2) + '</p></div>';
  }
  list.innerHTML = html;
}

document.getElementById('search-form').addEventListener('submit', searchProducts);
document.getElementById('search-form').addEventListener('reset', loadProducts);