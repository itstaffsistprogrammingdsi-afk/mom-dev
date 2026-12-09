# Peran & Akses Custom Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menambahkan CRUD peran custom dan pengaturan izin per peran, tanpa mengubah model scope cabang/divisi dan tanpa kehilangan akses user lama.

**Architecture:** Hybrid RBAC. Tabel `roles` menyimpan peran sistem + custom; `users.role_id` menunjuk peran, sementara `users.role` tetap menyimpan basis `UserRole` untuk scope dan kompatibilitas. `User::hasPermission()` membaca izin dari role (fallback ke peran sistem tersimpan), lalu policy memakai izin + scope yang sudah ada.

**Tech Stack:** Laravel 13, PHP 8.4, PostgreSQL 16, Inertia 3, Vue 3, TypeScript, Tailwind.

**Spec:** `docs/superpowers/specs/2026-12-09-peran-akses-custom-design.md`

## Global Constraints

- Baseline kode: `origin/main` @ `8c3f567` (sama dengan production).
- `users.role` enum **tetap ada**; jangan mengganti atau menghapusnya.
- `meetings.view` dan `notifications.receive` adalah izin baseline yang selalu `true` pada v1.
- Peran custom tidak boleh memakai `base_role = super_admin`.
- Branch CRUD tetap `isSuperAdmin()`; jangan memasukkannya ke `admin.manage`.
- Perilaku Notulis yang sekarang dipertahankan: dapat menyunting/memfinalkan/membagikan/mengirim ke Tracko dokumen non-final yang terlihat.
- AI dan action item tetap tidak boleh menembus dokumen final/locked.
- Hanya Super Admin yang boleh create/update/delete peran.
- Semua test lama harus lulus; `npm run typecheck` dan `npm run build` harus lulus.
- Jangan commit `.env`, `.env.production`, atau kredensial.

## Review Focus

- User yang dibuat di luar form admin (registrasi, Google, import Tracko, factory, seeder) harus mendapat `role_id` yang benar — test di Task 2 dan Task 5.
- Perubahan izin peran sistem harus langsung berlaku untuk user lama dengan `role_id` null — test di Task 2.
- Custom role berbasis non-Admin dengan izin `admin.*` tidak boleh membuka area admin — test di Task 3.
- Notulis non-creator harus tetap bisa autosave dokumen draf yang terlihat — test kompatibilitas di Task 3.
- AI/action item pada dokumen final/locked harus tetap ditolak meskipun izinnya ada — test di Task 3.

---

### Task 0: Siapkan branch dan commit dokumen

**Files:**
- Commit: `docs/superpowers/specs/2026-12-09-peran-akses-custom-design.md`
- Commit: `docs/superpowers/plans/2026-12-09-peran-akses-custom.md`

**Interfaces:**
- Produces: branch `feat/peran-akses-custom` dari `origin/main`.

- [ ] **Step 1: Sinkronkan dan buat branch**

```bash
git fetch origin
git checkout -b feat/peran-akses-custom origin/main
```

Expected: `HEAD` di `8c3f567`; file `deploy/` yang belum ter-track tetap ada.

- [ ] **Step 2: Siapkan dependency dan database lokal**

```bash
composer install
npm ci
php artisan migrate
```

Expected: dependency terpasang dan migrasi `8c3f567` sudah jalan.

- [ ] **Step 3: Commit dokumen desain dan plan**

```bash
git add docs/superpowers/specs/2026-12-09-peran-akses-custom-design.md docs/superpowers/plans/2026-12-09-peran-akses-custom.md
git commit -m "docs(rbac): add custom roles and permissions design"
```

---

### Task 1: Permission enum, Role model, roles table, system role seeding

**Files:**
- Create: `app/Enums/Permission.php`
- Create: `app/Models/Role.php`
- Create: `database/migrations/2026_12_09_000002_create_roles_and_add_role_id_to_users.php`
- Test: `tests/Feature/RoleFoundationTest.php`

**Interfaces:**
- Consumes: `App\Enums\UserRole` (existing cases and `label()`).
- Produces:
  - `Permission::values(): array<int, string>`
  - `Permission::options(): array<int, array{value: string, label: string, group: string, baseline: bool}>`
  - `Permission::baselineValues(): array<int, string>`
  - `Role::forBase(UserRole $base): self`
  - `Role::defaultPermissions(UserRole $base): array<int, string>`
  - `Role::hasPermission(string $permission): bool`
  - `Role::flushBaseCache(): void`
  - `roles` table and `users.role_id` column.

