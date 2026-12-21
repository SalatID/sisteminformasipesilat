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
> Rev 4 (21 Des 2026): **riwayat PJ unit** (`unit_pj_histories`) untuk kasus pergantian PJ
> di tengah periode — resolusi PJ per tanggal sesi, baris unit dipecah per PJ, modal per
> PJ, backfill dari `contribution_details.is_pj` + hook `UnitController` (K26–K30, §15.7).
> Rev 5 (21 Des 2026): definisi **Di Luar Unit = kehadiran PJ pada sesi saat dia bukan PJ
> bertugas** (Opsi A — kehadiran di unit yang juga ia pimpin tidak dihitung luar), footer
> luar unik per PJ, dan **KALIDERES dikecualikan** dari laporan & semua hitungan (K31–K32,
> §15.8).
> Rev 6 (21 Des 2026): Export Gambar tidak terpotong untuk rentang panjang (tabel lebar) +
> sort `Total di Unit` / `Total di Luar Unit` bisa memilih metrik **angka** atau **persen**;
> teks legenda panjang di header dihapus (K33–K34, §15.9).
> Rev 7 (21 Des 2026): koreksi riwayat PJ manual via `pj-history:set` (`source=manual`,
> dilindungi dari `pj-history:backfill --force`) untuk kasus kontribusi gantungan;
> riwayat SDN Pegadungan 01 Pagi dikoreksi: Zaenal Arifin s.d. 31 Mei 2026, Ummul
> Ubaedillah sejak 1 Juni 2026 (K35, §15.10).
> Rev 8 (21 Des 2026): perbaikan Export Gambar — teks pill persentase (`.pj-pcard`
> `75% KEHADIRAN` / `45% PORSI LUAR`) yang hilang karena html2canvas 1.4.1 tidak
> merender teks di dalam flex-column; pada klon export pill diubah jadi block (K36, §15.11).
> Rev 9 (21 Des 2026): **Export ke PDF** (dompdf) — route `export-pdf`, A4 landscape untuk
> ≤ 6 bulan dan A3 landscape untuk 7–12+ bulan, mengikuti periode/sort/metrik (K37, §15.12).
> Rev 10 (21 Des 2026): kolom **Total di Unit** / **Total di Luar Unit** menampilkan
> `kehadiran/total latihan` (plus card persen seperti sebelumnya) di web, PDF, dan MD
> (K38, §15.13).
> Rev 11 (21 Des 2026): penyebut **Total di Luar Unit** dikoreksi menjadi **total kehadiran
> PJ (di unit + di luar)** — contoh Kuttab `28/35 (80%) | 17/45 (38%)` (K39, §15.14).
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
| K26 | Buat tabel riwayat **`unit_pj_histories`** (episode: `unit_id`, `pj_id`, `effective_from`, `effective_to` nullable, `source`, `created_by`). Unit yang belum punya riwayat memakai `units.pj_id` untuk semua tanggal (fallback). | disetujui | 21 Des 2026 |
| K27 | Backfill via artisan `pj-history:backfill`: sumber `contribution_details.is_pj = 1` per `(unit, periode)`; PJ berbeda antar periode → episode baru mulai tanggal 1 periode; bulan tanpa kontribusi dianggap PJ tetap; bila `units.pj_id` sekarang berbeda dari episode terakhir → episode baru mulai `date(units.updated_at)`; unit tanpa kontribusi → episode `initial` mulai `date(units.created_at)`. Idempotent (lewati unit yang sudah punya riwayat), `--force` menghapus lalu susun ulang. | disetujui | 21 Des 2026 |
| K28 | `UnitController::store` membuat episode awal; `UnitController::update` yang mengubah `pj_id` menutup episode aktif sehari sebelum tanggal perubahan lalu membuka episode baru mulai hari perubahan (`source = update_unit`, `created_by` = user yang mengubah). Bila unit belum punya riwayat sama sekali, episode lama dibuat dulu dari `pj_id` lama. | disetujui | 21 Des 2026 |
| K29 | Atribusi **per tanggal sesi**: PJ yang bertugas pada tanggal sesi (`attendances.attendance_date`) menentukan milik episode mana sesi latihan/libur itu. Tanggal sebelum episode pertama memakai episode paling awal (fallback mundur). | disetujui | 21 Des 2026 |
| K30 | Bila PJ berganti di dalam rentang: baris unit **dipecah per (unit, PJ)**; bulan di luar masa tugas episode → sel `–` (colspan 2, tooltip "Bukan PJ bertugas pada bulan ini"); nama PJ diberi catatan `(sejak d M Y)` / `(s.d. d M Y)`; modal detail menerima `pj_id` (default PJ bertugas di akhir bulan) dan hanya menampilkan sesi pada masa tugas PJ tsb; "Di Luar Unit" = kehadiran PJ di unit lain (semua kehadiran PJ di unit lain, tidak tergantung masa tugas). | disetujui | 21 Des 2026 |
| K31 | **Opsi A** untuk "Di Luar Unit": kehadiran PJ pada sesi latihan di mana dia **bukan PJ yang bertugas pada tanggal sesi itu** (`onDuty ≠ dia`). Kehadiran di unit lain yang juga ia pimpin tidak dihitung luar (sudah terhitung "Di Unit" di baris unit tsb). Modal "Kehadiran PJ di Luar Unit" memakai definisi sama. Footer `Total di Luar Unit` (per bulan & total) menjumlah **unik per PJ** sehingga PJ multi-unit tidak dobel. | disetujui | 21 Des 2026 |
| K32 | **KALIDERES** (`a0cc1baa-2345-4c29-b2e9-5cb47b770f2b`) adalah unit latihan gabungan → dikecualikan total: tidak tampil sebagai baris, sesinya tidak dihitung di Di Unit / Di Luar Unit / footer, tidak muncul di modal, dan endpoint detail untuk unit tsb → 403. | disetujui | 21 Des 2026 |
| K33 | **Export ke Gambar** harus utuh untuk rentang panjang: elemen `#container-img-export` diklon ke kontainer `width:max-content` di luar layar, `.table-responsive` pada klon dibuat `overflow:visible; width:max-content`, lalu `html2canvas` dipanggil dengan `width/height` = ukuran klon penuh (scale 2). | disetujui | 21 Des 2026 |
| K34 | Sort `Total di Unit` dan `Total di Luar Unit` mendukung metrik **angka** atau **persen** (query `metric=angka` atau `metric=persen`, default `angka`): `total_unit` → `hadir_pj` / `kehadiran_pct`; `total_luar` → `hadir_pj_luar` / `porsi_luar_pct`. Nilai persen null (penyebut 0) selalu di bawah. Di header tiap kolom total ada tautan `angka` / `persen`. Teks legenda panjang di card header dihapus. | disetujui | 21 Des 2026 |
| K35 | Backfill `is_pj` dari kontribusi tidak andal untuk kontribusi gantungan (record dibuat bulan lain, `is_pj` mengikuti PJ saat input). Sediakan koreksi manual: `php artisan pj-history:set "<unit>" "YYYY-MM-DD=PJ" ...` mengganti seluruh riwayat unit tsb dengan episode `source=manual`, menyelaraskan `units.pj_id`, dan `pj-history:backfill --force` melewati unit yang punya episode manual. | disetujui | 21 Des 2026 |
| K36 | Export Gambar: teks di dalam `.pj-pcard` (pill persentase) tidak ter-render html2canvas 1.4.1 karena `display: inline-flex` column; pada klon export ubah `.pj-pcard` menjadi `display:block; width:72px; margin:0 auto; text-align:center` dan `b`/`small` menjadi block. | disetujui | 21 Des 2026 |
| K37 | Tambah **Export ke PDF** (`GET report/pj-attendance-percentage/export-pdf`, dompdf): tabel pivot + total + keterangan; mengikuti `start_period`/`end_period`/`sort`/`metric`/`direction`; kertas **A4 landscape** untuk ≤ 6 bulan, **A3 landscape** untuk > 6 bulan (font menyesuaikan jumlah bulan); nama file `Presentase_Kehadiran_PJ_<start>_<end>.pdf`. | disetujui | 21 Des 2026 |
| K38 | Kolom **Total di Unit** dan **Total di Luar Unit** menampilkan format **`kehadiran/total latihan`** (pembilang: `hadir_pj` / `hadir_pj_luar`; penyebut: `total_latihan` unit sepanjang periode), sama seperti format sel bulan; card persen (`kehadiran` / `porsi luar`) tetap di bawahnya. Bila `total_latihan` = 0: tampilkan angka kehadiran saja bila > 0, selain itu `–`. Berlaku di web, Export PDF, dan Export MD (`6/8 (75%)`). | disetujui | 21 Des 2026 |
| K39 | Koreksi penyebut **Total di Luar Unit** (melanjutkan K38): bukan `total_latihan` unit, melainkan **total kehadiran PJ** (`hadir_pj + hadir_pj_luar`) — sama dengan penyebut card `porsi luar`. Contoh Kuttab At Taqwa 2026: `Total di Unit 28/35 (80%)`, `Total di Luar Unit 17/45 (38%)`. `Total di Unit` tetap `hadir_pj/total_latihan`. Berlaku di web, PDF, MD. | disetujui | 21 Des 2026 |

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

