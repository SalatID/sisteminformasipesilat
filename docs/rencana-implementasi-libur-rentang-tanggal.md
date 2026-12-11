# Rencana Implementasi: Input Libur Latihan per Rentang Tanggal (Opsi A)

> Status: **selesai diimplementasikan** (10 Desember 2026). Lihat §15 untuk hasil
> pelaksanaan dan `docs/evidence/libur-rentang-tanggal/` untuk bukti per fase.
> Disusun 10 Desember 2026 berdasarkan analisis `file:line` di sesi yang sama dan
> persetujuan pemilik proses atas **Opsi A**. Pemilik proses kemudian menyerahkan
> pelaksanaan seluruh fase ("implementasi semua fase"); keputusan yang belum dijawab
> diambil sesuai default yang direkomendasikan dan dicatat di §2.
> Dokumen terkait: `docs/rencana-implementasi-libur-via-balasan-wa.md`
> (jalur libur lewat balasan WhatsApp, memakai tabel & konvensi yang sama).
> Evidence: `docs/evidence/libur-rentang-tanggal/` (dibuat saat pelaksanaan).

## 1. Ringkasan

Saat ini libur latihan hanya bisa diinput **satu tanggal per submit** lewat modal
"Tambah Absensi" di *Manajemen Absensi → Absensi Pelatih*. Untuk libur semester atau
libur ramadhan, satu unit bisa libur sebulan penuh, sehingga operator membuka modal
4–9 kali per unit (sesuai jumlah hari jadwal latihan unit itu).

**Sekarang**

```
modal "Tambah Absensi"
  unit_id  [ ]   attendance_date [1 tanggal]   status [v]   reason [ ]
        │
        └─ POST attendance/coach  →  Attendance::create()      (routes/web.php:68)

libur 1 bulan 1 unit  =  4–9 kali submit
```

**Diinginkan**

```
modal "Tambah Absensi"
  mode ( ) Satu tanggal   (•) Rentang tanggal
  unit_id [ ]  start_date [ ]  end_date [ ]
  status [v] (hanya 3 status libur)   reason [ ]
  [x] hanya hari jadwal latihan unit (Sabtu)     ← default aktif
  preview: "akan dibuat 5 tanggal: 15, 22, 29 Des 2026; 5, 12 Jan 2027"
        │
        └─ POST attendance/coach/range → generate dari units.training_day
                                          → skip tanggal yang sudah ada
                                          → 1 submit = N baris libur
```

Yang dibuat **hanya baris libur** (`cancelled`, `school_holiday`, `ramadhan_break`) —
mode rentang **tidak boleh** membuat `training`, karena kehadiran pelatih menggerakkan
multiplier dan nominal kontribusi.

### Efek ke laporan lain (sudah diverifikasi, tidak berubah)

| Konsumen | Efek |
|---|---|
| `contributionReceiptUnit()` (`AttendanceController.php:515-536`) | **Nominal tidak bergeser.** `total_attendance` hanya naik untuk status `training`; baris libur cuma dicat di sel week |
| `MissingAttendanceCollector` (`:18-22`, `:99`) | Positif: unit yang libur berhenti muncul di pengingat "belum absensi" untuk tanggal itu |
| `SendAttendanceNotificationCommand` (`:196`) | Tidak ada notifikasi laporan; tetap tulis `is_notif_send = false` |
| Rekap unit bulanan (`monthly-unit.blade.php:97-107`) | Tanggal + badge + reason sudah dirender untuk non-training → **tanpa ubah view** |
| `attendancePercentageReport` (`:1086`) | Bulan libur penuh = 0 sesi, tidak ada pembagian nol |
| `ImportAttendanceCommand` (`:74-88`) | `updateOrCreate` per `(unit_id, attendance_date)` → laporan Google Sheets menimpa baris libur jadi `training` (self-healing) |

Karena itu **tidak ada perubahan skema database** dan tidak ada migrasi.

## 2. Keputusan pemilik proses

