# Rencana Implementasi: Varian Tingkatan Sabuk (ST A / ST B) untuk Kontribusi Latihan

> Status: **selesai diimplementasikan** (4 Desember 2026). Lihat §15 untuk hasil
> pelaksanaan dan `docs/evidence/varian-ts/` untuk bukti per fase.
> Disusun 4 Desember 2026 berdasarkan diskusi dengan pemilik proses.
> Dokumen terkait: `docs/rencana-implementasi-media-dokumentasi-latihan.md`.
> Evidence: `docs/evidence/varian-ts/` (dibuat saat pelaksanaan).

## 1. Ringkasan

Tingkatan **Satria Taruna (ST)** perlu dibedakan menjadi **ST A** dan **ST B**,
tetapi **hanya untuk perhitungan uang kontribusi latihan**. Dari sisi tingkatan
sabuk, ST tetap **satu** jenjang dengan sequence yang sama (`ts_seq = 4`).

Kondisi sekarang: `ts` menyimpan `multiplier` per jenjang, dan coach terhubung
ke satu baris `ts`:

```
ts         : Pratama(0) Pratama(0) Pratama(0) ST(1) SM(2) SU(3) PMT(4) ...
coachs.ts_id -> ts
```

Yang diinginkan:

```
ts                  : ... ST (seq 4, tanpa multiplier) SM (seq 5) ...
ts_variants         : ST/A = 1.00    ST/B = 0.50    SM/DEF = 2.00 ...
coachs.ts_variant_id -> ts_variants
```

Karena A = **1.00** sama dengan multiplier ST yang berlaku sekarang, penetapan
seluruh coach ST yang ada ke **ST A** tidak mengubah nominal sepeser pun, dan
tidak ada periode lama yang perlu dihitung ulang.

Pengaruh ke laporan: **tidak ada**. Semua laporan, klasifikasi dashboard
(`ts_seq > 4` = Pelatih, `<= 4` = Asisten Pelatih), filter "Tanpa ST"
(`ts_seq >= 5`), dropdown UKT, dan pendaftaran member tetap memakai `ts` dan
tetap melihat "ST" sebagai satu jenjang, dan **tanda terima kontribusi juga
tetap mencetak `ST`** — pembeda A/B hanya terlihat pada kolom *multiplier*
(1.00 vs 0.50), bukan pada label tingkatan.

## 2. Keputusan pemilik proses

| # | Keputusan | Tanggal |
|---|---|---|
| K1 | ST dipecah menjadi **ST A** dan **ST B** hanya untuk perhitungan kontribusi; master `ts` tetap satu baris ST. | 4 Des 2026 |
| K2 | A/B disimpan sebagai **tabel baru `ts_variants`** + kolom `coachs.ts_variant_id`. | 4 Des 2026 |
| K3 | **Seluruh** multiplier pindah dari `ts` ke `ts_variants`; kolom `ts.multiplier` dihapus. | 4 Des 2026 |
| K4 | Tarif: **ST A = 1.00**, **ST B = 0.50**. Jenjang lain memakai satu varian `DEF` dengan nilai multiplier yang berlaku sekarang. | 4 Des 2026 |
| K5 | Seluruh **22 coach ST** yang ada langsung menjadi **ST A**. | 4 Des 2026 |
| K6 | Periode kontribusi yang sudah dihitung **tidak dihitung ulang**; snapshot di `contribution_details` tetap menjadi acuan. | 4 Des 2026 |
| K7 | `ts_seq` ST A dan ST B **sama** (= 4). Sequence tetap milik `ts`, bukan milik varian. | 4 Des 2026 |
| K8 | Varian **wajib** dipilih untuk setiap coach (kolom `NOT NULL` setelah backfill); tidak ada lagi fallback diam-diam ke `1`. | 4 Des 2026 |
| K9 | Member tidak memakai varian (kontribusi hanya dihitung untuk coach). | 4 Des 2026 |
| K10 | `contribution_details` **tidak** menambah kolom kode varian; kolom `multiplier` yang sudah ada (snapshot) dianggap cukup membedakan A dan B. | 4 Des 2026 |
| K11 | Tanda terima kontribusi tetap mencetak alias `ST`; perbedaan A/B hanya tampak pada kolom multiplier yang ditampilkan 2 desimal. | 4 Des 2026 |

