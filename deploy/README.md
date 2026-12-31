# Meet-Go Production

## Server

| Item | Nilai |
|---|---|
| Domain | https://meet-go.dsicorp.id |
| IP | 103.94.238.72 (MahaputraCloud) |
| OS | Ubuntu 22.04.5 LTS |
| App path | `/var/www/meet-go` |
| Owner | `h414dm1nd51:www-data` |
| PHP | 8.4 FPM (`/run/php/php8.4-fpm.sock`) |
| Web server | nginx 1.18 |
| Database | PostgreSQL 16 di `127.0.0.1:5433`, database `meetgo`, user `meetgo` |
| TLS | Let's Encrypt via certbot, auto-renew |
| Services | `meet-go-queue`, `meet-go-scheduler`, `meet-go-collab` |

File konfigurasi:

- nginx: `/etc/nginx/sites-available/meet-go.dsicorp.id`
- systemd: `/etc/systemd/system/meet-go-*.service`
- `.env`: `/var/www/meet-go/.env` (tidak masuk git, jangan pernah di-commit)

## Deploy Pertama

Sudah dilakukan pada 9 Desember 2026 dengan commit `8c3f567`
(sama dengan yang berjalan di VPS Sumopod).

Urutan yang dipakai:

```bash
sudo mkdir -p /var/www/meet-go
sudo chown h414dm1nd51:www-data /var/www/meet-go
git clone git@github.com:itstaffsistprogrammingdsi-afk/mom-dev.git /var/www/meet-go
cd /var/www/meet-go
git checkout -B production 8c3f567

# .env production (APP_KEY baru, DB_PORT=5433)
composer install --no-dev --optimize-autoloader
sudo -u postgres psql -p 5433 -d meetgo -c 'CREATE EXTENSION IF NOT EXISTS pg_trgm;'
php artisan migrate --force
php artisan db:seed --class=SuperAdminSeeder --force
php artisan storage:link

npm ci
npm run build
npm --prefix collab ci

# nginx + certbot
sudo cp deploy/nginx/meet-go.dsicorp.id.conf /etc/nginx/sites-available/
sudo ln -s /etc/nginx/sites-available/meet-go.dsicorp.id /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d meet-go.dsicorp.id --redirect --agree-tos --no-eff-email

# services
sudo cp deploy/systemd/meet-go-*.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now meet-go-queue meet-go-scheduler meet-go-collab

php artisan optimize
php artisan mom:rebuild-meeting-access
```

## Backup Database Sebelum Migrasi

Wajib dilakukan sebelum `php artisan migrate --force` di production. Jangan
jalankan migrasi tanpa backup yang sudah diverifikasi.

Siapkan direktori backup (sekali saja):

```bash
sudo install -d -m 700 -o h414dm1nd51 -g www-data /var/backups/meet-go
```

Buat backup sebagai user deploy. Biarkan `pg_dump` meminta password atau pakai
`~/.pgpass`; jangan menulis password di perintah atau repo:

```bash
BACKUP_DIR=/var/backups/meet-go
BACKUP_FILE="$BACKUP_DIR/meetgo-$(date +%Y%m%d-%H%M%S).dump"

pg_dump -h 127.0.0.1 -p 5433 -U meetgo -d meetgo -Fc -f "$BACKUP_FILE"
pg_restore --list "$BACKUP_FILE" > /dev/null
ls -lh "$BACKUP_FILE"
```

`pg_restore --list` harus selesai tanpa error dan ukuran file harus wajar
sebelum migrasi dijalankan.

Uji restore ke database sementara, lalu hapus database uji tersebut:

```bash
RESTORE_DB=meetgo_restore_check
createdb -h 127.0.0.1 -p 5433 -U meetgo "$RESTORE_DB"
pg_restore -h 127.0.0.1 -p 5433 -U meetgo -d "$RESTORE_DB" --no-owner "$BACKUP_FILE"
psql -h 127.0.0.1 -p 5433 -U meetgo -d "$RESTORE_DB" -c '\dt'
dropdb -h 127.0.0.1 -p 5433 -U meetgo "$RESTORE_DB"
```

Jika user `meetgo` tidak punya izin membuat database, jalankan langkah uji
restore dengan `sudo -u postgres`. Simpan backup minimal 30 hari atau sesuai
kebijakan retensi, dan salin ke lokasi terpisah. Backup database tidak mencakup
file upload di `storage/app`; cadangkan direktori itu terpisah bila diperlukan.

