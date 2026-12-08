# Dokumen Terenkripsi End-to-End (E2E) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Membuat dokumen yang isinya dienkripsi di browser dengan password, sehingga server hanya menyimpan ciphertext dan penerima harus login + memasukkan password untuk membuka isi.

**Architecture:** Browser menurunkan KEK dari password (PBKDF2-SHA256), membungkus DEK acak dengan KEK (AES-256-GCM), lalu mengenkripsi payload Tiptap dengan DEK. Server hanya menyimpan wrapper ciphertext dan material kunci terbungkus; server tidak pernah menerima password atau plaintext. DEK di-cache di memori per user+dokumen dan dibuang saat reload, logout, atau lock.

**Tech Stack:** Laravel 13 / PHP 8.4, PostgreSQL 18, Vue 3 + Inertia 3 + TypeScript, Web Crypto API (PBKDF2-SHA256, AES-256-GCM), PHPUnit 12, Playwright smoke script.

**Spec:** `docs/superpowers/specs/2026-12-08-dokumen-terenkripsi-design.md`

## Global Constraints

- Versi payload E2E: `{"__mom_e2e":1,"v":1,"nonce":"<base64 12 byte>","ciphertext":"<base64>"}`.
- PBKDF2-SHA256: salt acak 16 byte per dokumen, iterasi 310.000, rentang server 100.000–1.000.000.
- DEK acak 256-bit; dibungkus AES-256-GCM memakai KEK dan nonce 12 byte.
- `e2e_wrapped_key` = base64 dari `nonce[12] || wrapped_dek[48]` (total 60 byte).
- Password minimal 12 karakter; tidak pernah dikirim ke server; tidak dapat dipulihkan.
- Enkripsi hanya dipilih saat membuat dokumen baru. Dokumen lama tidak dimigrasikan; enkripsi tidak dapat dihapus pada fase ini.
- Untuk dokumen E2E: `content_text` selalu `null`; AI, ekspor PDF/Word, kolaborasi real-time, pencarian isi, dan Tracko dimatikan.
- Share E2E hanya link-only; lampiran PDF ditolak server.
- Password, DEK, dan ciphertext tidak boleh muncul di URL, log, audit, atau notifikasi.
- Semua teks UI baru wajib tersedia di `id.json` dan `en.json`.

## File Map

**Backend baru**
- `database/migrations/2026_12_08_000002_add_e2e_encryption_to_meetings.php`
- `app/Services/E2ePayloadValidator.php`
- `app/Http/Controllers/MeetingEncryptionController.php`
- `tests/Unit/E2ePayloadValidatorTest.php`
- `tests/Feature/MeetingEncryptionTest.php`
- `tests/Feature/MeetingEncryptionGuardsTest.php`

**Backend diubah**
- `app/Models/Meeting.php`
- `app/Http/Controllers/MeetingController.php`
- `app/Http/Controllers/MeetingShareController.php`
- `app/Http/Controllers/MeetingExportController.php`
- `app/Http/Controllers/MeetingAiController.php`
- `app/Http/Controllers/CollabTokenController.php`
- `app/Http/Controllers/MeetingTrackoController.php`
- `app/Http/Controllers/TrackoIntegrationController.php`
- `app/Http/Controllers/GlobalSearchController.php`
- `app/Jobs/SyncMeetingToTracko.php`
- `app/Services/Ai/AiSummaryService.php`
- `app/Policies/MeetingPolicy.php`
- `app/Mail/MeetingSharedMail.php`
- `resources/views/emails/meeting-shared.blade.php`
- `routes/web.php`

**Frontend baru**
- `resources/js/lib/e2e.ts`
- `resources/js/lib/e2e-key-store.ts`
- `resources/js/components/E2eCreateFields.vue`
- `resources/js/components/E2eUnlockDialog.vue`
- `resources/js/components/E2eSecureContent.vue`
- `resources/js/components/E2ePasswordChangeDialog.vue`
- `scripts/test-e2e-crypto.mjs`
- `scripts/smoke-encryption.mjs`

**Frontend diubah**
- `resources/js/lib/tiptap.ts`
- `resources/js/types/index.ts`
- `resources/js/app.ts`
- `resources/js/pages/Meetings/Create.vue`
- `resources/js/pages/Meetings/Edit.vue`
- `resources/js/pages/Meetings/Show.vue`
- `resources/js/i18n/locales/id.json`
- `resources/js/i18n/locales/en.json`
- `package.json`
- `docs/IMPLEMENTATION-STATUS.md`

---

### Task 1: Fondasi E2E — migration, model, validator

**Files:**
- Create: `database/migrations/2026_12_08_000002_add_e2e_encryption_to_meetings.php`
- Create: `app/Services/E2ePayloadValidator.php`
- Modify: `app/Models/Meeting.php`
- Create: `tests/Unit/E2ePayloadValidatorTest.php`
- Create: `tests/Feature/MeetingEncryptionTest.php`

**Interfaces:**
- Produces: `Meeting::isE2eEncrypted(): bool`
- Produces: `Meeting::e2eEncryptionPayload(): ?array` dengan key `wrapped_key`, `kdf_salt`, `kdf_iterations`, `version`
- Produces: `E2ePayloadValidator::looksLikeWrapper(mixed $content): bool`
- Produces: `E2ePayloadValidator::assertWrapper(mixed $content): void`
- Produces: `E2ePayloadValidator::assertNotWrapper(mixed $content): void`
- Produces: `E2ePayloadValidator::validateKeyMaterial(array $material, string $errorPrefix = 'e2e'): array` dengan key `wrapped_key`, `kdf_salt`, `kdf_iterations`, `version`

- [ ] **Step 1: Tulis tes validator yang gagal**

Buat `tests/Unit/E2ePayloadValidatorTest.php`:

