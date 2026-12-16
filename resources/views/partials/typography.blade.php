{{-- Satu-satunya sumber tipografi: keluarga, skala ukuran, dan bobot.
     Dipakai halaman admin (via partials.style) maupun halaman publik. --}}
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
<style>
    :root {
        --type-body: 1rem;
        --type-small: 0.875rem;
        --type-micro: 0.75rem;
        --type-title: 1.1rem;
        --type-h6: 1rem;
        --type-h5: 1.25rem;
        --type-h4: 1.5rem;
        --type-h3: 1.75rem;
        --type-h2: 2rem;
        --type-h1: 2.5rem;
        --type-kpi: 2.2rem;
    }

    body {
        font-family: "Source Sans Pro", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
        font-size: var(--type-body);
        font-variant-numeric: tabular-nums;
    }

    .content-header h1,
    h1, .h1 { font-size: var(--type-h1); font-weight: 500; }

    /* small bawaan Bootstrap 4 = 80% (12.8px) -> satukan ke skala */
    .content-header h1 small,
    .h1 small, .h2 small, .h3 small { font-size: var(--type-small); font-weight: 400; }
    h2, .h2 { font-size: var(--type-h2); font-weight: 500; }
    h3, .h3 { font-size: var(--type-h3); font-weight: 500; }
    h4, .h4 { font-size: var(--type-h4); font-weight: 500; }
    h5, .h5 { font-size: var(--type-h5); font-weight: 500; }
    h6, .h6 { font-size: var(--type-h6); font-weight: 600; }

    .card-title { font-size: var(--type-title); font-weight: 400; }
    .small, small { font-size: var(--type-small); }
    .text-xs { font-size: var(--type-micro); }

    /* Angka identitas (NIK/KK/BPJS, kode pendaftaran): tabular, bukan font kedua */
    .sip-numeric { font-variant-numeric: tabular-nums; letter-spacing: 0; }

    /* Layar sempit: judul halaman turun ke langkah h2 pada skala yang sama
       (2.5rem pada 390px memakan 1/6 tinggi viewport). */
    @media (max-width: 575.98px) {
        .content-header h1,
        .login-logo { font-size: var(--type-h2); }
    }
</style>