# MoM Android (Capacitor)

## Pendekatan

APK memakai **Capacitor + remote URL** ke aplikasi Laravel yang sudah ada. Ini menjaga session, CSRF, route, dan authorization Laravel tanpa menulis ulang API.

- App ID: `id.mom.notulensi`
- App name: `Meet-Go`
- Version: `1.1` (`versionCode` 2)
- Min SDK: 24
- Target SDK: 36
- Web dir: `mobile/www` (fallback lokal)
- Server URL: `CAPACITOR_SERVER_URL` saat `cap sync`
- Debug APK: `storage/app/builds/meet-go-debug-2026-12-01.apk`

## Build

```bash
# dari root proyek
php artisan serve --host=0.0.0.0 --port=8100   # terminal 1
export CAPACITOR_SERVER_URL=http://192.168.10.145:8100
npm run mobile:sync
cd android
./gradlew assembleDebug
```

APK debug:

```text
android/app/build/outputs/apk/debug/app-debug.apk
```

Di Windows, izinkan port dev sekali saja (PowerShell sebagai Administrator):

```powershell
New-NetFirewallRule -DisplayName "Meet-Go Dev Server (8100)" -Direction Inbound -Action Allow -Protocol TCP -LocalPort 8100 -Profile Public,Private,Domain
```

Untuk produksi:

```bash
export CAPACITOR_SERVER_URL=https://mom.perusahaan.com
npm run mobile:sync
cd android
./gradlew bundleRelease
```

## Release signing

Jangan menyimpan password/keystore di repository.

```bash
keytool -genkeypair -v \
  -keystore mom-release.keystore \
  -alias mom \
  -keyalg RSA -keysize 2048 -validity 10000
```

Buat `android/keystore.properties` (gitignored) dan konfigurasi signing di `android/app/build.gradle`. Simpan keystore di secret manager. Release AAB/APK harus dibuild ulang dengan URL HTTPS produksi.

## Fitur native

- Deep link: `mom://notulen/{id}` dan `https://mom.example.com/notulen/{id}` (ganti host sebelum rilis).
- Tombol back Android: menutup aplikasi dari dashboard; selain itu kembali ke riwayat sebelumnya.
- Share sheet: tombol **Bagikan** pada detail dokumen memakai share native di APK.
- Status bar mengikuti tema terang/gelap.
- Splash screen dari Capacitor.
- MediaStore: plugin native `MediaStoreSaver` menyimpan lampiran yang diunduh ke folder `Download/Meet-Go`, `Pictures/Meet-Go`, atau `Music/Meet-Go` (API 29+ memakai scoped storage; API 24–28 memakai `MediaScannerConnection` dengan izin `WRITE_EXTERNAL_STORAGE` max SDK 28). Foto yang diambil lewat kamera Quick Note/form lampiran dan rekaman audio yang dipilih lewat tombol **Rekam audio** disalin ke galeri/MediaStore. Uji di perangkat Android 8/10/13/15.

## Push notification (scaffolding aktif, menunggu kredensial Firebase)

Plugin `@capacitor/push-notifications` sudah terpasang, endpoint pendaftaran perangkat `POST /perangkat` dan penghapusan `DELETE /perangkat/{deviceToken}` sudah tersedia, serta backend memiliki channel FCM HTTP v1 (`PUSH_DRIVER=fcm` dengan `FIREBASE_*`). Namun repo belum memiliki project Firebase / `google-services.json` / service account, sehingga pengiriman push end-to-end belum dapat diverifikasi.

Selama `PUSH_DRIVER=null` (default) atau `FIREBASE_PROJECT_ID` kosong, halaman tidak memuat meta `push-enabled` dan APK tidak memanggil Firebase sehingga aman tanpa konfigurasi.

Langkah aktivasi saat kredensial tersedia:

1. Buat Firebase project dan Android app `id.mom.notulensi`.
2. Unduh `google-services.json` ke `android/app/`.
3. Isi `.env` server: `PUSH_DRIVER=fcm`, `FIREBASE_PROJECT_ID`, `FIREBASE_CLIENT_EMAIL`, `FIREBASE_PRIVATE_KEY` (atau `FIREBASE_CREDENTIALS_PATH`).
4. Rebuild APK dengan `CAPACITOR_SERVER_URL` HTTPS produksi.
5. Uji pada perangkat Android 13+ (izin `POST_NOTIFICATIONS`), termasuk notifikasi approval dan tanda tangan dokumen serta deep link ke `/notulen/{id}#approval` atau `#timeline`.

## Keamanan

- Produksi wajib HTTPS.
- Debug lokal memakai cleartext HTTP hanya untuk LAN; `android:usesCleartextTraffic` ada di debug manifest, bukan release.
- Tidak ada API key/secret Firebase di APK.
- Session Laravel tetap HttpOnly/Secure di WebView; tidak ada token di localStorage.
- CORS/API `/api/v1` belum diperlukan untuk remote URL.
- Ganti host deep link `mom.example.com` sebelum rilis.

## UAT perangkat nyata

- [ ] Install APK debug di Android 8/10/13/15.
- [ ] Login, refresh, dan logout.
- [ ] Buka dokumen via deep link.
- [ ] Tombol back Android.
- [ ] Share sheet.
- [ ] Tema terang/gelap.
- [ ] Offline (mode pesawat) menampilkan fallback.
- [ ] Rotasi portrait/landscape.
- [ ] Font besar / display size.
- [ ] Push setelah Firebase dikonfigurasi.

Status: APK debug berhasil dibuild, tetapi **belum diuji di perangkat fisik** karena tidak ada perangkat/emulator yang terhubung.
