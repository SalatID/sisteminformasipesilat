# Rencana Implementasi: Dokumentasi Latihan sebagai Media WhatsApp & Telegram

> Status: **rencana** (belum diimplementasikan).
> Disusun 28 November 2026 berdasarkan diskusi dengan pemilik proses.
> Dokumen terkait: `docs/rencana-implementasi-notifikasi-telegram-whatsapp.md`.
> Evidence: `docs/evidence/dokumentasi-media/` (dibuat saat pelaksanaan).

## 1. Ringkasan

Saat ini notifikasi laporan absensi mengirim dokumentasi latihan sebagai
**daftar link Google Drive** di dalam teks:

```
*Foto Latihan*:
1. Foto 1: https://drive.google.com/open?id=1rC2fd...
2. Foto 2: https://drive.google.com/open?id=1DgDoK...
```

Penerima harus membuka link satu per satu, dan di WhatsApp tidak ada pratinjau.
Fitur ini mengubahnya menjadi **pengiriman media seperti WhatsApp biasa**:

1. File diunduh dari Google Drive ke cache privat server.
2. Foto dikirim sebagai **foto**, video dikirim sebagai **video**.
3. Teks laporan menjadi **caption** pada media pertama.
4. Mendukung **lebih dari satu lampiran** (maks 5).
5. File yang gagal/terlalu besar tetap ditampilkan sebagai link (tidak hilang).

Contoh hasil yang diterima di grup:

```
[Foto 1 + caption]
Absensi Latihan

Unit: SD Karawaci 08
PJ Unit: @62812xxxxxx (Zaenal Arifin)
Tanggal Latihan: 27/11/2026
...
Dokumentasi: 2 foto dan 1 video

[Foto 2]
[Video 1]
```

## 2. Keputusan pemilik proses

| # | Keputusan | Tanggal |
|---|---|---|
| K1 | Sumber dokumentasi tetap **Google Form → Google Drive**. Aplikasi mengunduh file dari link Drive ke server, lalu meneruskannya sebagai media. | 26 Nov 2026 |
| K2 | File disimpan sebagai **cache sementara**, bukan arsip permanen. Drive tetap sumber kebenaran. | 28 Nov 2026 |
| K3 | Retensi: file **terkirim** dihapus setelah **1 hari**; file **gagal** dihapus setelah **7 hari**. | 28 Nov 2026 |
| K4 | Batas jumlah lampiran: **maks 5 file** per laporan. Kelebihan menjadi link teks. | 26 Nov 2026 |
| K5 | Batas ukuran: file **> 10 MB** tidak dikirim sebagai media, hanya link. | 28 Nov 2026 |
| K6 | Transport ke WAHA **selalu `file.data` (base64)**, tidak pernah `file.url`. | 28 Nov 2026 |
| K7 | Teks laporan ditempel sebagai **caption pada media pertama yang berhasil**. | 28 Nov 2026 |
| K8 | Jika teks > **1.024 karakter**, teks dikirim lebih dulu sebagai pesan terpisah (dengan mention), lalu media **tanpa caption**. | 28 Nov 2026 |
| K9 | Jika **tidak ada satu pun** media+caption terkirim, susulkan pesan berisi link. Jika minimal satu berhasil, media gagal **diabaikan**. | 28 Nov 2026 |
| K10 | Channel: **WhatsApp (WAHA) + Telegram**. Telegram mengirim album bila memungkinkan. | 26 Nov 2026 |
| K11 | Throughput tidak dibatasi; asumsi realistis < 10 laporan per siklus. | 28 Nov 2026 |
| K12 | Teks laporan menampilkan baris ringkasan `Dokumentasi: N foto dan M video` | 28 Nov 2026 |
| K13 | Cache disimpan **privat** di `storage/app/attendance_media/`; akses dari browser lewat route ber-auth, bukan URL publik. | 28 Nov 2026 |
| K14 | `attendance:import` **tidak diubah**; `attendances.attendance_image` tetap sumber daftar link. | 28 Nov 2026 |

## 3. Ruang lingkup

### Termasuk

- Tabel `attendance_media` + model, mencatat state per file per provider.
- `DriveLinkResolver` untuk mem-parse link Drive (`open?id=`, `/file/d/`).
- `MediaDownloader` dengan validasi MIME asli, ukuran, dan total.
- `MediaCache` untuk path, penamaan, dan pembersihan.
- `sendMedia()` pada kontrak channel, `WhatsAppChannel`, dan `TelegramChannel`.
- Integrasi ke `AttendanceMessageBuilder` dan `AttendanceReportDispatcher`.
- Command `attendance:media:cleanup` + jadwal harian.
- Baris ringkasan dokumentasi pada teks laporan.
- Route ber-auth untuk melihat media dari halaman detail absensi (opsional, lihat Fase 5).
- Unit test, feature test, dan skenario UAT.

### Tidak termasuk

- Mengubah alur Google Form atau Google Sheet.
- Mengubah `attendance:import`.
- Menyimpan arsip media permanen.
- Upload media langsung dari aplikasi (form absensi web).
- Kompresi/transcode video di sisi aplikasi.
- Konversi HEIC → JPEG.
- Album WhatsApp (WhatsApp tidak mendukung album bot).
- Penanganan dokumen non-foto/non-video (PDF, dsb.).

## 4. Temuan verifikasi (28 Nov 2026)

Sebelum menulis rencana, asumsi diuji ke data nyata dan ke spesifikasi WAHA.

### 4.1 Format link di sheet produksi

Diambil langsung dari CSV Google Sheet yang dipakai `attendance:import`:

```
https://drive.google.com/open?id=1rC2fdVQcS9SdEHWo8KQSCJdW6u_JTN5E, https://drive.google.com/open?id=1DgDoKViqU8zWnzi9G-Qw5f4IajKBLo6z
```

**Implikasi:** bentuk dominan adalah `open?id=ID`, **bukan** `/file/d/ID/view`.
Resolver wajib menangani keduanya (dan `uc?id=`, `/file/d/`, `?id=`).

### 4.2 Download dari Drive terbukti berjalan

Diuji dengan `GET https://drive.google.com/uc?export=download&id=ID`:

