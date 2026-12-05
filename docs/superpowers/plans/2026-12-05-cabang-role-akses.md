# Cabang, Role Akses, dan Priority Badge Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tambahkan entitas Cabang di atas Divisi, role akses Kepala Cabang/Manager/SPV, pembatasan akses dokumen dan tugas per cabang/divisi, serta badge prioritas dan role yang konsisten.

**Architecture:** Cabang disimpan di tabel `branches`; setiap divisi dan user memiliki `branch_id`. Scope akses dihitung dari `meeting.division.branch_id` dan role user. Role tetap enum di kode; permission baru ditambahkan ke `User`, `Meeting::scopeVisibleTo()`, `MeetingPolicy`, dan `MeetingController`. UI Admin mendapat CRUD Cabang/Divisi; Role & Access tetap matrix read-only.

**Tech Stack:** Laravel 12, Inertia + Vue 3 + TypeScript, PostgreSQL, PHPUnit, Vite.

**Spec:** `docs/superpowers/specs/2026-12-05-cabang-role-akses-design.md`

## Global Constraints

- Database: PostgreSQL. Jangan memakai SQL khusus SQLite.
- Role tetap code-defined; jangan membuat tabel roles/permissions dinamis.
- `users.branch_id` harus konsisten dengan `divisions.branch_id` untuk user yang punya divisi.
- Dokumen `secret` tidak boleh terlihat oleh Kepala Cabang/SPV kecuali akses eksplisit.
- Semua test lama (206) harus tetap lulus.
- Verifikasi akhir: `npm run typecheck`, `npm run build`, `php artisan test`.

## Review Focus

- Dokumen milik cabang lain yang di-tag ke divisi cabang sendiri: harus tidak terlihat oleh Kepala Cabang.
- User tanpa divisi (Super Admin, Kepala Cabang): jangan sampai crash atau bocor akses.
- Divisi lama tanpa cabang setelah migrasi: harus masuk DSI, bukan null.
- Import Tracko dengan nama divisi duplikat lintas cabang: harus masuk cabang default, bukan divisi cabang lain.
- Cabang nonaktif: user masih bisa membaca dokumen lama, tetapi tidak bisa membuat dokumen/tugas baru.

---

### Task 1: Skema Cabang, Divisi, dan User

**Files:**
- Create: `database/migrations/2026_12_05_000001_create_branches_table.php`
- Create: `database/migrations/2026_12_05_000002_add_branch_id_to_divisions_and_users.php`
- Create: `app/Models/Branch.php`
- Modify: `app/Models/Division.php`
- Modify: `app/Models/User.php`
- Create: `database/factories/BranchFactory.php`
- Modify: `database/factories/DivisionFactory.php`
- Modify: `database/factories/UserFactory.php`
- Test: `tests/Feature/BranchModelTest.php`