### 5.2 Tabel baru `unit_pj_histories` (Rev 4)

```
id              char(36)   PK
unit_id         char(36)   (index bersama effective_from)
pj_id           char(36)   index
effective_from  date       mulai berlaku (inklusif)
effective_to    date NULL  akhir berlaku (inklusif); NULL = masih aktif
source          varchar(32) 'initial' | 'backfill_kontribusi' | 'update_unit'
created_by      char(36) NULL  user yang mencatat perubahan
timestamps
```

Migrasi `database/migrations/2026_12_21_000002_create_unit_pj_histories_table.php`.
Invariant: untuk satu unit tidak boleh ada dua episode aktif (`effective_to NULL`);
`UnitPjHistory::recordChange()` menutup episode aktif sebelum membuat yang baru dan
memakai ulang episode bila berganti di hari yang sama. Tidak ada FK constraint (mengikuti
pola tabel lain yang memakai UUID char(36)).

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

### 7.2b Riwayat PJ & atribusi per tanggal sesi (Rev 4)

1. Episode PJ unit dibaca dari `unit_pj_histories` per unit, urut `effective_from`.
   Unit tanpa riwayat → satu episode semu memakai `units.pj_id` untuk semua tanggal.
2. Setiap sesi `attendances` dipetakan ke PJ yang bertugas pada `attendance_date`:
   episode dengan `effective_from <= tanggal <= effective_to` (atau belum ditutup).
   Tanggal sebelum episode pertama → episode paling awal.
