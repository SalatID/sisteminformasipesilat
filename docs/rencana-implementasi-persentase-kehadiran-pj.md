# Rencana Implementasi: Laporan Persentase Kehadiran PJ per Unit (Bulanan)

> Rev 1 (21 Des 2026): tambah kolom **Total Kehadiran PJ di Unit Lain** + bagian
> "Kehadiran PJ di Unit Lain" di modal detail (K17–K19, §15.4).
> Rev 2 (21 Des 2026): tabel diubah ke **format pivot bulanan** — baris per unit, kolom per
> bulan (`Di Unit` / `Di Luar Unit`), sel `hadir/total (libur N kali)`, kolom ujung kanan
> `Total di Unit` & `Total di Luar Unit` dengan kartu persentase, plus **Export ke MD**
> (K20–K23, §15.5). Mockup: `mockup-pivot-pj-v3.html` (scratch) disetujui pemilik proses.
> Rev 3 (21 Des 2026): penanda libur jadi **card kecil** dan kolom `Total di Unit` /
> `Total di Luar Unit` bisa **di-sort** (query `sort=total_unit|total_luar` &
> `direction=asc|desc`, ikut ke Export MD) — K24–K25, §15.6.
> Status: **rencana** (belum diimplementasikan).
> Disusun 21 Desember 2026 berdasarkan analisis `file:line` dan data live DB dev
> di sesi yang sama, lalu keputusan pemilik proses K1–K5.
> Dokumen terkait: `docs/rencana-implementasi-libur-rentang-tanggal.md` (pola input libur
> yang mengisi status non-training), `docs/rencana-implementasi-varian-tingkatan-sabuk.md`.
> Evidence: `docs/evidence/persentase-kehadiran-pj/` (dibuat saat pelaksanaan).

## 1. Ringkasan

Saat ini belum ada laporan yang menjawab "seberapa sering PJ menghadiri latihan di unit
yang ia pimpin". Laporan yang ada:

- **Persentase Kehadiran** (`AttendanceController::attendancePercentageReport()`) menghitung
  kehadiran **pelatih** per bulan, dengan denominator total sesi semua unit (kecuali
  Kalideres) — bukan per unit.
- **Rekap Kehadiran Unit** (`AttendanceController::unitAttendanceReport()`) menampilkan
  tanggal per pekan per unit, tanpa ringkasan PJ.

**Sekarang**

```
tb_unit.pj_id ──► coachs   (relasi sudah ada, Unit::pj())
attendances (unit_id, attendance_date, attendance_status)
attendance_details (attendance_id, coach_id)
   │
   └─ belum ada halaman yang menjumlahkan:
        total latihan unit / bulan  vs  sesi yang dihadiri PJ-nya
```

**Diinginkan**

```
Manajemen Absensi → Persentase Kehadiran PJ

filter: Periode Awal [2026-11]  Periode Akhir [2026-11]  [Cari] [Reset]

| # | Nama Unit            | Nama PJ      | Bulan    | Total Latihan | Total Kehadiran PJ | Persentase Kehadiran PJ |
|---|----------------------|--------------|----------|---------------|--------------------|-------------------------|
| 1 | KALIDERES            | Agam Ikhwan  | Nov 2026 | 3 (+0 libur)  | 2                  | 67%   ← klik = modal   |
| 2 | SDN Pegadungan 01    | Zaenal Arifin| Nov 2026 | 1             | 0                  | 0%    ← klik = modal   |
| 3 | SMP/SMA/SMK Ceng. 2  | M. Ahyar Ilyas| Nov 2026| 0             | 0                  | -                       |

klik angka / badge → modal:
  Unit, PJ, Bulan, ringkasan "2 dari 3 latihan (67%), 0 hari libur"
  tabel per sesi tanggal: Tanggal | Status | PJ Hadir | Pelatih hadir | Detail
```

Laporan murni **baca (read-only)** — tidak ada skema/tabel baru, tidak ada perubahan data,
tidak ada efek ke laporan/dashboard lain.

## 2. Keputusan pemilik proses

