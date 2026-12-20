'use strict';

var currentUser = null;
var activeTab = 'products';

function switchTab(tabName) {
  if (tabName === 'admin' && (!currentUser || currentUser.is_admin !== 1)) {
    tabName = 'products';
  }
  activeTab = tabName;

  var panels = document.querySelectorAll('.tab-panel');
  for (var i = 0; i < panels.length; i++) {
    panels[i].classList.remove('active');
  }
  var target = document.getElementById('tab-' + tabName);
  if (target) target.classList.add('active');

  var buttons = document.querySelectorAll('.tab-btn');
  for (var j = 0; j < buttons.length; j++) {
    buttons[j].classList.toggle('active', buttons[j].getAttribute('data-tab') === tabName);
  }

  if (tabName === 'products') {
    loadProducts();
  } else if (tabName === 'cart') {
    loadCart();
  } else if (tabName === 'orders') {
    loadOrders();
  }else if (tabName === 'catalog') {
   loadCatalog();
  } else if (tabName === 'admin' && currentUser && currentUser.is_admin === 1) {
    renderAdminBox();
  }
}

function renderAdminBox() {
  var adminBox = document.getElementById('admin-box');
  if (!adminBox) return;
  if (currentUser && currentUser.is_admin === 1) {
    adminBox.innerHTML = '<button type="button" onclick="showSales()">Sales Report</button><div id="sales-box"></div>';
  } else {
    adminBox.innerHTML = '';
  }
}

function showBanner(message) {
  var banner = document.getElementById('error-banner');
  if (!banner) return;
  banner.textContent = message;
  banner.style.display = 'block';
}

function hideBanner() {
  var banner = document.getElementById('error-banner');
  if (banner) banner.style.display = 'none';
}

async function apiFetch(path, options) {
  try {
    var opts = options || {};
    opts.credentials = 'same-origin';
    var res = await fetch(path, opts);
    if (res.status === 503) {
      showBanner('A service is temporarily unavailable (503). Some features may not work.');
      return null;
    }
    return res;
  } catch (e) {
    showBanner('A service is unreachable. Some features may not work.');
    return null;
  }
}

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, function (c) {
    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
  });
}

async function checkUser() {
  var nav = document.getElementById('nav');
  var adminTabBtn = document.getElementById('admin-tab-btn');
  if (!nav) return;

  var res = await apiFetch('/api/auth/me');
  if (res && res.status === 200) {
    currentUser = await res.json();
    nav.innerHTML = '<span>' + escapeHtml(currentUser.username) + '</span> <button type="button" onclick="logoutUser()">Logout</button>';
    if (adminTabBtn) {
      adminTabBtn.style.display = currentUser.is_admin === 1 ? 'inline-block' : 'none';
    }
    renderAdminBox();
    loadCart();
    loadOrders();
  } else {
    currentUser = null;
    nav.innerHTML = '<a href="m1.auth/login.html">Login</a> <a href="m1.auth/register.html">Register</a>';
    if (adminTabBtn) adminTabBtn.style.display = 'none';
    renderAdminBox();
    var cartBox = document.getElementById('cart-box');
    if (cartBox) cartBox.innerHTML = '<p>Please log in to view your cart.</p>';
    var ordersBox = document.getElementById('orders-box');
    if (ordersBox) ordersBox.innerHTML = '<p>Please log in to view your orders.</p>';
    if (activeTab === 'admin') {
      switchTab('products');
    }
  }
}

async function logoutUser() {
  await apiFetch('/api/auth/logout', { method: 'POST' });
  checkUser();
}

async function loadProducts() {
  var res = await apiFetch('/api/catalog/products');
  if (!res) return;
  var body = await res.json();
  var list = document.getElementById('product-list');
  if (!list || !body.data) return;

  var html = '';
  for (var i = 0; i < body.data.length; i++) {
    var p = body.data[i];
    html += '<div class="card">';
    html += '<h3>' + escapeHtml(p.name) + '</h3>';
    html += '<p>$' + Number(p.price).toFixed(2) + ' (Stock: ' + p.stock + ')</p>';
    html += '<button type="button" onclick="addCart(' + p.id + ')">Add to Cart</button>';
    html += '</div>';
  }
  list.innerHTML = html;
}