3. `owned_total[unit][bulan][pj]` = jumlah sesi `training` pada tanggal tugas PJ itu;
   `owned_hadir` = sesi tsb yang `attendance_details.coach_id` = PJ itu;
   `owned_libur` = baris non-training pada tanggal tugas PJ itu.
4. `Di Luar Unit` per baris/bulan (Rev 5, Opsi A) = jumlah sesi latihan (unit dalam
   scope, **tanpa KALIDERES**) di mana PJ hadir **dan dia bukan PJ yang bertugas pada
   tanggal sesi itu** (`onDuty ≠ dia`). Kehadiran di unit yang juga ia pimpin tidak
   dihitung luar. Modal "Kehadiran PJ di Luar Unit" memakai definisi yang sama sehingga
   jumlah barisnya = angka sel. Footer `Total di Luar Unit` menjumlah **unik per PJ per
   bulan** (PJ multi-unit tidak dobel antar baris unitnya).
4b. **KALIDERES** (`EXCLUDED_UNIT_IDS`) dikecualikan dari semua hitungan dan daftar unit
   (`reportUnits()`), termasuk modal & Export MD; detail KALIDERES → 403.
5. Episode yang ditampilkan = episode yang beririsan dengan rentang (+ fallback episode
   pertama bila rentang seluruhnya sebelum episode pertama). Satu episode = satu baris.
   Bulan yang tidak beririsan dengan masa tugas episode → sel `null` (tampil `–`).
6. Catatan periode pada nama PJ: `sejak d M Y` bila `effective_from` di dalam rentang,
   `s.d. d M Y` bila `effective_to` di dalam rentang.
