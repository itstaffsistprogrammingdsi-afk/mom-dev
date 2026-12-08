# Desain: Cabang, Role Akses, dan Priority Badge

Tanggal: 2026-12-05
Status: disetujui 2026-12-05

## Tujuan

- Menambahkan entitas **Cabang** di atas Divisi. Satu cabang punya banyak divisi; satu divisi milik tepat satu cabang.
- Menambahkan role akses **Kepala Cabang** dan **SPV**, serta mengganti label **Manajer** menjadi **Manager**.
- Membatasi dokumen dan tugas berdasarkan cabang/divisi sesuai role.
- Memastikan badge prioritas tugas (Low/Medium/Urgent) tampil konsisten di halaman Tindak lanjut dan Dashboard.
- Menjadikan Role & Access sebagai matrix read-only; Super Admin mendapat CRUD Cabang dan Divisi.

## Non-goal (fase ini)

- Full RBAC dinamis (membuat role/permission baru dari UI).
- Satu user lintas beberapa cabang.
- Perubahan struktur data dokumen yang sudah ada di luar backfill cabang.

## Keputusan Pendekatan

- Cabang disimpan sebagai tabel `branches`; `divisions.branch_id` wajib diisi.
- Divisi dengan nama sama di cabang berbeda adalah baris berbeda (contoh: IT DSI dan IT Immoderma Jangli).
- Role tetap code-defined di `App\Enums\UserRole`; permission tetap di policy. CRUD role dinamis tidak dibangun sekarang.
- `users.branch_id` ditambahkan dan di-backfill dari divisi. Kepala Cabang wajib punya `branch_id`; role lain boleh null bila belum punya divisi.

## Data Model

### Tabel `branches`

- `id`
- `name` (unik)
- `slug` (unik)
- `code` (nullable, unik) — kode singkat cabang
- `address` (nullable)
- `is_active` (default true)
- `timestamps`

### Tabel `divisions`

- Tambah `branch_id` (FK `branches`, `restrictOnDelete`).
- Unique `name` diubah menjadi unik per cabang: `unique(branch_id, name)`.
- `slug` tetap unik global (prefix kode cabang bila perlu).
- Backfill: seluruh divisi lama masuk ke cabang default **DSI**. Cabang default dibuat oleh seeder/migrasi data.

### Tabel `users`

- Tambah `branch_id` (FK `branches`, `nullOnDelete`).
- Backfill dari `division.branch_id`.
- Divisi tetap disimpan di `division_id`.
- Untuk Kepala Cabang: `branch_id` wajib; `division_id` boleh null.

### Relasi

- `Branch::divisions()`, `Branch::users()`.
- `Division::branch()`.
- `User::branch()`.
- Tidak ada `branches.head_id`. Sumber kebenaran Kepala Cabang adalah user dengan role `kepala_cabang` dan `users.branch_id`; satu cabang boleh punya lebih dari satu Kepala Cabang.
- Dokumen dan action item mengambil cabang lewat `division.branch_id` (tidak didenormalisasi pada fase ini).

## Role dan Hak Akses

Enum `UserRole`:

- `super_admin` — Super Admin
- `admin` — Admin
- `kepala_cabang` — Kepala Cabang (baru)
- `manager` — Manager (label berubah dari Manajer; nilai DB tetap `manager`)
- `spv` — SPV (baru)
- `notulis` — Notulis
- `member` — Anggota
- `reader` — Pembaca

### Matriks akses

| Kemampuan | Super Admin | Admin | Kepala Cabang | Manager | SPV | Notulis | Anggota | Pembaca |
|---|---|---|---|---|---|---|---|---|
| Lihat dokumen `open` | ya | ya | ya | ya | ya | ya | ya | ya |
| Lihat dokumen `division` | semua | semua | cabangnya | divisi dikelola | divisinya | sesuai akses | sesuai akses | sesuai akses |
| Lihat dokumen `restricted`/`secret` | semua | sesuai penugasan | sesuai penugasan | sesuai penugasan | sesuai penugasan | sesuai penugasan | sesuai penugasan | sesuai penugasan |
| Buat/sunting draf | ya | ya | ya | ya | ya | ya | tidak | tidak |
| Finalkan dokumen | ya | ya | cabangnya | divisi dikelola | dokumen sendiri | sesuai policy | tidak | tidak |
| Assign tugas | semua | semua | user cabang | anggota divisi | anggota divisi | anggota divisi | diri sendiri | tidak |
| Kelola user/cabang/divisi | ya | user & divisi (bukan Super Admin) | tidak | tidak | tidak | tidak | tidak | tidak |
| Kelola topik/template/audit | ya | ya | tidak | tidak | tidak | tidak | tidak | tidak |

