const state = {
  q: "",
  category: "all",
  maxPriceCents: 200000,
  brand: "",
  minRating: 0,
  sort: "popularity",
  products: [],
  cart: { items: [], subtotal_cents: 0, total_qty: 0 },
  wishlist: [],
  user: null,
  csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || "",
};

const $ = (sel) => document.querySelector(sel);
const $$ = (sel) => document.querySelectorAll(sel);
const formatPrice = (cents) => `$${(Number(cents || 0) / 100).toFixed(2)}`;

const FALLBACK_IMG =
  "data:image/svg+xml," +
  encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 400"><rect width="640" height="400" fill="#15171d"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#a7b0c0" font-family="system-ui,sans-serif" font-size="24">S-Mart Product</text></svg>'
  );

function resolveProductImg(raw) {
  const url = String(raw || "").trim();
  if (!url) return FALLBACK_IMG;
  if (
    url.startsWith("http://") ||
    url.startsWith("https://") ||
    url.startsWith("data:") ||
    url.startsWith("/") ||
    url.includes("/")
  ) {
    return url;
  }
  return `assets/images/${url}`;
}

function showNotice(message, type = "success", link = null) {
  const box = $("#statusNotice");
  if (!box) return;
  box.replaceChildren();
  box.className = `notice notice--${type}`;

  const msg = document.createElement("span");
  msg.textContent = message;

  const actions = document.createElement("div");
  actions.className = "notice__actions";

  if (link && link.href && link.label) {
    const a = document.createElement("a");
    a.href = link.href;
    a.className = "btn btn--primary";
    a.textContent = link.label;
    actions.appendChild(a);
  }

  const closeBtn = document.createElement("button");
  closeBtn.type = "button";
  closeBtn.className = "icon-btn";
  closeBtn.textContent = "✖";
  closeBtn.setAttribute("aria-label", "Dismiss notification");
  closeBtn.addEventListener("click", hideNotice);
  actions.appendChild(closeBtn);

  box.append(msg, actions);
}

function hideNotice() {
  const box = $("#statusNotice");
  if (!box) return;
  box.className = "notice hidden";
  box.replaceChildren();
}

async function apiRequest(url, options = {}) {
  const headers = { ...(options.headers || {}) };
  if (options.body && !headers["Content-Type"]) {
    headers["Content-Type"] = "application/json";
  }
  if (state.csrfToken && options.method && options.method !== "GET") {
    headers["X-CSRF-Token"] = state.csrfToken;
  }

  const res = await fetch(url, { credentials: "same-origin", ...options, headers });
  const data = await res.json().catch(() => ({}));
  if (data.csrf_token) state.csrfToken = data.csrf_token;
  if (!res.ok) {
    const err = new Error(data.error || `Request failed (${res.status})`);
    err.status = res.status;
    throw err;
  }
  return data;
}

function applyTheme() {
  try {
    if (localStorage.getItem("smart_theme") === "light") {
      document.body.classList.add("light");
    }
  } catch {
    // Ignore storage errors
  }
  const btn = $("#themeToggle");
  if (btn) btn.textContent = document.body.classList.contains("light") ? "☀️" : "🌙";
}

function toggleTheme() {
  document.body.classList.toggle("light");
  const isLight = document.body.classList.contains("light");
  try {
    localStorage.setItem("smart_theme", isLight ? "light" : "dark");
  } catch {
    // Ignore storage errors
  }
  const btn = $("#themeToggle");
  if (btn) btn.textContent = isLight ? "☀️" : "🌙";
}

document.addEventListener("DOMContentLoaded", async () => {
  applyTheme();
  bindUI();
  await checkSession();
  if (state.user) {
    await Promise.all([loadCart(), loadWishlist()]);
  }
  await loadProducts();
  renderAuthBar();
  renderCart();
  renderWishlist();
});

