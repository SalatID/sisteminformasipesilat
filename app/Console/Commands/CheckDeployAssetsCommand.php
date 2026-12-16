<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;

/**
 * Memeriksa aset statis yang wajib ada untuk shell Bootstrap 5.
 *
 * Kasus yang dicegah: deploy menyalin view/app tetapi tidak menyalin folder
 * aset baru (atau webroot bukan direktori public/ aplikasi), sehingga halaman
 * tampil tanpa CSS karena berkas 404 — hanya terlihat setelah dibuka di browser.
 *
 * Pemakaian:
 *   php artisan sip:deploy-check
 *   php artisan sip:deploy-check --url=https://sip.smijakartabarat.org
 */
class CheckDeployAssetsCommand extends Command
{
    protected $signature = 'sip:deploy-check {--url= : Basis URL untuk memeriksa keterjangkauan HTTP}';

    protected $description = 'Periksa kelengkapan aset statis shell Bootstrap 5 (lokal dan lewat HTTP)';

    /** Aset relatif terhadap public/ yang dimuat oleh layout. */
    private array $assets = [
        'assets/vendor/bootstrap/css/bootstrap.min.css',
        'assets/vendor/bootstrap/css/bootstrap.min.css.map',
        'assets/vendor/bootstrap/js/bootstrap.bundle.min.js',
        'assets/vendor/bootstrap/js/bootstrap.bundle.min.js.map',
        'assets/css/sip-shell.css',
        'assets/js/sip-shell.js',
        'assets/plugins/datatables-bs5/css/dataTables.bootstrap5.min.css',
        'assets/plugins/datatables-bs5/js/dataTables.bootstrap5.min.js',
        'assets/plugins/datatables-responsive/css/responsive.bootstrap5.min.css',
        'assets/plugins/datatables-responsive/js/responsive.bootstrap5.min.js',
        'assets/plugins/datatables-buttons/css/buttons.bootstrap5.min.css',
        'assets/plugins/datatables-buttons/js/buttons.bootstrap5.min.js',
        'assets/plugins/select2-bootstrap-5-theme/select2-bootstrap-5-theme.min.css',
    ];

    public function handle(): int
    {
        $publicPath = public_path();
        $this->line('public_path : ' . $publicPath);
        $this->line('asset base : ' . asset('assets'));
        $this->newLine();

        $missing = [];
        $rows = [];

        foreach ($this->assets as $relative) {
            $absolute = $publicPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $exists = File::exists($absolute);
            $size = $exists ? File::size($absolute) : 0;
            $ok = $exists && $size > 0;

            if (! $ok) {
                $missing[] = $relative;
            }

            $rows[] = [
                $ok ? '<fg=green>OK</>' : '<fg=red>HILANG</>',
                $relative,
                $ok ? number_format($size / 1024, 1) . ' KB' : '-',
            ];
        }

        $this->table(['Status', 'Aset', 'Ukuran'], $rows);

        $exit = self::SUCCESS;

        if ($missing !== []) {
            $exit = self::FAILURE;
            $this->error(count($missing) . ' aset tidak ada di public_path(). Deploy belum menyalin folder aset baru.');
            $this->line('Perbaiki dengan menyalin dari repositori:');
            $this->line('  assets/css/  assets/js/  assets/vendor/bootstrap/');
            $this->line('  assets/plugins/datatables-bs5/  assets/plugins/select2-bootstrap-5-theme/');
            $this->line('  assets/plugins/datatables-{responsive,buttons}/*.bootstrap5.min.*');
        }

        $base = $this->option('url');

        if ($base) {
            $base = rtrim($base, '/');
            $this->newLine();
            $this->line('Memeriksa HTTP terhadap ' . $base);

            $httpRows = [];
            $httpMissing = [];

            foreach ($this->assets as $relative) {
                try {
                    $status = Http::timeout(15)->get($base . '/' . $relative)->status();
                } catch (\Throwable $e) {
                    $status = 0;
                }

                $ok = $status >= 200 && $status < 300;

                if (! $ok) {
                    $httpMissing[] = $relative . ' (' . ($status ?: 'gagal konek') . ')';
                }

                $httpRows[] = [$ok ? '<fg=green>OK</>' : '<fg=red>' . ($status ?: 'ERR') . '</>', $relative];
            }

            $this->table(['HTTP', 'Aset'], $httpRows);

            if ($httpMissing !== []) {
                $exit = self::FAILURE;
                $this->error(count($httpMissing) . ' aset tidak dilayani web server.');
                $this->line('Bila berkas ADA di public_path tetapi HTTP 404, webroot nginx/Apache bukan');
                $this->line('direktori public/ aplikasi (atau salinannya belum ikut diperbarui).');
            }
        }

        if ($exit === self::SUCCESS) {
            $this->info('Semua aset shell tersedia.');
        }

        return $exit;
    }
}