| # | Keputusan | Status | Tanggal |
|---|---|---|---|
| K1 | Bentuk tabel: **rentang bulan** (`start_period`/`end_period`) seperti menu Persentase Kehadiran; baris = unit × bulan dengan kolom Bulan eksplisit. | disetujui | 21 Des 2026 |
| K2 | Detail dibuka dalam **modal** di halaman yang sama (AJAX ke endpoint detail). | disetujui | 21 Des 2026 |
| K3 | Denominator "Total Latihan" = sesi berstatus `training`; **libur ditampilkan/diberitahukan** (badge "N hari libur" di sel dan baris libur di modal) tapi tidak dihitung. | disetujui | 21 Des 2026 |
| K4 | Semua unit dari `GetUnitList()` ditampilkan, **termasuk unit nonaktif** (diberi badge "Nonaktif"). | disetujui | 21 Des 2026 |
| K5 | Hak akses sementara: **admin (super-admin) saja**; role lain menyusul diatur pemilik proses lewat menu Role/Permission. | disetujui | 21 Des 2026 |
| K6 | Permission baru `report-pj-attendance_list` (guard `web`), dibuat lewat migrasi idempotent dan diberikan ke role `super-admin`. Role lain bisa diberi belakangan lewat UI. | usulan (default) — menu butuh nama permission agar bisa dicabut terpisah; scoping `GetUnitList()` sudah siap saat role `pj-unit` diberi izin | 21 Des 2026 |
| K7 | Default periode = bulan berjalan (`start_period = end_period = YYYY-MM` sekarang). Rentang maksimum **24 bulan** per tampilan. | usulan (default) — tabel 19 unit × N bulan; mencegah salah ketik tahun | 21 Des 2026 |
| K8 | Input periode divalidasi format `YYYY-MM` dan `start <= end`; tidak valid → redirect dengan pesan error (tidak `Carbon::parse()` mentah yang melempar exception 500). | usulan (default) — pola dashboard (`AdminCotroller::dashboard()`), bukan pola persentase lama | 21 Des 2026 |
| K9 | Nama unit ditampilkan `trim()` (DB dev punya `"SD KARAWACI 08 "` dengan spasi ekor). | usulan (default) — kosmetik, tidak mengubah DB | 21 Des 2026 |
| K10 | Persentase dibulatkan 0 desimal (`number_format(..., 0)`), badge [success] ; `total_latihan = 0` → `-`. Denominator 0 tidak pernah menghasilkan 0%. | usulan (default) — sama dengan badge menu Persentase Kehadiran (`attendance-percentage.blade.php:128`) | 21 Des 2026 |
| K11 | Tombol **Export ke Gambar** (html2canvas) ikut disertakan, menyalin pola `attendance-percentage.blade.php:151-216`. | usulan (default) — konsistensi menu, biaya rendah | 21 Des 2026 |
| K12 | Unit dengan 0 baris absensi pada bulan itu tetap muncul sebagai baris (periode terpilih), dengan Total Latihan 0, PJ `-`, persentase `-`. | usulan (default) — grid unit × bulan lengkap, tidak menyembunyikan unit yang belum input | 21 Des 2026 |
| K17 | Tambah kolom **Total Kehadiran PJ di Unit Lain** = jumlah sesi latihan di unit selain unit baris ini yang dihadiri PJ tersebut pada bulan yang sama. Persentase tetap `hadir di unit ini / total latihan unit` (tidak berubah). | disetujui | 21 Des 2026 |
| K18 | Footer kolom baru = jumlah nilai per baris (PJ yang memegang beberapa unit dihitung pada tiap unitnya), diberi tooltip penjelas. | usulan (default) — konsisten dengan arti kolom; angka unik per PJ tidak punya satu baris tempat menaruhnya | 21 Des 2026 |
| K19 | Modal detail menambah bagian "Kehadiran PJ di Unit Lain" (tanggal, unit, pelatih hadir, link detail). Kehadiran di luar unit dihitung terhadap unit yang boleh dilihat user (`GetUnitList()`), sehingga angka sel tabel dan jumlah baris di modal selalu sama. | usulan (default) — mencegah angka sel ≠ isi modal untuk role yang scope-nya terbatas | 21 Des 2026 |
| K20 | Tabel ringkasan diubah ke **pivot bulanan** (disetujui lewat mockup v3): baris = unit (No, Nama Unit + PJ kecil di bawahnya, badge Nonaktif), kolom = bulan dalam rentang dengan 2 sub-kolom `Di Unit` dan `Di Luar Unit`; sel `hadir/total latihan` dan `(libur N kali)` bila ada libur, `–` bila belum ada latihan. | disetujui | 21 Des 2026 |
| K21 | Ujung kanan hanya dua kolom total: **Total di Unit** (kartu `% kehadiran` = di unit / total latihan) dan **Total di Luar Unit** (kartu `% porsi luar` = di luar / seluruh kehadiran PJ). Kolom `Total` gabungan dihapus atas permintaan pemilik proses. | disetujui | 21 Des 2026 |
| K22 | Sel `Di Luar Unit` memakai pembagi total latihan unit baris itu (sama dengan mockup, mis. `5/2`); baris Total bawah tabel dipertahankan. | disetujui (mengikuti mockup v3) | 21 Des 2026 |
| K23 | Tambah **Export ke MD** — route `report/pj-attendance-percentage/export-md` mengembalikan file `.md` (attachment) berisi tabel pivot + baris total + keterangan; parameter periode sama dengan halaman. | disetujui | 21 Des 2026 |
| K24 | Penanda libur di sel bulan dibuat sebagai **card kecil** (`.pj-liburcard`: latar cream, border, teks `libur N kali`) menggantikan teks polos `(libur N kali)`. Export MD tetap memakai teks polos. | disetujui | 21 Des 2026 |
| K25 | Kolom **Total di Unit** dan **Total di Luar Unit** dapat di-sort: header menjadi tautan dengan ikon (`fa-sort` / `fa-sort-up` / `fa-sort-down`), query `sort=total_unit` atau `total_luar` + `direction=asc` atau `desc` (klik pertama desc, klik berikutnya membalik), tie-break nama unit; default tetap urut nama unit; sort ikut ke Export MD. Sort memakai angka total (bukan persentase). | disetujui | 21 Des 2026 |

K6–K12 dan K18–K19 perlu konfirmasi bila pemilik proses ingin aturan lain; semuanya bisa
diubah tanpa mengubah data.

**Definisi "di unit lain" (K17):** untuk baris (unit U, PJ P, bulan M), dihitung sesi
`training` di **semua unit selain U** (dalam scope user) yang punya `attendance_details`
dengan `coach_id = P`. Untuk PJ yang memegang beberapa unit, kehadirannya di unit lain
yang juga ia pimpin ikut terhitung sebagai "di unit lain" pada baris U.

## 3. Ruang lingkup

### Termasuk

1. Route baru `GET report/pj-attendance-percentage` (`report.pj.attendance.percentage.index`)
   dan `GET report/pj-attendance-percentage/detail` (`report.pj.attendance.percentage.detail`).
2. Controller baru `App\Http\Controllers\PjAttendanceReportController` dengan `index()` dan
   `detail()` + helper agregasi.
3. View `resources/views/pages/admin/attendance/report/pj-attendance-percentage.blade.php`
   (tabel ringkasan + filter + modal) dan partial
   `resources/views/pages/admin/attendance/report/partials/pj-attendance-detail.blade.php`.