7. Modal `detail` menerima `pj_id` opsional; valid hanya bila PJ tsb termasuk PJ unit pada
   bulan itu (selain itu 403). Tanpa `pj_id` → PJ yang bertugas di akhir bulan. Bila unit
   punya riwayat, modal hanya memuat sesi pada tanggal tugas PJ tsb + catatan periodenya.
8. `pj-history:backfill` (K27) mengisi tabel dari `contribution_details.is_pj = 1` per
   `(unit, periode)`; data dev: 19 unit, 19 episode, tidak ada pergantian terdeteksi
   (semua `is_pj` = `pj_id` sekarang; KALIDERES episode `initial` karena kontribusinya
   soft-delete).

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
  ditulis `6/8 (75%)` (`kehadiran/total latihan` + persen); nama unit nonaktif diberi akhiran
  `(Nonaktif)`; karakter `|` di-escape.
- Validasi periode & otorisasi sama dengan halaman index.

### 7.4b Export PDF (K37)

- `GET report/pj-attendance-percentage/export-pdf?start_period=…&end_period=…&sort=…&metric=…&direction=…`
  → response `application/pdf`, `Content-Disposition: attachment; filename="Presentase_Kehadiran_PJ_<start>_<end>.pdf"`.
- Dirender dompdf (`Barryvdh\DomPDF\Facade\Pdf`) dari view
  `pages.admin.attendance.report.pdf.pj-attendance-percentage-pdf` (layout mandiri, tanpa
  extends admin layout): judul + periode + urutan aktif + waktu cetak; tabel pivot dengan
  header berwarna sama seperti halaman (bulan, Di Unit/Di Luar Unit, Total di Unit/Luar);
  baris `Total semua unit`; blok `Keterangan`; footer tetap berisi periode.
- Kertas: **A4 landscape** bila jumlah bulan ≤ 6, **A3 landscape** bila > 6 bulan; ukuran
  font sel menyesuaikan jumlah bulan (9px ≤2 bln, 8px ≤4, 7px ≤6, 7.2px ≤12, 6px >12).
- Isi sel: `hadir/total` (+ `libur N×` baris kedua bila ada), `–` untuk bulan di luar masa
  tugas PJ; kolom total berisi angka + persen di bawahnya.
- Validasi periode & otorisasi sama dengan halaman index (`report-pj-attendance_list`).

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
13. Riwayat PJ (Rev 4): unit dengan dua episode PJ dalam satu bulan → dua baris (PJ lama & PJ baru), sesi dipetakan per tanggal (`3 & 10 Nov` lama, `17 Nov` baru, libur `24 Nov` baru), `pj_note` `s.d.`/`sejak`, modal per `pj_id` hanya memuat sesi masa tugas + 403 untuk `pj_id` yang bukan PJ unit itu, tanpa `pj_id` default PJ akhir bulan.
14. `UnitPjHistory::recordInitial()` / `recordChange()`: menutup episode sehari sebelum tanggal efektif, memakai ulang episode bila ganti di hari yang sama, tidak menumpuk episode aktif.
15. `pj-history:backfill`: episode dari kontribusi (beda PJ → episode baru mulai tgl 1 periode), unit tanpa kontribusi → `initial` dari `created_at`, `pj_id` sekarang beda → episode `update_unit` mulai `date(updated_at)`, idempotent tanpa `--force`, `--force` menyusun ulang dengan hasil sama.
16. Opsi A (Rev 5): PJ memimpin Unit A & C, hadir di A (on-duty), C (on-duty), dan B (bukan unitnya) → luar = 1 (hanya B) di semua barisnya; footer luar = 3 unik per PJ (pjCoach 1 + otherCoach 2), bukan 4 jumlah baris.
17. KALIDERES (Rev 5): unit KALIDERES tidak tampil, sesinya tidak menambah luar PJ lain, footer tidak berubah, detail KALIDERES → 403, modal unit lain tidak memuat KALIDERES.
18. Sort metrik persen (Rev 6): unit dengan persentase beda dari urutan jumlah menghasilkan urutan berbeda untuk `metric=persen` desc/asc di kedua kolom total; nilai persen null selalu di bawah; `metric` tak dikenal fallback `angka`; Export MD mengikuti sort + metrik.
19. Koreksi manual (Rev 7): `pj-history:set` mengganti riwayat unit (2 episode), `source=manual`, `units.pj_id` ikut PJ terakhir; laporan memecah baris sesuai episode; `pj-history:backfill --force` tidak menimpa unit ber-episode manual tetapi tetap mem-backfill unit lain.
20. Export PDF (Rev 9): response `application/pdf` diawali `%PDF-`, filename benar; 1 bulan → MediaBox A4 landscape (841×595 pt); 12 bulan → MediaBox A3 landscape (1190×842 pt); tanpa permission → 403.
21. Total pecahan (Rev 10): sel Total di Unit / Total di Luar Unit di web berisi `pj-frac pj-totalfrac` (`2/3`, `0/3`; Unit B tanpa latihan → `–` untuk di unit dan `2` untuk luar); Export MD baris total menjadi `2/3 (67%) | 0/3 (0%)` dan `- | 2 (100%)`.
22. Penyebut luar (Rev 11): Total di Luar Unit = `hadir_pj_luar/(hadir_pj+hadir_pj_luar)` di web (`0/2`, `2/2`), MD (`2/3 (67%) | 0/2 (0%)`, `- | 2/2 (100%)`), dan PDF; data dev Kuttab 2026 → `28/35 (80%) | 17/45 (38%)`.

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

