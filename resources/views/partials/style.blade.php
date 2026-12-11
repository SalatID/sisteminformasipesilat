    <!-- Font Awesome -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/fontawesome-free/css/all.min.css">
    <!-- Ionicons -->
    <link rel="stylesheet" href="https://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css">
    <!-- Tempusdominus Bootstrap 4 -->
    <link rel="stylesheet"
        href="{{ asset('assets') }}/plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css">
    <!-- iCheck -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/icheck-bootstrap/icheck-bootstrap.min.css">
    <!-- JQVMap -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/jqvmap/jqvmap.min.css">
    <!-- Theme style -->
    <link rel="stylesheet" href="{{ asset('assets') }}/dist/css/adminlte.min.css">
    <!-- overlayScrollbars -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/overlayScrollbars/css/OverlayScrollbars.min.css">
    <!-- Daterange picker -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/daterangepicker/daterangepicker.css">
    <!-- summernote -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/summernote/summernote-bs4.min.css">
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet"
        href="{{ asset('assets') }}/plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
    <!-- SweetAlert2 -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/sweetalert2-theme-bootstrap-4/bootstrap-4.min.css">
    <!-- Select2 -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/select2/css/select2.min.css">
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">
    <link rel="stylesheet" href="{{ asset('assets') }}/agora/index.css?v=1.1.1">
    <style>
        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            color: #212529 !important;
        }

        .select2-container .select2-selection--single {
            height: calc(2.25rem + 2px) !important;
        }

        .select2-container--default .select2-selection--single {
            border: 1px solid #ced4da !important;
        }

       
        /* Catatan: aturan global Montserrat dihapus — font itu tidak pernah di-load,
          sehingga hanya memaksa fallback sans-serif sistem. Tipografi kini
          didefinisikan sekali di partials/typography.blade.php. */

/* Footer tidak boleh menimpa isi: AdminLTE memberi `.content-wrapper` tinggi
           100% (900px) sehingga isi yang lebih panjang (dashboard 1228px) meluber
           dan footer naik ke atasnya. Wrapper harus tumbuh mengikuti isi. */
        .content-wrapper {
            height: auto;
            min-height: calc(100vh - 114px); /* 57px navbar + 57px footer */
        }

