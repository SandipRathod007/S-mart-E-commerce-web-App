CREATE DATABASE IF NOT EXISTS smart_store CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smart_store;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  category VARCHAR(50) NOT NULL,
  brand VARCHAR(80) NOT NULL,
  price_cents INT UNSIGNED NOT NULL,
  stock INT UNSIGNED NOT NULL DEFAULT 0,
  rating DECIMAL(2,1) NOT NULL DEFAULT 4.0,
  img_url VARCHAR(255) NOT NULL,
  badge VARCHAR(20) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE cart_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  UNIQUE KEY uq_user_product (user_id, product_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  total_cents INT UNSIGNED NOT NULL,
  status ENUM('pending', 'paid', 'failed') NOT NULL DEFAULT 'pending',
  razorpay_order_id VARCHAR(120) DEFAULT NULL,
  razorpay_payment_id VARCHAR(120) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_orders_user_created (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL,
  unit_price_cents INT UNSIGNED NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE wishlist (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wish_user_product (user_id, product_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO products (title, category, brand, price_cents, stock, rating, img_url, badge) VALUES
('Nova X1 Smartphone 128GB', 'smartphones', 'Nova', 59900, 15, 4.4, 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=640&q=80&auto=format', 'New'),
('Aurora Pro Laptop 15"', 'laptops', 'Aurora', 119900, 8, 4.7, 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?w=640&q=80&auto=format', 'Hot'),
('Pulse Wireless Earbuds', 'audio', 'Pulse', 8900, 30, 4.2, 'assets/images/earbuds1.png', 'Deal'),
('Storm RGB Gaming Mouse', 'gaming', 'Storm', 4900, 25, 4.1, 'assets/images/gamingmouse.png', 'Deal'),
('HyperSound Over-Ear Headset', 'audio', 'Hyper', 15900, 12, 4.5, 'assets/images/earbuds2.jpeg', 'Top'),
('Vector Slim Laptop 14"', 'laptops', 'Vector', 89900, 10, 4.3, 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?w=640&q=80&auto=format', 'New'),
('MagCharge 20,000 mAh Powerbank', 'accessories', 'MagCharge', 3900, 40, 4.0, 'assets/images/powerbank.png', 'Deal'),
('Nova X1 Pro 256GB', 'smartphones', 'Nova', 74900, 9, 4.6, 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=640&q=80&auto=format', 'Top'),
('Quantum Play Console', 'gaming', 'Quantum', 49900, 6, 4.8, 'assets/images/gamingconsole.png', 'Hot');
