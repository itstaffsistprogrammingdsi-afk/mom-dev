# Tahap 0 — Audit & Rencana Penyempurnaan Sistem Notulensi (MoM)

- Tanggal: 18 Desember 2026
- Repo: `/var/www/mom-dev`
- Commit acuan: `68cb565` (`feat(minutes): support multi-division cells with abbreviations`)
- Status eksekusi: **Tahap 0 selesai — belum ada perubahan kode aplikasi maupun skema database**
- Baseline pengujian: `php artisan test --compact` → **360 passed, 1.591 assertions, 37,60s**

Dokumen ini menjadi dasar konfirmasi sebelum Fase A+B dimulai. Semua perubahan yang diusulkan bersifat **aditif dan backward compatible**; tidak ada kolom/tabel lama yang dihapus, di-rename, atau diubah tipenya.

---

## 1. Ringkasan eksekutif

Sistem sudah matang untuk kebutuhan inti notulensi: dokumen multi-jenis, template, mode Docs/Sheet, versi dokumen, tanda tangan creator/approver tunggal, finalisasi, AI summary, ekspor, Quick Note, action item, pembagian akses berbasis cabang/divisi/role kustom, audit log, enkripsi E2E, kolaborasi Yjs (mode Docs), i18n, tema gelap/terang, PWA, dan shell Android Capacitor.

Kesenjangan utama terhadap daftar kebutuhan baru:

- **Template**: belum ada hapus (soft delete + konfirmasi dampak) dan belum ada rekomendasi template otomatis.
- **Lampiran**: masih terbatas dokumen/gambar/PDF, belum ada audio, pratinjau inline, progress upload, atau penyimpanan MediaStore di APK.
- **Lokasi bisnis**: yang ada baru master `branches` (cabang organisasi, dikelola Super Admin); belum ada master lokasi bisnis yang dapat dipilih di dokumen dan dipakai untuk routing ke Kepala Cabang.
- **Approval**: baru approver tunggal (`meetings.approver_id`) yang dipilih saat finalisasi. Belum ada multi-approver paralel/berurutan, status Menunggu/Disetujui/Ditolak/Revisi, alasan, timeline, notifikasi tanda tangan, atau push APK.
- **Komunikasi**: belum ada pesan Direct/Forward/Reply dalam dokumen. Fitur “Bagikan” yang ada adalah pengiriman email/link, bukan alur komunikasi dokumen.
- **AI & komentar**: backend edit resume AI sudah ada, tetapi belum ada UI edit, penanda edit manual, riwayat revisi, atau tombol kembali ke AI asli. Komentar per poin notulensi belum ada.
- **Kolaborasi & presentasi**: Yjs sudah berjalan di mode Docs, tetapi belum ada indikator aktif di baris daftar dokumen/bagian yang diedit, belum ada penanganan konflik autosave, dan mode presentasi belum ada.

### Kondisi aktual singkat

| Komponen | Aktual |
|---|---|
| Backend | Laravel 13, PHP 8.4 |
| Frontend | Inertia 3, Vue 3, TypeScript, Tailwind 3, shadcn-vue |
| Database | PostgreSQL, 51 migrasi sudah berjalan |
| Data dev saat audit | 3 meetings, 17 template, 1 attachment, 0 signature, 9 users, 2 cabang, 5 divisi |
| Role | `super_admin`, `admin`, `kepala_cabang`, `manager`, `spv`, `notulis`, `member`, `reader` + role kustom (`roles`) |
| Kolaborasi | Hocuspocus/Yjs (mode Docs), token HMAC |
| Mobile | Capacitor remote URL `id.mom.notulensi`, min SDK 24, target SDK 36, tanpa plugin MediaStore/push |
| Upload | Validasi `mimes` + `max:20480`; disk privat `local`; belum ada audio/preview/progress |
| Batas upload server | `.user.ini`: 20M/25M; nginx produksi: `client_max_body_size 30M`; CLI dev: 2M/8M |
| Notifikasi | Database + email; belum ada device token/FCM/push APK |

---

## 2. Matriks status kebutuhan A–G

Legenda: ✅ Ada · 🟡 Sebagian · ❌ Belum ada

| ID | Kebutuhan | Status | Yang sudah ada | Kesenjangan / yang perlu dibangun |
|---|---|---|---|---|
| A1 | Konfirmasi hapus template + soft delete bila dipakai | ❌ | CRUD list/create/edit/toggle aktif, audit log, FK `meetings.meeting_template_id` → `nullOnDelete` | Tidak ada route/controller/UI hapus; `MeetingTemplate` tidak memakai `SoftDeletes`; belum ada hitungan dampak dokumen dan modal konfirmasi |
| A2 | Auto find & add template relevan + pencarian manual | 🟡 | Select manual 17 template aktif di halaman Buat, dikelompokkan per `document_type`; memilih template mengisi konten dan `meeting_type`; sudah ada 17 template seed | Belum ada rekomendasi berbasis judul/jenis rapat/divisi, one-click add saat menulis, endpoint pencarian, atau relasi template–divisi |
| B3 | Lampiran multi-jenis + validasi + progress + pratinjau + audio inline | 🟡 | Upload file/link, disk privat `local`, otorisasi `view`, download aman, audit, enum `AttachmentKind` (file/link/recording) | MIME belum mencakup audio; belum ada kategori, pratinjau inline, pemutar audio, progress upload, multi-file, batas per kategori; UI belum punya `accept` |
| B4 | Media APK tersimpan di galeri/MediaStore | ❌ | Shell Android Capacitor, share sheet, status bar, file provider | Belum ada plugin native MediaStore/scoped storage; belum ada izin Android <29; kamera web/capture belum menyimpan ke galeri; belum ada perekam audio native; belum ada UAT perangkat |
| C5 | Master lokasi bisnis + dipilih di dokumen + filter + routing Kepala Cabang | 🟡 | Tabel `branches` + CRUD (khusus Super Admin), `divisions.branch_id`, `users.branch_id`, role `kepala_cabang`, policy akses cabang; `meetings.location` masih teks bebas | `branches` adalah unit organisasi, bukan master lokasi bertipe (cabang/kantor/klinik); belum ada `location_id` di meeting, filter lokasi, tipe lokasi, atau penentuan head eksplisit |
| D6 | Approver per dokumen, banyak, berurutan/paralel, status | 🟡 | Approver tunggal via `meetings.approver_id`, dipilih saat finalisasi; tanda tangan slot `approver`; daftar approval dashboard | Belum ada tabel approval, multi-approver, urutan/paralel, status Menunggu/Disetujui/Ditolak/Revisi, pengaturan approver sebelum finalisasi, atau signature multi-approver |
| D7 | Alasan approval (wajib tolak/revisi, opsional setuju) + riwayat | ❌ | Audit log umum ada | Belum ada aksi approval, field reason, validasi reason, penyimpanan, dan tampilan riwayat |
| D8 | Notifikasi tanda tangan ke semua anggota (in-app + push APK) + timeline | 🟡 | Tanda tangan creator/approver (upload/gambar), audit, notifikasi finalisasi in-app/email | Belum ada notifikasi event tanda tangan, timeline dokumen terpadu, device token/FCM, atau plugin push APK |
| E9 | Mention `@` divisi/anggota → auto anggota dokumen + hapus individu | 🟡 | Editor Docs punya saran `@` orang/divisi/topik; parser menyimpan tag; `meeting_access` memberi akses divisi; halaman Buat sudah auto-add peserta saat pilih divisi | Mention divisi belum menambah **semua anggota divisi** ke `meeting_participants`; belum ada pengecualian agar anggota yang dihapus tidak ditambahkan ulang; halaman Edit belum mengelola peserta; mode Sheet belum memakai mention `@` |
| E10 | Reply & Forward (Direct resmi vs personal) + balasan approval | ❌ | Fitur Bagikan via email/link + share invite | Belum ada tabel pesan/thread, Direct ke jalur organisasi/Kepala Cabang, Forward personal, balasan, balasan berupa approval, atau riwayat |
| F11 | Edit resume AI + penanda manual + riwayat versi + kembali ke AI asli/regenerate | 🟡 | Generate AI berversi, approve/reject/apply, endpoint `PATCH /ai-summaries/{id}` (ringkasan/poin/keputusan), audit; generate ulang membuat versi baru | Tidak ada UI edit; tidak ada flag `is_manually_edited`, snapshot AI asli, tabel revisi, atau endpoint/aksi revert ke AI asli |
| F12 | Komentar per poin (thread, mention, resolved, jumlah) | ❌ | Komentar/feedback hanya ada pada action item & Quick Note, bukan pada isi dokumen | Belum ada tabel komentar, anchor poin stabil (Docs/Sheet), UI thread, mention, resolve, notifikasi, atau badge jumlah |
| G13 | Indikator aktif di baris + bagian diedit + penanganan konflik | 🟡 | Yjs/Hocuspocus di mode Docs; indikator “Kolaborasi aktif” statis; autosave 1,5 detik; `meetings.version` untuk snapshot | Tidak ada presence per user di daftar dokumen; tidak ada indikator bagian/sel; mode Sheet tidak kolaboratif; autosave last-write-wins tanpa deteksi konflik |
| G14 | Mode presentasi layar penuh + navigasi + tema build system + live edit | ❌ | Design token `resources/css/tokens.css`, tema light/dark/system, konten terstruktur (heading/tabel/keputusan/action item) | Belum ada route/halaman presentasi, slide, navigasi keyboard, fullscreen, live update, atau pemilih tema presentasi |