## 3. Ruang lingkup

### Termasuk

1. Tabel `ts_variants` + relasi ke `coachs`.
2. Pemindahan seluruh multiplier dari `ts` ke `ts_variants`, penghapusan kolom
   `ts.multiplier`.
3. Backfill 45 coach aktif ke varian masing-masing (22 → ST A).
4. Form tambah/edit coach: pemilihan varian yang bergantung pada jenjang.
5. Perbaikan perhitungan: `(int)` → `(float)` pada multiplier.
6. Tanda terima kontribusi: kolom multiplier dan *Nilai Akhir* ditampilkan
   2 desimal (label tingkatan tetap `ST`).
7. Seeder yang konsisten dengan skema baru.

### Tidak termasuk

1. Perubahan pada `ts_seq`, klasifikasi dashboard, filter "Tanpa ST", UKT/exam,
   dan form pendaftaran member.
2. Perhitungan ulang kontribusi periode lampau.
3. UI master data `ts`/`ts_variants` (tetap diisi lewat migration/seeder,
   sama seperti `ts` sekarang).
4. Perbaikan bug lama: cabang *preview* kontribusi
   (`AttendanceController:822-830`) mengabaikan filter `tanpa_st` dan
   `tanpa_ketua` padahal cabang data tersimpan menerapkannya. Dibahas terpisah
   agar lingkup dokumen ini tetap sempit.

## 4. Temuan verifikasi (4 Des 2026)

| Temuan | Angka / Lokasi |
|---|---|
| Coach aktif | **45**, semuanya punya `ts_id` valid (0 orphan, 0 `ts_id` null, 0 soft-deleted) |
| Coach di ST | **22** |
| Member di ST | **21** (tidak berubah, member tidak memakai varian) |
| Exam yang mereferensikan ST | **0** (`ts_before` dan `ts_after`) |
| Titik pembacaan `ts.multiplier` | Hanya 2: `AttendanceController:535` dan `:880` |
| Titik pembacaan `ts.multiplier` di view | Tidak ada |
| `Ts::$fillable` | **Tidak memuat `ts_seq`** → kolom itu selama ini diisi manual ke DB |
| `MasterDataSeeder` | Tidak pernah mengisi `ts_seq`; bagian coach masih menulis `coach_exam_date`/`coach_exam_at` yang **kolomnya sudah dihapus** migrasi `2026_03_25_000002` → seeder sudah rusak untuk coach |
| Tipe kolom | `ts.multiplier` `decimal(5,2)`; `contribution_details.multiplier` `decimal(5,2)`, `.final_value` `decimal(10,2)` → skema sudah siap desimal |
| Baseline riwayat kontribusi | **72** contribution, **289** contribution_details, Σ`total` = **Rp 17.864.000**, Σ`final_value` = **1.351,00**, periode Jan–Mei 2026 |
| Distribusi multiplier riwayat | `1.00` → 95 baris (semuanya coach yang kini ST), `2.00` → 6, `3.00` → 97, `4.00` → 91 |
| Keunikan multiplier di master | `1.00` hanya milik ST, tapi `4.00` dipakai 4 jenjang (PMT/PMM/PMU/DG) → multiplier **tidak** bisa menggantikan tingkat, namun cukup sebagai pembeda A/B di dalam ST |

Angka baseline di atas dipakai sebagai bukti "tidak ada yang berubah" setelah
migrasi (checksum sebelum = sesudah).

## 5. Skema database

### 5.1 Tabel `ts_variants`

```
id          char(36)   PK
ts_id       char(36)   FK -> ts.id, cascade on delete
code        varchar(8)      -- 'A', 'B', 'DEF'
label       varchar(50) nullable  -- 'ST A', 'ST B', NULL untuk DEF
multiplier  decimal(5,2)
timestamps
UNIQUE (ts_id, code)
```

