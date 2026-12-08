# Desain Dokumen Terenkripsi End-to-End — Fase 1 (Isi Notulen)

Tanggal: 2026-12-08
Status: diimplementasikan dan dideploy 8 Desember 2026

## Tujuan

- Pembuat dokumen dapat mengaktifkan enkripsi dan menentukan password dokumen.
- Password tidak pernah dikirim ke server. Server hanya menyimpan ciphertext dan material kunci yang terbungkus.
- Isi notulen hanya dapat dibuka oleh orang yang tahu password, walaupun orang tersebut punya akses dokumen di aplikasi.
- Data yang tersimpan di database/backup tidak dapat dibaca tanpa password.

## Ruang Lingkup (Opsi A)

Yang **dienkripsi**:

- Isi notulen (payload Tiptap) di kolom `meetings.content`, termasuk semua versi (`meeting_versions.content`).

Yang **tetap plaintext** (sesuai keputusan Opsi A):

- Judul, nomor notulen, agenda, tipe rapat, tanggal, lokasi, link rapat.
- Divisi, peserta, kehadiran, tanda tangan, status, kerahasiaan, prioritas.
- Tugas/action item, keputusan, lampiran.
- Metadata audit dan notifikasi yang tidak memuat isi notulen.

Konsekuensi yang disetujui:

- AI resume, pencarian isi, notifikasi yang memuat isi, ekspor PDF/Word, dan Tracko dimatikan untuk dokumen terenkripsi.
- Kolaborasi real-time (Hocuspocus) dimatikan untuk dokumen terenkripsi; editor menjadi single-user.
- Share hanya boleh link-only (tanpa lampiran PDF). Penerima tetap harus login dan memasukkan password.
- Password hilang = isi dokumen tidak dapat dipulihkan. Tidak ada reset password.
- Enkripsi hanya dapat dipilih saat pembuatan dokumen baru. Dokumen lama tidak dimigrasikan dan tidak bisa diubah menjadi terenkripsi pada fase ini.
- Password dokumen dapat diganti. Menghapus enkripsi belum termasuk fase ini.

## Alternatif yang Dipertimbangkan

1. **Isi notulen saja (dipilih)** — perubahan terbatas pada content dan guard fitur; tugas/keputusan/lampiran tetap berjalan seperti sekarang.
2. **Isi + tugas + keputusan** — lebih aman, tetapi tugas hilang dari dashboard global, notifikasi isi tugas mati, Tracko mati, dan alur tugas harus dirombak. Ditunda ke fase berikutnya.
3. **Semua termasuk judul/peserta/lampiran** — paling aman, tetapi daftar dokumen, filter, pencarian, dan notifikasi harus diubah besar. Tidak dipilih.

## Model Kriptografi

- Setiap dokumen memiliki **DEK** (Data Encryption Key) acak 256-bit.
- Password pengguna diturunkan menjadi **KEK** (Key Encryption Key) memakai PBKDF2-SHA256:
  - Salt acak 16 byte per dokumen.
  - Iterasi 310.000 (disimpan di DB, divalidasi server pada rentang 100.000–1.000.000).
- Isi dokumen dienkripsi dengan **AES-256-GCM** memakai DEK dan nonce acak 12 byte.
- DEK dibungkus (wrap) dengan AES-256-GCM memakai KEK dan nonce terpisah.
- DEK tidak pernah dikirim ke server dalam bentuk terbuka. Server hanya menyimpan:
  - `content` = `{"__mom_e2e":1,"v":1,"nonce":"...","ciphertext":"..."}`
  - `e2e_wrapped_key` (DEK terbungkus KEK)
  - `e2e_kdf_salt`
  - `e2e_kdf_iterations`
  - `e2e_version`
- Password salah terdeteksi dari kegagalan autentikasi AES-GCM saat unwrap DEK.
- **Ganti password** hanya membungkus ulang DEK dengan KEK baru (salt/iterasi baru). Isi dokumen dan semua versi tetap memakai DEK yang sama, sehingga versi lama tetap dapat dibuka.
- Kunci DEK di-cache hanya di memori (module-level `Map<meetingId, CryptoKey>`), tidak di localStorage/sessionStorage. Cache dibersihkan saat lock, logout, atau reload penuh.
- Tidak ada password/kunci di URL, log, audit, atau notifikasi.

## Perubahan Data

Migration baru pada `meetings`:

- `is_e2e_encrypted` boolean default false, index.
- `e2e_wrapped_key` text nullable (base64).
- `e2e_kdf_salt` string(64) nullable (base64).
- `e2e_kdf_iterations` unsignedInteger nullable.
- `e2e_version` unsignedSmallInteger default 1.

Tidak ada perubahan struktur pada `meeting_versions`: `content` menyimpan wrapper yang sama, sehingga versioning dan restore tetap bekerja tanpa dekripsi di server.

