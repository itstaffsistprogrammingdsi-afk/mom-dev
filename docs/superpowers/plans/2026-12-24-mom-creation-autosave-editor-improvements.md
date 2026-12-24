# Rencana Implementasi Perbaikan Pembuatan Dokumen, Autosave, dan Editor MoM

> **Status:** Disetujui untuk diimplementasikan  
> **Spesifikasi:** `docs/superpowers/specs/2026-12-24-mom-creation-autosave-and-editor-improvements-design.md`

## Goal

Menerapkan alur `buat record awal → masuk editor → autosave`, memperbaiki
akses Super Admin, mempercepat badge notifikasi, memperjelas template dan
peserta, menyediakan pemilihan notulis/approver berbasis pengguna aktif,
menampilkan jabatan pada approval/signature/export, serta menambah kontrol
baris spreadsheet tanpa mengubah policy akses dan kompatibilitas dokumen
terenkripsi lama.

## Repository conventions

- Backend Laravel berada di `app/`, migrasi di `database/migrations/`, dan
  feature test memakai PHPUnit di `tests/Feature/`.
- Frontend adalah Inertia/Vue 3/TypeScript di `resources/js/`; semua teks baru
  harus masuk ke locale Indonesia dan Inggris.
- Tidak menimpa file untracked yang sudah ada. Dokumen plan ini adalah file baru
  yang belum ada pada working tree.
- Gunakan route name Ziggy dari frontend, bukan URL hard-coded untuk request
  mutasi.
- Autosave API mengembalikan JSON dan harus tetap mempertahankan pemeriksaan
  policy, sanitasi TipTap, sinkronisasi tag/mention, dan conflict revision.

## Task 1 — Lock down Super Admin scope

**Files:**

- `app/Models/User.php`
- `app/Http/Controllers/Admin/UserController.php`
- `resources/js/pages/Admin/Users/Index.vue`
- `tests/Feature/AdminUserManagementTest.php`
- `tests/Feature/AdminUserRoleAssignmentTest.php`

### Steps

1. Tambahkan invariant pada `User::saving` agar akun dengan role
   `UserRole::SuperAdmin` selalu memiliki `branch_id` dan `division_id` null,
   termasuk saat role berubah melalui jalur selain controller.
2. Ubah `normalizeBranchAssignment()` agar menerima role yang sudah di-resolve
   dan langsung menormalkan kedua scope menjadi null untuk Super Admin. Jangan
   menerapkan syarat cabang Kepala Cabang pada Super Admin.
3. Pertahankan validasi konsistensi cabang/divisi untuk role lain dan perilaku
   proteksi Super Admin terakhir.
4. Di `Admin/Users/Index.vue`, derive `isSuperAdminRole` dari `role_id` yang
   dipilih, kosongkan scope ketika role tersebut dipilih, dan sembunyikan atau
   nonaktifkan field cabang/divisi pada form create/edit. Tampilkan hint bahwa
   Super Admin tidak memerlukan scope.
5. Pastikan update inline tidak mengirim scope lama ketika target user adalah
   Super Admin.
6. Tulis regression test untuk membuat dan memperbarui Super Admin tanpa
   cabang/divisi, memastikan database menyimpan null dan akun tetap dapat
   mengakses area admin/dokumen rahasia. Pertahankan test role custom dan role
   Kepala Cabang yang sudah ada.

### Verification

```powershell
php artisan test --filter="AdminUserManagementTest|AdminUserRoleAssignmentTest|RoleAuthorizationTest"
```

## Task 2 — Make in-app notifications current and processable

**Files:**

- `config/queue.php`
- `app/Notifications/*.php` (semua notification queued yang saat ini
  memanggil `onQueue('notifications')`)
- `app/Http/Middleware/HandleInertiaRequests.php`
- `app/Http/Controllers/NotificationController.php`
- `routes/web.php`
- `resources/js/composables/useUnreadNotifications.ts` (baru)
- `resources/js/components/AppSidebar.vue`
- `resources/js/components/AppSidebarHeader.vue`
- `tests/Feature/NotificationTest.php`

### Steps

1. Tambahkan konfigurasi `queue.notification_queue` berbasis
   `NOTIFICATION_QUEUE` dengan default `default`, lalu ganti literal queue pada
   seluruh notification class menjadi konfigurasi tersebut. Queue khusus tetap
   dapat dipakai deployment dengan mengatur environment variable.
2. Hapus cache 15 detik dari shared `notifications.unread`; gunakan query
   unread langsung pada request Inertia. Hapus invalidasi cache yang tidak lagi
   diperlukan dari `NotificationController`.
3. Tambahkan `NotificationController::unreadCount()` yang mengembalikan
   `{ unread: number }` dan route `notifications.unread-count` dengan
   middleware auth/verified serta throttle ringan.
