# Desain Perbaikan Pembuatan Dokumen, Autosave, dan Editor MoM

**Tanggal:** 24 Desember 2026  
**Status:** Menunggu persetujuan

## Intent

Memperbaiki alur kerja pembuatan dokumen dan catatan agar pengguna tidak
bingung antara membuat, menyimpan draf, dan menyunting. Dokumen/catatan dibuat
sekali sebagai record awal, kemudian perubahan berikutnya disimpan otomatis.
Perbaikan ini juga menutup celah akses Super Admin, membuat notifikasi lebih
cepat terlihat, memperjelas pemilihan notulis/approver, dan membuat editor sheet
lebih praktis digunakan.

## Goals

- Super Admin selalu memiliki akses penuh tanpa perlu konfigurasi izin turunan
  atau scope cabang/divisi.
- Badge/jumlah notifikasi segera diperbarui setelah notifikasi tersedia.
- Tombol awal memakai label `Buat dokumen` atau `Buat catatan`; tidak ada tombol
  manual `Simpan draf`/`Simpan` pada editor setelah record dibuat.
- Perubahan pada dokumen dan catatan disimpan otomatis dengan indikator status.
- Semua template aktif yang tersedia dapat dicari dan dipilih, bukan hanya
  template default.
- Pengguna dapat menambah beberapa baris sheet sekaligus dan menambah satu
  baris melalui ikon `+` di kanan bawah tabel.
- Notulis dan approver dapat dipilih dari akun pengguna aktif.
- Bagian persetujuan menampilkan nama dan jabatan.
- Daftar peserta tidak menampilkan ringkasan pilihan yang duplikat dengan daftar
  checkbox.
- Enkripsi tidak ditawarkan pada saat pembuatan dokumen.

## Non-goals

- Tidak menghapus status database `draft`; status tersebut tetap diperlukan
  untuk autosave, akses, finalisasi, dan pemulihan data.
- Tidak menghapus dukungan backend untuk dokumen lama yang sudah terenkripsi.
  Enkripsi baru tidak diaktifkan dari form pembuatan pada rilis ini.
- Tidak mengubah aturan kerahasiaan, approval, finalisasi, atau policy akses
  dokumen.
- Tidak mengubah editor Tiptap/Yjs atau mengganti stack Laravel, Inertia, Vue,
  dan TypeScript.
- Tidak membuat alur multi-approver baru pada form pembuatan. Alur approval
  berurutan/paralel yang sudah ada tetap digunakan saat finalisasi atau
  konfigurasi approval.

## Constraints and current state

- `User::hasPermission()` sudah mengembalikan `true` untuk Super Admin, tetapi
  form admin masih menampilkan field cabang/divisi dan perlu normalisasi scope
  di server.
- `Meetings/Edit.vue` sudah mempunyai autosave dengan debounce dan indikator
  status. `Meetings/Create.vue` masih mengirim satu form melalui tombol
  `Simpan draf`.
- Quick Note hanya mempunyai endpoint simpan penuh dan belum memiliki endpoint
  autosave.
- `MeetingTemplateSeeder` sudah menyediakan 17 template aktif. Pemilih template
  perlu memastikan seluruh data aktif terlihat dan mudah dicari.
- `MinutesSheet.vue` sudah dapat menambah satu baris melalui `addRow()`, tetapi
  belum menerima jumlah baris dan belum memiliki kontrol `+` di kanan bawah.
- Meeting menyimpan `notetaker_name`, sementara `approver_id` sudah tersedia.
  Identitas notulis perlu disimpan agar jabatan dapat ditampilkan secara
  konsisten.
- Notifikasi saat ini diarahkan ke queue `notifications`, sedangkan command
  development mendengarkan queue default. Count unread juga dicache 15 detik
  dan layout tidak melakukan polling.

## Approaches

### A. Buat record awal lalu autosave — dipilih

Tombol `Buat dokumen`/`Buat catatan` mengirim form awal yang diperlukan,
membuat record berstatus draft, lalu mengarahkan pengguna ke editor. Setelah
itu editor memakai autosave dan tidak menyediakan tombol simpan manual.

Pendekatan ini dipilih karena pola autosave Meeting sudah tersedia, paling
aman terhadap kehilangan data, dan tidak memerlukan penyimpanan sementara
berbasis browser.

### B. Autosave lokal sebelum membuat record

Form disimpan di local storage dan record server baru dibuat setelah pengguna
mengisi atau meninggalkan halaman. Pendekatan ini mengurangi record kosong,
tetapi lebih rentan terhadap pembersihan browser, membutuhkan sinkronisasi
offline, dan tidak sejalan dengan editor Meeting yang sudah ada.

