# Rencana Penyederhanaan: Reminder Latihan

> Status: **diimplementasikan (Fase 1–3) + uji kirim live mode test lulus**.
> Rev 1: 16 Des 2026 (analisis awal).
> Rev 2: 16 Des 2026 — D2–D5 dikunci, alur perubahan jam/tempat per tanggal.
> Rev 3: 16 Des 2026 — D1 **dipertahankan** (pembatalan WhatsApp dipindah ke
> level tanggal), D6–D8 disetujui.
> Rev 4: 16 Des 2026 — cutover selesai; hasil uji ada di bagian 15.
> Dokumen lama `rencana-implementasi-notifikasi-terjadwal.md` disimpan sebagai
> riwayat; isinya digantikan dokumen ini.

## 1. Kebutuhan

Satu jadwal latihan tetap (mis. TC SMI Jakarta Barat, setiap Rabu 19:30 di
Masjid Al Firdaus) yang mengirim **beberapa pengingat** sebelum latihan, dengan
satu template pesan panjang yang hanya tanggal/hari/jam/tempat-nya dinamis.

Keputusan yang sudah ditetapkan:

| # | Keputusan | Nilai |
|---|---|---|
| D2 | Format `{jam}` | **`19:30`** |
| D3 | Pesan per pengingat | **Satu template** untuk semua pengingat; yang berubah hanya tanggal/jam |
| D4 | Satuan pengingat | **menit / jam / hari**, maksimal **5** pengingat per jadwal |
| D5 | Data UAT lokal | **Dihapus** (6 jadwal, 70 run) |
| D1 | `/cancel-schedule` | **Dipertahankan**, dipindah ke level **tanggal** (lihat 3.5) |
| D6 | Checkbox pemberitahuan perubahan | **Aktif otomatis** bila sudah ada pengingat terkirim |
| D7 | Tanggal khusus / pindah hari | **Masuk v1** |
| D8 | Template pengumuman | **Global di config** |

Contoh pesan yang harus bisa dihasilkan:

```
ASSALAMUALAIKUM WR WB

LATIHAN TRAINING CENTRE SMI JAKARTA BARAT

Jadwal Latihan

🗓️ : Rabu, 16 Desember 2026
⏰ : 19:30 ( Ba'da Isya ) - Selesai
👕 : Celana Training / Silat + Baju Jersey / Kaos Berwarna Hitam ⚫
🛖 : SMK Al Firdaus Halaman Masjid Al Firdaus - Pegadungan - Jakarta Barat
( https://maps.app.goo.gl/xvfgPEyRVzFpoicq7?g_st=aw )

Catatan
- Menggunakan Deker atau Batok
- Datang Tepat Waktu
- Membawa air minum 1,5 liter minimal
- Membawa handuk kecil
- Apabila Hujan Otomatis Latihan Diliburkan
- Membawa Uang Rp.5.000 Kas
- Menggunakan Sepatu Wajib

COACH TIM SMI Jakarta Barat🔥🔥
```

## 2. Konsep inti (3 perubahan dari kode sekarang)

| # | Kode sekarang | Yang dibutuhkan |
|---|---|---|
| C1 | `time` = **waktu kirim**; tanggal kegiatan = `time − advance_days` | `training_time` = **waktu latihan**; waktu kirim = `training_time − offset pengingat` |
| C2 | Satu jadwal = **satu** waktu kirim | Satu jadwal = **banyak pengingat** (H-7, H-1, H-6 jam) |
| C3 | Pola once/daily/weekly/monthly + tanggal/minggu | Pola **hari dalam sepekan + rentang tanggal** (sekali jalan = rentang 1 hari) |

Yang sudah benar dan dipertahankan: pesan memakai **tanggal latihan**
(`run.activity_at`), bukan tanggal kirim — jadi pengingat H-7 tetap menulis
"Rabu, 16 Desember 2026".

## 3. D1 — `/cancel-schedule` dan pengumuman libur otomatis

### 3.1 Apa yang dilakukan fitur ini sekarang

Alur lengkap (`WhatsAppWebhookController` + `CancelSchedule*` +
`HolidayAnnouncer`, 873 baris):