async function addCart(productId) {
  hideBanner();
  var res = await apiFetch('/api/cart', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ product_id: productId, qty: 1 })
  });
  if (!res) return;
  if (res.status === 201) {
    loadCart();
  } else {
    var d = await res.json().catch(function () { return {}; });
    showBanner(d.error || 'Cannot add to cart');
  }
}

async function loadCart() {
  var box = document.getElementById('cart-box');
  if (!box) return;
  if (!currentUser) {
    box.innerHTML = '<p>Please log in to view your cart.</p>';
    return;
  }
  var res = await apiFetch('/api/cart');
  if (!res || res.status !== 200) return;
  var body = await res.json();
  var items = body.data || [];

  var html = '<h3>Cart (Total: $' + Number(body.total || 0).toFixed(2) + ')</h3>';
  for (var i = 0; i < items.length; i++) {
    var item = items[i];
    html += '<p>Product #' + item.product_id + ' x ' + item.qty + ' ($' + Number(item.subtotal).toFixed(2) + ') ';
    html += '<button type="button" onclick="removeCart(' + item.id + ')">Remove</button></p>';
  }
  html += '<button type="button" onclick="placeOrder()">Checkout</button>';
  box.innerHTML = html;
}

async function removeCart(id) {
  await apiFetch('/api/cart/' + id, { method: 'DELETE' });
  loadCart();
}


async function placeOrder() {
  hideBanner();
  var res = await apiFetch('/api/orders', { method: 'POST' });
  if (!res) return;
  if (res.status === 201) {
    loadCart();
    loadProducts();
    loadOrders();
  } else {
    var d = await res.json().catch(function () { return {}; });
    showBanner(d.error || 'Checkout failed');
  }
}

async function loadOrders() {
  var box = document.getElementById('orders-box');
  if (!box) return;
  if (!currentUser) {
    box.innerHTML = '<p>Please log in to view your orders.</p>';
    return;
  }
  var res = await apiFetch('/api/orders');
  if (!res || res.status !== 200) return;
  var body = await res.json();
  var orders = body.data || [];

  var html = '<h4>My Orders</h4>';
  for (var i = 0; i < orders.length; i++) {
    var o = orders[i];
    html += '<p>Order #' + o.id + ' - $' + Number(o.total).toFixed(2) + '</p>';
  }
  box.innerHTML = html;
}

async function showSales() {
  var res = await apiFetch('/api/admin/reports/sales');
  if (!res || res.status !== 200) return;
  var body = await res.json();
  var box = document.getElementById('sales-box');
  if (box) {
    box.innerHTML = '<p>Total Revenue: $' + Number(body.revenue || 0).toFixed(2) + '</p>';
  }
}

document.addEventListener('DOMContentLoaded', function () {
  checkUser();
  loadProducts();
});
async function loadCatalog() {
  var params = new URLSearchParams({
    q: document.getElementById('catalog-q').value,
    category_id: document.getElementById('catalog-category').value
  });

  var res = await apiFetch('/api/catalog/products?' + params.toString());
  if (!res) return;
  var body = await res.json();
  var list = document.getElementById('catalog-list');
  if (!list || !body.data) return;

  if (body.data.length === 0) {
    list.innerHTML = '<p>No products found.</p>';
    return;
  }

  var html = '';
  for (var i = 0; i < body.data.length; i++) {
    var p = body.data[i];
    html += '<div class="card">';
    html += '<h3>' + escapeHtml(p.name) + '</h3>';
    html += '<p>$' + Number(p.price).toFixed(2) + ' (Stock: ' + p.stock + ')</p>';
    html += '<button type="button" onclick="addCart(' + p.id + ')">Add to Cart</button>';
    html += '</div>';
  }
  list.innerHTML = html;
}