function bindUI() {
  let searchTimer = null;
  $("#searchInput")?.addEventListener("input", (e) => {
    state.q = e.target.value.trim();
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      loadProducts().catch((err) => showNotice(err.message, "error"));
    }, 180);
  });

  $$(".chip").forEach((chip) => {
    chip.addEventListener("click", async () => {
      $$(".chip").forEach((c) => c.classList.remove("active"));
      chip.classList.add("active");
      state.category = chip.dataset.category || "all";
      try {
        await loadProducts();
      } catch (err) {
        showNotice(err.message, "error");
      }
    });
  });

  $("#sortSelect")?.addEventListener("change", async (e) => {
    state.sort = e.target.value || "popularity";
    try {
      await loadProducts();
    } catch (err) {
      showNotice(err.message, "error");
    }
  });

  $("#cartBtn")?.addEventListener("click", () => openDrawer("#cartDrawer"));
  $("#cartClose")?.addEventListener("click", () => closeDrawer("#cartDrawer"));
  $("#wishlistBtn")?.addEventListener("click", () => openDrawer("#wishlistDrawer"));
  $("#wishlistClose")?.addEventListener("click", () => closeDrawer("#wishlistDrawer"));
  $("#overlay")?.addEventListener("click", () => {
    closeDrawer("#cartDrawer");
    closeDrawer("#wishlistDrawer");
    closeAuthModal();
  });
  $("#themeToggle")?.addEventListener("click", toggleTheme);
  $("#checkoutBtn")?.addEventListener("click", handleCheckout);
  $("#clearCartBtn")?.addEventListener("click", clearCart);
  $("#authBtn")?.addEventListener("click", openAuthModal);
  $("#authClose")?.addEventListener("click", closeAuthModal);
  $("#authForm")?.addEventListener("submit", handleAuthSubmit);
  $("#logoutBtn")?.addEventListener("click", handleLogout);
}

async function checkSession() {
  try {
    const data = await apiRequest("../api/auth.php");
    state.user = data.user || null;
  } catch {
    state.user = null;
  }
}

function renderAuthBar() {
  const btn = $("#authBtn");
  const logoutBtn = $("#logoutBtn");
  const statusEl = $("#authStatus");
  if (state.user) {
    if (btn) btn.textContent = state.user.name;
    if (logoutBtn) logoutBtn.classList.remove("hidden");
    if (statusEl) statusEl.textContent = `Signed in (${state.user.email})`;
  } else {
    if (btn) btn.textContent = "Login / Sign Up";
    if (logoutBtn) logoutBtn.classList.add("hidden");
    if (statusEl) statusEl.textContent = "Guest mode";
  }
}

function openAuthModal(message = "") {
  if (state.user) return;
  const errEl = $("#authError");
  if (errEl) errEl.textContent = typeof message === "string" ? message : "";
  $("#authModal")?.classList.add("open");
  $("#overlay")?.classList.add("show");
}

function closeAuthModal() {
  $("#authModal")?.classList.remove("open");
  if (!$("#cartDrawer")?.classList.contains("open") && !$("#wishlistDrawer")?.classList.contains("open")) {
    $("#overlay")?.classList.remove("show");
  }
}

function handleUnauthorized(err) {
  if (err && err.status === 401) {
    state.user = null;
    state.cart = { items: [], subtotal_cents: 0, total_qty: 0 };
    state.wishlist = [];
    renderAuthBar();
    renderCart();
    renderWishlist();
    renderProducts();
    openAuthModal(err.message);
    return true;
  }
  return false;
}

async function handleAuthSubmit(e) {
  e.preventDefault();
  const form = e.currentTarget;
  const mode = form.dataset.mode || "login";
  const name = $("#authName")?.value.trim() || "";
  const email = $("#authEmail")?.value.trim() || "";
  const password = $("#authPassword")?.value || "";
  const errEl = $("#authError");
  if (errEl) errEl.textContent = "";

  try {
    const payload = mode === "register"
      ? { action: "register", name, email, password, csrf_token: state.csrfToken }
      : { action: "login", email, password, csrf_token: state.csrfToken };

    const data = await apiRequest("../api/auth.php", {
      method: "POST",
      body: JSON.stringify(payload),
    });
    state.user = data.user;
    form.reset();
    renderAuthBar();
    closeAuthModal();
    await Promise.all([loadCart(), loadWishlist()]);
    renderCart();
    renderWishlist();
    renderProducts();
    showNotice(`Welcome back, ${state.user.name}!`, "success");
  } catch (err) {
    if (errEl) errEl.textContent = err.message;
  }
}