Catatan:

- `Kepala Cabang` dan `SPV` masuk `canWriteMinutes()`.
- `Kepala Cabang` dapat melihat seluruh divisi di cabangnya, tetapi tidak otomatis melihat dokumen `restricted`/`secret`.
- `SPV` mengikuti scope divisinya; belum ada konsep tim terpisah di data, jadi “tim” = divisi.
- Admin tetap melihat semua dokumen non-`secret` seperti sekarang. Manager tetap melihat dokumen `restricted` pada divisi yang dikelola. Matriks di atas tidak mengubah perilaku Admin/Manager yang sudah ada.
- Notulis tetap dapat menugaskan ke user yang punya akses ke dokumen (perilaku sekarang). Pembatasan baru hanya untuk Kepala Cabang dan SPV. Matrix Role & Access akan menampilkan perilaku aktual ini.
- Admin tidak dapat mengelola akun Super Admin (aturan yang sudah ada).

## Perubahan Backend

- `User`:
  - `isKepalaCabang()`, `isSpv()`, `branchId()`, `managesBranch()`.
  - `canAssignTaskTo()` diperluas: Kepala Cabang untuk user satu cabang; SPV untuk anggota divisinya.
  - `canWriteMinutes()` mencakup Kepala Cabang dan SPV.
  - `isManager()` tetap; label saja yang berubah.
- `Meeting::scopeVisibleTo()`:
  - Kepala Cabang: dokumen `open` + dokumen cabangnya (`division.branch_id`), ditambah akses eksplisit (creator/participant/admin/tag/PIC).
  - SPV: dokumen `open` + dokumen divisinya, ditambah akses eksplisit.
  - `restricted`/`secret` tetap hanya lewat akses eksplisit.
- `ActionItem` visibility mengikuti visibilitas meeting + PIC.
- `MeetingPolicy`:
  - Update/finalize: Kepala Cabang untuk dokumen cabangnya; SPV untuk dokumen yang ia buat atau di divisinya sesuai `canWriteMinutes`.
  - Share/changeConfidentiality: Kepala Cabang untuk dokumen cabang; SPV tetap konservatif (dokumen sendiri).
  - Lock/unlock/delete tetap Admin/Super Admin.
- Validasi user:
  - Role baru masuk `Rule::enum`.
  - `branch_id` wajib untuk `kepala_cabang`.
  - `division_id` harus milik `branch_id` yang dipilih.
  - Admin biasa tidak dapat membuat/mengubah Super Admin.

## Perubahan UI

- **Admin > Cabang** (baru): daftar, tambah, sunting, nonaktifkan/hapus.
  - Super Admin: CRUD penuh.
  - Admin: lihat saja.
  - Hapus ditolak bila masih punya divisi/user.
- **Admin > Divisi**: tambah pilihan cabang, sunting, hapus (dengan validasi), filter per cabang.
  - Super Admin dan Admin dapat mengelola divisi (mempertahankan kemampuan Admin yang sudah ada).
  - CRUD Cabang tetap khusus Super Admin.
- **Admin > Pengguna**: pilihan cabang, filter cabang, validasi divisi sesuai cabang; role baru muncul di dropdown.
- **Role & Access**: role baru muncul di kartu dan matrix; tetap read-only dengan catatan bahwa permission melekat di kode.
- **RoleBadge**: selalu menampilkan label role; job title ditampilkan sebagai teks/badge terpisah agar Kepala Cabang/Manager/SPV terlihat.
- **PriorityBadge**:
  - Tetap memakai `low`/`medium`/`urgent`.
  - Tampil di semua daftar tugas: `/tugas` (tabel + kartu), Dashboard “Tindak lanjut saya”, Dashboard “Perlu tindakan” untuk item tugas, dan detail notulen.
  - Urutan tugas tetap Urgent → Medium → Low, lalu tenggat.

## Aturan Scope Tambahan

