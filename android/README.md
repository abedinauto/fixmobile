# Fix Mobile — app Android (APK)

Pembungkus WebView nipis untuk sistem web `app/v2.03`. Tiada logik perniagaan dalam app; semua kemas kini sistem terus nampak tanpa pasang semula APK.

- Alamat laman: `FM_BASE_URL` dalam `gradle.properties` (atau `-PFM_BASE_URL=https://...`). Tukar bila sistem live, kemudian bina semula.
- Basic Auth dev.fixmobile.my: app tanya nama/kata laluan dalam dialog; TIDAK disimpan dalam APK/repo.
- GPS Check In: minta kebenaran lokasi. Gambar: kamera + galeri untuk `<input type=file>`. Cetak: `window.print()` disambung ke pencetak Android. Muat turun: DownloadManager.
- Pautan ke laman lain dibuka dalam pelayar.

## Bina
```
cd android
./gradlew assembleDebug      # APK ujian
./gradlew assembleRelease    # APK ditandatangan (perlu keystore.properties)
```
Output: `app/build/outputs/apk/`.

## Kunci tandatangan (PENTING)
Buat sekali: `keytool -genkeypair -v -keystore fixmobile-release.jks -alias fixmobile -keyalg RSA -keysize 2048 -validity 10000`
Buat `android/keystore.properties` (storeFile, storePassword, keyAlias, keyPassword). Kedua-dua fail diabaikan git — JANGAN commit. Simpan fail `.jks` + kata laluan di 2-3 tempat selamat; kemas kini APK kelak WAJIB guna kunci yang sama, kalau hilang pengguna mesti nyahpasang dan pasang semula.