4. Menu "Persentase Kehadiran PJ" di bawah **Manajemen Absensi** (`Controller::list_menu()`).
5. Migrasi idempotent permission `report-pj-attendance_list` + grant ke role `super-admin`.
6. Test feature: perhitungan, baris libur, total 0 → `-`, otorisasi 403, scoping `pj-unit`.
7. Bagian §15 (hasil pelaksanaan) dan evidence di `docs/evidence/persentase-kehadiran-pj/`.

### Tidak termasuk

1. Filter `ts_id` / tingkatan sabuk — tidak relevan untuk laporan per unit.
2. Export Excel/PDF — belum diminta; Export PNG mengikuti menu yang sudah ada.
3. Mengubah `attendancePercentageReport()` / `unitAttendanceReport()` / dashboard — laporan
   baru baca data yang sama, tidak ada yang disentuh.
4. Penjadwalan laporan / notifikasi rekap PJ — di luar lingkup.
5. Memberi izin ke role selain super-admin (K5; dilakukan pemilik proses lewat UI).
6. Perubahan skema tabel `units`, `attendances`, `attendance_details`, `coachs`.
7. Halaman detail terpisah yang berdiri sendiri (K2 = modal; endpoint detail tetap
   mengembalikan fragment HTML yang bisa dibuka langsung bila perlu).

## 4. Temuan verifikasi (21 Des 2026, DB dev `sip`)

| Temuan | Angka / Lokasi |
|---|---|
| Unit | **19** (18 aktif, 1 nonaktif: `SDN Pegadungan 08 Petang`), **0** tanpa `pj_id` |
| PJ memegang >1 unit | **3**: M. Arief P (4), Apriyanto (3), Eko Purwanto (2) → laporan per unit, bukan per PJ |
| Relasi PJ | `units.pj_id` → `coachs.id` (`Unit.php:16`, `Unit.php:107-110`) |
| Sumber numerator | `attendance_details.coach_id` = `units.pj_id`, `deleted_at IS NULL` (`AttendanceDetail.php:14-20`) |
| Definisi total latihan yang sudah dipakai | dashboard `topUnitsMostTraining` (`AdminCotroller.php:191`) & `monthly_sessions` (`AttendanceController.php:1338-1343`): `COUNT(*) attendances` status `training` |
| Contoh 2026-11 | 19 unit, **26** latihan, PJ hadir **12** sesi (46%), libur **1** baris |
| Contoh PJ 0 hadir | 2026-11 `SDN Pegadungan 01 Pagi` 0/1; 2026-10 `KALIDERES` 0/4 |
| Bulan berjalan 2026-12 | 4 baris absensi, **0** `training` → laporan bulan berjalan tampil 0/- (kelengkapan input, bukan bug) |
| Duplikat `(attendance_id, coach_id)` | **0** |
| Nama unit dengan spasi ekor | `"SD KARAWACI 08 "` |
| Scoping role | `Controller::GetUnitList()` (`Controller.php:18-27`): role `pj-unit` dibatasi unit dengan `pj_id = user.coach_id` |
| Permission menu saat ini | `report-attendance-percentage_list` → hanya role `super-admin`; `report-attendance-unit_list` → 5 role |
| Detail satu sesi (reuse) | route `attendance.coach.show` (`AttendanceController.php:82-89`, `details.blade.php:63-92`), id dienkripsi `Crypt::encryptString` |
| Working tree saat analisis | `AttendanceController.php` & `attendance-percentage.blade.php` punya perubahan belum di-commit (sorting Total) dari sesi lain → **tidak disentuh**; controller baru terpisah |

## 5. Skema database

Tidak ada perubahan skema tabel data.

### 5.1 Permission baru (baris data, bukan tabel)

```sql
permissions: name = 'report-pj-attendance_list', guard_name = 'web'
role_has_permissions: role 'super-admin' ── permission di atas
```

Dibuat migrasi `database/migrations/2026_12_21_000001_add_report_pj_attendance_permission.php`
secara idempotent (`exists()` dicek sebelum insert; `Schema::hasTable` dijaga), dengan `down()`
yang melepas grant lalu menghapus permission hanya bila permission itu ada. Setelah migrasi:
`php artisan permission:cache-reset`.

## 6. Struktur file

### 6.1 File baru

| File | Isi |
|---|---|
| `app/Http/Controllers/PjAttendanceReportController.php` | `index()`, `detail()`, private `periodsInRange()`, `aggregateRows()`, `detailRows()` |
| `resources/views/pages/admin/attendance/report/pj-attendance-percentage.blade.php` | filter rentang, tabel ringkasan, modal, script fetch + html2canvas |
| `resources/views/pages/admin/attendance/report/partials/pj-attendance-detail.blade.php` | fragment HTML modal: ringkasan + tabel sesi + baris libur |
| `database/migrations/2026_12_21_000001_add_report_pj_attendance_permission.php` | permission + grant super-admin (idempotent) |
| `tests/Concerns/UsesPjAttendanceReportDatabase.php` | skema uji minimal `units`, `coachs`, `attendances`, `attendance_details`, `users`, permission Spatie |
| `tests/Feature/PjAttendancePercentageReportTest.php` | test fitur (lihat §10) |

### 6.2 File yang diubah

| File | Perubahan |
|---|---|
| `routes/web.php` | 2 route baru di dalam grup `auth` (setelah route `report/attendance-percentage`, baris 85) |
| `app/Http/Controllers/Controller.php` (`list_menu()`, 110-242) | tambah `"report-pj-attendance_list"` ke parent **Manajemen Absensi** (baris 152) dan satu child "Persentase Kehadiran PJ" setelah child Persentase Kehadiran (baris 166-171) |
| `docs/rencana-implementasi-persentase-kehadiran-pj.md` | §15 hasil pelaksanaan setelah selesai |