### Status lintas fitur

| Aspek | Status | Catatan |
|---|---|---|
| RBAC per peran | 🟡 | Fondasi role/permission kustom kuat. Endpoint baru wajib memakai Policy + middleware yang sesuai; “Approval” adalah peran per-dokumen (bukan role global). |
| Audit log | 🟡 | `AuditLogger` sudah dipakai luas; aksi baru (hapus template, lokasi, approval, signature, dispatch, edit AI, komentar, konflik) wajib tercatat. |
| i18n ID/EN | 🟡 | `vue-i18n` + lazy load `en.json` sudah berjalan; teks backend masih dominan Indonesia. Semua key UI baru harus ditambahkan ke `id.json` dan `en.json`. |
| Tema gelap/terang | ✅ | Token CSS + `useAppearance` + sinkron status bar APK; presentasi harus memakai token yang sama. |
| Responsif | ✅ | Layout yang ada responsif; komponen baru harus mengikuti pola mobile/tablet/desktop. |
| Keamanan upload | 🟡 | Sudah ada allowlist mimes, disk privat, otorisasi unduh, larangan skema link non-http(s), security header. Perlu perluasan kategori, validasi MIME server-side, `nosniff`, inline hanya untuk tipe aman, dan pembatasan ukuran. |
| Konsistensi APK | 🟡 | APK remote URL otomatis memuat UI web baru; fitur native (MediaStore, push, FCM) butuh rebuild APK dan UAT perangkat. |

---

## 3. Rencana implementasi bertahap

Estimasi dalam hari-engineer untuk 1 senior full-stack, termasuk tes otomatis dan perbaikan regresi, belum termasuk waktu tunggu kredensial/QA perangkat.

| Fase | Prioritas | Estimasi | Dependensi | Ringkasan |
|---|---|---:|---|---|
| **A+B** | P0 | 3–5 hari | Tidak ada untuk A/B3; B4 butuh Android SDK/perangkat | Template hapus soft delete + rekomendasi; lampiran multi-jenis + preview/audio/progress; bridge MediaStore APK |
| **C+D** | P0 | 6–9 hari | C independen; D memakai lokasi/cabang untuk direct; push butuh kredensial Firebase | Master lokasi bisnis; approval multi-approver paralel/berurutan + reason + timeline + notifikasi + device token/push |
| **E** | P0 | 4–6 hari | C (routing cabang), D (approval dari Direct & balasan approval), member/timeline | Mention `@` divisi → anggota otomatis + pengecualian; Direct/Forward/Reply + approval |
| **F** | P0 (F11), P1 (F12) | 4–6 hari | Anchor konten Docs/Sheet; notifikasi/mention; AI lama | Edit resume AI + flag/riwayat/revert; komentar per poin + thread/mention/resolve/badge |
| **G** | P1 | 5–7 hari | Autosave/revisi, editor Docs/Sheet, token tema | Presence polling + konflik revisi; mode presentasi fullscreen + live update |

Total perkiraan: **22–33 hari-engineer** + UAT lintas perangkat.

### Keputusan desain kunci (direkomendasikan)

1. **Lokasi bisnis = tabel baru `locations`, bukan mengubah `branches`.**
   - `branches` tetap menjadi unit organisasi yang dipakai scope divisi/user/kepala cabang dan tes lama (`AdminBranchTest`).
   - `locations` bertipe `branch | office | clinic | other`, opsional terhubung ke `branch_id`, dapat dikelola Admin (`admin.manage`).
   - `meetings.location_id` nullable ditambahkan; `meetings.location` teks lama dipertahankan untuk kompatibilitas data dan detail venue.
   - Routing Direct ke Kepala Cabang memakai `locations.branch_id` → fallback `meeting.division.branch_id` → cari user aktif dengan role dasar `kepala_cabang` di cabang tersebut (atau `branches.head_id` bila diisi).

2. **Approval tidak mengubah status dokumen lama.**
   - `meetings.status` tetap `draft | final | locked`; alur approval disimpan terpisah di `meeting_approvals`.
   - `meetings.approver_id` dan `meeting_signatures` lama tetap dipertahankan; finalisasi dengan `approver_id` tunggal tetap berjalan dan otomatis membuat satu baris approval (kompatibel dengan tes lama).
   - Multi-approver: baris dengan `stage` sama = paralel; `stage` berbeda = berurutan (hanya stage aktif terendah yang bisa merespons).
   - Signature approver baru disimpan pada baris approval masing-masing (`signature_path`, `signed_at`); signature creator tetap di `meeting_signatures`. Untuk kompatibilitas, slot signature approver legacy tetap dilayani dan ikut memicu notifikasi.

3. **Satu timeline dokumen + audit log terpisah.**
   - `meeting_timeline_events` untuk tampilan riwayat dokumen (approval, tanda tangan, direct/forward/reply, edit AI, komentar, konflik).
   - `audit_logs` tetap menjadi jejak keamanan/administratif seperti sekarang.

4. **Template terpakai di-soft-delete; tidak terpakai boleh hard-delete.**
   - Route hapus selalu meminta konfirmasi berisi nama template dan jumlah dokumen terdampak.
   - Bila `meetings()->exists()` → isi `deleted_at`; relasi `Meeting::template()` memakai `withTrashed()` agar riwayat dokumen tetap menampilkan nama template.
   - Jika belum dipakai → hapus permanen (file/relasi tidak ada).
   - Tidak ada unique index nama di DB saat ini; validasi unique diubah menjadi unik di antara template non-terhapus.

5. **Approval & hak akses.**
   - Tidak menambah role global “Approval”; approver adalah penugasan per dokumen.
   - Aksi Approval: hanya approver yang ditugaskan (dan stage aktif) yang boleh merespons; Admin/Notulis boleh mengatur konfigurasi approver selama dokumen belum terkunci dan belum ada respons.
   - Notulis/Admin: buat/edit/finalkan/atur approver. Anggota/Approver: baca, komentar, balas/forward sesuai hak lihat. Reader: baca saja.
   - Semua endpoint baru memakai Policy + validasi `exists`/role/visibilitas dokumen.

