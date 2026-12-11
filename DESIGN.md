---
name: Sistem Informasi Pesilat
description: "Panel administrasi absensi, anggota, dan kontribusi pesilat — AdminLTE 3.2 di atas Bootstrap 4.6, biru fungsional, merah hanya untuk merek."
colors:
  primary: "#007bff"
  primary-hover: "#0069d9"
  action: "#0069d9"
  action-hover: "#005cbf"
  success: "#28a745"
  success-strong: "#1e7e34"
  success-hover: "#19692c"
  info: "#17a2b8"
  info-strong: "#117a8b"
  warning: "#ffc107"
  danger: "#dc3545"
  danger-strong: "#bd2130"
  ink: "#212529"
  ink-muted: "#6c757d"
  muted-strong: "#5a6268"
  surface: "#ffffff"
  canvas: "#f4f6f9"
  border: "#ced4da"
  border-subtle: "#dee2e6"
  sidebar: "#343a40"
  sidebar-text: "#c2c7d0"
  brand-red: "#d3222a"
  brand-red-deep: "#a10000"
  sheet-navy: "#173f68"
  sheet-canvas: "#eef1f6"
  sheet-ink: "#16202d"
  sheet-muted: "#6b7a90"
  training-bg: "#e6f4ec"
  training-ink: "#1c7a4a"
  holiday-bg: "#f1eefb"
  holiday-ink: "#5b4aa8"
typography:
  body:
    fontFamily: "Source Sans Pro, -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Arial, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.5
  headline:
    fontSize: "2.5rem"
    fontWeight: 500
  title:
    fontSize: "1.1rem"
    fontWeight: 400
  kpi:
    fontSize: "2.2rem"
    fontWeight: 700
  label:
    fontSize: "0.75rem"
    fontWeight: 700
    letterSpacing: "0.05em"
  nav:
    fontSize: "0.875rem"
    fontWeight: 400
rounded:
  control: "4px"
  sheet-card: "18px"
  sheet-row: "14px"
  sheet-chip: "7px"
  pill: "20px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "16px"
  lg: "20px"
  sheet-gutter: "34px"
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.surface}"
    rounded: "{rounded.control}"
    padding: "4px 8px"
  button-primary-hover:
    backgroundColor: "{colors.primary-hover}"
  button-secondary:
    backgroundColor: "{colors.ink-muted}"
    textColor: "{colors.surface}"
    rounded: "{rounded.control}"
    padding: "4px 8px"
  card:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.control}"
    padding: "20px"
  input-text:
    backgroundColor: "{colors.surface}"
    textColor: "#495057"
    rounded: "{rounded.control}"
    height: "38px"
  sheet-card:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.sheet-card}"
  badge-training:
    backgroundColor: "{colors.training-bg}"
    textColor: "{colors.training-ink}"
    rounded: "{rounded.pill}"
    padding: "4px 9px"
  badge-holiday:
    backgroundColor: "{colors.holiday-bg}"
    textColor: "{colors.holiday-ink}"
    rounded: "{rounded.pill}"
    padding: "4px 9px"
---

# Design System: Sistem Informasi Pesilat

## Overview

**Creative North Star: "Buku Absensi Digital"** — dipilih dari `PRODUCT.md` dan kode incumbent; belum dikonfirmasi pemilik proses (pertanyaan kualitatif timeout dua kali).

Sistem ini bekerja sebagai buku besar, bukan sebagai dasbor pemasaran: halaman adalah lembaran dari satu buku catatan yang sama, dan setiap layar harus bisa dibaca seperti baris tabel — tanggal, unit, hadir, jumlah, bukti. Tabular, tenang, dan padat adalah postur default-nya. Admin memindai, pelatih mengisi.

