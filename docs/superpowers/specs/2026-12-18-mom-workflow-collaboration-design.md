# Desain Rilis Workflow dan Kolaborasi MoM

**Tanggal:** 18 Desember 2026  
**Status:** Menunggu persetujuan final

## Intent

Menjadikan dokumen MoM sebagai alur kerja yang dapat diteruskan, dimintakan
approval, diberi respons beralasan, dan dilacak oleh seluruh anggota dokumen.
Rilis ini juga melengkapi lampiran/media, template, master data, resume AI,
feedback per poin, dan indikator kolaborasi aktif tanpa memecah hak akses yang
sudah berjalan.

## Goals

- Menambahkan konfirmasi pop-up sebelum template dihapus.
- Mendukung lampiran umum termasuk audio (mp3 dan format audio yang disetujui),
  dengan validasi tipe/ukuran dan pemutaran yang aman.
- Menyediakan jalur direct dan forward:
  - direct: dokumen dikirim langsung kepada penerima yang dituju;
  - forward: anggota meneruskan dokumen kepada anggota lain secara personal.
- Penerima dapat memberi approval/rejection atau respons approval dengan alasan.
- Detail dokumen menampilkan notulis, approval, riwayat penerusan, dan respons.
- Setiap tanda tangan/approval mengirimkan pembaruan ke anggota dokumen yang
  berhak melihatnya.
- Mention `@` memiliki dropdown orang dan divisi.
- Template lain dapat dicari dan ditambahkan dari alur pembuatan dokumen.
- Resume AI dapat diedit sebelum disetujui.
- Feedback komentar dapat ditautkan ke setiap poin notulensi.
- Baris/anggota yang aktif berkolaborasi mendapatkan penanda active.
- Master lokasi bisnis dapat dipilih pada dokumen.
- APK Android dapat menggunakan media perangkat melalui kapabilitas native yang
  sesuai platform.

## Non-goals

- Tidak mengubah aturan kerahasiaan dan policy akses menjadi akses publik.
- Tidak mengganti Hocuspocus/Yjs atau stack Laravel/Inertia/Vue.
- Tidak menjadikan approval sebagai pengganti finalisasi notulen.
- Tidak mengirim file/audio ke media perangkat tanpa tindakan eksplisit pengguna
  dan izin Android.

## Constraints

- Data penerima baru harus tetap berintegrasi dengan `meeting_access` dan
  `MeetingRecipientResolver`.
- Attachment tetap dilindungi policy dan route unduh yang ada.
- Signature saat ini unik per `(meeting_id, role)`; desain baru perlu
  memperluasnya menjadi aktor/permintaan yang dapat dilacak.
- Kolaborasi realtime harus tetap dapat berfungsi dalam mode single-user jika
  layanan kolaborasi tidak tersedia.
- Semua aksi workflow penting dicatat pada audit log dan menghasilkan
  notifikasi tanpa membocorkan dokumen kepada pengguna yang tidak berhak.

## Approaches

### A. UI dulu

Membuat seluruh layar dan dialog terlebih dahulu, lalu menyesuaikan backend.
Cepat untuk demonstrasi, tetapi berisiko mengulang UI ketika aturan penerima,
approval, dan akses berubah.

### B. Fitur vertikal satu per satu

Menyelesaikan satu fitur penuh dari database hingga UI sebelum fitur berikutnya.
Lebih mudah diuji per fitur, tetapi model penerima/approval dapat terduplikasi
antara forward, approval, tanda tangan, dan notifikasi.

### C. Fondasi workflow lalu fitur turunan — dipilih

Memperluas model penerima/permintaan/respons, notifikasi, audit, dan akses lebih
dulu. Setelah itu attachment/media, template/master data, lalu feedback,
resume AI, dan presence memakai fondasi yang sama. Ini dipilih karena direct,
forward, approval, signature, dan respons anggota adalah satu alur bisnis.

## Proposed design

### 1. Dokumen dan penerima

Tambahkan entitas permintaan dokumen yang menyimpan meeting, pengirim, penerima,
jenis (`direct`/`forward`), status (`pending`, `approved`, `rejected`,
`responded`, `cancelled`), alasan/respons, dan waktu. Penerima personal
ditambahkan ke akses dokumen setelah validasi policy. Forward membuat jejak
asal dan penerima baru, bukan menghapus riwayat sebelumnya.

Detail dokumen menampilkan:

```text
Notulis · Anggota dokumen · Approval
├─ Direct: [pengirim] → [penerima] · status · alasan
├─ Forward: [pengirim] → [penerima] · status · alasan
└─ Tanda tangan: [nama] · waktu · terlihat oleh anggota berhak
```

### 2. Approval, signature, dan notifikasi

Approval dapat dilakukan oleh penerima yang ditugaskan. Rejection wajib memiliki
alasan, sedangkan approval tidak wajib memiliki alasan. Signature diperluas
agar setiap penanda tangan terkait dengan user dan permintaan/dokumen, lalu
notifikasi dikirim ke anggota dokumen yang berhak. Export tetap menampilkan
signature yang relevan.

