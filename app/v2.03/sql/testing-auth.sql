-- Testing only; no production tables are referenced or modified.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_users` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('owner','admin','staff') NOT NULL,
  active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  session_version INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_login_limits` (
  bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  window_start BIGINT UNSIGNED NOT NULL,
  attempts INT UNSIGNED NOT NULL,
  INDEX (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