Kerangka visualnya adalah **AdminLTE 3.2.0 di atas Bootstrap 4.6.1**, dipakai apa adanya: kanvas abu `#f4f6f9`, sidebar gelap `#343a40` dengan brand teks "SIP", header putih, kartu putih ber-shadow 1px. Tidak ada remap palet Bootstrap; artinya biru `#007bff` adalah warna aksi incumbent dan tidak boleh diam-diam diganti saat melakukan refinement.

Merah hanya untuk merek. `#d3222a` muncul sebagai kotak inisial di sheet ekspor, dan gradasi `#ff2121 → #a10000` dipakai satu kali di hero landing. UI admin tidak pernah memakai merah sebagai warna aksi kecuali `danger` bawaan Bootstrap untuk destruktif.

**Key Characteristics:**
- Permukaan putih di atas kanvas abu, dipisahkan shadow 1px — bukan border tebal.
- Komponen standar Bootstrap 4 dipakai literal: `btn-*`, `badge-*`, `card`, `form-control`, `table-*`.
- Dua bahasa visual resmi: panel admin (Bootstrap, 4px radius) dan sheet ekspor PNG (radius 18px, navy gradient, tipografi uppercase ber-tracking).
- Dua merah yang sudah ada: `#d3222a` (mark sheet) dan `#ff2121`/`#a10000` (hero landing). Jangan menambah yang ketiga.

## Colors

Palet fungsional: satu biru aksi, satu skala netral abu, dan aksesori status Bootstrap.