- [ ] **Step 1: Write the failing test**

```php
namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_roles_are_seeded_with_default_permissions(): void
    {
        $this->assertSame(8, Role::query()->where('is_system', true)->count());

        $notulis = Role::forBase(UserRole::Notulis);
        $this->assertTrue($notulis->hasPermission(Permission::MeetingsCreate->value));
        $this->assertFalse($notulis->hasPermission(Permission::AdminManage->value));
    }

    public function test_default_permissions_match_the_matrix(): void
    {
        $reader = Role::forBase(UserRole::Reader);
        $this->assertTrue($reader->hasPermission(Permission::MeetingsView->value));
        $this->assertFalse($reader->hasPermission(Permission::MeetingsCreate->value));

        $admin = Role::forBase(UserRole::Admin);
        $this->assertTrue($admin->hasPermission(Permission::AdminManage->value));
        $this->assertFalse($admin->hasPermission(Permission::AdminRoles->value));
    }

    public function test_baseline_permissions_are_flagged(): void
    {
        $this->assertSame(
            [Permission::MeetingsView->value, Permission::NotificationsReceive->value],
            Permission::baselineValues(),
        );
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=RoleFoundationTest`

Expected: FAIL — class `App\Enums\Permission` / table `roles` not found.

- [ ] **Step 3: Create `app/Enums/Permission.php`**

Use the 21 keys from the spec §Daftar Izin. Implement:

```php
enum Permission: string
{
    case MeetingsView = 'meetings.view';
    // ... all cases from the spec

    public function label(): string;
    public function group(): string;
    public function isBaseline(): bool;
    public static function values(): array;
    public static function baselineValues(): array;
    public static function options(): array;
}
```

`isBaseline()` returns true only for `MeetingsView` and `NotificationsReceive`.

- [ ] **Step 4: Create `app/Models/Role.php`**

```php
class Role extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'base_role', 'permissions', 'is_system'];

    protected function casts(): array
    {
        return [
            'base_role' => UserRole::class,
            'permissions' => 'array',
            'is_system' => 'boolean',
        ];
    }

    public function users(): HasMany;

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions ?? [], true);
    }

    public static function forBase(UserRole $base): self;
    public static function defaultPermissions(UserRole $base): array;
    public static function flushBaseCache(): void;
}
```

`forBase()` uses a static cache keyed by `$base->value`, `firstOrCreate` with slug `$base->value`, `is_system = true`, and `permissions = defaultPermissions($base)`. `flushBaseCache()` clears it. Register `saved`/`deleted` model events to flush the cache.

- [ ] **Step 5: Create the migration**

`2026_12_09_000002_create_roles_and_add_role_id_to_users.php`:

1. `Schema::create('roles', ...)` with the columns from the spec; index `base_role`, `is_system`.
2. Insert 8 system roles using `UserRole::cases()` and `Role::defaultPermissions()`. Use `DB::table('roles')->insert(...)` with `json_encode($permissions)`.
3. `Schema::table('users', ...)` add `role_id` nullable, FK `roles.id`, `restrictOnDelete`.
4. Backfill with a Postgres statement:

```php
DB::statement('update users set role_id = roles.id from roles where roles.slug = users.role');
```

5. Down: drop FK/column, drop `roles`.

- [ ] **Step 6: Run tests**

Run: `php artisan test --filter=RoleFoundationTest`.

