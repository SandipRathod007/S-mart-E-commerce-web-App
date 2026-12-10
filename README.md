# S-Mart — Secure Full-Stack E-Commerce (Raw PHP + PDO + MySQL + Vanilla JS)

Lightweight, security-focused full-stack e-commerce application built with **Raw PHP (PDO)**, **MySQL**, and **Vanilla JavaScript**—designed for low-resource environments while enforcing strict server-side integrity and web security controls.

## Architecture Overview

```text
s-mart/
├── config/
│   ├── db.php              # .env loader + singleton PDO connection (emulated prepares disabled)
│   └── security.php        # Strict session cookies, security/CSP headers, CSRF, auth & JSON helpers
├── api/
│   ├── auth.php            # Session check, register, login (rate-limited), logout
│   ├── products.php        # Catalog search, category/brand/price/rating filters & sorting
│   ├── cart.php            # Authenticated persistent cart + server-side stock checks & subtotals
│   ├── wishlist.php        # Authenticated wishlist toggle/add/remove
│   ├── checkout.php        # Transactional checkout (FOR UPDATE stock lock, server-side pricing)
│   └── orders.php          # Authenticated user-scoped order history & receipt lookup
├── public/
│   ├── index.php           # Storefront UI (catalog, cart/wishlist drawers, auth modal)
│   ├── orders.php          # Order history & printable receipt page
│   └── assets/
│       ├── app.js          # Safe DOM storefront client + CSRF token synchronization
│       ├── orders.js       # Safe DOM order history & receipt viewer
│       └── images/         # Local product imagery (with inline SVG fallback)
├── sql/
│   └── schema.sql          # smart_store schema & seed products
├── .env.example            # Template environment configuration (safe to commit)
└── .gitignore              # Excludes .env, logs, caches, and editor files
```

### Database (`smart_store`)
- `users`: accounts with `password_hash()` credentials and roles (`customer`, `admin`).
- `products`: catalog items, stock counts, ratings, badges, and prices stored in integer cents (`price_cents`).
- `cart_items`: per-user cart quantities with unique `(user_id, product_id)` constraint.
- `orders` & `order_items`: immutable purchase records and line-item price snapshots (`unit_price_cents`).
- `wishlist`: per-user saved products with unique `(user_id, product_id)` constraint.

## Security Controls

- **SQL Injection Prevention:** PDO prepared statements across all queries with `PDO::ATTR_EMULATE_PREPARES => false` and allowlisted `ORDER BY` sorting.
- **Authentication & Sessions:** `password_hash(..., PASSWORD_DEFAULT)`, `password_verify()`, `session_regenerate_id(true)` on login/registration/logout, `session.use_strict_mode = 1`, and `HttpOnly`, `SameSite=Lax` (plus `Secure` over HTTPS) session cookies.
- **Login Rate Limiting:** Sliding-window brute-force protection in `api/auth.php` (`LOGIN_RL_MAX_USER_ATTEMPTS = 5` per IP+email and `LOGIN_RL_MAX_IP_ATTEMPTS = 15` per IP over 15 minutes) using `flock` file locks with `429` + `Retry-After` responses.
- **CSRF Protection:** Per-session 256-bit random tokens (`csrfToken()`), verified with `hash_equals()` via `requireCsrf()` on all state-changing `POST` endpoints (`auth`, `cart`, `wishlist`, `checkout`) and re-synced in frontend responses.
- **Server-Side Checkout Integrity:** `api/checkout.php` executes inside a database transaction with `SELECT ... FOR UPDATE`, computes totals strictly from MySQL `products.price_cents`, validates and decrements `stock` atomically, clears `cart_items`, and marks demo/instant orders `paid` when Razorpay keys are unconfigured or placeholders.
- **Authorization & Privacy:** `api/orders.php` scopes all queries by `user_id = :user_id` from the server session so users can never view another user's orders.
- **XSS, CSP & Safe Error Handling:** Frontend renders dynamic data exclusively via `document.createElement`, `textContent`, and `replaceChildren()` (no `innerHTML`). `config/security.php` disables `display_errors`, sends `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, and a strict `Content-Security-Policy`, and logs exceptions server-side via `logAndError()` without leaking SQL or stack traces to clients.

## Setup Instructions

### Option A: XAMPP / LAMPP
1. **Configure environment:**
   ```bash
   cp .env.example .env
   ```
   Edit `.env` with your MySQL credentials (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) and optional Razorpay test/live keys (`RZP_KEY_ID`, `RZP_KEY_SECRET`). Leave Razorpay keys as placeholders for Demo / Instant Checkout mode.
2. **Start LAMPP services:**
   ```bash
   sudo /opt/lampp/lampp start
   ```
3. **Import the database schema:**
   ```bash
   /opt/lampp/bin/mysql -u root < sql/schema.sql
   ```
   *(If your MySQL root account has a password, add `-p`.)*
4. **Link or copy into `htdocs`:**
   ```bash
   ln -sfn ~/Developer/s-mart /opt/lampp/htdocs/s-mart
   ```
5. **Open in browser:**
   `http://localhost/s-mart/public/`

### Option B: System Apache + MySQL / MariaDB
1. Ensure PHP (`php-pdo`, `php-mysql`, `php-mbstring`) and Apache/MySQL are installed and running:
   ```bash
   sudo systemctl start apache2 mysql
   ```
2. Import `sql/schema.sql`:
   ```bash
   mysql -u root -p < sql/schema.sql
   ```
3. Sync your working copy (`~/Developer/s-mart`) to `/var/www/html/s-mart` and ensure Apache (`www-data`) can read it:
   ```bash
   sudo rsync -av --delete ~/Developer/s-mart/ /var/www/html/s-mart/
   sudo chown -R www-data:www-data /var/www/html/s-mart
   ```
4. Open `http://localhost/s-mart/public/`.

## GitHub Push Checklist

Before pushing to GitHub, verify no secrets or environment files are tracked:

1. Confirm `.gitignore` contains `.env`, `.env.local`, `.env.*.local`, and `*.log`.
2. Check git status and ensure `.env` is **not** staged or tracked:
   ```bash
   git status
   git ls-files .env
   ```
   If `.env` was ever tracked previously, untrack it without deleting your local file:
   ```bash
   git rm --cached .env
   ```
3. Confirm `.env.example` contains only placeholder values (no real DB passwords or Razorpay secrets).
4. Run PHP syntax checks across the repository:
   ```bash
   find . -name '*.php' -exec php -l {} +
   ```
5. Review `git diff --cached` before committing and pushing.