### Primary
- **Aksi Biru** (#007bff): semua tombol submit, tautan, fokus form, dan tombol primary di toolbar. Hover turun ke `#0069d9`.
- **Biru SMI lama** (#0d6efd, `bg-primary` pada landing): hanya di halaman publik; jangan bawa ke dalam panel.

### Neutral
- **Kanvas** (#f4f6f9): latar `.content-wrapper`. Semua konten mengapung di atasnya.
- **Permukaan** (#ffffff): kartu, tabel, sidebar terang, dan semua bidang input.
- **Tinta** (#212529): teks isi dan heading.
- **Tinta Redup** (#6c757d, `text-muted` / `btn-secondary`): metadata, keterangan, tombol netral — tombol yang paling sering dipakai di toolbar filter.
- **Batas Input** (#ced4da): border `form-control` dan pemisah tabel 1px `#dee2e6` pihak Bootstrap.
- **Sidebar** (#343a40): `sidebar-dark-primary`, teks `#c2c7d0`, item aktif menebal dengan latar lebih gelap.

### Status (bawaan Bootstrap, tidak dimodifikasi)
- **Hadir/Sukses** (#28a745) · **Info** (#17a2b8) · **Peringatan** (#ffc107, teks selalu gelap) · **Bahaya** (#dc3545).
- Badge status di sheet ekspor memakai pasangan tint sendiri: latihan `#e6f4ec`/`#1c7a4a`, libur `#f1eefb`/`#5b4aa8`.

### Action & status AA-safe (wajib untuk teks di atasnya)
Default Bootstrap 4 gagal WCAG AA untuk teks 14–16px: `#007bff` 3.98:1, `#28a745` 3.13:1, `#17a2b8` 3.04:1, `#6c757d` di kanvas `#f4f6f9` 4.33:1. Untuk tombol dan KPI dipakai shade yang lolos:
- **Aksi** `#0069d9` (5.22:1), hover `#005cbf` (6.40:1).
- **Sukses** `#1e7e34` (5.14:1), hover `#19692c` (6.78:1).
- **Info** `#117a8b` (5.02:1) · **Bahaya kuat** `#bd2130` (6.13:1) · **Redup kuat** `#5a6268` (5.74:1 di kanvas).

### Named Rules
**The One Blue Rule.** Warna aksi hanya satu: `#007bff`. Kalau sebuah elemen butuh perhatian lebih, naikkan bobot, ukuran, atau posisi — bukan warna baru.

**The Brand Red Is A Seal Rule.** Merah merek menandai identitas (logo, mark sheet, hero publik) dan tidak pernah menandai aksi, status, atau navigasi di panel admin.

## Typography

**Body/Display Font:** satu keluarga untuk seluruh aplikasi — `Source Sans Pro` (Google Fonts, 300/400/400i/700) dengan fallback `-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Arial, sans-serif`. Dimuat sekali dari `partials/typography.blade.php`, yang juga menetapkan skala ukuran; partial itu disertakan paling akhir di `partials/style.blade.php` dan sebelum `</head>` pada halaman publik agar mengalahkan default AdminLTE (Bootstrap 4) maupun Bootstrap 5.

**Skala tunggal** (root 16px). Setiap `font-size` di aplikasi harus salah satu dari nilai ini:

| Token | rem | px | Dipakai untuk |
|---|---|---|---|
| `--type-micro` | 0.75 | 12 | label bantuan, metadata tabel |
| `--type-small` | 0.875 | 14 | teks sekunder, label form, nav, badge |
| `--type-body` | 1 | 16 | isi, tabel, form, tombol |
| `--type-title` | 1.1 | 17.6 | judul kartu |
| `--type-h5` | 1.25 | 20 | sub-judul |
| `--type-h4` | 1.5 | 24 | heading blok |
| `--type-h3` | 1.75 | 28 | heading seksi |
| `--type-h2` | 2 | 32 | — |
| `--type-h1` | 2.5 | 40 | judul halaman (`.content-header h1`) |
| `--type-kpi` | 2.2 | 35.2 | angka KPI |

Bobot: heading 500 (h6 600), `.card-title` 400, teks isi 400, penekanan 700. Tidak ada heading yang memakai ukuran kustom atau `style="font-size:…"` kecuali pada permukaan dokumen.

**Pengecualian yang disengaja** (bukan drift):
- `partials` email (`resources/views/mail/*`) memakai `Helvetica, Arial` — klien email tidak memuat webfont.
- PDF anggota (`member/pdf/export`) memakai `DejaVu Sans` — font yang tertanam di dompdf.
- `<code>`/`<pre>` (payload notifikasi) tetap monospace karena itu representasi kode, bukan teks UI.
- Sheet ekspor PNG memakai skala dokumennya sendiri (10.5–15px) dengan keluarga font yang sama.

Karakter tipografinya tipis dan administratif: tidak ada display font, tidak ada tracking negatif di panel. Sheet ekspor menambahkan satu gerakan khas — label kecil uppercase ber-tracking lebar (1.1–2.2px) di atas nilai besar — yang memberi rasa dokumen, bukan aplikasi.

### Hierarchy
- **Headline** (2.5rem, `h1` di `.content-header`): hanya judul halaman, satu per layar.
- **Title** (1.1rem, weight 400, `.card-title`): judul card; sengaja ringan supaya isi tabel tetap menang.
- **KPI** (2.2rem, weight 700, `.small-box h3`): angka statistik dashboard.
- **Body** (1rem / 1.5): isi tabel, form, paragraf.
- **Label** (0.75rem, weight 700, uppercase di sheet): label kolom dan status; di panel admin gunakan `<label>` Bootstrap biasa tanpa uppercase.
- **Nav** (0.875rem, weight 400): label menu sidebar dan tautan chrome — lebih rapat dari body agar 14 tautan muat dalam 250px tanpa terpotong.

### Named Rules
**The Numbers Are The Interface Rule.** Angka (jumlah hadir, nominal kontribusi, tanggal) memakai weight 700 dan ukuran minimal 1.5× teks sekitarnya; labelnya turun ke abu `#6c757d`.

## Layout

Kanvas penuh dengan sidebar tetap 250px (kolaps ke 4.6rem saat `sidebar-collapse`, kelas yang sudah dipasang di `<body>`), header 3.5rem, lalu `.content-wrapper` dengan padding `0 0.5rem` dan `.content-header` padding `15px 0.5rem`. Konten memakai `.container-fluid` — bukan container terpusat — sehingga tabel lebar mendapat seluruh lebar layar.

Grid Bootstrap 12 kolom. Pola yang berulang: filter bar `d-flex flex-wrap justify-content-between` di atas, lalu kartu tabel selebar penuh, lalu pagination di kanan bawah. Dashboard memakai `col-lg-3 col-6` untuk empat KPI. Tabel selalu dibungkus `.table-responsive`; halaman dengan banyak kolom memakai `table-sm`.

Kerapatan: `mb-3` (16px) adalah jarak antar-blok default (176 pemakaian), `mb-1`/`mb-0` untuk merapatkan label ke input, `.card` margin-bottom `1rem`. Breakpoint Bootstrap 4: 576/768/992/1200px; perilaku khusus hanya di `992px` (chart-container) dan `991px` (kartu `h-100` dilepas).

### Named Rules
**The Full-Width Table Rule.** Tabel data tidak pernah dipusatkan dalam container sempit; ia mengisi lebar `.container-fluid` dan menggulung sendiri di dalam `.table-responsive`.

## Elevation & Depth

Postur bertingkat-tipis: semua konten adalah kertas putih di atas meja abu, dengan satu bayangan struktural yang sama untuk semua kartu. Tidak ada glassmorphism, tidak ada bayangan berwarna.

**Shadow Vocabulary**
- `0 0 1px rgba(0,0,0,0.125), 0 1px 3px rgba(0,0,0,0.2)` — kartu, small-box, elemen permukaan standar.
- `0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24)` — item sidebar aktif.
- `0 10px 30px rgba(20,35,60,0.12)` — hanya `.act-card` pada sheet ekspor PNG.
- `elevation-3/4` (AdminLTE) dipakai pada sidebar; jangan menaikkan elevasi kartu biasa.

### Named Rules
**The One Shadow Rule.** Permukaan memakai satu bayangan 1px. Kalau sebuah elemen butuh terlihat "lebih penting", ubah posisi atau ukuran — bukan menambah bayangan kedua.

## Shapes

Sudut nyaris kotak di panel: `border-radius` 4px (`0.25rem`) untuk tombol, kartu, badge, dan input — satu nilai untuk semuanya. Pemisah memakai border 1px, bukan radius. Ikon Font Awesome / Ionicons berbentuk glyph, tanpa kotak pembungkus.

Sheet ekspor adalah satu-satunya permukaan dengan bahasa bentuk berbeda: kartu 18px, baris 14px, chip 7px, badge pill 20px, dan satu lingkaran dekoratif `rgba(255,255,255,0.06)` di sudut header. Perlakukan sheet sebagai dokumen cetak: jangan membawa radius besar itu ke panel admin.

## Components

**Tombol.** Bahasa bootstrap literal, dominan `btn-sm`: padding 4px 8px, font 0.875rem, radius 4px, tanpa border tambahan. Urutan frekuensi pemakaian: `btn-secondary` (aksi netral/filter) → `btn-primary` (aksi utama) → `btn-success` (approve/simpan status) → `btn-danger` (hapus, selalu disertai konfirmasi Sweetalert2) → `btn-warning` → `btn-info`. Varian `btn-outline-*` hanya untuk aksi sekunder di sebelah aksi utama (contoh: "Reset" di samping "Terapkan"). Hover = warna 10% lebih gelap, focus = ring 3px `rgba(0,123,255,0.25)`, disabled = opacity 0.65.

**Kartu.** Putih, radius 4px, shadow 1px, `margin-bottom: 1rem`. Anatomi tetap: `.card-header` (judul kiri `card-title`, aksi kanan `float-sm-right`), `.card-body` padding 20px, opsional `.card-footer` abu. Tabel di dalam kartu biasanya menempel tepi (`p-0` pada body) agar garis tabel menyentuh border kartu.

**Input & Form.** `form-control` tinggi 38px, radius 4px, border `#ced4da`, fokus border biru + ring. Layout dua kolom lewat `.form-group` + `.row`; label di atas field, `mb-1`. Error = `is-invalid` + `.invalid-feedback`. Select memakai Select2 bertema Bootstrap 4 (tinggi dipaksa `calc(2.25rem + 2px)`), tanggal memakai input native `type="date"` atau Tempusdominus, multi-pilih memakai iCheck.

**Tabel.** `table table-hover` (42) dan `table-sm` (34) paling sering; `table-striped` untuk data panjang. Header ringan, baris hover abu, tanpa zebra tebal. Kolom aksi di kanan berisi tombol ikon kecil. Selalu di dalam `.table-responsive`.

**Badge.** `badge-success` / `badge-danger` / `badge-warning` / `badge-info` / `badge-secondary`, font 75% weight 700, radius 4px, padding `0.25em 0.4em`. Dipakai untuk status baris (aktif/nonaktif, hadir/libur, approved/pending).

**Navigasi.** Navbar putih `navbar-light` dengan tombol hamburger `data-widget="pushmenu"`; sidebar gelap `#343a40`, item aktif diberi shadow inset dan teks putih, submenu `nav-treeview` indentasi 4px. Breadcrumb di kanan header: satu item `active` untuk halaman tunggal, maksimal tiga level.

**Signature — Sheet Aktivitas Unit (`.act-sheet`).** Dokumen 1000px yang dirender ke PNG: kanvas `#eef1f6`, kartu putih radius 18px, header gradient navy `#0e2a47 → #173f68 → #1f5c96` dengan mark merah `#d3222a` 46px radius 12px, deretan statistik di atas `#f6f8fc`, baris bertanggal 150px di kiri (dow uppercase 11px ber-tracking, angka tanggal 26px), isi di tengah, foto 268px di kanan berlatar `#0f1a26`, badge pil status, chip 11px. Semua aturan di-scope `.act-sheet` — jangan menulis selector global di dalamnya.

## Do's and Don'ts

### Do:
- **Do** pakai `#007bff` untuk aksi utama dan `#6c757d`/`btn-secondary` untuk aksi netral — rasio pemakaian incumbent 47 banding 34.
- **Do** bungkus setiap tabel dengan `.table-responsive` dan pakai `table-sm` bila kolom lebih dari tujuh.
- **Do** pertahankan satu bayangan kartu `0 0 1px rgba(0,0,0,0.125), 0 1px 3px rgba(0,0,0,0.2)`.
- **Do** letakkan angka penting pada weight 700 dengan ukuran minimal 1.5× teks sekitarnya (KPI 2.2rem, sheet stat 22px).
- **Do** isi copy UI dalam bahasa Indonesia; kata baku incumbent: unit, pelatih, pesilat, tingkatan, kontribusi, libur latihan.
- **Do** pakai `btn-sm` pada toolbar tabel dan kartu — 93 dari 149 tombol sudah begitu.

### Don't:
- **Don't** memakai kelas Bootstrap 5 di halaman ini — `form-label` (96×), `g-*` (10×), `gap-*` (8×), `d-grid`, `fw-bold`, `rounded-pill` tidak berefek di Bootstrap 4.6; efeknya mati tanpa error.
- **Don't** menulis `font-family: 'Montserrat'` pada elemen baru sebelum font itu benar-benar di-load — hasilnya teks jatuh ke sans-serif sistem tanpa ketahuan.
- **Don't** memakai merah merek (`#d3222a`, `#ff2121`, `#a10000`) sebagai warna tombol, badge status, atau link di panel admin.
- **Don't** menambah warna aksi kedua (ungu, teal, oranye) — status sudah punya `success/info/warning/danger`.
- **Don't** membawa radius 18px atau gradient navy ke panel admin; bahasa itu milik sheet ekspor.
- **Don't** memakai `container` (terpusat) untuk halaman data; incumbent selalu `.container-fluid`.
- **Don't** meng-hardcode `#0d6efd` atau varian BS5 lain — palet incumbent Bootstrap 4 memakai `#007bff`.