```php
public function test_valid_wrapper_and_material_are_accepted(): void
{
    $validator = new E2ePayloadValidator;
    $validator->assertWrapper($this->wrapper());
    $material = $validator->validateKeyMaterial($this->material());

    $this->assertSame(60, strlen(base64_decode($material['wrapped_key'], true)));
    $this->assertSame(16, strlen(base64_decode($material['kdf_salt'], true)));
    $this->assertSame(310000, $material['kdf_iterations']);
}

public function test_wrapper_with_wrong_nonce_length_is_rejected(): void
{
    $this->expectException(ValidationException::class);
    (new E2ePayloadValidator)->assertWrapper([
        '__mom_e2e' => 1, 'v' => 1,
        'nonce' => base64_encode('short'),
        'ciphertext' => base64_encode(random_bytes(32)),
    ]);
}
```

Tambahkan helper di kelas tes:

```php
private function wrapper(): array
{
    return [
        '__mom_e2e' => 1,
        'v' => 1,
        'nonce' => base64_encode(random_bytes(12)),
        'ciphertext' => base64_encode(random_bytes(64)),
    ];
}

private function material(): array
{
    return [
        'wrapped_key' => base64_encode(random_bytes(60)),
        'kdf_salt' => base64_encode(random_bytes(16)),
        'kdf_iterations' => 310000,
        'version' => 1,
    ];
}
```

Tes tambahan:
- `test_material_below_minimum_iterations_is_rejected`
- `test_wrapper_without_marker_is_not_detected`
- `test_plain_content_is_not_a_wrapper`

- [ ] **Step 2: Jalankan tes untuk memastikan gagal**

Run: `php artisan test tests/Unit/E2ePayloadValidatorTest.php`
Expected: FAIL karena class `E2ePayloadValidator` belum ada.

- [ ] **Step 3: Buat migration**

Buat migration dengan kolom berikut pada `meetings`:

```php
$table->boolean('is_e2e_encrypted')->default(false)->after('content_text')->index();
$table->text('e2e_wrapped_key')->nullable()->after('is_e2e_encrypted');
$table->string('e2e_kdf_salt', 64)->nullable()->after('e2e_wrapped_key');
$table->unsignedInteger('e2e_kdf_iterations')->nullable()->after('e2e_kdf_salt');
$table->unsignedSmallInteger('e2e_version')->default(1)->after('e2e_kdf_iterations');
```

`down()` menghapus kelima kolom.

- [ ] **Step 4: Update model `Meeting`**

Tambahkan kolom baru ke `$fillable`, casts `is_e2e_encrypted => boolean`, `e2e_kdf_iterations => integer`, `e2e_version => integer`. Tambahkan `e2e_wrapped_key`, `e2e_kdf_salt`, `e2e_kdf_iterations`, `e2e_version` ke `$hidden` (material tetap dikirim lewat prop eksplisit).

Tambahkan:

```php
public function isE2eEncrypted(): bool
{
    return (bool) $this->is_e2e_encrypted;
}

public function e2eEncryptionPayload(): ?array
{
    if (! $this->isE2eEncrypted() || blank($this->e2e_wrapped_key)) {
        return null;
    }

    return [
        'wrapped_key' => (string) $this->e2e_wrapped_key,
        'kdf_salt' => (string) $this->e2e_kdf_salt,
        'kdf_iterations' => (int) $this->e2e_kdf_iterations,
        'version' => (int) $this->e2e_version,
    ];
}
```

- [ ] **Step 5: Implementasi `E2ePayloadValidator`**

Konstanta: `MAX_CONTENT_BYTES = 5 * 1024 * 1024`, `WRAPPED_KEY_BYTES = 60`, `SALT_BYTES = 16`, `NONCE_BYTES = 12`, `MIN_ITERATIONS = 100000`, `MAX_ITERATIONS = 1000000`.

Aturan:
- `looksLikeWrapper` cukup mengecek `is_array($content) && array_key_exists('__mom_e2e', $content)`.
- `assertWrapper` melempar `ValidationException::withMessages(['content' => '...'])` jika marker/versi/nonce/ciphertext/ukuran tidak valid.
- `assertNotWrapper` melempar error `content` jika `looksLikeWrapper` benar.
- `validateKeyMaterial` melempar error `e2e.*` jika wrapped key ≠ 60 byte, salt ≠ 16 byte, iterasi di luar rentang, atau versi ≠ 1.

- [ ] **Step 6: Tulis tes persistensi model**

Di `tests/Feature/MeetingEncryptionTest.php` (tambahkan juga helper `wrapper()`/`material()` yang sama seperti kelas unit test):

```php
public function test_meeting_persists_e2e_columns(): void
{
    $meeting = Meeting::factory()->create([
        'is_e2e_encrypted' => true,
        'e2e_wrapped_key' => $this->material()['wrapped_key'],
        'e2e_kdf_salt' => $this->material()['kdf_salt'],
        'e2e_kdf_iterations' => 310000,
        'e2e_version' => 1,
    ]);

    $this->assertTrue($meeting->fresh()->isE2eEncrypted());
    $this->assertSame(310000, $meeting->fresh()->e2eEncryptionPayload()['kdf_iterations']);
}
```

- [ ] **Step 7: Jalankan tes**

Run: `php artisan test tests/Unit/E2ePayloadValidatorTest.php tests/Feature/MeetingEncryptionTest.php`
Expected: PASS.

- [ ] **Step 8: Commit**

```bash
git add database/migrations/2026_12_08_000002_add_e2e_encryption_to_meetings.php app/Models/Meeting.php app/Services/E2ePayloadValidator.php tests/Unit/E2ePayloadValidatorTest.php tests/Feature/MeetingEncryptionTest.php
git commit -m "feat(encryption): add e2e meeting schema and payload validation"
```

---

### Task 2: Membuat dokumen E2E

**Files:**
- Modify: `app/Http/Controllers/MeetingController.php:125-208`
- Modify: `tests/Feature/MeetingEncryptionTest.php`

**Interfaces:**
- Consumes: `E2ePayloadValidator` dan helper `Meeting` dari Task 1.
- Produces: request `POST /notulen` menerima `content` wrapper + `e2e` material; menyimpan `is_e2e_encrypted = true`, `content_text = null`.