async function handleLogout() {
  try {
    await apiRequest("../api/auth.php", {
      method: "POST",
      body: JSON.stringify({ action: "logout", csrf_token: state.csrfToken }),
    });
  } catch {
    // Ensure client state resets even if session already expired
  } finally {
    state.user = null;
    state.cart = { items: [], subtotal_cents: 0, total_qty: 0 };
    state.wishlist = [];
    await checkSession();
    renderAuthBar();
    renderCart();
    renderWishlist();
    renderProducts();
    showNotice("Signed out safely.", "success");
  }
}

async function loadProducts() {
  const params = new URLSearchParams({
    q: state.q,
    category: state.category,
    max_price: String(state.maxPriceCents),
    min_rating: String(state.minRating),
    sort: state.sort,
  });
  if (state.brand) params.set("brand", state.brand);
  const data = await apiRequest(`../api/products.php?${params.toString()}`);
  state.products = data.products || [];
  renderProducts();
}

function renderProducts() {
  const grid = $("#productGrid");
  const empty = $("#emptyState");
  if (!grid) return;
  grid.replaceChildren();

  if (!state.products.length) {
    empty?.classList.remove("hidden");
    return;
  }
  empty?.classList.add("hidden");

  const wishIds = new Set(state.wishlist.map((w) => Number(w.product_id)));

  for (const p of state.products) {
    const pid = Number(p.id);
    const stock = Number(p.stock);
    const isSaved = wishIds.has(pid);

    const card = document.createElement("article");
    card.className = "card";

    const media = document.createElement("div");
    media.className = "card__media";
    const img = document.createElement("img");
    img.src = resolveProductImg(p.img_url);
    img.alt = p.title;
    img.loading = "lazy";
    img.addEventListener(
      "error",
      () => {
        if (img.src !== FALLBACK_IMG) img.src = FALLBACK_IMG;
      },
      { once: true }
    );
    media.appendChild(img);

    if (p.badge) {
      const badge = document.createElement("span");
      badge.className = "card__badge";
      badge.textContent = p.badge;
      media.appendChild(badge);
    }

    const body = document.createElement("div");
    body.className = "card__body";

    const title = document.createElement("div");
    title.className = "card__title";
    title.textContent = p.title;

    const meta = document.createElement("div");
    meta.className = "card__meta";

    const rating = document.createElement("span");
    rating.textContent = `★ ${Number(p.rating).toFixed(1)} · Stock: ${stock}`;

    const price = document.createElement("span");
    price.className = "price";
    price.textContent = formatPrice(p.price_cents);

    meta.append(rating, price);

    const actions = document.createElement("div");
    actions.className = "card__actions";

    const addBtn = document.createElement("button");
    addBtn.type = "button";
    addBtn.className = "btn btn--primary";
    addBtn.textContent = stock > 0 ? "Add to cart" : "Out of stock";
    addBtn.disabled = stock <= 0;
    addBtn.addEventListener("click", () => addToCart(pid));

    const wishBtn = document.createElement("button");
    wishBtn.type = "button";
    wishBtn.className = isSaved ? "btn btn--active" : "btn";
    wishBtn.textContent = isSaved ? "♥ Saved" : "♡ Wishlist";
    wishBtn.addEventListener("click", () => toggleWishlist(pid));

    actions.append(addBtn, wishBtn);
    body.append(title, meta, actions);
    card.append(media, body);
    grid.appendChild(card);
  }
}

function setCartState(data) {
  state.cart = {
    items: data.items || [],
    subtotal_cents: Number(data.subtotal_cents || 0),
    total_qty: Number(data.total_qty || 0),
  };
}

async function loadCart() {
  const data = await apiRequest("../api/cart.php");
  setCartState(data);
}

async function addToCart(productId) {
  if (!state.user) return openAuthModal("Please login to add items to your cart.");
  try {
    const data = await apiRequest("../api/cart.php", {
      method: "POST",
      body: JSON.stringify({ action: "add", product_id: productId, qty: 1, csrf_token: state.csrfToken }),
    });
    setCartState(data);
    renderCart();
    openDrawer("#cartDrawer");
  } catch (err) {
    if (!handleUnauthorized(err)) showNotice(err.message, "error");
  }
}