### C. Tetap menyimpan form penuh dengan tombol simpan

Hanya mengganti label dan menambah autosave setelah submit. Ini paling kecil
perubahannya, tetapi masih mempertahankan kebingungan utama antara membuat
dokumen dan menyimpan draf, sehingga tidak dipilih.

## Proposed design

### 1. Akses Super Admin

- Form admin menggunakan role yang dipilih sebagai sumber kebenaran.
- Saat base role adalah `super_admin`, field cabang dan divisi disembunyikan
  atau dinonaktifkan dan nilainya dikirim sebagai `null`.
- Server menormalkan `branch_id` dan `division_id` menjadi `null` untuk akun
  Super Admin. Validasi scope role lain tetap berlaku.
- Permission Super Admin tetap penuh meskipun row role system atau data
  permission-nya tidak lengkap. Role system Super Admin tetap tidak dapat
  diedit permission-nya.
- Tambahkan regression test untuk pembuatan/perubahan akun Super Admin tanpa
  cabang/divisi dan akses endpoint admin/dokumen.

### 2. Notifikasi yang cepat dan konsisten

- Queue notifikasi memakai konfigurasi `NOTIFICATION_QUEUE` dengan default
  `default`, atau worker development secara eksplisit mendengarkan
  `default,notifications`. Tujuannya agar job notifikasi tidak tertahan di
  queue yang tidak diproses.
- Count unread pada shared Inertia data tidak memakai cache 15 detik.
- Tambahkan endpoint ringan `GET /notifikasi/unread-count` yang mengembalikan
  `{ unread: number }`.
- Tambahkan composable count bersama yang:
  - mengambil nilai awal dari shared props;
  - polling setiap 10 detik saat tab terlihat;
  - berhenti saat tab disembunyikan;
  - memperbarui count setelah navigasi Inertia atau mark-read.
- Daftar notifikasi tetap mengambil data dari endpoint halaman yang ada.
  Polling count tidak menggantikan pagination.
- Tambahkan test endpoint count, cache/stale-count regression, dan memastikan
  queue notifikasi memakai queue yang diproses.

### 3. Alur buat dokumen dan autosave Meeting

- Tombol pada `Meetings/Create.vue` diubah dari `Simpan draf` menjadi
  `Buat dokumen`.
- Submit awal tetap menyimpan metadata, template, peserta, dan content awal
  agar dokumen tidak kehilangan konfigurasi yang dipilih.
- Setelah berhasil, redirect menuju `Meetings/Edit.vue`.
- Pada editor, autosave yang sudah ada menjadi satu-satunya mekanisme simpan.
  Tombol `Selesai`/simpan manual dihapus atau diganti aksi non-simpan seperti
  `Lihat dokumen`; finalisasi tetap dilakukan dari halaman detail.
- Status autosave, offline, conflict, dan revision tetap dipertahankan.
- Field notulis/approver dipersistenkan pada submit awal dan ikut autosave
  ketika diubah.

### 4. Alur buat catatan dan autosave Quick Note

- Tombol awal memakai `Buat catatan`. Request awal dapat membuka editor setelah
  record dibuat menggunakan flag `open_editor`, tanpa mengubah perilaku endpoint
  lama yang masih mengarahkan ke halaman detail.
- `QuickNoteComposer` pada halaman edit mendapatkan state `saving`, `saved`,
  `error`, dan `offline` dengan debounce yang konsisten dengan editor Meeting.
- Tambahkan endpoint `quick-notes/{quickNote}/autosave` untuk title,
  confidentiality, content, mentions, response hours, dan foto baru.
- Logika persistensi update dipisahkan agar endpoint autosave dan update
  penuh memakai sanitasi content, sinkronisasi mention, penggantian blob image,
  serta notifikasi yang sama.
- Tombol `Simpan perubahan`/`Simpan Quick Note` dihapus dari editor.
  Tombol batal/kembali tetap ada.
- Submit awal tetap dibutuhkan sebagai aksi `Buat catatan` untuk membuat record
  pertama; setelah itu pengguna tidak perlu menekan simpan lagi.

### 5. Template

- Pemilih template pada pembuatan dokumen diubah menjadi panel yang menampilkan
  seluruh template aktif, dengan pencarian dan filter jenis dokumen.
- Opsi tanpa template diberi label jelas sebagai dokumen kosong/default.
- Penerapan template yang mengganti content yang sudah diubah tetap meminta
  konfirmasi seperti perilaku yang sudah ada.
- Seeder template tetap idempotent dan seluruh template aktif dikirim ke
  halaman create. Tambahkan test Inertia untuk memastikan lebih dari satu
  template dan lintas jenis dokumen tersedia.

### 6. Sheet: jumlah baris dan ikon `+`