- [ ] **Step 1: Tulis tes create yang gagal**

Tes di `MeetingEncryptionTest`:
- `test_encrypted_document_is_created_with_ciphertext_and_key_material`
- `test_create_rejects_key_material_with_plaintext_content`
- `test_create_rejects_ciphertext_without_key_material`
- `test_create_logs_encryption_enabled`
- `test_create_does_not_sync_tags_for_encrypted_document`

Contoh assertion utama:

```php
$this->actingAs($creator)->post(route('meetings.store'), [
    'title' => 'Rapat Rahasia',
    'meeting_type' => 'division',
    'confidentiality' => 'open',
    'content' => $wrapper,
    'e2e' => $material,
])->assertRedirect();

$fresh = Meeting::query()->latest('id')->firstOrFail();
$this->assertTrue($fresh->is_e2e_encrypted);
$this->assertSame($wrapper, $fresh->content);
$this->assertNull($fresh->getRawOriginal('content_text'));
$this->assertSame($material['wrapped_key'], $fresh->getRawOriginal('e2e_wrapped_key'));
$this->assertDatabaseHas('audit_logs', ['action' => 'meeting.encryption_enabled', 'meeting_id' => $fresh->id]);
```

Untuk tes tag: `$this->mock(MeetingTagSynchronizer::class)->shouldNotReceive('sync');`.

- [ ] **Step 2: Jalankan tes untuk memastikan gagal**

Run: `php artisan test tests/Feature/MeetingEncryptionTest.php --filter=create`
Expected: FAIL karena endpoint masih menolak/menyanitasi wrapper.

- [ ] **Step 3: Update `MeetingController@store`**

Inject `E2ePayloadValidator $e2e`. Tambahkan rule `'e2e' => ['nullable', 'array']`.

Alur:
1. `$isE2e = is_array($validated['e2e'] ?? null);`
2. Jika E2E: `$material = $e2e->validateKeyMaterial($validated['e2e']); $e2e->assertWrapper($validated['content'] ?? null); $content = $validated['content']; $contentText = null;`
3. Jika bukan E2E: `$e2e->assertNotWrapper($validated['content'] ?? null);` lalu jalankan sanitizer/parser seperti sekarang.
4. Simpan `is_e2e_encrypted`, `e2e_wrapped_key`, `e2e_kdf_salt`, `e2e_kdf_iterations`, `e2e_version`.
5. Jangan panggil `$tagger->sync()` untuk E2E.
6. Catat audit `meeting.encryption_enabled` tanpa isi/password.

Pastikan `collect($validated)->except([...])` juga mengecualikan `e2e`.

- [ ] **Step 4: Jalankan tes**

Run: `php artisan test tests/Feature/MeetingEncryptionTest.php --filter=create`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/MeetingController.php tests/Feature/MeetingEncryptionTest.php
git commit -m "feat(encryption): accept e2e payload when creating meetings"
```

---

### Task 3: Baca, update, autosave, dan restore versi E2E

**Files:**
- Modify: `app/Http/Controllers/MeetingController.php:210-316,318-460,575-598`
- Modify: `tests/Feature/MeetingEncryptionTest.php`

**Interfaces:**
- Consumes: validator + model dari Task 1.
- Produces: `GET /notulen/{meeting}` mengirim `contentHtml = ''` dan prop `encryption`; `PATCH` update/autosave menyimpan wrapper tanpa sanitizer.

- [ ] **Step 1: Tulis tes yang gagal**

Tes:
- `test_show_returns_empty_html_and_encryption_material`
- `test_update_stores_new_wrapper_and_keeps_content_text_null`
- `test_autosave_stores_wrapper`
- `test_update_rejects_plaintext_for_encrypted_document`
- `test_autosave_rejects_plaintext_for_encrypted_document`
- `test_restore_version_keeps_wrapper`
- `test_finalize_snapshots_wrapper_without_content_text`

Contoh assertion show:

```php
$this->actingAs($creator)->get(route('meetings.show', $meeting))
    ->assertOk()
    ->assertInertia(fn (Assert $page) => $page
        ->where('meeting.is_e2e_encrypted', true)
        ->where('contentHtml', '')
        ->where('encryption.kdf_iterations', 310000)
        ->where('can.generateAi', false));
```

Contoh assertion update:

```php
$this->actingAs($creator)->patch(route('meetings.update', $meeting), [
    'title' => $meeting->title,
    'confidentiality' => 'open',
    'content' => $newWrapper,
])->assertRedirect();

$this->assertSame($newWrapper, $meeting->fresh()->content);
$this->assertNull($meeting->fresh()->getRawOriginal('content_text'));
```

- [ ] **Step 2: Jalankan tes untuk memastikan gagal**

Run: `php artisan test tests/Feature/MeetingEncryptionTest.php --filter="show|update|autosave|restore"`
Expected: FAIL.

- [ ] **Step 3: Update `show` dan `edit`**

- `contentHtml`: `$meeting->isE2eEncrypted() ? '' : $renderer->render($meeting->content)`.
- Tambahkan prop `'encryption' => $meeting->e2eEncryptionPayload()` di `show` dan `edit`.
- `can.generateAi` false untuk E2E.
- Di `edit`, `collab` harus `null` untuk E2E dan tambahkan `can.changeEncryptionPassword`.

- [ ] **Step 4: Update `autosave`, `update`, `restoreVersion`**

Inject `E2ePayloadValidator`. Untuk dokumen E2E:
- Jika `content` dikirim, `assertWrapper`; jika tidak, pakai `$meeting->content`.
- `content_text = null`.
- Jangan panggil sanitizer/parser/tagger.

Untuk dokumen non-E2E:
- `assertNotWrapper` pada content yang dikirim.
- Perilaku lama dipertahankan.

`restoreVersion` juga harus `assertWrapper($version->content)` untuk E2E dan melewati tagger.

Saat memanggil `$meeting->update([...])` di `update`, pastikan `content` dikecualikan dari spread `$validated` (`->except(['notetaker_name', 'content'])`) agar wrapper yang sudah divalidasi tidak tertimpa nilai mentah.

- [ ] **Step 5: Jalankan tes**

Run: `php artisan test tests/Feature/MeetingEncryptionTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/MeetingController.php tests/Feature/MeetingEncryptionTest.php
git commit -m "feat(encryption): handle encrypted show, update, autosave, and restore"
```

---

### Task 4: Ganti password dan audit unlock

**Files:**
- Create: `app/Http/Controllers/MeetingEncryptionController.php`
- Modify: `routes/web.php`
- Modify: `tests/Feature/MeetingEncryptionTest.php`

**Interfaces:**
- Produces: `PATCH /notulen/{meeting}/password-dokumen` (`meetings.encryption.password`)
- Produces: `POST /notulen/{meeting}/enkripsi-dibuka` (`meetings.encryption.unlock`)

- [ ] **Step 1: Tulis tes yang gagal**

Tes:
- `test_creator_can_change_encryption_password`
- `test_password_change_is_rejected_for_plaintext_document`
- `test_unlock_is_recorded_in_audit`
- `test_unrelated_user_cannot_change_encryption_password`

Assertion:

```php
$newMaterial = $this->material();