**Interfaces:**
- Produces: `Branch` model dengan `divisions(): HasMany`, `users(): HasMany`.
- Produces: `Division::branch(): BelongsTo`, `User::branch(): BelongsTo`.
- Produces: `users.branch_id` dan `divisions.branch_id` (FK, nullable saat migrasi, wajib di aplikasi).
- Produces: `User::syncBranchFromDivision(): void` dipanggil pada `saving`.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_division_and_user_inherit_branch_from_relation(): void
{
    $branch = Branch::factory()->create();
    $division = Division::factory()->create(['branch_id' => $branch->id]);
    $user = User::factory()->create(['division_id' => $division->id]);

    $this->assertSame($branch->id, $division->fresh()->branch_id);
    $this->assertSame($branch->id, $user->fresh()->branch_id);
}
```

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `php artisan test tests/Feature/BranchModelTest.php`
Expected: FAIL karena tabel/model `branches` belum ada.

- [ ] **Step 3: Implementasi migrasi dan model**

Migrasi 1 membuat `branches`: `id`, `name` unik, `slug` unik, `code` nullable unik, `address` nullable, `is_active` default true, timestamps.

Migrasi 2:
- tambah `divisions.branch_id` FK `branches` `restrictOnDelete`, nullable.
- buat cabang `DSI` bila ada divisi lama, lalu backfill `divisions.branch_id`.
- ubah `divisions.branch_id` menjadi non-null setelah backfill.
- drop unique `divisions_name_unique`, tambah unique `(branch_id, name)`.
- tambah `users.branch_id` FK `branches` `nullOnDelete`, nullable, backfill dari `division.branch_id`.

Model:
- `Branch` dengan fillable dan relasi.
- `Division` tambah `branch_id` fillable + `branch()`.
- `User` tambah `branch_id` fillable + `branch()` + `syncBranchFromDivision()` pada `booted()` `saving` (hanya bila `division_id` berubah/terisi).
- Factory: `BranchFactory` nama unik; `DivisionFactory` default `branch_id => Branch::factory()`; `UserFactory` biarkan hook menyinkronkan.

- [ ] **Step 4: Jalankan test dan migrasi**

Run: `php artisan migrate:fresh --seed` (lokal) dan `php artisan test tests/Feature/BranchModelTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations app/Models/Branch.php app/Models/Division.php app/Models/User.php database/factories tests/Feature/BranchModelTest.php
git commit -m "feat(branch): add branch data model and backfill"
```

---

### Task 2: Role Kepala Cabang, Manager, dan SPV

**Files:**
- Modify: `app/Enums/UserRole.php`
- Modify: `app/Models/User.php`
- Modify: `resources/js/lib/labels.ts`
- Modify: `resources/js/i18n/locales/id.json`
- Modify: `resources/js/i18n/locales/en.json`
- Modify: `resources/js/pages/Admin/Roles/Index.vue`
- Test: `tests/Feature/BranchRoleAccessTest.php`

**Interfaces:**
- Produces: `UserRole::KepalaCabang`, `UserRole::Spv`; label `Manager` untuk case lama.
- Produces: `User::isKepalaCabang(): bool`, `User::isSpv(): bool`, `User::managesBranch(?int $branchId = null): bool`.
- Produces: `canWriteMinutes()` mencakup `KepalaCabang` dan `Spv`.
- Produces: `roleLabels` frontend memuat `kepala_cabang` dan `spv`.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_new_roles_can_write_minutes_and_are_labelled(): void
{
    $this->assertSame('Kepala Cabang', UserRole::KepalaCabang->label());
    $this->assertSame('SPV', UserRole::Spv->label());
    $this->assertTrue(User::factory()->make(['role' => UserRole::KepalaCabang])->canWriteMinutes());
    $this->assertTrue(User::factory()->make(['role' => UserRole::Spv])->canWriteMinutes());
}
```

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `php artisan test tests/Feature/BranchRoleAccessTest.php --filter=new_roles`
Expected: FAIL karena case enum belum ada.

- [ ] **Step 3: Implementasi enum, User, dan label**

Tambahkan case dan label/description. `isAdmin()` tetap hanya Super Admin + Admin. `isManager()` tetap `manager`. `canWriteMinutes()` tambah dua role baru. Tambahkan `managesBranch()` yang membandingkan `branch_id` user.

Frontend: tambah `kepala_cabang` dan `spv` di `roleLabels`, locale `labels.roles`, dan matrix `capabilityRoles` di halaman Role & Access.

- [ ] **Step 4: Jalankan test**

Run: `php artisan test tests/Feature/BranchRoleAccessTest.php --filter=new_roles`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Enums/UserRole.php app/Models/User.php resources/js/lib/labels.ts resources/js/i18n resources/js/pages/Admin/Roles/Index.vue tests/Feature/BranchRoleAccessTest.php
git commit -m "feat(role): add branch head and supervisor roles"
```

---

### Task 3: Scope Akses Dokumen dan Tugas

**Files:**
- Modify: `app/Models/Meeting.php`
- Modify: `app/Models/ActionItem.php` (bila perlu)
- Modify: `app/Policies/MeetingPolicy.php`
- Modify: `app/Http/Controllers/MeetingController.php`
- Test: `tests/Feature/BranchRoleAccessTest.php`

**Interfaces:**
- Consumes: `User::isKepalaCabang()`, `User::isSpv()`, `User::managesBranch()`, `branch_id`.
- Produces: scope `visibleTo` mencakup dokumen cabang untuk Kepala Cabang dan dokumen divisi untuk SPV.
- Produces: `MeetingPolicy::update/finalize/share/changeConfidentiality` menghormati scope baru.
- Produces: `MeetingController::availableDivisions()` dan `assertMeetingDivisionScope()` membatasi pembuatan dokumen.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_branch_head_sees_division_documents_in_own_branch_only(): void
{
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $divisionA = Division::factory()->create(['branch_id' => $branchA->id]);
    $divisionB = Division::factory()->create(['branch_id' => $branchB->id]);
    $head = User::factory()->create([
        'role' => UserRole::KepalaCabang,
        'branch_id' => $branchA->id,
        'division_id' => null,
    ]);

    $own = Meeting::factory()->create([
        'division_id' => $divisionA->id,
        'confidentiality' => Confidentiality::Division->value,
    ]);
    $other = Meeting::factory()->create([
        'division_id' => $divisionB->id,
        'confidentiality' => Confidentiality::Division->value,
    ]);

    $this->actingAs($head)->get(route('meetings.show', $own))->assertOk();
    $this->actingAs($head)->get(route('meetings.show', $other))->assertForbidden();
}
```