1. WAHA memanggil webhook → HMAC → event `message` → bukan pesan bot sendiri.
2. Body diawali `/cancel-schedule` (case-insensitive, boleh `@bot`).
3. Pengirim harus ada di whitelist `WA_NOTIF_FLAG_HOLIDAY_USERS`.
4. Parse kode opsional `KODE-YYYYMMDD` + `Alasan : ...` (wajib, 3–255 char).
   Tanpa kode → pakai `replyTo.id` pesan bot yang dibalas.
5. Cari run: lewat `public_code`, atau lewat `provider_message_id` (dicocokkan
   persis lalu sebagian, karena format id WAHA pernah berubah — Bug #1 di
   evidence UAT).
6. Validasi: jadwal aktif, run belum dibatalkan, tanggal belum lewat.
7. Run → `cancelled` (+ `cancelled_by`, `cancel_source=webhook`).
8. Render `holiday_message` lalu **kirim pengumuman libur segera** ke semua chat
   target; simpan `announced_at` + `announcement_message_id`.
9. Balas konfirmasi ke grup ("Sudah saya batalkan: …").
10. Jaring pengaman: runner mencoba ulang pengumuman yang gagal
    (`announcePending`, maks 3×, hanya 24 jam terakhir).

### 3.2 Biaya yang ditanggung

| Komponen | Baris |
|---|---|
| `CancelScheduleParser` + `CancelScheduleService` + `CancelResponder` + `CancelScheduleCommand` + `CancelOutcome` + `CancelResolution` | 716 |
| `HolidayAnnouncer` | 157 |
| Routing + handler di webhook | ±40 |
| `cancelRun`/`reannounce` di controller | ±90 |
| `CancelScheduleWebhookTest` + `CancelScheduleParserTest` | 599 |

Selain itu, fitur ini memaksa keberadaan: `code` & `public_code` di DB,
`cancelled_by`, `cancel_source`, `announced_at`, `announcement_message_id`,
whitelist nomor di `.env`, serta jalur retry pengumuman di runner. Fitur ini juga
sumber dua bug UAT (id WAHA tidak terbaca → pembatalan lewat balasan tidak
pernah cocok).

### 3.3 Kalau dihapus, apa yang hilang

| Hilang | Dampak nyata |
|---|---|
| Batal + umumkan libur dari WhatsApp tanpa buka website | Admin di lapangan harus buka halaman detail di HP (3 ketukan), bukan balas chat |
| Identitas run berupa kode yang diketik (`TCGOR-20261124`) | Tidak ada lagi; tanggal dipilih dari daftar |
| Pengumuman libur otomatis begitu perintah masuk | Diganti tombol di web (tetap otomatis setelah diklik) |

Yang **tidak** terpengaruh: `/libur` (fitur absensi unit) — jalur berbeda, tetap
berjalan seperti sekarang.

### 3.4 Keputusan: dipertahankan (opsi D)

Fitur tetap ada. Yang berubah hanya **unit pembatalannya**: dari satu run
menjadi satu **tanggal latihan**, karena satu tanggal kini punya beberapa
pengingat.

| Aspek | Sebelum | Sesudah |
|---|---|---|
| Objek yang dibatalkan | 1 run (1 pesan) | semua pengingat pada 1 tanggal |
| Identitas kode | `public_code` per run | `{code}-{YYYYMMDD}` dihitung dari tanggal; kolom `public_code` dihapus |
| Metadata pembatalan | di tabel run | di tabel `..._exceptions` (`cancel_source`, `cancelled_by`, `announced_at`, dst.) |
| Pencocokan balasan | `provider_message_id` → run | tetap; run menunjuk tanggal |
| Format perintah & balasan WA | — | tidak berubah |

### 3.5 Alur pembatalan setelah penggabungan

**Dari WhatsApp** (kebiasaan admin tidak berubah):

```
/cancel-schedule TCFIR-20261216
Alasan : hujan deras
```

atau balas salah satu pesan pengingat lalu tulis `/cancel-schedule` + alasan.

Langkah sistem: parse → whitelist → resolve (`code` → jadwal + tanggal, atau
`replyTo.id` → run → jadwal + tanggal) → validasi (jadwal aktif, tanggal bukan
masa lalu, tanggal ada di pola atau `is_extra`, belum dibatalkan) → tulis/ubah
baris `exceptions` (`cancelled_at`, `note`, `cancel_source=webhook`,
`cancelled_by`) → semua run **pending** tanggal itu menjadi `cancelled` →
kirim pengumuman libur ke semua target → balas konfirmasi.

