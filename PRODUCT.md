# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

**Pengurus Komwil (admin)** — bekerja di kantor, mengelola unit, anggota, pelatih, kontribusi, dan laporan; menyetujui pendaftaran anggota baru; mengatur jadwal notifikasi. **_Inferred_** dari `routes/web.php` (resource `users`, `roles`, `permissions`, `unit`, `member`, laporan) dan peran di dashboard.

**Pelatih (coach)** — bekerja di lapangan saat latihan berlangsung, sering dari HP: mengisi absensi per pertemuan, menandai libur latihan, mengunggah foto dokumentasi latihan, mencatat setoran kontribusi unit. **_Inferred_** dari `AttendanceController` (`attendance.coach.*`, `storeRange`, media upload) dan UI mobile pada laporan aktivitas.

**Pesilat / calon anggota** — mendaftar sendiri lewat formulir publik dan menunggu approval pengurus; setelah terdaftar, datanya menjadi subjek absensi, ujian tingkatan, dan kontribusi. **_Inferred_** dari `MemberRegistrationController` + `pages/public/member-registration.blade.php`.

Urutan prioritas pengguna **belum dikonfirmasi**: dua putaran pertanyaan terstruktur (prioritas pengguna, konteks perangkat, brand/istilah) tidak terjawab pada 11 Desember 2026. Anggap pengurus dan pelatih setara sampai pemilik proses memutuskan; jangan tanyakan ulang tiga field ini tanpa alasan baru.

## Product Purpose

Sistem manajemen informasi pesilat untuk PPS Satria Muda Indonesia Komwil Jakarta Barat: menggantikan absensi dan rekap latihan yang tersebar di buku/spreadsheet/chat grup dengan satu sumber data per unit. Kehadiran dicatat per pertemuan bersama dokumentasi foto, lalu direkap menjadi laporan aktivitas unit, persentase kehadiran, dan dasar kontribusi/iuran per unit. Keberhasilan berarti pengurus bisa menjawab "unit mana yang aktif, siapa hadir, dan apa yang sudah dibayar" tanpa menghubungi pelatih satu per satu.

## Positioning

Absensi latihan yang **menempel ke bukti visual**: tiap pertemuan dicatat bersama foto dokumentasi, lalu direkap otomatis menjadi laporan aktivitas per unit dan persentase kehadiran yang bisa diekspor. Spreadsheet dan chat grup tidak bisa memaksakan pasangan "catatan hadir + bukti foto" per pertemuan, dan aplikasi absensi generik tidak tahu struktur unit–pelatih–pesilat pesilat.

## Operating Context

- Latihan berjalan rutin per **unit** (18 unit aktif tercatat saat inventaris Fase 0), dipimpin **pelatih**.
- Ada **libur latihan** yang diinput per rentang tanggal (libur semester, libur Ramadhan) dan bisa dikonfirmasi lewat balasan WhatsApp, sehingga rekap harus membedakan "tidak hadir" dari "tidak ada latihan".
- **Kontribusi** disetor per unit dan diverifikasi pengurus lewat kuitansi: ada periode, nominal, pembagian `pj_share` / `kas_share` / `saving_share`, riwayat, serta approval.
- **Ujian tingkatan** (`ts`, `ts_variant`, `exam`, `coach_exam`, `member_performance_record`) mencatat jenjang pesilat dan pelatih per unit, dengan hierarki wilayah `komwil` → `komda` → `unit`.
- Pengingat operasional dikirim otomatis ke grup **WhatsApp (WAHA)** dan **Telegram** tiap 3 jam, menyebut PJ unit, dengan jadwal yang bisa diatur di `scheduled-notification`.
- Zona waktu aplikasi **Asia/Jakarta**; queue `sync` dan cache `file` (tanpa worker terpisah di produksi saat ini).
- Laporan dicetak/diekspor: PDF (dompdf) untuk data anggota, PNG untuk sheet aktivitas unit.

## Capabilities and Constraints

**Kapabilitas terpasang** (dari `routes/web.php` dan controller): manajemen pengguna/role/permission; master data unit, tingkatan (TS) dan variannya; data anggota beserta dokumen identitas; pendaftaran anggota publik + approval/bulk-approve; absensi latihan (harian dan rentang libur) + media dokumentasi; laporan aktivitas unit, persentase kehadiran, kontribusi per pelatih; kuitansi kontribusi per unit + riwayat + approval; pusat latihan dan laporannya; jadwal notifikasi WhatsApp/Telegram + preview/test/retry.