### 6.3 Yang **tidak** disentuh

- `app/Http/Controllers/AttendanceController.php` (termasuk `attendancePercentageReport`,
  `unitAttendanceReport`, `unitActivityExport`) — ada perubahan sesi lain di working tree.
- `resources/views/pages/admin/attendance/report/attendance-percentage.blade.php` & `monthly-unit.blade.php`.
- `AdminCotroller::dashboard()` dan tabel `attendances` / `attendance_details` / `units` / `coachs`.
- `partials/sidebar.blade.php` — menu baru otomatis tampil lewat iterasi `Controller::list_menu()`.

## 7. Alur / aturan bisnis

### 7.1 Filter & periode

1. `start_period` & `end_period` format `YYYY-MM`; default keduanya bulan berjalan.
2. Validasi: regex `^\d{4}-(0[1-9]|1[0-2])$`, `end >= start`, rentang maksimum 24 bulan.
   Gagal → redirect kembali dengan pesan error (pola dashboard), tidak 500.
3. Daftar bulan di-expand dari start s.d. end inklusif (`Y-m`).
4. Unit diambil dari `Controller::GetUnitList()` (urutan `name` asc), **tanpa filter `is_active`**
   (K4). Bila `GetUnitList()` kosong → tabel kosong dengan pesan.

### 7.2 Agregat per (unit, bulan)

```sql
SELECT
  u.id AS unit_id,
  u.name AS unit_name,
  u.is_active AS unit_active,
  c.name AS pj_name,
  DATE_FORMAT(a.attendance_date, '%Y-%m') AS periode,
  COUNT(DISTINCT CASE WHEN a.attendance_status = 'training' THEN a.id END) AS total_latihan,
  COUNT(DISTINCT CASE WHEN a.attendance_status = 'training'
                        AND ad.coach_id = u.pj_id THEN a.id END) AS hadir_pj,
  COUNT(DISTINCT CASE WHEN a.attendance_status <> 'training' THEN a.id END) AS total_libur
FROM units u
LEFT JOIN coachs c ON c.id = u.pj_id AND c.deleted_at IS NULL
LEFT JOIN attendances a ON a.unit_id = u.id AND a.deleted_at IS NULL
     AND a.attendance_date BETWEEN :start AND :end
LEFT JOIN attendance_details ad ON ad.attendance_id = a.id AND ad.deleted_at IS NULL
WHERE u.deleted_at IS NULL
GROUP BY u.id, u.name, u.is_active, c.name, periode
```

- Query dimulai dari `units` agar unit tanpa sesi tetap terwakili (K12).
- `COUNT(DISTINCT ...)` wajib karena join `attendance_details` menggandakan baris per pelatih.
- Unit milik user (`pj-unit`) sudah dibatasi lewat daftar unit dari `GetUnitList()`; agregat
  difilter `whereIn('u.id', $unitIds)`.

**Kehadiran PJ di unit lain (K17)** dihitung lewat query kedua per `(pj_id, periode)`:

```sql
SELECT ad.coach_id AS pj_id, DATE_FORMAT(a.attendance_date, '%Y-%m') AS periode,
       COUNT(DISTINCT a.id) AS total
FROM attendance_details ad
JOIN attendances a ON a.id = ad.attendance_id
WHERE ad.deleted_at IS NULL AND a.deleted_at IS NULL
  AND a.attendance_status = 'training'
  AND a.attendance_date BETWEEN :start AND :end
  AND ad.coach_id IN (:pj_ids)
  AND a.unit_id IN (:accessible_unit_ids)
GROUP BY ad.coach_id, periode
```

lalu `hadir_pj_luar = max(0, total_pj_bulan_itu - hadir_pj_di_unit_baris)`. Karena
`hadir_pj_di_unit_baris` adalah subset dari `total_pj_bulan_itu`, pengurangan ini eksak.
`total_pj_bulan_itu` dibatasi unit yang boleh dilihat user (K19).

### 7.3 Tampilan ringkasan (Rev 2: pivot bulanan)

- Baris = unit urut nama unit (dari `GetUnitList()`); nama PJ kecil di bawah nama unit;
  badge "Nonaktif" untuk unit nonaktif.
- Header 3 baris: `No | Nama Unit | Bulan (colspan 2 × jumlah bulan) | Total Kehadiran PJ (Periode)
  (colspan 2: Total di Unit, Total di Luar Unit)`. Baris ke-3: `Di Unit | Di Luar Unit` per bulan.
- Sel per bulan: `hadir/total latihan` (mis. `3/5`) + card kecil `.pj-liburcard` berisi
  `libur N kali` bila `total_libur > 0`; `–` bila `total_latihan = 0`. Warna biru untuk Di Unit,
  oranye untuk Di Luar Unit. Setiap sel adalah `<button class="js-pj-detail">` ber-`data-url`
  ke endpoint detail bulan itu.
- Kolom ujung kanan: **Total di Unit** = jumlah `hadir_pj` sepanjang periode + kartu
  `% kehadiran` (`sum hadir / sum total latihan`, `-` bila 0 latihan); **Total di Luar Unit** =
  jumlah `hadir_pj_luar` + kartu `% porsi luar` (`sum luar / (sum hadir + sum luar)`, `-` bila 0).
  Kedua header dapat di-sort (K25): `sort=total_unit|total_luar`, `direction=asc|desc`;
  default urut nama unit; `resolveSort()` + `usort` di `buildReport()` dengan tie-break nama unit.
- Footer "Total semua unit" = jumlah tiap kolom/sub-kolom per bulan + kedua kolom total.
- Tombol: Cari, Reset, **Export ke Gambar** (html2canvas), **Export ke MD** (link ke route
  `export-md` dengan parameter `start_period`/`end_period`).