Isi awal (11 baris):

| ts | code | label | multiplier |
|---|---|---|---|
| Pratama Taruna | DEF | null | 0.00 |
| Pratama Madya | DEF | null | 0.00 |
| Pratama Utama | DEF | null | 0.00 |
| Satria Taruna | A | ST A | 1.00 |
| Satria Taruna | B | ST B | 0.50 |
| Satria Madya | DEF | null | 2.00 |
| Satria Utama | DEF | null | 3.00 |
| Pendekar Muda Taruna | DEF | null | 4.00 |
| Pendekar Muda Madya | DEF | null | 4.00 |
| Pendekar Muda Utama | DEF | null | 4.00 |
| Dewan Guru | DEF | null | 4.00 |

Aturan tampilan label: `label` bila terisi, jika null pakai `ts.alias`.
Jadi level selain ST tetap tercetak "SM", "SU", "PMT", dst.

### 5.2 Kolom `coachs.ts_variant_id`

```
ts_variant_id char(36) FK -> ts_variants.id, NOT NULL (setelah backfill)
INDEX (ts_variant_id)
```

`NOT NULL` adalah guardrail: tidak mungkin ada coach yang dihitung tanpa tarif.

### 5.3 Penghapusan `ts.multiplier`

Dihapus **setelah** backfill dan setelah tidak ada kode yang membacanya.
`down()` migrasi mengembalikan kolom dan menyalin nilai dari varian `DEF`
(ST diisi dari varian A, karena A = 1.00 = nilai lama).

### 5.4 Relasi

```
Ts::variants()          hasMany TsVariant
TsVariant::ts()         belongsTo Ts
Coach::tsVariant()      belongsTo TsVariant
Coach::ts()             belongsTo Ts  (tetap)
ContributionDetail      multiplier (snapshot yang sudah ada, tidak diubah)
```

Invariant yang harus dijaga: `coach.tsVariant.ts_id === coach.ts_id`.
Ditegakkan di validasi form, bukan lewat constraint gabungan.

## 6. Struktur file

### 6.1 File baru

| File | Isi |
|---|---|
| `database/migrations/2026_12_04_100000_create_ts_variants_table.php` | Tabel `ts_variants` |
| `database/migrations/2026_12_04_100001_add_ts_variant_id_to_coachs.php` | Kolom + FK + index (nullable dulu) |
| `database/migrations/2026_12_04_100002_move_ts_multiplier_to_variants.php` | Isi varian dari `ts.multiplier`, backfill coach, `NOT NULL` |
| `database/migrations/2026_12_04_100003_drop_multiplier_from_ts.php` | Hapus `ts.multiplier` (migrasi terpisah) |
| `app/Models/TsVariant.php` | Model varian |

### 6.2 File yang diubah

| File | Perubahan |
|---|---|
| `app/Models/Ts.php` | Hapus `multiplier` dari `$fillable`/`$casts`; tambah `ts_seq` ke `$fillable`; tambah `variants()` |
| `app/Models/Coach.php` | Tambah `ts_variant_id` ke `$fillable`; tambah `tsVariant()` |
| `app/Http/Controllers/AttendanceController.php` | `(float)` multiplier di `:535` dan `:880`; eager load `tsVariant` di `:457`, `:488`, `:822` |
| `app/Http/Controllers/AdminCotroller.php` | `coachCreate`/`coachEdit`: kirim data varian; `coachStore`/`coachUpdate`: validasi `ts_variant_id`; `coachShow`: load `tsVariant` |
| `resources/views/pages/admin/coach/form.blade.php` | Field kedua "Level" setelah `ts_id` + JS dependensi |
| `resources/views/pages/admin/attendance/receipt/contribution-unit.blade.php` | `number_format(multiplier, 2)` di `:278` dan `number_format(final_value, 2)` di `:280` serta `:292`; label tingkatan di `:276` tetap `ts.alias` |
| `database/seeders/MasterDataSeeder.php` | `tsData` tanpa multiplier; seed varian; coach memakai `ts_variant_id`; buang `coach_exam_date`/`coach_exam_at` |