6. **Notifikasi push APK disiapkan bertahap.**
   - In-app (database) dan email langsung berfungsi.
   - Push APK memakai device token + FCM HTTP v1 + plugin `@capacitor/push-notifications`. Karena repo ini belum memiliki `google-services.json`/kredensial Firebase, channel push dibuat graceful-disabled dan dapat diuji dengan fake/log driver; aktivasi end-to-end menunggu kredensial Firebase dari tim.

### Detail per fase

#### Fase A+B — Template dan Lampiran/Media

**A1. Hapus template**
- Tambah `SoftDeletes` + kolom `deleted_at` pada `meeting_templates`.
- `DELETE /admin/template/{template}`: hitung `meetings_count`; jika > 0 soft delete, jika 0 hard delete; audit `template.deleted` / `template.soft_deleted`.
- Index template mengirim `meetings_count`; modal konfirmasi memakai dialog yang ada (judul, nama template, peringatan dampak, tombol Batal & Hapus merah).
- Daftar template mengecualikan yang terhapus; restore tidak wajib di fase ini.

**A2. Rekomendasi template**
- Tabel pivot `meeting_template_divisions`; form admin dapat memilih satu/banyak divisi untuk template.
- Endpoint `GET /notulen/template-rekomendasi` melakukan skoring:
  - + bobot tinggi: `meeting_type` sama, divisi template cocok dengan `division_id` meeting;
  - + bobot sedang: token judul cocok dengan nama/deskripsi/section template;
  - + bobot kecil: `document_type` sesuai;
  - hanya template aktif, bukan yang sudah dipilih, urut skor tertinggi; sertakan alasan singkat kecocokan.
- UI Create/Edit menampilkan kartu “Template relevan” (debounce 400 ms saat judul/jenis/divisi berubah), tombol “Gunakan template” satu klik, tombol tutup, dan input pencarian manual (memakai endpoint yang sama dengan `q`).

**B3. Lampiran multi-jenis**
- Tambah kolom `category` (`audio|image|pdf|office|document|other|link`), `checksum`, `metadata` pada `attachments`; `kind` lama tetap (`file|link|recording`).
- Konfigurasi terpusat `config/attachments.php`:
  - audio: mp3, m4a, wav, ogg, oga, aac, flac, opus;
  - gambar: jpg, jpeg, png, webp, gif (tanpa SVG);
  - PDF; Office: doc, docx, xls, xlsx, ppt, pptx, odt, ods, odp; dokumen teks: txt, csv, rtf;
  - lainnya: daftar aman/configurable (tanpa php, html, js, svg, executable);
  - batas default per file ≤ batas server (20 MB saat ini) dan dapat diatur via env; maksimum jumlah file per aksi.
- Validasi server: ekstensi + MIME aktual (finfo), nama file di-sanitize, path acak di disk privat, tolak file kosong/tidak dikenal; link tetap hanya http/https.
- Progress upload: UI memakai XHR/FormData (atau `useForm` dengan `onProgress`) dan menampilkan status per file; dukung multi-file berurutan; response JSON bila `Accept: application/json`.
- Endpoint pratinjau `GET /lampiran/{attachment}/pratinjau`: hanya untuk kategori aman; `Content-Disposition: inline`, `X-Content-Type-Options: nosniff`, header CSP untuk PDF; otorisasi `view` meeting; rate limit. Audio memakai `BinaryFileResponse`/dukungan Range agar seek berjalan.
- UI lampiran: daftar berikon sesuai kategori, ukuran, modal pratinjau gambar/PDF, `<audio controls>` inline untuk audio, tombol unduh terpisah, tombol hapus dengan konfirmasi.

**B4. Media APK (MediaStore)**
- Plugin native Capacitor `MediaStoreSaver` (Java/Kotlin) didaftarkan di `MainActivity`:
  - `downloadAndSave({ url, fileName, mimeType, album })` memakai cookie WebView/CookieManager untuk mengunduh file terautentikasi lalu menulis ke MediaStore (`Downloads`, `Images`, `Audio`) pada API 29+; untuk API 24–28 menulis ke direktori publik + `MediaScannerConnection.scanFile` dengan izin `WRITE_EXTERNAL_STORAGE` (`maxSdkVersion="28"`).
  - Pengembalian berisi URI/album/lokasi agar UI menampilkan “Tersimpan di Galeri/Unduhan”.
- Helper JS `saveToDeviceGallery`/`downloadAttachment`: di APK memanggil plugin native; di web tetap unduhan biasa. Digunakan untuk unduhan lampiran, foto Quick Note yang diambil/dipilih, dan rekaman audio yang dibuat/diunggah lewat APK.
- Tambah aksi rekam audio singkat di panel lampiran (MediaRecorder WebView/native) atau input `accept="audio/*" capture` yang hasilnya disimpan ke MediaStore setelah berhasil diunggah.
- Manifest: izin `WRITE_EXTERNAL_STORAGE` maxSdkVersion 28 (runtime request hanya API ≤28), `RECORD_AUDIO` bila perekam ditambahkan; API 29+ tidak perlu izin tulis media.
- Naikkan versi APK dan lakukan UAT fisik Android 8/10/13/15 (foto, audio, PDF/Office, unduhan, pencabutan izin, aplikasi galeri).

#### Fase C+D — Master Lokasi, Approval, Tanda Tangan, Timeline, Push

**C5. Master lokasi bisnis**
- Tabel `locations` + CRUD di `/admin/lokasi` (middleware `admin` + permission `admin.manage`; Super Admin otomatis).
- Field: `branch_id` nullable, `name`, `slug`, `code` nullable unik, `type`, `address`, `city`, `is_active`.
- Halaman admin: list + form tambah/edit + aktif/nonaktif; hapus ditolak jika dipakai meeting (nonaktifkan sebagai alternatif); audit CRUD.
- Meeting create/edit/autosave menerima `location_id` (validasi `exists`, hanya lokasi aktif saat memilih); payload meeting menyertakan `location` + `location.branch`; daftar dokumen mendapat filter `location_id` (dan chip filter).
- Tambah `branches.head_id` nullable; UI cabang dapat menunjuk Kepala Cabang; resolver fallback ke user aktif ber-role dasar `kepala_cabang` pada cabang.

**D6/D7. Approval workflow + alasan**
- Tabel `meeting_approvals` (lihat skema).
- Aksi:
  - Atur approver: `PUT /notulen/{meeting}/approver` dengan `{ mode: parallel|sequential, approvers: [{ user_id, stage? }] }`; validasi user aktif, dapat melihat dokumen, bukan pembuat yang sama untuk approver tunggal? (multi tetap boleh lintas peran asal bukan self-approve oleh yang memfinalkan), belum terkunci, belum ada respons; audit `meeting.approvals_configured`; catat timeline.
  - Finalisasi: payload lama `approver_id` tetap didukung; opsional payload baru `approval_mode` + `approvers[]` membuat konfigurasi sekaligus. Status meeting tetap `final`.
  - Respons: `POST /notulen/{meeting}/approval/{approval}/respond` dengan `{ status: approved|rejected|revision_requested, reason? }`; validasi `reason` wajib untuk `rejected`/`revision_requested`, opsional untuk `approved` (maks 2.000 karakter); hanya stage aktif; update status, reason, `responded_at`; audit + timeline + notifikasi. Gunakan transaksi + row lock untuk mencegah balapan approve/reject.
  - Ringkasan status: pending / approved / rejected / revision_requested; progres paralel/berurutan; jika semua stage approved → `approved`; jika ada rejected/revision → alur terblokir dan approver stage berikutnya tidak bisa merespons sampai dikonfigurasi ulang.
  - UI detail: panel Approval menampilkan daftar approver per stage, badge status, alasan, waktu, tombol Setujui/Tolak/Minta Revisi (dialog alasan) dan tombol atur approver bagi yang berwenang; dashboard approval membaca `meeting_approvals` aktif + fallback legacy.

