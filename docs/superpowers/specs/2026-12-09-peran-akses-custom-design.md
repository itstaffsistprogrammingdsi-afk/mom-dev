# Peran & Akses Custom (Hybrid RBAC) — Design

Tanggal: 2026-12-09
Baseline kode: `origin/main` @ `8c3f567` (sama dengan production)

## Intent

Super Admin dapat membuat, mengubah, dan menghapus peran sendiri, lalu mengatur
izin setiap peran. Perilaku cabang/divisi yang sudah ada harus tetap berjalan,
dan user lama tidak kehilangan akses saat migrasi.

## Kenapa

Saat ini peran terkunci pada enum 8 nilai (`super_admin`, `admin`,
`kepala_cabang`, `manager`, `spv`, `notulis`, `member`, `reader`). Halaman
`/admin/peran` hanya menampilkan kartu dan matriks kemampuan yang di-hardcode
di Vue. Untuk menambah peran seperti "Auditor" atau "Admin Cabang", atau
mengubah izin satu peran, harus mengubah kode dan deploy ulang.

## Goals

- CRUD peran custom dari halaman Peran & Akses.
- Matriks izin dapat diubah per peran.
- User dapat diberi peran custom.
- Perilaku default 8 peran lama tetap sama setelah migrasi.
- Scope cabang/divisi tetap bekerja untuk peran custom.
- Super Admin tidak bisa kehilangan akses; area admin tidak bisa dibuka oleh
  basis peran non-admin.
- Navigasi dan tombol aksi utama mengikuti izin peran.
- `meetings.view` dan `notifications.receive` tetap baseline pada v1; yang
  dapat dikustomisasi adalah aksi dan modul, bukan hilangnya akses lihat.

## Non-goals

- Scope bebas per peran (mis. "hanya cabang A dan divisi B"). Scope mengikuti
  basis peran.
- Override izin per user.
- Mengganti nama/slug peran sistem.
- Menerjemahkan label izin ke English pada iterasi ini (label mengikuti bahasa
  yang dipakai halaman admin saat ini).
- Menghapus atau menulis ulang seluruh policy menjadi RBAC penuh.
- Mencabut akses lihat dokumen/notifikasi melalui peran pada v1; keduanya tetap
  baseline dan mengikuti aturan visibilitas/preferensi yang sudah ada.
- Mengubah branch CRUD menjadi izin yang dapat dikonfigurasi; branch tetap
  Super Admin-only seperti sekarang.

## Approaches

1. **Matriks izin saja, 8 peran tetap.** Cepat, tetapi tidak memenuhi kebutuhan
   CRUD/custom role.
2. **Hybrid role + base scope (dipilih).** Tabel `roles` menyimpan peran sistem
   dan custom. Setiap peran punya `base_role` untuk scope, dan daftar izin
   sendiri. User punya `role_id`, sementara kolom `role` tetap menyimpan basis
   peran agar kode lama dan test tetap kompatibel.
3. **RBAC penuh.** Semua scope dan izin menjadi data; policy ditulis ulang.
   Terlalu besar dan berisiko untuk kebutuhan saat ini.

Opsi 2 dipilih karena memberi CRUD dan kustomisasi izin tanpa mengganti seluruh
model akses yang sudah teruji.

## Model Data

### Tabel `roles`

| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint PK | |
| `name` | string 100 | Nama tampilan, mis. "Auditor" |
| `slug` | string 100 unique | Dibuat dari nama, tidak diubah setelah dibuat |
| `description` | text nullable | Penjelasan singkat |
| `base_role` | string 32 | Salah satu nilai `UserRole`; menentukan scope |
| `permissions` | json | Array key izin |
| `is_system` | boolean default false | 8 peran bawaan |
| `created_at`, `updated_at` | timestamp | |

Index: `base_role`, `is_system`.

### Tabel `users`

- Tambah `role_id` bigint nullable, FK ke `roles.id`, `restrictOnDelete`.
- Kolom `role` (enum) **tetap ada** dan tetap menjadi sumber kebenaran untuk
  `isAdmin()`, `isManager()`, `isKepalaCabang()`, `isSpv()`, dan scope.
- Saat user disimpan dengan role custom: `role_id` = id role, `role` =
  `role.base_role`.
