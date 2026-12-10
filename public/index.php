<?php
require_once __DIR__ . '/../config/security.php';
$csrf = htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="csrf-token" content="<?= $csrf ?>" />
  <title>S-Mart — Secure Electronics Store</title>
  <style>
    :root {
      --bg: #0b0c10; --surface: #15171d; --text: #e9eef7; --muted: #a7b0c0;
      --primary: #5b8cff; --accent: #19d3da; --danger: #ff6b6b; --success: #48c78e; --radius: 14px;
    }
    .light {
      --bg: #f7f9fc; --surface: #ffffff; --text: #0c0f12; --muted: #3d4960;
      --primary: #335dff; --accent: #00bcd4;
    }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--text); line-height: 1.5; }
    .container { max-width: 1120px; margin: 0 auto; padding: 0 20px; }
    .hidden { display: none !important; }
    .header { position: sticky; top: 0; background: var(--surface); border-bottom: 1px solid #232637; z-index: 20; }
    .header__bar { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: center; padding: 14px 0; }
    .logo { font-weight: 800; font-size: 1.2rem; color: var(--text); text-decoration: none; }
    .search input { width: min(400px, 70vw); background: var(--bg); border: 1px solid #2b3044; color: var(--text); padding: 10px 14px; border-radius: 10px; }
    .actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .icon-btn, .btn, .select { background: var(--bg); border: 1px solid #2b3044; color: var(--text); padding: 9px 12px; border-radius: 10px; cursor: pointer; font-weight: 600; text-decoration: none; font-size: 0.9rem; }
    .btn--primary { background: var(--primary); border-color: var(--primary); color: #fff; }
    .btn--primary:disabled, .btn:disabled, .cart-item__qty button:disabled { opacity: 0.45; cursor: not-allowed; }
    .btn--active { border-color: var(--accent); color: var(--accent); }
    .card__actions { display: flex; gap: 8px; flex-wrap: wrap; }
    .badge { background: var(--accent); color: #0b0c10; border-radius: 999px; padding: 2px 8px; font-weight: 800; margin-left: 4px; }
    .nav__wrap { display: flex; gap: 8px; padding: 10px 0; overflow-x: auto; align-items: center; justify-content: space-between; }
    .nav__chips { display: flex; gap: 8px; overflow-x: auto; }
    .chip { background: var(--bg); border: 1px solid #2b3044; color: var(--muted); padding: 7px 12px; border-radius: 999px; cursor: pointer; white-space: nowrap; }
    .chip.active, .chip:hover { color: var(--text); border-color: var(--primary); }
    .section-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 20px; }
    .section-head h2 { margin: 0; }
    .notice { margin: 14px 0 0; padding: 12px 14px; border-radius: 10px; border: 1px solid #2b3044; background: var(--surface); display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
    .notice--success { border-color: var(--success); }
    .notice--error { border-color: var(--danger); color: var(--danger); }
    .notice__actions { display: flex; gap: 8px; align-items: center; }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; margin: 20px 0 40px; }
    .card { background: var(--surface); border: 1px solid #232637; border-radius: var(--radius); overflow: hidden; display: flex; flex-direction: column; }
    .card__media { position: relative; aspect-ratio: 16/10; background: #0f1218; overflow: hidden; }
    .card__media img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .card__badge { position: absolute; top: 10px; left: 10px; background: rgba(11, 12, 16, 0.82); color: var(--accent); border: 1px solid rgba(25, 211, 218, 0.4); border-radius: 999px; padding: 2px 9px; font-size: 0.75rem; font-weight: 700; }
    .card__body { padding: 14px; display: grid; gap: 8px; flex: 1; }
    .card__title { font-weight: 700; }
    .card__meta { display: flex; justify-content: space-between; color: var(--muted); font-size: 0.9rem; }
    .price { color: var(--text); font-weight: 700; }
    .empty { text-align: center; color: var(--muted); padding: 24px; border: 1px dashed #2b3044; border-radius: var(--radius); }
    .overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.55); display: none; z-index: 50; }
    .overlay.show { display: block; }
    .drawer { position: fixed; top: 0; right: -420px; width: min(380px, 100vw); height: 100%; background: var(--surface); border-left: 1px solid #2b3044; transition: right 0.25s ease; display: flex; flex-direction: column; z-index: 60; }
    .drawer.open { right: 0; }
    .drawer__header, .drawer__footer { padding: 14px 16px; border-bottom: 1px solid #232637; display: flex; justify-content: space-between; align-items: center; }
    .drawer__footer { border-top: 1px solid #232637; border-bottom: none; flex-direction: column; gap: 10px; align-items: stretch; }
    .drawer__content { flex: 1; overflow-y: auto; padding: 14px 16px; }
    .cart-item { display: flex; justify-content: space-between; align-items: center; gap: 8px; background: var(--bg); padding: 10px 12px; border-radius: 10px; margin-bottom: 10px; }
    .cart-item__title { font-weight: 600; margin-bottom: 4px; }
    .cart-item__sub { color: var(--muted); font-size: 0.85rem; margin-bottom: 6px; }
    .cart-item__qty { display: flex; gap: 8px; align-items: center; }
    .cart-item__qty button { width: 26px; height: 26px; border-radius: 6px; border: 1px solid #2b3044; background: var(--surface); color: var(--text); cursor: pointer; }
    .totals { display: flex; justify-content: space-between; font-size: 1.05rem; }
    .modal { position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); width: min(400px, 92vw); background: var(--surface); border: 1px solid #2b3044; border-radius: var(--radius); padding: 20px; z-index: 70; display: none; }
    .modal.open { display: block; }
    .field { display: grid; gap: 6px; margin-bottom: 12px; }
    .field input { padding: 10px 12px; border-radius: 8px; border: 1px solid #2b3044; background: var(--bg); color: var(--text); }
    .error-text { color: var(--danger); font-size: 0.9rem; min-height: 1.2em; }
  </style>
</head>
<body>
  <header class="header">
    <div class="container header__bar">
      <a href="index.php" class="logo">⚡ S-Mart</a>
      <div class="search">
        <input id="searchInput" type="search" placeholder="Search gadgets, brands, categories..." autocomplete="off" />
      </div>
      <div class="actions">
        <span id="authStatus" style="font-size:0.85rem;color:var(--muted);"></span>
        <button id="authBtn" class="icon-btn" type="button">Login / Sign Up</button>
        <button id="logoutBtn" class="icon-btn hidden" type="button">Logout</button>
        <a href="orders.php" class="icon-btn">📦 Orders</a>
        <button id="themeToggle" class="icon-btn" type="button" aria-label="Toggle theme">🌙</button>
        <button id="wishlistBtn" class="icon-btn" type="button">♡ <span id="wishCount" class="badge">0</span></button>
        <button id="cartBtn" class="icon-btn" type="button">🛒 <span id="cartCount" class="badge">0</span></button>
      </div>
    </div>
    <nav class="nav">
      <div class="container nav__wrap">
        <div class="nav__chips">
          <button class="chip active" data-category="all" type="button">All</button>
          <button class="chip" data-category="smartphones" type="button">Smartphones</button>
          <button class="chip" data-category="laptops" type="button">Laptops</button>
          <button class="chip" data-category="audio" type="button">Audio</button>
          <button class="chip" data-category="gaming" type="button">Gaming</button>
          <button class="chip" data-category="accessories" type="button">Accessories</button>
        </div>
        <select id="sortSelect" class="select" aria-label="Sort products">
          <option value="popularity">Sort: Featured</option>
          <option value="priceAsc">Price: Low to High</option>
          <option value="priceDesc">Price: High to Low</option>
          <option value="ratingDesc">Top Rated</option>
          <option value="newest">Newest</option>
        </select>
      </div>
    </nav>
  </header>

  <main class="container">
    <div id="statusNotice" class="notice hidden" role="status" aria-live="polite"></div>
    <section>
      <div class="section-head">
        <h2>Featured Products</h2>
      </div>
      <div id="productGrid" class="grid"></div>
      <div id="emptyState" class="empty hidden">No matching products found.</div>
    </section>
  </main>

  <aside id="cartDrawer" class="drawer">
    <div class="drawer__header">
      <strong>Your Cart</strong>
      <button id="cartClose" class="icon-btn" type="button">✖</button>
    </div>
    <div id="cartItems" class="drawer__content"></div>
    <div class="drawer__footer">
      <div class="totals">
        <span>Subtotal</span>
        <strong id="cartSubtotal">$0.00</strong>
      </div>
      <button id="checkoutBtn" class="btn btn--primary" type="button">Demo / Instant Checkout</button>
      <button id="clearCartBtn" class="btn hidden" type="button">Clear Cart</button>
    </div>
  </aside>

  <aside id="wishlistDrawer" class="drawer">
    <div class="drawer__header">
      <strong>Saved Wishlist</strong>
      <button id="wishlistClose" class="icon-btn" type="button">✖</button>
    </div>
    <div id="wishlistItems" class="drawer__content"></div>
  </aside>

  <div id="authModal" class="modal">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
      <strong>Account Access</strong>
      <button id="authClose" class="icon-btn" type="button">✖</button>
    </div>
    <form id="authForm" data-mode="login">
      <div id="authNameGroup" class="field hidden">
        <label for="authName">Full Name</label>
        <input id="authName" type="text" placeholder="Sandip Rathod" />
      </div>
      <div class="field">
        <label for="authEmail">Email</label>
        <input id="authEmail" type="email" required placeholder="you@example.com" />
      </div>
      <div class="field">
        <label for="authPassword">Password (min 8 chars)</label>
        <input id="authPassword" type="password" required minlength="8" />
      </div>
      <div id="authError" class="error-text"></div>
      <button id="authSubmitBtn" class="btn btn--primary" style="width:100%;" type="submit">Login</button>
    </form>
    <button id="switchAuthMode" class="btn" style="width:100%;margin-top:10px;" type="button">Need an account? Register</button>
  </div>

  <div id="overlay" class="overlay"></div>
  <script src="assets/app.js"></script>
</body>
</html>