**Dari website:** tombol **Batalkan** pada tanggal yang sama
(`cancel_source=web`), plus checkbox pengumuman (default aktif).

**Idempoten:** tanggal yang sudah `cancelled_at` tidak dikirimi pengumuman
kedua; balasan bot menyebut "sudah dibatalkan sebelumnya".

**Retry pengumuman:** `ScheduleRunner` mengulang pengumuman yang gagal maksimal
3× (kolom `announce_attempts` di `exceptions`), dan halaman detail menyediakan
tombol kirim ulang.

## 4. Skema baru

### 4.1 `scheduled_notifications` — jadwal latihan + template

```php
$table->uuid('id')->primary();
$table->string('code', 12)->unique();        // TCFIR — dipakai /cancel-schedule
$table->string('name', 120);                 // TC Masjid Al Firdaus
$table->text('location')->nullable();        // "SMK Al Firdaus ... ( https://maps.app.goo.gl/... )"
$table->json('days_of_week');                // [3] = Rabu (ISO 1..7)
$table->time('training_time');               // 19:30
$table->date('start_date');
$table->date('end_date')->nullable();
$table->text('message');                     // template pesan pengingat
$table->boolean('is_active')->default(true);
$table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
$table->timestamps();
$table->softDeletes();
```

`location` = teks bebas satu baris, **boleh berisi link Maps di dalamnya**,
sehingga template cukup menulis `🛖 : {tempat}` dan hasilnya persis seperti
contoh pesan. Tidak ada parsing/struktur Maps.

### 4.2 `scheduled_notification_reminders` — pengingat

```php
$table->uuid('id')->primary();
$table->foreignUuid('scheduled_notification_id')
    ->constrained('scheduled_notifications')->cascadeOnDelete();
$table->unsignedInteger('offset_minutes');   // 10080 = H-7, 1440 = H-1, 360 = H-6 jam
$table->unsignedSmallInteger('sort_order')->default(0);
$table->timestamps();
$table->unique(['scheduled_notification_id', 'offset_minutes'], 'snr_schedule_offset_unique');
```

Maksimal 5 baris per jadwal (validasi), offset > 0 dan ≤ 60 hari, tidak boleh
duplikat.

### 4.3 `scheduled_notification_exceptions` — pengecualian per tanggal

Satu baris = satu tanggal latihan yang **menyimpang** dari pola: jam/tempat
berubah, tanggal libur, atau tanggal tambahan (pindah hari).

```php
$table->uuid('id')->primary();
$table->foreignUuid('scheduled_notification_id')
    ->constrained('scheduled_notifications')->cascadeOnDelete();
$table->date('activity_date');               // tanggal latihan yang dipengaruhi
$table->time('training_time')->nullable();   // override jam (null = ikut jadwal)
$table->text('location')->nullable();        // override tempat (null = ikut jadwal)
$table->string('note', 255)->nullable();     // alasan perubahan / alasan libur
$table->boolean('is_extra')->default(false); // tanggal latihan tambahan di luar pola
$table->dateTime('cancelled_at')->nullable();// tanggal ini libur
$table->string('cancel_source', 10)->nullable();
$table->string('cancelled_by', 64)->nullable();
$table->dateTime('announced_at')->nullable();
$table->string('announcement_message_id', 128)->nullable();
$table->unsignedTinyInteger('announce_attempts')->default(0);
$table->dateTime('change_announced_at')->nullable();
$table->timestamps();
$table->unique(['scheduled_notification_id', 'activity_date'], 'sne_schedule_date_unique');
```

Satu tabel menutup tiga kasus: **ubah jam/tempat**, **libur satu tanggal**,
**tanggal tambahan / pindah hari**. Tidak perlu tabel terpisah, dan pembatalan
tidak perlu mengubah status run untuk mencegah planner membuatnya lagi
(planner membaca tabel ini).

### 4.4 `scheduled_notification_runs` — riwayat kirim