Tambahkan juga test:
- `test_supervisor_sees_only_own_division_documents`
- `test_branch_head_cannot_see_secret_document_without_explicit_access`
- `test_branch_head_cannot_see_document_from_other_branch_tagged_to_own_division`
- `test_branch_head_without_division_can_still_view_branch_documents`
- `test_branch_head_can_assign_task_only_to_user_in_branch`
- `test_branch_head_cannot_create_document_for_other_branch`
- `test_inactive_branch_user_can_read_but_cannot_create_new_meeting`

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `php artisan test tests/Feature/BranchRoleAccessTest.php --filter=branch_head`
Expected: FAIL karena scope belum mengenal role baru.

- [ ] **Step 3: Implementasi scope**

`Meeting::scopeVisibleTo()`:
- Super Admin: semua.
- Admin: perilaku sekarang (non-secret + akses eksplisit).
- Kepala Cabang: `open` + `division` yang `division.branch_id = user.branch_id` + akses eksplisit. Jangan memakai tag divisi untuk membuka dokumen lintas cabang.
- SPV: `open` + `division` di `division_id` user + akses eksplisit.
- Manager/role lain: perilaku sekarang.

`MeetingPolicy`:
- `update`: Kepala Cabang/SPV boleh bila `canWriteMinutes()` dan scope terpenuhi (Kepala Cabang: cabang; SPV: divisi sendiri).
- `finalize`: Kepala Cabang boleh finalkan dokumen cabang; SPV hanya dokumen buatan sendiri.
- `share`/`changeConfidentiality`: Kepala Cabang untuk dokumen cabang; SPV tetap dokumen sendiri.
- `lock`/`unlock`/`delete` tidak berubah.

`MeetingController`:
- `availableDivisions()`: Manager → managed; Kepala Cabang → semua divisi cabang; SPV → divisi sendiri.
- `assertMeetingDivisionScope()`: validasi divisi sesuai role; default divisi user.
- `create()`: user list tetap; tambahkan `branch_id`/`division_id` untuk form.

- [ ] **Step 4: Jalankan test scope**

Run: `php artisan test tests/Feature/BranchRoleAccessTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Models/Meeting.php app/Models/ActionItem.php app/Policies/MeetingPolicy.php app/Http/Controllers/MeetingController.php tests/Feature/BranchRoleAccessTest.php
git commit -m "feat(access): scope meetings and tasks by branch and role"
```

---

### Task 4: CRUD Cabang dan Divisi

**Files:**
- Create: `app/Http/Controllers/Admin/BranchController.php`
- Modify: `app/Http/Controllers/Admin/DivisionController.php`
- Modify: `routes/web.php`
- Create: `resources/js/pages/Admin/Branches/Index.vue`
- Modify: `resources/js/pages/Admin/Divisions/Index.vue`
- Modify: `resources/js/components/AppSidebar*.vue` (menu Admin)
- Modify: `resources/js/i18n/locales/id.json`
- Modify: `resources/js/i18n/locales/en.json`
- Test: `tests/Feature/AdminBranchTest.php`

