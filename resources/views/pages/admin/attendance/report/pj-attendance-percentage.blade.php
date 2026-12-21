@extends('layout.index_admin')
@section('title', 'Presentase Kehadiran PJ')
@section('breadcrumb')
    <ol class="breadcrumb float-sm-end">
        <li class="breadcrumb-item active">Manajemen Absensi</li>
        <li class="breadcrumb-item active">Presentase Kehadiran PJ</li>
    </ol>
@endsection
@section('content')

    {{-- Filter Section --}}
    <div class="row mb-4">
        <div class="col-12">
            <div class="card card-sm">
                <div class="card-body">
                    <form id="filterForm" method="GET" action="{{ route('report.pj.attendance.percentage.index') }}">
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <label for="start_period" class="form-label">Periode Awal</label>
                                <input type="month" class="form-control @error('start_period') is-invalid @enderror"
                                       id="start_period" name="start_period" value="{{ old('start_period', $startPeriod) }}">
                                @error('start_period')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-3 mb-3">
                                <label for="end_period" class="form-label">Periode Akhir</label>
                                <input type="month" class="form-control @error('end_period') is-invalid @enderror"
                                       id="end_period" name="end_period" value="{{ old('end_period', $endPeriod) }}">
                                @error('end_period')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6 mb-3 d-flex align-items-end">
                                <button type="submit" class="btn btn-sm btn-primary me-2">
                                    <i class="fas fa-search"></i> Cari
                                </button>
                                <a href="{{ route('report.pj.attendance.percentage.index') }}" class="btn btn-sm btn-secondary me-2">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                                <button type="button" class="btn btn-success btn-sm" id="exportToImage">
                                    <i class="fas fa-image"></i> Export ke Gambar
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong><i class="fas fa-ban"></i> Periode tidak valid</strong>
            <ul class="mb-0 mt-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Data Table --}}
    <div class="row">
        <div class="col-md-12">
            <div class="card" id="container-img-export">
                <div class="card-header">
                    <h2 class="card-title mb-0">
                        Data Presentase Kehadiran PJ
                        ({{ \Carbon\Carbon::createFromFormat('Y-m', $startPeriod)->locale('id')->translatedFormat('F Y') }}
                        - {{ \Carbon\Carbon::createFromFormat('Y-m', $endPeriod)->locale('id')->translatedFormat('F Y') }})
                    </h2>
                    <p class="text-muted small mb-0 mt-1">
                        Total Latihan = sesi berstatus Latihan (<code>training</code>).
                        Hari libur tidak dihitung dan ditampilkan di detail.
                        Klik angka untuk melihat detail kehadiran unit pada bulan tersebut.
                    </p>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover" id="pjAttendancePercentageTable">
                            <thead>
                                <tr class="text-center bg-primary text-white">
                                    <th style="min-width: 40px;"><span class="visually-hidden">Kolom</span></th>
                                    <th style="min-width: 180px;"><span class="visually-hidden">Kolom</span></th>
                                    <th style="min-width: 150px;"><span class="visually-hidden">Kolom</span></th>
                                    <th style="min-width: 100px;"><span class="visually-hidden">Kolom</span></th>
                                    <th style="min-width: 100px;"><span class="visually-hidden">Kolom</span></th>
                                    <th style="min-width: 130px;"><span class="visually-hidden">Kolom</span></th>
                                    <th class="bg-success text-white" style="min-width: 150px;"><span class="visually-hidden">Kolom</span></th>
                                </tr>
                                <tr class="text-center bg-light">
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;">#</th>
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;">Nama Unit</th>
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;">Nama PJ</th>
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;">Bulan</th>
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;">Total Latihan</th>
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;">Total Kehadiran PJ</th>
                                    <th class="bg-success text-white" style="border-top:none; border-bottom: none;">Presentase Kehadiran PJ</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    <tr>
                                        <td class="text-center">{{ $loop->iteration }}</td>
                                        <td>
                                            {{ $row['unit_name'] }}
                                            @if (!$row['unit_active'])
                                                <span class="badge badge-secondary ms-1">Nonaktif</span>
                                            @endif
                                        </td>
                                        <td>{{ $row['pj_name'] }}</td>
                                        <td class="text-center">{{ $row['month_label'] }}</td>
                                        <td class="text-center">
                                            @if ($row['total_latihan'] > 0)
                                                <button type="button" class="btn btn-link btn-sm p-0 fw-bold js-pj-detail"
                                                        data-url="{{ route('report.pj.attendance.percentage.detail', ['unit_id' => $row['unit_id'], 'month' => $row['month']]) }}"
                                                        data-title="{{ $row['unit_name'] }} — {{ $row['month_label'] }}"
                                                        title="Klik untuk melihat detail kehadiran unit ini">
                                                    {{ $row['total_latihan'] }}
                                                </button>
                                            @else
                                                <span class="text-muted">0</span>
                                            @endif
                                            @if ($row['total_libur'] > 0)
                                                <div class="small text-muted">
                                                    <i class="far fa-calendar-times" aria-hidden="true"></i>
                                                    {{ $row['total_libur'] }} hari libur
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if ($row['total_latihan'] > 0)
                                                <button type="button" class="btn btn-link btn-sm p-0 js-pj-detail"
                                                        data-url="{{ route('report.pj.attendance.percentage.detail', ['unit_id' => $row['unit_id'], 'month' => $row['month']]) }}"
                                                        data-title="{{ $row['unit_name'] }} — {{ $row['month_label'] }}"
                                                        title="Klik untuk melihat detail kehadiran unit ini">
                                                    <strong>{{ $row['hadir_pj'] }}</strong>
                                                </button>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td class="text-center bg-light">
                                            @if ($row['persentase'] !== null)
                                                <button type="button" class="btn btn-link btn-sm p-0 js-pj-detail"
                                                        data-url="{{ route('report.pj.attendance.percentage.detail', ['unit_id' => $row['unit_id'], 'month' => $row['month']]) }}"
                                                        data-title="{{ $row['unit_name'] }} — {{ $row['month_label'] }}"
                                                        title="Klik untuk melihat detail kehadiran unit ini">
                                                    <span class="badge badge-success">{{ $row['persentase'] }}%</span>
                                                </button>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center">
                                            @if ($hasUnits)
                                                Tidak ada unit pada periode yang dipilih
                                            @else
                                                Belum ada unit yang dapat diakses
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if (count($rows) > 0 && ($summary['total_latihan'] ?? 0) > 0)
                                <tfoot>
                                    <tr class="table-light fw-bold">
                                        <td colspan="4" class="text-end">Total periode</td>
                                        <td class="text-center">{{ $summary['total_latihan'] }}</td>
                                        <td class="text-center">{{ $summary['hadir_pj'] }}</td>
                                        <td class="text-center bg-success text-white">
                                            {{ (int) round($summary['hadir_pj'] / $summary['total_latihan'] * 100) }}%
                                        </td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal detail kehadiran PJ per unit per bulan --}}
    <div class="modal fade" id="pjDetailModal" tabindex="-1" aria-labelledby="pjDetailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="pjDetailModalLabel">Detail Kehadiran PJ</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" id="pjDetailModalBody">
                    <div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin"></i> Memuat…</div>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('style')
    <style>
        #pjAttendancePercentageTable th,
        #pjAttendancePercentageTable td {
            vertical-align: middle;
            padding: 8px 6px;
            font-size: .875rem;
        }
        #pjAttendancePercentageTable thead tr:first-child th {
            background-color: #007bff !important;
            color: #fff !important;
            font-weight: bold;
            border: 1px solid #0056b3;
        }
        #pjAttendancePercentageTable thead tr:nth-child(2) th {
            background-color: #f8f9fa;
            font-weight: 600;
            border: 1px solid #dee2e6;
        }
        #pjAttendancePercentageTable thead th.bg-success,
        #pjAttendancePercentageTable tfoot td.bg-success {
            background-color: #198754 !important;
            color: #fff !important;
        }
        #pjAttendancePercentageTable .btn-link {
            text-decoration: none;
        }
        #pjDetailModal .table td,
        #pjDetailModal .table th {
            vertical-align: middle;
            font-size: .875rem;
        }
    </style>