**D8. Tanda tangan, notifikasi, timeline, push**
- Signature creator tetap; signature approver disimpan di baris approval; endpoint legacy `POST /notulen/{meeting}/tanda-tangan/{role}` tetap ada dan kini mengirim notifikasi + timeline.
- `MeetingMemberResolver` baru: creator, peserta, admin dokumen, approver, dan anggota yang memperoleh akses sesuai kerahasiaan; aktif, unik, kecuali aktor. Semua anggota menerima notifikasi in-app/email saat ada tanda tangan atau respons approval: memuat nama, waktu, status, judul dokumen, URL.
- Timeline dokumen di detail menampilkan event terbaru (nama, waktu, status, alasan, jenis aksi) dengan urutan kronologis; endpoint refresh timeline.
- Push: tabel `device_tokens`; endpoint daftar/hapus token; channel notifikasi `PushChannel` (FCM HTTP v1) yang membaca token user; di APK tambah plugin push + handler notifikasi klik → buka dokumen; tanpa kredensial Firebase channel menjadi no-op tercatat. Uji end-to-end push menunggu kredensial.

#### Fase E — Mention Divisi, Anggota Dokumen, Direct/Forward/Reply

**E9. Mention `@` divisi & anggota**
- Pertahankan mention yang ada; tambah sinkronisasi anggota:
  - `meeting_participants.source` (`manual|division_mention|division_select|direct|approver`), default `manual` untuk data lama.
  - Tabel `meeting_member_exclusions` untuk mencatat individu yang dihapus dari ekspansi divisi.
  - Saat simpan/autosave, `MeetingMemberSyncService` membaca tag divisi dari konten: tambahkan semua user aktif di divisi itu sebagai peserta (`division_mention`) kecuali ada di exclusions; peserta otomatis yang tidak lagi punya sumber divisi dihapus, peserta manual dipertahankan.
  - Menghapus individu dari UI → hapus peserta/akses bila sumbernya otomatis + catat exclusion; menambahkan manual → hapus exclusion.
- Halaman Edit mendapat panel Anggota (tambah/cari user, hapus individu, tandai sumber divisi); halaman Create tetap auto-add saat pilih divisi; mention divisi dari editor memicu sinkronisasi setelah autosave/simpan.
- Mode Sheet: dropdown divisi yang sudah ada tetap; bila memungkinkan tambahkan node mention di rich cell agar konsisten (minimal dropdown divisi pada baris dianggap tag divisi bila dipilih via picker; jangan mengubah format sel lama).
- **Catatan kompatibilitas**: tes lama `PageSmokeTest::test_creating_meeting_extracts_tags_from_editor_content` mengharapkan peserta hanya 1 meskipun konten menyebut divisi; setelah perubahan ini ekspektasi tes tersebut perlu diperbarui karena perilaku baru memang menambah seluruh anggota divisi.

**E10. Direct / Forward / Reply**
- Tabel `meeting_dispatches` (lihat skema).
- Direct resmi:
  - Pilih target “Kepala Cabang (otomatis)” atau user tertentu; untuk Kepala Cabang, resolve lokasi → cabang → `branches.head_id`/user role dasar `kepala_cabang` aktif; validasi penerima dapat melihat dokumen.
  - Simpan `kind=direct`, `is_official=true`, `branch_id`; timeline + notifikasi + audit.
  - Opsi “Picu approval” (default aktif untuk Direct ke Kepala Cabang): buat/tautkan baris `meeting_approvals` stage berikutnya yang belum selesai; respons approval lewat thread atau panel approval memakai service yang sama.
- Forward personal:
  - Penerima adalah anggota dokumen yang dapat melihat dokumen; `kind=forward`, `is_official=false`, tidak membuat approval, tidak mengubah peserta/alur resmi; timeline mencatat forward personal; isi pesan hanya terlihat oleh pengirim/penerima di thread.
- Balasan:
  - Penerima membalas thread; balasan `kind=reply`, `parent_id` root, `is_official` mengikuti root.
  - Untuk Direct yang tertaut approval, balasan dapat menyertakan `approval_status` + `reason`; validasi reason sama dengan poin 7 dan memanggil ApprovalService; jika bukan approver/stage tidak aktif, tolak field approval.
- UI: tombol “Kirim Langsung” dan “Teruskan” di detail; panel Komunikasi berisi daftar thread milik user + thread resmi dokumen, form balasan, badge belum dibaca, mention `@` pada isi pesan; notifikasi menuju anchor thread.

#### Fase F — Edit AI & Komentar per Poin

**F11. Edit resume AI**
- Tambah kolom `ai_summaries.original_content`, `is_manually_edited`, `edited_by`, `edited_at`; tabel `ai_summary_revisions`.
- Saat generate selesai: simpan `original_content`, buat revisi ke-1 `source=ai`.
- Saat edit (endpoint lama diperluas): validasi field `ringkasan`, `poin[]`, `keputusan[]`, `action_items[]`; simpan revisi sebelumnya, update konten, set manual flag + editor + waktu, reset status approval ke draft; audit + timeline. UI modal edit di panel AI + badge “Diedit manual”.
- `POST /ai-summaries/{id}/kembalikan-ai`: pulihkan `original_content`, buat revisi `source=revert`, set `is_manually_edited=false`, reset approval; audit + timeline.
- Riwayat versi: endpoint `GET /ai-summaries/{id}/riwayat` + dialog daftar revisi; tombol “Generate ulang” yang ada membuat versi AI baru tanpa menghapus versi lama.
- Existing rows: migrasi backfill `original_content = content`.

**F12. Komentar per poin**
- Anchor stabil:
  - Docs: inject `id` unik pada node blok (paragraph, heading, listItem, tableRow) melalui ekstensi Tiptap kustom; sanitizer/parser mempertahankan `attrs.id`; dokumen lama mendapat ID saat dibuka/disimpan di editor (tanpa migrasi konten paksa).
  - Sheet: tambahkan `attrs.id` pada `tableRow` (baris) di Sheet; renderer/ekspor mengabaikan atribut baru; anchor = `sheet_row:{id}`.
- Tabel `meeting_comments` + `meeting_comment_mentions` (opsional) untuk thread, mention, resolved.
- UI:
  - Badge jumlah komentar + status unresolved pada tiap poin/baris di halaman detail dan editor; klik membuka panel thread (root + balasan, mention `@`, resolve/reopen).
  - Semua anggota yang berhak melihat dokumen dapat membaca; yang boleh berkomentar: pengguna dengan akses lihat yang bukan role `reader` (Admin/Notulis/Anggota/Approver/Manager/SPV/Kepala Cabang); author/Admin dapat menghapus; mention mengirim notifikasi in-app/email/push.
- Validasi anchor harus ada pada konten dokumen saat komentar dibuat; simpan `anchor_label` snapshot agar komentar tetap terbaca bila teks berubah.

#### Fase G — Presence, Konflik, Presentasi

**G13. Indikator aktif & konflik**
- Tabel `meeting_presences`; heartbeat `POST /notulen/{meeting}/presence` tiap 10–15 detik saat tab terlihat (berisi `client_id`, `status: viewing|editing`, `section`, `context` cell/row); leave saat unmount; TTL 30–45 detik; prune berkala.
- Endpoint polling ringan `GET /notulen/presence?ids[]=...` (hanya meeting yang boleh dilihat user) mengembalikan map `meeting_id → [{id,name,initials,status,section,last_seen_at}]`.
- UI:
  - Baris dokumen di daftar: avatar/titik hijau + nama (maks beberapa, hover/tooltip sisanya) untuk yang sedang membuka/mengedit.
  - Halaman Edit/Show: daftar kolaborator aktif + indikator per bagian (`Judul`, `Agenda`, `Isi`, sel/baris Sheet) dan label “sedang diedit oleh …”.
  - Mode Docs tetap memakai Yjs untuk penggabungan teks real-time; heartbeat menyatukan presence lintas mode Docs/Sheet.