### 15.7 Rev 4 — Riwayat PJ unit (21 Des 2026)

| Item | Rencana (K26–K30) | Kenyataan |
|---|---|---|
| Tabel | `unit_pj_histories` (episode PJ per unit) | Migrasi `2026_12_21_000002_create_unit_pj_histories_table.php` dijalankan di dev |
| Model | `UnitPjHistory` + `episodesByUnit`, `pjIdAt`, `episodesForRange`, `recordChange`, `recordInitial` | Sesuai |
| Backfill | Artisan `pj-history:backfill` (idempotent, `--force`) | Dev: **19 unit diproses, 19 episode**, tidak ada pergantian PJ terdeteksi (sesuai data lokal) |
| Hook update | `UnitController::store/update` mencatat episode | Sesuai; bila belum ada riwayat, episode lama dibuat dari `pj_id` lama sebelum mencatat perubahan |
| Laporan | PJ per tanggal sesi; baris dipecah per PJ; modal per `pj_id`; luar = kehadiran di unit lain | Sesuai; angka laporan lokal tidak berubah (lihat di bawah) |
| Test | 3 test baru | **14 test lulus (213 assertions)** |

Verifikasi data dev:

| Cek | Hasil |
|---|---|
| Regresi angka (tanpa pergantian PJ) | Okt–Nov 2026 tetap: summary Okt 24/82, Nov 12/41, total 36/123; Kuttab 5/10 (71% / 67%) — identik dengan sebelum Rev 4 |
| Backfill | 19 episode untuk 19 unit (`initial` KALIDERES, `backfill_kontribusi` lainnya), tidak ada multi-episode |
| Simulasi ganti PJ (sementara di dev, lalu dikembalikan) | Kuttab dipecah 2 baris: Indah `(s.d. 14 Nov 2026)` Okt `3/5 5/5`, Nov `2/2 5/2`, total `5 (71%) / 10 (67%)`; Apriyanto `(sejak 15 Nov 2026)` Okt `–`, Nov `2` (di luar unit) — total `0 (-) / 2 (100%)`; klik sel → modal "PJ: Apriyanto (sejak 15 Nov 2026)", 0/0 latihan, 2 sesi di unit lain |
| Data dev dikembalikan | 19 episode, Kuttab 1 episode (`effective_to` null) seperti semula |

Catatan penerapan di production: `php artisan migrate --force`, lalu `php artisan pj-history:backfill`
(sekali; setelah itu perubahan PJ tercatat otomatis lewat form Unit). Tidak perlu cache reset
khusus. Bila `--force` dijalankan ulang setelah ada perubahan via form, riwayat `update_unit`
ikut ditimpa hasil backfill — gunakan hanya saat penyusunan awal.
Belum di-commit.

### 15.8 Rev 5 — Opsi A (luar = bukan PJ bertugas) + KALIDERES dikecualikan (21 Des 2026)