@endsection

@section('script')
    <!-- html2canvas library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

    <script>
        (function () {
            const modalEl = document.getElementById('pjDetailModal');
            const modalBody = document.getElementById('pjDetailModalBody');
            const modalTitle = document.getElementById('pjDetailModalLabel');

            function showModal(title, html) {
                if (!window.bootstrap || !bootstrap.Modal) {
                    return;
                }
                modalTitle.textContent = title || 'Detail Kehadiran PJ';
                modalBody.innerHTML = html;
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }

            document.querySelectorAll('.js-pj-detail').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const url = btn.getAttribute('data-url');
                    const title = btn.getAttribute('data-title') || 'Detail Kehadiran PJ';

                    showModal(title, '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin"></i> Memuat…</div>');

                    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Gagal memuat detail (' + response.status + ').');
                            }
                            return response.text();
                        })
                        .then(function (html) {
                            modalBody.innerHTML = html;
                        })
                        .catch(function (error) {
                            modalBody.innerHTML = '<div class="alert alert-danger mb-0">' +
                                (error && error.message ? error.message : 'Gagal memuat detail.') + '</div>';
                        });
                });
            });

            // Export kartu ringkasan ke PNG (pola sama dengan menu Presentase Kehadiran).
            document.getElementById('exportToImage')?.addEventListener('click', function () {
                const button = this;
                const originalText = button.innerHTML;

                button.disabled = true;
                button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';

                const element = document.getElementById('container-img-export') || document.body;

                setTimeout(function () {
                    html2canvas(element, {
                        scale: 2,
                        logging: false,
                        useCORS: true,
                        allowTaint: true,
                        backgroundColor: '#ffffff'
                    }).then(function (canvas) {
                        canvas.toBlob(function (blob) {
                            const url = URL.createObjectURL(blob);
                            const link = document.createElement('a');
                            link.download = `Presentase_Kehadiran_PJ_${formatPeriod('{{ $startPeriod }}')}_${formatPeriod('{{ $endPeriod }}')}.png`;
                            link.href = url;
                            link.click();
                            URL.revokeObjectURL(url);

                            button.disabled = false;
                            button.innerHTML = originalText;
                        }, 'image/png');
                    }).catch(function (error) {
                        console.error('Error exporting image:', error);
                        alert('Gagal mengexport gambar. Silakan coba lagi.');

                        button.disabled = false;
                        button.innerHTML = originalText;
                    });
                }, 100);
            });

            function formatPeriod(period) {
                const parts = period.split('-');
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
                return months[parseInt(parts[1], 10) - 1] + '_' + parts[0];
            }
        })();
    </script>
@endsection
