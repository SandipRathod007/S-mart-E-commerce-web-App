const $ = (sel) => document.querySelector(sel);
const formatPrice = (cents) => `$${(Number(cents || 0) / 100).toFixed(2)}`;

function formatDate(raw) {
  if (!raw) return "—";
  const d = new Date(raw.replace(" ", "T") + "Z");
  return Number.isNaN(d.getTime()) ? raw : d.toLocaleString();
}

async function apiGet(url) {
  const res = await fetch(url, { credentials: "same-origin" });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    throw new Error(data.error || `Request failed (${res.status})`);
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

function createStatusBadge(status) {
  const normalized = ["paid", "pending", "failed"].includes(status) ? status : "pending";
  const span = document.createElement("span");
  span.className = `status status--${normalized}`;
  span.textContent = normalized;
  return span;
}

function renderEmpty(message, showStoreLink = true) {
  const root = $("#ordersContent");
  if (!root) return;
  root.replaceChildren();

  const box = document.createElement("div");
  box.className = "empty";

  const p = document.createElement("p");
  p.textContent = message;
  box.appendChild(p);

  if (showStoreLink) {
    const link = document.createElement("a");
    link.href = "index.php";
    link.className = "btn btn--primary";
    link.textContent = "Browse Products";
    box.appendChild(link);
  }

  root.appendChild(box);
}

function renderOrderList(orders) {
  const titleEl = $("#pageTitle");
  const actionsEl = $("#pageActions");
  const root = $("#ordersContent");
  if (titleEl) titleEl.textContent = "Order History";
  if (actionsEl) actionsEl.replaceChildren();
  if (!root) return;
  root.replaceChildren();

  if (!orders.length) {
    renderEmpty("You haven't placed any orders yet.", true);
    return;
  }

  const list = document.createElement("div");
  list.className = "order-list";

  for (const order of orders) {
    const card = document.createElement("article");
    card.className = "order-card";

    const head = document.createElement("div");
    head.className = "order-card__head";

    const headLeft = document.createElement("div");
    const num = document.createElement("strong");
    num.textContent = `Order #${order.id}`;
    const meta = document.createElement("div");
    meta.className = "order-card__meta";
    meta.textContent = `Placed on ${formatDate(order.created_at)}`;
    headLeft.append(num, meta);

    head.append(headLeft, createStatusBadge(order.status));

    const itemsWrap = document.createElement("div");
    itemsWrap.className = "order-card__items";
    for (const item of order.items || []) {
      const row = document.createElement("div");
      row.className = "order-card__item";

      const label = document.createElement("span");
      label.textContent = `${item.title} × ${item.qty}`;

      const lineTotal = document.createElement("span");
      lineTotal.textContent = formatPrice(item.line_total_cents);

      row.append(label, lineTotal);
      itemsWrap.appendChild(row);
    }

    const foot = document.createElement("div");
    foot.className = "order-card__foot";

    const totalEl = document.createElement("strong");
    totalEl.textContent = `Total: ${formatPrice(order.total_cents)}`;

    const receiptBtn = document.createElement("button");
    receiptBtn.type = "button";
    receiptBtn.className = "btn btn--primary";
    receiptBtn.textContent = "View Receipt";
    receiptBtn.addEventListener("click", () => {
      const url = new URL(window.location.href);
      url.searchParams.set("order_id", String(order.id));
      window.history.replaceState({}, "", url);
      renderReceipt(order);
    });

    foot.append(totalEl, receiptBtn);
    card.append(head, itemsWrap, foot);
    list.appendChild(card);
  }

  root.appendChild(list);
}

function renderReceipt(order) {
  const titleEl = $("#pageTitle");
  const actionsEl = $("#pageActions");
  const root = $("#ordersContent");
  if (titleEl) titleEl.textContent = `Receipt — Order #${order.id}`;

  if (actionsEl) {
    actionsEl.replaceChildren();

    const backBtn = document.createElement("button");
    backBtn.type = "button";
    backBtn.className = "btn";
    backBtn.textContent = "← All Orders";
    backBtn.addEventListener("click", async () => {
      const url = new URL(window.location.href);
      url.searchParams.delete("order_id");
      window.history.replaceState({}, "", url);
      await loadOrdersView();
    });

    const printBtn = document.createElement("button");
    printBtn.type = "button";
    printBtn.className = "btn btn--primary";
    printBtn.textContent = "Print Receipt";
    printBtn.addEventListener("click", () => window.print());

    actionsEl.append(backBtn, printBtn);
  }

  if (!root) return;
  root.replaceChildren();

  const card = document.createElement("section");
  card.className = "receipt";

  const head = document.createElement("div");
  head.className = "order-card__head";

  const brandBlock = document.createElement("div");
  const storeTitle = document.createElement("strong");
  storeTitle.textContent = "⚡ S-Mart Official Receipt";
  const orderSub = document.createElement("div");
  orderSub.className = "order-card__meta";
  orderSub.textContent = `Order #${order.id} · ${formatDate(order.created_at)}`;
  brandBlock.append(storeTitle, orderSub);

  head.append(brandBlock, createStatusBadge(order.status));

  const grid = document.createElement("div");
  grid.className = "receipt__grid";
  const fields = [
    ["Order Reference", order.razorpay_order_id || `ORDER-${order.id}`],
    ["Payment Reference", order.razorpay_payment_id || "Pending payment confirmation"],
    ["Currency", order.currency || "INR"],
    ["Items Count", String((order.items || []).reduce((sum, i) => sum + Number(i.qty || 0), 0))],
  ];

  for (const [labelText, valText] of fields) {
    const cell = document.createElement("div");
    const lbl = document.createElement("div");
    lbl.className = "receipt__label";
    lbl.textContent = labelText;
    const val = document.createElement("div");
    val.className = "receipt__val";
    val.textContent = valText;
    cell.append(lbl, val);
    grid.appendChild(cell);
  }

  const table = document.createElement("table");
  table.className = "receipt__table";

  const thead = document.createElement("thead");
  const headRow = document.createElement("tr");
  for (const h of ["Item", "Qty", "Unit Price", "Line Total"]) {
    const th = document.createElement("th");
    th.textContent = h;
    headRow.appendChild(th);
  }
  thead.appendChild(headRow);

  const tbody = document.createElement("tbody");
  for (const item of order.items || []) {
    const tr = document.createElement("tr");

    const tdTitle = document.createElement("td");
    tdTitle.textContent = `${item.title} (${item.brand})`;

    const tdQty = document.createElement("td");
    tdQty.textContent = String(item.qty);

    const tdUnit = document.createElement("td");
    tdUnit.textContent = formatPrice(item.unit_price_cents);

    const tdLine = document.createElement("td");
    tdLine.textContent = formatPrice(item.line_total_cents);

    tr.append(tdTitle, tdQty, tdUnit, tdLine);
    tbody.appendChild(tr);
  }

  table.append(thead, tbody);

  const totalRow = document.createElement("div");
  totalRow.className = "receipt__total";
  const totalLbl = document.createElement("span");
  totalLbl.textContent = "Server-Verified Total:";
  const totalVal = document.createElement("span");
  totalVal.textContent = formatPrice(order.total_cents);
  totalRow.append(totalLbl, totalVal);

  card.append(head, grid, table, totalRow);
  root.appendChild(card);
}

async function loadOrdersView() {
  const params = new URLSearchParams(window.location.search);
  const targetOrderId = params.get("order_id");

  try {
    if (targetOrderId) {
      const data = await apiGet(`../api/orders.php?id=${encodeURIComponent(targetOrderId)}`);
      renderReceipt(data.order);
    } else {
      const data = await apiGet("../api/orders.php");
      renderOrderList(data.orders || []);
    }
  } catch (err) {
    renderEmpty(err.message || "Unable to load orders.", true);
  }
}

document.addEventListener("DOMContentLoaded", async () => {
  applyTheme();
  $("#themeToggle")?.addEventListener("click", toggleTheme);

  const statusEl = $("#authStatus");
  try {
    const auth = await apiGet("../api/auth.php");
    if (!auth.user) {
      if (statusEl) statusEl.textContent = "Guest mode";
      renderEmpty("Please sign in on the store page to view your order history and receipts.", true);
      return;
    }
    if (statusEl) statusEl.textContent = `Signed in as ${auth.user.email}`;
    await loadOrdersView();
  } catch (err) {
    if (statusEl) statusEl.textContent = "Session unavailable";
    renderEmpty(err.message || "Unable to verify session.", true);
  }
});