- User lama di-backfill: `role_id` = id peran sistem yang slug-nya sama dengan
  `role`.

### Model `Role`

- Cast: `base_role` => `UserRole::class`, `permissions` => `array`,
  `is_system` => `boolean`.
- Relasi `users()`.
- Helper `hasPermission(string $permission): bool`.
- Helper `defaultPermissions(UserRole $base): array`.

### Model `User`

- Tambah fillable `role_id`, relasi `roleModel()`.
- `hasPermission(string $permission): bool`:
  - `meetings.view` dan `notifications.receive` selalu `true` pada v1.
  - Super Admin selalu `true`.
  - Jika `role_id` ada dan role ditemukan, cek `role.permissions`.
  - Jika `role_id` null, resolve peran sistem yang tersimpan lewat
    `Role::forBase($this->role)` (bukan hardcoded default), supaya perubahan
    izin peran sistem tetap berlaku untuk user lama.
- `permissionList(): array` untuk Inertia.
- `canWriteMinutes()` menjadi `hasPermission(Permission::MeetingsCreate)`.
- `isAdmin()`, `isManager()`, `isKepalaCabang()`, `isSpv()` tetap berbasis
  `$this->role` (base role).
- Hook `saving`: jika `role_id` diisi, sinkronkan `role` dari
  `roleModel.base_role`; jika `role_id` kosong dan `role` diisi, isi `role_id`
  dari peran sistem (`Role::forBase`).
- Semua jalur pembuatan user (registrasi, Google auto-provision, import Tracko,
  seeder, factory) harus menghasilkan `role_id` yang konsisten. Factory cukup
  mengisi `role`; hook `saving` akan mengisi `role_id`.

## Daftar Izin

Izin disimpan sebagai string key. Label dan grup dikirim dari backend agar UI
tidak menyalin daftar.

| Key | Label | Grup |
|---|---|---|
| `meetings.view` | Melihat dashboard dan dokumen sesuai hak akses | Dokumen |
| `meetings.create` | Membuat dan menyunting draf dokumen | Dokumen |
| `meetings.finalize` | Memfinalkan dokumen | Dokumen |
| `meetings.update_final` | Menyunting dokumen setelah final | Dokumen |
| `meetings.update_managed` | Menyunting dokumen pada cabang/divisi yang dikelola | Dokumen |
| `meetings.lock` | Mengunci dan membuka kunci dokumen | Dokumen |
| `meetings.share` | Membagikan dokumen | Dokumen |
| `meetings.change_confidentiality` | Mengubah tingkat kerahasiaan dokumen | Dokumen |
| `meetings.delete` | Menghapus dokumen | Dokumen |
| `meetings.ai` | Menjalankan resume AI dan menerapkannya | Dokumen |
| `meetings.push_tracko` | Mengirim dokumen/tugas ke Tracko | Dokumen |
| `action_items.manage` | Mengelola tindak lanjut pada dokumen | Tugas |
| `tasks.assign_all` | Memberi tugas ke seluruh pengguna dalam scope | Tugas |
| `tasks.assign_division` | Memberi tugas ke anggota cabang/divisi sendiri | Tugas |
| `tasks.update_own` | Memperbarui status tugas sendiri sebagai PIC | Tugas |
| `quick_notes.create` | Membuat catatan cepat | Catatan Cepat |
| `quick_notes.manage_all` | Mengelola semua catatan cepat | Catatan Cepat |
| `admin.manage` | Mengelola pengguna, divisi, topik, dan template | Administrasi |
| `admin.audit` | Melihat audit log | Administrasi |
| `admin.roles` | Mengelola peran & akses | Administrasi |
| `notifications.receive` | Menerima notifikasi saat di-tag atau diberi tugas | Notifikasi |

`meetings.update_managed` dipakai untuk izin eksplisit menyunting dokumen di
cabang/divisi yang dikelola; untuk peran operasional, `meetings.create` tetap
cukup untuk draf milik sendiri.

`meetings.view` dan `notifications.receive` adalah izin baseline: selalu aktif,
ditampilkan tercentang dan disabled di UI, dan tidak dapat dicabut pada v1.
Visibilitas dokumen tetap mengikuti `Meeting::visibleTo` (kerahasiaan, peserta,
tag, admin dokumen), dan notifikasi tetap mengikuti preferensi user.

