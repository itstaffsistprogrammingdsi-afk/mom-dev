# MoM Workflow and Collaboration Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add direct/forward approval workflow, richer attachments and master data, per-point collaboration feedback, AI version editing, active presence, and the approved presentation/demo artifact to the MoM system.

**Architecture:** Keep meeting lifecycle (`draft/final/locked`) separate from a new request lifecycle. Reuse existing policies, `meeting_access`, `MeetingRecipientResolver`, notifications, Tiptap/Yjs, and Capacitor services; extend them with provenance-aware access and request-specific authorization instead of creating parallel access systems.

**Tech Stack:** Laravel 13/PHP 8.3, Eloquent migrations and policies, Inertia 3/Vue 3/TypeScript, Tiptap/Yjs/Hocuspocus, Capacitor 8, PHPUnit feature tests, Vite.

**Spec:** `docs/superpowers/specs/2026-12-18-mom-workflow-collaboration-design.md`

## Global Constraints

- Meeting status remains `draft/final/locked`; request status is separate: `pending/approved/rejected/cancelled`.
- Request recipients are internal registered users only.
- Access from a request exists while the request is active and is revoked on rejection/cancellation unless another access source remains.
- Any user who can view a document may forward it; only the request recipient may respond.
- Rejection requires a reason; approval does not.
- Audio allowlist is MP3, WAV, M4A, and OGG, maximum 100 MB per file.
- Raw AI output is preserved; manual editing creates a new summary version.
- Feedback anchors use editor node/row IDs with fallback text and document version.
- Existing `meetings.location` remains for history/export while new location references are introduced.
- Template deletion is non-destructive for used templates.
- Realtime failure must leave the editor usable without an active indicator.

## Review Focus

- A rejected request must not remove unrelated participant/tag/division access — test in `MeetingAccessTest`/workflow tests.
- A user without document visibility must not create or answer a request — test in workflow authorization tests.
- Invalid audio MIME/extension and files over 100 MB must be rejected while normal attachments remain valid — test in `AttachmentTest`.
- Applying a template to non-empty content must not silently discard user input — test in template feature tests.
- Editing an AI summary must retain the original generated content and source metadata — test in `AiSummaryTest`.

---

### Task 1: Request workflow foundation

**Files:**
- Create: `database/migrations/*_create_meeting_requests_table.php`
- Create: `app/Models/MeetingRequest.php`
- Create: `app/Enums/MeetingRequestType.php`
- Create: `app/Enums/MeetingRequestStatus.php`
- Create: `app/Http/Controllers/MeetingRequestController.php`
- Create: `app/Policies/MeetingRequestPolicy.php`
- Modify: `app/Models/Meeting.php`
- Modify: `app/Policies/MeetingPolicy.php`
- Modify: `app/Services/Notifications/MeetingRecipientResolver.php`
- Modify: `app/Services/MeetingAccessProjector.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/MeetingRequestTest.php`

**Interfaces:**
- Produces `MeetingRequestController::store`, `respond`, and `cancel` endpoints.
- Produces `MeetingRequest` with `type`, `status`, `sender_id`, `recipient_id`,
  `parent_request_id`, `reason`, and response timestamps.
- Keeps `Meeting::status` independent from request status.

- [ ] **Step 1: Write failing feature tests** for internal direct creation,
  forward provenance, recipient-only response, reject-without-reason failure,
  active-request access, and access removal after rejection.
- [ ] **Step 2: Run `php artisan test --filter=MeetingRequestTest`** and verify
  the new endpoints/models are absent or assertions fail.
- [ ] **Step 3: Add enums, migration, model relations, policy, routes, and
  controller actions.** Validate sender visibility, internal recipient,
  request type, and required rejection reason.
- [ ] **Step 4: Make access projection provenance-aware.** Preserve independent
  participant/tag/division/request sources and remove only the request source
  when a request is rejected or cancelled.
- [ ] **Step 5: Extend recipient resolution and notifications** so request
  events notify the sender, recipient, and authorized document members without
  leaking content.
- [ ] **Step 6: Run `php artisan test --filter=MeetingRequestTest`** and verify
  all workflow assertions pass.
- [ ] **Step 7: Commit** with `feat: add document request workflow`.

### Task 2: Detail workflow UI and signatures

