<nav class="main-header" aria-label="Bilah atas">
    <!-- Toggle sidebar + menu kiri -->
    <ul class="navbar-nav">
        <li class="nav-item">
            <a class="nav-link" data-widget="pushmenu" href="#" role="button" aria-label="Buka atau tutup menu"
                title="Buka atau tutup menu" aria-expanded="false" aria-controls="sidebar-menu">
                <i class="fas fa-bars" aria-hidden="true"></i>
            </a>
        </li>
    </ul>

    <!-- Menu kanan -->
    <ul class="navbar-nav ms-auto">
        <!-- Notifikasi -->
        <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" data-bs-toggle="dropdown" href="#" role="button"
                aria-label="Notifikasi" title="Notifikasi" aria-haspopup="true" aria-expanded="false">
                <i class="far fa-bell" aria-hidden="true"></i>
            </a>
            <div class="dropdown-menu dropdown-menu-lg dropdown-menu-end">
                <span class="dropdown-item dropdown-header fw-semibold">Notifikasi</span>
                <div class="dropdown-divider"></div>
                <div class="dropdown-item sip-empty-note text-muted">
                    Belum ada notifikasi baru. Pengingat absensi dikirim otomatis sesuai jadwal ke grup unit.
                </div>
                @if (Route::has('scheduled-notification.index'))
                    <div class="dropdown-divider"></div>
                    <a href="{{ route('scheduled-notification.index') }}" class="dropdown-item dropdown-footer">Lihat jadwal notifikasi</a>
                @endif
            </div>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-widget="fullscreen" href="#" role="button" aria-label="Layar penuh"
                title="Layar penuh"><i class="fas fa-expand-arrows-alt" aria-hidden="true"></i></a>
        </li>
    </ul>
</nav>