## Default Izin Per Peran Sistem

Tanda ✓ berarti izin diberikan saat seed. Peran custom mulai dari default basis
perannya, lalu dapat diubah.

| Izin | Super Admin | Admin | Kepala Cabang | Manager | SPV | Notulis | Anggota | Pembaca |
|---|---|---|---|---|---|---|---|---|
| meetings.view | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| meetings.create | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | |
| meetings.finalize | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | |
| meetings.update_final | ✓ | ✓ | | | | | | |
| meetings.update_managed | ✓ | ✓ | ✓ | ✓ | | | | |
| meetings.lock | ✓ | ✓ | | | | | | |
| meetings.share | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | |
| meetings.change_confidentiality | ✓ | ✓ | ✓ | ✓ | | | | |
| meetings.delete | ✓ | ✓ | | | | | | |
| meetings.ai | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | |
| meetings.push_tracko | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | |
| action_items.manage | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | |
| tasks.assign_all | ✓ | ✓ | ✓ | ✓ | | | | |
| tasks.assign_division | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | | |
| tasks.update_own | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| quick_notes.create | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| quick_notes.manage_all | ✓ | ✓ | | | | | | |
| admin.manage | ✓ | ✓ | | | | | | |
| admin.audit | ✓ | ✓ | | | | | | |
| admin.roles | ✓ | | | | | | | |
| notifications.receive | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |

Catatan:
- `admin.roles` sengaja hanya Super Admin. Admin boleh melihat halaman, tidak
  boleh mengubah peran.
- `admin.manage` mencakup pengguna, divisi, topik, dan template. Branch CRUD
  tetap Super Admin-only (`isSuperAdmin()`), bukan bagian dari izin yang dapat
  dikonfigurasi.
- `tasks.assign_all` tetap dibatasi scope basis peran: Kepala Cabang hanya
  cabangnya, Manager hanya divisi yang dikelola. Admin/Super Admin global.
- Perilaku Notulis yang sekarang dipertahankan: Notulis dapat menyunting,
  memfinalkan, membagikan, dan mengirim ke Tracko dokumen non-final yang
  terlihat olehnya, bukan hanya dokumen miliknya. Ini disengaja agar tidak ada
  regresi workflow; izinnya tetap bisa dicabut per peran.
- Anggota/Pembaca tidak punya izin tulis; scope mereka milik sendiri.
- Pengetatan yang disengaja hanya pada penugasan: Notulis/Anggota/Pembaca tidak
  lagi otomatis bisa memberi tugas ke siapa pun; Notulis tetap bisa memberi
  tugas ke anggota divisinya.

## Alur Otorisasi

1. **Super Admin** selalu lolos semua pengecekan izin.
2. `User::hasPermission($key)` mengecek role custom; jika tidak ada, fallback
   default basis peran.
3. **Scope** tetap dari basis peran:
   - `isAdmin()` => global.
   - `isKepalaCabang()` => `branch_id`.
   - `isManager()` => `managedDivisionIds()`.
   - `isSpv()` => `division_id`.
   - `Notulis` => semua dokumen yang terlihat (perilaku lama), bukan own-only.
   - `Anggota`/`Pembaca` => milik sendiri; mereka tidak punya izin tulis.
4. **Policy** memakai izin untuk kemampuan, lalu scope untuk batas data:
   - `MeetingPolicy::create`: `meetings.create` + cabang aktif.
   - `update`: `meetings.create`/`meetings.update_managed` + scope; dokumen
     final butuh `meetings.update_final`.
   - `finalize`: `meetings.finalize` + scope.
   - `share`: `meetings.share` + aturan kerahasiaan.
   - `pushToTracko`: `meetings.push_tracko` + aturan kerahasiaan/E2E.
   - `changeConfidentiality`: `meetings.change_confidentiality` + scope.
   - `lock`/`unlock`: `meetings.lock` + `isAdmin()`.
   - `delete`: `meetings.delete`.
   - AI: `meetings.ai` **dan** `MeetingPolicy::update`; AI tidak boleh menjadi
     jalan pintas untuk mengubah dokumen final/locked.
   - Action item: `action_items.manage` **dan** izin update/visibilitas meeting;
     update status milik PIC tetap boleh tanpa izin kelola. Penugasan memakai
     `tasks.assign_all`/`tasks.assign_division` + scope.
   - Quick note: `quick_notes.create`; override admin memakai
     `quick_notes.manage_all`.