`content_text` dan `search_vector` untuk dokumen terenkripsi dibiarkan kosong.

## Alur Pengguna

### Membuat dokumen

1. Di form buat dokumen, tersedia toggle **Enkripsi dokumen**.
2. Jika dicentang: isi password + konfirmasi (minimal 12 karakter), dengan peringatan bahwa password tidak dapat dipulihkan.
3. Saat submit, browser:
   - generate DEK acak,
   - menurunkan KEK dari password,
   - membungkus DEK,
   - mengenkripsi content,
   - mengirim wrapper + material kunci (tanpa password) ke server.
4. Server menyimpan ciphertext dan menandai dokumen terenkripsi.
5. Setelah redirect, DEK di-cache di memori sehingga halaman dokumen langsung terbuka. Jika halaman di-reload penuh, password diminta lagi.

### Membuka dokumen

1. Halaman dokumen mendeteksi `is_e2e_encrypted`.
2. Jika DEK belum ada di cache, tampil layar kunci: “Dokumen terenkripsi. Masukkan password.”
3. Browser menurunkan KEK, membuka DEK, dan mendekripsi content.
4. Jika password salah, tampil pesan error; tidak ada data yang dikirim ke server.
5. Isi dirender client-side (read-only) setelah dekripsi. Badge **Terenkripsi** tampil di header.

### Mengedit dan autosave

1. Halaman edit meminta password jika DEK belum ada di cache.
2. Setelah terbuka, editor menerima content hasil dekripsi.
3. Setiap autosave/save: browser mengenkripsi ulang content dengan DEK dan nonce baru, lalu mengirim wrapper.
4. Editor tidak membuka koneksi Hocuspocus; tidak ada token kolaborasi.
5. Tag otomatis dari mention tidak dijalankan untuk dokumen terenkripsi.

### Finalisasi dan versi

- Finalisasi tetap diizinkan.
- Snapshot versi menyimpan wrapper ciphertext yang sama.
- Restore versi menyalin wrapper; browser mendekripsi dengan DEK yang sama.
- Ganti password tidak merusak versi lama karena DEK tidak berubah.

### Ganti password

1. Hanya pembuat dokumen atau admin yang dapat membuka dialog **Ganti password dokumen**; route di-throttle 10 percobaan/menit.
2. Dari halaman edit (setelah unlock), buka dialog **Ganti password dokumen**.
3. Masukkan password lama (jika DEK belum di-cache), password baru, dan konfirmasi.
4. Browser membuka DEK dengan KEK lama, menurunkan KEK baru, membungkus ulang DEK.
5. Server menerima wrapped key, salt, iterasi baru, dan `current_wrapped_key` sebagai optimistic check. Jika material sudah berubah sejak halaman dimuat, permintaan ditolak agar perubahan bersamaan tidak saling menimpa.
6. Tidak ada perubahan pada isi maupun versi.

## Perubahan Backend

### Model dan validasi

- `Meeting`: tambah fillable/casts/hidden untuk kolom E2E; helper `isE2eEncrypted()`, `isE2ePayload()`, dan validasi wrapper.
- Validasi wrapper: `__mom_e2e = 1`, `v = 1`, nonce base64 12 byte, ciphertext base64, ukuran maksimum 5 MB.
- Validasi material kunci: wrapped key base64, salt base64 16 byte, iterasi pada rentang aman.
- Jika `is_e2e_encrypted = true`:
  - `content` wajib berupa wrapper E2E, bukan JSON Tiptap biasa.
  - `content_text` diisi null.
  - Sanitizer, parser teks, dan tag synchronizer dilewati.
- Jika `is_e2e_encrypted = false`:
  - Perilaku lama dipertahankan.
  - Field E2E ditolak/diabaikan.

### Endpoint yang terpengaruh

- `MeetingController@store`: menerima material E2E, menyimpan wrapper, melewati sanitizer/parser/tagger.
- `MeetingController@update` dan `@autosave`: menyimpan wrapper baru, melewati sanitizer/parser/tagger, memperbarui `content_updated_at`.
- `MeetingController@show`: untuk E2E, `contentHtml` dikosongkan; kirim flag + wrapper + material kunci ke halaman. Jangan pernah merender isi di server.
- `MeetingController@restoreVersion`: menyalin wrapper versi; melewati parser/tagger.
- `MeetingAiController@generate`/status: tolak (403) untuk E2E; tab AI disembunyikan.
- `MeetingExportController@pdf`/`word`: tolak (403) untuk E2E.
- `MeetingShareController@send`: tolak `include_pdf` untuk E2E (422); link-only tetap boleh. Email hanya memuat judul/link, bukan isi.
- `CollabTokenController`: tolak (403) untuk E2E.
- Tracko: tolak push meeting dan push action item yang berasal dari dokumen E2E.
- Pencarian global: kecualikan dokumen E2E. Pencarian daftar dokumen hanya boleh mencocokkan judul/agenda (plaintext), bukan isi.
- Tag synchronizer: lewati untuk E2E.

