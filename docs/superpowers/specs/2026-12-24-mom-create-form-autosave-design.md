# Desain Autosave Langsung pada Form Pembuatan Dokumen

> **Status:** Disetujui dan diimplementasikan

## Intent

Form `/notulen/buat` saat ini menyimpan data hanya setelah pengguna menekan
`Buat dokumen`, kemudian baru masuk ke editor yang memiliki autosave. Alur ini
membuat pengguna harus melewati satu langkah manual sebelum perubahan aman di
server.

Perubahan ini membuat form pembuatan dapat membuat draft secara otomatis saat
pengguna mulai mengisi, tanpa membuat draft kosong ketika halaman hanya dibuka.

## Goals

- Perubahan bermakna pertama pada form membuat draft di background setelah
  debounce 1,5 detik.
- Form tetap berada di layar yang sama dan menampilkan status
  `Menyimpan...`, `Tersimpan otomatis`, `Offline`, atau `Gagal menyimpan`.
- Setelah draft pertama dibuat, perubahan berikutnya memakai endpoint autosave
  yang sama dengan editor.
- Semua data yang tersedia di form awal ikut tersimpan: judul, template, tipe,
  jadwal, divisi, lokasi, notulis, approver, agenda, kerahasiaan, prioritas,
  peserta, dan konten.
- Draft tidak dibuat jika pengguna hanya membuka halaman atau belum mengisi
  judul wajib.
- Tetap mempertahankan authorization, validasi, sanitasi TipTap, sinkronisasi
  tag, conflict revision, dan dukungan offline.

## Non-goals

- Tidak mengubah format dokumen terenkripsi baru; form pembuatan tetap tidak
  menampilkan kontrol enkripsi.
- Tidak menghapus dukungan unlock/autosave untuk dokumen terenkripsi lama.
- Tidak membuat draft kosong pada page load.
- Tidak mengubah policy akses atau aturan pemilihan notulis/approver.

## Approaches

1. **Draft dibuat pada perubahan pertama (dipilih)** — watcher di form
   mengirim POST JSON pertama kali setelah judul tersedia; respons mengembalikan
   ID draft, lalu request berikutnya memakai PATCH autosave. Form tetap terlihat
   sama sehingga tidak ada klik tambahan.
2. Draft dibuat saat page load — implementasi lebih sederhana tetapi
   meninggalkan draft kosong saat pengguna batal.
3. Autosave lokal saja — tidak membuat draft kosong, tetapi perubahan belum
   aman di server sampai pengguna menekan tombol.

Pendekatan pertama dipilih karena mengurangi langkah tanpa menambah sampah
draft dan tetap memberi persistence server.

## Design

### Frontend

- Tambahkan state autosave pada `Meetings/Create.vue`: `draftId`, status,
  waktu tersimpan, dirty flag, timer, in-flight guard, online/offline listener,
  request idempotency key, dan before-unload/Inertia navigation guard.
- Watch seluruh field yang dapat diedit. Debounce 1,5 detik; cegah request
  sebelum judul diisi.
- Request pertama memakai POST `meetings.store` dengan `Accept: application/json`.
  Request berikutnya memakai PATCH `meetings.autosave/{meeting}`.
- Jika perubahan terjadi selama request berjalan, jadwalkan satu request baru
  setelah response selesai. Jangan menimpa perubahan lokal dengan response lama.
- Tombol manual tidak menjadi prasyarat; status autosave menjadi indikator
  utama. Setelah draft tersedia, pengguna tetap dapat membuka editor penuh bila
  diperlukan.

### Backend

- `MeetingController::store()` menerima request JSON dan mengembalikan
  `meeting_id`, `edit_url`, `saved_at`, `content_revision`, dan penanda replay;
  request browser biasa tetap mendapat redirect ke editor untuk kompatibilitas.
- Kunci idempotensi POST disimpan dengan unique constraint pada meeting agar
  retry dan request bersamaan tidak membuat draft ganda.
- Perluas validasi dan persistence `MeetingController::autosave()` untuk
  metadata form create yang belum didukung, termasuk template, tipe, jadwal,
  divisi, lokasi teks/link, dan daftar peserta.
- Perubahan divisi tetap melewati `assertMeetingDivisionScope`; peserta
  disinkronkan secara idempotent berdasarkan `participant_ids`.
- Conflict revision, sanitizer, tag synchronizer, dan audit kerahasiaan tetap
  dipakai pada jalur autosave.

### Recovery

- Saat offline, request ditunda dan status tetap `Offline`; event `online`
  menjadwalkan ulang dirty state.
- Saat validasi atau request gagal, status menjadi `Gagal menyimpan` dan
  perubahan tetap dirty sehingga retry terjadi pada perubahan berikutnya atau
  saat online kembali.
- Replay POST tidak menghapus dirty state; client memperoleh draft lalu
  mengirim PATCH untuk payload lokal terbaru.
- Jika respons PATCH hilang setelah server menyimpan, conflict response
  mengembalikan revision dan konten server. Client hanya retry otomatis bila
  konten server cocok dengan payload autosave yang sebelumnya belum terkonfirmasi;
  conflict dengan perubahan pihak lain tetap ditampilkan dan diblokir sampai
  pengguna memilih memuat ulang versi server.
- Saat before-unload atau navigasi Inertia dan masih dirty/in-flight, navigasi
  diblokir agar perubahan lokal tidak hilang.

## Verification

- Feature test POST JSON membuat draft dan mengembalikan payload autosave.
- Feature test PATCH berikutnya menyimpan metadata, peserta, konten, dan
  revision.
- Regression test redirect POST biasa tetap menuju editor.
- `npm.cmd run typecheck`
- `npm.cmd run build`
- Focused Laravel feature tests dan `git diff --check`.
