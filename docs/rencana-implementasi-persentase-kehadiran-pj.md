# Rencana Implementasi: Laporan Persentase Kehadiran PJ per Unit (Bulanan)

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

K6–K12 perlu konfirmasi bila pemilik proses ingin aturan lain; semuanya bisa diubah tanpa
mengubah data.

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

### 7.3 Tampilan ringkasan

- Baris = (unit, bulan) urut nama unit lalu bulan naik.
- Kolom: `#`, Nama Unit (+ badge Nonaktif), Nama PJ, Bulan (`translatedFormat('F Y')`),
  Total Latihan (plus teks kecil "N hari libur" bila `total_libur > 0`), Total Kehadiran PJ,
  Persentase Kehadiran PJ.
- Angka/badge persentase adalah `<button>`/`<a>` bereferensi `data-unit-id`, `data-month`,
  `data-unit-name`; klik → `fetch(detailUrl)` → isi modal → `new bootstrap.Modal(...).show()`.
- Fallback tanpa JS: `href` ke endpoint detail (menampilkan fragment).

### 7.4 Detail (modal)

Endpoint `detail` memvalidasi `unit_id` ada di `GetUnitList()` (selain itu **403**) dan
`month` format `YYYY-MM`.

Isi:

1. Header: Nama Unit, PJ, Bulan, ringkasan `X dari Y latihan (Z%)`.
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

### 7.5 Otorisasi

- Kedua route di grup `auth` + `abort_unless(auth()->user()->can('report-pj-attendance_list'), 403)`.
- Menu memakai `@canany(["report-pj-attendance_list"])` (otomatis dari `list_menu()`).

## 8. Contoh perhitungan (data nyata 2026-11)

| Unit | PJ | Total latihan | Hadir PJ | Persentase |
|---|---|---|---|---|
| KALIDERES | Agam Ikhwan | 3 | 2 | 67% |
| Kuttab At Taqwa | Indah Setya Wati | 2 | 2 | 100% |
| SDN Pegadungan 01 Pagi | Zaenal Arifin | 1 | 0 | 0% |
| SMP/SMA/SMK Cengkareng 2 | M. Ahyar Ilyas | 0 | 0 | - |

Perhitungan: `hadir_pj / total_latihan × 100` → `number_format(..., 0) . '%'`;
`2 / 3 × 100 = 66.67 → 67%`. `total_latihan = 0` → `-` (tidak ada pembagian nol).
Total seluruh unit 2026-11: 12 hadir dari 26 latihan (46%), 1 hari libur yang tidak dihitung.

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