/* ---- Chrome: sidebar & top bar (impeccable) ---- */
        :root,
        .wrapper {
            --sip-brand-red: #d3222a;
            --sip-sidebar-text: #c2c7d0;
            --sip-nav-active: #0069d9; /* 5.2:1 di atas putih; #007bff hanya 3.98:1 */
            --sip-focus-ring: #80bdff;
            --sip-action: #0069d9;
            --sip-action-success: #1e7e34;
            --sip-muted-strong: #5a6268;
        }

        /* Bootstrap 4 defaults gagal WCAG AA untuk teks 14-16px: #007bff 3.98:1,
           #28a745 3.13:1, #6c757d di kanvas 4.33:1. Pakai shade yang lolos. */
        .btn-primary {
            background-color: var(--sip-action);
            border-color: var(--sip-action);
        }

        .btn-primary:hover,
        .btn-primary:focus,
        .btn-primary:not(:disabled):not(.disabled):active {
            background-color: #005cbf;
            border-color: #0056b3;
        }

        .btn-success {
            background-color: var(--sip-action-success);
            border-color: var(--sip-action-success);
        }

        .btn-success:hover,
        .btn-success:focus,
        .btn-success:not(:disabled):not(.disabled):active {
            background-color: #19692c;
            border-color: #19692c;
        }

        .btn-outline-secondary {
            color: var(--sip-muted-strong);
            border-color: #6c757d;
        }

        .btn-outline-secondary:hover {
            background-color: #6c757d;
            border-color: #6c757d;
            color: #fff;
        }

        .breadcrumb-item.active {
            color: var(--sip-muted-strong);
        }

        /* Tautan & label sekunder di kanvas #f4f6f9: #007bff 3.68:1 dan
           #6c757d 4.33:1 gagal AA, jadi pakai shade yang lolos. */
        .sip-hint {
            color: var(--sip-muted-strong);
        }

        .sip-preset {
            color: var(--sip-action);
        }

        .sip-preset.is-active {
            font-weight: 700;
            text-decoration: underline;
        }

        /* Judul kartu berwarna: teks putih 16px butuh latar >=4.5:1 */
        .card-header.bg-primary {
            background-color: var(--sip-action) !important;
        }

        .card-header.bg-success {
            background-color: var(--sip-action-success) !important;
        }

        .card-header.bg-info {
            background-color: #117a8b !important;
        }

        .sidebar .sip-avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background-color: var(--sip-brand-red);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1rem;
            letter-spacing: .02em;
            line-height: 1;
            flex: 0 0 auto;
        }

        .sidebar .sip-user-name,
        .sidebar .sip-user-role {
            display: block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sidebar .user-panel .info {
            flex: 1 1 auto;
            min-width: 0;
        }

        .sidebar .sip-user-name {
            color: #fff;
        }

        .sidebar .sip-user-role {
            color: var(--sip-sidebar-text);
        }

        /* Hanya saat sidebar terbuka: saat terlipat AdminLTE menyembunyikan <p> (ikon saja) */
        body:not(.sidebar-collapse) .sidebar .nav-sidebar > .nav-item > .nav-link,
        body:not(.sidebar-collapse) .sidebar .nav-sidebar .nav-treeview > .nav-item > .nav-link {
            display: flex;
            align-items: center;
        }

        body:not(.sidebar-collapse) .sidebar .nav-sidebar .nav-icon {
            flex: 0 0 auto;
            width: 1.8rem;
            margin-right: .35rem;
            text-align: center;
        }

        body:not(.sidebar-collapse) .sidebar .nav-sidebar .nav-link > p {
            display: flex;
            align-items: center;
            flex: 1 1 auto;
            min-width: 0;
            margin: 0;
        }

        body:not(.sidebar-collapse) .sidebar .nav-sidebar .nav-link .right {
            flex: 0 0 auto;
            margin-left: .35rem;
        }

        /* chevron AdminLTE diposisikan absolut (menimpa label); jadikan item flex biasa */
        body:not(.sidebar-collapse) .sidebar .nav-sidebar .nav-link > p > .right {
            position: static;
            margin-left: auto;
            padding-left: .25rem;
        }

        .sidebar .nav-sidebar > .nav-item > .nav-link.active {
            background-color: var(--sip-nav-active);
        }

        .sidebar .sip-nav-label {
            display: block;
            flex: 1 1 auto;
            min-width: 0;
            font-size: .875rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* Terlipat (<=1024px atau sidebar-collapse): AdminLTE hanya menyembunyikan <p> lewat
           width:0, sehingga teks di dalam <span> tetap tercat sebagai serpihan. Sembunyikan eksplisit. */
        .sidebar-collapse .sidebar .sip-nav-label {
            display: none;
        }

        .sidebar .nav-sidebar .nav-treeview > .nav-item > .nav-link.active {
            background-color: rgba(255, 255, 255, .12);
            color: #fff;
            font-weight: 600;
        }

        .sidebar .nav-sidebar .nav-link:focus-visible,
        .sidebar .btn-sidebar:focus-visible,
        .main-header .nav-link:focus-visible {
            outline: 2px solid var(--sip-focus-ring);
            outline-offset: -2px;
            box-shadow: none;
        }

        .sidebar .sip-sidebar-account {
            margin-top: .75rem;
            padding-top: .75rem;
            border-top: 1px solid rgba(255, 255, 255, .12);
        }

        .sidebar .sip-logout {
            color: var(--sip-sidebar-text);
        }

        .sidebar .sip-logout:hover,
        .sidebar .sip-logout:focus-visible {
            color: #fff;
            background-color: rgba(255, 255, 255, .1);
        }

        .main-header .sip-empty-note {
            white-space: normal;
            max-width: 300px;
        }

        /* Gerak tidak wajib: matikan transisi chrome bila pengguna memintanya */
        @media (prefers-reduced-motion: reduce) {
            .main-sidebar,
            .main-sidebar::before,
            .nav-sidebar .nav-link,
            .main-header .nav-link {
                transition: none !important;
            }
        }

    </style>

{{-- Tipografi tunggal dimuat terakhir agar mengalahkan default AdminLTE/Bootstrap --}}
@include('partials.typography')