**Batasan teknis:** PHP `^8.2` + Laravel 12, MySQL, Blade + AdminLTE (AdminLTE sudah menjadi kerangka visual semua halaman admin), Vite 4 untuk aset, dompdf untuk PDF, WAHA untuk WhatsApp, `kstmostofa/laravel-whatsapp`, `spatie/laravel-permission` untuk otorisasi, `spatie/laravel-activitylog` untuk audit.

**Sensitivitas data:** tabel anggota menyimpan nomor KTP (`citizen_number`), nomor KK, dan nomor BPJS beserta scan gambarnya. Semua layar yang menampilkan data ini harus memperlakukan halaman sebagai privat, dan foto dokumentasi latihan dilayani lewat route ber-`auth` (`attendance.media.show`).

**Terminologi baku:** unit, pelatih (coach), pesilat/anggota, tingkatan (TS) dan varian, kontribusi (bukan "iuran" di UI), libur latihan, PJ unit, Komwil/Komda.

**Belum diputuskan:** prioritas pengguna, standar aksesibilitas, target perangkat minimum, dan apakah pesilat akan punya akun login sendiri (saat ini belum ada route member-facing).

## Brand Commitments

Nama produk di UI: **Sistem Informasi Pesilat**. Organisasi: **PPS Satria Muda Indonesia (SMI) Komwil Jakarta Barat**. Aset merek yang ada: `public/assets/dist/img/logo-smi.png` (dipakai di landing), footer email `noreply@smijakartabarat.org`. Warna merek yang sudah dipakai di landing: merah `#ff2121` → `#a10000`. Nada komunikasi: formal-administratif berbahasa Indonesia, sapaan "pesilat"/"pelatih", tanpa gaya marketing berlebihan. Struktur kelembagaan (Komwil → Komda → Unit) adalah fakta merek, bukan sekadar navigasi.

## Evidence on Hand

- `docs/evidence/fase-0` … `fase-8`: inventaris, konfigurasi, channel, data nomor PJ, format pesan, jadwal & guard, tracking provider, refactor command, UAT.
- `docs/evidence/revalidasi-exit-gate.md`: 51 gate PASS, 54 unit test (151 assertion) per 17 November 2026.
- `docs/rencana-implementasi-*.md`: rencana fitur libur rentang tanggal, libur via balasan WA, media dokumentasi latihan, notifikasi Telegram/WhatsApp, notifikasi terjadwal, varian tingkatan.
- `docs/evidence/fixtures`, `docs/evidence/libur-rentang-tanggal`, `docs/evidence/varian-ts`: fixture data nyata untuk pengujian.
- `tests/`: PHPUnit (Unit + Feature) berjalan di database MySQL `sip_testing`.
- **Tidak ada:** teks pemasaran, testimoni, studi kasus, angka benchmark, atau materi pers. Jangan mengarang konten jenis ini.

## Product Principles

1. **Satu sumber kebenaran per unit.** Data kehadiran, anggota, dan kontribusi harus bisa ditelusuri ke unit dan periode; tidak ada rekap paralel di luar aplikasi.
2. **Bukti menempel pada klaim.** Absensi dan kontribusi bernilai karena ada foto/scan pendukungnya; jangan pernah memisahkan catatan dari buktinya.
3. **Libur bukan alpa.** Setiap perhitungan kehadiran wajib membedakan hari tanpa latihan dari ketidakhadiran.
4. **Dibuat untuk lapangan, dirapikan untuk kantor.** Alur pelatih harus selesai di HP dengan tangan sibuk; alur pengurus harus enak dipindai dan diekspor.
5. **Data pribadi adalah amanah.** KTP, KK, BPJS, dan foto hanya untuk yang berhak; default-nya tertutup, bukan terbuka.

## Accessibility & Inclusion

Belum ada standar yang ditetapkan pemilik proses. **_Terkonfirmasi dari repo:_** belum ada audit aksesibilitas, atribut ARIA minimal, maupun uji keyboard yang tercatat. Untuk sementara pakai target praktis: kontras WCAG AA, navigasi keyboard penuh, dan label form eksplisit — dan konfirmasi ke pemilik proses sebelum diklaim sebagai komitmen.