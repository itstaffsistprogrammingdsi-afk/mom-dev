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
| Settings, Action Items, Create Document, Admin | Judul dan navigasi Inggris, tetapi label form dan aksi Indonesia dalam satu layar | Pengguna bingung, terasa tidak selesai, dan kepercayaan turun | Kritis | Pindahkan seluruh string ke namespace i18n; tambahkan keys ID/EN; jangan hardcode teks baru | Selesai |
| Quick Notes (list, create, edit, detail) | Seluruh halaman dan composer hardcoded Indonesia; pengalih bahasa tidak berpengaruh | Pengguna Inggris tidak bisa memakai fitur dalam bahasanya | Kritis | Tambahkan namespace `quickNotes`; refactor semua teks ke `t()`; uji kedua locale | Selesai |
| Admin (Divisions, Users, Roles, Templates, Topics, Audit) | Sebagian besar teks dan pesan validasi hardcoded Indonesia | Pengalaman admin tidak konsisten dengan halaman lain | Tinggi | Terapkan pola i18n yang sama; prioritas setelah modul inti | Selesai |
| Auth (daftar, lupa sandi, reset, verifikasi, konfirmasi) | Halaman selain login masih hardcoded Indonesia | Pengguna Inggris tidak dapat menyelesaikan alur akun | Tinggi | Tambahkan keys `auth.*`; gunakan `useI18n()` di semua halaman auth | Selesai |
| Dokumen detail, topik, terkait saya, orang, divisi | Label, empty state, dialog, dan toast masih Indonesia | Navigasi dan aksi terasa campur bahasa | Tinggi | Refactor ke `t()`; tambahkan keys untuk dialog, toast, dan AI summary | Selesai |
| Komponen global (editor, command palette, pintasan, tanda tangan, Tracko, notifikasi) | Teks dan aria-label hardcoded Indonesia | Pengguna Inggris masih melihat Indonesia di komponen inti | Tinggi | Refactor komponen ke `t()`; pastikan aria-label juga diterjemahkan | Selesai |
| Tindak lanjut (768–1535px) | Tabel 8 kolom dipaksakan; kolom status dan Tracko terpotong | Aksi utama sulit ditemukan di tablet | Tinggi | Tampilkan kartu sampai `2xl`; tabel hanya ≥1536px | Selesai |
| Notifikasi (kosong) | Empty state besar tanpa aksi, hanya teks | Pengguna tidak tahu cara mengatur atau kembali | Sedang | Tambahkan CTA “Atur notifikasi” dan “Kembali ke dashboard” | Selesai |
| Login | Copyright `© 2026 Meet-Go` kontras 4.27:1 | Gagal WCAG AA untuk teks kecil | Sedang | Gunakan warna muted yang lebih gelap | Selesai |
| Quick Notes & Documents scope tabs (mobile) | Tinggi tombol 36px | Target sentuh di bawah 44px, rawan salah tekan | Sedang | `min-h-11` pada mobile, kembali 36px di desktop | Selesai |
| Layout antarhalaman | Lebar konten 1152 / 1280 / 1440 / 1800px tanpa aturan | Halaman terasa berpindah-pindah dan ruang terbuang | Sedang | Gunakan aturan tetap: 1800 workspace/editor, 1440 dashboard, 1280 daftar, 1152 topik | Selesai |
| Daftar notulen / catatan cepat | Loading state tidak konsisten; sebagian memakai skeleton, sebagian progress bar Inertia | Persepsi kecepatan berbeda-beda | Rendah | Standarkan skeleton daftar dan editor | Selesai |
| Semua halaman | Beberapa label kecil 11px dan meta bertumpuk | Sulit dibaca di layar terang dan HP | Rendah | Naikkan meta penting ke 12px, pertahankan 11px hanya untuk badge/meta sekunder | Selesai |
| Navigasi bawah mobile | Label “Quick notes” terpotong menjadi “Quick not…” pada 360px | Label navigasi tidak terbaca | Sedang | Gunakan label pendek “Catatan” / “Notes” khusus bottom nav | Selesai |
| Tabel pengguna admin (mobile) | Tabel 820px hanya bisa digeser horizontal | Sulit mengubah peran/divisi dari HP | Sedang | Tampilkan kartu pengguna di bawah `md` | Selesai |
| Tabel admin lainnya (mobile) | Divisi, topik, template, dan audit hanya bisa digeser horizontal | Admin sulit memindai data dari HP | Sedang | Tampilkan kartu data di bawah `md` | Selesai |
| Loading daftar catatan dan tugas | Tidak ada skeleton saat filter dimuat | Layar terasa membeku | Rendah | Skeleton 3 baris saat `router.get` berjalan | Selesai |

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

![Catatan cepat EN](audit/after-quick-notes-en.jpg)

![Tindak lanjut EN](audit/after-tasks-en.jpg)

![Detail dokumen EN](audit/after-document-detail-en.jpg)

![Pengaturan EN](audit/after-settings-en.jpg)

![Pengguna admin EN](audit/after-admin-users-en.jpg)

![Mobile EN](audit/after-mobile-en.jpg)

![Admin mobile EN](audit/after-admin-mobile-en.jpg)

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
| Performance | 88 | 98 |
| Accessibility | 96 | 100 |
| Best Practices | 100 | 100 |
| PWA | Manual: manifest, service worker, ikon, theme-color tersedia | Manual: aset tersedia dan MIME manifest diperbaiki menjadi `application/manifest+json` |