5. **Area admin** tetap dijaga `isAdmin()` (basis Admin/Super Admin), lalu
   modulnya dijaga izin:
   - `admin.manage`: pengguna, divisi, topik, template.
   - `admin.audit`: audit log.
   - `admin.roles`: hanya Super Admin (create/update/delete peran).
   - Branch CRUD: tetap `isSuperAdmin()`, tidak memakai `admin.manage`.
   - Custom role dengan basis non-Admin tidak bisa membuka area admin meskipun
     diberi izin `admin.*`.
6. **Custom role tidak boleh memakai basis `super_admin`.** Hanya peran sistem
   Super Admin yang memiliki basis itu. Validasi dan dropdown menolak
   `super_admin` untuk peran custom, sehingga tidak ada "Super Admin kedua"
   yang selalu lolos semua izin.

## UI

### Halaman `/admin/peran`

- Tombol **Tambah Peran** (hanya Super Admin).
- Kartu peran: nama, basis, deskripsi, jumlah user, badge "Sistem" untuk 8
  peran bawaan, tombol Edit/Hapus.
- Matriks izin: baris = izin (dikelompokkan), kolom = peran. Super Admin selalu
  tercentang dan tidak bisa diubah. Untuk pengunjung non-Super Admin, matriks
  read-only.
- Modal Tambah/Edit:
  - Nama, deskripsi.
  - Basis peran (hanya saat tambah; setelah dibuat tidak bisa diubah).
  - Checkbox izin per grup.
  - Peringatan bahwa area admin hanya untuk basis Admin/Super Admin.
- Hapus: hanya peran custom dan hanya jika `users_count = 0`. Peran sistem
  tidak bisa dihapus.

### Halaman Pengguna

- Dropdown peran memakai `role_id` dan menampilkan nama peran (termasuk custom).
- Validasi cabang mengikuti basis peran (mis. Kepala Cabang wajib cabang).
- Admin tidak bisa memberikan peran dengan basis Super Admin.

### Shared Props

`HandleInertiaRequests` menambahkan:

```php
'role_id' => $user->role_id,
'role_name' => $user->roleModel?->name ?? $user->role->label(),
'permissions' => $user->permissionList(),
```

`is_admin`, `is_super_admin`, `is_manager`, `can_write_minutes` tetap ada.

### Gating UI

- Sidebar: menu Administrasi mengikuti `admin.manage`/`admin.audit`/
  `admin.roles`; tombol Buat Dokumen mengikuti `meetings.create`; menu Tugas
  dan filter penugasan mengikuti `tasks.assign_*`.
- Tombol aksi dokumen (finalize, share, lock, delete, AI, Tracko) memakai props
  `can` yang sudah ada; backend mengisi props itu dari izin baru.
- Form tugas: opsi penugasan hanya tampil jika user punya
  `tasks.assign_all`/`tasks.assign_division`; filter owner/unowner tetap.
- Catatan cepat: tombol buat mengikuti `quick_notes.create`.
- Tombol yang tidak diizinkan disembunyikan atau disabled; backend tetap
  menolak dengan 403.
- Gating menyeluruh untuk semua tombol kecil adalah follow-up; fokus v1 adalah
  navigasi utama dan aksi dokumen/tugas.

## Backend

### Controller `Admin\RoleController`

- `index`: roles + permissions + `canManage`.
- `store`: validasi nama, deskripsi, base_role, permissions; hanya Super Admin;
  `base_role` tidak boleh `super_admin`.
- `update`: nama/deskripsi/permissions; `base_role` dan slug tidak berubah;
  Super Admin role tidak bisa diubah; hanya Super Admin.
- `destroy`: hanya custom role, hanya jika tidak dipakai user; hanya Super
  Admin.

### Controller `Admin\UserController`