| File | Content-Type | Ukuran | Waktu |
|---|---|---|---|
| Foto 1 | `image/jpeg` | 0,28 MB | 3,0 s |
| Foto 2 | `image/jpeg` | 0,27 MB | 1,5 s |
| Video 1 | `video/mp4` | 4,71 MB | 7,7 s |

**Implikasi:**
- File publik dapat diunduh langsung tanpa API key Drive.
- Ukuran file kecil (Google Form membatasi 10 MB/file), sehingga batas 10 MB
  praktis tidak pernah terlanggar.
- **Bottleneck adalah waktu**, bukan ukuran: 5 lampiran dapat memakan 10–40 detik.

### 4.3 Skema WAHA

Diperiksa dari `https://waha.devlike.pro/swagger/openapi.json`:

| Endpoint | Field wajib | Catatan |
|---|---|---|
| `POST /api/sendImage` | `chatId`, `file`, `session` | Mendukung `caption` dan `mentions`. Tidak ada `convert`. |
| `POST /api/sendVideo` | `chatId`, `file`, `convert`, `session` | `convert` **wajib dikirim eksplisit**. Mendukung `caption`, `mentions`. |
| `POST /api/sendFile` | `chatId`, `file`, `session` | Untuk dokumen (tidak dipakai di v1). |

`file` menerima `{ mimetype, filename, data }` (base64) atau
`{ mimetype, filename, url }`.

**Implikasi:**
- Caption **dan** mention dapat digabung pada media → rencana K7 aman.
- `sendVideo` harus mengirim `convert: false` secara eksplisit, jika tidak
  request ditolak.
- WAHA tidak punya konversi gambar; foto non-JPEG berisiko. Lihat risiko §16.

### 4.4 Lingkungan runtime

| Item | Nilai | Catatan |
|---|---|---|
| PHP | 8.3.29 | composer mensyaratkan `^8.2` |
| Laravel | 12 | `laravel/framework ^12.0` |
| `memory_limit` (lokal) | 512 M | Produksi **belum diverifikasi** |
| `max_execution_time` (lokal) | 0 | Produksi **belum diverifikasi** |
| `post_max_size` (lokal) | 2 G | Tidak relevan (request keluar) |
| `WAHA_URL` | host remote | WAHA berjalan di mesin terpisah |
| `APP_URL` | `http://localhost` (dev) | Karena itu `file.url` tidak dapat diandalkan |

**Implikasi:** base64 membengkak ±33% dan menyimpan salinan di memori.
Peak per file ≈ 3,5× ukuran file. Video 10 MB ≈ 35 MB peak. Batas 10 MB dipilih
agar aman pada `memory_limit` 128 M–256 M yang umum di shared hosting.

## 5. Skema database

### 5.1 Tabel `attendance_media`

```php
Schema::create('attendance_media', function (Blueprint $table) {
    $table->uuid('id')->primary();
    $table->foreignUuid('attendance_id')
        ->constrained('attendances')->cascadeOnDelete();

    $table->string('drive_file_id', 191);       // ID Drive (kunci dedup)
    $table->text('source_url');                 // link asli dari sheet
    $table->string('kind', 10)->nullable();     // image|video
    $table->string('mime', 100)->nullable();    // MIME hasil deteksi isi file
    $table->unsignedBigInteger('size_bytes')->nullable();

    $table->string('path', 255)->nullable();    // relatif storage/app/attendance_media
    $table->string('status', 20)->default('pending');
    // pending | downloaded | sent | partial | failed | skipped

    $table->unsignedTinyInteger('attempts')->default(0);
    $table->json('sent_channels')->nullable();  // ["whatsapp","telegram"]
    $table->text('error')->nullable();

    $table->timestamp('sent_at')->nullable();
    $table->timestamp('failed_at')->nullable();
    $table->timestamps();

    $table->unique(['attendance_id', 'drive_file_id'], 'am_attendance_drive_unique');
    $table->index(['status', 'sent_at'], 'am_status_sent_index');
    $table->index(['status', 'failed_at'], 'am_status_failed_index');
});
```

**Alasan tabel, bukan sidecar JSON:** status harus dilacak per provider (satu
file bisa sukses di WhatsApp tetapi gagal di Telegram), plus `attempts` dan
timestamp untuk aturan retensi K3. Query cleanup menjadi satu `WHERE`.

### 5.2 Arti `status`

| Status | Arti | Cleanup |
|---|---|---|
| `pending` | Baris dibuat, belum diunduh | Tidak dihapus (belum ada file) |
| `downloaded` | File ada di cache, belum terkirim | Tidak dihapus |
| `sent` | Terkirim ke **semua** provider target | Hapus setelah **1 hari** (`sent_at`) |
| `partial` | Terkirim ke sebagian provider | Hapus setelah **7 hari** (`sent_at`) — file masih dibutuhkan provider yang gagal |
| `failed` | Gagal unduh/validasi | Hapus setelah **7 hari** (`failed_at`) |
| `skipped` | Melebihi batas jumlah/ukuran/total | Tidak ada file; tidak dihapus |

`partial` sengaja ada agar retensi tidak menghapus file yang masih dibutuhkan
provider yang gagal (mis. WhatsApp sukses, Telegram gagal → file tetap ada
untuk retry Telegram).

### 5.3 Relasi

```php
// Attendance
public function media(): HasMany
{
    return $this->hasMany(AttendanceMedia::class);
}
```

## 6. Struktur file

### 6.1 File baru