**Files:**
- Modify: `resources/js/pages/Meetings/Show.vue`
- Create: `resources/js/components/MeetingRequestDialog.vue`
- Create: `resources/js/components/MeetingRequestTimeline.vue`
- Modify: `resources/js/components/MeetingSignaturePanel.vue`
- Modify: `resources/js/components/minutes/SignatureBlock.vue`
- Modify: `app/Http/Controllers/MeetingController.php`
- Modify: `app/Http/Controllers/MeetingSignatureController.php`
- Modify: `app/Models/MeetingSignature.php`
- Create: `database/migrations/*_extend_meeting_signatures_for_requests.php`
- Modify: `tests/Feature/MeetingSignatureTest.php`
- Test: `tests/Feature/MeetingRequestUiDataTest.php`

**Interfaces:**
- `MeetingRequestTimeline` consumes serialized request entries and emits
  `respond`/`cancel`.
- Signature records retain `creator`/`approver` compatibility and optionally
  reference a request and signing user.

- [ ] **Step 1: Add failing tests** for serialized request timeline data,
  request-specific signature visibility, and notification after any valid
  signature.
- [ ] **Step 2: Implement signature migration and controller compatibility**
  without breaking existing creator/approver records or exports.
- [ ] **Step 3: Add request detail props and dialogs** for direct, forward,
  approve, reject, and reason entry; keep action visibility policy-driven.
- [ ] **Step 4: Update signature panel/export payload** to show all authorized
  signatures and request context while preserving legacy export behavior.
- [ ] **Step 5: Run focused feature tests and `npm run typecheck`.**
- [ ] **Step 6: Commit** with `feat: expose requests and signatures in meeting details`.

### Task 3: Attachments, audio, and Android media

**Files:**
- Modify: `app/Http/Controllers/AttachmentController.php`
- Modify: `app/Enums/AttachmentKind.php`
- Modify: `resources/js/pages/Meetings/Show.vue`
- Modify: `resources/js/mobile/native.ts`
- Modify: `package.json` and `package-lock.json` only if a Capacitor filesystem
  dependency is required
- Test: `tests/Feature/AttachmentTest.php`
- Test: `tests/Unit/NativeAttachmentPathTest.ts` or equivalent project-supported
  native utility test

**Interfaces:**
- Attachment upload accepts `audio/mpeg`, WAV, M4A, and OGG MIME variants
  subject to the 100 MB limit.
- Native helper exposes an explicit `saveAttachmentToDevice(url, filename)`
  operation; web falls back to download/share.

- [ ] **Step 1: Add failing upload tests** for each supported audio format,
  unsupported executable/media format, 100 MB boundary, and authorization.
- [ ] **Step 2: Implement server allowlist, size validation, safe filename
  handling, and audio metadata response.**
- [ ] **Step 3: Add audio controls and explicit Android save action** using
  Capacitor filesystem/media APIs only after user action and permission.
- [ ] **Step 4: Add focused UI/native tests or a documented manual Android
  verification for media-library persistence.**
- [ ] **Step 5: Run `php artisan test --filter=AttachmentTest` and
  `npm run typecheck`.**
- [ ] **Step 6: Commit** with `feat: support audio attachments and device media save`.

### Task 4: Templates, mention dropdown, and business locations

**Files:**
- Create: `database/migrations/*_create_business_locations_table.php`
- Create: `app/Models/BusinessLocation.php`
- Create: `app/Http/Controllers/Admin/BusinessLocationController.php`
- Modify: `app/Models/Meeting.php`
- Modify: `app/Http/Controllers/MeetingController.php`
- Modify: `app/Http/Controllers/Admin/TemplateController.php`
- Modify: `resources/js/pages/Admin/Templates/Index.vue`
- Modify: `resources/js/pages/Meetings/Create.vue`
- Modify: `resources/js/components/MeetingEditor.vue`
- Modify: `resources/js/lib/mentions.ts`
- Modify: `routes/web.php`
- Test: `tests/Feature/MeetingTemplateTest.php`
- Test: `tests/Feature/BusinessLocationTest.php`

**Interfaces:**
- Location fields: `name`, `code`, `parent_id`, `address`, `is_active`.
- Meeting stores nullable `business_location_id` while retaining `location`.
- Template delete is a confirmation-protected non-destructive deactivate/soft
  delete.

- [ ] **Step 1: Add failing tests** for template delete confirmation endpoint
  semantics, used-template preservation, location CRUD/status, active location
  selection, and `@` people/division suggestion filtering.
- [ ] **Step 2: Implement location migration/model/admin CRUD** and meeting
  reference/backward-compatible export data.