- Data view: `$units` (masing-masing `unit_id`, `unit_name`, `unit_active`, `pj_name`,
  `months[YYYY-MM]` => `total_latihan`, `hadir_pj`, `hadir_pj_luar`, `total_libur`, `persentase`,
  `totals` => `total_latihan`, `hadir_pj`, `hadir_pj_luar`, `total_libur`, `kehadiran_pct`,
  `porsi_luar_pct`), `$months`, `$monthLabels`, `$summary` (`months[YYYY-MM]` + total).

### 7.4 Export Markdown (K23)

- `GET report/pj-attendance-percentage/export-md?start_period=…&end_period=…` → response
  `text/markdown; charset=UTF-8`, `Content-Disposition: attachment; filename="Presentase_Kehadiran_PJ_<start>_<end>.md"`.
- Isi: judul, baris periode, tabel Markdown (header: `No | Nama Unit | PJ | <Bulan> - Di Unit |
  <Bulan> - Di Luar Unit | … | Total di Unit | Total di Luar Unit`), baris `**Total semua unit**`,
  dan bagian `## Keterangan` (definisi Di Unit/Di Luar Unit, format `hadir/total`, arti libur
  dan `-`, rumus kedua kartu persentase, catatan PJ multi-unit).
- Nilai sel memakai aturan sama dengan tampilan (`3/5`, `3/5 (libur 1 kali)`, `-`); total
  ditulis `5 (71%)`; nama unit nonaktif diberi akhiran `(Nonaktif)`; karakter `|` di-escape.
- Validasi periode & otorisasi sama dengan halaman index.

### 7.5 Detail (modal)

Endpoint `detail` memvalidasi `unit_id` ada di `GetUnitList()` (selain itu **403**) dan
`month` format `YYYY-MM`.

Isi:

1. Header: Nama Unit, PJ, Bulan, ringkasan `X dari Y latihan (Z%)` + `N sesi di unit lain`
   bila `hadirPjLuar > 0`.
2. Bila `total_libur > 0`: peringatan info "N hari libur tercatat pada bulan ini — tidak
   dihitung dalam persentase".
3. Tabel semua baris absensi unit pada bulan itu, urut tanggal:
   - Tanggal (`l, d F Y` / `d M Y`).
   - Status: badge `training` → "Latihan"; status lain → label `Attendance::mapAttendanceStatus()`
     + `reason` (baris libur ditampilkan, diberi aba-abu).
   - PJ Hadir: `Ya` (hijau) / `Tidak` (merah) untuk baris `training`; `-` untuk libur.
   - Pelatih hadir: nama-nama dari `attendance_details.coach` (PJ ditandai "(PJ)").
   - Aksi: link "Detail" ke `attendance.coach.show` (`Crypt::encryptString($attendance->id)`).
4. Kosong (tidak ada baris absensi sama sekali) → "Belum ada data absensi unit ini pada bulan tersebut."
5. **Kehadiran PJ di Unit Lain (K19)**: tabel sesi `training` di unit lain (dalam scope user)
   pada bulan yang sama yang dihadiri PJ unit ini — Tanggal, Unit, Pelatih yang Hadir, Aksi.
   Bila tidak ada: teks kecil "PJ tidak tercatat hadir di unit lain pada bulan ini." (tidak
   ditampilkan bila unit belum punya PJ). Jumlah baris = angka kolom "Total Kehadiran PJ di
   Unit Lain" pada baris tabel unit tersebut.

### 7.6 Otorisasi

- Ketiga route di grup `auth` + `abort_unless(auth()->user()->can('report-pj-attendance_list'), 403)`.
- Menu memakai `@canany(["report-pj-attendance_list"])` (otomatis dari `list_menu()`).

## 8. Contoh perhitungan (data nyata 2026-11)

| Unit | PJ | Total latihan | Hadir PJ | Hadir PJ di unit lain | Persentase |
|---|---|---|---|---|---|
| KALIDERES | Agam Ikhwan | 3 | 2 | 0 | 67% |
| Kuttab At Taqwa | Indah Setya Wati | 2 | 2 | 5 | 100% |
| SDN Pegadungan 01 Pagi | Zaenal Arifin | 1 | 0 | 0 | 0% |
| SDN Pegadungan 08 Petang | Ummul Ubaedillah | 0 | 0 | 12 | - |
| SMP/SMA/SMK Cengkareng 2 | M. Ahyar Ilyas | 0 | 0 | 2 | - |

Perhitungan: `hadir_pj / total_latihan × 100` → `number_format(..., 0) . '%'`;
`2 / 3 × 100 = 66.67 → 67%`. `total_latihan = 0` → `-` (tidak ada pembagian nol).
Contoh luar: Kuttab At Taqwa (PJ Indah Setya Wati) — total kehadiran PJ bulan itu 7 sesi
(SQL: 7), 2 di antaranya di Kuttab, jadi `7 - 2 = 5` sesi di unit lain (KALIDERES 3×,
SDN Kalideres 05, SMP Bangun Nusantara). Total seluruh unit 2026-11: 12 hadir di unit
sendiri dari 26 latihan (46%), 1 hari libur; footer kolom luar = 41 (jumlah per baris;
PJ multi-unit dihitung pada tiap unitnya — total unik kehadiran PJ di luar unitnya
berbeda, lihat §15.4).

## 9. Urutan migrasi & rollback

1. `2026_12_21_000001_add_report_pj_attendance_permission.php` → insert permission
   `report-pj-attendance_list` (bila belum ada) + grant role `super-admin` (bila role ada).
2. `php artisan permission:cache-reset` (wajib, cache Spatie menyimpan daftar permission).

Rollback: `down()` menghapus baris `role_has_permissions` untuk permission itu lalu baris
`permissions`. Tidak ada tabel data yang di-drop.