| File | Tanggung jawab |
|---|---|
| `database/migrations/2026_11_28_000000_create_attendance_media_table.php` | Tabel §5.1 |
| `app/Models/AttendanceMedia.php` | Model + cast + relasi |
| `app/Services/Notification/Media/DriveLinkResolver.php` | Parse link → `drive_file_id`, validasi host |
| `app/Services/Notification/Media/MediaDownloader.php` | Unduh, deteksi MIME, validasi ukuran |
| `app/Services/Notification/Media/MediaCache.php` | Path, penamaan, `delete()`, statistik |
| `app/Services/Notification/Media/MediaResolver.php` | Orkestrasi maks 5 file + hasil `{send, links}` |
| `app/Services/Notification/Media/MediaResult.php` | DTO hasil resolusi per file |
| `app/Console/Commands/CleanupAttendanceMediaCommand.php` | `attendance:media:cleanup` |
| `app/Console/Commands/DownloadAttendanceMediaCommand.php` | `attendance:media:download` (bantu Fase 2, boleh dihapus setelahnya) |
| `tests/Unit/Notification/Media/DriveLinkResolverTest.php` | §15 |
| `tests/Unit/Notification/Media/MediaDownloaderTest.php` | §15 |
| `tests/Unit/Notification/Media/MediaResolverTest.php` | §15 |
| `tests/Unit/Notification/Media/MediaCacheTest.php` | §15 |
| `tests/Feature/AttendanceMediaDispatchTest.php` | §15 |
| `tests/Feature/CleanupAttendanceMediaTest.php` | §15 |

### 6.2 File yang diubah

| File | Perubahan |
|---|---|
| `app/Services/Notification/Contracts/NotificationChannel.php` | Tambah `sendMedia()` |
| `app/Services/Notification/Channels/WhatsAppChannel.php` | `sendImage()`/`sendVideo()` via base64 |
| `app/Services/Notification/Channels/TelegramChannel.php` | `sendMediaGroup()` + fallback individual |
| `app/Services/Notification/NotificationManager.php` | `sendMedia()` lintas provider |
| `app/Services/Notification/AttendanceMessageBuilder.php` | Link hanya untuk fallback + baris ringkasan |
| `app/Services/Notification/AttendanceReportDispatcher.php` | Alur 6 langkah §7 |
| `config/notifications.php` | Blok `media` §12 |
| `.env.example` | Variabel baru §12 |
| `app/Console/Kernel.php` | Jadwal `attendance:media:cleanup` harian |
| `app/Http/Controllers/AttendanceController.php` | Route media ber-auth (Fase 5, opsional) |
| `routes/web.php` | Route media ber-auth (Fase 5, opsional) |

### 6.3 Yang **tidak** disentuh

- `app/Console/Commands/ImportAttendanceCommand.php`
- `attendances.attendance_image` dan migrasinya
- `resources/views/pages/admin/attendance/coach/list.blade.php`
- Teks laporan, format mention, guard interval, retry per provider
- `NotificationRunGuard`

## 7. Alur pengiriman

`AttendanceReportDispatcher::dispatch()` menjadi:

```
1. AMBIL
   $links = split(attendance.attendance_image, ',')  // buang kosong & duplikat
   jika kosong → perilaku lama (teks tanpa media)

2. RESOLVE (MediaResolver)
   untuk tiap link sampai maks 5:
       a. DriveLinkResolver → drive_file_id valid?  tidak → masuk $linksFallback
       b. baris attendance_media sudah ada & file cache ada? → pakai (tanpa unduh)
       c. unduh (MediaDownloader)
            - gagal HTTP / bukan image|video / > 10 MB → status skipped|failed → $linksFallback
            - total kumulatif > 25 MB → sisa → $linksFallback
            - sukses → simpan, status downloaded, masuk $mediaToSend
   link ke-6 dst. → $linksFallback

3. SUSUN TEKS
   buildAttendanceReport(...) dengan daftar $linksFallback + baris ringkasan
   $caption = teks lengkap
   jika mb_strlen($caption) > 1024 → $kirimTeksDulu = true, $caption = null

4. KIRIM
   jika $kirimTeksDulu → kirim teks (dengan mention) lebih dulu
   untuk tiap provider target:
       kirim media satu per satu:
           caption hanya pada media PERTAMA yang sukses di provider itu
           (WhatsApp: sendImage/sendVideo; Telegram: media group sekali)
   jika tidak ada media sama sekali:
       kirim teks saja (perilaku lama)

5. SUSULKAN (khusus K9)
   jika TIDAK ADA media+caption terkirim untuk suatu provider:
       kirim pesan teks berisi link media yang gagal
   jika minimal satu berhasil:
       media gagal diabaikan (tidak ada pesan tambahan)

6. CATAT
   update attendance_media: status, sent_channels, sent_at/failed_at, attempts, error
   update attendances.notif_sent_channels (provider yang sukses)
   is_notif_send = true hanya jika semua provider aktif sukses
```

### 7.1 Definisi "provider sukses"

| Kondisi | Provider dianggap |
|---|---|
| Caption/teks terkirim (media pertama berhasil atau teks terpisah) | **Sukses** |
| Semua media gagal, tetapi pesan susulan berisi link terkirim | **Sukses** |
| Teks laporan gagal terkirim | **Gagal** |
| Media pertama gagal, tetapi tidak ada susulan yang terkirim | **Gagal** |

Ini mencegah duplikasi laporan pada retry: begitu caption sampai, provider
tidak diulang.

## 8. Aturan media & fallback

