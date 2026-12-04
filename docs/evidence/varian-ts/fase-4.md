# Bukti Fase 4 — Tanda terima & UAT

Tanggal: 4 Desember 2026

## Perubahan

| File | Isi |
|---|---|
| `contribution-unit.blade.php:278` | `number_format($data['multiplier'], 2)` → `1.00` / `0.50` |
| `contribution-unit.blade.php:280` | `number_format($data['final_value'], 2)` → `2.00` / `1.00` |
| `contribution-unit.blade.php:292` | `number_format($totalFinalValue, 2)` → `95.00` |
| `contribution-unit.blade.php:276` | **tidak diubah** — label tingkatan tetap `ts.alias` (`ST`) |

Kolom rupiah (`Nominal Pertemuan`, `Total`, footer kontribusi) tetap 0 desimal.

## UAT tanda terima (unit KALIDERES, November 2026, Rp 400.000)

| Kondisi | Baris coach | Pengali | Nilai Akhir | Total |
|---|---|---|---|---|
| Coach ST A | `Sunan Shaquille Alvarick · ST · hadir 2` | `1.00` | `2.00` | Rp 5.400 |
| Coach ST B | `Sunan Shaquille Alvarick · ST · hadir 2` | `0.50` | `1.00` | Rp 2.700 |

Total tabel: `Σfinal 95.00 → 94.00`, `Rp 256.500 → Rp 253.800` saat satu coach
turun dari A ke B.

Label tingkatan **tetap `ST`** pada kedua kondisi (K11). Setelah pengujian,
varian coach dikembalikan ke `A` dan nilai kembali `1.00 / 2.00`.

## Riwayat tidak berubah

| Metrik | Sebelum migrasi | Sesudah migrasi |
|---|---|---|
| `COUNT(contribution_details)` | 289 | **289** |
| `SUM(total)` | 17.864.000,00 | **17.864.000,00** |
| `SUM(final_value)` | 1.351,00 | **1.351,00** |

## Test suite

```bash
php artisan test
# Tests: 390 passed (1229 assertions) — 140,66s
```

Termasuk 12 test baru:

- `TsVariantMigrationTest` (7 test, 25 assertion): skema varian, backfill coach,
  kesesuaian varian–jenjang, multiplier desimal, label varian.
- `CoachVariantAssignmentTest` (5 test, 22 assertion): level wajib, varian
  lintas jenjang ditolak, ST A/B tersimpan benar, perubahan jenjang memaksa
  varian baru.

## Catatan lingkungan

- Sebelum perubahan ini, `php artisan test` gagal 93 test karena tabel sisa
  (`notification_definitions`) mereferensikan `users` sementara trait test lama
  men-`drop` tabel `users`. Perbaikan: pembersihan di
  `UsesScheduledNotificationDatabase` dijalankan dengan
  `Schema::disableForeignKeyConstraints()`.
- MySQL dev sempat berhenti saat suite dijalankan; sudah dinyalakan kembali dan
  data `sip` utuh (10 jenjang, 45 coach, 289 detail).
- Route sementara `__dev-login` untuk verifikasi sudah dihapus:
  `php artisan route:list | grep -c dev-login` = **0**.