async function updateQty(productId, qty) {
  try {
    const data = await apiRequest("../api/cart.php", {
      method: "POST",
      body: JSON.stringify({ action: "set_qty", product_id: productId, qty, csrf_token: state.csrfToken }),
    });
    setCartState(data);
    renderCart();
  } catch (err) {
    if (!handleUnauthorized(err)) showNotice(err.message, "error");
  }
}

async function clearCart() {
  if (!state.user || !state.cart.items.length) return;
  try {
    const data = await apiRequest("../api/cart.php", {
      method: "POST",
      body: JSON.stringify({ action: "clear", csrf_token: state.csrfToken }),
    });
    setCartState(data);
    renderCart();
  } catch (err) {
    if (!handleUnauthorized(err)) showNotice(err.message, "error");
  }
}

function renderCart() {
  const badge = $("#cartCount");
  if (badge) badge.textContent = String(state.cart.total_qty || 0);
  const subEl = $("#cartSubtotal");
  if (subEl) subEl.textContent = formatPrice(state.cart.subtotal_cents || 0);

  const checkoutBtn = $("#checkoutBtn");
  const clearBtn = $("#clearCartBtn");
  const hasItems = state.cart.items.length > 0;
  if (checkoutBtn) checkoutBtn.disabled = !hasItems;
  if (clearBtn) clearBtn.classList.toggle("hidden", !hasItems);

  const wrap = $("#cartItems");
  if (!wrap) return;
  wrap.replaceChildren();

  if (!hasItems) {
    const empty = document.createElement("div");
    empty.className = "empty";
    empty.textContent = state.user ? "Your cart is empty." : "Login to view & save your cart.";
    wrap.appendChild(empty);
    return;
  }

  for (const item of state.cart.items) {
    const row = document.createElement("div");
    row.className = "cart-item";

    const info = document.createElement("div");
    const title = document.createElement("div");
    title.className = "cart-item__title";
    title.textContent = item.title;

    const unitMeta = document.createElement("div");
    unitMeta.className = "cart-item__sub";
    unitMeta.textContent = `${formatPrice(item.price_cents)} each`;

    const controls = document.createElement("div");
    controls.className = "cart-item__qty";

    const dec = document.createElement("button");
    dec.type = "button";
    dec.textContent = "−";
    dec.setAttribute("aria-label", `Decrease quantity of ${item.title}`);
    dec.addEventListener("click", () => updateQty(item.product_id, item.qty - 1));

    const qtySpan = document.createElement("span");
    qtySpan.textContent = String(item.qty);

    const inc = document.createElement("button");
    inc.type = "button";
    inc.textContent = "+";
    inc.disabled = Number(item.qty) >= Number(item.stock);
    inc.setAttribute("aria-label", `Increase quantity of ${item.title}`);
    inc.addEventListener("click", () => updateQty(item.product_id, item.qty + 1));

    const rm = document.createElement("button");
    rm.type = "button";
    rm.textContent = "×";
    rm.setAttribute("aria-label", `Remove ${item.title}`);
    rm.addEventListener("click", () => updateQty(item.product_id, 0));

    controls.append(dec, qtySpan, inc, rm);
    info.append(title, unitMeta, controls);

    const linePrice = document.createElement("div");
    linePrice.textContent = formatPrice(item.line_total_cents);

    row.append(info, linePrice);
    wrap.appendChild(row);
  }
}

async function loadWishlist() {
  const data = await apiRequest("../api/wishlist.php");
  state.wishlist = data.items || [];
}

async function toggleWishlist(productId) {
  if (!state.user) return openAuthModal("Please login to save wishlist items.");
  try {
    const data = await apiRequest("../api/wishlist.php", {
      method: "POST",
      body: JSON.stringify({ action: "toggle", product_id: productId, csrf_token: state.csrfToken }),
    });
    state.wishlist = data.items || [];
    renderWishlist();
    renderProducts();
    openDrawer("#wishlistDrawer");
  } catch (err) {
    if (!handleUnauthorized(err)) showNotice(err.message, "error");
  }
}