Catatan penerapan: deploy kode + `php artisan migrate --force` + `permission:cache-reset`.

## 10. Rencana pengujian

### Unit

1. Helper periode: `periodsInRange('2026-11','2026-11')` → `['2026-11']`; `('2026-11','2027-01')` → 3 bulan; rentang > 24 bulan ditolak validasi.

### Feature (`PjAttendancePercentageReportTest`)

1. Admin punya izin: halaman index 200, memuat nama unit, PJ, bulan, total latihan, hadir PJ, persentase 67% (unit uji 2/3).
2. Sesi berstatus libur tidak masuk denominator dan muncul di detail sebagai baris libur + ringkasan menyebut jumlah libur.
3. `total_latihan = 0` → persentase `-`; detail mengembalikan pesan kosong.
4. Detail: PJ hadir ditandai `Ya`/`Tidak` per tanggal sesuai `attendance_details`; `reason` libur tampil.
5. User tanpa permission `report-pj-attendance_list` → 403 pada index **dan** detail.
6. Role `pj-unit` (diberi izin di test) hanya melihat unit dengan `pj_id = coach_id`-nya; unit lain tidak muncul dan detail unit lain → 403.
7. Periode tidak valid (`start_period=abc`) → redirect dengan error validasi, bukan 500.
8. Kehadiran PJ di unit lain (Rev 1): PJ unit A yang mengajar di unit C dihitung di kolom `hadir_pj_luar` baris unit A; persentase unit A tetap dari kehadiran di unit A; footer menjumlah baris.
9. Detail menampilkan bagian "Kehadiran PJ di Unit Lain" berisi sesi PJ di unit lain (unit & tanggal), dan menampilkan "tidak tercatat hadir di unit lain" bila tidak ada.
10. Pivot (Rev 2): satu baris per unit, `months` berisi semua bulan dalam rentang; nama PJ kecil di bawah nama unit; sel bulan `hadir/total` + `(libur N kali)`; `–` saat total 0; `totals.kehadiran_pct` dan `totals.porsi_luar_pct` dihitung dari jumlah periode.
11. Export Markdown (Rev 2): 200 `text/markdown` attachment `Presentase_Kehadiran_PJ_<start>_<end>.md`, memuat header pivot, baris sel `2/3 (libur 1 kali)`, total `2 (67%)`, baris `**Total semua unit**`, dan `## Keterangan`; tanpa izin → 403; periode tidak valid → redirect error.
12. Sort & card libur (Rev 3): `sort=total_unit`/`total_luar` desc & asc mengubah urutan baris (tie-break nama unit), nilai `sort` tak dikenal diabaikan, Export MD mengikuti sort; sel libur dirender dengan class `pj-liburcard` berisi `libur 1 kali`.

### Integrasi

1. Render halaman dengan data dev 2026-11 lalu bandingkan angka dengan query SQL manual (26 latihan, 12 hadir).

### Regresi

1. `php artisan test tests/Feature/AttendanceRangeHolidayTest.php` tetap hijau.
2. `php artisan view:clear && php artisan view:cache` lolos (Blade terkompilasi).
3. Halaman Persentase Kehadiran lama tidak berubah (tidak disentuh).

## 11. Fase pelaksanaan

| Fase | Isi | Timebox |
|---|---|---|
| 1 | Permission + migrasi + controller + route + menu + 2 view + test + evidence | ½ hari kerja (21 Des 2026) |

## 12. Validasi fase dengan SMART

| Huruf | Arti dalam proyek ini |
|---|---|
| **S** — Specific | Deliverable konkret (route, controller, view, menu, migrasi permission, test). |
| **M** — Measurable | Bukti terukur: jumlah test lulus, angka query 2026-11, halaman 200. |
| **A** — Achievable | Dependensi tersedia (MySQL dev `sip`, PHPUnit, Bootstrap 5.3 + jQuery di layout, html2canvas CDN). |
| **R** — Relevant | Menjawab kebutuhan ringkasan kehadiran PJ per unit per bulan dengan drill-down. |
| **T** — Time-bound | ½ hari kerja (21 Des 2026). |

| Fase | Timebox | Gate utama | Bukti |
|---|---|---|---|
| 1 | ½ hari (21 Des 2026) | Test fitur hijau, halaman 200 dengan angka cocok query manual, menu tampil untuk super-admin | `docs/evidence/persentase-kehadiran-pj/fase-1.txt` |

### 12.1 Fase 1 — Laporan + modal

| Aspek | Kriteria |
|---|---|
| **S** | `PjAttendanceReportController`, 2 view, 2 route, menu item, migrasi permission, test feature. |
| **M** | Semua test di §10 lulus; render 2026-11 = 19 baris, 26 latihan, 12 hadir; 403 untuk user tanpa izin. |
| **A** | DB dev + `sip_testing` aktif; layout Bootstrap 5.3 sudah memuat modal & jQuery. |
| **R** | Inti permintaan pemilik proses (K1–K5). |
| **T** | **½ hari kerja** (21 Des 2026). |

**Gate lulus:** output test + render halaman tersimpan di `docs/evidence/persentase-kehadiran-pj/fase-1.txt`.

## 13. Risiko & mitigasi

| Risiko | Mitigasi |
|---|---|
| `attendance_details` dobel per sesi (impor ganda) menggelembungkan hitungan | `COUNT(DISTINCT a.id)` + `CASE` pada `coach_id`; test regresi duplikat |
| Sesi `training` belum diinput membuat PJ tampak tidak hadir | Laporan menyebut angka apa adanya; detail menampilkan baris apa yang ada (K3) |
| Permission cache Spatie basi setelah migrasi | Wajib `permission:cache-reset` dicatat di §9 |
| Nama unit dengan spasi ekor mengacaukan pembacaan | `trim()` di tampilan (K9) |
| Konflik dengan perubahan `AttendanceController.php` yang belum di-commit | Controller & view baru di file terpisah; tidak menyentuh file tersebut |
| Rentang sangat panjang membuat tabel berat | Batas 24 bulan di validasi (K7) |

