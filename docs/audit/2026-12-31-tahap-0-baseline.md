# Tahap 0 — Baseline Meet-Go (MoM)

- Tanggal: 31 Desember 2026
- Commit acuan: `078e139` (`chore: label Satu DSI login`)
- Branch: `chore/tahap-0-pengaman`
- PHP: 8.4.26 (cli)
- Node: v24.20.0
- npm: 11.19.0

## Ringkasan hasil

| Pemeriksaan | Perintah | Status | Catatan |
|---|---|---|---|
| Tes Laravel | `php artisan test` | Gagal | 436 passed, 1 failed, 2225 assertions, 55.71s |
| Format PHP (Pint) | `vendor/bin/pint --test` | Gagal | 382 file diperiksa, 28 file bermasalah |
| Lint frontend | `npx eslint .` | Gagal | 1 error |
| Typecheck | `npm run typecheck` | Lulus | `vue-tsc --noEmit` tanpa error |
| Build | `npm run build` | Lulus | Vite 6.1.1, 2858 modul, 20.56s |

Catatan: `npm run lint` yang lama memakai `eslint . --fix`, sehingga baseline
diambil dengan `npx eslint .` agar tidak mengubah file. Script `lint:check`
ditambahkan untuk CI.

## Detail kegagalan

### Tes Laravel

`Tests\Feature\MeetingAutosaveTest::test_autosave_conflict_returns_current_content_for_revision_recovery`
gagal di `tests/Feature/MeetingAutosaveTest.php:305`.

`assertJsonPath('current_content', $currentContent)` membandingkan array secara
identik, tetapi urutan key node teks dari respons (`type` lalu `text`) berbeda
dengan fixture tes (`text` lalu `type`). Nilai data sama.

### Pint (28 file)

- `app/Http/Controllers/Auth/KeycloakAuthController.php`
- `app/Http/Controllers/MeetingApprovalController.php`
- `app/Http/Controllers/MeetingController.php`
- `app/Http/Controllers/MeetingSignatureController.php`
- `app/Http/Controllers/NotificationController.php`
- `app/Http/Controllers/QuickNoteController.php`
- `app/Policies/MeetingPolicy.php`
- `app/Services/Ai/AiSummaryEditingService.php`
- `app/Services/MeetingCommentService.php`
- `app/Services/MeetingPresenceService.php`
- `app/Services/MeetingPresentationService.php`
- `app/Services/TemplateContentFactory.php`
- `bootstrap/app.php`
- `database/migrations/2026_11_09_000004_add_keycloak_id_to_users_table.php`
- `database/migrations/2026_11_26_000007_add_enum_check_constraints.php`
- `routes/settings.php`
- `routes/web.php`
- `scripts/benchmark-search.php`
- `tests/Feature/AdminUserRoleAssignmentTest.php`
- `tests/Feature/CollabTokenTest.php`
- `tests/Feature/MeetingApprovalTest.php`
- `tests/Feature/MeetingAutosaveTest.php`
- `tests/Feature/MeetingCommentTest.php`
- `tests/Feature/MeetingDeletionTest.php`
- `tests/Feature/MeetingDispatchTest.php`
- `tests/Feature/MeetingExportTest.php`
- `tests/Feature/MeetingMemberSyncTest.php`
- `tests/Feature/PageSmokeTest.php`

### ESLint

- `resources/js/pages/auth/Login.vue:41:7` — `'showGoogleNotice' is assigned a
  value but never used` (`@typescript-eslint/no-unused-vars`).

## Tindak lanjut

Kegagalan baseline di atas sudah dibereskan di branch yang sama tanpa mengubah
perilaku aplikasi:

- Pint merapikan format 28 file.
- `Login.vue` dibersihkan dari kode notice Google yang tidak terpakai.
- Assertion `MeetingAutosaveTest` memeriksa nilai node teks per path, tidak lagi
  bergantung pada urutan key JSON.

Hasil ulang: `php artisan test` 437 passed (2228 assertions), `pint --test`
lulus, `lint:check` lulus, `typecheck` lulus, `build` lulus.

## CI

`.github/workflows/ci.yml` menjalankan kelima pemeriksaan pada push ke `main`,
pull request, dan `workflow_dispatch`, memakai PostgreSQL 16 (`mom_test`) serta
PHP 8.4 dan Node 22.