| Item | Rencana (K31–K32) | Kenyataan |
|---|---|---|
| Luar | `stats['coach_month_luar'][pj][bulan]` = sesi latihan di mana PJ hadir dan `onDuty ≠ dia`; bukan lagi `total − di unit` | Sesuai (`sessionStats()` + `buildReport()`) |
| Footer luar | Unik per PJ per bulan | Sesuai; `summary` dihitung dari `coach_month_luar` untuk PJ yang tampil sebagai baris |
| Modal | "Kehadiran PJ di Luar Unit" = sesi yang sama (filter `onDuty ≠ pj`), tanpa KALIDERES | Sesuai; label & teks kosong diperbarui |
| KALIDERES | `EXCLUDED_UNIT_IDS` + `reportUnits()`; tidak tampil, tidak dihitung, detail 403 | Sesuai; baris ke-19 (KALIDERES) hilang dari laporan |
| Test | 2 test baru | **16 test lulus (238 assertions)** |

Verifikasi dev (Oktober 2026):

| Cek | Hasil |
|---|---|
| Jumlah baris | 18 (KALIDERES tidak tampil) |
| Summary | hadir 24, luar **28** (sebelumnya 82 — KALIDERES 1 sesi × banyak PJ + dobel per baris hilang) |
| Apriyanto (PJ 3 unit) | MI NURUL YAKIN `2/4` luar **2**; SD KARAWACI 08 `1/3` luar **2**; SMK Ad Dakwah `0/0` luar **2** — hanya kehadiran di SDN Pegadungan 012 Pagi (2 sesi); kehadiran di KALIDERES (1 sesi) tidak dihitung lagi |
| Modal MI NURUL YAKIN Okt | "N sesi di luar unit" = 2, outsideRows = 2 (SDN Pegadungan 012 Pagi) — sama dengan sel |

Definisi final: "Di Luar Unit" = PJ hadir pada sesi latihan saat dia bukan PJ yang bertugas
pada tanggal sesi itu; PJ multi-unit tidak dihitung luar untuk kehadiran di unit yang juga ia
pimpin; footer menjumlah unik per PJ; KALIDERES tidak ditampilkan maupun dihitung.

### 15.9 Rev 6 — Export Gambar utuh + sort angka/persen (21 Des 2026)

| Item | Rencana (K33–K34) | Kenyataan |
|---|---|---|
| Export Gambar | Klon `#container-img-export` di kontainer `width:max-content`, `.table-responsive` klon `overflow:visible; width:max-content`, `html2canvas` dengan `width/height/windowWidth/windowHeight` ukuran penuh, scale 2 | Sesuai; klon `host.remove()` di `finally`, tombol dinormalisasi |
| Sort metrik | `metric=angka` atau `metric=persen` (default `angka`); `total_unit` → `hadir_pj`/`kehadiran_pct`; `total_luar` → `hadir_pj_luar`/`porsi_luar_pct`; null di bawah | Sesuai; `resolveSort()` mengembalikan `[key, direction, metric]`, view menerima `sortMetric` |
| Header | Tautan `angka` / `persen` di tiap kolom total; legenda panjang dihapus | Sesuai |
| Test | 1 test baru sort metrik | **17 test lulus (250 assertions)** |

Verifikasi dev/export (21 Des 2026):
- Rentang `2026-01`–`2026-12`, viewport 1440×1000: tabel di halaman lebar 2284 px (terpotong
  oleh `.table-responsive`); klon punya lebar **2358 px** CSS, **tinggi 1548 px** CSS.
  File PNG hasil export: **4716 × 3096 px** (2358×2 × 1548×2), seluruh 12 bulan + kolom
  `Total di Unit` / `Total di Luar Unit` + card persentase terlihat utuh (dicek visual).
  (Sebelum perbaikan: 3260 × 3808 px = klip di lebar ~1630 px CSS → bulan Agustus–Desember
  dan kolom total hilang.)
- `sort=total_unit&metric=persen&direction=desc` (Okt–Nov 2026): baris teratas SMK TI YPML
  `100%`, SMP Bangun Nusantara `83%`, Kuttab At Taqwa `71%`, dst; tautan aktif `persen`
  menuju `direction=asc`; header menampilkan `angka` / `persen` di kedua kolom total.