### 3. Mention dan master data

Editor menampilkan dropdown setelah `@` untuk orang dan divisi, dengan pencarian
dan keyboard navigation. Hasil mention tetap disinkronkan ke tag/access.

Master lokasi bisnis menggunakan entitas lokasi terpisah yang dapat memuat nama,
kode, cabang/parent, alamat, status aktif, dan metadata yang diperlukan.
Dokumen menyimpan referensi lokasi, sementara teks lokasi lama tetap aman saat
lokasi dinonaktifkan.

### 4. Template

Admin mendapat aksi hapus dengan dialog konfirmasi dan pesan dampak. Template
yang sudah dipakai dokumen tidak dihapus secara destruktif; sistem memakai
soft-delete/nonaktif atau menolak penghapusan sesuai constraint data.

Alur buat dokumen menyediakan pencarian template aktif lintas jenis dokumen,
preview struktur, dan aksi add/apply tanpa kehilangan isian yang sudah dibuat.

### 5. Attachment dan Android

Attachment memvalidasi allowlist MIME/ekstensi, ukuran, nama file, dan
authorization. Audio menampilkan metadata dasar serta kontrol play/pause.
Android menggunakan Capacitor Filesystem/Share atau plugin yang disetujui untuk
menyimpan file ke media perangkat setelah pengguna memilih aksi dan memberi
izin; web tetap memakai unduh/share biasa.

Format audio yang diizinkan adalah MP3, WAV, M4A, dan OGG, maksimal 100 MB per
file.

### 6. Resume AI dan feedback

Resume draft dapat diedit, disimpan sebagai versi, lalu disetujui. Perubahan
manual diberi penanda sumber manual dan tidak menimpa sumber AI mentah.

Feedback komentar memiliki referensi meeting dan anchor/poin notulensi, author,
isi, status, dan thread balasan. Jika struktur editor berubah, feedback tetap
menyimpan fallback teks/versi agar tidak kehilangan konteks.

### 7. Presence

Presence realtime dipetakan ke user dan posisi/baris atau section yang sedang
aktif. UI menampilkan indikator active yang tidak hanya bergantung pada
perubahan isi. Saat layanan realtime gagal, indikator disembunyikan dan editor
tetap dapat digunakan.

Implementasi awal menggunakan user dan section aktif. Koordinat karakter atau
posisi granular dapat ditambahkan kemudian tanpa mengubah alur akses.

### 8. Presentasi/background build system

Kebutuhan ini diwujudkan sebagai artefak slide/demo yang menjelaskan sistem MoM,
alur workflow, dan background worker/build system. Ini bukan fitur runtime pada
aplikasi. Artefak dibuat setelah alur aplikasi stabil agar diagram dan demo
mencerminkan implementasi sebenarnya.

## Decisions recorded

- Status `draft/final/locked` tetap berada pada meeting. Direct, forward, dan
  approval memakai entitas request terpisah dengan status
  `pending/approved/rejected/cancelled`.
- Penerima request mendapat akses selama request aktif. Akses dicabut ketika
  request ditolak/dibatalkan, kecuali penerima telah memiliki akses dari
  peserta, tag, atau divisi.
- Anggota yang dapat melihat dokumen boleh melakukan forward. Hanya penerima
  request yang dapat merespons.
- Request selesai setelah approve/reject. Reject wajib menyimpan alasan.
- Forward/direct hanya ditujukan kepada pengguna internal yang terdaftar pada
  tahap ini.
- Resume AI diedit sebagai versi baru; raw AI asli dipertahankan.
- Feedback menggunakan ID node/baris editor, ditambah fallback teks dan versi.
- Master lokasi minimal memiliki nama, kode, parent/cabang, alamat, dan status
  aktif. `meetings.location` lama dipertahankan untuk histori/export.
- Template yang sudah dipakai tidak dihapus secara destruktif; aksi hapus
  menggunakan nonaktif/soft-delete.

## Success criteria

- Pengguna tidak dapat menghapus template tanpa konfirmasi.
- File audio yang valid dapat diunggah, diputar, diunduh, dan dihapus sesuai
  policy.
- Direct dan forward meninggalkan jejak, dapat direspons dengan alasan, dan
  mengirim notifikasi yang tepat.
- Semua approval/signature terlihat pada detail dokumen bagi anggota berhak.
- Resume AI dapat diedit tanpa menghilangkan versi AI asli.
- Feedback per poin dan indikator active tetap aman saat kolaborasi berlangsung.
- Test backend, frontend/typecheck, dan alur browser utama lulus.

## Remaining builder calls

- Nama tabel dan kelas request dapat dipilih mengikuti konvensi Laravel yang
  sudah ada.
- Provenance akses akan diperluas agar sumber `tag`, `division`, `request`, dan
  `share` tidak saling menghapus saat projector berjalan.
- Signature akan tetap kompatibel dengan creator/approver lama, lalu mendukung
  aktor/request tambahan melalui data relasi baru.

