# Direct Create-Form Autosave Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make `/notulen/buat` create a server draft automatically after the first meaningful edit, then autosave subsequent edits without requiring a manual creation click.

**Architecture:** Keep the existing meeting creation request as the first persistence boundary, but let it return JSON for autosave requests. The create page keeps its current form and uses a debounced client state machine: the first request is `POST meetings.store`, later requests are `PATCH meetings.autosave`; the browser URL is replaced with the edit URL after the draft exists so refresh remains durable without navigating away. Extend the existing meeting autosave controller path to persist all create-form metadata and participant IDs while retaining policy, sanitization, tags, and revision conflict behavior.

**Tech Stack:** Laravel 13, PHP 8.4, Inertia/Vue 3, TypeScript, native `fetch`, PHPUnit feature tests, SQLite test database.

**Spec:** `docs/superpowers/specs/2026-12-24-mom-create-form-autosave-design.md`

## Global Constraints

- The first request must not create a draft until the title is non-empty.
- The create form stays visible after the first draft request; no manual click is required.
- Subsequent saves use the existing `meetings.autosave` endpoint and retain its policy, sanitizer, tag synchronization, and revision conflict checks.
- Existing non-JSON `POST meetings.store` requests continue redirecting to `meetings.edit`.
- New meeting creation must not expose new encryption controls.
- Existing legacy encrypted-document edit/unlock behavior remains unchanged.
- Autosave must preserve local edits made while a request is in flight.
- New user-facing text must be added to both Indonesian and English locales.
- Do not auto-fix unrelated repository-wide Prettier warnings.

## Review Focus

- **Empty title:** changing other fields must not create a row; entering a title must start autosave. Test in `MeetingAutosaveTest`.
- **JSON versus normal create:** JSON create returns draft metadata while a normal form POST still redirects. Test both response shapes in `MeetingAutosaveTest` and `MeetingNotetakerTest`.
- **Metadata after draft creation:** changes to schedule, division, template, location, and confidentiality must survive PATCH autosave. Test in `MeetingAutosaveTest`.
- **Participant replacement:** an empty participant list removes existing create-form participants, while repeated IDs do not create duplicates. Test in `MeetingAutosaveTest`.
- **Offline/in-flight edits:** the UI must retain dirty state during failures and retry the newest payload after reconnect or an in-flight response. Cover the state transitions with focused frontend logic checks and type/build verification.
- **Recovery:** replayed creates must PATCH newer local edits, and lost PATCH responses must refresh the revision only when the server content matches the last unconfirmed payload.

---

### Task 1: Add JSON draft creation and complete create-form autosave persistence

**Files:**
- Modify: `app/Http/Controllers/MeetingController.php:152-286,501-654`
- Add: `database/migrations/2026_12_24_000002_add_create_idempotency_key_to_meetings.php`
- Modify: `app/Models/Meeting.php`
- Modify: `tests/Feature/MeetingAutosaveTest.php`
- Modify: `tests/Feature/MeetingNotetakerTest.php`

**Interfaces:**
- `MeetingController::store()` accepts normal form requests and JSON autosave requests; JSON responses contain `meeting_id`, `edit_url`, `saved_at`, `content_revision`, `nomor_notulensi`, and `idempotent_replay`.
- `MeetingController::autosave()` accepts optional `meeting_type`, `meeting_template_id`, `division_id`, `scheduled_at`, `location`, `meeting_link`, and `participant_ids` in addition to its existing fields.
- Participant synchronization is idempotent: existing participant rows retain attendance/source, missing selected users are added as invited, and omitted users are removed only when `participant_ids` is explicitly supplied.

- [x] **Step 1: Write failing feature tests for JSON create and follow-up persistence**

Add tests that:

1. POST `route('meetings.store')` with `Accept: application/json`, a title, meeting metadata, selected participants, and content returns `200` JSON with the draft ID/edit URL and creates the expected meeting.
2. The same creation payload without JSON headers still redirects to `meetings.edit`.
3. PATCH the returned meeting with changed schedule, division, location/link, template, confidentiality, content, and participant IDs; assert all fields persist, removed participants disappear, selected users are not duplicated, revision increments, and tags remain synchronized.
4. PATCH with `participant_ids: []` removes the create-form participants.

- [x] **Step 2: Run the new tests and confirm the expected failures**

Run:

```powershell
$env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; & 'C:\laragon\bin\php\php-8.4\php.exe' artisan test tests/Feature/MeetingAutosaveTest.php tests/Feature/MeetingNotetakerTest.php
```

Expected: the new JSON response and metadata/participant persistence assertions fail before implementation.

- [x] **Step 3: Extend `MeetingController::store()` JSON response**

Change the return type to allow `JsonResponse|RedirectResponse`. After the meeting, participants, tags, and audit record are created, return JSON for `$request->expectsJson()` with the exact fields from the interface; leave the existing redirect and success flash unchanged for normal requests.

