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

function renderCart() {
  if (!cartDock || !openCart) return;
  const count = [...cart.values()].reduce((sum, item) => sum + item.qty, 0);
  const total = [...cart.values()].reduce((sum, item) => sum + item.qty * item.price, 0);
  cartCount.textContent = count;
  cartSummary.textContent = count ? `${count} item${count === 1 ? '' : 's'} in your order` : 'Your order';
  cartSub.textContent = count ? money(total) : 'Nothing added yet';
  openCart.disabled = !count;
  cartDock.classList.toggle('visible', count > 0);
  document.getElementById('cartTotal').textContent = money(total);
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
  else cart.set(id, {id, name: button.dataset.name, price: Number(button.dataset.price), stock: Number(button.dataset.stock), qty: 1});
  button.classList.add('added'); button.innerHTML = 'Added <span>✓</span>';
  setTimeout(() => { button.classList.remove('added'); button.innerHTML = 'Add <span>+</span>'; }, 900);
  renderCart();
}));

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

  orderForm.addEventListener('submit', async event => {
    rewardMsg.style.display = 'none';
    if (!requireLogin()) {
      event.preventDefault();
      return;
    }
    if (!rewardBox.checked) return;
    event.preventDefault();
    const email = (window.CUSTOMER_EMAIL || '').trim();
    try {
      const res = await fetch('check_points.php?email=' + encodeURIComponent(email));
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