### 15.10 Rev 7 — Koreksi riwayat PJ manual: SDN Pegadungan 01 Pagi (21 Des 2026)

Masalah: setelah data prod ditarik ke dev, SDN Pegadungan 01 Pagi tampil **3 baris** di
laporan. Riwayat hasil backfill: Zaenal Arifin `2025-11-01`–`2026-02-28`, Zaenal Arifin
`2026-04-01`–`2026-04-30`, Ummul Ubaedillah `2026-05-01`–seterusnya.

Penyebab: kontribusi gantungan. Kontribusi `2026-03` dan `2026-05` (keduanya dibuat
`2026-08-22`) menandai `is_pj=1` Ummul Ubaedillah, padahal Maret–Mei 2026 masih masa
Zaenal Arifin (kontribusi Maret/April ditagihkan ke Ummul pada Juni; kontribusi
`2026-06` tidak ada). Backfill membaca `is_pj` per periode apa adanya → pola Z–U–Z–U.
Catatan: kontribusi `2026-05` juga punya baris Zaenal `is_pj=1` yang di-soft-delete
`2026-05-22`; hanya 2 unit yang punya >1 episode (Pegadungan 01 & SMP Kebudayaan).

Tindakan:
- Command baru `pj-history:set "<unit>" "YYYY-MM-DD=PJ" ...` → hapus riwayat unit lalu
  buat episode berurutan `source=manual` (`effective_to` = sehari sebelum episode
  berikutnya), sinkronkan `units.pj_id` ke PJ episode terakhir.
- `BackfillUnitPjHistoryCommand` melewati unit yang punya episode `manual` (termasuk saat
  `--force`; baris non-manual unit itu tidak dihapus).
- Dijalankan di dev: `php artisan pj-history:set "SDN Pegadungan 01 Pagi" "2025-11-01=Zaenal Arifin" "2026-06-01=Ummul Ubaedillah"` →
  Zaenal Arifin `2025-11-01`–`2026-05-31`, Ummul Ubaedillah `2026-06-01`–seterusnya.
  Hasil laporan Jan–Des 2026: **2 baris** (bukan 3); Maret 2026 kembali masuk baris
  Zaenal (total 1 latihan, hadir 0); Juni–Juli di baris Ummul.
- Test: **18 test lulus (277 assertions)**; untuk production jalankan perintah yang sama.

### 15.11 Rev 8 — Export Gambar: teks pill persentase ikut ter-export (21 Des 2026)

Gejala: hasil Export ke Gambar menampilkan pill hijau di bawah angka `Total di Unit` /
`Total di Luar Unit` dalam keadaan kosong — teks `75%` / `KEHADIRAN` / `PORSI LUAR` tidak
ikut ter-render. Header `Total di Unit`, `Total di Luar Unit`, dan tautan `angka | persen`
sudah ter-export normal.

Penyebab: html2canvas 1.4.1 tidak merender teks di dalam elemen `display: inline-flex;
flex-direction: column` (`.pj-pcard`). Pengujian pixel di halaman (klon export + hitung
piksel warna teks `#0f5132` di area pill) menunjukkan: default 0 piksel teks pill; setelah
pill diubah block → puluhan piksel teks (`75% KEHADIRAN`), dan ukuran pill 71×33 → 72px
lebar konsisten.

Perbaikan (di handler export, hanya pada klon): `.pj-pcard` → `display:block;
width:72px; margin:0 auto; text-align:center`, `.pj-pcard b, .pj-pcard small` →
`display:block`. Halaman asli tidak berubah.

Verifikasi: export Okt–Nov 2026 (1730×3506 px) dicek visual — baris 1 menampilkan
`75% KEHADIRAN` dan `45% PORSI LUAR`, baris 2 `100% KEHADIRAN` dan `33% PORSI LUAR`;
header total & `angka | persen` tetap ada.

### 15.12 Rev 9 — Export ke PDF (21 Des 2026)

