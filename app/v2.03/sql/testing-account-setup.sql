-- V2.95 Staf sediakan akaun kali pertama (testing sahaja). Jalankan dengan akaun pentadbir skema ujian.
-- Satu baris setiap staf: pautan sekali guna (hanya hash disimpan), tamat 30 minit. done_at diisi
-- apabila staf siap set ID dan kata laluan; selepas itu halaman setup tidak lagi terbuka untuk akaun itu.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_account_setup` (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  expires_at DATETIME NULL,
  requested_at DATETIME NULL,
  done_at DATETIME NULL,
  CONSTRAINT fk_fm_v2_setup_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
