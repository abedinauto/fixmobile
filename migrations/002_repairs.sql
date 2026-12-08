-- V2 modul Repair + stok alat ganti + bayaran (MySQL 8 / MariaDB 10.5+).
-- Semua amaun dalam sen (INT), semua masa DATETIME, semua jadual InnoDB dengan foreign key.
CREATE TABLE IF NOT EXISTS branches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS repairs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_no VARCHAR(20) NULL,
  branch_id INT UNSIGNED NOT NULL,
  customer_name VARCHAR(100) NOT NULL,
  customer_phone VARCHAR(20) NOT NULL,
  device_brand VARCHAR(50) NOT NULL,
  device_model VARCHAR(80) NOT NULL,
  serial_imei VARCHAR(40) NULL,
  issue TEXT NOT NULL,
  estimate_sen INT UNSIGNED NOT NULL DEFAULT 0,
  labour_sen INT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'received',
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_repairs_ticket (ticket_no),
  KEY idx_repairs_branch_status (branch_id, status),
  CONSTRAINT fk_repairs_branch FOREIGN KEY (branch_id) REFERENCES branches(id),
  CONSTRAINT fk_repairs_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS repair_status_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  repair_id INT UNSIGNED NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status VARCHAR(20) NOT NULL,
  note VARCHAR(500) NULL,
  changed_by INT UNSIGNED NOT NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_history_repair (repair_id),
  CONSTRAINT fk_history_repair FOREIGN KEY (repair_id) REFERENCES repairs(id),
  CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Stok alat ganti, ikut cawangan.
CREATE TABLE IF NOT EXISTS parts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  branch_id INT UNSIGNED NOT NULL,
  sku VARCHAR(40) NOT NULL,
  name VARCHAR(120) NOT NULL,
  cost_sen INT UNSIGNED NOT NULL DEFAULT 0,
  price_sen INT UNSIGNED NOT NULL DEFAULT 0,
  qty INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_parts_branch_sku (branch_id, sku),
  CONSTRAINT chk_parts_qty CHECK (qty >= 0),
  CONSTRAINT fk_parts_branch FOREIGN KEY (branch_id) REFERENCES branches(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Setiap pergerakan stok direkod (masuk, guna untuk repair, pulang, pelarasan).
CREATE TABLE IF NOT EXISTS part_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  part_id INT UNSIGNED NOT NULL,
  qty_change INT NOT NULL,
  reason VARCHAR(20) NOT NULL,
  repair_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_movements_part (part_id),
  CONSTRAINT fk_movements_part FOREIGN KEY (part_id) REFERENCES parts(id),
  CONSTRAINT fk_movements_repair FOREIGN KEY (repair_id) REFERENCES repairs(id),
  CONSTRAINT fk_movements_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS repair_parts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  repair_id INT UNSIGNED NOT NULL,
  part_id INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL,
  unit_price_sen INT UNSIGNED NOT NULL,
  added_by INT UNSIGNED NOT NULL,
  added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_repair_parts_repair (repair_id),
  CONSTRAINT fk_rp_repair FOREIGN KEY (repair_id) REFERENCES repairs(id),
  CONSTRAINT fk_rp_part FOREIGN KEY (part_id) REFERENCES parts(id),
  CONSTRAINT fk_rp_user FOREIGN KEY (added_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bayaran: deposit, bayaran, refund. Tiada padam/ubah; pembetulan melalui refund.
CREATE TABLE IF NOT EXISTS repair_payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  repair_id INT UNSIGNED NOT NULL,
  type VARCHAR(10) NOT NULL,
  method VARCHAR(10) NOT NULL,
  amount_sen INT UNSIGNED NOT NULL,
  reference VARCHAR(60) NULL,
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_payments_repair (repair_id),
  CONSTRAINT chk_payments_amount CHECK (amount_sen > 0),
  CONSTRAINT fk_payments_repair FOREIGN KEY (repair_id) REFERENCES repairs(id),
  CONSTRAINT fk_payments_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