4. Buat composable singleton yang:
   - menginisialisasi count dari shared Inertia props;
   - melakukan fetch endpoint setiap 10 detik hanya ketika
     `document.visibilityState === 'visible'`;
   - menghentikan interval saat hidden/unmount;
   - refresh pada event `router.on('finish')`;
   - menyediakan `refresh()` agar mark-read dapat segera memperbarui badge.
5. Pakai ref composable yang sama pada sidebar dan header. Pertahankan
   navigasi notifikasi, tampilkan badge jumlah pada sidebar, dan tampilkan
   indikator angka/dot yang accessible pada header.
6. Tambahkan test endpoint count untuk unread/read/mark-all-read dan regression
   bahwa shared prop tidak stale. Tambahkan assertion queue notification
   menggunakan queue default konfigurasi.

### Verification

```powershell
php artisan test --filter=NotificationTest
```

## Task 3 — Add user-backed notetaker and approver identity

**Files:**

- `database/migrations/2026_12_24_000001_add_notetaker_id_to_meetings.php` (baru)
- `app/Models/Meeting.php`
- `app/Http/Controllers/MeetingController.php`
- `app/Services/MeetingApprovalService.php`
- `resources/js/types/index.ts`
- `resources/js/components/minutes/SignatureBlock.vue`
- `resources/js/components/minutes/MinutesCanvas.vue`
- `resources/js/components/MeetingApprovalPanel.vue`
- `resources/js/components/MeetingSignaturePanel.vue`
- `resources/js/pages/Meetings/Create.vue`
- `resources/js/pages/Meetings/Edit.vue`
- `resources/js/pages/Meetings/Show.vue`
- `app/Services/Exports/MeetingExportService.php`
- `resources/views/exports/meeting-minutes-pdf.blade.php`
- `tests/Feature/MeetingNotetakerTest.php`
- `tests/Feature/MeetingApprovalTest.php`
- `tests/Feature/MeetingExportTest.php`

### Steps

1. Add nullable `notetaker_id` foreign key to `meetings` with `nullOnDelete`.
   Keep `notetaker_name` as a snapshot/fallback for existing rows. Add the
   `notetaker()` relation and fillable field to `Meeting`.
2. Extend create/store/autosave/update validation with optional
   `notetaker_id` and `approver_id`. Resolve only active users; approver must
   satisfy `isEligibleApprover()`. Store the selected user id and snapshot
   `notetaker_name`; keep legacy manually stored `approver_name` when no user is
   selected.
3. Load `notetaker:id,name,job_title` and
   `approver:id,name,job_title` (plus creator/approvedBy job titles) in show,
   edit, and export preparation. Return consistent `notetaker`/`approver`
   payloads through the model data.
4. When finalizing a meeting without an explicit request approver, use the
   preselected `meeting.approver_id` before falling back to the legacy flow.
   Keep existing access, self-approval, and supervisory-position checks.
5. In create/edit, replace free-text notetaker/approver inputs with accessible
   selects of active users. Filter approvers to `can_approve`; preserve legacy
   name fallback for old meetings that do not have an id. Update generated
   meeting number when the selected notetaker changes.
6. Pass `creatorJobTitle` and `approverJobTitle` through `MinutesCanvas`,
   `MeetingSignaturePanel`, and `SignatureBlock`. Render the job title beneath
   both names. Include job title in approval rows and show it in
   `MeetingApprovalPanel`.
7. Add job-title lines in the official PDF and Word signature block. Ensure
   `MeetingExportService::prepare()` eagerly loads all required relations.
8. Add regression tests for create/edit selection, legacy fallback, approval
   summary job title, signature display props, and PDF/Word text output.

### Verification

```powershell
php artisan test --filter="MeetingNotetakerTest|MeetingApprovalTest|MeetingExportTest"
```

## Task 4 — Convert Meeting creation into an editor entry point

**Files:**

- `app/Http/Controllers/MeetingController.php`
- `resources/js/pages/Meetings/Create.vue`
- `resources/js/pages/Meetings/Edit.vue`
- `resources/js/i18n/locales/id.json`
- `resources/js/i18n/locales/en.json`
- `tests/Feature/MeetingNotetakerTest.php`
- `tests/Feature/MeetingAutosaveTest.php`
- relevant Inertia/template tests

### Steps

1. Keep `MeetingController::store()` as the first record creation request,
   including selected template, metadata, participants, and initial content,
   but redirect to `meetings.edit` instead of `meetings.show`. Preserve
   encrypted legacy/API payload handling server-side, but do not expose it in
   the new form.
2. Remove `E2eCreateFields`, encryption state, crypto submit branch, and
   encryption imports from `Meetings/Create.vue`. Keep encryption routes and
   editor unlock support for already encrypted meetings.
3. Change the primary action from `saveDraft` to `createDocument` and update
   Indonesian/English copy to `Buat dokumen`/`Create document`.
4. Add searchable template filtering above the existing grouped select so all
   active templates remain selectable. Keep overwrite confirmation when content
   was customized and test that the full active template collection is sent to
   the page.