### 6.3 Yang **tidak** disentuh

`AdminCotroller` (query dashboard & laporan), `MemberController`,
`MemberRegistrationController`, `Exam`, `Attendance` (model), route, coach list,
dan seluruh view laporan absensi. Semuanya tetap membaca `ts` saja.

## 7. Alur / aturan bisnis

### 7.1 Menetapkan coach ke ST A / ST B

```
coachs
  Udin     ts_id = (Satria Taruna)  ts_variant_id = (ST A, 1.00)
  Bambang  ts_id = (Satria Taruna)  ts_variant_id = (ST B, 0.50)
```

### 7.2 Di form coach (tambah & edit)

1. Dropdown **Tingkat Sabuk (TS)** tetap seperti sekarang.
2. Di bawahnya, field **Level**:
   - jenjang dengan **1 varian** (semua kecuali ST) → otomatis terisi,
     ditampilkan sebagai teks read-only, tidak perlu diklik;
   - jenjang dengan **>1 varian** (ST) → dropdown `ST A` / `ST B`, **wajib**
     dipilih.
3. Data varian dikirim ke view sebagai map `{ts_id: [{id, code, label, multiplier}]}`
   dan dirender JS saat `ts_id` berubah, tanpa request tambahan.
4. Saat validasi gagal, pilihan lama (`old('ts_variant_id')`) dipulihkan.

### 7.3 Aturan validasi server

```php
'ts_variant_id' => [
    'required', 'uuid',
    Rule::exists('ts_variants', 'id')->where('ts_id', $request->input('ts_id')),
],
```

Pesan gagal: "Level tidak sesuai dengan tingkatan sabuk yang dipilih."

Aturan tambahan: bila `ts_id` berubah pada saat edit, `ts_variant_id` wajib ikut
dikirim ulang. Ini mencegah coach "SM dengan tarif ST A".

### 7.4 Backfill coach yang sudah ada

| Coach | Jumlah | Varian setelah migrasi |
|---|---|---|
| Satria Taruna | 22 | **ST A** (1.00) |
| Satria Madya | 1 | DEF (2.00) |
| Satria Utama | 9 | DEF (3.00) |
| Pendekar Muda Taruna | 9 | DEF (4.00) |
| Pendekar Muda Madya | 4 | DEF (4.00) |
| **Total** | **45** | — |

### 7.5 Aturan tampilan pada tanda terima kontribusi

Kolom tingkatan tetap mencetak `ts.alias` — ST A dan ST B sama-sama tercetak
`ST`. Pembeda hanya muncul di kolom multiplier:

| Coach | Alias tercetak | Multiplier | Nilai Akhir (hadir 3) |
|---|---|---|---|
| Udin (ST A) | `ST` | `1.00` | `3.00` |
| Bambang (ST B) | `ST` | `0.50` | `1.50` |
| Coach SU | `SU` | `3.00` | `9.00` |

Tidak perlu kolom kode varian: `contribution_details.multiplier` sudah menjadi
snapshot yang membedakan A (1.00) dan B (0.50) secara numerik, sementara alias
tingkatan memang sama sehingga tidak ada informasi yang hilang. Yang berubah
hanya format cetak — multiplier dan *Nilai Akhir* ditampilkan 2 desimal
(`number_format(..., 2)`) agar `0.50` dan `1.50` tidak dibulatkan menjadi
`1` dan `2`.

## 8. Perhitungan kontribusi sesudah perubahan

Rumus tidak berubah:

```
final_value      = hadir × multiplier + is_pj
nominal/pertemuan = floor( (65% × contribution_amount) / Σfinal_value / 100 ) × 100
total            = final_value × nominal/pertemuan
```