$this->actingAs($creator)->patch(route('meetings.encryption.password', $meeting), $newMaterial)
    ->assertRedirect()
    ->assertSessionHas('success');

$fresh = $meeting->fresh();
$this->assertSame($newMaterial['wrapped_key'], $fresh->getRawOriginal('e2e_wrapped_key'));
$this->assertDatabaseHas('audit_logs', ['action' => 'meeting.encryption_password_changed', 'meeting_id' => $meeting->id]);
```

- [ ] **Step 2: Jalankan tes untuk memastikan gagal**

Run: `php artisan test tests/Feature/MeetingEncryptionTest.php --filter="password|unlock"`
Expected: FAIL karena route/controller belum ada.

- [ ] **Step 3: Buat controller**

`MeetingEncryptionController`:
- `updatePassword(Request $request, Meeting $meeting, E2ePayloadValidator $validator, AuditLogger $audit): RedirectResponse`
  - `$this->authorize('update', $meeting)`.
  - `abort_unless($meeting->isE2eEncrypted(), 422)`.
  - Validasi flat field `wrapped_key`, `kdf_salt`, `kdf_iterations`, `version`.
  - `$validator->validateKeyMaterial($validated, '')` agar error muncul pada field flat, bukan `e2e.*`.
  - Update kolom `e2e_*`.
  - Audit `meeting.encryption_password_changed`.
  - `back()->with('success', 'Password dokumen diganti.')`.
- `unlocked(Request $request, Meeting $meeting, AuditLogger $audit): JsonResponse`
  - `$this->authorize('view', $meeting)`.
  - `abort_unless($meeting->isE2eEncrypted(), 422)`.
  - Audit `meeting.encryption_unlocked`.
  - Return `['ok' => true]`.

- [ ] **Step 4: Daftarkan route**

Di grup `auth, verified`:

```php
Route::patch('notulen/{meeting}/password-dokumen', [MeetingEncryptionController::class, 'updatePassword'])
    ->name('meetings.encryption.password');
Route::post('notulen/{meeting}/enkripsi-dibuka', [MeetingEncryptionController::class, 'unlocked'])
    ->middleware('throttle:30,1')
    ->name('meetings.encryption.unlock');
```

- [ ] **Step 5: Jalankan tes**

Run: `php artisan test tests/Feature/MeetingEncryptionTest.php --filter="password|unlock"`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/MeetingEncryptionController.php routes/web.php tests/Feature/MeetingEncryptionTest.php
git commit -m "feat(encryption): add password change and unlock audit endpoints"
```

---

### Task 5: Kunci semua fitur yang membocorkan isi

**Files:**
- Modify: `app/Http/Controllers/MeetingShareController.php`
- Modify: `app/Http/Controllers/MeetingExportController.php`
- Modify: `app/Http/Controllers/MeetingAiController.php`
- Modify: `app/Http/Controllers/CollabTokenController.php`
- Modify: `app/Http/Controllers/MeetingTrackoController.php`
- Modify: `app/Http/Controllers/TrackoIntegrationController.php`
- Modify: `app/Http/Controllers/GlobalSearchController.php`
- Modify: `app/Jobs/SyncMeetingToTracko.php`
- Modify: `app/Services/Ai/AiSummaryService.php`
- Modify: `app/Policies/MeetingPolicy.php`
- Modify: `app/Mail/MeetingSharedMail.php`
- Modify: `resources/views/emails/meeting-shared.blade.php`
- Create: `tests/Feature/MeetingEncryptionGuardsTest.php`

**Interfaces:**
- Consumes: `Meeting::isE2eEncrypted()`.
- Produces: semua endpoint mengembalikan 403/422 untuk dokumen E2E; share link-only tetap berhasil.

- [ ] **Step 1: Tulis tes guard yang gagal**

Buat `tests/Feature/MeetingEncryptionGuardsTest.php` dengan helper meeting E2E seperti Task 2. Tes:
- `test_export_pdf_and_docx_are_forbidden`
- `test_ai_endpoints_are_forbidden`
- `test_collab_token_is_forbidden_and_edit_page_has_no_collab`
- `test_tracko_push_and_retry_are_forbidden`
- `test_action_item_from_encrypted_meeting_cannot_be_pushed_to_tracko`
- `test_share_rejects_pdf_attachment`
- `test_share_link_only_still_sends_email`
- `test_global_search_excludes_encrypted_documents`
- `test_meeting_list_search_matches_title_but_not_ciphertext`

Contoh:

```php
$this->actingAs($creator)->get(route('meetings.export.pdf', $meeting))->assertForbidden();
$this->actingAs($creator)->get(route('meetings.export.word', $meeting))->assertForbidden();
$this->actingAs($creator)->post(route('meetings.ai.generate', $meeting))->assertForbidden();
$this->actingAs($creator)->post(route('collab.token', $meeting))->assertForbidden();
$this->actingAs($creator)->postJson(route('meetings.tracko.store', $meeting), ['board_id' => (string) Str::uuid()])->assertForbidden();
```