## 14. Item terbuka

1. Pemberian izin ke role `pj-unit`, `pj-unit-pelatih-tc`, `pengurus-komwil`, `korps-pelatih`
   — di luar rilis ini (K5); pemilik proses akan mengatur sendiri lewat UI.
2. Kolom/ekspor tambahan (Excel/PDF) — belum diminta.

## 15. Hasil pelaksanaan

> Diisi setelah fase 1 selesai — **selesai 21 Desember 2026**. Bukti lengkap:
> `docs/evidence/persentase-kehadiran-pj/fase-1.txt`.

| Fase | Rencana | Kenyataan | Deviasi |
|---|---|---|---|
| 1 | Permission + migrasi + controller + route + menu + 2 view + test + evidence (½ hari) | Semua dikerjakan di sesi yang sama; 7 test fitur + 13 test regresi hijau; render dev 2026-11 cocok dengan SQL manual | Tidak ada deviasi lingkup |

### 15.1 Rencana vs kenyataan

| Item | Rencana | Kenyataan |
|---|---|---|
| Route | 2 route (`index`, `detail`) | 2 route, nama `report.pj.attendance.percentage.index` / `.detail` |
| Controller | `PjAttendanceReportController` baru | Sesuai; `AttendanceController` tidak disentuh (ada perubahan sesi lain di working tree) |
| View | 1 halaman + 1 partial modal | Sesuai: `pj-attendance-percentage.blade.php` + `partials/pj-attendance-detail.blade.php` |
| Menu | 1 child di Manajemen Absensi | Sesuai: "Persentase Kehadiran PJ" (ikon `fa-user-tag`) |
| Permission | Migrasi idempotent `report-pj-attendance_list` + grant super-admin | Sesuai; `permission:cache-reset` dijalankan |
| Test | 7 skenario §10 | 7 test lulus (64 assertion), plus 13 test `AttendanceRangeHolidayTest` tetap hijau |
| Evidence | `fase-1.txt` | Ditulis, termasuk hasil uji browser + perbandingan angka SQL |

### 15.2 Keputusan tambahan saat implementasi

| # | Keputusan | Alasan |
|---|---|---|
| K13 | CSS halaman memakai `@section('style')`, bukan `@push('styles')` | Layout `index_admin.blade.php` hanya punya `@stack('scripts')`; `@push('styles')` di halaman Persentase Kehadiran lama tidak pernah dirender |
| K14 | Endpoint detail mengembalikan fragment HTML (bukan JSON) | Langsung di-inject ke `.modal-body`; bisa juga dibuka langsung tanpa JS |
| K15 | Tabel ringkasan diberi footer "Total periode" | Ringkasan cepat; dihitung dari `$summary` yang sama dengan baris |
| K16 | `assertDontSee('0%')` di test diganti assert spesifik `badge-success">0%` | String `0%` muncul sebagai substring `100%` di CSS/layout, bukan dari sel persentase |

### 15.3 Verifikasi angka (dev, 2026-11)

| Sumber | Total latihan | PJ hadir | Persentase | Libur |
|---|---|---|---|---|
| SQL manual | 26 | 12 | — | 1 baris |
| Halaman (footer) | 26 | 12 | 46% | "1 hari libur" di SDN Kalideres 05 |
| Contoh modal SDN Kalideres 05 | 2 | 1 | 50% | 1 hari (Hujan), tidak dihitung |

Dev server :8000 yang dipakai untuk uji browser sudah dihentikan, route `/__dev-login`
sudah dihapus (`route:list | grep -c dev-login` = 0), dan file preview di `public/`
sudah dihapus. Belum ada commit — semua perubahan masih di working tree.

### 15.4 Rev 1 — Kehadiran PJ di unit lain (21 Des 2026)

Diminta pemilik proses: "tampilkan juga total kehadiran PJ di bukan unitnya" (K17–K19).

| Item | Rencana (K17–K19) | Kenyataan |
|---|---|---|
| Query | query kedua `pjAttendanceTotals()` + `max(0, total - hadir_pj)` | Sesuai; query dibatasi unit scope user (K19) |
| Kolom tabel | "Total Kehadiran PJ di Unit Lain" (klik → modal yang sama) | Sesuai; sel 0 abu-abu bila tidak ada, angka klik bila > 0 |
| Footer | jumlah per baris + tooltip | Sesuai (2026-11: 41) |
| Modal | header `N sesi di unit lain`, tabel "Kehadiran PJ di Unit Lain" (tanggal, unit, pelatih hadir, aksi), info bila kosong | Sesuai |
| Test | 2 test baru | 9 test lulus (87 assertion) |

Verifikasi data dev (2026-11):

| Cek | Hasil |
|---|---|
| Ringkasan | total latihan 26, hadir PJ 12, luar (jumlah baris) 41, libur 1 |
| Kuttab At Taqwa (Indah Setya Wati) | hadir 2/2 = 100%; luar 5; total kehadiran PJ bulan itu = 7 (SQL: 7) |
| Modal Kuttab | 5 baris unit lain (KALIDERES 3×, SDN Kalideres 05, SMP Bangun Nusantara), sama dengan angka sel |
| Ummul Ubaedillah (unit nonaktif) | luar 12 (SQL 12) — PJ tetap mengajar di unit lain walau unitnya nonaktif |