## Update Rilis

```bash
cd /var/www/meet-go
git fetch origin
git reset --hard <commit-yang-mau-dideploy>

# Wajib sebelum migrasi: backup database (lihat bagian Backup Database Sebelum Migrasi)
BACKUP_DIR=/var/backups/meet-go
BACKUP_FILE="$BACKUP_DIR/meetgo-$(date +%Y%m%d-%H%M%S).dump"
pg_dump -h 127.0.0.1 -p 5433 -U meetgo -d meetgo -Fc -f "$BACKUP_FILE"
pg_restore --list "$BACKUP_FILE" > /dev/null
ls -lh "$BACKUP_FILE"

composer install --no-dev --no-interaction --optimize-autoloader
php artisan migrate --force

npm ci
npm run build
npm --prefix collab ci

php artisan optimize:clear
php artisan optimize
php artisan mom:rebuild-meeting-access

sudo systemctl restart meet-go-queue meet-go-scheduler meet-go-collab
sudo systemctl reload php8.4-fpm
```

Setelah update, cek:

```bash
curl -sS https://meet-go.dsicorp.id/health
sudo systemctl status meet-go-queue meet-go-scheduler meet-go-collab
tail -n 50 storage/logs/laravel-$(date +%F).log
```

Rollback aplikasi: `git reset --hard <commit-sebelumnya>`, ulangi langkah build,
lalu jalankan `php artisan migrate:rollback --step=1` hanya jika migrasi baru
memang perlu dibatalkan.

## Catatan Konfigurasi

## Peran Kustom dan Hak Akses

Migrasi RBAC membuat tabel `roles` dan menambahkan nullable `users.role_id`.
Kolom legacy `users.role` tetap dipertahankan sebagai dasar scope organisasi.

Super Admin dapat membuka **Admin > Peran & Akses**, membuat peran kustom,
memilih peran dasar selain Super Admin, lalu mengatur matriks hak akses.
Peran tersebut dapat dipilih saat membuat atau menyunting pengguna. Hak
`meetings.view` dan `notifications.receive` selalu aktif.

Jangan membuat peran kustom dengan base role Super Admin. Sistem menolak
pilihan tersebut; role Super Admin hanya dapat dikelola sebagai role sistem.

- `APP_KEY` tidak boleh diganti setelah ada data terenkripsi (2FA user).
- Database memakai cluster PostgreSQL 16 di port **5433**, bukan 5432.
- Ekstensi `pg_trgm` sudah aktif. `pgvector` belum terpasang; migrasi
  `document_embeddings` otomatis dilewati dan tidak mengganggu aplikasi.
- `MAIL_MAILER=smtp` (Gmail `smtp.gmail.com:587`) sudah aktif dan diuji kirim.
  App password ada di `.env`; jika Gmail mencabut app password, email berhenti.
- `AI_DRIVER=openai` sudah aktif dan diuji. Endpoint memakai 9router di
  `https://9router.103-42-244-197.sslip.io/v1` (VPS Sumopod). Jika VPS Sumopod
  dimatikan, pindahkan 9router ke server production atau ganti `AI_BASE_URL`.
- Tracko aktif ke `https://tracko.dsicorp.id/api` (production). Di server Tracko,
  provider `mom` ditambahkan di `/var/www/trackodev/backend/config/mcp.php` dan
  MCP client `MoM Integration` mengizinkan IP `103.94.238.72`. Jangan hapus
  perubahan itu saat update Tracko.
- Google OAuth: client ID/secret dan redirect sudah diisi
  `https://meet-go.dsicorp.id/auth/google/callback`. Google Console masih
  menolak (`redirect_uri_mismatch`); tambahkan URI tersebut di OAuth client
  `336005001812-...` lalu tunggu beberapa menit.
- Scheduler berjalan lewat service `meet-go-scheduler` (`schedule:work`).
- Collab Hocuspocus hanya listen di `127.0.0.1:1234` dan diproksikan nginx
  pada `wss://meet-go.dsicorp.id/collab`.

## Super Admin

Akun pertama dibuat lewat `SuperAdminSeeder`:

- Email: `superadmin@gmail.com` (disamakan dengan Super Admin Tracko)
- Password awal ada di `.env` (`SUPER_ADMIN_PASSWORD`) dan di server.
- Segera ganti password setelah login pertama melalui **Settings > Password**.