- [ ] **Step 3: Implement non-destructive template removal** and return
  active searchable templates across document types.
- [ ] **Step 4: Add safe template apply behavior** that confirms or merges when
  content is non-empty instead of silently replacing it.
- [ ] **Step 5: Add mention suggestion dropdown** for people and divisions with
  keyboard selection and existing tag synchronization.
- [ ] **Step 6: Run focused tests and `npm run typecheck`.**
- [ ] **Step 7: Commit** with `feat: improve templates mentions and business locations`.

### Task 5: AI summary versions and per-point feedback

**Files:**
- Create: `database/migrations/*_extend_ai_summary_versions.php`
- Create: `database/migrations/*_create_meeting_feedback_table.php`
- Create: `app/Models/MeetingFeedback.php`
- Create: `app/Http/Controllers/MeetingFeedbackController.php`
- Modify: `app/Models/AiSummary.php`
- Modify: `app/Http/Controllers/MeetingAiController.php`
- Modify: `resources/js/pages/Meetings/Show.vue`
- Create: `resources/js/components/MeetingFeedbackThread.vue`
- Modify: `routes/web.php`
- Test: `tests/Feature/AiSummaryTest.php`
- Test: `tests/Feature/MeetingFeedbackTest.php`

**Interfaces:**
- Manual AI edit creates a new summary version and preserves the raw AI
  content/source.
- Feedback stores meeting, author, anchor node/row ID, fallback text, editor
  version, body, status, and parent thread ID.

- [ ] **Step 1: Add failing tests** for raw AI preservation/version creation,
  feedback authorization, node anchor persistence, fallback text, and thread
  replies.
- [ ] **Step 2: Implement AI version storage and update behavior** without
  changing approval policy.
- [ ] **Step 3: Implement feedback model, migration, policy, controller, and
  routes** with document visibility checks.
- [ ] **Step 4: Add feedback thread UI** and editor anchor integration for
  docs/sheet content.
- [ ] **Step 5: Run `php artisan test --filter="AiSummaryTest|MeetingFeedbackTest"`**
  and `npm run typecheck`.
- [ ] **Step 6: Commit** with `feat: version AI edits and add meeting feedback`.

### Task 6: Active collaboration indicators

**Files:**
- Modify: `collab/server.js`
- Modify: `resources/js/components/MeetingEditor.vue`
- Modify: `resources/js/pages/Meetings/Edit.vue`
- Modify: `resources/js/pages/Meetings/Show.vue`
- Modify: `resources/js/types/index.ts`
- Test: `tests/Feature/CollabTokenTest.php`
- Test: existing collab/browser test harness where available

**Interfaces:**
- Presence payload includes user identity and current section.
- UI renders an active marker in the relevant member/row/section and removes
  stale entries.

- [ ] **Step 1: Add failing presence assertions** for section updates, stale
  user removal, and unavailable collab fallback.
- [ ] **Step 2: Extend Yjs/Hocuspocus presence payload** with section identity
  while preserving existing token/authentication behavior.
- [ ] **Step 3: Render active markers** with accessible text/state and no marker
  when realtime is unavailable.
- [ ] **Step 4: Run focused tests, `npm run typecheck`, and a browser smoke
  flow with two collaborators.**
- [ ] **Step 5: Commit** with `feat: show active collaboration presence`.

### Task 7: Presentation/demo artifact and release verification

**Files:**
- Create: `docs/presentations/mom-workflow-background-build.html` or the
  project-approved slide format
- Modify: `04-Matriks-Traceability.md`
- Modify: `03-Bisnis-Proses-Sistem-Notulensi.md`
- Modify: `02-ERD-Sistem-Notulensi.md`
- Test: `tests/Feature/PageSmokeTest.php` and the relevant full suite

- [ ] **Step 1: Create the slide/demo artifact** showing document workflow,
  request lifecycle, attachment/media path, AI/background jobs, notifications,
  and collaboration presence.
- [ ] **Step 2: Update process, ERD, and traceability docs** with the new
  request, location, feedback, signature, and audio entities/statuses.
- [ ] **Step 3: Run `php artisan test`, `npm run typecheck`, `npm run build`,
  and `npm run format:check`.**
- [ ] **Step 4: Perform manual verification** of direct/forward/reject,
  signature notification, audio playback/download, template removal, mention
  dropdown, AI edit version, feedback anchor, and active row.
- [ ] **Step 5: Commit** with `docs: add MoM workflow presentation and traceability`.

