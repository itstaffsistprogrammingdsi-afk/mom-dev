# Integrasi Pengguna Tracko

Dokumen ini menjelaskan cara Meet-Go menghubungkan pengguna lokal dengan pengguna Tracko melalui REST API.

## Konfigurasi

Isi variabel berikut di `.env` production:

```env
TRACKO_API_URL=https://tracko.example.com/api
TRACKO_MCP_API_KEY=...
TRACKO_FRONTEND_URL=https://tracko.example.com
```

`TRACKO_MCP_API_KEY` harus memiliki akses baca data dan izin direktori pengguna yang dipakai endpoint:

```text
GET {TRACKO_API_URL}/mcp/v1/users/assignment-candidates?limit=1000
```

Endpoint tersebut membutuhkan ability `data:read` dan salah satu permission `user.mention`, `card.assign`, atau `form.submission.assign`. Aktor yang digunakan adalah admin Meet-Go yang sedang login, sehingga email admin tersebut harus sudah terhubung ke akun Tracko.

## Cara menghubungkan

1. Buka **Administrasi → Pengguna**.
2. Klik **Sinkronkan Tracko**.
3. Meet-Go mengambil direktori pengguna Tracko, lalu mencocokkan berdasarkan **email** (case-insensitive).
4. Pengguna Meet-Go yang cocok mendapat `tracko_user_id` dan `tracko_linked_at`.
5. Pengguna Tracko yang belum ada di Meet-Go **diimpor otomatis** sebagai akun aktif dengan peran `member`.
6. Badge **Terhubung** muncul di tabel/kartu pengguna admin.

Ringkasan hasil sync:

- jumlah pengguna baru yang diimpor,
- jumlah pengguna lama yang dihubungkan,
- jumlah yang sudah tertaut,
- jumlah pengguna lokal yang belum cocok dengan Tracko.

## Dampak ke penugasan

Saat action item dikirim ke Tracko:

1. Meet-Go memakai `users.tracko_user_id` bila sudah tertaut.
2. Jika belum tertaut, Meet-Go melakukan lookup email ke
   `/mcp/v1/users/assignment-candidates?query={email}`.
3. Jika tetap tidak ditemukan, card tetap dibuat tanpa assignee dan UI menampilkan peringatan.

Dengan cara ini, koneksi pengguna tidak bergantung pada nama yang bisa berubah, dan penugasan tidak perlu lookup berulang setelah berhasil ditautkan.

## Aturan impor pengguna baru

- Email dinormalisasi menjadi huruf kecil.
- Peran Meet-Go selalu `member`; role Tracko tidak menaikkan hak akses Meet-Go.
- Role Tracko `manager`, `admin`/`super_admin`, dan `hrd` disimpan sebagai `job_title` untuk badge tampilan.
- Divisi pertama dari `division_names` dibuat otomatis bila belum ada, lalu ditautkan ke pengguna.
- Password diisi acak; pengguna memakai **Lupa kata sandi** untuk membuat password sendiri.
- Email langsung ditandai terverifikasi dan akun aktif agar dapat dipilih sebagai PIC.

## Batasan

- Pencocokan dilakukan berdasarkan email. Perubahan email di salah satu sistem perlu diikuti sync ulang.
- Pengguna yang tidak ada di direktori Tracko tetap dapat memakai Meet-Go, tetapi tidak bisa menjadi assignee Tracko.
- Sync tidak menghapus tautan lama secara otomatis; admin dapat meninjau badge dan hasil sync.
