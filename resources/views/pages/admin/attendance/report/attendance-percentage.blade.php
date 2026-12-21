@extends('layout.index_admin')
@section('title', 'Presentase Kehadiran')
@section('breadcrumb')
    <ol class="breadcrumb float-sm-end">
        <li class="breadcrumb-item active">Manajemen Absensi</li>
        <li class="breadcrumb-item active">Presentase Kehadiran</li>
    </ol>
@endsection
@section('content')

    <!-- Filter Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card card-sm">
                <div class="card-body">
                    <form id="filterForm" method="GET" action="{{ route('report.attendance.percentage.index') }}">
                        <div class="row">
                            <div class="col-lg-3 col-md-6 mb-3">
                                <label for="start_period" class="">Periode Awal</label>
                                <input type="month" class="form-control" id="start_period" name="start_period" value="{{ $startPeriod }}">
                            </div>

                            <div class="col-lg-3 col-md-6 mb-3">
                                <label for="end_period" class="">Periode Akhir</label>
                                <input type="month" class="form-control" id="end_period" name="end_period" value="{{ $endPeriod }}">
                            </div>

                            <div class="col-lg-3 col-md-6 mb-3">
                                <label for="ts_from" class="">Tingkatan Sabuk (Dari)</label>
                                <select class="form-select" id="ts_from" name="ts_from">
                                    <option value="">Semua Tingkatan</option>
                                    @foreach ($tsList as $ts)
                                        <option value="{{ $ts->id }}" {{ (string) $tsFrom === (string) $ts->id ? 'selected' : '' }}>
                                            {{ $ts->alias ? $ts->alias . ' - ' : '' }}{{ $ts->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-lg-3 col-md-6 mb-3">
                                <label for="ts_to" class="">Tingkatan Sabuk (Sampai)</label>
                                <select class="form-select" id="ts_to" name="ts_to">
                                    <option value="">Semua Tingkatan</option>
                                    @foreach ($tsList as $ts)
                                        <option value="{{ $ts->id }}" {{ (string) $tsTo === (string) $ts->id ? 'selected' : '' }}>
                                            {{ $ts->alias ? $ts->alias . ' - ' : '' }}{{ $ts->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Filter Buttons -->
                            <div class="col-12 mb-2 d-flex align-items-end flex-wrap gap-2">
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="fas fa-search"></i> Cari
                                </button>
                                <a href="{{ route('report.attendance.percentage.index') }}" class="btn btn-sm btn-secondary">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                                <button type="button" class="btn btn-success btn-sm" id="exportToImage">
                                    <i class="fas fa-image"></i> Export ke Gambar
                                </button>
                                <button type="button" class="btn btn-dark btn-sm" id="exportToMarkdown">
                                    <i class="fas fa-file-code"></i> Export ke Markdown
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Data Table -->
    <div class="row">
        <div class="col-md-12">
            <div class="card" id="container-img-export">
                <div class="card-header">
                    <h2 class="card-title">Data Presentase Kehadiran Pelatih ({{ \Carbon\Carbon::parse($startPeriod)->locale('id')->translatedFormat('F Y') }} - {{ \Carbon\Carbon::parse($endPeriod)->locale('id')->translatedFormat('F Y') }})</h2>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover" id="attendancePercentageTable">
                            <thead>
                                @php
                                    $currentSort = $sort ?? null;
                                    $currentDirection = $sortDirection ?? 'desc';
                                    $sortLink = function ($key) use ($currentSort, $currentDirection) {
                                        $nextDirection = ($currentSort === $key && $currentDirection === 'desc') ? 'asc' : 'desc';
                                        return route('report.attendance.percentage.index', array_merge(request()->query(), [
                                            'sort' => $key,
                                            'direction' => $nextDirection,
                                        ]));
                                    };
                                    $sortIcon = function ($key) use ($currentSort, $currentDirection) {
                                        if ($currentSort !== $key) {
                                            return '<i class="fas fa-sort ms-1 opacity-75"></i>';
                                        }
                                        return $currentDirection === 'asc'
                                            ? '<i class="fas fa-sort-up ms-1"></i>'
                                            : '<i class="fas fa-sort-down ms-1"></i>';
                                    };
                                @endphp
                                <tr class="text-center bg-primary text-white">
                                    <th style="border-top: none; border-bottom: none; vertical-align: middle; min-width: 40px;"><span class="visually-hidden">Kolom</span></th>
                                    <th style="border-top: none; border-bottom: none; vertical-align: middle; width: 200px;"><span class="visually-hidden">Kolom</span></th>
                                    <th style="border-top: none; border-bottom: none; vertical-align: middle; min-width: 80px;"><span class="visually-hidden">Kolom</span></th>
                                    @foreach ($months as $month)
                                        <th colspan="3" style="min-width: 240px;">{{ \Carbon\Carbon::parse($month . '-01')->locale('id')->translatedFormat('F Y') }}</th>
                                    @endforeach
                                    <th class="text-white" style="border-top: none; border-bottom: none; vertical-align: middle; min-width: 80px;"><span class="visually-hidden">Kolom</span></th>
                                    <th class="text-white" style="border-top: none; border-bottom: none; vertical-align: middle; min-width: 80px;"><span class="visually-hidden">Kolom</span></th>
                                    <th class="bg-success text-white" style="border-top: none; border-bottom: none; vertical-align: middle; min-width: 80px;"><span class="visually-hidden">Kolom</span></th>
                                </tr>
                                <tr class="text-center bg-light">
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;">#</th>
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;">Nama Pelatih</th>
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;">TS</th>
                                    @foreach ($months as $month)
                                        <th style="min-width: 80px;">Kehadiran Unit</th>
                                        <th style="min-width: 80px;">Kehadiran Almaka</th>
                                        <th style="min-width: 80px;">Total Hadir</th>
                                    @endforeach
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;" @if($currentSort === 'total_unit') aria-sort="{{ $currentDirection === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                        <a href="{{ $sortLink('total_unit') }}" class="text-white text-decoration-none" title="Urutkan berdasarkan Total Unit">
                                            Total Unit {!! $sortIcon('total_unit') !!}
                                        </a>
                                    </th>
                                    <th class="bg-primary" style="border-top:none; border-bottom: none;" @if($currentSort === 'total_almaka') aria-sort="{{ $currentDirection === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                        <a href="{{ $sortLink('total_almaka') }}" class="text-white text-decoration-none" title="Urutkan berdasarkan Total Almaka">
                                            Total Almaka {!! $sortIcon('total_almaka') !!}
                                        </a>
                                    </th>
                                    <th class="bg-success" style="border-top:none; border-bottom: none;" @if($currentSort === 'total') aria-sort="{{ $currentDirection === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                        <a href="{{ $sortLink('total') }}" class="text-white text-decoration-none" title="Urutkan berdasarkan Total">
                                            Total {!! $sortIcon('total') !!}
                                        </a>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($coaches as $index => $coach)
                                    <tr>
                                        <td class="text-center">{{ $loop->iteration }}</td>
                                        <td>{{ $coach['nama_pelatih'] }}</td>
                                        @php
                                            $initials = '';
                                            if (!empty($coach['tingkatan_sabuk'])) {
                                                $words = preg_split('/\s+/', trim($coach['tingkatan_sabuk']));
                                                $initials = implode('', array_map(function($w){ return strtoupper(substr($w,0,1)); }, $words));
                                            }
                                        @endphp
                                        <td class="text-center">{{ $initials }}</td>
                                        @foreach ($months as $month)
                                            @php
                                                $data = $coach['months'][$month] ?? null;
                                            @endphp
                                            @if ($data)
                                                <td class="text-center">
                                                    {{$data['kehadiran_di_unit']}}
                                                </td>
                                                <td class="text-center">
                                                   {{$data['kehadiran_di_kalideres']}}
                                                </td>
                                                <td class="text-center bg-warning"><strong>{{ $data['kehadiran_di_unit'] + $data['kehadiran_di_kalideres'] }}</strong></td>
                                            @else
                                                <td class="text-center text-muted">-</td>
                                                <td class="text-center text-muted">-</td>
                                                <td class="text-center text-muted bg-warning">-</td>
                                            @endif
                                        @endforeach
                                        @php
                                            $totalUnit = (int) ($coach['total_unit'] ?? 0);
                                            $totalAlmaka = (int) ($coach['total_almaka'] ?? 0);
                                            $totalAll = (int) ($coach['total_all'] ?? 0);
                                        @endphp
                                        <td class="text-center">
                                            {!! $totalUnit == 0 ? "-" : "<strong class='text-success'>".$totalUnit."</strong> / ".$totalSesiUnit !!}<br>
                                            <span class="badge badge-success">{{ $totalUnit > 0 && $totalSesiUnit > 0 ? number_format(($totalUnit / $totalSesiUnit) * 100, 0) . '%' : '' }}</span>
                                        </td>
                                        <td class="text-center">
                                            {!! $totalAlmaka == 0 ? "-" : "<strong class='text-success'>".$totalAlmaka."</strong> / ".$totalSesiAlmaka !!}<br>
                                            <span class="badge badge-success">{{ $totalAlmaka > 0 && $totalSesiAlmaka > 0 ? number_format(($totalAlmaka / $totalSesiAlmaka) * 100, 0) . '%' : '' }}</span>
                                        </td>
                                        <td class="text-center bg-success"><strong>{{ $totalAll == 0 ? "-" : $totalAll }}</strong></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ 3 + (count($months) * 3) }}" class="text-center">Tidak ada data kehadiran untuk periode yang dipilih</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('script')
    <!-- html2canvas library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    
    <script>
        // Export div to image
        document.getElementById('exportToImage')?.addEventListener('click', async function() {
            const button = this;
            const originalText = button.innerHTML;

            // Show loading state
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';

            const element = document.getElementById('container-img-export') || document.body;
            const responsive = element.querySelector('.table-responsive');
            const table = element.querySelector('table');
            const originalElementStyle = element.style.cssText;
            const originalResponsiveStyle = responsive ? responsive.style.cssText : null;
            const originalTableStyle = table ? table.style.cssText : null;
            const originalBodyOverflowX = document.body.style.overflowX;
            // Lebar penuh tabel saat masih di dalam container scroll (semua kolom terhitung)
            const tableFullWidth = table ? Math.ceil(table.scrollWidth) : 0;

            try {
                // Lepas batas scroll horizontal agar seluruh bulan (Jan-Des) ikut ter-render,
                // kunci lebar tabel seperti tampilan di layar lalu lebarkan card mengikutinya.
                if (table && tableFullWidth > 0) {
                    table.style.width = tableFullWidth + 'px';
                }
                if (responsive) {
                    responsive.style.overflow = 'visible';
                    responsive.style.overflowX = 'visible';
                    responsive.style.overflowY = 'visible';
                    responsive.style.width = 'max-content';
                    responsive.style.maxWidth = 'none';
                }
                element.style.width = 'max-content';
                element.style.maxWidth = 'none';
                element.style.overflow = 'visible';
                document.body.style.overflowX = 'hidden';

                // Beri waktu browser menghitung ulang layout sebelum diukur
                await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));

                const rect = element.getBoundingClientRect();
                const fullWidth = Math.ceil(Math.max(rect.width, element.scrollWidth));
                const fullHeight = Math.ceil(Math.max(rect.height, element.scrollHeight));

                const canvas = await html2canvas(element, {
                    scale: 2, // Higher quality
                    logging: false,
                    useCORS: true,
                    allowTaint: true,
                    backgroundColor: '#ffffff',
                    width: fullWidth,
                    height: fullHeight,
                    windowWidth: Math.max(window.innerWidth, fullWidth),
                    windowHeight: Math.max(window.innerHeight, fullHeight)
                });

                await new Promise((resolve, reject) => {
                    canvas.toBlob(function(blob) {
                        if (!blob) {
                            reject(new Error('Gagal membuat gambar'));
                            return;
                        }

                        // Create download link
                        const url = URL.createObjectURL(blob);
                        const link = document.createElement('a');
                        const fileName = `Presentase_Kehadiran_${formatPeriod('{{ $startPeriod }}')}_${formatPeriod('{{ $endPeriod }}')}.png`;

                        link.download = fileName;
                        link.href = url;
                        link.click();

                        // Cleanup
                        URL.revokeObjectURL(url);
                        resolve();
                    }, 'image/png');
                });
            } catch (error) {
                console.error('Error exporting image:', error);
                alert('Gagal mengexport gambar. Silakan coba lagi.');
            } finally {
                // Restore layout & button state
                element.style.cssText = originalElementStyle;
                if (responsive && originalResponsiveStyle !== null) {
                    responsive.style.cssText = originalResponsiveStyle;
                }
                if (table && originalTableStyle !== null) {
                    table.style.cssText = originalTableStyle;
                }
                document.body.style.overflowX = originalBodyOverflowX;

                button.disabled = false;
                button.innerHTML = originalText;
            }
        });

        function formatPeriod(period) {
            const [year, month] = period.split('-');
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
            return `${months[parseInt(month) - 1]}_${year}`;
        }

        // Export tabel Presentase Kehadiran ke file Markdown (.md)
        document.getElementById('exportToMarkdown')?.addEventListener('click', function() {
            const table = document.getElementById('attendancePercentageTable');
            if (!table || !table.tHead || !table.tBodies.length) return;

            const cleanText = (node) => {
                const clone = node.cloneNode(true);
                clone.querySelectorAll('.visually-hidden').forEach(el => el.remove());
                clone.querySelectorAll('.badge').forEach(badge => {
                    const badgeText = badge.textContent.trim();
                    badge.replaceWith(badgeText ? document.createTextNode(` (${badgeText})`) : '');
                });
                clone.querySelectorAll('br').forEach(br => br.replaceWith(' '));
                return clone.textContent.replace(/\s+/g, ' ').trim();
            };
            const escapeCell = (value) => String(value).replace(/\\/g, '\\\\').replace(/\|/g, '\\|');

            const headerRow1 = table.tHead.rows[0];
            const headerRow2 = table.tHead.rows[1];
            if (!headerRow1 || !headerRow2) return;

            // Baris header pertama: label bulan (colspan 3) -> digabung dengan subkolom di header kedua
            const monthLabels = Array.from(headerRow1.cells)
                .filter(th => th.colSpan === 3)
                .map(cleanText);

            const headers = Array.from(headerRow2.cells).map((th, i) => {
                const text = cleanText(th);
                const monthIndex = Math.floor((i - 3) / 3);
                if (i >= 3 && monthIndex >= 0 && monthIndex < monthLabels.length) {
                    return `${monthLabels[monthIndex]} - ${text}`;
                }
                return text;
            });

            const lines = [];
            const title = cleanText(document.querySelector('#container-img-export .card-title'));
            if (title) {
                lines.push(`# ${title}`, '');
            }
            lines.push(`| ${headers.map(escapeCell).join(' | ')} |`);
            lines.push(`| ${headers.map(() => '---').join(' | ')} |`);

            Array.from(table.tBodies[0].rows).forEach(tr => {
                const cells = Array.from(tr.cells);
                // Lewati baris placeholder "Tidak ada data ..." (colspan penuh)
                if (cells.length === 1 && cells[0].colSpan > 1) return;
                lines.push(`| ${cells.map(td => escapeCell(cleanText(td))).join(' | ')} |`);
            });

            const markdown = lines.join('\n') + '\n';
            const blob = new Blob([markdown], { type: 'text/markdown;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `Presentase_Kehadiran_${formatPeriod('{{ $startPeriod }}')}_${formatPeriod('{{ $endPeriod }}')}.md`;
            link.click();
            URL.revokeObjectURL(url);
        });
    </script>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('assets') }}/plugins/datatables-bs5/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="{{ asset('assets') }}/plugins/datatables-buttons/css/buttons.bootstrap5.min.css">
<style>
    .table th, .table td {
        vertical-align: middle;
        white-space: nowrap;
        padding: 8px 5px;
        font-size: .875rem;
        border: 1px solid #dee2e6;
    }
    .badge {
        font-size: .875rem;
        padding: 0.4em 0.6em;
        min-width: 45px;
    }
    #attendancePercentageTable {
        font-size: .875rem;
        border-collapse: collapse;
    }
    #attendancePercentageTable thead tr:first-child th {
        background-color: #007bff !important;
        color: white !important;
        font-weight: bold;
        border: 1px solid #0056b3;
    }
    #attendancePercentageTable thead tr:nth-child(2) th {
        background-color: #f8f9fa;
        font-weight: 600;
        border: 1px solid #dee2e6;
    }
    #attendancePercentageTable thead th.bg-success {
        background-color: #28a745 !important;
        color: white !important;
    }
    .table-responsive {
        overflow-x: auto;
    }
    #attendancePercentageTable_wrapper {
        overflow-x: auto;
    }
</style>
</style>
@endpush
