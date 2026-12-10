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
  <title>S-Mart — Order History &amp; Receipts</title>
  <style>
    :root {
      --bg: #0b0c10; --surface: #15171d; --text: #e9eef7; --muted: #a7b0c0;
      --primary: #5b8cff; --accent: #19d3da; --danger: #ff6b6b; --success: #48c78e;
      --warn: #ffbf47; --radius: 14px;
    }
    .light {
      --bg: #f7f9fc; --surface: #ffffff; --text: #0c0f12; --muted: #3d4960;
      --primary: #335dff; --accent: #00bcd4;
    }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--text); line-height: 1.5; }
    .container { max-width: 960px; margin: 0 auto; padding: 0 20px; }
    .hidden { display: none !important; }
    .header { position: sticky; top: 0; background: var(--surface); border-bottom: 1px solid #232637; z-index: 20; }
    .header__bar { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: center; padding: 14px 0; }
    .logo { font-weight: 800; font-size: 1.2rem; color: var(--text); text-decoration: none; }
    .actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .btn, .icon-btn { background: var(--bg); border: 1px solid #2b3044; color: var(--text); padding: 9px 14px; border-radius: 10px; cursor: pointer; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; font-size: 0.9rem; }
    .btn--primary { background: var(--primary); border-color: var(--primary); color: #fff; }
    main { padding: 24px 0 48px; }
    .page-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
    .page-head h1 { margin: 0; font-size: 1.5rem; }
    .order-list { display: grid; gap: 16px; }
    .order-card, .receipt { background: var(--surface); border: 1px solid #232637; border-radius: var(--radius); padding: 18px; }
    .order-card__head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; border-bottom: 1px solid #232637; padding-bottom: 12px; margin-bottom: 12px; }
    .order-card__meta { color: var(--muted); font-size: 0.9rem; }
    .order-card__items { display: grid; gap: 6px; margin-bottom: 14px; }
    .order-card__item { display: flex; justify-content: space-between; gap: 12px; font-size: 0.95rem; }
    .order-card__foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding-top: 10px; border-top: 1px solid #232637; }
    .status { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.8rem; font-weight: 700; text-transform: uppercase; }
    .status--paid { background: rgba(72, 199, 142, 0.16); color: var(--success); }
    .status--pending { background: rgba(255, 191, 71, 0.16); color: var(--warn); }
    .status--failed { background: rgba(255, 107, 107, 0.16); color: var(--danger); }
    .receipt__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin: 16px 0; padding: 14px; background: var(--bg); border-radius: 10px; }
    .receipt__label { color: var(--muted); font-size: 0.8rem; }
    .receipt__val { font-weight: 600; word-break: break-all; }
    .receipt__table { width: 100%; border-collapse: collapse; margin: 16px 0; }
    .receipt__table th, .receipt__table td { padding: 10px 8px; border-bottom: 1px solid #232637; text-align: left; }
    .receipt__table th:last-child, .receipt__table td:last-child,
    .receipt__table th:nth-child(3), .receipt__table td:nth-child(3),
    .receipt__table th:nth-child(2), .receipt__table td:nth-child(2) { text-align: right; }
    .receipt__total { display: flex; justify-content: flex-end; gap: 16px; font-size: 1.15rem; font-weight: 700; padding-top: 8px; }
    .empty { text-align: center; color: var(--muted); padding: 28px; border: 1px dashed #2b3044; border-radius: var(--radius); background: var(--surface); }
    @media print {
      .header, .no-print { display: none !important; }
      body { background: #fff; color: #000; }
      .receipt { border: 1px solid #ccc; background: #fff; color: #000; }
      .receipt__grid { background: #f6f6f6; }
      .receipt__label { color: #555; }
    }
  </style>
</head>
<body>
  <header class="header">
    <div class="container header__bar">
      <a href="index.php" class="logo">⚡ S-Mart</a>
      <div class="actions">
        <span id="authStatus" style="font-size:0.85rem;color:var(--muted);"></span>
        <a href="index.php" class="btn">← Back to Store</a>
        <button id="themeToggle" class="icon-btn" type="button" aria-label="Toggle theme">🌙</button>
      </div>
    </div>
  </header>

  <main class="container">
    <div class="page-head no-print">
      <h1 id="pageTitle">Order History</h1>
      <div id="pageActions" class="actions"></div>
    </div>
    <div id="ordersContent"></div>
  </main>

  <script src="assets/orders.js"></script>
</body>
</html>