**Interfaces:**
- Produces: route `admin.branches.index/store/update/destroy`, `admin.divisions.update/destroy`.
- Produces: `BranchController@index/store/update/destroy`.
- Produces: `DivisionController@update/destroy`.
- Rule: write Cabang/Divisi hanya Super Admin; Admin hanya melihat.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_super_admin_can_create_branch_and_admin_cannot(): void
{
    $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($superAdmin)->post(route('admin.branches.store'), [
        'name' => 'Immoderma Jangli',
        'code' => 'IMJ',
    ])->assertRedirect();

    $this->assertDatabaseHas('branches', ['name' => 'Immoderma Jangli']);

    $this->actingAs($admin)->post(route('admin.branches.store'), [
        'name' => 'Cabang Admin',
    ])->assertForbidden();
}
```

Tambahkan test validasi hapus cabang/divisi yang masih dipakai.

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `php artisan test tests/Feature/AdminBranchTest.php`
Expected: FAIL karena route/controller belum ada.

- [ ] **Step 3: Implementasi backend dan halaman**

- `BranchController`: validasi `name`, `code`, `address`, `is_active`; `destroy` menolak bila ada divisi/user.
- `DivisionController`: `index` memuat `branch`, `store/update` validasi `branch_id` wajib, `destroy` menolak bila ada user/meeting/action item/tag.
- Route: tambah resource terpisah di grup `admin`.
- Halaman `Admin/Branches/Index.vue`: tabel + form create/edit, status aktif, jumlah divisi/user.
- Halaman `Admin/Divisions/Index.vue`: tambah select cabang, aksi edit/hapus, filter cabang.
- Menu sidebar: tautan **Cabang** di grup Administrasi, hanya untuk admin.
- i18n id/en.

- [ ] **Step 4: Jalankan test dan typecheck**

Run: `php artisan test tests/Feature/AdminBranchTest.php` dan `npm.cmd run typecheck`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Admin/BranchController.php app/Http/Controllers/Admin/DivisionController.php routes/web.php resources/js/pages/Admin resources/js/components resources/js/i18n tests/Feature/AdminBranchTest.php
git commit -m "feat(admin): add branch and division management"
```

---

### Task 5: Validasi User, Branch, dan Role

**Files:**
- Modify: `app/Http/Controllers/Admin/UserController.php`
- Modify: `resources/js/pages/Admin/Users/Index.vue`
- Modify: `resources/js/types/index.ts`
- Test: `tests/Feature/AdminBranchTest.php`

**Interfaces:**
- Consumes: `User::syncBranchFromDivision()`, `Branch` model.
- Produces: validasi `branch_id` wajib untuk `kepala_cabang`; `division_id` harus milik `branch_id`; role baru tersedia di dropdown.
- Produces: form user menampilkan pilihan cabang dan filter cabang.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_branch_head_requires_branch_and_division_must_match_branch(): void
{
    $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $divisionB = Division::factory()->create(['branch_id' => $branchB->id]);

    $this->actingAs($superAdmin)->post(route('admin.users.store'), [
        'name' => 'Kepala Cabang',
        'email' => 'kc@example.test',
        'password' => 'password123',
        'role' => UserRole::KepalaCabang->value,
    ])->assertSessionHasErrors('branch_id');

    $this->actingAs($superAdmin)->post(route('admin.users.store'), [
        'name' => 'Kepala Cabang',
        'email' => 'kc@example.test',
        'password' => 'password123',
        'role' => UserRole::KepalaCabang->value,
        'branch_id' => $branchA->id,
        'division_id' => $divisionB->id,
    ])->assertSessionHasErrors('division_id');
}
```

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `php artisan test tests/Feature/AdminBranchTest.php --filter=branch_head_requires`
Expected: FAIL.

- [ ] **Step 3: Implementasi validasi dan UI**

`UserController`:
- validasi `branch_id` nullable exists.
- setelah validasi: jika `division_id` ada, ambil divisi dan set `branch_id = division.branch_id`; jika `branch_id` ada dan divisi beda cabang → error `division_id`.
- jika role `kepala_cabang` dan `branch_id` kosong → error `branch_id`.
- role baru masuk `availableRoles`.
- `index` memuat relasi `branch`, daftar cabang, filter `branch_id`.

`Admin/Users/Index.vue`: select cabang, filter, tampilkan badge role + cabang; pilihan divisi difilter sesuai cabang.

- [ ] **Step 4: Jalankan test**

Run: `php artisan test tests/Feature/AdminBranchTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Admin/UserController.php resources/js/pages/Admin/Users/Index.vue resources/js/types/index.ts tests/Feature/AdminBranchTest.php
git commit -m "feat(user): validate branch and new role assignments"
```

---

### Task 6: Badge Role dan Priority

**Files:**
- Modify: `resources/js/components/RoleBadge.vue`
- Modify: `resources/js/components/PriorityBadge.vue`
- Modify: `resources/js/pages/Dashboard.vue`
- Modify: `resources/js/pages/ActionItems/Index.vue`
- Modify: `resources/js/pages/Meetings/Show.vue`
- Modify: `resources/js/i18n/locales/id.json`
- Modify: `resources/js/i18n/locales/en.json`

**Interfaces:**
- Produces: `RoleBadge` menampilkan role label selalu; job title ditampilkan sebagai badge muted terpisah bila ada dan berbeda.
- Produces: `PriorityBadge` tetap menerima `value: 'low'|'medium'|'urgent'`, dengan label dan warna yang sudah ada.
- Produces: `AttentionItem` dashboard memiliki `priority?: string`.

- [ ] **Step 1: Ubah `RoleBadge`**

Ganti label tunggal menjadi dua badge:
- badge role: `roleLabels[role]` (warna netral/primary).
- badge job title: hanya bila `jobTitle` terisi dan berbeda dari role label.

- [ ] **Step 2: Tampilkan priority di Dashboard “Perlu tindakan”**

Tambahkan `priority?: string` ke `AttentionItem`, isi dari `task.priority` untuk `divisionTasks`, lalu render `<PriorityBadge v-if="item.priority" :value="item.priority" />` di samping judul.

- [ ] **Step 3: Pastikan semua daftar tugas memakai badge**

Cek `ActionItems/Index.vue` (tabel + kartu) dan `Meetings/Show.vue` (follow-ups) sudah memuat `PriorityBadge`; tambahkan bila ada list yang belum.

- [ ] **Step 4: Jalankan typecheck dan build**

Run: `npm.cmd run typecheck` dan `npm.cmd run build`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js/components/RoleBadge.vue resources/js/components/PriorityBadge.vue resources/js/pages/Dashboard.vue resources/js/pages/ActionItems/Index.vue resources/js/pages/Meetings/Show.vue resources/js/i18n
git commit -m "feat(ui): show role and priority badges consistently"
```

