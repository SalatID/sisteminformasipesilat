# Deploy: aset statis shell Bootstrap 5

## Gejala

Halaman terbuka (HTML 200) tetapi tampil tanpa CSS/JS, dan di konsol/Network
terlihat 404 untuk:

```
/assets/css/sip-shell.css
/assets/js/sip-shell.js
/assets/vendor/bootstrap/css/bootstrap.min.css
/assets/vendor/bootstrap/js/bootstrap.bundle.min.js
/assets/plugins/datatables-bs5/...
/assets/plugins/datatables-{responsive,buttons}/*bootstrap5.min.*
/assets/plugins/select2-bootstrap-5-theme/...
```

Badan respons 404-nya berupa halaman 404 Laravel (±6 KB HTML), bukan 404 polos
nginx/Apache — artinya request aset tidak menemukan berkas di webroot lalu
diteruskan ke `index.php`.

## Penyebab

Migrasi ke Bootstrap 5 menambah folder aset **baru** di `public/assets/`
(`vendor/`, `css/`, `js/`, `plugins/datatables-bs5/`,
`plugins/select2-bootstrap-5-theme/`, dan build `*.bootstrap5.min.*`).
Deploy yang hanya menyalin `app/`, `resources/`, `routes/`, `config/`
(kebiasaan lama ketika aset tidak pernah berubah) akan meninggalkan folder
tersebut, sehingga view baru menunjuk berkas yang tidak ada di server.

Kasus kedua: webroot nginx/Apache adalah **salinan** `public/` (mis. `public_html`)
yang tidak ikut diperbarui. Tandanya: parameter `?v=` pada
`sip-shell.css` berisi angka `filemtime()` (mis. `?v=1797433736`) — itu berarti
berkas **ada** di `public_path()` aplikasi, tetapi web server tidak menyajikannya.

## Periksa dulu (satu perintah)

```bash
php artisan sip:deploy-check --url=https://sip.smijakartabarat.org
```

Perintah ini memeriksa dua hal sekaligus:

1. keberadaan + ukuran berkas di `public_path()` (server), dan
2. status HTTP setiap aset terhadap URL yang diberikan.

Keluaran yang perlu dibaca:

- `HILANG` pada tabel pertama → deploy belum menyalin folder aset.
- `404` pada tabel kedua padahal tabel pertama `OK` → webroot bukan
  `public/` aplikasi (atau salinannya basi).

## Perbaikan A — server adalah checkout git

```bash
cd /path/ke/aplikasi
git pull origin main          # minimal commit 94dacb7 (migrasi Bootstrap 5)
php artisan view:clear
php artisan config:clear
php artisan sip:deploy-check --url=https://sip.smijakartabarat.org
```

## Perbaikan B — webroot berupa salinan `public/`

Salin hanya aset yang berubah/ditambahkan (bukan seluruh `public/`, agar
`index.php` dan `.htaccess` server tidak tertimpa):

```bash
APP=/path/ke/aplikasi
WEB=/path/ke/webroot           # mis. /home/user/public_html

mkdir -p "$WEB/assets/css" "$WEB/assets/js" "$WEB/assets/vendor" \
         "$WEB/assets/plugins/datatables-bs5" "$WEB/assets/plugins/select2-bootstrap-5-theme"

cp -r "$APP/public/assets/vendor/bootstrap"            "$WEB/assets/vendor/"
cp    "$APP/public/assets/css/sip-shell.css"           "$WEB/assets/css/"
cp    "$APP/public/assets/js/sip-shell.js"             "$WEB/assets/js/"
cp -r "$APP/public/assets/plugins/datatables-bs5"      "$WEB/assets/plugins/"
cp -r "$APP/public/assets/plugins/select2-bootstrap-5-theme" "$WEB/assets/plugins/"
cp    "$APP/public/assets/plugins/datatables-responsive/js/"*bootstrap5*   "$WEB/assets/plugins/datatables-responsive/js/"
cp    "$APP/public/assets/plugins/datatables-responsive/css/"*bootstrap5*  "$WEB/assets/plugins/datatables-responsive/css/"
cp    "$APP/public/assets/plugins/datatables-buttons/js/"*bootstrap5*      "$WEB/assets/plugins/datatables-buttons/js/"
cp    "$APP/public/assets/plugins/datatables-buttons/css/"*bootstrap5*     "$WEB/assets/plugins/datatables-buttons/css/"
```

Bila webroot bisa dijadikan symlink ke `public/` (lebih tahan lama):

```bash
mv "$WEB" "${WEB}.bak"
ln -s "$APP/public" "$WEB"
```

## Pencegahan

- Masukkan folder aset ini ke whitelist deploy:
  `public/assets/{css,js,vendor}`, `public/assets/plugins/datatables-bs5`,
  `public/assets/plugins/select2-bootstrap-5-theme`,
  `public/assets/plugins/datatables-{responsive,buttons}/*bootstrap5*`.
- Jangan memakai pola exclude `vendor` tanpa anchor: `vendor/` pada rsync juga
  mencocokkan `public/assets/vendor/` (itu aset statis, bukan dependensi Composer
  yang ada di root proyek).
- Jalankan `php artisan sip:deploy-check --url=…` sebagai langkah terakhir deploy
  (exit 1 bila ada aset hilang), idealnya di pipeline CI/CD.