- [ ] **Step 2: Jalankan tes untuk memastikan gagal**

Run: `php artisan test tests/Feature/MeetingEncryptionGuardsTest.php`
Expected: FAIL.

- [ ] **Step 3: Tambahkan guard backend**

- `MeetingExportController`: `abort_if($meeting->isE2eEncrypted(), 403, 'Dokumen terenkripsi tidak dapat diekspor.')` di `pdf` dan `docx`.
- `MeetingAiController`: guard `generate`, `status`; untuk `approve`, `reject`, `update`, `applyToMeeting` guard `$aiSummary->meeting`.
- `AiSummaryService::generate`: lempar `AiException` jika meeting E2E.
- `CollabTokenController`: `abort_if(..., 403)`.
- `MeetingTrackoController`: guard `store`, `status`, `retry`.
- `MeetingPolicy::pushToTracko`: return `false` untuk E2E.
- `TrackoIntegrationController@store`: 403 jika meeting E2E.
- `SyncMeetingToTracko::handle`: jika E2E, set `tracko_sync_status = Failed` dengan pesan jelas lalu return.
- `GlobalSearchController`: tambahkan `->where('is_e2e_encrypted', false)`.
- `MeetingShareController`: jika E2E dan `include_pdf`, lempar `ValidationException` pada field `include_pdf`.
- `MeetingSharedMail`: kirim `isEncrypted` ke view; view menampilkan catatan bahwa penerima harus login dan memasukkan password, dan tidak menawarkan PDF.

- [ ] **Step 4: Jalankan tes guard**

Run: `php artisan test tests/Feature/MeetingEncryptionGuardsTest.php`
Expected: PASS.

- [ ] **Step 5: Jalankan regresi terkait**

Run: `php artisan test tests/Feature/MeetingShareTest.php tests/Feature/MeetingExportTest.php tests/Feature/CollabTokenTest.php tests/Feature/MeetingTrackoTest.php tests/Feature/GlobalSearchTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers app/Jobs/SyncMeetingToTracko.php app/Services/Ai/AiSummaryService.php app/Policies/MeetingPolicy.php app/Mail/MeetingSharedMail.php resources/views/emails/meeting-shared.blade.php tests/Feature/MeetingEncryptionGuardsTest.php
git commit -m "feat(encryption): block export, AI, collab, tracko, and PDF share for e2e"
```

---

### Task 6: Library kripto frontend, key store, sanitizer, dan tipe

**Files:**
- Create: `resources/js/lib/e2e.ts`
- Create: `resources/js/lib/e2e-key-store.ts`
- Create: `scripts/test-e2e-crypto.mjs`
- Modify: `resources/js/lib/tiptap.ts`
- Modify: `resources/js/types/index.ts`
- Modify: `resources/js/app.ts`
- Modify: `package.json`

**Interfaces:**
- Produces: `createEncryption(password): Promise<{ dek: CryptoKey; material: E2eKeyMaterial }>`
- Produces: `unwrapDek(material, password): Promise<CryptoKey>`
- Produces: `rewrapDek(dek, password): Promise<E2eKeyMaterial>`
- Produces: `encryptContent(dek, content): Promise<E2eWrapper>`
- Produces: `decryptContent(dek, wrapper): Promise<JSONContent>`
- Produces: `isE2eWrapper(value): value is E2eWrapper`
- Produces: `isCryptoAvailable(): boolean`
- Produces: `notifyEncryptionUnlocked(meetingId): Promise<void>`
- Produces: `sanitizeE2eContent(content): JSONContent`
- Produces: `setDek(userId, meetingId, key)`, `getDek(userId, meetingId)`, `clearDek(userId, meetingId)`, `clearAllDeks()`

- [ ] **Step 1: Tulis tes kripto Node yang gagal**

Buat `scripts/test-e2e-crypto.mjs` memakai `node:test` dan `node:assert/strict`, impor langsung dari `../resources/js/lib/e2e.ts` dan `sanitizeE2eContent` dari `../resources/js/lib/tiptap.ts` (Node 25 mendukung type stripping; `tiptap.ts` hanya memakai `import type`).

Tes wajib:
- round-trip: `createEncryption` → `encryptContent` → `unwrapDek` → `decryptContent` menghasilkan content yang sama;
- ciphertext tidak mengandung teks asli;
- password salah gagal unwrap;
- ciphertext diubah gagal decrypt;
- `rewrapDek` dengan password baru: password lama gagal, password baru berhasil dan DEK yang sama membuka ciphertext lama;
- `sanitizeE2eContent` membuang mark link `javascript:`, membuang image eksternal, mempertahankan `colwidth` dan mention, serta membuang node tak dikenal.

Contoh:

```js
test('encrypt/decrypt round trip', async () => {
    const content = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Rahasia akuisisi' }] }] };
    const { dek, material } = await createEncryption('password-yang-panjang');
    const wrapper = await encryptContent(dek, content);

    assert.equal(wrapper.__mom_e2e, 1);
    assert.equal(JSON.stringify(wrapper).includes('Rahasia akuisisi'), false);

    const opened = await unwrapDek(material, 'password-yang-panjang');
    assert.deepEqual(await decryptContent(opened, wrapper), content);
});
```

- [ ] **Step 2: Jalankan tes untuk memastikan gagal**

Run: `node --test scripts/test-e2e-crypto.mjs`
Expected: FAIL karena `resources/js/lib/e2e.ts` belum ada.

- [ ] **Step 3: Implementasi `resources/js/lib/e2e.ts`**