Yang berubah hanya sumber `multiplier` (dari `coach.ts.multiplier` menjadi
`coach.tsVariant.multiplier`, dibaca sebagai **float**) dan format cetak
multiplier/*Nilai Akhir* menjadi 2 desimal.

Contoh nyata (`contribution_amount` = Rp 400.000 → pjShare Rp 260.000),
satu PJ SU hadir 3, coach A hadir 3, coach B hadir 3:

| | final PJ | final A | final B | Σfinal | Nominal/pertemuan | A dapat | B dapat |
|---|---|---|---|---|---|---|---|
| Sebelum (ST = 1.00) | 10.0 | 3.0 | 3.0 | 16.0 | Rp 16.200 | Rp 48.600 | Rp 48.600 |
| Sesudah (A=1.00, B=0.50) | 10.0 | 3.0 | 1.5 | 14.5 | Rp 17.900 | Rp 53.700 | Rp 26.850 |

Catatan:
- `(int) 0.5` menghasilkan **0**. Tanpa perbaikan cast, ST B tidak akan dapat
  bagian sama sekali — inilah alasan perbaikan cast masuk lingkup wajib.
- Selisih pembulatan (`difference`) sudah ada sejak sebelum perubahan ini
  karena `floor` ke ratusan; tidak bertambah sebagai akibat varian.
- Kolom **Nilai Akhir** (`final_value`) ditampilkan 2 desimal supaya 1.50
  terbaca sebagai 1.50, bukan "2". Kolom rupiah tetap 0 desimal.

## 9. Urutan migrasi & rollback

MySQL DDL tidak transaksional, jadi dipecah agar kegagalan bisa dilanjutkan:

1. `create_ts_variants_table` — buat tabel kosong.
2. `add_ts_variant_id_to_coachs` — kolom nullable + FK + index.
3. `move_ts_multiplier_to_variants` — data:
   - untuk setiap `ts`, `updateOrInsert` varian `DEF` dengan `ts.multiplier`;
     khusus ST sisipkan `A` = 1.00 dan `B` = 0.50;
   - `UPDATE coachs SET ts_variant_id = <varian sesuai ts_id>` (A untuk ST,
     DEF untuk lainnya);
   - `ALTER TABLE coachs MODIFY ts_variant_id ... NOT NULL`.
   Idempoten: `updateOrInsert` + backfill berbasis `ts_id`.
4. `drop_multiplier_from_ts` — drop kolom, **setelah** kode baru ter-deploy.

Rollback:

| `down()` | Efek |
|---|---|
| migrasi 4 | buat kembali `ts.multiplier` dan isi dari varian `DEF` (ST dari varian A) |
| migrasi 3 | drop `coachs.ts_variant_id` |
| migrasi 1 | drop tabel `ts_variants` |

Catatan penerapan: **kode dideploy lebih dulu**, migrasi data (3–4) menyusul,
migrasi destruktif (5) terakhir. Ini mencegah jendela waktu di mana kode lama
membaca kolom yang sudah hilang.

## 10. Rencana pengujian

### Unit

1. `TsVariant` menyimpan `multiplier` sebagai desimal (`0.50`, `1.00`).
2. Resolver multiplier: coach ST A → `1.0`; coach ST B → `0.5`; coach SM → `2.0`.
3. Cast: `(float) '0.50' === 0.5` (regresi terhadap bug `(int)`).

### Feature

1. Tambah coach jenjang ST tanpa `ts_variant_id` → ditolak dengan pesan jelas.
2. Tambah coach ST dengan varian milik jenjang lain (mis. varian SM) → ditolak.
3. Tambah coach SM → varian DEF terisi otomatis, tidak perlu input.
4. Edit coach ST A → ST B berhasil; receipt berikutnya memakai 0.50.
5. Edit coach ST → SM tanpa mengirim varian → ditolak.

### Integrasi

1. Coach ST B hadir 3 → `final_value` 1.50, `multiplier` 0.50 (tersimpan sebagai snapshot).
2. Σfinal dan nominal/pertemuan sesuai tabel §8.
3. Checksum riwayat: `COUNT(*)` = **289** dan `SUM(total)` = **17.864.000,00**
   identik sebelum vs sesudah migrasi.
4. Tanda terima coach ST B mencetak alias `ST`, multiplier `0.50`, Nilai Akhir
   `1.50` — bukan `1` dan `2`.

### Regresi

1. Dashboard: ST A dan ST B tetap "Asisten Pelatih" (`ts_seq = 4`).
2. "Tanpa ST": kedua varian tetap dikecualikan.
3. UKT/exam dan pendaftaran member: dropdown tetap 10 jenjang, tanpa A/B.
4. Laporan absensi per pelatih: inisial tetap `ST`.
5. Tanda terima periode lama tetap menampilkan nilai yang sama seperti sebelum
   migrasi (multiplier & total tidak berubah).

## 11. Fase pelaksanaan

| Fase | Isi | Timebox |
|---|---|---|
| 1 | Skema + data + model + seeder | 2 hari kerja (7–8 Des 2026) |
| 2 | Perhitungan kontribusi + snapshot kode | 2 hari kerja (9–10 Des 2026) |
| 3 | Form coach + validasi | 2 hari kerja (11 & 14 Des 2026) |
| 4 | Tanda terima + UAT | 2 hari kerja (15–16 Des 2026) |

## 12. Validasi fase dengan SMART

Setiap fase adalah **gate**. Fase berikutnya tidak dimulai sebelum seluruh
kriteria S-M-A-R-T dan gate fase terpenuhi. Jika satu kriteria gagal, perbaiki
dulu di fase yang sama; jangan dilanjutkan.

Definisi:

| Huruf | Arti dalam proyek ini |
|---|---|
| **S** — Specific | Deliverable konkret (file, migrasi, kolom, perubahan view). |
| **M** — Measurable | Bukti terukur: jumlah test lulus, angka query, checksum, screenshot. |
| **A** — Achievable | Dependensi tersedia (DB dev, PHP 8.3, PHPUnit, AdminLTE/jQuery). |
| **R** — Relevant | Kaitannya dengan tujuan: tarif ST A/B hanya memengaruhi uang kontribusi. |
| **T** — Time-bound | Timebox hari kerja + tanggal target (baseline, dapat digeser). |

Ringkasan gate:

| Fase | Timebox | Gate utama | Bukti |
|---|---|---|---|
| 1 | 2 hari (7–8 Des 2026) | Skema `ts_variants`, backfill 45 coach, `ts.multiplier` hilang | `docs/evidence/varian-ts/fase-1.txt` |
| 2 | 2 hari (9–10 Des 2026) | Multiplier float + multiplier/Nilai Akhir 2 desimal | `fase-2.txt` |
| 3 | 2 hari (11 & 14 Des 2026) | Form coach + validasi lintas jenjang | `fase-3.txt` |
| 4 | 2 hari (15–16 Des 2026) | Tanda terima: multiplier & Nilai Akhir 2 desimal + UAT | `fase-4.md` |

### 12.1 Fase 1 — Skema, data, model, seeder

| Aspek | Kriteria |
|---|---|
| **S** | 4 migrasi, model `TsVariant`, relasi `Ts::variants()` dan `Coach::tsVariant()`, `Ts::$fillable` + `ts_seq`, seeder diperbarui. |
| **M** | `migrate` sukses dan `migrate:rollback` bersih. `SELECT COUNT(*) FROM ts_variants` = **11**. `SELECT COUNT(*) FROM coachs WHERE ts_variant_id IS NULL` = **0**. `SELECT COUNT(*) FROM coachs c JOIN ts t ON t.id=c.ts_id JOIN ts_variants v ON v.id=c.ts_variant_id WHERE t.name='Satria Taruna' AND v.code='A'` = **22**. `SHOW COLUMNS FROM ts LIKE 'multiplier'` = **0 baris**. `COUNT(contribution_details)` = **289** dan `SUM(total)` = **17.864.000,00** (tidak tersentuh migrasi). `migrate:fresh --seed` sukses. |
| **A** | DB dev, MySQL 8, PHP 8.3 tersedia; data 45 coach dan 289 baris detail sudah terverifikasi (§4). |
| **R** | Tanpa tabel dan backfill ini tidak ada tarif per varian, dan `ts.multiplier` tetap jadi dua sumber kebenaran. |
| **T** | **2 hari kerja** (7–8 Des 2026). |

**Gate lulus:** seluruh query di kolom M tersimpan beserta outputnya di
`docs/evidence/varian-ts/fase-1.txt`, dan `migrate:fresh --seed` selesai tanpa
error.

### 12.2 Fase 2 — Perhitungan & snapshot kode

| Aspek | Kriteria |
|---|---|
| **S** | `(float)` di `AttendanceController:535` & `:880`; eager load `tsVariant` di `:457`, `:488`, `:822`; multiplier & final_value diformat 2 desimal di receipt. |
| **M** | Coach ST B hadir 3 → baris `contribution_details` berisi `multiplier = 0.50`, `final_value = 1.50`. Coach ST A hadir 3 → `1.00 / 3.00`. Checksum riwayat: `COUNT(*)` = **289**, `SUM(total)` = **17864000.00** — sama persis dengan baseline §4. **≥ 6 test baru lulus**, seluruh suite hijau. |
| **A** | Unit uji dengan coach ST tersedia di DB dev; PHPUnit terpasang. |
| **R** | Inilah inti permintaan: ST B dibayar setengah tanpa merusak riwayat. |
| **T** | **2 hari kerja** (9–10 Des 2026). |

**Gate lulus:** output query baris ST B di `fase-2.txt` (multiplier,
final_value, code) + hasil checksum yang identik dengan baseline.

### 12.3 Fase 3 — Form coach & validasi

| Aspek | Kriteria |
|---|---|
| **S** | Field Level di `coach/form.blade.php`; data varian dari `coachCreate`/`coachEdit`; validasi `ts_variant_id` di `coachStore`/`coachUpdate`. |
| **M** | 5 skenario feature test §10 hijau. Manual di `/coach`: (a) tambah coach ST B → tersimpan dengan varian B (multiplier 0.50); (b) ganti jenjang ST → SU tanpa memilih level → muncul pesan validasi; (c) tambah coach SU → level terisi otomatis tanpa klik. Ketiganya dibuktikan screenshot. |
| **A** | Form coach sudah ada; jQuery/AdminLTE tersedia; pola dropdown dependen sudah dipakai di halaman absensi. |
| **R** | Ini satu-satunya jalur untuk menetapkan Udin = A dan Bambang = B. |
| **T** | **2 hari kerja** (11 & 14 Des 2026). |

**Gate lulus:** screenshot (a)–(c) + output `php artisan test --filter=Coach`
yang menampilkan seluruh skenario lulus.

### 12.4 Fase 4 — Tanda terima & UAT

| Aspek | Kriteria |
|---|---|
| **S** | Kolom multiplier dan *Nilai Akhir* 2 desimal di `contribution-unit.blade.php:278`, `:280`, `:292`; label tingkatan tetap `ts.alias`; seeder final; dokumentasi. |
| **M** | Tanda terima periode **Jan–Mei 2026** (tersimpan) menampilkan nilai identik dengan sebelum perubahan. Tanda terima baru coach ST B mencetak alias `ST`, multiplier `0.50`, Nilai Akhir `1.50`. Total rupiah per unit tidak berubah dibanding sebelum perubahan (dibandingkan screenshot lama). `migrate:fresh --seed` sukses. `php artisan route:list \| grep -c dev-login` = **0**. Pint bersih. |
| **A** | Data historis tersedia; halaman receipt dapat diakses dengan akun admin. |
| **R** | Dokumen uang harus menampilkan tarif yang benar-benar dipakai, tanpa mengubah label tingkatan. |
| **T** | **2 hari kerja** (15–16 Des 2026). |

**Gate lulus:** `fase-4.md` berisi screenshot tanda terima lama (nilai sama
seperti sebelumnya) dan baru (alias `ST`, multiplier `0.50`, Nilai Akhir `1.50`)
beserta catatan persetujuan pemilik proses.

## 13. Risiko & mitigasi

| Risiko | Mitigasi |
|---|---|
| Kode lama membaca `ts.multiplier` setelah kolom dihapus | Pencarian ulang sebelum drop; deploy kode lebih dulu daripada migrasi drop |
| Coach tanpa varian → tarif 0 | Backfill menyeluruh + `NOT NULL`; cast memakai `?? 0` hanya sebagai jaring terakhir |
| Varian tertinggal saat jenjang coach diubah | Validasi `Rule::exists` terikat `ts_id`; uji feature nomor 5 |
| Seeder lama rusak (`coach_exam_date`) | Diperbaiki di fase 1 agar `migrate:fresh --seed` reproducible |
| Kebijakan tarif berubah | Ubah baris `ts_variants`; riwayat aman karena `contribution_details.multiplier` sudah berupa snapshot |
| Multiplier tidak unik antar jenjang (4.00 dipakai 4 level) | Tidak dipakai sebagai pengganti tingkat; tanda terima tetap mencetak `ts.alias` di kolom terpisah |

## 14. Item terbuka

1. Apakah halaman **detail coach** perlu menampilkan varian (mis. `ST · A`)
   untuk transparansi admin? K11 hanya menyebut tanda terima. Usulan: ya,
   read-only di halaman detail, tanpa mengubah coach list.

## 15. Hasil pelaksanaan (4 Desember 2026)

| Fase | Status | Bukti |
|---|---|---|
| 1 — Skema, data, model, seeder | **selesai** | `docs/evidence/varian-ts/fase-1.txt` |
| 2 — Perhitungan & multiplier desimal | **selesai** | `fase-2.txt` |
| 3 — Form coach & validasi | **selesai** | `fase-3.txt` |
| 4 — Tanda terima & UAT | **selesai** | `fase-4.md` |

### Angka verifikasi

| Kriteria | Target | Hasil |
|---|---|---|
| Varian di `ts_variants` | 11 | **11** |
| Coach tanpa varian | 0 | **0** |
| Coach ST pada varian A | 22 | **22** |
| Kolom `ts.multiplier` | hilang | **hilang** |
| `COUNT(contribution_details)` | 289 (tetap) | **289** |
| `SUM(total)` riwayat | 17.864.000,00 (tetap) | **17.864.000,00** |
| Test suite | hijau | **390 passed (1229 assertions)** |
| Test baru | ≥ 12 | **12** (7 + 5) |

### Penyimpangan dari rencana

1. **`contribution_details.ts_variant_code` dibatalkan** (keputusan pemilik
   proses, K10/K11): kolom `multiplier` yang sudah ada dianggap cukup membedakan
   A (1.00) dan B (0.50). Migrasi tinggal 4, bukan 5.
2. **Label tingkatan pada tanda terima tetap `ST`**; tidak ada tampilan
   `ST A` / `ST B` di dokumen uang. Yang berubah hanya format multiplier dan
   *Nilai Akhir* (2 desimal).
3. **`migrate:fresh --seed` tidak dapat dipakai** sebagai gate fase 1 karena
   migrasi lama `2023_03_16_100403_create_permission_tables.php` sudah gagal
   dengan versi spatie/laravel-permission terpasang. Seeder divalidasi dengan
   menjalankannya di dalam transaksi lalu rollback (hasil: 10 jenjang ber-`ts_seq`,
   11 varian, 0 coach tanpa varian).
4. **Bug lama ikut diperbaiki**: `contributionReceiptUnit()` meng-cast
   `month`/`year` ke `int` (sebelumnya `TypeError` → HTTP 500 pada halaman tanda
   terima), dan pembersihan `users` pada trait test notifikasi dibuat aman
   terhadap FK (sebelumnya 93 test gagal karena tabel sisa `notification_definitions`).

### Item terbuka yang diputuskan

Halaman **detail coach** menampilkan varian (badge `ST A · multiplier 1.00`)
hanya untuk jenjang yang punya lebih dari satu varian; coach list tidak diubah.