function renderWishlist() {
  const badge = $("#wishCount");
  if (badge) badge.textContent = String(state.wishlist.length || 0);

  const wrap = $("#wishlistItems");
  if (!wrap) return;
  wrap.replaceChildren();

  if (!state.wishlist.length) {
    const empty = document.createElement("div");
    empty.className = "empty";
    empty.textContent = state.user ? "No saved items yet." : "Login to save wishlist items.";
    wrap.appendChild(empty);
    return;
  }

  for (const w of state.wishlist) {
    const stock = Number(w.stock || 0);
    const row = document.createElement("div");
    row.className = "cart-item";

    const info = document.createElement("div");
    const title = document.createElement("div");
    title.className = "cart-item__title";
    title.textContent = w.title;

    const sub = document.createElement("div");
    sub.className = "cart-item__sub";
    sub.textContent = `${formatPrice(w.price_cents)} · ${stock > 0 ? "In stock" : "Out of stock"}`;
    info.append(title, sub);

    const btns = document.createElement("div");
    btns.style.display = "flex";
    btns.style.gap = "6px";

    const moveBtn = document.createElement("button");
    moveBtn.className = "btn btn--primary";
    moveBtn.type = "button";
    moveBtn.textContent = stock > 0 ? "To Cart" : "Out";
    moveBtn.disabled = stock <= 0;
    moveBtn.addEventListener("click", () => addToCart(Number(w.product_id)));

    const rmBtn = document.createElement("button");
    rmBtn.className = "btn";
    rmBtn.type = "button";
    rmBtn.textContent = "✖";
    rmBtn.setAttribute("aria-label", `Remove ${w.title} from wishlist`);
    rmBtn.addEventListener("click", () => toggleWishlist(Number(w.product_id)));

    btns.append(moveBtn, rmBtn);
    row.append(info, btns);
    wrap.appendChild(row);
  }
}

async function handleCheckout() {
  if (!state.user) return openAuthModal("Please login before checkout.");
  if (!state.cart.items.length) return showNotice("Your cart is empty.", "error");

  const btn = $("#checkoutBtn");
  if (btn) {
    btn.disabled = true;
    btn.textContent = "Processing...";
  }

  try {
    const res = await apiRequest("../api/checkout.php", {
      method: "POST",
      body: JSON.stringify({ csrf_token: state.csrfToken }),
    });
    const modeNote = res.demo_mode ? " (Demo payment marked paid)" : "";
    await Promise.all([loadCart(), loadProducts()]);
    renderCart();
    closeDrawer("#cartDrawer");
    showNotice(
      `Order #${res.order.id} confirmed${modeNote}! Total: ${formatPrice(res.order.total_cents)}`,
      "success",
      { href: `orders.php?order_id=${encodeURIComponent(res.order.id)}`, label: "View Receipt" }
    );
  } catch (err) {
    if (!handleUnauthorized(err)) showNotice(err.message, "error");
  } finally {
    if (btn) {
      btn.textContent = "Demo / Instant Checkout";
      btn.disabled = !state.cart.items.length;
    }
  }
}

function openDrawer(sel) {
  closeDrawer("#cartDrawer");
  closeDrawer("#wishlistDrawer");
  $(sel)?.classList.add("open");
  $("#overlay")?.classList.add("show");
}

function closeDrawer(sel) {
  $(sel)?.classList.remove("open");
  if (!$("#cartDrawer")?.classList.contains("open") && !$("#wishlistDrawer")?.classList.contains("open") && !$("#authModal")?.classList.contains("open")) {
    $("#overlay")?.classList.remove("show");
  }
}

document.addEventListener("click", (e) => {
  if (e.target.id === "switchAuthMode") {
    const form = $("#authForm");
    if (!form) return;
    const isReg = form.dataset.mode === "register";
    form.dataset.mode = isReg ? "login" : "register";
    $("#authNameGroup")?.classList.toggle("hidden", isReg);
    $("#authSubmitBtn").textContent = isReg ? "Login" : "Create Account";
    e.target.textContent = isReg ? "Need an account? Register" : "Already have an account? Login";
    const errEl = $("#authError");
    if (errEl) errEl.textContent = "";
  }
});
