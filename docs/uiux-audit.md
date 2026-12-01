# Meet-Go UI/UX Audit

Tanggal audit: 2 Desember 2026
Ruang lingkup: alur utama notulen, tindak lanjut, catatan cepat, notifikasi, pengaturan, dan sampel halaman admin.
Viewport: 1296×800 desktop, iframe 390px, 768px, dan 1024px. Tema gelap dan terang, locale Indonesia dan Inggris.

## Arah desain

- **Product**: Meet-Go mengubah rapat lintas divisi menjadi notulen, keputusan, dan tindak lanjut yang bisa dijalankan.
- **Character**: tenang, presisi, sedikit hangat.
- **World**: buku catatan, ruang rapat, tinta biru, cahaya siang yang lembut.
- **Moments**: kanvas notulen dan maskot MIGO di halaman masuk.
- **Signature**: titik biru setelah wordmark dan garis biru tipis pada elemen aktif.

## Ringkasan eksekutif

Fondasi visual, token, tema, PWA, dan aksesibilitas sudah kuat. Lighthouse aksesibilitas awal **96** dengan satu kegagalan kontras. Masalah yang paling terasa bukan warna atau layout, tetapi **konsistensi bahasa**: beberapa modul inti masih hardcoded Indonesia sehingga pengguna locale Inggris melihat campuran Inggris–Indonesia dalam satu layar.

Prioritas perbaikan:

1. Konsistensi bahasa pada modul inti.
2. Tabel tindak lanjut di tablet.
3. Empty state dan CTA.
4. Kontras dan target sentuh.
5. Konsistensi lebar halaman dan loading state.

## Tabel temuan

| Halaman | Temuan | Dampak ke pengguna | Tingkat | Usulan perbaikan | Status |
|---|---|---|---|---|---|
| Settings, Action Items, Create Document, Admin | Judul dan navigasi Inggris, tetapi label form dan aksi Indonesia dalam satu layar | Pengguna bingung, terasa tidak selesai, dan kepercayaan turun | Kritis | Pindahkan seluruh string ke namespace i18n; tambahkan keys ID/EN; jangan hardcode teks baru | Sebagian; lihat catatan |
| Quick Notes (list, create, edit, detail) | Seluruh halaman dan composer hardcoded Indonesia; pengalih bahasa tidak berpengaruh | Pengguna Inggris tidak bisa memakai fitur dalam bahasanya | Kritis | Tambahkan namespace `quickNotes`; refactor semua teks ke `t()`; uji kedua locale | Belum |
| Admin (Divisions, Users, Roles, Templates, Topics, Audit) | Sebagian besar teks dan pesan validasi hardcoded Indonesia | Pengalaman admin tidak konsisten dengan halaman lain | Tinggi | Terapkan pola i18n yang sama; prioritas setelah modul inti | Belum |
| Tindak lanjut (768–1279px) | Tabel 8 kolom dipaksakan; kolom status dan Tracko terpotong | Aksi utama sulit ditemukan di tablet | Tinggi | Tampilkan kartu sampai `xl`; tabel hanya ≥1280px | Selesai |
| Notifikasi (kosong) | Empty state besar tanpa aksi, hanya teks | Pengguna tidak tahu cara mengatur atau kembali | Sedang | Tambahkan CTA “Atur notifikasi” dan “Kembali ke dashboard” | Selesai |
| Login | Copyright `© 2026 Meet-Go` kontras 4.27:1 | Gagal WCAG AA untuk teks kecil | Sedang | Gunakan warna muted yang lebih gelap | Selesai |
| Quick Notes & Documents scope tabs (mobile) | Tinggi tombol 36px | Target sentuh di bawah 44px, rawan salah tekan | Sedang | `min-h-11` pada mobile, kembali 36px di desktop | Selesai |
| Layout antarhalaman | Lebar konten 1152 / 1280 / 1440 / 1800px tanpa aturan | Halaman terasa berpindah-pindah dan ruang terbuang | Sedang | Gunakan shell konsisten: 1800px untuk workspace, 1280px untuk daftar/reading | Sebagian |
| Daftar notulen / catatan cepat | Loading state tidak konsisten; sebagian memakai skeleton, sebagian progress bar Inertia | Persepsi kecepatan berbeda-beda | Rendah | Standarkan skeleton daftar dan editor | Belum |
| Semua halaman | Beberapa label kecil 11px dan meta bertumpuk | Sulit dibaca di layar terang dan HP | Rendah | Naikkan meta penting ke 12px, pertahankan 11px hanya untuk label sekunder | Sebagian |

## Bukti screenshot sebelum

![Dashboard sebelum](audit/before-dashboard.jpg)

![Daftar dokumen sebelum](audit/before-documents.jpg)

![Buat dokumen sebelum](audit/before-document-create.jpg)

![Tindak lanjut sebelum](audit/before-tasks.jpg)

![Catatan cepat sebelum](audit/before-quick-notes.jpg)

![Buat catatan cepat sebelum](audit/before-quick-notes-create.jpg)

![Notifikasi sebelum](audit/before-notifications.jpg)

![Pengaturan sebelum](audit/before-settings.jpg)

![Responsif 390/768/1024 sebelum](audit/before-responsive.jpg)

## Bukti screenshot sesudah

![Notifikasi sesudah](audit/after-notifications.jpg)

![Responsif sesudah](audit/after-responsive.jpg)

## Lighthouse sebelum

Dijalankan pada `https://mom.techfiqs.com/login`:

| Kategori | Skor |
|---|---:|
| Performance | 88 |
| Accessibility | 96 |
| Best Practices | 100 |
| PWA | Kategori PWA dihapus dari Lighthouse 13; manifest, service worker, ikon, theme-color diverifikasi manual |

Kegagalan aksesibilitas: kontras copyright login **4.27:1** (target 4.5:1).

## Lighthouse sesudah

Dijalankan pada `https://mom.techfiqs.com/login` setelah perbaikan:

| Kategori | Sebelum | Sesudah |
|---|---:|---:|
| Performance | 88 | 93 |
| Accessibility | 96 | 100 |
| Best Practices | 100 | 100 |
| PWA | Manual: manifest, service worker, ikon, theme-color tersedia | Manual: aset tersedia dan MIME manifest diperbaiki menjadi `application/manifest+json` |

Kontras copyright login sudah lolos; audit `color-contrast` bernilai 1 tanpa temuan.

## Perbaikan yang diterapkan pada pass ini

- Kontras copyright login diperbaiki.
- Tabel tindak lanjut diganti kartu pada layar <1280px.
- Tab scope catatan cepat dan dokumen memiliki target sentuh ≥44px di mobile.
- Empty state notifikasi mendapat CTA yang jelas.
- Token spacing dan elevation ditambahkan ke design system.
- Workspace dokumen dan catatan cepat diperlebar dan breakpoint sidebar diseragamkan.
- MIME `manifest.webmanifest` diperbaiki di nginx agar PWA valid.

## Pekerjaan lanjutan

- Refactor i18n menyeluruh untuk Quick Notes, Action Items, Settings, Create Document, dan Admin.
- Skeleton loading untuk daftar notulen dan catatan cepat.
- Audit kontras penuh pada tema terang.
- Lighthouse performance: kurangi JS/CSS yang tidak terpakai di halaman login.
- Uji keyboard dan screen reader pada mention picker, dialog hapus, dan editor tabel.
- Dokumentasikan komponen yang belum masuk katalog design system.
