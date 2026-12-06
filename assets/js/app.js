const cart = new Map();
const money = value => `Rs. ${Number(value).toLocaleString('en-PK', {maximumFractionDigits: 0})}`;
const cartDock = document.getElementById('cartDock');
const cartCount = document.getElementById('cartCount');
const cartSummary = document.getElementById('cartSummary');
const cartSub = document.getElementById('cartSub');
const openCart = document.getElementById('openCart');
const modal = document.getElementById('orderModal');

function requireLogin() {
  if (!window.IS_LOGGED_IN) {
    window.location.href = window.AUTH_URL || 'customer_auth.php';
    return false;
  }
  return true;
}

// The cart is kept for this tab and this customer, so a refresh does not empty it.
// Only ids and quantities are saved: names, prices and stock always come from the page.
const cartKey = `smartServeCart:${window.CUSTOMER_ID || 0}`;
function saveCart() {
  try { sessionStorage.setItem(cartKey, JSON.stringify([...cart.values()].map(({id,qty}) => ({id,qty})))); } catch (err) { /* storage is off */ }
}
function itemFromButton(button, qty) {
  return {id: Number(button.dataset.id), name: button.dataset.name, price: Number(button.dataset.price), stock: Number(button.dataset.stock), qty};
}
function loadCart() {
  try {
    if (window.CLEAR_CART) sessionStorage.removeItem(cartKey);
    const saved = JSON.parse(sessionStorage.getItem(cartKey)) || [];
    saved.forEach(line => {
      const button = [...document.querySelectorAll('button.add-btn')].find(b => Number(b.dataset.id) === line.id);
      if (!button || button.disabled) return;
      const qty = Math.min(Math.floor(Number(line.qty)), Number(button.dataset.stock));
      if (qty > 0) cart.set(line.id, itemFromButton(button, qty));
    });
  } catch (err) { /* storage is off or unreadable: start with an empty cart */ }
}

function renderCart() {
  if (!cartDock || !openCart) return;
  saveCart();
  const count = [...cart.values()].reduce((sum, item) => sum + item.qty, 0);
  const total = [...cart.values()].reduce((sum, item) => sum + item.qty * item.price, 0);
  cartCount.textContent = count;
  cartSummary.textContent = count ? `${count} item${count === 1 ? '' : 's'} in your order` : 'Your order';
  cartSub.textContent = count ? money(total) : 'Nothing added yet';
  openCart.disabled = !count;
  cartDock.classList.toggle('visible', count > 0);
  const reward = document.querySelector('input[name="use_rewards"]');
  const discount = reward && reward.checked ? Math.min(Number(reward.dataset.discount), total) : 0;
  document.getElementById('cartTotal').textContent = money(total - discount);
  document.getElementById('cartJson').value = JSON.stringify([...cart.values()].map(({id,qty}) => ({id,qty})));
  const lines = document.getElementById('cartLines');
  lines.innerHTML = '';
  cart.forEach(item => {
    const row = document.createElement('div');
    row.className = 'cart-line';
    const title = document.createElement('div');
    const name = document.createElement('strong'); name.textContent = item.name;
    const subtotal = document.createElement('small'); subtotal.textContent = money(item.price * item.qty);
    title.append(name, subtotal);
    const controls = document.createElement('div'); controls.className = 'qty-controls';
    const minus = document.createElement('button'); minus.type = 'button'; minus.textContent = '−'; minus.setAttribute('aria-label', `Remove one ${item.name}`);
    const qty = document.createElement('span'); qty.textContent = item.qty;
    const plus = document.createElement('button'); plus.type = 'button'; plus.textContent = '+'; plus.setAttribute('aria-label', `Add one ${item.name}`);
    minus.addEventListener('click', () => { if (item.qty <= 1) cart.delete(item.id); else item.qty--; renderCart(); });
    plus.addEventListener('click', () => { if (item.qty < item.stock) item.qty++; renderCart(); });
    controls.append(minus, qty, plus); row.append(title, controls); lines.append(row);
  });
}

document.querySelectorAll('button.add-btn').forEach(button => button.addEventListener('click', () => {
  if (!requireLogin()) return;

  const id = Number(button.dataset.id);
  const existing = cart.get(id);
  if (existing) { if (existing.qty < existing.stock) existing.qty++; }
  else cart.set(id, itemFromButton(button, 1));
  button.classList.add('added'); button.innerHTML = 'Added <span>✓</span>';
  setTimeout(() => { button.classList.remove('added'); button.innerHTML = 'Add <span>+</span>'; }, 900);
  renderCart();
}));

if (window.IS_LOGGED_IN) { loadCart(); renderCart(); }

function closeModal() {
  if (!modal) return;
  modal.classList.remove('open');
  modal.setAttribute('aria-hidden','true');
  document.body.classList.remove('modal-open');
}

if (openCart && modal) {
  openCart.addEventListener('click', () => {
    if (!requireLogin()) return;
    modal.classList.add('open');
    modal.setAttribute('aria-hidden','false');
    document.body.classList.add('modal-open');
  });
  document.getElementById('closeCart').addEventListener('click', closeModal);
  modal.addEventListener('click', event => { if (event.target === modal) closeModal(); });
  document.addEventListener('keydown', event => { if (event.key === 'Escape') closeModal(); });
}

let activeCategory = 'all';
const search = document.getElementById('menuSearch');
function filterItems() {
  const term = search.value.trim().toLowerCase();
  document.querySelectorAll('.food-card').forEach(card => {
    const categoryMatches = activeCategory === 'all' || card.dataset.category === activeCategory;
    const searchMatches = card.dataset.name.includes(term) || card.textContent.toLowerCase().includes(term);
    card.hidden = !(categoryMatches && searchMatches);
  });
}
document.querySelectorAll('.category-tab').forEach(tab => tab.addEventListener('click', () => {
  document.querySelectorAll('.category-tab').forEach(t => t.classList.remove('active'));
  tab.classList.add('active'); activeCategory = tab.dataset.category; filterItems();
}));
if (search) search.addEventListener('input', filterItems);

const toggle = document.getElementById('menuToggle');
const nav = document.getElementById('navLinks');
if (toggle) toggle.addEventListener('click', () => nav.classList.toggle('nav-open'));
if (nav) nav.querySelectorAll('a').forEach(link => link.addEventListener('click', () => nav.classList.remove('nav-open')));

const revealObserver = new IntersectionObserver(entries => {
  entries.forEach(entry => {
    if (entry.isIntersecting) { entry.target.classList.add('revealed'); revealObserver.unobserve(entry.target); }
  });
}, {threshold: 0.12});
document.querySelectorAll('.reveal').forEach(el => revealObserver.observe(el));

const orderForm = document.getElementById('orderForm');
if (orderForm) {
  const rewardBox = orderForm.querySelector('input[name="use_rewards"]');
  const rewardMsg = document.getElementById('rewardMsg');
  rewardBox.addEventListener('change', renderCart);

  orderForm.addEventListener('submit', async event => {
    rewardMsg.style.display = 'none';
    if (!requireLogin()) {
      event.preventDefault();
      return;
    }
    if (!rewardBox.checked) return;
    event.preventDefault();
    try {
      const res = await fetch('check_points.php');
      const data = await res.json();
      if (data.points < 50) {
        rewardMsg.textContent = `You currently have ${data.points} points. You need at least 50 points for a discount.`;
        rewardMsg.style.display = 'block';
        return;
      }
    } catch (err) { /* fallback to server check */ }
    orderForm.submit();
  });
}