### Audit

- Catat `meeting.encryption_enabled`, `meeting.encryption_password_changed`, dan `meeting.encryption_unlocked` (tanpa isi/password).
- Jangan pernah mencatat ciphertext, password, atau kunci di audit/log.

## Perubahan Frontend

Modul baru:

- `resources/js/lib/e2e.ts`: derive KEK, generate/wrap/unwrap DEK, encrypt/decrypt content, deteksi wrapper, validasi password.
- `resources/js/lib/e2e-key-store.ts`: cache DEK di memori per meeting.

Komponen baru:

- `E2eUnlockDialog.vue`: form password, error, loading.
- `E2eCreateFields.vue`: toggle enkripsi, password, konfirmasi, peringatan.
- `E2eSecureContent.vue`: render read-only Tiptap dari content hasil dekripsi; memakai sanitizer client yang sudah ada.
- `E2ePasswordChangeDialog.vue`.

Halaman:

- `Meetings/Create.vue`: enkripsi content sebelum submit; tombol submit menunggu proses kripto.
- `Meetings/Edit.vue`: gate unlock sebelum editor; autosave mengirim wrapper; kolaborasi dimatikan; dialog ganti password.
- `Meetings/Show.vue`: gate unlock untuk tab isi; badge terenkripsi; sembunyikan AI, ekspor, share PDF, dan Tracko; share link-only tetap tersedia.
- `ActionItems/Index.vue` dan halaman terkait tidak berubah karena tugas tetap plaintext.
- i18n id/en untuk semua teks baru.

## Keamanan dan Batasan

- Enkripsi melindungi isi notulen, bukan judul/agenda/tugas/keputusan/lampiran.
- Kolaborasi real-time mati; Hocuspocus tidak pernah menerima plaintext dokumen terenkripsi.
- DEK ada di memori browser selama dokumen terbuka. XSS yang berhasil mengeksekusi kode dapat mencurinya; sanitasi client dan header keamanan yang ada tetap wajib.
- Password tidak dapat dipulihkan. Admin hanya dapat menghapus dokumen, bukan membuka isinya.
- Ganti password dibatasi untuk pembuat/admin dan memakai optimistic check `current_wrapped_key`; server tidak dapat memverifikasi password lama, sehingga pembuat/admin yang berniat buruk tetap dapat menimpa material kunci dan membuat isi tidak dapat dibuka.
- Sanitizer client menolak path yang mengandung backslash (`/\host`) selain protocol yang diizinkan, sehingga tidak bisa dipakai untuk memuat gambar atau tautan eksternal.
- Backup database berisi ciphertext; kehilangan password berarti kehilangan isi.
- Tidak ada enkripsi untuk versi export karena export dimatikan.
- Pengguna yang punya akses dokumen tetapi tidak punya password tetap dapat melihat metadata, tugas, keputusan, dan lampiran (sesuai Opsi A).

## Rencana Pengujian

PHP feature tests:

- Membuat dokumen E2E menyimpan wrapper + material kunci; `content_text` null.
- Request plaintext untuk dokumen E2E ditolak.
- AI, export, collab token, share PDF, dan Tracko ditolak untuk E2E.
- Share link-only tetap berhasil.
- Version snapshot/restore menyalin wrapper tanpa dekripsi.
- Pencarian global tidak mengembalikan dokumen E2E.
- Tag sync tidak berjalan untuk E2E.
- Dokumen non-E2E tidak berubah perilakunya.

Browser E2E (Playwright/Chrome lokal):

- Buat dokumen terenkripsi → unlock otomatis → reload → diminta password.
- Password salah ditolak; password benar membuka isi.
- Edit + autosave → reload → isi tetap benar.
- Ganti password → password lama gagal, password baru berhasil; versi lama tetap terbuka.
- Finalisasi + restore versi.
- Tombol AI/export/share PDF/Tracko tidak tampil untuk dokumen E2E.

## Rollout

- Opt-in saat pembuatan dokumen; tidak ada migrasi data lama.
- Migration hanya menambah kolom nullable/default.
- Tidak ada perubahan queue, collab server, atau dependency baru.
- Setelah deploy, lakukan smoke test create/unlock/edit/reload/ganti password dengan akun uji, lalu hapus data uji.

## Keputusan yang Diambil Desain Ini

- Judul/agenda/metadata/tugas/keputusan/lampiran tetap plaintext (Opsi A).
- Share link-only diizinkan; PDF tidak.
- Finalisasi dan versioning tetap diizinkan dengan ciphertext.
- Password dapat diganti; enkripsi tidak dapat dihapus pada fase ini.
- Render isi dilakukan client-side setelah unlock; server tidak pernah merender isi E2E.