- **Dokumen cabang** ditentukan dari `meetings.division_id -> divisions.branch_id`, bukan dari tag divisi. Tag divisi tetap menjadi jalur akses eksplisit untuk anggota divisi yang ditandai, tetapi tidak otomatis membuka dokumen lintas cabang bagi Kepala Cabang.
- Dokumen `division` dengan `division_id = null` hanya terlihat lewat akses eksplisit (creator/participant/admin/tag orang/PIC), bukan otomatis oleh Kepala Cabang/SPV.
- **Pembuatan dokumen** dibatasi: Manager hanya divisi yang dikelola (perilaku sekarang), Kepala Cabang hanya divisi di cabangnya, SPV hanya divisinya. Bila user tidak memilih divisi, default ke divisinya; Kepala Cabang memilih dari divisi cabangnya.
- **Assignment**: Admin/Super Admin ke siapa pun; Kepala Cabang ke user aktif di cabangnya; Manager ke anggota divisi yang dikelola; SPV ke anggota divisinya; user lain mengikuti perilaku sekarang.
- **Invariant user**: untuk user yang punya divisi, `users.branch_id` harus sama dengan `divisions.branch_id`. Jika `division_id` berubah, `branch_id` ikut berubah lewat controller/observer. Kepala Cabang wajib punya `branch_id` dan boleh tanpa divisi.
- **Divisi pindah cabang**: user pada divisi tersebut ikut pindah `branch_id`; dokumen ikut karena scope dihitung dari divisi. Aksi ini hanya untuk Super Admin dan dicatat di audit log.
- **Kepala divisi** harus user aktif di cabang yang sama dengan divisinya. Manager lintas cabang tidak diizinkan pada fase ini agar batas cabang tidak bocor.
- **Tracko import**: divisi/user baru dari Tracko masuk ke cabang default dari config (`TRACKO_DEFAULT_BRANCH`, default `dsi`). Resolusi nama divisi dilakukan di dalam cabang tersebut; jika tidak ditemukan, dibuat di cabang default.
- **Deaktivasi cabang** (`is_active = false`): cabang hilang dari pilihan pembuatan dokumen/user baru, dan semua user cabang tersebut tidak dapat membuat dokumen/tugas baru. Dokumen lama tetap dapat dibaca sesuai akses. Menghapus cabang/divisi hanya boleh bila tidak ada user, dokumen, tugas, atau referensi lain; jika ada, gunakan deaktivasi.

## Keputusan Keamanan yang Disetujui

1. Dokumen milik Cabang A yang di-tag ke divisi di Cabang B **tidak** otomatis terlihat oleh Kepala Cabang B. Akses hanya lewat peserta/admin/tag orang/PIC.
2. Manager **tidak** boleh menjadi kepala divisi di cabang yang berbeda dari cabang utamanya.
3. Saat cabang dinonaktifkan, user **tetap bisa membaca** dokumen lama; hanya pembuatan dokumen/tugas baru yang diblokir.

## Migrasi dan Backfill

1. Buat tabel `branches`; seed cabang `DSI`.
2. Tambah `divisions.branch_id` nullable, backfill ke DSI, lalu ubah menjadi wajib.
3. Ganti unique nama divisi menjadi per cabang.
4. Tambah `users.branch_id`, backfill dari divisi.
5. Update seeder: cabang DSI + Immoderma Jangli, divisi contoh, user contoh dengan role baru.
6. Tidak ada penghapusan data lama.

## Testing

- Feature test:
  - Kepala Cabang hanya melihat dokumen cabangnya.
  - SPV hanya melihat dokumen divisinya.
  - Manager tetap seperti sekarang.
  - Dokumen `secret` tidak bocor ke Kepala Cabang/SPV.
  - Assign tugas dibatasi cabang/divisi.
  - CRUD cabang/divisi dan validasi hapus.
  - Validasi role/user (branch wajib untuk Kepala Cabang, divisi harus satu cabang).
- Unit test enum/label.
- Regression: seluruh 206 test yang ada harus tetap lulus.
- Verifikasi: `npm run typecheck`, `npm run build`, `php artisan test`.

## Rollout

- Jalankan migrasi + seeder cabang di lokal.
- Assign divisi lama ke cabang DSI.
- Assign Kepala Cabang lewat menu Pengguna.
- Setelah lolos test, baru deploy.

## Pertanyaan yang Sudah Dijawab

- Cabang berbeda dari divisi; satu cabang punya banyak divisi.
- Manager adalah rename dari Manajer, bukan role baru.
- Role untuk membatasi akses, bukan sekadar badge.
- CRUD role dinamis tidak termasuk fase ini.
