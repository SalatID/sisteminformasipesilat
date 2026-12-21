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

                            <div class="col-md-6 mb-3 d-flex align-items-end flex-wrap gap-2">
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="fas fa-search"></i> Cari
                                </button>
                                <a href="{{ route('report.pj.attendance.percentage.index') }}" class="btn btn-sm btn-secondary">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                                <button type="button" class="btn btn-success btn-sm" id="exportToImage">
                                    <i class="fas fa-image"></i> Export ke Gambar
                                </button>
                                <a href="{{ route('report.pj.attendance.percentage.export-md', array_filter(['start_period' => $startPeriod, 'end_period' => $endPeriod, 'sort' => $sort, 'metric' => $sort ? $sortMetric : null, 'direction' => $sort ? $sortDirection : null])) }}"
                                   class="btn btn-sm btn-dark" id="exportToMd">
                                    <i class="fas fa-file-alt"></i> Export ke MD
                                </a>
                                <a href="{{ route('report.pj.attendance.percentage.export-pdf', array_filter(['start_period' => $startPeriod, 'end_period' => $endPeriod, 'sort' => $sort, 'metric' => $sort ? $sortMetric : null, 'direction' => $sort ? $sortDirection : null])) }}"
                                   class="btn btn-sm btn-danger" id="exportToPdf">
                                    <i class="fas fa-file-pdf"></i> Export ke PDF
                                </a>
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
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle" id="pjAttendancePercentageTable">
                            @php
                                $pjSortLink = function (string $key, ?string $metric = null) use ($sort, $sortDirection, $sortMetric) {
                                    $metric = $metric ?? $sortMetric;
                                    $nextDirection = ($sort === $key && $sortMetric === $metric && $sortDirection === 'desc') ? 'asc' : 'desc';

                                    return route('report.pj.attendance.percentage.index', array_merge(request()->query(), [
                                        'sort' => $key,
                                        'metric' => $metric,
                                        'direction' => $nextDirection,
                                    ]));
                                };
                                $pjMetricLinkClass = function (string $key, string $metric) use ($sort, $sortMetric) {
                                    return ($sort === $key && $sortMetric === $metric) ? 'pj-metric-link active' : 'pj-metric-link';
                                };
                                $pjSortIcon = function (string $key) use ($sort, $sortDirection) {
                                    if ($sort !== $key) {
                                        return '<i class="fas fa-sort ms-1 opacity-75" aria-hidden="true"></i>';
                                    }

                                    return $sortDirection === 'asc'
                                        ? '<i class="fas fa-sort-up ms-1" aria-hidden="true"></i>'
                                        : '<i class="fas fa-sort-down ms-1" aria-hidden="true"></i>';
                                };
                            @endphp
                            <thead>
                                <tr class="text-center">
                                    <th class="pj-head" rowspan="3" style="width: 46px;">No</th>
                                    <th class="pj-head" rowspan="3" style="min-width: 210px;">Nama Unit</th>
                                    @if (count($months) > 0)
                                        <th class="pj-head" colspan="{{ count($months) * 2 }}">Bulan</th>
                                    @endif
                                    <th class="pj-head-total" colspan="2">Total Kehadiran PJ (Periode)</th>
                                </tr>
                                <tr class="text-center">
                                    @foreach ($months as $month)
                                        <th class="pj-month" colspan="2">{{ $monthLabels[$month] }}</th>
                                    @endforeach
                                    <th class="pj-total-head" rowspan="2" @if ($sort === 'total_unit') aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                        <a href="{{ $pjSortLink('total_unit', $sortMetric) }}" class="pj-sortlink"
                                           title="Urutkan berdasarkan Total di Unit (jumlah kehadiran PJ di unitnya)">
                                            Total<br>di Unit {!! $pjSortIcon('total_unit') !!}
                                        </a>
                                        <div class="pj-metric-toggle">
                                            <a href="{{ $pjSortLink('total_unit', 'angka') }}" class="{{ $pjMetricLinkClass('total_unit', 'angka') }}"
                                               title="Urutkan berdasarkan angka (jumlah kehadiran PJ)">angka</a>
                                            <span class="pj-metric-sep">|</span>
                                            <a href="{{ $pjSortLink('total_unit', 'persen') }}" class="{{ $pjMetricLinkClass('total_unit', 'persen') }}"
                                               title="Urutkan berdasarkan persentase kehadiran PJ">persen</a>
                                        </div>
                                    </th>
                                    <th class="pj-total-head" rowspan="2" @if ($sort === 'total_luar') aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                        <a href="{{ $pjSortLink('total_luar', $sortMetric) }}" class="pj-sortlink"
                                           title="Urutkan berdasarkan Total di Luar Unit (jumlah kehadiran PJ di luar tugasnya)">
                                            Total<br>di Luar Unit {!! $pjSortIcon('total_luar') !!}
                                        </a>
                                        <div class="pj-metric-toggle">
                                            <a href="{{ $pjSortLink('total_luar', 'angka') }}" class="{{ $pjMetricLinkClass('total_luar', 'angka') }}"
                                               title="Urutkan berdasarkan angka (jumlah kehadiran PJ di luar unit)">angka</a>
                                            <span class="pj-metric-sep">|</span>
                                            <a href="{{ $pjSortLink('total_luar', 'persen') }}" class="{{ $pjMetricLinkClass('total_luar', 'persen') }}"
                                               title="Urutkan berdasarkan persentase porsi luar">persen</a>
                                        </div>
                                    </th>
                                </tr>
                                <tr class="text-center">
                                    @foreach ($months as $month)
                                        <th class="pj-sub">Di Unit</th>
                                        <th class="pj-sub pj-sub-alt">Di Luar Unit</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($units as $unit)
                                    <tr>
                                        <td class="text-center">{{ $loop->iteration }}</td>
                                        <td>
                                            {{ $unit['unit_name'] }}
                                            @if (!$unit['unit_active'])
                                                <span class="badge badge-secondary ms-1">Nonaktif</span>
                                            @endif
                                            <div class="small text-muted">
                                                PJ: {{ $unit['pj_name'] }}
                                                @if (!empty($unit['pj_note']))
                                                    <span class="pj-pjnote">({{ $unit['pj_note'] }})</span>
                                                @endif
                                            </div>
                                        </td>
                                        @foreach ($months as $month)
                                            @php
                                                $cell = $unit['months'][$month];
                                                $cellUrl = route('report.pj.attendance.percentage.detail', array_filter([
                                                    'unit_id' => $unit['unit_id'],
                                                    'month' => $month,
                                                    'pj_id' => $unit['pj_id'],
                                                ]));
                                                $cellTitle = $unit['unit_name'] . ' — ' . $monthLabels[$month];
                                            @endphp
                                            @if ($cell === null)
                                                <td class="text-center" colspan="2">
                                                    <span class="pj-frac pj-frac-dim" title="Bukan PJ bertugas pada bulan ini">&ndash;</span>
                                                </td>
                                            @else
                                            <td class="text-center">
                                                <button type="button" class="btn btn-link p-0 pj-cell js-pj-detail"
                                                        data-url="{{ $cellUrl }}"
                                                        data-title="{{ $cellTitle }}"
                                                        title="Klik untuk melihat detail kehadiran unit ini ({{ $monthLabels[$month] }})">
                                                    @if ($cell['total_latihan'] > 0)
                                                        <span class="pj-frac"><strong>{{ $cell['hadir_pj'] }}</strong>/{{ $cell['total_latihan'] }}</span>
                                                    @else
                                                        <span class="pj-frac pj-frac-dim">&ndash;</span>
                                                    @endif
                                                    @if ($cell['total_libur'] > 0)
                                                        <span class="pj-liburcard" title="{{ $cell['total_libur'] }} hari libur pada bulan ini — tidak dihitung dalam persentase">libur {{ $cell['total_libur'] }} kali</span>
                                                    @endif
                                                </button>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-link p-0 pj-cell js-pj-detail"
                                                        data-url="{{ $cellUrl }}"
                                                        data-title="{{ $cellTitle }}"
                                                        title="Klik untuk melihat detail kehadiran unit ini ({{ $monthLabels[$month] }})">
                                                    @if ($cell['total_latihan'] > 0)
                                                        <span class="pj-frac pj-frac-alt"><strong>{{ $cell['hadir_pj_luar'] }}</strong>/{{ $cell['total_latihan'] }}</span>
                                                    @elseif ($cell['hadir_pj_luar'] > 0)
                                                        <span class="pj-frac pj-frac-alt" title="Tidak ada latihan di unit ini pada rentang tugas PJ tsb; angka = kehadiran PJ di unit lain"><strong>{{ $cell['hadir_pj_luar'] }}</strong></span>
                                                    @else
                                                        <span class="pj-frac pj-frac-dim">&ndash;</span>
                                                    @endif
                                                    @if ($cell['total_libur'] > 0)
                                                        <span class="pj-liburcard" title="{{ $cell['total_libur'] }} hari libur pada bulan ini — tidak dihitung dalam persentase">libur {{ $cell['total_libur'] }} kali</span>
                                                    @endif
                                                </button>
                                            </td>
                                            @endif
                                        @endforeach
                                        <td class="text-center pj-sumcell">
                                            @if ($unit['totals']['total_latihan'] > 0)
                                                <div class="pj-frac pj-totalfrac"><strong>{{ $unit['totals']['hadir_pj'] }}</strong>/{{ $unit['totals']['total_latihan'] }}</div>
                                            @elseif ($unit['totals']['hadir_pj'] > 0)
                                                <div class="pj-frac pj-totalfrac"><strong>{{ $unit['totals']['hadir_pj'] }}</strong></div>
                                            @else
                                                <div class="pj-frac pj-totalfrac pj-frac-dim">&ndash;</div>
                                            @endif
                                            @if ($unit['totals']['kehadiran_pct'] !== null)
                                                <span class="pj-pcard" title="Kehadiran PJ di unit ini {{ $unit['totals']['hadir_pj'] }} dari {{ $unit['totals']['total_latihan'] }} latihan">
                                                    <b>{{ $unit['totals']['kehadiran_pct'] }}%</b>
                                                    <small>kehadiran</small>
                                                </span>
                                            @else
                                                <span class="pj-pcard pj-pcard-none" title="Belum ada latihan">-</span>
                                            @endif
                                        </td>
                                        <td class="text-center pj-sumcell">
                                            @if ($unit['totals']['total_latihan'] > 0)
                                                <div class="pj-frac pj-totalfrac pj-frac-alt"><strong>{{ $unit['totals']['hadir_pj_luar'] }}</strong>/{{ $unit['totals']['total_latihan'] }}</div>
                                            @elseif ($unit['totals']['hadir_pj_luar'] > 0)
                                                <div class="pj-frac pj-totalfrac pj-frac-alt"><strong>{{ $unit['totals']['hadir_pj_luar'] }}</strong></div>
                                            @else
                                                <div class="pj-frac pj-totalfrac pj-frac-dim">&ndash;</div>
                                            @endif
                                            @if ($unit['totals']['porsi_luar_pct'] !== null)
                                                <span class="pj-pcard" title="{{ $unit['totals']['hadir_pj_luar'] }} dari {{ $unit['totals']['hadir_pj'] + $unit['totals']['hadir_pj_luar'] }} kehadiran PJ terjadi di unit lain">
                                                    <b>{{ $unit['totals']['porsi_luar_pct'] }}%</b>
                                                    <small>porsi luar</small>
                                                </span>
                                            @else
                                                <span class="pj-pcard pj-pcard-none" title="Belum ada kehadiran">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ 4 + count($months) * 2 }}" class="text-center">
                                            @if ($hasUnits)
                                                Tidak ada unit pada periode yang dipilih
                                            @else
                                                Belum ada unit yang dapat diakses
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if (count($units) > 0 && count($months) > 0)
                                <tfoot>
                                    <tr class="pj-foot">
                                        <td></td>
                                        <td><strong>Total semua unit</strong></td>
                                        @foreach ($months as $month)
                                            <td class="text-center">{{ $summary['months'][$month]['hadir_pj'] }}</td>
                                            <td class="text-center">{{ $summary['months'][$month]['hadir_pj_luar'] }}</td>
                                        @endforeach
                                        <td class="text-center">{{ $summary['hadir_pj'] }}</td>
                                        <td class="text-center">{{ $summary['hadir_pj_luar'] }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    <div class="small text-muted mt-2">
                        Baris Total = jumlah nilai tiap kolom dari semua unit (PJ yang memegang beberapa unit dihitung pada tiap unitnya).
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
            padding: 8px 7px;
            font-size: .875rem;
        }
        #pjAttendancePercentageTable thead th.pj-head {
            background-color: #007bff;
            color: #fff;
            font-weight: 700;
            font-size: .8rem;
            letter-spacing: .3px;
            border: 1px solid #0b5ed7;
        }
        #pjAttendancePercentageTable thead th.pj-head-total {
            background-color: #198754;
            color: #fff;
            font-weight: 700;
            font-size: .8rem;
            letter-spacing: .3px;
            border: 1px solid #146c43;
        }
        #pjAttendancePercentageTable thead th.pj-month {
            background-color: #0b5ed7;
            color: #fff;
            font-size: .85rem;
        }
        #pjAttendancePercentageTable thead th.pj-sub {
            background-color: #e7f0ff;
            color: #0b3d91;
            font-size: .78rem;
            white-space: nowrap;
        }
        #pjAttendancePercentageTable thead th.pj-sub-alt {
            background-color: #fff3e0;
            color: #b26a00;
        }
        #pjAttendancePercentageTable thead th.pj-total-head {
            background-color: #e8f5ee;
            color: #0f5132;
            font-size: .8rem;
            line-height: 1.25;
        }
        #pjAttendancePercentageTable .pj-cell {
            text-decoration: none;
            line-height: 1.25;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        #pjAttendancePercentageTable .pj-cell:hover .pj-frac {
            text-decoration: underline;
        }
        #pjAttendancePercentageTable .pj-frac {
            font-size: .875rem;
            color: #0d6efd;
            white-space: nowrap;
        }
        #pjAttendancePercentageTable .pj-frac strong {
            font-size: .95rem;
        }
        #pjAttendancePercentageTable .pj-frac-alt {
            color: #b26a00;
        }
        #pjAttendancePercentageTable .pj-frac-dim {
            color: #adb5bd;
        }
        #pjAttendancePercentageTable .pj-liburcard {
            display: inline-block;
            margin-top: 3px;
            padding: 1px 7px;
            font-size: .68rem;
            font-weight: 600;
            line-height: 1.35;
            color: #8a5a00;
            background: #fff8e6;
            border: 1px solid #ffe0a3;
            border-radius: 6px;
            white-space: nowrap;
        }
        #pjAttendancePercentageTable .pj-sortlink {
            color: #0f5132;
            text-decoration: none;
            display: inline-block;
        }
        #pjAttendancePercentageTable .pj-sortlink:hover {
            text-decoration: underline;
        }
        #pjAttendancePercentageTable .pj-metric-toggle {
            font-size: 0.68rem;
            font-weight: 400;
            margin-top: 4px;
            white-space: nowrap;
        }
        #pjAttendancePercentageTable .pj-metric-link {
            color: #0f5132;
            opacity: 0.65;
            text-decoration: none;
        }
        #pjAttendancePercentageTable .pj-metric-link:hover {
            opacity: 1;
            text-decoration: underline;
        }
        #pjAttendancePercentageTable .pj-metric-link.active {
            opacity: 1;
            font-weight: 700;
            text-decoration: underline;
        }
        #pjAttendancePercentageTable .pj-metric-sep {
            opacity: 0.45;
            margin: 0 2px;
        }
        #pjAttendancePercentageTable .pj-sumcell {
            background-color: #fbfefc;
            min-width: 104px;
        }
        #pjAttendancePercentageTable .pj-bignum {
            font-size: 1rem;
            font-weight: 700;
            color: #0f5132;
            line-height: 1.2;
            margin-bottom: 3px;
        }
        #pjAttendancePercentageTable .pj-totalfrac {
            display: block;
            font-size: 1rem;
            line-height: 1.2;
            margin-bottom: 3px;
        }
        #pjAttendancePercentageTable .pj-totalfrac strong {
            font-size: 1.05rem;
        }
        #pjAttendancePercentageTable .pj-pcard {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            line-height: 1.1;
            background: #e8f5ee;
            border: 1px solid #b7e1c9;
            border-radius: 8px;
            padding: 3px 9px;
            min-width: 62px;
        }
        #pjAttendancePercentageTable .pj-pcard b {
            font-size: .8rem;
            color: #0f5132;
        }
        #pjAttendancePercentageTable .pj-pcard small {
            font-size: .6rem;
            text-transform: uppercase;
            letter-spacing: .4px;
            color: #3d6b55;
        }
        #pjAttendancePercentageTable .pj-pcard-none {
            color: #adb5bd;
            background: #f1f3f5;
            border-color: #dee2e6;
            padding: 5px 9px;
        }
        #pjAttendancePercentageTable tfoot td {
            background-color: #f1f5f9;
            font-weight: 700;
            color: #0f5132;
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

            // Export kartu ringkasan ke PNG. Elemen diklon dengan lebar penuh agar
            // tabel lebar (mis. Januari-Desember) tidak terpotong oleh .table-responsive.
            document.getElementById('exportToImage')?.addEventListener('click', function () {
                const button = this;
                const originalText = button.innerHTML;

                button.disabled = true;
                button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';

                const source = document.getElementById('container-img-export') || document.body;

                setTimeout(function () {
                    const host = document.createElement('div');
                    host.style.cssText = 'position:fixed;left:0;top:0;z-index:-1;background:#ffffff;padding:16px;width:max-content;max-width:none;';

                    const clone = source.cloneNode(true);
                    clone.removeAttribute('id');
                    clone.style.width = 'max-content';
                    clone.style.maxWidth = 'none';
                    clone.style.margin = '0';
                    clone.querySelectorAll('.table-responsive').forEach(function (el) {
                        el.style.overflow = 'visible';
                        el.style.width = 'max-content';
                        el.style.maxWidth = 'none';
                    });
                    // html2canvas 1.4.1 tidak merender teks di dalam flex-column (pill
                    // persentase kosong saat export) → ubah jadi block untuk klon export.
                    clone.querySelectorAll('.pj-pcard').forEach(function (el) {
                        el.style.display = 'block';
                        el.style.width = '72px';
                        el.style.margin = '0 auto';
                        el.style.textAlign = 'center';
                    });
                    clone.querySelectorAll('.pj-pcard b, .pj-pcard small').forEach(function (el) {
                        el.style.display = 'block';
                    });

                    host.appendChild(clone);
                    document.body.appendChild(host);

                    const exportWidth = Math.ceil(clone.scrollWidth);
                    const exportHeight = Math.ceil(clone.scrollHeight);

                    html2canvas(clone, {
                        scale: 2,
                        logging: false,
                        useCORS: true,
                        allowTaint: true,
                        backgroundColor: '#ffffff',
                        width: exportWidth,
                        height: exportHeight,
                        windowWidth: exportWidth + 100,
                        windowHeight: exportHeight + 100,
                        scrollX: 0,
                        scrollY: 0
                    }).then(function (canvas) {
                        canvas.toBlob(function (blob) {
                            const url = URL.createObjectURL(blob);
                            const link = document.createElement('a');
                            link.download = `Presentase_Kehadiran_PJ_${formatPeriod('{{ $startPeriod }}')}_${formatPeriod('{{ $endPeriod }}')}.png`;
                            link.href = url;
                            link.click();
                            URL.revokeObjectURL(url);
                        }, 'image/png');
                    }).catch(function (error) {
                        console.error('Error exporting image:', error);
                        alert('Gagal mengexport gambar. Silakan coba lagi.');
                    }).finally(function () {
                        host.remove();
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