```php
$table->uuid('id')->primary();
$table->foreignUuid('scheduled_notification_id')
    ->constrained('scheduled_notifications')->cascadeOnDelete();
$table->foreignUuid('reminder_id')
    ->constrained('scheduled_notification_reminders')->cascadeOnDelete();
$table->dateTime('activity_at');             // waktu latihan (dipakai template)
$table->dateTime('occurrence_at');           // waktu kirim    (dipakai runner)
$table->string('status', 16)->default('pending'); // pending|sent|failed|cancelled|missed
$table->text('message_snapshot')->nullable();
$table->unsignedTinyInteger('attempts')->default(0);
$table->dateTime('next_attempt_at')->nullable();
$table->text('last_error')->nullable();
$table->string('provider_message_id', 128)->nullable()->index();
$table->json('sent_targets')->nullable();
$table->json('error_targets')->nullable();
$table->dateTime('sent_at')->nullable();
$table->dateTime('cancelled_at')->nullable();
$table->string('cancel_reason', 255)->nullable();
$table->timestamps();
$table->unique(['reminder_id', 'activity_at'], 'snr_reminder_activity_unique');
$table->index(['status', 'occurrence_at']);
```

`scheduled_notification_targets` dipertahankan apa adanya (multi-chat sudah
teruji dan dipakai: grup TC + nomor pelatih).

### 4.5 Kolom yang dihapus

| Tabel | Kolom | Alasan |
|---|---|---|
| `scheduled_notifications` | `chat_id`, `chat_label` | Duplikat tabel target |
| | `frequency`, `monthly_mode`, `dates_of_month`, `weeks_of_month` | Diganti `days_of_week` |
| | `advance_days` | Diganti tabel pengingat |
| | `holiday_message` | Pengumuman memakai template global di config |
| `scheduled_notification_runs` | `public_code`, `cancelled_by`, `cancel_source`, `announced_at`, `announcement_message_id` | Khusus fitur pembatalan via chat |

## 5. Aturan perhitungan

- Kemunculan = setiap tanggal pada `[start_date, end_date]` yang
  `dayOfWeekIso ∈ days_of_week`, **ditambah** tanggal `is_extra`, **dikurangi**
  tanggal dengan `cancelled_at`.
- **Rentang satu hari** (`start_date == end_date`) → satu kemunculan, filter hari
  diabaikan (latihan tambahan/pengganti).
- `activity_at` = tanggal + `training_time` efektif (override bila ada).
- `occurrence_at` = `activity_at − offset_minutes`.
- Contoh latihan Rabu 16 Des 2026 19:30:

| Pengingat | Waktu kirim | Tanggal/jam di pesan |
|---|---|---|
| H-7 (10080) | Rab 9 Des 19:30 | Rabu, 16 Desember 2026 · 19:30 |
| H-1 (1440) | Sel 15 Des 19:30 | Rabu, 16 Desember 2026 · 19:30 |
| H-6 jam (360) | Rab 16 Des 13:30 | Rabu, 16 Desember 2026 · 19:30 |

- Pengingat yang waktu kirimnya sudah lewat saat planner jalan tidak dibuat
  (tidak dikirim telat).
- Runner: grace 30 menit, retry maks 3× jeda 5 menit, partial retry per chat —
  sama seperti sekarang.
- Horizon planner 60 hari tanggal latihan.

## 6. Variabel template