| # | Keputusan | Status | Tanggal |
|---|---|---|---|
| K1 | Memakai **Opsi A**: mode "Rentang tanggal" di modal Tambah Absensi yang sudah ada, **bukan** tabel overlay `attendance_holidays`. | disetujui | 10 Des 2026 |
| K2 | Tanggal libur digenerate dari `units.training_day` (hari jadwal unit), bukan semua hari kalender. Checkbox "hanya hari jadwal" default **aktif**; jika unit tidak punya `training_day`, fallback ke semua tanggal dalam rentang. | disetujui | 10 Des 2026 |
| K3 | Status pada mode rentang dibatasi `cancelled`, `school_holiday`, `ramadhan_break`. `training` ditolak di server **dan** dinonaktifkan di UI. | disetujui | 10 Des 2026 |
| K4 | Tanggal yang sudah punya baris absensi **dilewati, tidak ditimpa**; ringkasan hasil menyebutkan tanggal yang dilewati beserta alasannya. Baris `training` yang sudah punya `attendance_details` tidak boleh disentuh sama sekali. | disetujui | 10 Des 2026 |
| K5 | Fitur **undo** "Hapus Libur (Rentang)" ikut rilis ini: soft delete baris non-training dalam rentang. | diputuskan (auto) — mencegah input massal tanpa jalan koreksi | 10 Des 2026 |
| K6 | Satu `reason` per submit. Libur dengan alasan berbeda (mis. Libur Puasa lalu Libur Lebaran) = dua kali submit. Field "alasan sebelum/sesudah" tidak dibuat sekarang. | diputuskan (auto) — lingkup paling kecil, data existing juga dipisah per alasan | 10 Des 2026 |
| K7 | `dayOfWeeks()` dipindah menjadi **satu sumber** di `App\Models\Unit`, dan `MissingAttendanceCollector::dayOfWeeks()` mendelegasikan ke sana (perilaku collector wajib identik). | diputuskan (auto) — diimplementasikan, test collector lama hijau | 10 Des 2026 |
| K8 | Peringatan kontribusi stale hanya berupa **teks peringatan** di ringkasan hasil bila periode dalam rentang sudah punya baris `contributions`; tidak ada hitung ulang otomatis. | diputuskan (auto) — mengubah nominal yang mungkin sudah ditransfer harus keputusan bisnis | 10 Des 2026 |
| K9 | Rentang maksimum **62 hari** (2 bulan) per submit, untuk mencegah salah ketik tahun. | diputuskan (auto) — cukup untuk libur semester + ramadhan | 10 Des 2026 |
| K10 | Dropdown unit **tidak** difilter `is_active` (sama seperti mode satu tanggal sekarang); unit nonaktif tetap boleh ditandai libur. | diputuskan (auto) — menjaga perilaku lama, unit bisa nonaktif di tengah libur | 10 Des 2026 |
| K11 | Jalur **satu tanggal** (`store`) ikut dijaga: bila sudah ada baris non-deleted untuk unit + tanggal itu, input ditolak dengan pesan yang menunjuk tombol Edit. | diminta pemilik proses setelah pertanyaan "kalau single dulu lalu range, double gak?" | 11 Des 2026 |