- Konflik edit:
  - Tambah `meetings.content_revision` bigint default 0; dinaikkan atomik setiap autosave/update konten; response JSON mengembalikan `content_revision`.
  - Request autosave/update menyertakan `content_revision` dasar (opsional untuk kompatibilitas klien lama). Jika beda dan konten berbeda → `409 Conflict` berisi revisi terbaru + info pengedit terakhir; UI menampilkan dialog “Muat versi terbaru” / “Simpan sebagai salinan dokumen” (tidak menimpa diam-diam); catat audit `meeting.edit_conflict`.
  - Mode Docs dengan Yjs mengandalkan merge Yjs; konflik DB tetap ditangani untuk mode Sheet/klien tanpa Yjs.

**G14. Mode presentasi**
- Route `GET /notulen/{meeting}/presentasi` (Inertia `Meetings/Present`) + endpoint data `GET /notulen/{meeting}/presentasi/data?since_revision=`.
- Slide dibangun dari konten: judul, agenda, bagian/heading, baris tabel sheet (satu poin per slide), keputusan, action item, ringkasan AI; navigasi keyboard (←/→/Home/End/Esc), tombol, swipe; Fullscreen API; URL hash nomor slide.
- Tema presentasi memakai token build system yang ada (`tokens.css`): pilihan Terang/Gelap/System dengan variabel background/surface/primary; kontras teks terjaga; tersimpan di localStorage.
- Live edit: presentasi dibuka di tab/jendela terpisah (tombol “Presentasikan” `target=_blank`) sehingga editor tetap terbuka; Present melakukan polling ringan 2–3 detik berdasarkan `content_revision` + `BroadcastChannel` untuk pembaruan instan di browser yang sama; posisi slide dipertahankan berdasarkan ID slide/bagian.
- E2E: dokumen terenkripsi tidak dapat didekripsi di server; fase awal menampilkan pesan bahwa presentasi E2E memerlukan unlock di klien (atau menggunakan konten terdekripsi yang tersedia di memori) — tidak membocorkan ciphertext/plaintext ke server.

---

## 4. Perubahan skema database

Semua migrasi aditif. Nama file mengikuti konvensi tanggal; urutan final dapat disesuaikan saat implementasi. Rollback tersedia di setiap migrasi (`down`).

### Daftar migrasi yang diusulkan

| Fase | Migrasi | Isi |
|---|---|---|
| A | `add_soft_deletes_to_meeting_templates_table` | `deleted_at` nullable + index |
| A | `create_meeting_template_divisions_table` | pivot template–divisi |
| B | `add_media_fields_to_attachments_table` | `category`, `checksum`, `metadata` + index; backfill kategori |
| C | `create_locations_table` | master lokasi bisnis |
| C | `add_location_id_to_meetings_table` | FK nullable `location_id` + index (kolom `location` lama tetap) |
| C | `add_head_id_to_branches_table` | FK nullable `head_id` (opsional/backfill null) |
| C+D | `create_meeting_approvals_table` | approver per dokumen + stage + status + reason + signature |
| C+D | `create_meeting_timeline_events_table` | timeline dokumen terpadu |
| C+D | `backfill_legacy_meeting_approvers` | data-only: salin approver legacy ke approval (idempoten) |
| C+D | `create_device_tokens_table` | token push perangkat |
| E | `add_source_to_meeting_participants_table` | `source` default `manual` + index |
| E | `create_meeting_member_exclusions_table` | pengecualian ekspansi divisi |
| E | `create_meeting_dispatches_table` | Direct/Forward/Reply thread |
| F | `add_ai_edit_fields_to_ai_summaries_table` | original content, manual flag, editor, waktu; backfill |
| F | `create_ai_summary_revisions_table` | riwayat revisi resume AI |
| F | `create_meeting_comments_table` | komentar per poin + resolve + anchor |
| F | `create_meeting_comment_mentions_table` | mention user pada komentar |
| G | `add_content_revision_to_meetings_table` | optimistic locking autosave |
| G | `create_meeting_presences_table` | presence heartbeat |

### DDL inti (PostgreSQL)

