'use strict';

const productNames = {};

function showBanner(message) {
  const banner = document.getElementById('error-banner');
  if (!banner) return;
  banner.textContent = message;
  banner.style.display = 'block';
}

function hideBanner() {
  const banner = document.getElementById('error-banner');
  if (banner) banner.style.display = 'none';
}

async function apiFetch(path, options) {
  try {
    const res = await fetch(path, options);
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
  return String(s ?? '').replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[c]));
}

// --- M1: Auth ---
async function handleAuth(e, action) {
  e.preventDefault();
  hideBanner();
  const prefix = action === 'login' ? 'login' : 'reg';
  const username = document.getElementById(`${prefix}-user`).value.trim();
  const password = document.getElementById(`${prefix}-pass`).value;

  const res = await apiFetch(`/api/auth/${action}`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ username, password }),
  });
  if (!res) return;
  const data = await res.json().catch(() => ({}));
  if (!res.ok) return showBanner(data.error || 'Authentication failed');

  if (action === 'register') {
    document.getElementById('login-user').value = username;
    document.getElementById('login-pass').value = password;
    return handleAuth(e, 'login');
  }
  setLoggedIn(data);
}

async function logout() {
  hideBanner();
  await apiFetch('/api/auth/logout', { method: 'POST' });
  document.getElementById('user-status').textContent = 'Guest';
  document.getElementById('logout-btn').style.display = 'none';
  document.getElementById('auth-box').style.display = 'block';
  document.getElementById('cart-list').textContent = 'Log in to view your cart.';
  document.getElementById('cart-total').textContent = '';
  document.getElementById('orders-list').textContent = 'Log in to view your orders.';
  document.getElementById('invoice-box').style.display = 'none';
}

function setLoggedIn(user) {
  document.getElementById('user-status').textContent = `${user.username} (ID #${user.id})`;
  document.getElementById('logout-btn').style.display = 'inline-block';
  document.getElementById('auth-box').style.display = 'none';
  loadCart();
  loadOrders();
}

// --- M2: Catalog ---
async function loadProducts() {
  const res = await apiFetch('/api/catalog/products');
  if (!res) return;
  const body = await res.json();
  const list = document.getElementById('product-list');
  if (!list || !body.data) return;

  body.data.forEach((p) => { productNames[p.id] = p.name; });
  list.innerHTML = body.data.map((p) => `
    <div class="card">
      <h3>${escapeHtml(p.name)}</h3>
      <p>$${Number(p.price).toFixed(2)} — Stock: ${p.stock}</p>
      <button onclick="addToCart(${p.id})" ${p.stock <= 0 ? 'disabled' : ''}>Add to Cart</button>
    </div>
  `).join('');
}

// --- M3: Cart ---
async function loadCart() {
  const res = await apiFetch('/api/cart');
  if (!res || res.status === 401) return;
  const body = await res.json();
  const list = document.getElementById('cart-list');

  list.innerHTML = body.data.length
    ? body.data.map((i) => {
        const name = productNames[i.product_id] || `Product #${i.product_id}`;
        return `<p>${escapeHtml(name)} — $${Number(i.unit_price).toFixed(2)} × <strong>${i.qty}</strong> = $${Number(i.subtotal).toFixed(2)}
          <button class="sec" onclick="updateCart(${i.id}, ${i.qty - 1})">-</button>
          <button class="sec" onclick="updateCart(${i.id}, ${i.qty + 1})">+</button>
          <button class="del" onclick="removeCart(${i.id})">Remove</button></p>`;
      }).join('')
    : 'Cart is empty.';
  document.getElementById('cart-total').textContent = `Total: $${Number(body.total).toFixed(2)}`;
}

async function addToCart(productId) {
  hideBanner();
  const res = await apiFetch('/api/cart', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ product_id: productId, qty: 1 }),
  });
  if (!res) return;
  if (res.status === 401) return showBanner('Please login first.');
  loadCart();
}

async function updateCart(id, qty) {
  hideBanner();
  if (qty < 1) return removeCart(id);
  await apiFetch(`/api/cart/${id}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ qty }),
  });
  loadCart();
}

async function removeCart(id) {
  hideBanner();
  await apiFetch(`/api/cart/${id}`, { method: 'DELETE' });
  loadCart();
}

// --- M4: Orders & Invoice ---
async function checkout() {
  hideBanner();
  const res = await apiFetch('/api/orders', { method: 'POST' });
  if (!res) return;
  const data = await res.json().catch(() => ({}));
  if (!res.ok) return showBanner(data.error || 'Checkout failed');
  showInvoice(data);
  loadProducts();
  loadCart();
  loadOrders();
}

async function loadOrders() {
  const res = await apiFetch('/api/orders');
  if (!res || res.status === 401) return;
  const body = await res.json();
  const list = document.getElementById('orders-list');
  list.innerHTML = body.data.length
    ? body.data.map((o) => `<p>Order #${o.id} — Total: $${Number(o.total).toFixed(2)} (${escapeHtml(o.created_at)})
        <button onclick="viewOrder(${o.id})">View Invoice</button></p>`).join('')
    : 'No orders yet.';
}

async function viewOrder(id) {
  hideBanner();
  const res = await apiFetch(`/api/orders/${id}`);
  if (!res) return;
  const order = await res.json().catch(() => ({}));
  if (!res.ok) return showBanner(order.error || 'Could not load order');
  showInvoice(order);
}

function showInvoice(order) {
  const box = document.getElementById('invoice-box');
  const rows = (order.items || []).map((item) => {
    const name = productNames[item.product_id] || `Product #${item.product_id}`;
    return `<tr>
      <td>${escapeHtml(name)}</td>
      <td>${item.qty}</td>
      <td>$${Number(item.unit_price).toFixed(2)}</td>
      <td>$${(item.qty * item.unit_price).toFixed(2)}</td>
    </tr>`;
  }).join('');

  box.innerHTML = `
    <div style="display:flex; justify-content:space-between; align-items:center;">
      <strong>Invoice — Order #${order.id} (User #${order.user_id})</strong>
      <button class="sec" onclick="document.getElementById('invoice-box').style.display='none'">Close</button>
    </div>
    <p style="margin:6px 0;">Date: ${escapeHtml(order.created_at)}</p>
    <table>
      <thead><tr><th>Product</th><th>Qty</th><th>Unit Price</th><th>Subtotal</th></tr></thead>
      <tbody>${rows}</tbody>
    </table>
    <p style="text-align:right; margin:8px 0 0;"><strong>Grand Total: $${Number(order.total).toFixed(2)}</strong></p>
  `;
  box.style.display = 'block';
}

document.addEventListener('DOMContentLoaded', async () => {
  await loadProducts();
  const me = await apiFetch('/api/auth/me');
  if (me && me.status === 200) setLoggedIn(await me.json());
});