- Validasi `role_id` (exists) dan fallback `role` enum untuk kompatibilitas.
- Set `role` = `role.base_role`, `role_id` = id.
- `availableRoles`: semua role, kecuali role basis Super Admin untuk aktor
  non-Super Admin.
- `authorizeRoleChange`: hanya Super Admin yang boleh memberi basis Super
  Admin.
- `normalizeBranchAssignment`: memakai basis peran.

### Middleware

- `EnsureUserIsAdmin` tetap.
- Tambah `EnsureUserHasPermission` dengan alias `permission`.
- Terapkan ke route admin per modul.

### Permission Enum

`app/Enums/Permission.php` berisi case, key, label, group, dan helper
`options()` untuk UI.

## Migrasi & Backfill

1. Buat tabel `roles`.
2. Seed 8 peran sistem dengan default izin.
3. Tambah `users.role_id` nullable + FK.
4. Backfill `users.role_id` dari `users.role`.
5. Tidak ada perubahan destruktif pada `users.role`.

Rollback: drop FK/kolom `role_id`, drop `roles`.

## Testing

- CRUD peran: Super Admin bisa; Admin tidak bisa.
- Peran sistem tidak bisa dihapus/diubah namanya.
- Super Admin selalu punya semua izin.
- `hasPermission` untuk role custom dan fallback.
- Policy: custom role tanpa `meetings.create` tidak bisa membuat dokumen;
  dengan izin bisa.
- Policy: `meetings.share`, `meetings.ai`, `tasks.assign_*` menghormati izin.
- User assignment: `role_id` mengisi `role` basis; Kepala Cabang wajib cabang;
  Admin tidak bisa memberi basis Super Admin.
- Admin route: basis Admin tanpa `admin.manage` ditolak; Super Admin lolos.
- Branch CRUD tetap Super Admin-only.
- Baseline: `meetings.view` dan `notifications.receive` selalu true.
- Kompatibilitas Notulis: non-creator Notulis tetap bisa autosave/menyunting
  dokumen draf yang terlihat.
- Custom role dengan `base_role = super_admin` ditolak.
- Perubahan izin peran sistem berlaku untuk user lama dengan `role_id` null
  (fallback membaca peran sistem tersimpan).
- AI/action item tidak bisa menembus dokumen final/locked.
- Inertia membagikan `permissions`, `role_id`, dan `role_name`.
- Backfill: user lama mendapat `role_id` yang benar.
- Seluruh test suite lama tetap lulus.

## Rollout

- Backup database sebelum migrasi.
- Deploy kode + migrasi + seed.
- `php artisan optimize:clear && php artisan optimize`.
- Smoke test:
  1. Super Admin membuka `/admin/peran`, membuat role "Auditor" basis Pembaca
     dengan izin `meetings.view`, `admin.audit`.
  2. Assign role ke user uji, login, pastikan hanya menu yang diizinkan yang
     bisa diakses.
  3. Hapus role setelah user uji dilepas.
- Rollback: revert kode, `migrate:rollback` untuk migrasi peran, restore
  `.env`/cache.

## Keputusan yang Diambil

- Hybrid: `role` enum tetap, `role_id` untuk peran custom.
- Basis peran menentukan scope dan akses area admin; izin menentukan kemampuan.
- Peran sistem tidak bisa dihapus; Super Admin tidak bisa diubah.
- Hanya Super Admin yang boleh mengelola peran.
- Default izin mengikuti matriks yang ada, dengan pengetatan penugasan
  Notulis/Anggota/Pembaca sesuai matriks.
- Perilaku Notulis yang luas (menyunting/memfinalkan/membagikan dokumen terlihat)
  dipertahankan; bukan own-only.
- `meetings.view` dan `notifications.receive` baseline dan tidak dapat dicabut
  pada v1.
- Branch CRUD tetap Super Admin-only; `admin.manage` hanya pengguna, divisi,
  topik, dan template.
- Custom role tidak boleh memakai basis `super_admin`.
- Perubahan izin peran sistem berlaku juga ke user lama lewat resolusi peran
  sistem tersimpan.
- UI utama (sidebar + aksi dokumen/tugas) mengikuti izin; gating tombol kecil
  menyeluruh adalah follow-up.
- Label izin dikirim dari backend (Indonesia) pada iterasi ini.