```sql
-- Fase A
ALTER TABLE meeting_templates ADD COLUMN deleted_at TIMESTAMP NULL;
CREATE INDEX meeting_templates_deleted_at_index ON meeting_templates (deleted_at);

CREATE TABLE meeting_template_divisions (
    meeting_template_id BIGINT NOT NULL REFERENCES meeting_templates(id) ON DELETE CASCADE,
    division_id BIGINT NOT NULL REFERENCES divisions(id) ON DELETE CASCADE,
    created_at TIMESTAMP NULL,
    PRIMARY KEY (meeting_template_id, division_id)
);
CREATE INDEX meeting_template_divisions_division_id_index ON meeting_template_divisions (division_id);

-- Fase B
ALTER TABLE attachments
    ADD COLUMN category VARCHAR(20) NOT NULL DEFAULT 'other',
    ADD COLUMN checksum CHAR(64) NULL,
    ADD COLUMN metadata JSONB NULL;
CREATE INDEX attachments_category_index ON attachments (category);

-- Fase C
CREATE TABLE locations (
    id BIGSERIAL PRIMARY KEY,
    branch_id BIGINT NULL REFERENCES branches(id) ON DELETE SET NULL,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL UNIQUE,
    code VARCHAR(50) NULL UNIQUE,
    type VARCHAR(20) NOT NULL DEFAULT 'branch',
    address TEXT NULL,
    city VARCHAR(120) NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT locations_type_check CHECK (type IN ('branch','office','clinic','other'))
);
CREATE INDEX locations_branch_id_index ON locations (branch_id);
CREATE INDEX locations_is_active_index ON locations (is_active);

ALTER TABLE meetings ADD COLUMN location_id BIGINT NULL REFERENCES locations(id) ON DELETE SET NULL;
CREATE INDEX meetings_location_id_index ON meetings (location_id);

ALTER TABLE branches ADD COLUMN head_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL;
CREATE INDEX branches_head_id_index ON branches (head_id);

-- Fase C+D
CREATE TABLE meeting_approvals (
    id BIGSERIAL PRIMARY KEY,
    meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    user_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    name VARCHAR(255) NOT NULL,
    stage SMALLINT NOT NULL DEFAULT 1,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    reason TEXT NULL,
    responded_at TIMESTAMP NULL,
    signature_path VARCHAR(255) NULL,
    signature_original_name VARCHAR(255) NULL,
    signed_at TIMESTAMP NULL,
    created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT meeting_approvals_status_check CHECK (status IN ('pending','approved','rejected','revision_requested')),
    CONSTRAINT meeting_approvals_stage_check CHECK (stage >= 1),
    CONSTRAINT meeting_approvals_meeting_user_unique UNIQUE (meeting_id, user_id)
);
CREATE INDEX meeting_approvals_meeting_stage_status_index ON meeting_approvals (meeting_id, stage, status);
CREATE INDEX meeting_approvals_user_status_index ON meeting_approvals (user_id, status);

CREATE TABLE meeting_timeline_events (
    id BIGSERIAL PRIMARY KEY,
    meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    actor_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    type VARCHAR(80) NOT NULL,
    subject_type VARCHAR(120) NULL,
    subject_id BIGINT NULL,
    summary VARCHAR(500) NULL,
    payload JSONB NULL,
    created_at TIMESTAMP NULL
);
CREATE INDEX meeting_timeline_events_meeting_created_index ON meeting_timeline_events (meeting_id, created_at);
CREATE INDEX meeting_timeline_events_type_index ON meeting_timeline_events (type);

CREATE TABLE device_tokens (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token TEXT NOT NULL UNIQUE,
    platform VARCHAR(20) NOT NULL DEFAULT 'android',
    device_name VARCHAR(255) NULL,
    app_version VARCHAR(50) NULL,
    last_used_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
CREATE INDEX device_tokens_user_id_index ON device_tokens (user_id);

-- Fase E
ALTER TABLE meeting_participants ADD COLUMN source VARCHAR(30) NOT NULL DEFAULT 'manual';
CREATE INDEX meeting_participants_meeting_source_index ON meeting_participants (meeting_id, source);

CREATE TABLE meeting_member_exclusions (
    id BIGSERIAL PRIMARY KEY,
    meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    division_id BIGINT NULL REFERENCES divisions(id) ON DELETE SET NULL,
    excluded_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT meeting_member_exclusions_meeting_user_unique UNIQUE (meeting_id, user_id)
);

CREATE TABLE meeting_dispatches (
    id BIGSERIAL PRIMARY KEY,
    meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    parent_id BIGINT NULL REFERENCES meeting_dispatches(id) ON DELETE CASCADE,
    batch_id UUID NULL,
    kind VARCHAR(20) NOT NULL,
    sender_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    sender_name VARCHAR(255) NOT NULL,
    recipient_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    recipient_name VARCHAR(255) NOT NULL,
    branch_id BIGINT NULL REFERENCES branches(id) ON DELETE SET NULL,
    subject VARCHAR(255) NULL,
    body TEXT NOT NULL,
    approval_id BIGINT NULL REFERENCES meeting_approvals(id) ON DELETE SET NULL,
    is_official BOOLEAN NOT NULL DEFAULT FALSE,
    read_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT meeting_dispatches_kind_check CHECK (kind IN ('direct','forward','reply'))
);
CREATE INDEX meeting_dispatches_meeting_created_index ON meeting_dispatches (meeting_id, created_at);
CREATE INDEX meeting_dispatches_recipient_read_index ON meeting_dispatches (recipient_id, read_at);
CREATE INDEX meeting_dispatches_parent_id_index ON meeting_dispatches (parent_id);

-- Fase F
ALTER TABLE ai_summaries
    ADD COLUMN original_content JSONB NULL,
    ADD COLUMN is_manually_edited BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN edited_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    ADD COLUMN edited_at TIMESTAMP NULL;

CREATE TABLE ai_summary_revisions (
    id BIGSERIAL PRIMARY KEY,
    ai_summary_id BIGINT NOT NULL REFERENCES ai_summaries(id) ON DELETE CASCADE,
    version INTEGER NOT NULL,
    content JSONB NOT NULL,
    source VARCHAR(20) NOT NULL,
    edited_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    CONSTRAINT ai_summary_revisions_source_check CHECK (source IN ('ai','manual','revert')),
    CONSTRAINT ai_summary_revisions_summary_version_unique UNIQUE (ai_summary_id, version)
);

CREATE TABLE meeting_comments (
    id BIGSERIAL PRIMARY KEY,
    meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    parent_id BIGINT NULL REFERENCES meeting_comments(id) ON DELETE CASCADE,
    author_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    author_name VARCHAR(255) NOT NULL,
    anchor_type VARCHAR(30) NOT NULL,
    anchor_id VARCHAR(120) NOT NULL,
    anchor_label TEXT NULL,
    body TEXT NOT NULL,
    resolved_at TIMESTAMP NULL,
    resolved_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT meeting_comments_anchor_type_check CHECK (anchor_type IN ('doc_block','sheet_row'))
);
CREATE INDEX meeting_comments_meeting_anchor_index ON meeting_comments (meeting_id, anchor_type, anchor_id);
CREATE INDEX meeting_comments_parent_id_index ON meeting_comments (parent_id);

CREATE TABLE meeting_comment_mentions (
    comment_id BIGINT NOT NULL REFERENCES meeting_comments(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    PRIMARY KEY (comment_id, user_id)
);

-- Fase G
ALTER TABLE meetings ADD COLUMN content_revision BIGINT NOT NULL DEFAULT 0;

CREATE TABLE meeting_presences (
    id BIGSERIAL PRIMARY KEY,
    meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    client_id VARCHAR(64) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'viewing',
    section VARCHAR(80) NULL,
    context JSONB NULL,
    last_seen_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT meeting_presences_status_check CHECK (status IN ('viewing','editing')),
    CONSTRAINT meeting_presences_meeting_user_client_unique UNIQUE (meeting_id, user_id, client_id)
);
CREATE INDEX meeting_presences_meeting_seen_index ON meeting_presences (meeting_id, last_seen_at);
```

### Data backfill & rollback

- **Attachments**: isi `category` dari `kind`/`mime_type` lama (`link` → `link`, `recording` → `audio`, `image/*` → `image`, `application/pdf` → `pdf`, Office → `office`, lainnya → `document`/`other`).
- **Approval legacy**: untuk setiap `meetings.approver_id` yang tidak null, buat satu `meeting_approvals` stage 1; status `approved` + salin signature bila `meeting_signatures` role `approver` ada, selain itu `pending`. Idempoten (`whereDoesntExist`).
- **AI summary**: `original_content = content` untuk baris lama.
- **Rollback**: semua `down()` menghapus tabel/kolom baru; data lama di kolom lama tidak tersentuh. Catatan: rollback Fase A setelah ada template soft-deleted akan menghilangkan `deleted_at` sehingga template tersebut muncul kembali (data tidak hilang; nonaktifkan bila perlu). Rollback setelah data baru dibuat akan menghapus data fitur baru — backup sebelum migrasi produksi.

---

## 5. Daftar endpoint baru / perubahan endpoint

Semua route berada di middleware `auth, verified` (kecuali disebut lain), memakai session + CSRF seperti aplikasi yang ada. Nama route mengikuti konvensi campuran Indonesia/Inggris yang sudah berjalan.

### Fase A — Template

| Method | URI | Name | Keterangan |
|---|---|---|---|
| DELETE | `/admin/template/{template}` | `admin.templates.destroy` | Hapus/soft delete + audit; butuh konfirmasi di UI; mengembalikan sukses/gagal |
| GET | `/notulen/template-rekomendasi` | `meetings.templates.suggest` | JSON rekomendasi & pencarian manual; query `title`, `meeting_type`, `document_type`, `division_id`, `q`, `exclude_ids[]` |
| POST/PATCH | `/admin/template` / `/admin/template/{template}` | existing | Payload diperluas `division_ids[]`; index mengirim `meetings_count` |

### Fase B — Lampiran

| Method | URI | Name | Keterangan |
|---|---|---|---|
| POST | `/notulen/{meeting}/lampiran` | `attachments.store` | Diperluas: multi-file/`files[]`, kategori audio/gambar/PDF/Office/dokumen/link, progress di klien; response JSON untuk XHR |
| GET | `/lampiran/{attachment}/pratinjau` | `attachments.preview` | Inline aman untuk gambar/PDF/audio (auth view, rate limit) |
| GET | `/lampiran/{attachment}` | `attachments.download` | Tetap unduhan attachment (sudah ada) |
| DELETE | `/lampiran/{attachment}` | `attachments.destroy` | Tetap (sudah ada) |

Bridge native (bukan HTTP): `MediaStoreSaver.downloadAndSave`, `saveBase64` di APK.

### Fase C — Lokasi bisnis

| Method | URI | Name | Keterangan |
|---|---|---|---|
| GET | `/admin/lokasi` | `admin.locations.index` | Halaman master lokasi (Inertia), permission `admin.manage` |
| POST | `/admin/lokasi` | `admin.locations.store` | Tambah lokasi |
| PATCH | `/admin/lokasi/{location}` | `admin.locations.update` | Ubah lokasi |
| DELETE | `/admin/lokasi/{location}` | `admin.locations.destroy` | Hapus jika belum dipakai meeting; jika dipakai tolak + sarankan nonaktif |
| PATCH | `/admin/cabang/{branch}` | existing | Payload diperluas `head_id` (opsional) |
| POST/PATCH | `/notulen` / `/notulen/{meeting}` / autosave | existing | Menerima `location_id`; index menerima filter `location_id` |

### Fase D — Approval, tanda tangan, timeline, perangkat

