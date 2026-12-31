# Backup automatik (pangkalan data + gambar)

Skrip `scripts/backup-fixmobile.sh` dan `scripts/restore-test-fixmobile.sh` dijalankan oleh Cron berasingan. Ia TIDAK dipasang oleh runner deploy dan tiada SQL baharu.

- Simpan di `~/fixmobile-backups` (mode 0700, di luar `public_html`). Jangan commit atau muat naik isinya: ada data pelanggan, IC dan bank.
- `db/`: dump `mysqldump --single-transaction`, termampat, disahkan (`gzip -t` dan baris "Dump completed"). Simpan 30 hari.
- `uploads/`: cermin `private/uploads` (selfie, resit) tanpa `--delete`, jadi fail yang dipadam di server masih ada di salinan.
- `last-ok.txt`, `backup.log`: bukti backup terakhir berjaya.
- Had: salinan ini di server yang sama. Jika server rosak, ia turut hilang. Salinan luar server perlu dipilih oleh owner.
- Ujian pulih: `restore-test.sh <db_scratch> <user_scratch>` mengimport dump terbaharu ke pangkalan data scratch kosong, membandingkan bilangan jadual dan baris, kemudian mengosongkannya. Ia menolak db yang sama dengan db langsung.