5. Remove the duplicated “Peserta terpilih” list from the create sidebar.
   Keep the selected count, checkbox list, search, select-all, and clear
   actions; use the selected participant data only for the document preview.
6. In `Meetings/Edit.vue`, remove the manual `Selesai`/submit save action and
   its form patch path. Keep `Lihat dokumen` and the existing autosave status,
   conflict, offline, and encrypted-document support. Add the new id-backed
   notetaker/approver fields to autosave payloads.
7. Update existing create redirect assertions and add a feature test proving
   the created draft opens the editor and then persists a subsequent autosave.

### Verification

```powershell
php artisan test --filter="MeetingNotetakerTest|MeetingAutosaveTest|MeetingTemplateSeederTest|TemplateAndMentionTest"
npm run typecheck
```

## Task 5 — Add Quick Note initial-create + autosave editing

**Files:**

- `app/Http/Controllers/QuickNoteController.php`
- `routes/web.php`
- `resources/js/components/QuickNoteComposer.vue`
- `resources/js/pages/QuickNotes/Create.vue`
- `resources/js/pages/QuickNotes/Edit.vue`
- `resources/js/i18n/locales/quickNotes.id.json`
- `resources/js/i18n/locales/quickNotes.en.json`
- `tests/Feature/QuickNoteTest.php`

### Steps

1. Extract Quick Note update persistence into a private service/controller
   method shared by the existing `update()` redirect endpoint and a new
   `autosave()` JSON endpoint. The shared path must sanitize content, resolve
   title, handle blob/legacy images, remove unreferenced files, sync mentions,
   log confidentiality changes, and notify newly created mentions.
2. Normalize JSON/form-data `content` and `mentions` input before validation so
   `fetch` with `FormData` can carry editor content and response-hour settings.
   Keep the current image validation and limit.
3. Add `PATCH quick-notes/{quickNote}/autosave` with update authorization and
   JSON response containing `saved_at`, the current note fields/content, and
   synchronized mentions.
4. Change `store()` success redirect to `quick-notes.edit`, retaining the
   initial create action and legacy full-update endpoint.
5. In `QuickNoteComposer`, leave the create form submit as `Buat catatan`.
   For an existing note, remove the manual save button and add debounced
   autosave state (`idle`, `saving`, `saved`, `error`, `offline`) with a
   1.5-second delay, visibility-safe online/offline handling, and a
   before-unload guard for unsaved changes.
6. Send title, confidentiality, content, mentions, response hours, and newly
   selected photos to the autosave endpoint. After success, replace local blob
   content with the server content, clear uploaded files/object URLs, and avoid
   scheduling a duplicate save from the response update.
7. Add copy for `Buat catatan`, `Tersimpan otomatis`, `Menyimpan...`,
   `Offline`, and `Gagal menyimpan` in both locale files.
8. Add feature tests for create redirect, autosave title/content/mentions,
   autosave image handling, authorization, and notification dispatch parity
   with the existing update endpoint.

### Verification

```powershell
php artisan test --filter=QuickNoteTest
npm run typecheck
```

## Task 6 — Spreadsheet row-count and right-bottom plus action

**Files:**

- `resources/js/components/minutes/MinutesSheet.vue`
- `resources/js/i18n/locales/id.json`
- `resources/js/i18n/locales/en.json`

### Steps

1. Change `addRow()` to accept a count and clamp it to `1..50`.
2. Add a numeric row-count input and `Tambah baris` action in the sheet
   toolbar. Keep Enter-on-last-row behavior adding one row and preserve row
   block IDs.
3. Add a single icon-only `+` button in the bottom-right spreadsheet cell
   area; it adds one row and moves focus to the first cell of the new row.
   Keep the minimum-one-row delete guard.
4. Add accessible labels and copy for row count/plus action.

### Verification

```powershell
npm run typecheck
npm run build
```

## Task 7 — Copy, integration checks, and cleanup

**Files:**

- `resources/js/i18n/locales/id.json`
- `resources/js/i18n/locales/en.json`
- `resources/js/i18n/locales/quickNotes.id.json`
- `resources/js/i18n/locales/quickNotes.en.json`
- any files flagged by typecheck/formatter

### Steps

1. Search for user-facing `Simpan draf`, `Simpan Quick Note`, or ambiguous
   create labels and replace only the create/editor actions covered by this
   release. Do not change unrelated decision/task save actions.
2. Confirm create pages contain no `E2eCreateFields` reference or encryption
   controls while old encrypted meetings still render unlock/password-change
   support in edit/show.
3. Confirm all newly introduced job-title fields are nullable-safe and all
   locales have matching keys.
4. Run the complete backend and frontend verification suite. Fix only issues
   caused by this implementation; do not revert unrelated working-tree files.

### Final verification

```powershell
php artisan test
npm run typecheck
npm run build
npm run format:check
```