| Variabel | Contoh | Dipakai di |
|---|---|---|
| `{nama_jadwal}` | TC Masjid Al Firdaus | pengingat & pengumuman |
| `{hari}` | Rabu | pengingat & pengumuman |
| `{tanggal}` | Kamis, 17 Desember 2026 (hari + tanggal, dihitung saat kirim) | pengingat & pengumuman |
| `{tanggal_angka}` | 17 Desember 2026 (tanpa hari) | pengingat & pengumuman |
| `{jam}` | 19:30 (format D2) | pengingat & pengumuman |
| `{jam_selesai}` | 21:30 (jam selesai; kosong bila tidak diisi) | pengingat & pengumuman |
| `{tempat}` | SMK Al Firdaus ... ( https://maps.app.goo.gl/... ) | pengingat & pengumuman |
| `{alasan}` | hujan deras | pengumuman saja |

### 6.1 Pesan pengumuman bisa diubah per jadwal

`holiday_message` (pesan libur) dan `change_message` (pesan perubahan jam/tempat)
disimpan per jadwal. Bila dikosongkan, dipakai template bawaan di
`config/notifications.php`. Variabel yang sama berlaku (termasuk `{alasan}`).

Template pengingat (disimpan per jadwal):

```
ASSALAMUALAIKUM WR WB

LATIHAN TRAINING CENTRE SMI JAKARTA BARAT

Jadwal Latihan

🗓️ : {hari}, {tanggal}
⏰ : {jam} ( Ba'da Isya ) - Selesai
👕 : Celana Training / Silat + Baju Jersey / Kaos Berwarna Hitam ⚫
🛖 : {tempat}

Catatan
- Menggunakan Deker atau Batok
- Datang Tepat Waktu
- Membawa air minum 1,5 liter minimal
- Membawa handuk kecil
- Apabila Hujan Otomatis Latihan Diliburkan
- Membawa Uang Rp.5.000 Kas
- Menggunakan Sepatu Wajib

COACH TIM SMI Jakarta Barat🔥🔥
```

Template pengumuman libur (default, config):

```
*Latihan Libur*

{nama_jadwal}
{hari}, {tanggal}
Alasan: {alasan}

Mohon maaf atas ketidaknyamanannya.
```

Template pengumuman perubahan jadwal (default, config):

```
*PERUBAHAN JADWAL LATIHAN*

{nama_jadwal}

🗓️ : {hari}, {tanggal}
⏰ : {jam}
🛖 : {tempat}

Catatan: {alasan}

Mohon diperhatikan. Terima kasih.
```

## 7. Alur kasus operasional

### 7.1 Latihan normal

Planner membuat run untuk setiap tanggal × pengingat → runner mengirim sesuai
`occurrence_at`. Tidak ada aksi admin.

### 7.2 Latihan **tidak libur**, jam dan/atau tempat berubah

Contoh: Rabu 16 Des 19:30 di Al Firdaus → pindah ke GOR Gondrong jam 20:30
karena hujan. Pengingat H-7 (9 Des) sudah terkirim dengan info lama; H-1 dan
H-6 jam masih menunggu.

**Aksi admin:** halaman detail → baris tanggal 16 Des → tombol **Ubah**.

Isi modal:

| Field | Default | Contoh |
|---|---|---|
| Jam latihan | jam jadwal (19:30) | 20:30 |
| Tempat | lokasi jadwal | GOR Gondrong ( + link Maps ) |
| Alasan | kosong | hujan deras |
| Kirim pemberitahuan perubahan | **aktif** bila sudah ada pengingat terkirim untuk tanggal itu, nonaktif bila belum | aktif |

**Efek setelah disimpan:**

1. Baris `scheduled_notification_exceptions` untuk tanggal tersebut dibuat /
   diperbarui (`training_time`, `location`, `note`).
2. Planner menyusun ulang tanggal itu: `activity_at` = 16 Des 20:30; semua run
   pending tanggal itu diperbarui — H-1 → 15 Des 20:30, H-6 jam → 16 Des 14:30.
   Run `sent`/`failed` tidak disentuh.
3. Pesan pengingat berikutnya dirender ulang saat dikirim, memakai `{jam}` dan
   `{tempat}` yang baru. **Template tidak perlu diedit.**
4. Bila pemberitahuan dicentang: pesan *PERUBAHAN JADWAL LATIHAN* dikirim
   sekarang ke semua chat target, `change_announced_at` diisi. Bila gagal,
   muncul flash error + tombol **Kirim ulang pemberitahuan**.
5. Halaman detail menandai tanggal itu dengan badge **Diubah**.

**Yang tidak dilakukan sistem:** menarik kembali pengingat yang sudah terkirim.
Koreksinya adalah pesan perubahan (langkah 4).

### 7.3 Latihan libur

Halaman detail → tanggal → **Batalkan** → alasan wajib → checkbox
**Kirim pengumuman libur** (default aktif).

Efek: `exceptions.cancelled_at` diisi; semua run pending tanggal itu menjadi
`cancelled`; run `sent` tetap sebagai riwayat; pengumuman libur dikirim bila
dicentang. Planner tidak akan membuat ulang tanggal itu.

### 7.4 Latihan pindah hari (Rabu → Kamis)

Dua langkah, keduanya di UI:

1. **Batalkan** tanggal Rabu (alasan: "pindah ke Kamis"), centang pengumuman.
2. **Tambah tanggal khusus** (Kamis, jam 20:00, tempat GOR, `is_extra`).
   Planner membuat run untuk tanggal itu **memakai daftar pengingat jadwal
   induk**, jadi tidak perlu mengisi pengingat lagi.

### 7.5 Kembali ke normal

Detail → tanggal yang diubah → **Hapus perubahan** → baris exception dihapus →
planner mengembalikan jam/tempat dan waktu kirim pengingat ke pola jadwal
(selama tanggal itu masih dalam rentang dan belum lewat).

### 7.6 Tepi kasus

| Kasus | Perilaku |
|---|---|
| Perubahan membuat waktu kirim pengingat sudah lewat (mis. sekarang 15:00, H-6 jam harusnya 13:30) | Pengingat itu tidak dikirim; UI menandai **Terlewat** + tombol **Kirim sekarang** |
| Semua pengingat tanggal itu sudah terkirim | Tidak ada run baru; hanya pemberitahuan perubahan |
| Ubah jam dua kali | Exception diperbarui, run pending menyesuaikan, tidak ada baris dobel |
| Tanggal yang diubah sudah lewat | Ditolak (hanya hari ini / mendatang) |
| Run yang sudah dibatalkan admin | Planner tidak menghidupkan kembali |
| Template pesan diubah | Berlaku untuk pengiriman berikutnya; run `sent` menyimpan `message_snapshot` lama |
| Zona waktu | Tetap `notifications.schedules.timezone` (`Asia/Jakarta`) |

## 8. Idempotensi & edit jadwal

- Planner memakai `updateOrCreate` dengan kunci `(reminder_id, activity_at)`.
  Mengubah jam latihan / offset pengingat memperbarui `occurrence_at` baris yang
  sama, bukan membuat baris baru → bug "run dobel setelah jam diubah" (Bug #2 di
  evidence) tidak mungkin terjadi lagi, tanpa tiga helper penambal.
- Run `sent` tidak pernah diubah/dihapus; pending yang tanggalnya tidak lagi
  cocok dihapus; run final lain tetap sebagai riwayat.
- Nonaktifkan jadwal → pending dibatalkan (`system`); aktifkan kembali → pending
  dibuat ulang.
- Tombol **Susun ulang** dipertahankan untuk memaksa planner jalan.

## 9. UI

### 9.1 Menu & daftar

Menu *Master Data → **Reminder Latihan***.

| Nama | Jadwal | Pengingat | Chat | Latihan berikutnya | Status | Aksi |
|---|---|---|---|---|---|---|
| TC Masjid Al Firdaus | Rabu 19:30 | H-7, H-1, H-6j | Grup Al Firdaus | Rab 16 Des 2026 19:30 | Aktif | detail/edit/aktif/hapus |

### 9.2 Form (4 blok)

1. **Info**: nama, chat tujuan (baris dinamis), status aktif.
2. **Jadwal latihan**: checkbox hari, jam latihan, tempat (`{tempat}`), tanggal
   mulai, tanggal selesai.
3. **Pengingat**: baris `[angka] [menit|jam|hari]` + tambah/hapus (maks 5),
   label otomatis (`H-7`, `H-1`, `H-6 jam`), plus pratinjau:
   "Latihan Rab 16 Des 19:30 → H-7 dikirim Rab 9 Des 19:30".
4. **Pesan**: template pengingat + daftar variabel + **Pratinjau** (render untuk
   tanggal latihan berikutnya) + **Kirim tes** (mode test yang sudah ada).

### 9.3 Detail per tanggal

```
Rabu, 16 Desember 2026 · 19:30      [Ubah] [Batalkan]
  H-7    dikirim 9 Des 19:30        Terkirim
  H-1    dikirim 15 Des 20:30       Menunggu     ← ikut jam baru
  H-6 j  dikirim 16 Des 14:30       Menunggu
```

Riwayat: 20 tanggal terakhir. Filter status (menunggu/terkirim/gagal/dibatalkan).

## 10. Kode yang dihapus / dipertahankan / ditambah

### Dihapus (±700 baris termasuk test)

`ScheduledNotificationAdvanceDaysTest`, mode bulanan di `OccurrenceCalculator`,
`Occurrence::advanceDays()`,
`SchedulePlanner::cancelSupersededPending/cancelStalePending/cancelOrphanRuns`,
bagian `ScheduleRunner` yang mencocokkan run lewat `public_code`, dan kolom di
4.5.

`/cancel-schedule` **tidak dihapus** (D1): parser, service, responder, command,
`HolidayAnnouncer`, serta routing webhook tetap ada; isinya disesuaikan ke
pembatalan level tanggal (lihat 3.5).

### Dipertahankan

Multi-chat target, `WhatsAppChannel` + `NOTIF_TEST_MODE`, runner (grace, retry,
partial retry, log `cron`), cron `notification:plan`/`notification:run`,
mekanisme variabel + pratinjau + kirim tes, `/libur` (absensi).

### Ditambah

- `scheduled_notification_reminders` + `scheduled_notification_exceptions`
  (model + validasi).
- Kolom `location` di jadwal, variabel `{jam}` dan `{tempat}`.
- `AnnouncementSender` (±60 baris): kirim pengumuman libur / perubahan ke semua
  target, sekali panggil dari UI, tanpa retry otomatis.
- Aksi UI: **Ubah** (jam/tempat per tanggal), **Batalkan**, **Tambah tanggal
  khusus**, **Hapus perubahan**, **Kirim sekarang** (untuk run `missed`).
- Permission middleware pada route (`notif-jadwal_list/create/edit/delete`) —
  sekarang `authorize()` selalu `true` dan route tanpa `can:`.

## 11. Migrasi

1. Migration: buat `..._reminders` dan `..._exceptions`; tambah `reminder_id` di
   run; ubah `occurrence_at`; hapus kolom 4.5.
2. Data lama: satu pengingat per jadwal (`offset_minutes = advance_days × 1440`).
3. Data UAT lokal (6 jadwal, 70 run) **dihapus** sesuai D5 — tidak dikonversi.
4. Label UI diganti "Reminder Latihan"; nama internal (route, model, namespace)
   tidak diubah agar diff kecil.

## 12. Dampak test

| Test | Perlakuan |
|---|---|
| `OccurrenceCalculatorTest` | Tulis ulang: hari + rentang + sekali jalan + exception + zona waktu |
| `MessageTemplateTest` | Tambah `{jam}` dan `{tempat}` |
| `ScheduledNotificationTest` | Sesuaikan: pengingat ganda, H-6 jam, upsert, ubah jam/tempat, libur |
| `ScheduledNotificationCrudTest` | Sesuaikan form baru, permission, modal ubah/batal |
| `ScheduledNotificationAdvanceDaysTest` | Dihapus |
| `CancelScheduleWebhookTest` | **Dipertahankan**, disesuaikan ke pembatalan per tanggal |
| `CancelScheduleParserTest` | **Dipertahankan** (format perintah tidak berubah) |

## 13. Keputusan (final)

| # | Keputusan | Status |
|---|---|---|
| D1 | `/cancel-schedule` dipertahankan, dipindah ke level tanggal (lihat 3.5) | **Disetujui** |
| D2 | `{jam}` = `19:30` | Disetujui |
| D3 | Satu template untuk semua pengingat | Disetujui |
| D4 | Satuan menit/jam/hari, maksimal 5 pengingat | Disetujui |
| D5 | Data UAT lokal dihapus | Disetujui |
| D6 | Checkbox pemberitahuan aktif otomatis bila sudah ada pengingat terkirim | Disetujui |
| D7 | Tanggal khusus / pindah hari masuk v1 | Disetujui |
| D8 | Template pengumuman global di config | Disetujui |

Tidak ada keputusan terbuka; implementasi berjalan per fase di bagian 14.

## 14. Perkiraan pekerjaan

| Fase | Isi | Status |
|---|---|---|
| 1 | Migration `reminders`/`exceptions` + `location` + `reminder_id`; model; `ReminderCalculator`; `{jam}`/`{tempat}` di `MessageTemplate` | **Selesai 16 Des 2026** |
| 2 | `ReminderPlanner` (upsert `reminder_id`+`activity_at`), `ReminderRunner`, `AnnouncementSender`, `CancelScheduleService` level tanggal, webhook disesuaikan | **Selesai 16 Des 2026** |
| 3 | Form/daftar/detail baru + modal ubah/batal + tanggal khusus + pratinjau waktu kirim | **Selesai 16 Des 2026** |
| 4 | Hapus mode bulanan/H-N/`public_code` (migrasi cutover), data UAT dibersihkan, suite hijau | **Selesai 16 Des 2026** |
| 5 | Permission middleware pada route + tombol "Kirim sekarang" untuk run `missed` di UI | **Belum** |

## 15. Hasil implementasi & uji (16 Des 2026)

### 15.1 Ringkasan kode

| File | Peran |
|---|---|
| `App\Services\Notification\Reminder\ReminderCalculator` | tanggal latihan (hari + rentang + sekali jalan + exception) dan waktu kirim |
| `App\Services\Notification\Reminder\ReminderPlanner` | upsert run, purge pending basi, cancel pending/orphan |
| `App\Services\Notification\Reminder\ReminderRunner` | kirim due, grace 30 mnt, retry 3×, partial retry per chat, `--force` mengirim ulang `missed` |
| `App\Services\Notification\Reminder\AnnouncementSender` | pengumuman libur & perubahan jam/tempat ke semua target |
| `App\Services\Notification\Schedule\Cancel*` | `/cancel-schedule` per tanggal (`kode-tanggal` atau balas pesan) |
| `ScheduledNotificationController` | CRUD + aksi per tanggal (`change-date`, `cancel-date`, `reset-date`, `announce-date`, `extra`) |

Tabel: `scheduled_notifications` (kode, nama, tempat, hari, jam latihan,
rentang, template), `..._reminders` (offset menit), `..._exceptions`
(jam/tempat/libur/tanggal khusus + metadata pembatalan),
`..._targets`, `..._runs` (`reminder_id`, `offset_minutes`, `activity_at`,
`occurrence_at`, status, retry, snapshot).

Dihapus: `OccurrenceCalculator`, `Occurrence`, `SchedulePlanner`,
`ScheduleRunner`, `HolidayAnnouncer`, kolom `frequency`/`monthly_*`/
`advance_days`/`holiday_message`/`public_code`/`cancelled_by`/`cancel_source`
(run)/`announced_at`(run)/`announcement_message_id`(run),
`ScheduledNotificationAdvanceDaysTest`.

### 15.2 Uji otomatis

```
tests/Unit/Notification            : 243 passed (714 assertions)
tests/Feature/ReminderScheduleTest : 11 passed
tests/Feature/ReminderScheduleCrudTest : 10 passed
tests/Feature/CancelScheduleWebhookTest : 7 passed
```

Cakupan baru: planner per pengingat × tanggal, idempotensi, refresh saat hari
berubah, kirim sekali + isi pesan (`{hari}`, `{tanggal}`, `{jam}`, `{tempat}`),
grace → `missed`, `--force`, ubah jam/tempat menghitung ulang waktu kirim,
ubah jam yang membuat pengingat terlewat, batal per tanggal + pengumuman,
batal idempoten, tanggal khusus, nonaktif/aktif kembali, mode test, validasi
form, CRUD, webhook kode/balasan/unauthorized/kode tanpa tanggal.

### 15.3 Uji kirim nyata (`NOTIF_TEST_MODE=true`)

Jadwal sementara `UJILIVE` (Rabu 16 Des 2026 19:04, pengingat 2 menit sebelum):

| Langkah | Hasil |
|---|---|
| `notification:plan --id=...` | 1 run `occurrence=2026-12-16 19:02`, `activity=2026-12-16 19:04` |
| `notification:run --dry-run` | Due 1, 0 HTTP |
| `NOTIF_TEST_MODE=true notification:run` | Due 1, **Terkirim 1**, `status=sent`, `provider_message_id=3EB02C09FD626BC0274875` |
| Isi `message_snapshot` | `Rabu, 16 Desember 2026`, `19:04 ( Ba'da Isya ) - Selesai`, `Masjid Al Firdaus ( https://maps.app.goo.gl/xvfgPEyRVzFpoicq7?g_st=aw )` |

Jadwal uji sudah dihapus; database kembali bersih (0 jadwal, 0 run).

### 15.4 Catatan terbuka

1. Permission middleware (`can:notif-jadwal_*`) belum dipasang di route.
2. Run `missed` hanya bisa dikirim ulang lewat `notification:run --id=... --force`;
   belum ada tombol "Kirim sekarang" di halaman detail.
3. `php artisan migrate:fresh` masih gagal karena migrasi Spatie lama (bukan
   bagian fitur ini); migrasi fitur berjalan normal dengan `migrate`.