- [x] **Step 4: Extend `MeetingController::autosave()` validation and persistence**

Add rules for `meeting_type`, `meeting_template_id`, `division_id`, `scheduled_at`, `location`, `meeting_link`, and `participant_ids` (including `distinct`). Preserve the current active-user identity checks, confidentiality policy fallback, encrypted-content branch, conflict revision response, content sanitization, tag synchronization, and audit logging. Persist the optional metadata only when supplied, resolve a selected template’s document type, validate explicit division changes through the existing scope rules, and synchronize participants transactionally without duplicating selected users.

- [x] **Step 5: Run the focused tests and confirm they pass**

Run the command from Step 2.

Expected: all tests in both files pass.

- [x] **Step 6: Commit the backend slice**

```bash
git add app/Http/Controllers/MeetingController.php tests/Feature/MeetingAutosaveTest.php tests/Feature/MeetingNotetakerTest.php
git commit -m "feat: support JSON meeting draft autosave"
```

### Task 2: Add debounced autosave to the create page

**Files:**
- Modify: `resources/js/pages/Meetings/Create.vue:62-564,566-1146`
- Modify: `resources/js/i18n/locales/id.json`
- Modify: `resources/js/i18n/locales/en.json`

**Interfaces:**
- The create page owns `draftId: Ref<number | null>`, autosave status, dirty/version state, and a debounced `saveDraft(): Promise<void>`.
- `saveDraft()` sends the full create-form payload to `meetings.store` before `draftId` exists, then sends the same normalized payload to `meetings.autosave` afterward.
- On first success it calls `window.history.replaceState` with the server `edit_url`, but does not navigate away from the create form.

- [x] **Step 1: Add the autosave state and payload helpers**

Implement the status values `idle`, `saving`, `saved`, `error`, and `offline`; a 1.5-second timer; in-flight/version guards; `navigator.onLine` listeners; before-unload protection; and a payload builder that normalizes empty IDs/URLs to `null`, includes all create fields, and preserves the current content JSON.

- [x] **Step 2: Add the first-create and subsequent-PATCH request paths**

Use `fetch` with CSRF and JSON headers. POST to `route('meetings.store')` until the JSON response sets `draftId`; then PATCH `route('meetings.autosave', draftId)`. Keep dirty state if a newer local version exists when a response arrives. Surface validation/request failures without replacing local form data.

- [x] **Step 3: Wire the deep form watcher and lifecycle events**

Watch title, metadata, participants, and content after an initialization guard. Do not schedule a create request while the title is empty. Resume a dirty save on `online`, show `offline` while disconnected, clear timers on unmount, and prevent unload while unsaved changes remain.

- [x] **Step 4: Update the create header UX and locale copy**

Remove the requirement to click `Buat dokumen`; show the autosave status beside the cancel action. Once a draft exists, provide an optional `Buka editor` action using the returned edit URL. Add matching Indonesian/English strings for saving, saved time, offline, failure, idle, title-required, and open-editor states.

- [x] **Step 5: Run frontend static and build checks**

Run:

```powershell
npm.cmd run typecheck
npm.cmd run build
```

Expected: both commands exit with code 0.

- [x] **Step 6: Commit the create-page slice**

```bash
git add resources/js/pages/Meetings/Create.vue resources/js/i18n/locales/id.json resources/js/i18n/locales/en.json
git commit -m "feat: autosave meeting drafts from create form"
```

### Task 3: Integrate verification and deploy safely

**Files:**
- Modify: `docs/superpowers/specs/2026-12-24-mom-create-form-autosave-design.md`
- Modify: `docs/superpowers/plans/2026-12-24-mom-create-form-autosave.md`

- [x] **Step 1: Run the changed backend suite**

Run:

```powershell
$env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; & 'C:\laragon\bin\php\php-8.4\php.exe' artisan test tests/Feature/MeetingAutosaveTest.php tests/Feature/MeetingNotetakerTest.php tests/Feature/PageSmokeTest.php
```

Expected: all focused tests pass.

- [x] **Step 2: Run formatting/whitespace checks without rewriting unrelated files**

Run:

```powershell
git diff --check
npm.cmd run format:check
```

Expected: `git diff --check` passes. `format:check` may continue to report the repository’s known unrelated files; do not rewrite them as part of this feature.

- [x] **Step 3: Review the diff and commit documentation**

Confirm the design and plan describe the implemented endpoint contracts and that no new encryption controls or unrelated behavior were introduced. Commit the docs with the implementation if they are not already committed.

- [ ] **Step 4: Deploy only after verification**

Push the implementation commit to `origin/main`, update `/var/www/meet-go` to that exact commit, run Composer install, migrations, frontend/collab builds, optimize caches, rebuild meeting access, restart `meet-go-queue`, `meet-go-scheduler`, and `meet-go-collab`, reload PHP-FPM, then verify `/health` and service status.
