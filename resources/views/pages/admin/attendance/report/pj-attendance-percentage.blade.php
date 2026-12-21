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
                                <a href="{{ route('report.pj.attendance.percentage.export-md', array_filter(['start_period' => $startPeriod, 'end_period' => $endPeriod, 'sort' => $sort, 'direction' => $sort ? $sortDirection : null])) }}"
                                   class="btn btn-sm btn-dark" id="exportToMd">
                                    <i class="fas fa-file-alt"></i> Export ke MD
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
                    <p class="text-muted small mb-1 mt-1">
                        <strong>Di Unit</strong> = PJ hadir di unitnya sendiri &middot;
                        <strong>Di Luar Unit</strong> = PJ hadir pada sesi latihan saat dia bukan PJ yang bertugas pada tanggal sesi itu (termasuk unit yang juga ia pimpin tidak dihitung luar) &middot;
                        unit <strong>KALIDERES</strong> (latihan gabungan) tidak ditampilkan dan tidak dihitung &middot;
                        format sel <strong>3/4</strong> = hadir 3 dari 4 latihan unit bulan itu,
                        <strong>(libur N kali)</strong> = hari libur tercatat dan tidak dihitung &middot;
                        tanda <strong>&ndash;</strong> = belum ada latihan di unit itu bulan tsb &middot;
                        PJ yang bertugas ditentukan per tanggal sesi dari riwayat PJ unit; bila PJ berganti di dalam periode, baris unit dipecah per PJ &middot;
                        klik sel untuk melihat detail kehadiran unit pada bulan tersebut.
                    </p>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle" id="pjAttendancePercentageTable">
                            @php
                                $pjSortLink = function (string $key) use ($sort, $sortDirection) {
                                    $nextDirection = ($sort === $key && $sortDirection === 'desc') ? 'asc' : 'desc';

                                    return route('report.pj.attendance.percentage.index', array_merge(request()->query(), [
                                        'sort' => $key,
                                        'direction' => $nextDirection,
                                    ]));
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
                                        <a href="{{ $pjSortLink('total_unit') }}" class="pj-sortlink"
                                           title="Urutkan berdasarkan Total di Unit (jumlah kehadiran PJ di unitnya)">
                                            Total<br>di Unit {!! $pjSortIcon('total_unit') !!}
                                        </a>
                                    </th>
                                    <th class="pj-total-head" rowspan="2" @if ($sort === 'total_luar') aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                        <a href="{{ $pjSortLink('total_luar') }}" class="pj-sortlink"
                                           title="Urutkan berdasarkan Total di Luar Unit (jumlah kehadiran PJ di unit lain)">
                                            Total<br>di Luar Unit {!! $pjSortIcon('total_luar') !!}
                                        </a>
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
                                            <div class="pj-bignum">{{ $unit['totals']['hadir_pj'] }}</div>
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
                                            <div class="pj-bignum">{{ $unit['totals']['hadir_pj_luar'] }}</div>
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