- Kontrol sheet menampilkan input jumlah baris, dengan batas valid 1–50, dan
  aksi `Tambah baris`.
- `addRow(count)` menambahkan count baris kosong sekaligus serta
  mempertahankan block ID dan sinkronisasi content.
- Ikon `+` ditempatkan pada kontrol sel kanan bawah setelah baris terakhir.
  Satu klik menambah satu baris, lalu fokus dapat diarahkan ke sel pertama
  baris baru.
- Tombol hapus baris terakhir tetap dipertahankan dengan batas minimal satu
  baris.
- Tambahkan test komponen atau pemeriksaan typecheck/build untuk jumlah baris,
  batas input, dan sinkronisasi JSON content.

### 7. Notulis, approver, jabatan, dan peserta

- Tambahkan `notetaker_id` nullable pada meetings, dengan foreign key
  `users.id`, `nullOnDelete`, dan fallback ke `notetaker_name` untuk data lama.
- Form create/edit memakai pilihan akun aktif untuk notulis. Server menyimpan
  `notetaker_id` dan snapshot `notetaker_name`.
- Form create/edit memakai pilihan akun eligible approver. Nilai disimpan ke
  `approver_id`; approval rows tetap dibuat oleh alur finalisasi/configuration
  yang sudah ada.
- Payload meeting memuat `notetaker` dan `approver` dengan `name` serta
  `job_title` bila tersedia.
- `SignatureBlock`, export PDF, dan export Word menampilkan:

  ```text
  Dibuat Oleh
  Nama Notulis
  Jabatan

  Disetujui Oleh
  Nama Approver
  Jabatan
  ```

- Pada panel peserta saat create, ringkasan “Peserta terpilih” yang berada di
  atas daftar checkbox dihapus. Header panel tetap menampilkan jumlah terpilih;
  daftar checkbox menjadi satu-satunya daftar pemilihan agar tidak ambigu.

### 8. Enkripsi

- Hapus `E2eCreateFields` dan logika pemilihan enkripsi dari UI pembuatan baru.
- Pertahankan kolom, validasi, halaman unlock, dan dukungan edit untuk dokumen
  lama yang sudah terenkripsi agar kompatibilitas tidak rusak.
- Aktivasi enkripsi pada alur berbagi tidak dibuat dalam perubahan ini; dapat
  menjadi pekerjaan lanjutan ketika kebutuhan berbagi ditentukan.

### 9. Copy dan label

- `/notulen/buat`: action utama `Buat dokumen`.
- `/quick-notes/buat`: action awal `Buat catatan`.
- Editor Meeting dan Quick Note menampilkan status `Tersimpan otomatis`,
  `Menyimpan...`, `Offline`, atau `Gagal menyimpan`.
- Teks yang masih menyebut `Simpan draf` hanya dipertahankan pada konteks
  riwayat/teknis, bukan sebagai action utama pengguna.

## Files and layers expected to change

- **Backend:** `MeetingController`, `QuickNoteController`, notification
  controller/shared middleware, admin user controller, `Meeting`/`QuickNote`
  models, migration notetaker, notification queue configuration, exports,
  routes, and focused feature tests.
- **Frontend:** Meeting create/edit, Quick Note composer/create/edit,
  notification composable/header/sidebar, template picker, participant panel,
  `MinutesSheet`, `SignatureBlock`, related types, and Indonesian/English
  locale strings.
- **No broad refactor:** existing access projection, approval service,
  encryption compatibility, and collaboration service stay in place.

## Verification criteria

- Super Admin dapat dibuat/diperbarui tanpa cabang/divisi dan tetap dapat
  membuka seluruh area admin serta dokumen rahasia.
- Count notifikasi berubah maksimal satu interval polling setelah job selesai,
  tanpa menunggu cache 15 detik atau navigasi manual.
- Setelah klik `Buat dokumen`, pengguna berada di editor dan perubahan judul,
  metadata, serta content tersimpan tanpa tombol simpan manual.
- Setelah klik `Buat catatan`, editor Quick Note autosave title/content,
  mention, respons, dan foto.
- Pemilih template menampilkan seluruh template aktif lintas jenis.
- Tambah 5 baris menghasilkan 5 baris baru; ikon `+` menghasilkan satu baris.
- Notulis dan approver yang dipilih tampil bersama jabatan pada dokumen dan
  export.
- Peserta tidak tampil dalam dua daftar pilihan yang membingungkan.
- Form create tidak lagi menampilkan opsi enkripsi; dokumen terenkripsi lama
  tetap dapat dibuka dan diedit.
- `php artisan test`, `npm run typecheck`, `npm run build`, dan
  `npm run format:check` lulus.