`RefreshDatabase` menjalankan migrasi dari nol, termasuk seeding peran sistem.

Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Enums/Permission.php app/Models/Role.php database/migrations/2026_12_09_000002_create_roles_and_add_role_id_to_users.php tests/Feature/RoleFoundationTest.php
git commit -m "feat(rbac): add permission enum and roles foundation"
```

---

### Task 2: User permission integration, fallback, saving hook

**Files:**
- Modify: `app/Models/User.php`
- Test: `tests/Feature/UserPermissionTest.php`

**Interfaces:**
- Consumes: `Role::forBase()`, `Role::hasPermission()`, `Permission`.
- Produces:
  - `User::roleModel(): BelongsTo`
  - `User::hasPermission(string $permission): bool`
  - `User::permissionList(): array<int, string>`
  - `User::canWriteMinutes(): bool` now follows `meetings.create`.

- [ ] **Step 1: Write the failing test**

```php
class UserPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_role_permissions_are_used(): void
    {
        $role = Role::create([
            'name' => 'Auditor',
            'slug' => 'auditor',
            'base_role' => UserRole::Reader,
            'permissions' => [Permission::MeetingsView->value, Permission::AdminAudit->value],
            'is_system' => false,
        ]);

        $user = User::factory()->create(['role' => 'reader', 'role_id' => $role->id]);

        $this->assertTrue($user->hasPermission(Permission::AdminAudit->value));
        $this->assertFalse($user->hasPermission(Permission::MeetingsCreate->value));
        $this->assertSame($role->id, $user->role_id);
    }

    public function test_user_without_role_id_uses_persisted_system_role(): void
    {
        $notulis = Role::forBase(UserRole::Notulis);
        $notulis->update(['permissions' => [Permission::MeetingsView->value]]);

        $user = User::factory()->create(['role' => 'notulis']);
        $user->forceFill(['role_id' => null])->saveQuietly();

        $this->assertFalse($user->refresh()->hasPermission(Permission::MeetingsCreate->value));
    }

    public function test_baseline_permissions_always_true(): void
    {
        $role = Role::create([
            'name' => 'Kosong',
            'slug' => 'kosong',
            'base_role' => UserRole::Reader,
            'permissions' => [],
            'is_system' => false,
        ]);
        $user = User::factory()->create(['role' => 'reader', 'role_id' => $role->id]);

        $this->assertTrue($user->hasPermission(Permission::MeetingsView->value));
        $this->assertTrue($user->hasPermission(Permission::NotificationsReceive->value));
    }

    public function test_saving_user_syncs_role_id_and_base_role(): void
    {
        $role = Role::create([
            'name' => 'Admin Cabang',
            'slug' => 'admin-cabang',
            'base_role' => UserRole::KepalaCabang,
            'permissions' => [Permission::MeetingsView->value],
            'is_system' => false,
        ]);

        $user = User::factory()->create(['role' => 'member', 'role_id' => $role->id]);
        $this->assertSame(UserRole::KepalaCabang, $user->role);
        $this->assertSame($role->id, $user->role_id);

        $user2 = User::factory()->create(['role' => 'notulis', 'role_id' => null]);
        $this->assertSame(Role::forBase(UserRole::Notulis)->id, $user2->role_id);
    }

    public function test_can_write_minutes_follows_meetings_create(): void
    {
        $role = Role::create([
            'name' => 'Pembaca Plus',
            'slug' => 'pembaca-plus',
            'base_role' => UserRole::Reader,
            'permissions' => [Permission::MeetingsCreate->value],
            'is_system' => false,
        ]);
        $user = User::factory()->create(['role' => 'reader', 'role_id' => $role->id]);

        $this->assertTrue($user->canWriteMinutes());
    }

    public function test_registration_assigns_member_role_id(): void
    {
        $this->post(route('register'), [
            'name' => 'User Baru',
            'email' => 'user.baru@mom.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect();

        $user = User::query()->where('email', 'user.baru@mom.test')->firstOrFail();
        $this->assertSame(Role::forBase(UserRole::Member)->id, $user->role_id);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=UserPermissionTest`

Expected: FAIL — `hasPermission` / `role_id` missing.

- [ ] **Step 3: Implement User changes**

- Add `role_id` to `$fillable`.
- Add `roleModel(): BelongsTo`.
- Add `hasPermission()` with baseline check, Super Admin bypass, role relation, fallback `Role::forBase($this->role)`.
- Add `permissionList()` filtering `Permission::values()`.
- Change `canWriteMinutes()` to `hasPermission(Permission::MeetingsCreate->value)`.
- Add `saving` hook:
  - if `role_id` set, load role and set `role = role.base_role`.
  - elseif `role` set, set `role_id = Role::forBase($role)->id`.
- Keep the existing branch sync logic in the same hook.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=UserPermissionTest`

Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Models/User.php tests/Feature/UserPermissionTest.php
git commit -m "feat(rbac): resolve user permissions from roles"
```

---

### Task 3: Policies, model checks, admin permission middleware

**Files:**
- Modify: `app/Policies/MeetingPolicy.php`
- Modify: `app/Policies/QuickNotePolicy.php`
- Modify: `app/Models/ActionItem.php`
- Modify: `app/Http/Controllers/ActionItemController.php`
- Modify: `app/Http/Controllers/MeetingAiController.php`
- Modify: `app/Http/Controllers/MeetingController.php`
- Create: `app/Http/Middleware/EnsureUserHasPermission.php`
- Modify: `bootstrap/app.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/RoleAuthorizationTest.php`

**Interfaces:**
- Consumes: `User::hasPermission()`, `Permission`, existing scope methods.
- Produces:
  - Middleware alias `permission` with signature `handle(Request $request, Closure $next, string ...$permissions)`.
  - Policy behavior from spec §Alur Otorisasi.
  - `MeetingController` `can` props reflect new permissions.

- [ ] **Step 1: Write the failing tests**

Use factories to create users, branches, divisions, meetings. Cover:

```php
public function test_custom_role_without_meetings_create_cannot_create_meeting(): void
public function test_custom_role_with_meetings_create_can_create_meeting(): void
public function test_notulis_non_creator_can_still_autosave_visible_draft(): void
public function test_ai_requires_permission_and_meeting_update(): void
public function test_action_item_requires_permission_and_meeting_update(): void
public function test_admin_route_requires_admin_manage(): void
public function test_branch_crud_stays_super_admin_only(): void
public function test_meetings_view_and_notifications_are_baseline(): void
public function test_meeting_can_props_reflect_permissions(): void
```

Key assertions:
- Custom role with base `notulis`, no `meetings.create`: `post(route('meetings.store'))` → 403.
- Same role with `meetings.create`: allowed (302/200).
- Notulis non-creator: `patch(route('meetings.autosave', $meeting))` → not 403.
- AI: role with `meetings.ai` but no `meetings.update_final` on a final meeting → 403; on a draft → allowed.
- Action item: role with `action_items.manage` on a locked/final meeting → 403.
- Admin route: base `admin` custom role without `admin.manage` → 403 on `/admin/divisi`; with permission → 200.
- Branch CRUD: Admin (even with `admin.manage`) → 403 on `POST /admin/cabang`.
- Baseline: role with empty permissions still passes `MeetingPolicy::viewAny` and notification page.
- `MeetingController@show` `can` props for finalize/share/lock/delete/AI match permissions.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=RoleAuthorizationTest`

Expected: FAIL — old policies ignore permissions.

- [ ] **Step 3: Implement policies and checks**

- `MeetingPolicy`: use `hasPermission()` for create/update/finalize/share/push/changeConfidentiality/lock/unlock/delete. Keep `Meeting::visibleTo` for view. Keep scope helpers.
  - `update`: if final, require `meetings.update_final`; if locked, false; then scope.
  - Notulis fallback remains broad (visible docs) per spec.
- `QuickNotePolicy`: `quick_notes.create`, `quick_notes.manage_all`.
- `ActionItem::canBeManagedBy` / `canBeUpdatedBy`: `action_items.manage` + existing meeting update; PIC own update remains.
- `ActionItemController`: assignment checks `tasks.assign_all` / `tasks.assign_division` + scope; `canManageActionItem` uses permission.
- `MeetingAiController`: add `abort_unless($request->user()->hasPermission(Permission::MeetingsAi->value), 403)` before/with `authorize('update')`.
- `MeetingController`: fill `can` props with `$user->hasPermission(...)`; keep existing scope.
- `DashboardController`: `canWriteMinutes` now permission-based.
- Add middleware and alias; apply `permission:admin.manage` to admin routes except branches, `permission:admin.audit` to audit, `permission:admin.roles` to role mutations.

- [ ] **Step 4: Run tests**

Run: `php artisan test --filter=RoleAuthorizationTest`

Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Policies app/Models/ActionItem.php app/Http/Controllers app/Http/Middleware/EnsureUserHasPermission.php bootstrap/app.php routes/web.php tests/Feature/RoleAuthorizationTest.php
git commit -m "feat(rbac): enforce role permissions in policies"
```

---

### Task 4: Admin Role CRUD backend

**Files:**
- Modify: `app/Http/Controllers/Admin/RoleController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/AdminRoleManagementTest.php`

**Interfaces:**
- Consumes: `Role`, `Permission::options()`, `UserRole`.
- Produces:
  - `GET /admin/peran` props: `roles`, `permissions`, `canManage`.
  - `POST /admin/peran`, `PATCH /admin/peran/{role}`, `DELETE /admin/peran/{role}`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_super_admin_can_create_custom_role(): void
public function test_custom_role_cannot_use_super_admin_base(): void
public function test_admin_cannot_create_role(): void
public function test_super_admin_can_update_custom_role_permissions(): void
public function test_system_role_cannot_be_renamed_or_deleted(): void
public function test_super_admin_role_permissions_are_immutable(): void
public function test_role_with_users_cannot_be_deleted(): void
public function test_super_admin_can_delete_unused_custom_role(): void
public function test_roles_index_is_visible_to_admin_but_read_only(): void
```

Assertions include validation errors for `base_role=super_admin`, 403 for Admin mutations, 422 for deleting a role with users, and Inertia props `canManage=false` for Admin.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=AdminRoleManagementTest`

Expected: FAIL — routes/methods missing.

- [ ] **Step 3: Implement RoleController and routes**

- `index`: roles with `users_count`, permissions options, `canManage` = `isSuperAdmin()`.
- `store`: validate `name` (required, max 100), `description` nullable, `base_role` in `UserRole` except `super_admin`, `permissions` array of `Permission::values()`. Slug via `Str::slug`, unique. `is_system=false`.
- `update`: name/description/permissions; ignore `base_role`/slug; system role name/base immutable; Super Admin role immutable; only Super Admin.
- `destroy`: custom only, `users_count === 0`, only Super Admin.
- Routes: add POST/PATCH/DELETE under `admin` middleware; mutations use `permission:admin.roles`.

- [ ] **Step 4: Run tests**

Run: `php artisan test --filter=AdminRoleManagementTest`

Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Admin/RoleController.php routes/web.php tests/Feature/AdminRoleManagementTest.php
git commit -m "feat(rbac): add role CRUD endpoints"
```

---

### Task 5: Admin user role assignment + Tracko import consistency

**Files:**
- Modify: `app/Http/Controllers/Admin/UserController.php`
- Modify: `app/Services/Tracko/TrackoUserLinker.php`
- Test: `tests/Feature/AdminUserRoleAssignmentTest.php`

**Interfaces:**
- Consumes: `Role`, `UserRole`, `User` saving hook.
- Produces:
  - User store/update accepts `role_id` (and legacy `role`).
  - `availableRoles` returns id/name/base_role/is_system.
  - Tracko import inserts `role_id` for Member.

- [ ] **Step 1: Write the failing tests**

```php
public function test_admin_can_assign_custom_role_by_role_id(): void
public function test_role_id_sets_base_role(): void
public function test_kepala_cabang_custom_role_requires_branch(): void
public function test_admin_cannot_assign_super_admin_base_role(): void
public function test_super_admin_can_assign_super_admin_role(): void
public function test_tracko_imported_user_gets_member_role_id(): void
public function test_existing_role_field_still_works(): void
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=AdminUserRoleAssignmentTest`

Expected: FAIL — `role_id` ignored.

- [ ] **Step 3: Implement**

- `UserController@store/update`: validate `role_id` nullable exists; resolve role from `role_id` or legacy `role`; set `role_id` and `role` base; authorize base Super Admin only for Super Admin.
- `normalizeBranchAssignment`: use resolved base role.
- `availableRoles`: query `Role` ordered system first; filter base Super Admin for non-Super Admin.
- `index` props roles include `id`, `name`, `base_role`, `base_role_label`, `is_system`.
- `TrackoUserLinker`: add `'role_id' => Role::forBase(UserRole::Member)->id` to `DB::table('users')->insertGetId`.

- [ ] **Step 4: Run tests**

Run: `php artisan test --filter=AdminUserRoleAssignmentTest`

Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Admin/UserController.php app/Services/Tracko/TrackoUserLinker.php tests/Feature/AdminUserRoleAssignmentTest.php
git commit -m "feat(rbac): assign custom roles to users"
```

---

### Task 6: Shared props, TypeScript types, user page

**Files:**
- Modify: `app/Http/Middleware/HandleInertiaRequests.php`
- Modify: `resources/js/types/index.ts`
- Modify: `resources/js/pages/Admin/Users/Index.vue`
- Modify: `resources/js/lib/labels.ts`
- Test: `tests/Feature/InertiaPermissionPropsTest.php`

**Interfaces:**
- Consumes: `User::permissionList()`, `roleModel`.
- Produces:
  - Auth user props: `role_id`, `role_name`, `permissions`.
  - TS types `RoleOption`, `RoleDefinition`, `PermissionOption`.
  - User page uses `role_id`.

- [ ] **Step 1: Write the failing test**

```php
public function test_auth_user_payload_contains_role_id_role_name_permissions(): void
{
    $role = Role::create([...custom...]);
    $user = User::factory()->create(['role' => 'reader', 'role_id' => $role->id]);

    $this->actingAs($user)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.role_id', $role->id)
            ->where('auth.user.role_name', 'Auditor')
            ->where('auth.user.permissions', fn ($permissions) => in_array('admin.audit', $permissions, true))
        );
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=InertiaPermissionPropsTest`

Expected: FAIL — props missing.

- [ ] **Step 3: Implement shared props and types**

- `HandleInertiaRequests`: add `role_id`, `role_name` (`roleModel?->name ?? role->label()`), `permissions`.
- `types/index.ts`: add `role_id: number | null`, `role_name: string`, `permissions: string[]`; add `RoleOption`, `RoleDefinition`, `PermissionOption`.
- `Admin/Users/Index.vue`: change `role` select to `role_id`; display `role_name`; keep `role` for fallback.
- `labels.ts`: keep `roleLabels` as fallback.

- [ ] **Step 4: Run test + typecheck**

Run: `php artisan test --filter=InertiaPermissionPropsTest` and `npm run typecheck`.

Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Middleware/HandleInertiaRequests.php resources/js/types/index.ts resources/js/pages/Admin/Users/Index.vue resources/js/lib/labels.ts tests/Feature/InertiaPermissionPropsTest.php
git commit -m "feat(rbac): share role permissions with the frontend"
```

---

### Task 7: Roles page frontend (CRUD + matrix)

**Files:**
- Modify: `resources/js/pages/Admin/Roles/Index.vue`
- Modify: `resources/js/i18n/locales/id.json`
- Modify: `resources/js/i18n/locales/en.json`

**Interfaces:**
- Consumes: `roles`, `permissions`, `canManage` props from Task 4.
- Produces: create/edit/delete dialogs; dynamic matrix; permission checkboxes.

- [ ] **Step 1: Replace hardcoded matrix**

- Remove `capabilityRoles` constant.
- Use `props.roles` for columns and `props.permissions` for rows.
- Group permissions by `group`; show baseline rows checked + disabled.
- Super Admin column all checked + disabled.
- Non-Super Admin viewers see read-only matrix.

- [ ] **Step 2: Add create/edit dialog**

- `Dialog` with name, description, base role select (create only; options exclude `super_admin`), permission checkboxes.
- Submit via `router.post(route('admin.roles.store'))` / `router.patch(route('admin.roles.update', role.id))`.
- Show validation errors.
- Disable edit for system role name/base; Super Admin role entirely read-only.

- [ ] **Step 3: Add delete action**

- Only for custom roles with `users_count === 0`; confirm via `confirm()` or dialog; `router.delete`.
- Show error flash if role in use.

- [ ] **Step 4: Add i18n strings**

Add keys under `admin.roles` for create/edit/delete, fields, base role, baseline, system, in-use, save/cancel.

- [ ] **Step 5: Verify**

Run: `npm run typecheck`, `npm run build`.

Then browser smoke on local server:
1. Login as Super Admin.
2. Open `/admin/peran`.
3. Create "Auditor" base Pembaca with `meetings.view`, `admin.audit`.
4. Edit permissions.
5. Delete after removing users.

- [ ] **Step 6: Commit**

```bash
git add resources/js/pages/Admin/Roles/Index.vue resources/js/i18n/locales/id.json resources/js/i18n/locales/en.json
git commit -m "feat(rbac): add role management UI"
```

---

### Task 8: UI permission gating

**Files:**
- Modify: `resources/js/components/AppSidebar.vue`
- Modify: `resources/js/components/MobileBottomNav.vue`
- Modify: `resources/js/pages/Meetings/Index.vue`
- Modify: `resources/js/pages/Meetings/Show.vue`
- Modify: `resources/js/pages/Meetings/Edit.vue`
- Modify: `resources/js/pages/ActionItems/Index.vue`
- Modify: `resources/js/pages/QuickNotes/Index.vue`

**Interfaces:**
- Consumes: `auth.user.permissions` from Task 6; `can` props from Task 3.
- Produces: permission-aware navigation and primary actions.

- [ ] **Step 1: Add a small helper**

Create `resources/js/lib/permissions.ts`:

```ts
export function can(permissions: string[] | undefined, key: string): boolean {
    return permissions?.includes(key) ?? false;
}
```

- [ ] **Step 2: Gate sidebar and mobile nav**

- Admin links: `admin.manage` for branches? Branches are Super Admin-only; use `is_super_admin` for branches, `admin.manage` for divisions/users/topics/templates, `admin.audit` for audit, `admin.roles` for roles. Show the Administration group if any child is visible.
- Main "Buat Dokumen" / create buttons: `meetings.create`.
- Quick note create: `quick_notes.create`.
- Tasks: keep visible; assignment filters only if `tasks.assign_all`/`tasks.assign_division`.

- [ ] **Step 3: Gate document actions**

- Use the existing `can` props in `Meetings/Show.vue` and `Edit.vue`; ensure finalize/share/lock/unlock/delete/AI/Tracko buttons follow them.
- In `Meetings/Index.vue`, hide create button without `meetings.create`.
- In `ActionItems/Index.vue`, hide assignment controls without `tasks.assign_*`; keep status update for PIC.
- In `QuickNotes/Index.vue`, hide create button without `quick_notes.create`.

- [ ] **Step 4: Verify**

Run: `npm run typecheck`, `npm run build`.

Browser smoke:
1. Login as custom role with limited permissions; confirm hidden menus/buttons.
2. Login as Super Admin; confirm all visible.
3. Confirm no 403 from visible actions.

- [ ] **Step 5: Commit**

```bash
git add resources/js/components/AppSidebar.vue resources/js/components/MobileBottomNav.vue resources/js/lib/permissions.ts resources/js/pages/Meetings resources/js/pages/ActionItems/Index.vue resources/js/pages/QuickNotes/Index.vue
git commit -m "feat(rbac): gate primary UI by permissions"
```

---

### Task 9: Full verification and deployment

**Files:**
- No code changes expected; fix regressions if any.

- [ ] **Step 1: Run the full suite**

```bash
php artisan test
npm run typecheck
npm run build
```

Expected: all tests pass, typecheck clean, build succeeds.

- [ ] **Step 2: Commit fixes and push**

```bash
git add -A
git commit -m "test(rbac): fix regressions for custom roles"
git push origin feat/peran-akses-custom
```

- [ ] **Step 3: Deploy to production**

On `103.94.238.72` as `h414dm1nd51`:

```bash
cd /var/www/meet-go
git fetch origin
git checkout production
git reset --hard <commit-feat/peran-akses-custom>
composer install --no-dev --no-interaction --optimize-autoloader
php artisan migrate --force
npm ci --no-audit --no-fund
npm run build
php artisan optimize:clear
php artisan optimize
sudo systemctl restart meet-go-queue meet-go-scheduler meet-go-collab
sudo systemctl reload php8.4-fpm
```

- [ ] **Step 4: Smoke test production**

1. Login Super Admin.
2. `/admin/peran`: create "Auditor" base Pembaca with `meetings.view`, `admin.audit`.
3. Assign to a test user.
4. Login test user: only audit/dashboard visible; document create hidden; direct POST create returns 403.
5. Edit role permissions; refresh test user; changes apply.
6. Remove test user, delete role.
7. Check `/health` and `laravel.log`.

- [ ] **Step 5: Update deploy README**

Add a short section to `deploy/README.md`:
- `roles`/`role_id` migration
- how to create a custom role
- warning: don't set custom base to Super Admin.

- [ ] **Step 6: Final commit**

```bash
git add deploy/README.md
git commit -m "docs(deploy): document custom roles"
git push origin feat/peran-akses-custom
```

---

## Self-Review Notes

- Spec coverage: CRUD roles (Task 4/7), permissions (Task 1/2/3), user assignment (Task 5/6), UI (Task 7/8), migration (Task 1), tests (Tasks 1-6), deploy (Task 9).
- Baseline view/notifications tested in Task 2/3.
- Notulis compatibility tested in Task 3.
- AI/action item state composition tested in Task 3.
- System role edits affecting null role_id tested in Task 2.
- Custom base Super Admin rejected in Task 4.
- Branch CRUD Super Admin-only tested in Task 3.