| Kondisi file | Perlakuan |
|---|---|
| Foto (image/*) ≤ 10 MB | Kirim sebagai foto |
| Video (video/*) ≤ 10 MB | Kirim sebagai video |
| > 10 MB | Link teks |
| Bukan image/video | Link teks |
| Total kumulatif > 25 MB | Sisa file menjadi link teks |
| File ke-6 dan seterusnya | Link teks |
| Gagal unduh (403/404/timeout) | Link teks |
| Link bukan dari domain Drive yang diizinkan | Link teks |
| Sudah ada di cache | Pakai cache, tanpa unduh ulang |

### 8.1 Normalisasi MIME

MIME ditentukan dari **isi file**, bukan ekstensi atau `Content-Type` respons
(keduanya dapat menipu). Gunakan `finfo`/`getimagesize` untuk gambar dan
pemeriksaan header untuk video.

### 8.2 Penamaan cache

```
storage/app/attendance_media/{sha1(drive_file_id)}.{ext}
```

`ext` diturunkan dari MIME hasil deteksi (`jpg`, `png`, `mp4`, `mov`, dst.).
Nama deterministik memungkinkan dedup tanpa query tambahan.

## 9. Caption & mention

| Aturan | Detail |
|---|---|
| Batas caption | **1.024 karakter** (WhatsApp & Telegram sama) |
| Jika ≤ 1.024 | Teks laporan menjadi `caption` media pertama |
| Jika > 1.024 | Teks dikirim sebagai pesan terpisah lebih dulu, lalu media tanpa caption |
| Mention | Disertakan pada pesan yang membawa teks laporan (caption atau teks terpisah) |
| Telegram | Mention tidak didukung → teks polos (perilaku yang sudah ada) |
| Test mode | Prefix `[TEST]` tetap berlaku, termasuk pada caption |

### 9.1 Baris ringkasan

Ditambahkan di akhir teks laporan, menggantikan daftar link untuk file yang
akan dikirim sebagai media:

```
Dokumentasi: 2 foto dan 1 video
```

Jika tidak ada media yang dikirim (semua fallback), baris ini tidak muncul dan
daftar link tampil seperti sekarang.

## 10. Implementasi channel

### 10.1 Kontrak

```php
public function sendMedia(
    string $path,
    string $kind,          // image|video
    ?string $caption = null,
    array $mentions = [],
): ChannelResult;
```

### 10.2 WhatsApp (WAHA)

```jsonc
POST /api/sendImage
{
  "session": "sessionsmi",
  "chatId": "120363404437691633@g.us",
  "file": {
    "mimetype": "image/jpeg",
    "filename": "foto-1.jpg",
    "data": "<base64>"
  },
  "caption": "Absensi Latihan ...",
  "mentions": ["6281234567890@c.us"]
}
```

```jsonc
POST /api/sendVideo
{
  "session": "sessionsmi",
  "chatId": "120363404437691633@g.us",
  "file": {
    "mimetype": "video/mp4",
    "filename": "video-1.mp4",
    "data": "<base64>"
  },
  "convert": false,
  "caption": "Absensi Latihan ..."
}
```

Catatan:
- `convert: false` **wajib** pada `sendVideo` (field required di skema).
- `mentions` hanya dikirim bila tidak kosong.
- `chatId` mengikuti `resolveChatId()` sehingga **test mode tetap berlaku**.
- Timeout media terpisah: `NOTIF_MEDIA_TIMEOUT` (default 120 detik).
- Base64 dibaca dari disk secara streaming ke string; jangan `file_get_contents`
  berulang.

### 10.3 Telegram

- `sendMediaGroup` dengan `InputMediaPhoto`/`InputMediaVideo` (maks 10 item).
- Caption hanya pada item pertama.
- Jika `sendMediaGroup` gagal (mis. album campuran foto+video ditolak),
  fallback ke `sendPhoto`/`sendVideo` satu per satu.
- Video dikirim via multipart upload (bukan base64 di JSON).

## 11. Retensi & cleanup

Command `attendance:media:cleanup` (harian, `Kernel.php`):

```
1. Hapus file + baris: status = sent AND sent_at < now() - 1 hari
2. Hapus file + baris: status = partial AND sent_at < now() - 7 hari
3. Hapus file + baris: status = failed AND failed_at < now() - 7 hari
4. Hapus file yatim: file di folder cache yang tidak punya baris di DB
5. Laporkan jumlah: deleted_sent, deleted_partial, deleted_failed, deleted_orphan, bytes_freed
```

Pilihan `--dry-run` wajib ada untuk verifikasi.

**Jaring pengaman:** baris `downloaded`/`pending` tidak pernah dihapus oleh
aturan 1–2; aturan 3 hanya menyentuh file yatim (tidak ada baris DB), sehingga
tidak bisa menghapus file yang masih menunggu dikirim.

## 12. Konfigurasi

```env
NOTIF_MEDIA_ENABLED=true
NOTIF_MEDIA_MAX_FILES=5
NOTIF_MEDIA_MAX_BYTES=10485760
NOTIF_MEDIA_MAX_TOTAL_BYTES=26214400
NOTIF_MEDIA_CACHE_SENT_DAYS=1
NOTIF_MEDIA_CACHE_FAILED_DAYS=7
NOTIF_MEDIA_CAPTION_MAX=1024
NOTIF_MEDIA_TIMEOUT=120
NOTIF_MEDIA_CACHE_PATH=attendance_media
```

```php
// config/notifications.php
'media' => [
    'enabled' => (bool) env('NOTIF_MEDIA_ENABLED', true),
    'max_files' => (int) env('NOTIF_MEDIA_MAX_FILES', 5),
    'max_bytes' => (int) env('NOTIF_MEDIA_MAX_BYTES', 10 * 1024 * 1024),
    'max_total_bytes' => (int) env('NOTIF_MEDIA_MAX_TOTAL_BYTES', 25 * 1024 * 1024),
    'cache_sent_days' => (int) env('NOTIF_MEDIA_CACHE_SENT_DAYS', 1),
    'cache_failed_days' => (int) env('NOTIF_MEDIA_CACHE_FAILED_DAYS', 7),
    'caption_max' => (int) env('NOTIF_MEDIA_CAPTION_MAX', 1024),
    'timeout' => (int) env('NOTIF_MEDIA_TIMEOUT', 120),
    'cache_path' => env('NOTIF_MEDIA_CACHE_PATH', 'attendance_media'),
],
```

`NOTIF_MEDIA_ENABLED=false` = perilaku persis seperti sekarang (teks + link),
tanpa download sama sekali. Ini juga menjadi tombol rollback.

## 13. Keamanan

| Risiko | Mitigasi |
|---|---|
| **SSRF** — link dari sheet bisa menunjuk ke IP internal | Whitelist host: `drive.google.com`, `docs.google.com`, `drive.usercontent.google.com`, `lh3.googleusercontent.com`. Tolak skema selain `https`. Tolak IP literal. |
| Foto dokumentasi bocor | Cache **privat** di `storage/app`; tidak ada URL publik. Akses lewat route ber-auth. |
| Path traversal | Nama file deterministik dari `sha1`, ekstensi dari whitelist MIME. |
| File berbahaya menyamar sebagai gambar | Deteksi MIME dari isi file; hanya `image/*` dan `video/*` yang diterima. |
| Base64 raksasa | Batas 10 MB/file dan 25 MB total ditegakkan **sebelum** membaca ke memori. |
| Kebocoran API key di log | Jangan pernah log `file.data`; log hanya nama file, ukuran, dan MIME. |

## 14. Rencana pengujian

### Unit

| Area | Kasus |
|---|---|
| `DriveLinkResolver` | `open?id=`, `/file/d/ID/view`, `uc?id=`, `?id=`; link tanpa ID; host asing; `http://`; IP literal; link kosong |
| `MediaDownloader` | Sukses gambar; sukses video; 403; 404; timeout; file > 10 MB; MIME tidak didukung; total kumulatif lewat batas |
| `MediaCache` | Path deterministik; ekstensi dari MIME; hapus file; deteksi file yatim |
| `MediaResolver` | Maks 5; urutan; link ke-6 jadi fallback; dedup link sama; cache hit tanpa HTTP |
| `AttendanceMessageBuilder` | Link hanya untuk fallback; baris ringkasan; hitungan foto/video; tanpa media = perilaku lama |
| Channel | Payload `sendImage`/`sendVideo` benar (base64, `convert:false`, mention, caption); test mode mengalihkan chat |

### Feature

| Kasus | Harapan |
|---|---|
| Laporan 2 foto + 1 video | 1 caption + 3 media; tidak ada pesan link |
| Teks > 1.024 karakter | 1 pesan teks + 3 media tanpa caption |
| Semua media gagal | 1 pesan teks berisi 3 link |
| Sebagian media gagal | Caption + media sukses; media gagal diabaikan |
| File > 10 MB | Jadi link, media lain tetap terkirim |
| Total > 25 MB | Sisa jadi link |
| `NOTIF_MEDIA_ENABLED=false` | 0 download, 0 request media, teks + link seperti sekarang |
| Retry setelah WhatsApp sukses, Telegram gagal | Telegram saja yang diulang; WhatsApp tidak dobel |
| Cleanup | `sent` 2 hari terhapus; `failed` 8 hari terhapus; `failed` 6 hari tetap; `partial` 8 hari terhapus; `partial` 6 hari tetap; `downloaded` tetap |

### UAT (staging)

| # | Aksi | Harapan |
|---|---|---|
| M1 | Laporan dengan 2 foto dari Drive | 2 foto masuk grup, caption di foto pertama |
| M2 | Laporan dengan 1 video | Video dapat diputar langsung di WhatsApp |
| M3 | Laporan dengan 3 foto + 1 video | 4 media berurutan, jeda ±3 detik |
| M4 | Laporan dengan 6 lampiran | 5 media + 1 link di teks |
| M5 | Link Drive yang file-nya dihapus | Laporan tetap terkirim, link tampil |
| M6 | Laporan dengan teks panjang (pelatih banyak) | Teks terpisah, media tanpa caption |
| M7 | Telegram menerima laporan yang sama | Album rapi (atau individual jika album ditolak) |
| M8 | Retry manual (`resendNotif`) | Tidak ada media dobel |
| M9 | Jalankan `attendance:media:cleanup --dry-run` | Melaporkan jumlah tanpa menghapus |
| M10 | Jalankan cleanup sungguhan | File `sent` 1 hari hilang; `failed` 7 hari hilang |

## 15. Validasi fase dengan SMART

Setiap fase adalah **gate**. Fase berikutnya tidak dimulai sebelum seluruh
kriteria S-M-A-R-T dan gate fase terpenuhi. Jika satu kriteria gagal, perbaiki
dulu di fase yang sama; jangan dilanjutkan.

Definisi:

| Huruf | Arti dalam proyek ini |
|---|---|
| **S** — Specific | Deliverable konkret (file, tabel, command, endpoint). |
| **M** — Measurable | Bukti terukur: jumlah test lulus, jumlah request HTTP, isi log, screenshot, ukuran file. |
| **A** — Achievable | Dependensi sudah tersedia (WAHA, Drive publik, DB, PHP 8.3, AdminLTE). |
| **R** — Relevant | Kaitannya dengan tujuan: dokumentasi latihan terkirim sebagai media, bukan link. |
| **T** — Time-bound | Timebox hari kerja + tanggal target (baseline, dapat digeser). |

Ringkasan gate:

| Fase | Timebox | Gate utama | Bukti |
|---|---|---|---|
| 1 | 2 hari (1–2 Des 2026) | Resolver link + skema DB | `docs/evidence/dokumentasi-media/fase-1-resolver.txt` |
| 2 | 3 hari (3–7 Des 2026) | Download + validasi MIME/ukuran | `fase-2-downloader.txt` |
| 3 | 3 hari (8–10 Des 2026) | Kirim media WA & Telegram | `fase-3-channels.txt` |
| 4 | 4 hari (11–16 Des 2026) | Integrasi builder + dispatcher | `fase-4-dispatch.txt` |
| 5 | 2 hari (17–18 Des 2026) | Retensi, cleanup, akses ber-auth | `fase-5-cleanup.txt` |
| 6 | 5 hari (21–25 Des 2026) | UAT M1–M10 + go-live | `fase-6-uat.md` |

### 15.1 Fase 1 — Fondasi data & resolver link

| Aspek | Kriteria |
|---|---|
| **S** | 1 migrasi `attendance_media`, model `AttendanceMedia`, `DriveLinkResolver`, blok config `media`, `MediaCache` (path + penamaan saja). |
| **M** | `php artisan migrate` sukses dan `migrate:rollback` bersih. Resolver benar untuk **6 bentuk link** (`open?id=`, `/file/d/`, `uc?id=`, `?id=`, dengan/tanpa parameter lain, dengan spasi). **≥ 12 unit test lulus** (termasuk 4 kasus SSRF: host asing, `http://`, IP literal, link kosong). `DriveLinkResolver` menolak 100% host di luar whitelist. Pint bersih. |
| **A** | Hanya butuh DB dev + PHPUnit. Format link sudah diverifikasi dari sheet produksi (§4.1). |
| **R** | Salah parse = seluruh fitur gagal; ini fondasi semua fase. |
| **T** | **2 hari kerja** (1–2 Des 2026). |

**Gate lulus:** 5 link nyata dari sheet produksi (termasuk 1 video) di-parse
menjadi `drive_file_id` yang benar, dibuktikan dengan output command test.

### 15.2 Fase 2 — Downloader & validasi

| Aspek | Kriteria |
|---|---|
| **S** | `MediaDownloader`, `MediaResolver`, `MediaResult`, unit test dengan `Http::fake()`. |
| **M** | Unduh gambar → `image/jpeg`, file tersimpan, `size_bytes` benar. Unduh video → `video/mp4`. Respons 403/404/timeout → status `failed`, tidak ada file tersisa di disk. File 11 MB → `skipped` **tanpa** ditulis ke disk. Total 26 MB → file ke-4 dst. `skipped`. MIME palsu (`.jpg` berisi teks) → ditolak. Maks 5 ditegakkan. Cache hit → **0 request HTTP**. **≥ 15 unit test lulus**. Uji manual 3 link nyata menghasilkan 3 file valid. |
| **A** | Drive publik sudah diverifikasi dapat diunduh (§4.2). `Http::fake()` tersedia di Laravel 12. |
| **R** | Tanpa download yang benar, media tidak akan pernah terkirim. |
| **T** | **3 hari kerja** (3–7 Des 2026). |

**Gate lulus:** `attendance:media:download --dry-run` (command bantu sementara)
menampilkan tabel 3 file nyata: kind, MIME, ukuran, dan status — disetujui.

### 15.3 Fase 3 — Channel media (WA & Telegram)

| Aspek | Kriteria |
|---|---|
| **S** | `sendMedia()` pada kontrak, `WhatsAppChannel`, `TelegramChannel`, `NotificationManager`. |
| **M** | Payload `sendImage` memuat `file.data` base64 yang bila di-decode identik dengan file asli (byte-for-byte). `sendVideo` memuat `convert: false`. Caption hanya pada media pertama. Mention ikut terkirim dan formatnya `628xxx@c.us`. Test mode mengalihkan `chatId` ke `NOTIF_TEST_CHAT_ID` pada **media**, bukan hanya teks. **0 pemakaian `file.url`** (dicek dengan grep). Telegram `sendMediaGroup` dipanggil untuk ≥ 2 foto; fallback individual saat grup gagal. **≥ 10 test lulus**. |
| **A** | Skema WAHA sudah diperiksa (§4.3); endpoint Telegram stabil; `Http::fake()` tersedia. |
| **R** | Ini inti perubahan perilaku: foto jadi foto, video jadi video. |
| **T** | **3 hari kerja** (8–10 Des 2026). |

**Gate lulus:** satu kiriman nyata berisi 2 foto + 1 video ke
`NOTIF_TEST_CHAT_ID`, diverifikasi tampil sebagai media (bukan link), dengan
screenshot sebagai bukti.

### 15.4 Fase 4 — Integrasi builder & dispatcher

| Aspek | Kriteria |
|---|---|
| **S** | `AttendanceMessageBuilder` (link fallback + ringkasan), `AttendanceReportDispatcher` (alur §7), feature test. |
| **M** | Laporan 2 foto + 1 video → **1 caption + 3 media**, **0** pesan link. Teks > 1.024 karakter → **1 pesan teks + 3 media tanpa caption**. Semua media gagal → **1 pesan** berisi 3 link. Sebagian gagal → media gagal **diabaikan** (0 pesan susulan). `NOTIF_MEDIA_ENABLED=false` → **0 request media**. Retry setelah WA sukses + Telegram gagal → **hanya 1** request Telegram, **0** request WA. `is_notif_send` benar pada 4 skenario. **≥ 14 feature test lulus**; seluruh suite lama tetap hijau (regresi 0). |
| **A** | Fase 1–3 sudah memberi resolver, downloader, dan channel. |
| **R** | Menyatukan semuanya menjadi perilaku yang dilihat pengguna. |
| **T** | **4 hari kerja** (11–16 Des 2026). |

**Gate lulus:** `attendance:notify {id} --dry-run` menampilkan rencana kirim
(media apa, caption atau teks terpisah, link apa) untuk 3 laporan nyata, dan
disetujui sebelum kirim sungguhan.

### 15.5 Fase 5 — Retensi, cleanup, akses ber-auth

| Aspek | Kriteria |
|---|---|
| **S** | `CleanupAttendanceMediaCommand`, entri `Kernel.php` (harian), route + controller media ber-auth, test. |
| **M** | Cleanup menghapus `sent` berumur 2 hari, **tidak** menghapus `sent` berumur 20 jam. Menghapus `partial` dan `failed` berumur 8 hari, **tidak** menghapus keduanya pada umur 6 hari. **Tidak** menghapus `downloaded`/`pending` berapa pun umurnya. File yatim terhapus. `--dry-run` = **0 file terhapus**. Laporan jumlah benar. Route media: user tanpa login → **302/403**; user login → **200** dengan MIME benar. **≥ 9 test lulus**. |
| **A** | Filesystem lokal tersedia; permission + middleware auth sudah ada. |
| **R** | Tanpa cleanup, cache tumbuh tanpa batas; tanpa akses ber-auth, admin kehilangan jejak media. |
| **T** | **2 hari kerja** (17–18 Des 2026). |

**Gate lulus:** cleanup dijalankan di staging dengan `--dry-run` lalu sungguhan,
dan `storage/app/attendance_media` kosong dari file kedaluwarsa.

### 15.6 Fase 6 — UAT & go-live

| Aspek | Kriteria |
|---|---|
| **S** | Pelaksanaan UAT M1–M10, aktivasi produksi, monitoring 3 hari, dokumentasi evidence. |
| **M** | **10/10 skenario UAT lulus** (atau penyimpangan dicatat & disetujui). Monitoring 3 hari: **0 media dobel**, **0 laporan gagal kirim** karena media, **0 file > 10 MB lolos**, ukuran cache < **500 MB**. Waktu kirim per laporan (5 media) **≤ 90 detik**. Rollback drill: `NOTIF_MEDIA_ENABLED=false` → **0 request media** dan laporan tetap terkirim dengan link. |
| **A** | Grup produksi, WAHA aktif, Drive tetap publik, ketersediaan pemilik proses untuk sign-off. |
| **R** | Membuktikan fitur bekerja pada data nyata dan tidak mengganggu laporan yang sudah berjalan. |
| **T** | **5 hari kerja** (21–25 Des 2026): UAT 2 hari, go-live 1 hari, monitoring 3 hari. |

**Gate lulus:** sign-off pemilik proses +
`docs/evidence/dokumentasi-media/fase-6-uat.md` berisi 10 skenario, screenshot
WhatsApp & Telegram, dan ringkasan monitoring.

### 15.7 SMART keseluruhan proyek

| Aspek | Kriteria |
|---|---|
| **S** | Dokumentasi latihan terkirim sebagai foto/video (bukan link) di WhatsApp & Telegram, maks 5 lampiran, dengan fallback link. |
| **M** | 6 gate fase lulus; seluruh suite test hijau; UAT 10/10; monitoring 3 hari bersih; 0 pemakaian `file.url`. |
| **A** | 19 hari kerja, tanpa infrastruktur baru, memakai Drive publik + WAHA + Telegram yang sudah ada. |
| **R** | Menghapus friksi membuka link satu per satu; dokumentasi langsung terlihat di grup. |
| **T** | **1–25 Des 2026** (baseline; pergeseran harus disetujui tertulis). |

Aturan pergeseran:

- Timebox boleh digeser hanya jika ada blocker eksternal (Drive/WAHA/grup).
- Kekurangan fitur **tidak** boleh dikompensasi dengan melewati kriteria M.
- Jika satu fase melebihi timebox > 1 hari, pecah deliverable atau kurangi
  scope fase berikutnya secara tertulis di dokumen ini.
- `NOTIF_MEDIA_ENABLED=false` harus selalu menjadi rollback yang aman.

## 16. Risiko & mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| `memory_limit` produksi rendah (128 M) | Fatal error saat base64 | Batas 10 MB; guard cek `memory_limit` dan turunkan batas otomatis; fallback link |
| Foto HEIC dari iPhone | WAHA menolak, media gagal | Deteksi MIME; gagal → link. Sampel produksi sudah JPEG (§4.2) |
| Album Telegram campuran foto+video ditolak | Sebagian media hilang | Fallback kirim individual per item |
| Drive rate-limit saat banyak laporan | Download gagal | Cache 1 hari; retry hanya untuk yang gagal; link fallback |
| File Drive dihapus/pindah | Link mati, download gagal | Laporan tetap terkirim dengan link; tidak ada crash |
| Laporan dobel akibat retry | Spam di grup | Provider dianggap sukses begitu caption sampai (§7.1) |
| Cache menumpuk | Disk penuh | Cleanup harian + monitoring ukuran < 500 MB |
| Timeout WAHA saat upload video | Media gagal padahal mungkin terkirim | Timeout 120 s; `attempts` dicatat; tidak auto-retry media |
| Test mode lupa dimatikan | Media produksi masuk nomor tes | Cek `.env` saat go-live; log target efektif |
| Foto dokumentasi bocor | Privasi | Cache privat + route ber-auth, tanpa URL publik |

## 17. Contoh pesan

### 17.1 Ada media (≤ 1.024 karakter)

```
[FOTO 1]
*Absensi Latihan*

*Unit*: SD Karawaci 08
*PJ Unit*: @6281234567890 (Zaenal Arifin)
*Tanggal Latihan*: 27/11/2026
*Tanggal Absen*: 27/11/2026
*Keterlambatan Absen*: 0 hari
*Jam Latihan*: 13:00 - 15:00
*Pembuat Laporan*: Apriyanto (PMT)
*Anggota Lama*: 31
*Anggota Baru*: 4

*Pelatih*:
1. Sukandar (PMT)

*Asisten Pelatih*:
Tidak ada asisten pelatih

Dokumentasi: 2 foto dan 1 video

[FOTO 2]
[VIDEO 1]
```

### 17.2 Ada media, teks terlalu panjang

```
[PESAN TEKS — dengan mention]
Absensi Latihan ... (teks lengkap)

[FOTO 1 — tanpa caption]
[FOTO 2]
[VIDEO 1]
```

### 17.3 Semua media gagal

```
[PESAN TEKS]
Absensi Latihan ...
...
*Foto Latihan*:
1. Foto 1: https://drive.google.com/open?id=1rC2fd...
2. Foto 2: https://drive.google.com/open?id=1DgDoK...
3. Video 1: https://drive.google.com/open?id=1unHg1...
```

## 18. Matriks keputusan cepat

| Pertanyaan | Jawaban |
|---|---|
| Perlu Drive API key? | Tidak, file publik cukup |
| Perlu `storage:link`? | Tidak, cache privat + route ber-auth |
| Mengubah Google Form? | Tidak |
| Mengubah `attendance:import`? | Tidak |
| Mengubah `attendance_image`? | Tidak |
| Bisa dimatikan total? | Ya, `NOTIF_MEDIA_ENABLED=false` |
| Ada album di WhatsApp? | Tidak (keterbatasan WhatsApp) |
| Batas caption? | 1.024 karakter |

## 19. Pertanyaan terbuka

Tidak ada. Seluruh keputusan K1–K14 sudah ditetapkan pemilik proses.

Hal yang perlu **diverifikasi saat pelaksanaan** (bukan keputusan):

1. `memory_limit` dan `max_execution_time` di server produksi.
2. Apakah semua file Drive di sheet benar-benar "anyone with the link".
3. Apakah Google Form mengonversi HEIC menjadi JPEG (sampel menunjukkan ya).

## 20. Riwayat perubahan

| Tanggal | Perubahan |
|---|---|
| 26 Nov 2026 | Diskusi awal: opsi sumber media (upload langsung vs Drive), batas lampiran, channel. |
| 28 Nov 2026 | Keputusan final K1–K14 (base64, 10 MB, retensi 1/7 hari, caption 1.024, fallback link). Verifikasi data sheet nyata, download Drive, dan skema WAHA. Dokumen rencana dibuat dengan 6 fase ber-SMART. |

## 21. Status implementasi (28 Nov 2026)

Seluruh fase 1-6 **selesai** dan terverifikasi.

### Berkas yang ditambahkan

| Lapisan | Berkas |
|---|---|
| Migrasi | `database/migrations/2026_11_28_000000_create_attendance_media_table.php` |
| Model | `app/Models/AttendanceMedia.php`, relasi `Attendance::media()` |
| Media | `app/Services/Notification/Media/{DriveLinkResolver,MediaCache,MediaDownloader,MediaResolver,MediaItem,MediaResolution}.php` |
| Channel | `NotificationChannel` diperluas; `WhatsAppChannel::sendMedia()`, `TelegramChannel::sendMedia()` + `sendMediaGroup()` |
| Integrasi | `NotificationManager::sendMedia()`, `AttendanceReportDispatcher` (alur 4 langkah per provider), `AttendanceMessageBuilder` (link fallback + baris ringkasan) |
| Operasional | `app/Console/Commands/CleanupAttendanceMediaCommand.php`, jadwal harian 02:30, route ber-auth `attendance/media/{media}` |
| Test | `tests/Unit/Notification/Media/*` (67 test), `tests/Feature/AttendanceMediaDispatchTest.php`, `tests/Feature/CleanupAttendanceMediaTest.php` |

### Perilaku akhir

1. Link Google Drive di `attendance_image` diunduh ke `storage/app/attendance_media/` (privat).
2. Maks 5 file, 10 MB per file, 25 MB per laporan. Kelebihan/gagal/terlalu besar menjadi link teks.
3. WhatsApp menerima `file.data` base64 (`sendImage`/`sendVideo`, `convert:false` untuk video). Telegram memakai multipart; >=2 media memakai `sendMediaGroup` (album) dengan fallback individual.
4. Caption menempel pada media pertama yang berhasil. Teks > 1.024 karakter dikirim lebih dulu, media tanpa caption.
5. Bila tidak ada media yang terkirim, link disusulkan sebagai teks.
6. Baris ringkasan `Dokumentasi: N foto dan M video` muncul di teks laporan.
7. Retensi: status `sent` 1 hari, status lain 7 hari, file yatim 7 hari (`attendance:media:cleanup`, `--dry-run` tersedia).

### Hasil verifikasi

| Item | Hasil |
|---|---|
| `php artisan test` | **365 test lulus** (1.152 assertion), tanpa regresi dari baseline 288 |
| Pint (berkas fitur ini) | bersih |
| UAT kirim nyata (test mode) | 2 foto (278 KB & 3,38 MB) terkirim ke `6289654157132@c.us`, status baris `sent` |
| Migrasi | `attendance_media` terpasang di database `sip` |

Catatan: UAT hanya memakai WhatsApp karena Telegram belum punya mekanisme test mode; mengaktifkan Telegram akan mengirim ke grup produksi.

### Catatan album WhatsApp (keterbatasan platform)

WAHA **tidak punya endpoint album**. Swagger-nya hanya menyediakan `sendImage`,
`sendVideo`, dan `sendFile` satu per satu; jawaban resmi maintainer pada
diskusi GitHub #1070 juga menyebut album dilakukan dengan mengirim beberapa
`/api/sendImage` beruntun.

Konsekuensinya:

| Channel | Perilaku |
|---|---|
| Telegram | Album asli lewat `sendMediaGroup` (2-10 media, satu pesan galeri) |
| WhatsApp | Foto/video dikirim berurutan; WhatsApp *mungkin* menggabungkannya bila dikirim cepat, tapi tidak dijamin |

Supaya peluang digabung WhatsApp lebih besar, jeda antar media dipisah dari
jeda antar laporan:

| Variabel | Default | Kegunaan |
|---|---|---|
| `NOTIF_SEND_DELAY_SECONDS` | 3 | Jeda antar pesan/laporan (menjaga pola manusiawi) |
| `NOTIF_MEDIA_SEND_DELAY_MS` | 500 | Jeda antar media dalam satu laporan |

Sebelumnya media memakai jeda 3 detik yang membuat foto tampil sebagai pesan
terpisah. Dengan 500 ms, pengiriman 2 foto turun dari ~40 detik menjadi ~21 detik
dan peluang digabung lebih tinggi.

### Koreksi format baris ringkasan (28 Nov 2026)

Awalnya baris ringkasan berbentuk `Dokumentasi: N foto, M video (menyusul).`
Frasa "(menyusul)" menyesatkan karena WhatsApp **tidak** bisa mengirim album —
foto dikirim berurutan, bukan "menyusul". Format diganti menjadi:

| Isi dokumentasi | Teks |
|---|---|
| Foto saja | `Dokumentasi: 2 foto` |
| Video saja | `Dokumentasi: 1 video` |
| Campuran | `Dokumentasi: 1 foto dan 2 video` |

Tanpa akhiran titik dan tanpa kata "menyusul".

### Foto tidak dikirim sebagai HD (28 Nov 2026)

WhatsApp menandai foto beresolusi tinggi sebagai **HD** dan mengirimnya lebih
besar. WAHA **tidak punya flag kualitas** pada `/api/sendImage` (dikonfirmasi
dokumentasi resmi: "There is no convert flag for images in WAHA"), jadi
penurunan kualitas dilakukan di sisi aplikasi.

`ImageOptimizer` mengecilkan foto sebelum ditulis ke cache:

| Aturan | Nilai default | Variabel |
|---|---|---|
| Optimasi aktif | `true` | `NOTIF_MEDIA_OPTIMIZE_IMAGES` |
| Sisi terpanjang maksimum | 1280 px | `NOTIF_MEDIA_IMAGE_MAX_DIMENSION` |
| Kualitas JPEG | 80 | `NOTIF_MEDIA_IMAGE_QUALITY` |

Perilaku:

1. Hanya foto (JPEG/PNG/WebP). GIF dilewati agar animasi tidak hilang.
2. Hanya bila sisi terpanjang melebihi batas; foto yang sudah kecil dibiarkan.
3. Hasil selalu JPEG; PNG transparan diratakan ke latar putih.
4. Video tidak disentuh.

Bukti UAT (test mode, 28 Nov 2026): foto 3,3 MB / resolusi tinggi tersimpan
sebagai **1280x960, 290 KB** dan terkirim tanpa label HD.

Catatan: nilai 1280 dipilih karena kualitas standar WhatsApp membatasi sisi
panjang pada 1280-1600 px; di atas ambang itu WhatsApp menandai media sebagai HD.
