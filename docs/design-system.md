# Meet-Go Design System

Dokumen ini merangkum token dan komponen yang sudah dipakai aplikasi. Sumber tunggal token ada di `resources/css/tokens.css` dan `tailwind.config.js`.

## 1. Prinsip

- Chrome tenang: latar, border, dan teks memakai neutral; warna hanya untuk aksi utama, status, dan momen konten.
- Satu aksen: biru Meet-Go dipakai untuk aksi utama, seleksi, dan satu angka penting.
- Kontras dahulu: teks kecil minimal 4.5:1; target sentuh minimal 44px di mobile.
- Ruang mengikuti ritme 4/8px; jarak dalam grup lebih kecil daripada jarak antar-grup.
- Motion menjelaskan perubahan, bukan dekorasi. Durasi 150–250ms, satu easing.

## 2. Token

### Warna

| Peran | Light | Dark | Pemakaian |
|---|---|---|---|
| `--background` | 38 26% 97% | 30 8% 7% | Latar halaman |
| `--surface` / `--card` | 0 0% 100% | 30 7% 10% | Card, panel, form |
| `--foreground` | 30 10% 13% | 40 18% 94% | Teks utama |
| `--muted-foreground` | 30 7% 38% | 35 10% 66% | Teks sekunder |
| `--faint-foreground` | 30 6% 46% | 35 8% 58% | Meta paling tenang |
| `--primary` | 222 65% 42% | 220 80% 70% | Aksi utama, fokus |
| `--success` | 155 72% 29% | 151 50% 53% | Selesai, berhasil |
| `--warning` | 36 100% 35% | 35 73% 59% | Perhatian, tenggat dekat |
| `--destructive` | 355 65% 47% | 355 80% 71% | Hapus, gagal, terlambat |
| `--tag-person` | 219 60% 39% | 220 85% 78% | Tag orang |
| `--tag-division` | 176 55% 24% | 169 55% 68% | Tag divisi |
| `--tag-topic` | 36 75% 28% | 39 75% 70% | Tag topik |

Aturan:

- Jangan memakai gradient hue, glow, atau shadow berwarna.
- Semantik hanya untuk makna, bukan dekorasi.
- Warna tag tidak boleh dipakai sebagai warna teks biasa.

### Tipografi

| Token | Nilai | Pemakaian |
|---|---|---|
| `--font-sans` | Plus Jakarta Sans | Seluruh UI |
| `--text-display` | 2.5rem | Judul halaman besar |
| `--text-title` | 1.75rem | Judul utama |
| `--text-heading` | 1.125rem | Judul card/section |
| `--text-body` | 0.9375rem | Body |
| `--text-document` | 1rem | Isi dokumen |
| `--text-small` | 0.875rem | Label, meta penting |
| `--text-meta` | 0.75rem | Meta sekunder |
| `--leading-tight` | 1.2 | Display/judul |
| `--leading-body` | 1.7 | Isi dokumen |

Aturan:

- Hierarchy dari ukuran dan warna, bukan dari weight ekstrem.
- Sentence case; hindari uppercase dengan tracking lebar.
- Angka memakai `tabular-nums` pada statistik dan tabel.

### Spacing

Skala 4/8px tersedia sebagai `--space-1` … `--space-16`. Tailwind juga menyediakan `p-page`, `gap-section`, `p-card`, dan `p-card-lg` untuk ritme halaman.

### Radius, elevation, motion

| Token | Nilai |
|---|---|
| `--radius-sm` | 0.5rem |
| `--radius-md` | 0.625rem |
| `--radius-lg` | 0.875rem |
| `--radius-xl` | 1rem |
| `--radius-2xl` | 1.5rem |
| `--elevation-1` | shadow tipis untuk kontrol |
| `--elevation-2` | card terangkat |
| `--elevation-3` | popover |
| `--elevation-4` | modal |
| `--duration-fast` | 150ms |
| `--duration-base` | 200ms |
| `--duration-slow` | 250ms |
| `--ease-out` | cubic-bezier(0.22, 1, 0.36, 1) |

## 3. Komponen standar

