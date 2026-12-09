# Fix Mobile — arahan pembangunan

## Skop dan aliran kerja
- Repositori utama: private `abedinauto/fixmobile`, branch `main` (ikut perlindungan branch semasa).
- Apabila owner memberi arahan untuk membina atau mengubah coding Fix Mobile, semak versi terkini dahulu, laksanakan perubahan dalam skop, semak diff dan jalankan ujian yang bersesuaian.
- Simpan perubahan coding yang telah disemak dan selamat ke GitHub dalam giliran kerja yang sama, tanpa meminta arahan "save", "commit" atau "push" tambahan. Jangan commit perubahan yang tidak disahkan selamat, atau mengabaikan kegagalan ujian yang menghalang kelulusan.
- Gunakan mesej commit yang menerangkan perubahan. Sahkan commit dan laporkan SHA, fail yang diubah, ujian yang benar-benar dijalankan, had ujian dan perkara tertunggak.
- Permintaan audit/read-only, penerangan atau cadangan semata-mata tidak memberi kebenaran untuk mengubah coding.
- Jangan overwrite perubahan owner atau kerja pihak lain. Jika konflik atau akses gagal, laporkan dengan jelas.

## Keselamatan dan deployment
- GitHub ialah sumber utama coding. GBNetwork ialah hosting. Commit bukan deployment.
- Owner membenarkan auto-deploy bagi perubahan coding testing yang diarahkan dan lulus semakan sahaja ke dev.fixmobile.my. Kekalkan root sedia ada, Directory Privacy, HTTPS dan sekatan hostname. Production fixmobile.my kekal dikunci dan memerlukan kelulusan owner berasingan.
- Gunakan runner PHP yang dipasang dan disemak secara berasingan (`scripts/sync-testing-php.sh`). Selepas commit kandungan lulus ujian, kemas kini `docs/testing-php-approved-commit.txt` dalam commit berasingan kepada SHA penuh kandungan. Jangan luluskan SQL, fail/routes baharu di luar allowlist, perubahan runner, rahsia atau perubahan konfigurasi hosting secara automatik. Jangan menjalankan runner remote tanpa semakan. Aktifkan Cron hanya selepas ujian awal di hosting dan perlindungan akses disahkan. Sahkan deployment melalui log hosting dan ujian browser; jangan anggap commit sebagai deployment.
- Jangan ubah production, akses database production, guna semula kelayakan live, atau ubah projek AbeDin Auto.
- Jangan commit password, token, SSH key, dump database, rekod pelanggan/staf, log sensitif, atau arkib audit mentah. Import kod lama hanya selepas audit dan pengesahan keselamatan.
- Ujian database menggunakan database testing berasingan dan data sintetik, dengan integrasi keluar dinyahaktifkan. Kekalkan sekatan keselamatan sedia ada.
- Kekalkan fungsi asal yang diperlukan; UI baharu menggunakan nama Fix Mobile, tema hitam/kuning dan paparan responsif.
- Rujuk juga README.md dan nota audit. Arahan keselamatan lebih ketat mengatasi arahan rutin ini.
