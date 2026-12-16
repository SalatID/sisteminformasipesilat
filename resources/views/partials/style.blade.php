    <!-- Bootstrap 5.3.0 (satu-satunya framework CSS di sistem ini) -->
    <link rel="stylesheet" href="{{ asset('assets') }}/vendor/bootstrap/css/bootstrap.min.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/fontawesome-free/css/all.min.css">
    <!-- Ionicons -->
    <link rel="stylesheet" href="https://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css">
    <!-- DataTables (integrasi Bootstrap 5) -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/datatables-bs5/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/datatables-responsive/css/responsive.bootstrap5.min.css">
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/datatables-buttons/css/buttons.bootstrap5.min.css">
    <!-- SweetAlert2 -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/sweetalert2/sweetalert2.min.css">
    <!-- Select2 + tema Bootstrap 5 -->
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/select2/css/select2.min.css">
    <link rel="stylesheet" href="{{ asset('assets') }}/plugins/select2-bootstrap-5-theme/select2-bootstrap-5-theme.min.css">
    <!-- Shell admin: pengganti AdminLTE 3.2 / Bootstrap 4.6 -->
    <link rel="stylesheet" href="{{ asset('assets') }}/css/sip-shell.css?v={{ @filemtime(public_path('assets/css/sip-shell.css')) ?: '1' }}">
    <style>
        /* Select2: kotak tunggal mengikuti tinggi form-control Bootstrap 5 (38px) */
        .select2-container--bootstrap-5 .select2-selection--single {
            min-height: 38px;
            padding: .375rem .75rem;
        }

        .select2-container--bootstrap-5 .select2-selection__rendered {
            line-height: 1.5;
        }
    </style>

{{-- Tipografi tunggal dimuat terakhir agar mengalahkan default Bootstrap --}}
@include('partials.typography')