Detail algoritma:
- `bytesToBase64`/`base64ToBytes` memakai `btoa`/`atob`.
- `deriveKek`: `importKey('raw', TextEncoder(password), 'PBKDF2', false, ['deriveKey'])` lalu `deriveKey({name:'PBKDF2', salt, iterations, hash:'SHA-256'}, ..., {name:'AES-GCM', length:256}, false, ['wrapKey','unwrapKey'])`.
- `createEncryption`: generate DEK 256-bit extractable dengan usage `['encrypt','decrypt','wrapKey']` (butuh `wrapKey` untuk ganti password), panggil `rewrapDek`.
- `rewrapDek`: salt 16 byte, IV 12 byte, `crypto.subtle.wrapKey('raw', dek, kek, {name:'AES-GCM', iv})`, gabungkan `iv || wrapped` lalu base64.
- `unwrapDek`: decode blob, validasi 60 byte, split IV 12 byte, `crypto.subtle.unwrapKey('raw', wrapped, kek, {name:'AES-GCM', iv}, {name:'AES-GCM', length:256}, true, ['encrypt','decrypt','wrapKey'])`.
- `encryptContent`: IV 12 byte, `JSON.stringify(content)`, `crypto.subtle.encrypt`, wrapper versi 1.
- `decryptContent`: validasi wrapper, decode nonce/ciphertext, `crypto.subtle.decrypt`, `JSON.parse`, return `JSONContent`.
- `isCryptoAvailable`: cek `crypto.subtle` dan `deriveKey`.
- `notifyEncryptionUnlocked`: `fetch(route('meetings.encryption.unlock', meetingId), { method: 'POST', headers: { 'X-CSRF-TOKEN': ..., Accept: 'application/json' } })`; kegagalan diabaikan.
- Jangan pernah menyimpan password/DEK di localStorage/sessionStorage.

- [ ] **Step 4: Implementasi key store**

`resources/js/lib/e2e-key-store.ts` memakai `Map<string, CryptoKey>` dengan key `${userId}:${meetingId}`. `getDek` mengembalikan `null` jika beda user.

- [ ] **Step 5: Tambahkan `sanitizeE2eContent`**

Di `resources/js/lib/tiptap.ts`, tambahkan allowlist:
- Node: `doc`, `paragraph`, `heading`, `text`, `hardBreak`, `horizontalRule`, `bulletList`, `orderedList`, `listItem`, `taskList`, `taskItem`, `blockquote`, `codeBlock`, `table`, `tableRow`, `tableHeader`, `tableCell`, `mention`, `topicMention`, `image`.
- Mark: `bold`, `italic`, `underline`, `strike`, `code`, `highlight`, `link`.
- Attr yang dipertahankan: `level` (1–6), `textAlign` (left/center/right/justify), `checked` boolean, `colwidth` array angka, mention (`type`, `id`, `label`, `responseHours`), image (`src`, `alt`, `title`, `photoId`), link (`href`).
- `href` hanya `http`, `https`, `mailto`, atau path `/...` (bukan `//`).
- `image.src` hanya path `/...` atau URL same-origin; selain itu node dibuang.
- Buang node/mark yang tidak dikenal; batasi kedalaman 50 dan jumlah node 20.000.

- [ ] **Step 6: Update tipe dan pembersihan cache**

Di `resources/js/types/index.ts`:
- `Meeting.is_e2e_encrypted?: boolean`
- `E2eWrapper`, `E2eKeyMaterial`, `E2eDraft`.

Di `resources/js/app.ts`, daftarkan:

```ts
router.on('navigate', (event) => {
    const path = new URL(event.detail.page.url, window.location.origin).pathname;
    if (path === '/login' || path === '/') {
        clearAllDeks();
    }
});
```

- [ ] **Step 7: Jalankan tes dan typecheck**

Run: `node --test scripts/test-e2e-crypto.mjs`
Expected: PASS.

Run: `npm.cmd run typecheck`
Expected: PASS.

- [ ] **Step 8: Tambahkan script npm**

Di `package.json`, tambahkan `"test:e2e-crypto": "node --test scripts/test-e2e-crypto.mjs"`.

- [ ] **Step 9: Commit**

```bash
git add resources/js/lib/e2e.ts resources/js/lib/e2e-key-store.ts resources/js/lib/tiptap.ts resources/js/types/index.ts resources/js/app.ts scripts/test-e2e-crypto.mjs package.json
git commit -m "feat(encryption): add browser crypto, key cache, and e2e sanitizer"
```

---

### Task 7: UI pembuatan dokumen terenkripsi

**Files:**
- Create: `resources/js/components/E2eCreateFields.vue`
- Modify: `resources/js/pages/Meetings/Create.vue`
- Modify: `resources/js/i18n/locales/id.json`
- Modify: `resources/js/i18n/locales/en.json`

**Interfaces:**
- Consumes: `createEncryption`, `encryptContent`, `setDek`, `sanitizeE2eContent`.
- Produces: form POST menyertakan `content` wrapper dan `e2e` material; password tidak pernah masuk `useForm`.

- [ ] **Step 1: Tambahkan i18n**

Tambahkan namespace root `encryption` dengan key:
`badge`, `lockedTitle`, `lockedBody`, `unlock`, `unlocking`, `wrongPassword`, `invalidData`, `noRecovery`, `createTitle`, `createHint`, `enable`, `password`, `confirmPassword`, `passwordMin`, `passwordMismatch`, `warning`, `changeTitle`, `currentPassword`, `newPassword`, `confirmNewPassword`, `change`, `changed`, `pdfUnavailable`, `shareHint`, `browserUnsupported`.

Isi bahasa Indonesia dan Inggris. Pastikan JSON valid.

- [ ] **Step 2: Buat `E2eCreateFields.vue`**

Props: `modelValue: E2eDraft`, `error?: string`. Gunakan `defineModel<E2eDraft>({ required: true })`.

Kontrol:
- checkbox `id="e2e-enabled"`, label `encryption.enable`;
- input password `id="e2e-password"`, `autocomplete="new-password"`;
- input konfirmasi `id="e2e-confirm"`, `autocomplete="new-password"`;
- hint minimal 12 karakter, peringatan tidak dapat dipulihkan;
- tampilkan error lokal/`props.error` dengan `role="alert"`.

- [ ] **Step 3: Wire ke `Create.vue`**