| Method | URI | Name | Keterangan |
|---|---|---|---|
| PUT | `/notulen/{meeting}/approver` | `meetings.approvers.sync` | Atur approver `{ mode, approvers: [{ user_id, stage? }] }` |
| POST | `/notulen/{meeting}/approval/{approval}/respond` | `meetings.approvals.respond` | `{ status: approved\|rejected\|revision_requested, reason? }` |
| POST | `/notulen/{meeting}/approval/{approval}/tanda-tangan` | `meetings.approvals.signature` | Upload/gambar tanda tangan approver (image aman) |
| POST | `/notulen/{meeting}/finalkan` | `meetings.finalize` | Diperluas: dukung payload approver tunggal lama dan payload multi-approver baru |
| POST | `/notulen/{meeting}/tanda-tangan/{role}` | `meeting-signatures.store` | Tetap; kini mengirim notifikasi + timeline |
| GET | `/notulen/{meeting}/riwayat` | `meetings.timeline` | JSON timeline (atau sudah disertakan di props Show, endpoint untuk refresh) |
| POST | `/perangkat` | `devices.store` | Daftarkan token push APK `{ token, platform, device_name?, app_version? }` |
| DELETE | `/perangkat/{deviceToken}` | `devices.destroy` | Hapus token saat logout/uninstall |

### Fase E — Anggota & komunikasi

| Method | URI | Name | Keterangan |
|---|---|---|---|
| POST | `/notulen/{meeting}/peserta` | `meetings.members.store` | Tambah anggota manual `{ user_id }`; hapus exclusion |
| DELETE | `/notulen/{meeting}/peserta/{user}` | `meetings.members.destroy` | Hapus anggota; buat exclusion bila berasal dari divisi |
| GET | `/notulen/{meeting}/komunikasi` | `meetings.dispatches.index` | JSON thread/komunikasi user + thread resmi |
| POST | `/notulen/{meeting}/disposisi` | `meetings.dispatches.store` | `{ kind: direct\|forward, route?: branch_head\|user, recipient_ids?, subject?, body, trigger_approval? }` |
| POST | `/notulen/{meeting}/disposisi/{dispatch}/balas` | `meetings.dispatches.reply` | `{ body, approval_status?, reason? }` |
| POST | `/notulen/{meeting}/disposisi/{dispatch}/baca` | `meetings.dispatches.read` | Tandai thread terbaca |
| (otomatis) | simpan/autosave | existing | Sinkronisasi mention divisi → peserta + exclusion |

### Fase F — AI & komentar

| Method | URI | Name | Keterangan |
|---|---|---|---|
| PATCH | `/ai-summaries/{aiSummary}` | `ai-summaries.update` | Diperluas: edit konten + manual flag/revisi + validasi action items |
| POST | `/ai-summaries/{aiSummary}/kembalikan-ai` | `ai-summaries.revert` | Pulihkan konten AI asli |
| GET | `/ai-summaries/{aiSummary}/riwayat` | `ai-summaries.revisions` | JSON daftar revisi |
| GET | `/notulen/{meeting}/komentar` | `meetings.comments.index` | Query `anchor_type`, `anchor_id` |
| POST | `/notulen/{meeting}/komentar` | `meetings.comments.store` | `{ anchor_type, anchor_id, anchor_label?, body, parent_id?, mentioned_user_ids[] }` |
| PATCH | `/komentar/{comment}` | `comments.update` | Edit isi (author) |
| DELETE | `/komentar/{comment}` | `comments.destroy` | Hapus (author/admin) |
| POST | `/komentar/{comment}/selesai` | `comments.resolve` | Tandai thread selesai |
| DELETE | `/komentar/{comment}/selesai` | `comments.reopen` | Buka kembali thread |

### Fase G — Presence, konflik, presentasi

| Method | URI | Name | Keterangan |
|---|---|---|---|
| POST | `/notulen/{meeting}/presence` | `meetings.presence.heartbeat` | Heartbeat presence + lokasi bagian/sel; JSON |
| DELETE | `/notulen/{meeting}/presence` | `meetings.presence.leave` | Hapus presence saat keluar |
| GET | `/notulen/presence` | `meetings.presence.index` | Query `ids[]`; map presence untuk baris daftar dokumen |
| PATCH | `/notulen/{meeting}/autosave` | `meetings.autosave` | Menerima `content_revision`, mengembalikan revisi baru; `409` bila konflik |
| GET | `/notulen/{meeting}/presentasi` | `meetings.present` | Halaman presentasi Inertia |
| GET | `/notulen/{meeting}/presentasi/data` | `meetings.present.data` | JSON slides + `content_revision` (query `since_revision`) |

---

## 6. Keamanan, audit, dan UI lintas fitur

- **Validasi & otorisasi**: setiap aksi baru memakai FormRequest/validasi ketat + Policy; cek kepemilikan/visibilitas meeting pada setiap objek anak (approval, dispatch, comment, attachment, presence, device token).
- **Upload**: verifikasi ekstensi + MIME aktual + ukuran per kategori; tolak file berbahaya; simpan di disk privat dengan nama acak; header inline/no-sniff/CSP; jangan pernah menyajikan file tanpa cek `view`.
- **Rate limit**: upload, pratinjau, komentar, dispatch, presence heartbeat/polling, rekomendasi template, respond approval.
- **Audit**: aksi baru memakai `AuditLogger` dengan `meeting_id` bila relevan; timeline dokumen terpisah untuk konsumsi UI.
- **i18n**: semua teks baru di `id.json` & `en.json`; pesan validasi backend dapat dipetakan di UI atau ditambah bahasa bila diperlukan.
- **UI/UX**: komponen lebih halus mengikuti token yang ada (radius `lg/xl`, shadow soft, spacing scale), state loading/empty/error, aksesibilitas keyboard/aria, responsif mobile/tablet/desktop, modal konfirmasi destruktif dengan tombol merah `destructive`.
- **Format & build check**: setelah tiap fase jalankan `php artisan test`, `npm run build` (dan `npm run typecheck`/`npm run lint` sesuai skrip yang tersedia).

---

## 7. Risiko migrasi & kompatibilitas

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Perubahan perilaku mention divisi menambah peserta | Tes lama `PageSmokeTest` yang mengharapkan 1 peserta akan gagal; peserta dokumen bisa bertambah | Perbarui tes sebagai perubahan perilaku yang disengaja; sediakan exclusion + tombol hapus individu; umumkan ke pengguna |
| Dual alur approval legacy vs baru | Approver tunggal lama/dashboard/signature bisa bentrok | Pertahankan `meetings.approver_id` + `meeting_signatures`; backfill idempoten; service tunggal `ApprovalService`; tes regresi lama wajib lulus |
| Soft delete template | Riwayat dokumen kehilangan relasi template bila relasi tidak `withTrashed` | `Meeting::template()` memakai `withTrashed()`; nama tetap tampil di detail; template terhapus tidak muncul di pilihan |
| Lokasi vs cabang | Kebingungan konsep dan scope akses | `locations` terpisah dan opsional terhubung `branch_id`; scope cabang existing tidak diubah; UI menjelaskan tipe lokasi |
| Upload file berbahaya / spoof MIME | XSS/RCE/file hosting | Allowlist ekstensi + MIME server, bukan SVG/HTML/PHP, disk privat, inline hanya kategori aman, `nosniff`, CSP, otorisasi |
| Batas upload server | Audio >20 MB gagal di produksi | Default mengikuti batas server; dokumentasikan kenaikan `upload_max_filesize`, `post_max_size`, `client_max_body_size` bila perlu |
| MediaStore beda versi Android | File tidak muncul di galeri / crash izin | Implementasi cabang API 29+ dan 24–28; UAT perangkat nyata; plugin mengembalikan error jelas |
| Push FCM belum ada kredensial | Push APK tidak dapat diuji end-to-end | Channel push graceful-disabled + fake driver; in-app/email aktif; siapkan `google-services.json` + service account untuk aktivasi |
| Konflik autosave | Kehilangan edit atau overwrite diam-diam | `content_revision` + 409 + dialog pilihan; Yjs merge untuk Docs; audit konflik |
| Anchor komentar pada dokumen lama | Komentar tidak bisa ditempel sebelum ID blok ada | ID dibuat saat dokumen dibuka/disimpan di editor; validasi anchor; `anchor_label` fallback |
| Banyak polling/presence | Beban DB naik | Heartbeat 10–15 detik, hanya tab terlihat, TTL, index, throttle, prune berkala; bisa ditingkatkan ke Redis/SSE nanti |
| Encrypted document (E2E) | Fitur baru yang butuh isi server (AI, komentar, presentasi) tidak tersedia | Hormati guard E2E yang ada; presentasi/ komentar untuk E2E ditangani di klien atau ditampilkan pesan terkunci; AI tetap diblokir |
| Rollback setelah data baru | Data fitur baru hilang saat migrasi di-rollback | Backup database + storage sebelum deploy; rollback per fase; dokumentasikan konsekuensi |
| Performa migrasi produksi | Lock saat menambah kolom/index pada tabel besar | Kolom nullable/default konstan; pertimbangkan `CREATE INDEX CONCURRENTLY` untuk index tabel besar; migrasi terpisah dari deploy kode jika perlu |