---

### Task 7: Tracko Import, Seeder, dan Regression

**Files:**
- Modify: `app/Services/Tracko/TrackoUserLinker.php`
- Modify: `config/services.php` atau `config/tracko.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Modify: `tests/Feature/TrackoUserLinkTest.php`
- Test: `tests/Feature/BranchModelTest.php`, `tests/Feature/BranchRoleAccessTest.php`, `tests/Feature/AdminBranchTest.php`

**Interfaces:**
- Consumes: `Branch` default `dsi`.
- Produces: `TrackoUserLinker` membuat divisi/user baru dengan `branch_id` default.
- Produces: seeder cabang `DSI` dan `Immoderma Jangli`, divisi per cabang, user contoh role baru.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_tracko_import_creates_divisions_in_default_branch(): void
{
    $branch = Branch::factory()->create(['slug' => 'dsi']);
    config(['services.tracko.default_branch' => 'dsi']);

    // fake Tracko client mengembalikan kandidat dengan division_names ['Divisi Baru']
    // jalankan sync, lalu assert division baru memiliki branch_id DSI.
}
```

- [ ] **Step 2: Jalankan test untuk memastikan gagal**

Run: `php artisan test tests/Feature/TrackoUserLinkTest.php --filter=default_branch`
Expected: FAIL.

- [ ] **Step 3: Implementasi**

- `TrackoUserLinker::divisionId()`: cari divisi berdasarkan `branch_id` default + nama; buat dengan `branch_id` default.
- `TrackoUserLinker::sync()`: isi `branch_id` user baru dari divisi.
- Config: `services.tracko.default_branch` dari env `TRACKO_DEFAULT_BRANCH`, default `dsi`.
- Seeder: buat cabang DSI dan Immoderma Jangli; divisi DSI (IT, HR, DM, Keuangan, Operasional), divisi Immoderma (contoh), user contoh `kepala cabang` dan `spv`.
- Update test Tracko yang sudah ada agar memakai cabang.

- [ ] **Step 4: Regression penuh**

Run:
```bash
php artisan test
npm.cmd run typecheck
npm.cmd run build
```
Expected: semua PASS (206+ test).

- [ ] **Step 5: Commit**

```bash
git add app/Services/Tracko/TrackoUserLinker.php config database/seeders tests
git commit -m "feat(tracko): import into default branch and seed branch data"
```

---

## Catatan Eksekusi

- Jalankan `php artisan migrate:fresh --seed` hanya di lokal; jangan di database berisi data produksi.
- Untuk data existing lokal: `php artisan migrate` lalu cek `branches` dan `divisions.branch_id`.
- Role `manager` tetap memakai nilai DB yang sama; yang berubah hanya label.
- Setelah semua task, jalankan smoke test manual: login sebagai Kepala Cabang cabang DSI, buka dokumen cabang lain (harus 403), buka dokumen cabang sendiri (200), buka `/tugas` dan dashboard (badge prioritas terlihat).