- Tambahkan `const e2e = ref<E2eDraft>({ enabled: false, password: '', confirm: '' });`
- Tambahkan `e2eError = ref('')`, `encrypting = ref(false)`.
- Tempatkan `<E2eCreateFields v-model="e2e" :error="e2eError" />` setelah section konten.
- `submit()` menjadi async:
  1. Jika `e2e.enabled` dan password < 12 atau konfirmasi beda, set `e2eError` dan return.
  2. Jika tidak aktif, `form.post(route('meetings.store'))` seperti biasa.
  3. Jika aktif: `const { dek, material } = await createEncryption(e2e.password); const wrapper = await encryptContent(dek, sanitizeE2eContent(form.content));`
  4. `form.transform((data) => ({ ...data, content: wrapper, e2e: material }) as Record<string, unknown>)` (cast diperlukan karena field `e2e` bukan bagian dari `CreateForm`).
  5. `form.post(route('meetings.store'), { onSuccess: (page) => { const id = Number((page.props as { meeting?: { id?: number } }).meeting?.id); if (id) setDek(user.id, id, dek); }, onError: () => form.transform((data) => data), onFinish: () => { encrypting.value = false; } });`
- Tombol submit memakai `:loading="form.processing || encrypting"`.
- Jika `isCryptoAvailable()` false, tampilkan `encryption.browserUnsupported` dan blokir submit.

- [ ] **Step 4: Verifikasi**

Run: `npm.cmd run typecheck`
Expected: PASS.

Run: `npm.cmd run build`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js/components/E2eCreateFields.vue resources/js/pages/Meetings/Create.vue resources/js/i18n/locales/id.json resources/js/i18n/locales/en.json
git commit -m "feat(encryption): add create form for encrypted documents"
```

---

### Task 8: UI edit — unlock, autosave terenkripsi, ganti password

**Files:**
- Create: `resources/js/components/E2eUnlockDialog.vue`
- Create: `resources/js/components/E2ePasswordChangeDialog.vue`
- Modify: `resources/js/pages/Meetings/Edit.vue`
- Modify: `resources/js/i18n/locales/id.json`
- Modify: `resources/js/i18n/locales/en.json`

**Interfaces:**
- Consumes: `unwrapDek`, `decryptContent`, `rewrapDek`, key store, `sanitizeE2eContent`, `notifyEncryptionUnlocked`.
- Produces: `E2eUnlockDialog` emits `unlocked(content: JSONContent)`; `E2ePasswordChangeDialog` memanggil route password.

- [ ] **Step 1: Buat `E2eUnlockDialog.vue`**

Props: `open: boolean`, `meetingId: number`, `encryption: E2eKeyMaterial`, `wrapper: E2eWrapper`.

Saat submit:
1. Cek `isCryptoAvailable()`.
2. `const dek = await unwrapDek(props.encryption, password)`.
3. `const content = sanitizeE2eContent(await decryptContent(dek, props.wrapper))`.
4. `setDek(userId, props.meetingId, dek)`.
5. `await notifyEncryptionUnlocked(props.meetingId)`.
6. `emit('unlocked', content)` dan tutup dialog.

Error unwrap/decrypt → `encryption.wrongPassword`. Reset password/error saat dialog dibuka.

- [ ] **Step 2: Buat `E2ePasswordChangeDialog.vue`**

Props: `open`, `meetingId`, `encryption`.

- Jika `getDek(userId, meetingId)` ada, sembunyikan field password lama; gunakan DEK cache.
- Jika tidak ada, wajib password lama dan `unwrapDek`.
- Validasi password baru minimal 12 dan konfirmasi sama.
- `const material = await rewrapDek(dek, newPassword)`.
- `form.patch(route('meetings.encryption.password', meetingId), { preserveScroll: true, onSuccess: () => { setDek(userId, meetingId, dek); close(); } })`.
- Error server ditampilkan per field.

- [ ] **Step 3: Update `Edit.vue`**

- Tambahkan prop `encryption?: E2eKeyMaterial | null` dan `can.changeEncryptionPassword`.
- `isEncrypted = computed(() => Boolean(props.meeting.is_e2e_encrypted))`.
- `decryptedContent = ref<JSONContent | null>(null)`, `unlockOpen = ref(false)`, `passwordChangeOpen = ref(false)`.
- Saat mount: jika E2E, cek `getDek(user.id, meeting.id)`. Jika ada, decrypt wrapper dan set `form.content`, `decryptedContent`. Jika tidak, buka unlock dialog.
- Ganti section editor: render `MinutesCanvas`/`MeetingEditor` hanya jika `!isEncrypted || decryptedContent`; selain itu tampilkan panel kunci + tombol `encryption.unlock`.
- `runAutosave`: jika E2E, ambil DEK dari cache; jika tidak ada, set `autosaveState = 'error'` dan return. Sebelum fetch, `content = await encryptContent(dek, sanitizeE2eContent(form.content))`.
- `submit`: jika E2E dan belum unlocked, buka dialog dan return. Jika unlocked, encrypt lalu `form.transform(...).patch(...)`; reset transform di `onError`.
- Set `autosaveReady = false` selama hidrasi/decrypt, lalu `true` setelah 800 ms agar konten hasil dekripsi tidak langsung memicu autosave.
- Sembunyikan kartu kolaborasi dan tag untuk E2E; tambahkan tombol `encryption.changeTitle` jika `can.changeEncryptionPassword`.
- Pasang `<E2eUnlockDialog>` dan `<E2ePasswordChangeDialog>` di template.

- [ ] **Step 4: Verifikasi**

Run: `npm.cmd run typecheck`
Expected: PASS.

Run: `npm.cmd run build`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js/components/E2eUnlockDialog.vue resources/js/components/E2ePasswordChangeDialog.vue resources/js/pages/Meetings/Edit.vue resources/js/i18n/locales/id.json resources/js/i18n/locales/en.json
git commit -m "feat(encryption): add unlock and password change flows to editor"
```

---

### Task 9: UI tampilan — render client-side, sembunyikan fitur, share link-only