Catatan definisi: untuk PJ yang memegang beberapa unit (M. Arief P, Apriyanto, Eko Purwanto),
kehadiran di unit lain yang juga ia pimpin ikut terhitung "di unit lain" pada baris unit
pertama, sehingga jumlah footer (41) bukan total unik kehadiran PJ lintas unit (44 total
kehadiran semua PJ dikurangi 12 kehadiran di unit sendiri = 32 sesi di unit bukan miliknya).
Bila pemilik proses ingin definisi "hanya unit yang tidak ia pimpin", ubah syarat
`pjAttendanceTotals()` menjadi `a.unit_id NOT IN (unit milik PJ)`; angka per baris akan
berubah untuk 3 PJ multi-unit tersebut.

### 15.5 Rev 2 — Format pivot bulanan + Export ke MD (21 Des 2026)

Diminta pemilik proses lewat 3 iterasi mockup (v1 pivot sederhana → v2 tambah pecahan
`hadir/total` + `(libur N kali)` + kolom total berkartu → v3 hapus kolom `Total`, sisakan
`Total di Unit` & `Total di Luar Unit`), lalu "oke terapkan, kemudian tambahkan fitur export to md".

| Item | Rencana (K20–K23) | Kenyataan |
|---|---|---|
| Controller | `resolvePeriod()`, `buildReport()`, `reportToMarkdown()`, `markdownMonthCell()`; `index()` & `exportMarkdown()` berbagi `buildReport()` | Sesuai; data view berubah dari `rows` datar ke `units[].months[]` + `totals` + `summary.months[]` |
| View | Tabel pivot 3 baris header; sel `hadir/total` + libur; kartu `% kehadiran` & `% porsi luar`; footer total; tombol Export ke MD | Sesuai; `pj-attendance-percentage.blade.php` ditulis ulang, partial modal tidak berubah |
| Route | + `report/pj-attendance-percentage/export-md` | Sesuai |
| Export MD | file `.md` berisi tabel pivot + baris total + keterangan | Sesuai; `text/markdown; charset=UTF-8`, attachment |
| Test | 2 test baru (pivot & export markdown) + adaptasi test lama | **10 test lulus (128 assertion)**; regresi `AttendanceRangeHolidayTest` 13 test hijau |

Verifikasi data dev (rentang Oktober–November 2026):

| Cek | Hasil |
|---|---|
| Jumlah baris | 19 unit, bulan Okt & Nov jadi kolom |
| Kuttab At Taqwa (Indah Setya Wati) | Okt `3/5` & `5/5`; Nov `2/2` & `5/2`; Total di Unit `5` + kartu `71%`; Total di Luar Unit `10` + kartu `67%` — sama dengan mockup |
| SDN Kalideres 05 Nov | `1/2 (libur 1 kali)` & `2/2 (libur 1 kali)` — sama dengan mockup |
| Summary footer | Okt: 24 / 82; Nov: 12 / 41; total periode 36 / 123 |
| Export MD | 200, `Presentase_Kehadiran_PJ_2026-10_2026-11.md`, 2.590 byte; header + baris pivot sesuai (dicek manual) |
| Browser | 19 baris, 2 kolom bulan (masing-masing 2 sub-kolom), tombol Export ke MD mengarah ke URL lengkap dengan periode; klik sel → modal "KALIDERES — Oktober 2026" |

Catatan: `Export ke MD` diunduh lewat browser sebagai file (link biasa), bukan fetch; di
lingkungan tanpa JS tombol tetap bekerja. Ejaan judul "Presentase" dipertahankan mengikuti
menu yang sudah ada.

### 15.6 Rev 3 — Card libur + sort kolom total (21 Des 2026)

| Item | Rencana (K24–K25) | Kenyataan |
|---|---|---|
| Card libur | `.pj-liburcard` (cream, border, teks `libur N kali`) menggantikan teks `(libur N kali)` | Sesuai; 2 sel SDN Kalideres 05 Nov memakai card; Export MD tetap teks polos |
| Sort | `resolveSort()` + `usort` di `buildReport()`; header Total di Unit / Total di Luar Unit jadi tautan + ikon; `sort`/`direction` ikut Export MD | Sesuai; `SORT_KEYS = [total_unit => hadir_pj, total_luar => hadir_pj_luar]` |
| Test | 1 test sort baru | **11 test lulus (140 assertion)** |

Verifikasi data dev (2026-10 .. 2026-11):

| Cek | Hasil |
|---|---|
| Default | Baris pertama KALIDERES (urut nama) |
| `sort=total_unit&direction=desc` | Baris pertama Kuttab At Taqwa (Total di Unit 5); klik header di browser → URL `…&sort=total_unit&direction=desc`, `aria-sort="descending"`, link Export MD membawa parameter yang sama |
| `sort=total_luar&direction=desc` | Baris pertama SDN Pegadungan 08 Petang (luar 33), kedua Kuttab At Taqwa (10) |
| `sort=total_unit&direction=asc` | Dua baris pertama unit dengan total 0, urut nama (SDN Pegadungan 01 Pagi, SDN Pegadungan 012 Pagi) |
| `sort=ngawur` | Diabaikan, kembali urut nama |
| Card libur | Browser: `.pj-liburcard` "libur 1 kali" tampil rapi di bawah `1/2` dan `2/2` pada SDN Kalideres 05 |

Klik header pertama kali → `desc`, klik lagi → `asc`; sort memakai angka total (bukan persentase).
Route `/__dev-login` & server uji sudah dihapus/dihentikan lagi. Belum di-commit.

Perbaikan lanjutan (21 Des 2026): card libur kini tampil **di bawah** pecahan `x/y` —
`.pj-cell` dibuat `inline-flex` kolom (`flex-direction: column; align-items: center`),
sebelumnya card sejajar di samping angka. Verifikasi browser: frac bottom 866, card top 869
(card di bawah, di dalam sel), tampilan rapi.