| Komponen | Lokasi | Aturan |
|---|---|---|
| Button | `resources/js/components/ui/button` | Satu primary per area; secondary outline; destructive hanya untuk hapus |
| Input/Select | `resources/js/components/ui/input`, `select` | Label selalu terlihat; error inline; tinggi minimal 40px, 44px di mobile |
| Badge | `resources/js/components/ui/badge`, `StatusBadge` | Status memakai warna semantik dan teks, bukan warna saja |
| Tag/Chip | `TagChip`, `QuickNoteMentionChip` | Ikon/teks 12px; jangan jadikan satu-satunya penanda status |
| Avatar | `AvatarGroup`, `UserInfo` | Fallback inisial; foto dengan ukuran konsisten |
| Mention picker | `MeetingEditor` | Cari orang/divisi/topik; keyboard arrow + Enter; escape menutup |
| Modal/Dialog | `components/ui/dialog` | Fokus masuk, escape menutup, klik luar hanya jika aman |
| Drawer/Sheet | `components/ui/sheet` | Mobile filter dan navigasi; safe-area bawah |
| Toast | `FlashMessages`, `useToast` | Sukses setelah aksi; error dengan langkah berikutnya |
| Table/List | `ActionItems/Index`, `Meetings/Index` | Tabel tindak lanjut ≥1536px; kartu di bawahnya; header sticky bila panjang |
| Card | `components/ui/card` | Padding 20–24px; radius panel; shadow tipis |
| Empty state | `EmptyState` | Ikon, judul, satu kalimat, satu CTA |
| Skeleton | `components/ui/skeleton` | Bentuk mengikuti konten; hanya saat loading nyata |
| PageHeader | `PageHeader` | Judul + deskripsi singkat + aksi utama |

## 4. Layout

| Jenis halaman | Lebar maksimum | Alasan |
|---|---:|---|
| Workspace, editor, detail dokumen | 1800px | Editor dan panel samping butuh ruang |
| Dashboard | 1440px | Ringkasan banyak kartu |
| Daftar dokumen/catatan/tugas | 1280px | Fokus membaca daftar |
| Jelajah topik | 1152px | Konten eksploratif lebih pendek |

Gunakan `max-w-*` pada kontainer halaman, bukan pada setiap card, agar ritme antarhalaman konsisten.

## 5. Aksesibilitas

- Semua kontrol fokus terlihat (`focus-visible:ring-2`).
- Navigasi sidebar dan bottom nav memakai `aria-current="page"`.
- Target sentuh minimal 44×44px di mobile.
- Teks kecil tidak di bawah 4.5:1; copyright login sudah diperbaiki.
- Dialog memakai label, close button, dan escape.
- Tabel memiliki header; kartu mobile tetap menyertakan label field.
- Jangan mengandalkan hover atau warna saja.

## 5. Tema dan bahasa

- Tema: terang, gelap, sistem. Preferensi disimpan di profil dan diterapkan sebelum render.
- Bahasa: Indonesia dan Inggris. Semua teks baru wajib masuk `resources/js/i18n/locales/id.json` dan `en.json`; modul besar boleh memakai file namespace terpisah seperti `quickNotes.id.json`.
- Tanggal dan waktu memakai locale aktif.
- Karakter `@` pada pesan vue-i18n harus ditulis `{'@'}` agar tidak dianggap linked message.
- Label yang berasal dari server (mis. nama peran) dipetakan ulang di klien melalui `roleLabels` atau namespace status.
- Teks yang menjadi konten dokumen (header tabel template, isi template) **tidak** diterjemahkan mengikuti locale UI. Dokumen resmi memakai bahasa dokumen organisasi agar tidak berubah saat pengguna berganti bahasa. Yang diterjemahkan hanya chrome aplikasi.

## 6. Checklist komponen baru

- [ ] Memakai token warna/radius/motion.
- [ ] Tidak ada gradient, glow, atau shadow berwarna.
- [ ] Teks lewat i18n.
- [ ] Fokus keyboard terlihat.
- [ ] Target sentuh ≥44px di mobile.
- [ ] Ada state loading, kosong, error, dan sukses.
- [ ] Diuji di 390px, 768px, 1440px, tema terang dan gelap.

## 6. Prioritas tugas

| Nilai | Label ID | Label EN | Badge |
|---|---|---|---|
| `low` | Rendah | Low | Neutral |
| `medium` | Sedang | Medium | Warning |
| `urgent` | Mendesak | Urgent | Destructive |

- Default tugas baru: `medium`.
- Urutan daftar: `urgent` -> `medium` -> `low`, lalu tenggat terdekat.
- Filter prioritas tersedia di halaman Tindak lanjut.
- Prioritas ikut tampil di kartu tindak lanjut, dashboard, form tambah/sunting, dan export PDF.
- Role badge selalu menampilkan label peran; job title tampil sebagai badge terpisah bila ada dan berbeda.
- Saran mention `@` menampilkan role badge dan job title, dengan Kepala Cabang, Manager, dan SPV diurutkan lebih dulu agar mudah dikenali.
- Pencarian mention mencocokkan nama, job title, dan label peran, sehingga `@kepala`, `@manager`, `@spv`, atau `@supervisor` menemukan orang yang tepat.
- Saat mencari nama divisi (mis. `@information technology`), saran menampilkan divisi tersebut lalu anggota aktif divisi itu di bawahnya.
