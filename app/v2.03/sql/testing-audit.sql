-- V2.340 Log audit seluruh sistem. Import sekali ke database TESTING sahaja. Selamat diulang (CREATE TABLE IF NOT EXISTS).
-- Jadual ini hanya ditambah (INSERT) oleh sistem; tiada skrin untuk ubah atau padam rekod log.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_audit_log` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actor_id BIGINT UNSIGNED NULL,
  actor_name VARCHAR(60) NULL,
  actor_role VARCHAR(12) NULL,
  branch_id BIGINT UNSIGNED NULL,
  module VARCHAR(20) NOT NULL,
  action VARCHAR(40) NOT NULL,
  ref VARCHAR(80) NOT NULL DEFAULT '',
  summary VARCHAR(255) NOT NULL DEFAULT '',
  old_json MEDIUMTEXT NULL,
  new_json MEDIUMTEXT NULL,
  ip VARCHAR(45) NULL,
  KEY idx_fm_v2_audit_time (at_time),
  KEY idx_fm_v2_audit_module (module, at_time),
  KEY idx_fm_v2_audit_actor (actor_name, at_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