K5–K10 diambil sebagai default saat pemilik proses menyerahkan pelaksanaan ("implementasi
semua fase"); tidak ada default yang diubah saat implementasi berjalan.

## 3. Ruang lingkup

### Termasuk

1. Route baru `POST attendance/coach/range` (`attendance.coach.range.store`) dan
   `POST attendance/coach/range/delete` (`attendance.coach.range.delete`).
2. `AttendanceController::storeRange()` + `::destroyRange()` + dua private helper
   (generate tanggal, susun ringkasan).
3. `Unit::dayOfWeeks()` (pindahan dari collector) + delegasi di collector.
4. Modal "Tambah Absensi": toggle mode, field rentang, checkbox hari jadwal, preview
   client-side, dan penjagaan status `training`.
5. Modal kecil "Hapus Libur (Rentang)".
6. Test: 1 unit test helper + 1 feature test rentang + tambahan regresi collector.
7. Bagian "Hasil pelaksanaan" di dokumen ini setelah fase 3.

### Tidak termasuk

1. **Opsi B** — halaman "Libur Massal" multi-unit (N unit × M tanggal). Dipisah karena
   butuh UI baru; dikerjakan setelah A terbukti dipakai.
2. **Opsi C** — tabel `attendance_holidays` periode/overlay. Ditolak pada analisis:
   menyentuh 6 reader + backfill 235 baris libur existing.
3. Hitung ulang kontribusi otomatis setelah libur massal (lihat K8).
4. Unique index `(unit_id, attendance_date)` — tidak bisa dipasang karena soft delete.
5. Perbaikan otorisasi jalur lama (`store`/`update` hanya dijaga `@can` di view).
6. Booking libur ke layar lain (kalender, jadwal notifikasi).

## 4. Temuan verifikasi (10 Des 2026)

| Temuan | Angka / Lokasi |
|---|---|
| Unit | **19** (18 aktif, 1 nonaktif), **0** unit tanpa `training_day` |
| Distribusi jadwal | 1 hari/pekan: **17** unit; 2 hari/pekan: **2** unit (`Tuesday,Saturday`, `Monday,Wednesday`) |
| Baris `attendances` aktif | **719**: `training` **484**, `ramadhan_break` **144**, `school_holiday` **51**, `cancelled` **40** → non-training **235** |
| Biaya input manual 1 bulan libur | 4–5 baris (unit 1 hari/pekan), **9 baris** (unit 2 hari/pekan, contoh `SMP/SMA/SMK Cengkareng 1` & `2` pada Mar 2026) |
| Ramadhan 2026 (16 Feb – 4 Apr) | **144** baris libur sudah ada; generator berbasis `training_day` untuk 19 unit menghasilkan **145** tanggal → aturan generate = konvensi input manual (selisih 1 baris) |
| Titik input libur sekarang | `resources/views/pages/admin/attendance/coach/list.blade.php:151-216` (modal), `AttendanceController.php:102-123` (`store`) |
| Cek duplikat di `store` | **tidak ada**; tabel `attendances` hanya punya PRIMARY (`2026_01_09_144400_attendances.php:14-28`) |
| Duplikat nyata di DB | **0**; 2 pasang di `KALIDERES` (2026-03-01, 03-08) adalah pasangan *soft-deleted + aktif* dari re-entry manual 26 Feb |
| Kolom wajib saat create | `report_maker_id` dan `created_by` **NOT NULL** (char(36)) → bulk wajib mengisi user id |
| Arti `report_maker_id` di data | **483** baris `training` → id **coach**; **235** baris libur → id **user** (semua non-training). Bulk harus konsisten dengan yang kedua (`auth()->id()`) |
| Helper hari yang bisa dipakai ulang | `MissingAttendanceCollector::dayOfWeeks()` (`MissingAttendanceCollector.php:124-141`), sudah paham nama Inggris & Indonesia |
| Permission | `attendance-coach_create` ada di tabel `permissions`; tombol modal dijaga `@can` di `list.blade.php:81` |
| Baseline uang (untuk uji regresi) | `contributions` aktif **56**, `contribution_details` **150**, Σ`total` = **14.218.500**, Σ`final_value` = **708,00**; periode 2025-11 … 2026-05; **tidak ada** kontribusi 2026-03 (bulan ramadhan) |
| Baris training yang punya detail | **478** dari 484 → 6 baris `training` tanpa detail, jadi aturan "jangan sentuh training" tetap harus jalan walau tanpa detail |

## 5. Skema database

### 5.1 Tidak ada perubahan skema

Fitur ini **hanya menulis baris baru** ke `attendances` yang strukturnya sudah ada.
Tidak ada migrasi, tidak ada kolom baru, tidak ada index baru.

Invariant yang dijaga:

1. `attendance_status` hanya 3 nilai libur pada jalur bulk (ditegakkan validasi
   `in:cancelled,school_holiday,ramadhan_break`).
2. Satu baris per `(unit_id, attendance_date)` di antara baris non-deleted — ditegakkan
   di application layer (`whereNull('deleted_at')`), bukan constraint DB.
3. `is_notif_send = false` untuk setiap baris yang dibuat jalur ini.
4. `report_maker_id` = `created_by` = `auth()->id()` (user), mengikuti 235 baris libur
   existing.

## 6. Struktur file

### 6.1 File baru

| File | Isi |
|---|---|
| `tests/Concerns/UsesAttendanceRangeDatabase.php` | Trait DB uji (pola `UsesTsVariantDatabase`): koneksi sendiri, tabel minimal `units`, `attendances`, `attendance_details`, `users`; `users` tidak di-drop |
| `tests/Feature/AttendanceRangeHolidayTest.php` | 7 skenario di §10 |
| `tests/Unit/Support/UnitTrainingDayTest.php` | `Unit::dayOfWeeks()`: Inggris, Indonesia, campuran, null, sampah |

### 6.2 File yang diubah

| File | Perubahan |
|---|---|
| `routes/web.php` | 2 route baru setelah baris 70 (`attendance/coach/range`, `attendance/coach/range/delete`) |
| `app/Http/Controllers/AttendanceController.php` | `storeRange()`, `destroyRange()`, `holidayDates()`, `summarizeRange()`; tidak menyentuh `store()`, `update()`, `destroy()` |
| `app/Models/Unit.php` | `DAY_NAMES` + `public static function dayOfWeeks(?string $trainingDay): array` |
| `app/Services/Notification/MissingAttendanceCollector.php` | `dayOfWeeks()` jadi delegasi satu baris ke `Unit::dayOfWeeks()`; `DAY_NAMES` dihapus dari sini |
| `resources/views/pages/admin/attendance/coach/list.blade.php` | Toggle mode + field rentang + preview di modal existing; modal "Hapus Libur (Rentang)"; `data-training-day` pada `<option>` unit |
| `docs/rencana-implementasi-libur-rentang-tanggal.md` | Bagian "Hasil pelaksanaan" (§15) diisi saat fase 3 |

### 6.3 Yang **tidak** disentuh

- `store()` / `update()` / `destroy()` (jalur satu tanggal) — markup modal boleh berubah,
  tapi perilaku POST-nya wajib identik.
- `monthly-unit.blade.php`, `attendance-percentage.blade.php`, `contribution-unit.blade.php`,
  `contribution-history.blade.php`.
- `ImportAttendanceCommand`, `SendAttendanceNotificationCommand`, `HolidayFlagService`.
- Tabel `attendances` dan semua migrasi.

## 7. Alur / aturan bisnis

### 7.1 Alur pengguna

1. Absensi Pelatih → **Tambah Absensi** → pilih mode **Rentang tanggal**.
2. Pilih unit → label checkbox berubah otomatis, mis. "Hanya hari jadwal: Selasa, Sabtu".
3. Isi `start_date` dan `end_date`, pilih status libur, isi `reason`.
4. Preview langsung ("Akan dibuat 5 tanggal: …"), tombol **Save** nonaktif bila status
   masih `training` atau rentang tidak valid.
5. Submit → redirect balik dengan ringkasan: jumlah dibuat, tanggal dilewati + alasannya,
   dan peringatan bila periode itu sudah punya kontribusi.
6. Salah input → **Hapus Libur (Rentang)** (unit + rentang) → soft delete baris libur di
   rentang itu; baris `training` tidak tersentuh.

### 7.2 Validasi server (`storeRange`)

```php
'unit_id'           => 'required|uuid|exists:units,id',
'start_date'        => 'required|date',
'end_date'          => 'required|date|after_or_equal:start_date',
'attendance_status' => 'required|in:cancelled,school_holiday,ramadhan_break',
'reason'            => 'required|string|max:255',
'only_training_days'=> 'nullable|boolean',
```

Tambahan di method (bukan rule string, supaya pesan lebih jelas):

- `start_date->diffInDays(end_date) <= 62`, selain itu redirect dengan
  `"Rentang maksimum 62 hari (2 bulan)"`.
- `abort_unless(auth()->user()->can('attendance-coach_create'), 403)`.

### 7.3 Pembangkitan tanggal

```php
private function holidayDates(Unit $unit, Carbon $start, Carbon $end, bool $onlyTraining): array
{
    $dows = $onlyTraining ? Unit::dayOfWeeks($unit->training_day) : [];  // [] = semua hari
    $dates = [];
    for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
        if ($dows !== [] && ! in_array($d->dayOfWeek, $dows, true)) {
            continue;
        }
        $dates[] = $d->toDateString();
    }
    return $dates;
}
```

`$dows === []` terjadi hanya bila unit tanpa `training_day` (0 unit saat ini) atau
checkbox dimatikan — keduanya berarti "semua tanggal dalam rentang" (K2).

### 7.4 Kebijakan konflik (K4)

Satu query ambil baris existing untuk `unit + rentang`:

```php
$existing = Attendance::where('unit_id', $unit->id)
    ->whereBetween('attendance_date', [$start, $end])
    ->whereNull('deleted_at')
    ->get(['attendance_date', 'attendance_status'])
    ->keyBy(fn ($r) => optional($r->attendance_date)->toDateString() ?: (string) $r->attendance_date);
```

| Tanggal hasil generate | Kondisi DB | Aksi |
|---|---|---|
| ada | ada baris `training` (dengan/tanpa detail) | **skip** + label `conflict_training` ("sudah ada laporan latihan") |
| ada | ada baris libur (status apa pun) | **skip** + label `already_holiday` ("sudah ada libur") |
| ada | tidak ada baris (atau hanya soft-deleted) | **insert** |

Insert memakai `Attendance::create([...])` di dalam satu `DB::transaction` (maks ~18
baris per submit; tidak perlu `insert()` massal) dengan:

```php
'attendance_status' => $data['attendance_status'],
'attendance_date'   => $date,
'reason'            => $data['reason'],
'new_member_cnt'    => 0,
'old_member_cnt'    => 0,
'report_maker_id'   => auth()->id(),
'created_by'        => auth()->id(),
'is_notif_send'     => false,
```

### 7.5 Ringkasan hasil (kontrak respons)

```php
[
  'created'  => 5,
  'dates'    => ['2026-12-15', ...],
  'skipped'  => [
      ['date' => '2026-02-07', 'reason' => 'conflict_training'],
      ['date' => '2026-02-14', 'reason' => 'already_holiday'],
  ],
  'warning'  => 'Kontribusi periode 2026-02 sudah ada; nominal tidak dihitung ulang.',
]
```

Flash message contoh:

> Libur dibuat untuk 5 tanggal: 15, 22, 29 Des 2026; 5, 12 Jan 2027. 2 dilewati:
> 7 Feb (sudah ada laporan latihan), 14 Feb (sudah ada laporan latihan).

### 7.6 Undo (`destroyRange`)

Validasi sama tanpa `reason`/`attendance_status`; menghapus (soft delete) hanya baris
`attendance_status != 'training'` pada `unit + rentang`, mengisi `deleted_by`, dan
mengembalikan jumlah baris yang dihapus. Baris `training` **tidak pernah** dihapus jalur
ini.

### 7.7 UI/JS

- Radio `attendance_mode` (`single`/`range`); grup field non-aktif diberi `disabled`
  supaya tidak tersubmit.
- `form.action` di-switch antara `attendance.coach.store` dan `attendance.coach.range.store`.
- Id input rentang adalah `range_start_date` / `range_end_date` (bukan `start_date`/`end_date`)
  karena form filter di halaman yang sama sudah memakai id tersebut — lihat deviasi **D1** di §15.3.
- Preview menghitung tanggal di browser dari `data-training-day` pada `<option>` unit +
  checkbox; server tetap sumber kebenaran.
- Bila mode `range` dan status `training` dipilih: kotak peringatan + tombol Save disabled.

## 8. Contoh perhitungan (angka nyata dari DB)

### Contoh 1 — pembuatan baru

`SDN Kalideres 05` (`training_day = Tuesday`), rentang **15 Des 2026 – 15 Jan 2027**,
status `school_holiday`, reason `Libur Semester`.

| | |
|---|---|
| Baris existing di rentang | **0** |
| Tanggal hasil generate (Selasa) | 15, 22, 29 Des 2026; 5, 12 Jan 2027 → **5** |
| Dibuat | **5** |
| Dilewati | 0 |

### Contoh 2 — rentang yang menabrak data existing (data asli)

`MI NURUL YAKIN` (`training_day = Saturday`), rentang **1 Feb – 31 Mar 2026**,
status `ramadhan_break`, reason `Libur Puasa`.

| Tanggal | Kondisi DB | Aksi |
|---|---|---|
| 2026-02-07 | `training` | skip (`conflict_training`) |
| 2026-02-14 | `training` | skip (`conflict_training`) |
| 2026-02-21, 02-28 | `ramadhan_break` | skip (`already_holiday`) |
| 2026-03-07, 03-14, 03-21, 03-28 | `ramadhan_break` | skip (`already_holiday`) |

Hasil: 8 tanggal generate, **0 dibuat, 8 dilewati**. Ini skenario yang harus tetap
aman: total baris unit itu tidak bertambah dan dua baris `training` tidak berubah.

### Contoh 3 — skala ramadhan (justifikasi fitur)

16 Feb – 4 Apr 2026, seluruh 19 unit:

| | |
|---|---|
| Tanggal per unit | 6–7 (unit 1 hari/pekan), **14** (unit 2 hari/pekan) |
| Total tanggal generate | **145** |
| Baris `ramadhan_break` sudah ada di DB pada rentang itu | **144** |
| Submit manual yang dibutuhkan hari ini | **19** (satu per unit) — masing-masing 6–14 kali buka modal |
| Submit dengan fitur ini | **19** (satu per unit) — masing-masing **1** submit |

Selisih 145 vs 144 membuktikan aturan generate cocok dengan konvensi manual yang sudah
dipakai, bukan aturan baru.

## 9. Urutan penerapan & rollback

Tidak ada migrasi.

1. `Unit::dayOfWeeks()` + delegasi collector → jalankan `php artisan test --filter=MissingAttendanceCollector`
   (harus tetap hijau sebelum lanjut).
2. Route + `storeRange()`/`destroyRange()` + helper.
3. View + JS modal.
4. Test baru, `php artisan view:clear && php artisan view:cache`.
5. Deploy = 1 commit (route, controller, model, service, view, test, dokumen).

Rollback: `git revert` commit itu. Baris libur yang sudah dibuat tetap valid dan bisa
dihapus lewat tombol undo atau modal edit per baris; tidak ada state setengah jadi.

## 10. Rencana pengujian

### Unit

1. `Unit::dayOfWeeks('Saturday')` → `[6]`; `'Tuesday,Saturday'` → `[2,6]`;
   `'Senin, Rabu'` → `[1,3]`; `null`/`''`/`'Hari Libur'` → `[]`.
2. `MissingAttendanceCollector::dayOfWeeks()` tetap menghasilkan output identik
   (test lama lulus tanpa diubah).

### Feature (`AttendanceRangeHolidayTest`)

1. Unit `Saturday`, rentang 1–31 Des 2026 → 5 baris, semuanya hari Sabtu,
   `attendance_status` sesuai input.
2. Tanggal yang sudah ada baris libur → dilewati, jumlah `created` berkurang,
   tidak ada baris dobel.
3. Tanggal yang sudah ada baris `training` + `attendance_details` → tidak berubah
   (status & jumlah detail sama), dilaporkan `conflict_training`.
4. `attendance_status = training` → ditolak, 0 baris dibuat.
5. `end_date < start_date` → invalid; rentang 63 hari → ditolak.
6. Baris hasil bulk: `is_notif_send = false`, `report_maker_id = created_by = user id`,
   `new_member_cnt = old_member_cnt = 0`.
7. Undo: hanya baris non-training di rentang yang ter-soft-delete; baris `training` dan
   baris libur di luar rentang tetap ada.

### Integrasi

1. Rekap unit bulanan (`GET report/unit-attendance?month=12&year=2026`) menampilkan
   tanggal + badge libur hasil bulk tanpa ubah view.
2. `MissingAttendanceCollector::collect()` untuk unit yang seluruh sesinya libur →
   tidak mengembalikan item untuk tanggal tersebut.
3. Peringatan kontribusi stale muncul saat rentang mencakup periode yang punya baris
   `contributions` (mis. 2026-02).

### Regresi (gate uang)

1. Checksum sebelum vs sesudah bulk libur pada `contribution_details`:
   `count = 150`, `Σtotal = 14.218.500`, `Σfinal_value = 708,00` → **identik**.
2. `contributionReceiptUnit()` untuk unit + bulan yang sama menghasilkan nominal yang sama
   sebelum dan sesudah libur massal (libur tidak mengubah uang).
3. Jalur lama (tambah satu tanggal, edit, hapus, sync import) tetap berjalan.
4. `php artisan test` — seluruh suite hijau, atau daftar kegagalan yang sudah ada
   sebelumnya disebutkan eksplisit di evidence.

## 11. Fase pelaksanaan

| Fase | Isi | Timebox |
|---|---|---|
| 1 | Backend: `Unit::dayOfWeeks()`, route, `storeRange()`, `destroyRange()`, helper, ringkasan; unit test | 1 hari kerja (11 Des 2026) |
| 2 | UI: toggle mode, field rentang, checkbox hari jadwal, preview, modal undo; `view:cache` | 1 hari kerja (12 Des 2026) |
| 3 | Feature test, verifikasi integrasi + checksum uang, evidence, isi §15 | 0,5 hari kerja (12–13 Des 2026) |

## 12. Validasi fase dengan SMART

| Huruf | Arti dalam proyek ini |
|---|---|
| **S** — Specific | Deliverable konkret: route, method controller, helper model, perubahan view, test. |
| **M** — Measurable | Bukti terukur: jumlah test lulus, jumlah baris dibuat/dilewati, checksum uang, output `view:cache`. |
| **A** — Achievable | Semua dependensi sudah ada: `training_day` terisi, `dayOfWeeks()` tersedia, MySQL `sip`/`sip_testing`, PHPUnit terpasang. |
| **R** — Relevant | Mengurangi input libur panjang dari 6–14 submit jadi 1 submit per unit, tanpa mengubah nominal kontribusi. |
| **T** — Time-bound | Timebox 2,5 hari kerja (11–13 Des 2026), dapat digeser. |

| Fase | Timebox | Gate utama | Bukti |
|---|---|---|---|
| 1 | 1 hari (11 Des 2026) | Unit test `Unit::dayOfWeeks` + collector lulus; `storeRange` membuat baris benar di `sip_testing` | `docs/evidence/libur-rentang-tanggal/fase-1.txt` |
| 2 | 1 hari (12 Des 2026) | `view:cache` sukses; modal single-date lama masih bisa submit 1 baris; preview menghitung 5 tanggal untuk contoh 1 | `docs/evidence/libur-rentang-tanggal/fase-2.txt` |
| 3 | 0,5 hari (12–13 Des 2026) | 10 feature test + 6 unit test lulus; checksum uang identik; suite 406 test hijau | `docs/evidence/libur-rentang-tanggal/fase-3.txt` |

### 12.1 Fase 1 — Backend rentang

| Aspek | Kriteria |
|---|---|
| **S** | `Unit::dayOfWeeks()`, `MissingAttendanceCollector` delegasi, 2 route, `storeRange()`, `destroyRange()`, `holidayDates()`, `summarizeRange()`. |
| **M** | Unit test helper ≥ 5 asersi; build 5 tanggal dari SDN Kalideres 05 (15 Des 2026 – 15 Jan 2027) = 5 baris; skip 8 tanggal untuk contoh 2. |
| **A** | `training_day` terisi di 19 unit; helper parser sudah terbukti dipakai collector. |
| **R** | Semua reader (`contributionReceiptUnit`, collector, rekap, notifikasi) langsung bekerja dengan baris per tanggal. |
| **T** | **1 hari kerja** (11 Des 2026). |

**Gate lulus:** test fase 1 hijau + ringkasan JSON tercatat di evidence, ditinjau pemilik proses.

### 12.2 Fase 2 — UI modal

| Aspek | Kriteria |
|---|---|
| **S** | Toggle mode, `#rangeGroup`, checkbox hari jadwal, preview, modal undo, `data-training-day`. |
| **M** | `php artisan view:cache` sukses; submit single-date tetap 1 baris; preview menampilkan 5 tanggal pada contoh 1; Save disabled saat status `training`. |
| **A** | Modal existing (AdminLTE + jQuery) sudah ada; tidak perlu library baru. |
| **R** | Tanpa UI ini fitur tidak bisa dipakai operator. |
| **T** | **1 hari kerja** (12 Des 2026). |

**Gate lulus:** screenshot/preview HTML modal (mode single & range) disimpan di evidence,
jalur lama terbukti tidak berubah.

### 12.3 Fase 3 — Verifikasi & dokumentasi

| Aspek | Kriteria |
|---|---|
| **S** | `AttendanceRangeHolidayTest` (7 skenario), verifikasi integrasi, checksum, §15 diisi. |
| **M** | 10/10 test fase hijau + 6 unit test; `count = 150`, `Σtotal = 14.218.500`, `Σfinal_value = 708,00` identik; suite penuh hijau. |
| **A** | DB `sip_testing` + MySQL lokal berjalan (start dulu, lihat §13). |
| **R** | Bukti bahwa fitur tidak menggeser uang dan tidak memecah laporan. |
| **T** | **0,5 hari kerja** (12–13 Des 2026). |

**Gate lulus:** semua angka checksum sama dengan baseline §4 dan tercatat di
`docs/evidence/libur-rentang-tanggal/fase-3.txt`.

## 13. Risiko & mitigasi

| Risiko | Mitigasi |
|---|---|
| Rentang keliru tahun (mis. 2026 vs 2027) membuat ratusan baris libur | Preview wajib + batas 62 hari + ringkasan tanggal hasil; undo tersedia (K5) |
| Baris `training` tertimpa libur → kehadiran pelatih hilang → uang berubah | Konflik `training` selalu di-skip (K4), ditegakkan test 3 |
| Status `training` dipakai di mode rentang untuk menggelembungkan kehadiran | Ditolak di validasi server + tombol disabled di UI (K3), ditegakkan test 4 |
| Baris dobel karena submit dua kali | Query existing per `whereNull('deleted_at')`; submit kedua menghasilkan `created = 0` |
| Kontribusi periode itu sudah dibuat → nominal stale | Peringatan eksplisit di ringkasan (K8); operator menghitung ulang lewat menu kontribusi |
| Pemindahan `dayOfWeeks()` memecah collector | Delegasi 1 baris + test collector lama wajib hijau sebelum lanjut fase 2 |
| MySQL lokal mati saat test (`PDOException 2002`) | Nyalakan Laragon `mysqld` sebelum suite; kegagalan koneksi bukan regresi |
| Unit nonaktif ditandai libur | Diizinkan sesuai K10; tetap tercatat di DB dengan pelaku aksi |
| `report_maker_id` mencampur coach-id dan user-id | Bulk konsisten dengan 235 baris libur existing (`auth()->id()`); relasi `reportMaker()` tetap menampilkan kosong untuk baris libur — kondisi lama, bukan regresi |

## 14. Item terbuka

1. **Alasan ganda dalam satu rentang** ("Libur Puasa" lalu "Libur Lebaran") — usulan:
   dua kali submit (K6). Kalau terlalu merepotkan, alternatifnya field
   `reason` sebelum/sesudah tanggal + satu tanggal pemisah.
2. **Multi-unit (Opsi B)** — kapan perlu? Kalau libur sekolah sistemik lintas unit
   (ramadhan), 19 submit masih terasa; Opsi B memangkas jadi 1 submit.
3. **Hitung ulang kontribusi otomatis** setelah libur massal pada periode yang sudah
   terkunci — perlu keputusan bisnis karena mengubah angka yang mungkin sudah ditransfer.
4. **Filter unit aktif** di dropdown (sekarang tidak difilter).
5. **Unique index** — tidak bisa dengan soft delete; kalau suatu saat butuh, alternatifnya
   kolom generated `deleted_key` + unique composite.
6. **Otorisasi jalur lama** — `store`/`update` hanya dijaga `@can` di view; kalau ingin
   diperketat, lakukan terpisah.

## 15. Hasil pelaksanaan

> Dilaksanakan 10 Desember 2026 (fase 1–3 dalam satu sesi). Bukti: `fase-1.txt`,
> `fase-2.txt` (+ `fase-2-modal-range.png`), `fase-3.txt`.

### 15.1 Rencana vs kenyataan per fase

| Fase | Rencana | Kenyataan | Status |
|---|---|---|---|
| 1 — Backend | `Unit::dayOfWeeks()`, delegasi collector, 2 route, `storeRange`/`destroyRange`, helper | Sesuai. Tambahan kecil: `Unit::trainingDayLabel()` (label "Selasa, Sabtu" untuk UI) | lulus |
| 2 — UI | Toggle mode, field rentang, checkbox jadwal, preview, modal undo | Sesuai. Ditambah sinkronisasi class `active` pada tombol toggle | lulus |
| 3 — Verifikasi | 7 feature test + unit test + integrasi + checksum | **10** feature test + 6 unit test, integrasi transaksi/rollback, checksum identik | lulus |

### 15.2 File yang benar-benar berubah

| File | Perubahan |
|---|---|
| `app/Models/Unit.php` | `DAY_NAMES`, `dayOfWeeks()`, `trainingDayLabel()` |
| `app/Services/Notification/MissingAttendanceCollector.php` | `dayOfWeeks()` → delegasi satu baris; konstanta `DAY_NAMES` dihapus |
| `app/Http/Controllers/AttendanceController.php` | 2 konstanta, `storeRange()`, `destroyRange()`, `holidayDates()`, `summarizeRange()`, `periodsInRange()`, `rangeLabel()`; `use App\Models\Unit` |
| `routes/web.php` | 2 route POST (`attendance.coach.range.store`, `attendance.coach.range.delete`) |
| `resources/views/pages/admin/attendance/coach/list.blade.php` | Tombol "Hapus Libur (Rentang)", modal mode rentang, modal undo, JS preview & guard |
| `tests/Concerns/UsesAttendanceRangeDatabase.php` | **baru** — DB uji `sip_testing` + tabel minimal + permission Spatie |
| `tests/Feature/AttendanceRangeHolidayTest.php` | **baru** — 10 test |
| `tests/Unit/Support/UnitTrainingDayTest.php` | **baru** — 6 test |
| `docs/rencana-implementasi-libur-rentang-tanggal.md`, `docs/evidence/libur-rentang-tanggal/*` | dokumen & bukti |

Tidak ada migrasi, tidak ada perubahan skema, tidak ada tabel baru.

### 15.3 Deviasi dari rencana

| # | Deviasi | Alasan |
|---|---|---|
| D1 | `id` input rentang menjadi `range_start_date` / `range_end_date` (bukan `start_date`/`end_date` seperti di §7.7) | Ditemukan saat uji browser: form filter di atas tabel sudah memakai `id="start_date"`/`id="end_date"`, sehingga selector JS menunjuk input yang salah dan submit gagal validasi. `name` tetap `start_date`/`end_date`, jadi kontrak controller tidak berubah |
| D2 | Test fitur menjadi **10**, bukan 7 | Tambahan: contoh dokumen (5 tanggal Selasa), peringatan kontribusi stale, dan regresi jalur satu tanggal lama — tiga skenario yang di rencana hanya ada di daftar §10/§4 |
| D3 | Ada helper tambahan `Unit::trainingDayLabel()` dan `rangeLabel()` | Label hari untuk UI dan format rentang pada flash message; kecil dan tanpa efek ke aturan bisnis |
| D4 | JS menyinkronkan class `active` tombol toggle | Plugin bootstrap hanya menggeser highlight saat tombol diklik; reset modal dan perubahan programatik meninggalkan highlight di tombol salah |
| D5 | Trait uji membuat tabel permission Spatie sendiri | Route baru dijaga `$user->can('attendance-coach_create')`; tanpa tabel itu `can()` melempar exception |

### 15.4 Angka akhir (bukti)

| Metrik | Baseline | Sesudah | Hasil |
|---|---|---|---|
| `contributions` / `contribution_details` aktif | 56 / 150 | 56 / 150 | identik |
| Σ`total` / Σ`final_value` | 14.218.500 / 708,00 | 14.218.500 / 708,00 | identik |
| `attendances` aktif (training/cancelled/school/ramadhan) | 719 (484/40/51/144) | 719 (484/40/51/144) | identik |
| Test suite | tidak diukur sebelum perubahan | **406 lulus** (1307 asersi), termasuk 16 test baru fitur ini | baseline lama tidak diukur, jadi tidak diklaim identik |

### 15.5 Catatan operasional

- Input rentang **tidak** membuat baris `training`; UI memblokir dan server menolak.
- Baris yang sudah ada selalu **dilewati**; undo hanya menyentuh baris libur.
- Setelah libur massal pada periode yang kontribusinya sudah dibuat, nominal **tidak**
  dihitung ulang — muncul peringatan di flash message (K8).
- Respons yang mungkin muncul saat submit: "Tidak ada baris baru …" (semua tanggal sudah
  ada), "N dilewati: … (sudah ada laporan latihan / sudah ada libur)", dan
  "Perhatian: kontribusi periode YYYY-MM sudah ada …".

## 16. Perbaikan pasca-rilis — guard duplikat jalur satu tanggal

> 11 Desember 2026. Bukti: `docs/evidence/libur-rentang-tanggal/guard-duplikat-single.txt`.
> Memenuhi K11.

**Masalah.** Setelah fitur rentang rilis, arah inputnya tidak simetris:

| Arah input | Sebelum perbaikan |
|---|---|
| single dulu → lalu range | aman; tanggal existing **dilewati** (`storeRange` memfilter `whereNull('deleted_at')`) |
| range dulu → lalu **single** | **dobel** — `store()` tidak punya cek duplikat, tabel tidak punya unique index |
| single → single (tanggal sama) | **dobel**, karena alasan yang sama |

Akibat dobel: tanggal muncul dua kali di sel week rekap bulanan; nominal kontribusi tidak
terpengaruh (hanya `training` yang dihitung), tetapi data jadi kotor dan rawan salah tafsir.

**Perbaikan.** `AttendanceController::store()` sekarang, setelah validasi:

1. menormalkan `attendance_date` ke `Y-m-d`;
2. mencari baris `unit_id` + tanggal itu yang `deleted_at IS NULL`;
3. bila ada → redirect dengan `error => true` dan pesan:
   "Absensi <unit> tanggal <d M Y> sudah ada (status: <label>). Gunakan tombol Edit pada
   baris tersebut untuk mengubahnya." — **tidak** menimpa baris lama.

Baris yang sudah di-soft-delete tidak menghalangi input baru, sehingga alur undo → input
ulang tetap jalan.

**Batasan yang masih ada.** Tanpa unique index di database (tidak mungkin dengan soft delete),
dua submit bersamaan dalam milidetik yang sama secara teori masih bisa lolos. Praktiknya
form ini dipakai satu operator per unit; risiko diterima dan dicatat di §14.

**Test yang ditambahkan** (`tests/Feature/AttendanceRangeHolidayTest.php`):

- `test_single_tanggal_yang_sudah_ada_ditolak` — single → single, baris tetap 1, status lama utuh.
- `test_single_tanggal_setelah_libur_massal_ditolak` — range → single, baris tetap 4.
- `test_single_tanggal_boleh_dibuat_lagi_setelah_baris_lama_dihapus` — soft-deleted tidak memblokir.