---

## 8. Rencana skenario UAT (A–G)

Skenario rinci per fase akan disertai langkah dan data uji saat implementasi; ringkasan cakupan:

### A — Template
- A1: Admin membuka daftar template → klik hapus template yang dipakai 2 dokumen → modal menampilkan nama + “2 dokumen memakai template ini”, tombol Batal tidak menghapus, tombol Hapus merah → template hilang dari daftar, dokumen lama tetap menampilkan nama template, audit tercatat. Hapus template tanpa dokumen → terhapus permanen. Batal → tidak ada perubahan.
- A2: Di halaman Buat, ketik judul “Rapat Mingguan Divisi IT”, pilih jenis rapat/divisi → muncul template relevan dengan alasan; klik “Gunakan template” → konten & jenis rapat terisi; pencarian manual menemukan template berdasarkan kata kunci; template yang sudah dipakai tidak disarankan ulang.

### B — Lampiran & media
- B3: Unggah audio mp3/m4a/wav, gambar, PDF, docx/xlsx/pptx sekaligus → progress tampil, tipe salah (php/svg/html) ditolak, file > batas ditolak; audio dapat diputar inline dan di-seek; gambar/PDF tampil di modal pratinjau; pengguna tanpa akses dokumen mendapat 403 pada preview/unduh; link non-http ditolak.
- B4 (APK fisik): unduh lampiran audio/PDF dan simpan foto Quick Note dari kamera → file muncul di aplikasi Files/Galeri/Pemutar Musik bawaan; izin ditolak pada Android 8 ditangani dengan pesan; Android 13/15 tidak meminta izin storage berlebihan; hapus aplikasi tidak menghapus file yang sudah tersimpan.

### C — Lokasi bisnis
- Admin membuat lokasi tipe Klinik/Kantor/Cabang terhubung ke cabang → tampil di form notulen → pilih lokasi → tersimpan, tampil di detail, dapat difilter di daftar dokumen; nonaktifkan lokasi → tidak muncul untuk dokumen baru tetapi dokumen lama tetap menampilkan; hapus lokasi yang dipakai ditolak; audit tercatat.

### D — Approval, tanda tangan, notifikasi
- D6/D7: Notulis mengatur 2 approver paralel → keduanya melihat status Menunggu dan bisa merespons; atur 3 approver berurutan stage 1/2/3 → hanya stage 1 bisa merespons, stage 2 terkunci sampai stage 1 setuju; tolak tanpa alasan ditolak validasi; tolak dengan alasan tersimpan; minta revisi wajib alasan; setujui tanpa alasan boleh; setelah semua setuju status alur Approved; percobaan respons oleh bukan approver → 403; dokumen terkunci tidak bisa diubah approval.
- D8: Creator dan approver menandatangani → semua anggota dokumen menerima notifikasi in-app (dan push di APK jika FCM aktif) berisi nama/waktu/status; timeline menampilkan nama, waktu, status, alasan; tampilan mobile/desktop rapi; reader tetap bisa membaca timeline.

### E — Mention & komunikasi
- E9: Di editor ketik `@` → pilih divisi → setelah autosave semua anggota divisi aktif masuk daftar anggota; hapus satu individu → individu keluar; edit ulang dokumen/autosave berikutnya individu tersebut tidak masuk kembali; tambah manual → masuk lagi; anggota divisi nonaktif tidak ditambahkan; tes akses dokumen oleh anggota yang ditambahkan sesuai kerahasiaan.
- E10: Direct ke Kepala Cabang dari dokumen berlokasi cabang X → penerima adalah Kepala Cabang X, tercatat resmi di timeline, approval dibuat bila dipilih; Forward personal ke anggota → tidak mengubah daftar approver/peserta, hanya penerima yang melihat isi thread; penerima membalas Direct dengan Setujui/Tolak/Revisi + alasan → status approval berubah dan tercatat di timeline; bukan approver mencoba balasan approval → ditolak; semua notifikasi mengarah ke thread.

### F — AI & komentar
- F11: Generate resume AI → edit ringkasan/poin → badge “Diedit manual” muncul, status approval kembali draft, riwayat mencatat perubahan; “Kembalikan ke AI asli” mengembalikan konten awal dan menghapus badge manual; generate ulang membuat versi baru tanpa menghapus versi lama; pengguna tanpa izin edit AI ditolak.
- F12: Pada dokumen Docs dan Sheet, beri komentar pada dua poin berbeda → badge jumlah muncul di masing-masing poin, thread terpisah, mention `@` mengirim notifikasi, balasan masuk thread yang sama, resolve menandai selesai, reopen membuka kembali; anggota dokumen lain melihat komentar, outsider tidak bisa mengakses; hapus komentar oleh author/admin berfungsi; anchor tetap benar setelah edit ringan.

### G — Kolaborasi & presentasi
- G13: Dua pengguna membuka dokumen yang sama (Docs dan Sheet) → baris dokumen menampilkan avatar/titik hijau + nama; masing-masing melihat indikator bagian/sel yang sedang diedit; menutup tab dalam <45 detik menghilangkan indikator; autosave bersamaan dengan revisi lama memunculkan dialog konflik dan tidak menimpa diam-diam; pilihan muat versi terbaru/salinan berfungsi dan tercatat audit.
- G14: Klik Presentasikan → tab presentasi layar penuh, navigasi keyboard/sentuhan/antar-slide berfungsi, tema terang/gelap/system berganti sesuai token; edit dokumen di tab lain lalu simpan → slide presentasi ter-update tanpa memutus sesi dan tanpa mengubah posisi slide secara tiba-tiba; keluar fullscreen/Esc berfungsi; pengguna tanpa akses dokumen tidak bisa membuka presentasi; dokumen E2E menampilkan pesan yang sesuai.

---

## 9. Keputusan yang diminta sebelum Fase A+B

1. **Setujui** tabel baru `locations` untuk master lokasi bisnis (tanpa mengubah `branches`) dan `meetings.location_id` nullable.
2. **Setujui** alur approval terpisah dari `meetings.status` dengan kompatibilitas penuh approver tunggal lama (`approver_id`, `meeting_signatures`).
3. **Setujui** pendekatan push: in-app/email + device token + channel FCM scaffolding sekarang; aktivasi push APK menunggu kredensial Firebase/`google-services.json`. Jika kredensial sudah tersedia, mohon disertakan saat konfirmasi.
4. **Setujui** perubahan perilaku mention divisi (menambah seluruh anggota divisi sebagai peserta + exclusion) beserta pembaruan tes lama yang terkait.
5. **Konfirmasi** untuk mulai Fase A+B setelah dokumen ini disetujui. Jika ada preferensi lain (misalnya batas ukuran audio, nama menu “Lokasi Bisnis”, atau urutan fase), mohon dicantumkan.
