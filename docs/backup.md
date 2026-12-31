# Backup automatik (pangkalan data + gambar)

Skrip `scripts/backup-fixmobile.sh` dan `scripts/restore-test-fixmobile.sh` dijalankan oleh Cron berasingan. Ia TIDAK dipasang oleh runner deploy dan tiada SQL baharu.

- Simpan di `~/fixmobile-backups` (mode 0700, di luar `public_html`). Jangan commit atau muat naik isinya: ada data pelanggan, IC dan bank.
- `db/`: dump `mysqldump --single-transaction`, termampat, disahkan (`gzip -t` dan baris "Dump completed"). Simpan 30 hari.
- `uploads/`: cermin `private/uploads` (selfie, resit) tanpa `--delete`, jadi fail yang dipadam di server masih ada di salinan.
- `last-ok.txt`, `backup.log`: bukti backup terakhir berjaya.
- Had: salinan ini di server yang sama. Jika server rosak, ia turut hilang. Salinan luar server perlu dipilih oleh owner.
- Ujian pulih: `restore-test.sh <db_scratch> <user_scratch>` mengimport dump terbaharu ke pangkalan data scratch kosong, membandingkan bilangan jadual dan baris, kemudian mengosongkannya. Ia menolak db yang sama dengan db langsung.

## Fail yang sengaja tidak disalin: `config.local.json`

Fail `private/config.local.json` menyimpan kata laluan database dan `passcode_key`. Tanpa `passcode_key`, data yang disulitkan mungkin tidak boleh dibaca selepas pulih, jadi owner mesti menyimpannya SENDIRI, berasingan daripada backup harian (yang akan disalin keluar server). `receipt-address.json` disalin ke `config/` dalam backup.

Cara selamat tanpa memaparkan isinya (Terminal cPanel, satu baris satu; kata laluan ditaip tersembunyi dan diminta dua kali, simpan kata laluan itu di tempat selamat):

1. `cd ~/repositories/fixmobile/app/v2.03/private && tar czf - config.local.json | openssl enc -aes-256-cbc -pbkdf2 -salt -out ~/config-selamat.enc`
2. Di cPanel > File Manager, buka folder utama (home), muat turun `config-selamat.enc` ke PC dan simpan di USB atau pengurus kata laluan.
3. `rm ~/config-selamat.enc`

Untuk membuka semula (di folder kosong): `openssl enc -d -aes-256-cbc -pbkdf2 -in config-selamat.enc | tar xzf -`

Ulang jika kata laluan database atau `passcode_key` diubah.

## Salinan luar server: Google Drive (disulitkan)

Sambung sekali dengan `scripts/setup-offsite-fixmobile.sh` (salin ke `~/fixmobile-deploy/setup-offsite.sh`). Selepas itu `backup.sh` menghantar dump harian dan gambar ke Google Drive secara automatik.

- Skop `drive.file`: skrip hanya nampak fail yang ia cipta sendiri, bukan seluruh Drive.
- Semua fail disulitkan (rclone crypt, termasuk nama fail) sebelum dihantar. Kunci dijana di server dan disimpan dalam `~/fixmobile-kunci-offsite.txt` (mode 600). Owner mesti muat turun fail itu dan simpan bersama `config.local.json`, kemudian memadamnya dari server. Tanpa kunci, fail di Drive tidak boleh dibuka.
- Token dan client secret disimpan hanya dalam `~/fixmobile-deploy/rclone.conf` (mode 600). Jangan tampal dalam chat, GitHub atau tangkapan skrin.
- Drive menyimpan dump 30 hari (`db/`) dan cermin gambar (`uploads/`, tidak dipadam). Jika penghantaran gagal, `backup.log` mencatat `DRIVE GAGAL` dan skrip keluar dengan kod 3; backup tempatan tetap siap.
- Client ID/secret sendiri diperlukan kerana client kongsi rclone sedang ditamatkan pada 2026. Langkah Google Cloud: (1) buat projek baharu, (2) dayakan Google Drive API, (3) tetapkan skrin persetujuan OAuth sebagai External dan tekan Publish app (jika tidak, token luput selepas 7 hari), (4) Credentials > Create credentials > OAuth client ID > Desktop app, salin Client ID dan Client secret.
- Had: rclone dimuat turun dari downloads.rclone.org tanpa semakan checksum berasingan.