**Files:**
- Create: `resources/js/components/E2eSecureContent.vue`
- Modify: `resources/js/pages/Meetings/Show.vue`

**Interfaces:**
- Consumes: `decryptContent`, key store, `sanitizeE2eContent`, `E2eUnlockDialog`.
- Produces: konten E2E dirender hanya setelah unlock; tab AI, ekspor, Tracko, dan PDF share tidak tampil.

- [ ] **Step 1: Buat `E2eSecureContent.vue`**

Props: `content: JSONContent`. Render `MeetingEditor` dengan `:model-value="sanitizeE2eContent(content)"`, `:editable="false"`, `:show-tag-picker="false"`, `flat`, tanpa `collabUrl`.

- [ ] **Step 2: Update `Show.vue` state dan unlock**

- Tambahkan prop `encryption?: E2eKeyMaterial | null`.
- `isEncrypted`, `decryptedContent`, `unlockOpen`, `unlockError`.
- Saat mount: jika E2E dan ada DEK cache, decrypt + `notifyEncryptionUnlocked`; jika gagal, hapus cache dan tampilkan panel kunci.
- `handleUnlocked(content)` set `decryptedContent` dan tutup dialog.
- `wrapper` computed memakai `isE2eWrapper(props.meeting.content)`.

- [ ] **Step 3: Update template `Show.vue`**

- Tambahkan badge `encryption.badge` di deretan badge.
- Section konten:
  - jika E2E dan belum unlocked: panel kunci + tombol buka dialog;
  - jika E2E dan sudah unlocked: `<E2eSecureContent :content="decryptedContent" />`;
  - jika bukan E2E: `v-html="props.contentHtml"` seperti sekarang.
- Filter tab AI dari `meetingTabs` untuk E2E; sembunyikan section AI.
- Sembunyikan tombol/dropdown ekspor (Cetak, PDF, Word) untuk E2E, di desktop dan mobile.
- Sembunyikan tombol Tracko, link “Di Tracko”, banner status Tracko, dan retry untuk E2E.
- Share dialog: sembunyikan checkbox PDF, set `shareForm.include_pdf = false` di `openShare`, dan tampilkan `encryption.shareHint`.
- `lockMeeting` memanggil `clearDek(user.id, meeting.id)` pada `onSuccess`.
- Pasang `<E2eUnlockDialog>` di bagian bawah halaman.

- [ ] **Step 4: Verifikasi**

Run: `npm.cmd run typecheck`
Expected: PASS.

Run: `npm.cmd run build`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js/components/E2eSecureContent.vue resources/js/pages/Meetings/Show.vue
git commit -m "feat(encryption): unlock and render encrypted documents on detail page"
```

---

### Task 10: Smoke test browser dan dokumentasi

**Files:**
- Create: `scripts/smoke-encryption.mjs`
- Modify: `docs/IMPLEMENTATION-STATUS.md`

- [ ] **Step 1: Pastikan aplikasi berjalan**

Jalankan `php artisan serve --port=8100` dan `npm.cmd run dev` (atau `npm.cmd run build` + serve). Pastikan database dev berisi user `admin@mom.test` / `password`.

- [ ] **Step 2: Buat smoke script**

`scripts/smoke-encryption.mjs` memakai `playwright-core` dan Chrome path yang sama dengan `scripts/smoke-autosave.mjs`.

Alur:
1. Login admin.
2. Buka `/notulen/buat`, isi judul unik, pilih tab editor **Docs** (agar `.ProseMirror` tersedia), centang `#e2e-enabled`, isi `#e2e-password` dan `#e2e-confirm`, klik simpan.
3. Tunggu URL `/notulen/{id}`; pastikan badge `Terenkripsi` dan `.ProseMirror` terlihat (DEK dari cache).
4. Reload; pastikan panel kunci muncul. Coba password salah → pesan error; password benar → `.ProseMirror` muncul.
5. Buka `/notulen/{id}/sunting`; unlock; tambahkan teks unik; tunggu respons autosave 200.
6. Reload halaman sunting; unlock; pastikan teks unik ada.
7. Ganti password; reload; password lama gagal, password baru berhasil.
8. Di halaman detail, pastikan tidak ada teks “Resume AI”, “Ekspor”, “Kirim ke Tracko”; buka share dialog dan pastikan checkbox “Lampirkan salinan PDF” tidak ada.
9. Tutup browser; exit code 1 jika ada assertion gagal.

Tambahkan `data-testid` di komponen jika selector teks terlalu rapuh.

- [ ] **Step 3: Jalankan smoke**

Run: `node scripts/smoke-encryption.mjs`
Expected: semua assert lolos; exit code 0.

- [ ] **Step 4: Update dokumentasi status**

Di `docs/IMPLEMENTATION-STATUS.md`:
- Tambahkan bullet “Enkripsi E2E dokumen: create/unlock, password change, share link-only; AI/export/collab/Tracko/search isi dimatikan.”
- Tambahkan baris migrasi `2026_12_08_000002` pada tabel migrasi.

- [ ] **Step 5: Jalankan seluruh tes**

Run: `php artisan test`
Expected: PASS.

Run: `node --test scripts/test-e2e-crypto.mjs`
Expected: PASS.

Run: `npm.cmd run typecheck`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add scripts/smoke-encryption.mjs docs/IMPLEMENTATION-STATUS.md
git commit -m "test(encryption): add browser smoke test and document e2e rollout"
```

---

## Self-Review Notes

- **Spec coverage:** create + material, unlock + no recovery, password change, version restore, share link-only, AI/export/collab/Tracko/search guards, audit, i18n, tests, docs.
- **Type consistency:** `E2eKeyMaterial` uses snake_case keys that match server prop `encryption`; `E2eWrapper` matches DB JSON; `validateKeyMaterial` returns the same snake_case keys.
- **Review focus tests:** full reload/wrong password (Task 10), create/update failure (Task 2/3 tests + Task 7 transform reset), cross-user cache (key store keyed by user, Task 6), client-side XSS (sanitizer tests in Task 6), guard leaks (Task 5 tests).