| Item | Rencana (K37) | Kenyataan |
|---|---|---|
| Route | `GET report/pj-attendance-percentage/export-pdf` (nama `report.pj.attendance.percentage.export-pdf`) | Sesuai; tombol `Export ke PDF` (btn-danger) di samping Export ke MD, membawa periode/sort/metrik |
| Metode | `PjAttendanceReportController::exportPdf()` — `Pdf::loadView(...)`, otorisasi sama | Sesuai |
| View | `resources/views/pages/admin/attendance/report/pdf/pj-attendance-percentage-pdf.blade.php` | Sesuai; layout mandiri, header berwarna seperti halaman, `Total semua unit`, `Keterangan`, footer |
| Kertas | A4 landscape ≤ 6 bulan; A3 landscape > 6 bulan; font menyesuaikan | Sesuai |
| Test | 1 test baru + 403 export-pdf | **19 test lulus (287 assertions)** |

Verifikasi dev (21 Des 2026, data 22 unit, sort total_unit persen desc):
- Okt–Nov 2026: PDF 886.9 KB, **2 halaman A4 landscape** (841.9 × 595.3 pt); header tabel
  berulang di halaman 2; `Total semua unit` (39 / 27 / 31 / 27 / 70 / 54) dan `Keterangan`
  ada di halaman 2; x teks 15–827 pt (di dalam margin), footer di y ≈ 586 pt.
- Jan–Des 2026: PDF 901.3 KB, **1 halaman A3 landscape** (1190.6 × 841.9 pt); semua 12 bulan,
  `Total di Unit`/`Total di Luar Unit` + persentase, `Total semua unit`, `Keterangan`
  terbaca; x teks 15–1175 pt; dicek visual crop kiri-atas & kanan-atas tidak tumpang tindih.
- Nama file: `Presentase_Kehadiran_PJ_2026-10_2026-11.pdf` / `Presentase_Kehadiran_PJ_2026-01_2026-12.pdf`.

### 15.13 Rev 10 — Total di Unit / Luar Unit format kehadiran/total latihan (21 Des 2026)

- Web: sel total kini `<div class="pj-frac pj-totalfrac">` dengan `hadir_pj/total_latihan`
  (biru) dan `hadir_pj_luar/total_latihan` (oranye); `total_latihan = 0` → angka kehadiran
  saja bila > 0, selain itu `–` (dim); card persen (`kehadiran` / `porsi luar`) tetap di
  bawah pecahan. Class `.pj-bignum` tidak dipakai lagi (CSS dibiarkan).
- Export MD: `markdownTotalCell()` → `hadir/total (pct%)`; tanpa latihan → `-` (di) dan
  `2 (100%)` (luar); contoh baris: `| 1 | Kuttab At Taqwa | Indah Setya Wati | … | 6/8 (75%) | 5/8 (45%) |`.
- Export PDF: sel total menampilkan pecahan + persen di bawahnya; keterangan diperbarui.
- Test: **19 test lulus (291 assertions)**; verifikasi MD Okt–Nov: Kuttab `6/8 (75%) | 5/8 (45%)`
  dan MI Assanusiah `4/4 (100%) | 2/4 (33%)`; PDF Okt–Nov memuat sel pecahan (`1/1`, `4/4`, …).

### 15.14 Rev 11 — Penyebut Total di Luar Unit = total kehadiran PJ (21 Des 2026)

Klarifikasi pemilik proses: `35` pada Kuttab bukan total kehadiran PJ melainkan total latihan
unit, sehingga untuk **Total di Luar Unit** penyebutnya harus **total kehadiran PJ**
(`hadir_pj + hadir_pj_luar`) — selaras dengan card `porsi luar`.

- Web & PDF: sel Total di Luar Unit menjadi `hadir_pj_luar/(hadir_pj + hadir_pj_luar)`;
  bila total kehadiran PJ 0 → `–`. Total di Unit tetap `hadir_pj/total_latihan`.
- MD: `markdownTotalCell(hadir_pj_luar, hadir_pj + hadir_pj_luar, porsi_luar_pct)`.
- Verifikasi dev Kuttab At Taqwa Jan–Des 2026: `28/35 (80%) | 17/45 (38%)` (sebelumnya
  `17/35`); Unit A Nov: `2/3 (67%) | 0/2 (0%)`; Unit B: `- | 2/2 (100%)`.
- Test: **19 test lulus (291 assertions)**.