Kontras copyright login sudah lolos; audit `color-contrast` bernilai 1 tanpa temuan. Skor akhir diukur ulang setelah perbaikan MIME aset nginx, HTTP/2, cache immutable, pemisahan chunk pemilih tema/bahasa, dan lazy-load locale Inggris: performa **98** (stabil pada dua run berturut-turut), aksesibilitas 100.

## Perbaikan yang diterapkan pada pass ini

### Pass 1 — visual dan aksesibilitas

- Kontras copyright login diperbaiki.
- Tabel tindak lanjut diganti kartu pada layar <1280px.
- Tab scope catatan cepat dan dokumen memiliki target sentuh ≥44px di mobile.
- Empty state notifikasi mendapat CTA yang jelas.
- Token spacing dan elevation ditambahkan ke design system.
- Workspace dokumen dan catatan cepat diperlebar dan breakpoint sidebar diseragamkan.
- MIME `manifest.webmanifest` diperbaiki di nginx agar PWA valid.

### Pass 2 — internasionalisasi penuh

- Namespace baru `quickNotes` (ID/EN) untuk daftar, composer, detail, dialog respons, dan chip mention.
- Seluruh teks Action Items, dialog feedback, dan status massal dipindahkan ke i18n.
- Settings (profil, kata sandi, 2FA, notifikasi) dan seluruh halaman auth diterjemahkan.
- Dokumen (buat, sunting, daftar, detail), AI summary, keputusan, tindak lanjut, lampiran, versi, dan dialog bagikan diterjemahkan.
- Admin (pengguna, divisi, peran, topik, template, audit) diterjemahkan.
- Komponen global: editor, command palette, pintasan keyboard, tanda tangan, foto, Tracko, avatar, pagination, toast, dan skeleton.
- Halaman error 403/404/500 mengikuti locale aktif.
- Perbaikan `@` pada pesan vue-i18n agar placeholder email dan mention tidak memicu parse error.
- Label bottom nav dipendekkan agar tidak terpotong di 360px.
- Tabel pengguna, divisi, topik, template, dan audit berubah menjadi kartu di bawah `md`.
- Skeleton loading ditambahkan untuk daftar catatan cepat dan tindak lanjut.
- Label `sr-only` pada sidebar, dialog, sheet, dan breadcrumb ikut diterjemahkan.
- Uji keyboard mention picker: `@`, panah bawah, Enter berhasil memilih orang.
- Uji keyboard dialog: Escape menutup dialog dan fokus kembali ke halaman.
- Uji keyboard editor tabel: Tab berpindah kolom (1 → 2), Enter berpindah baris (2 → 3).
- Audit aksesibilitas Lighthouse: **100** untuk dashboard, dokumen, detail dokumen, tindak lanjut, catatan cepat, pengguna admin, dan pengaturan pada tema terang maupun gelap.
- Pemilih tema dan bahasa memakai kontrol native sehingga chunk login turun dari sekitar 115 KB menjadi 5 KB.
- Cookie `locale` dikecualikan dari enkripsi Laravel agar pilihan bahasa tamu benar-benar diingat server.
- Nginx memakai HTTP/2 dan `Cache-Control: public, max-age=31536000, immutable` untuk aset `/build/`.
- Bundle locale Inggris dipisah dan dimuat hanya saat dibutuhkan: app chunk turun dari 382 KB menjadi 339 KB, dengan chunk `en` 39 KB yang tidak dimuat pengguna Indonesia.
- Aplikasi menunggu locale aktif siap sebelum mount, sehingga tidak ada flash kunci terjemahan.

## Verifikasi aksesibilitas

Lighthouse aksesibilitas dijalankan pada aplikasi lokal setelah login:

| Halaman | Tema terang | Tema gelap |
|---|---:|---:|
| Dashboard | 100 | 100 |
| Daftar dokumen | 100 | — |
| Detail dokumen | 100 | 100 |
| Tindak lanjut | 100 | 100 |
| Catatan cepat | 100 | 100 |
| Pengguna admin | 100 | 100 |
| Pengaturan profil | 100 | — |

## Keputusan desain

- **Bahasa konten dokumen tetap Indonesia.** UI, tombol, navigasi, dan pesan sistem mengikuti locale pengguna, tetapi isi dokumen resmi, template, dan header tabel notulen tetap dalam bahasa dokumen organisasi. Ini mencegah dokumen resmi berubah bahasa saat pengguna berganti locale. Dokumen baru mengikuti template; dokumen lama mempertahankan bahasa saat disimpan.
- **Audit log lama tetap menampilkan deskripsi aslinya.** Deskripsi tersimpan sebagai teks bebas di database; menerjemahkan ulang akan mengubah makna historis.
- **Aset build di-cache permanen.** Nginx memakai `Cache-Control: public, max-age=31536000, immutable` untuk `/build/` dan HTTP/2 diaktifkan. Nama file ber-hash membuat cache aman.
- **Lebar halaman mengikuti jenis tugas.** Workspace/editor 1800px, dashboard 1440px, daftar 1280px, dan jelajah topik 1152px. Perbedaan ini disengaja: editor butuh ruang, daftar butuh fokus, dan topik bersifat eksploratif.

## Pekerjaan lanjutan

- Pertimbangkan virtualisasi daftar bila jumlah dokumen sudah sangat besar.
- Audit berkala aksesibilitas saat menambah komponen baru.
- Jalankan Lighthouse performance pada halaman dalam aplikasi (bukan hanya login) bila ingin mengukur dampak editor dan tabel.
