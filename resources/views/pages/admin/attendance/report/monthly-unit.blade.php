@extends('layout.index_admin')
@section('title', 'Rekap Kehadiran Unit Bulanan')
@section('breadcrumb')
    <ol class="breadcrumb float-sm-right">
        {{-- <li class="breadcrumb-item"><a href="#">User Management</a></li> --}}
        <li class="breadcrumb-item active">Manajemen Absensi</li>
        <li class="breadcrumb-item active">Rekap Kehadiran Unit Bulanan</li>
    </ol>
@endsection
@section('content')

    <!-- Filter Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card card-sm">
                <div class="card-body">
                    <form id="filterForm" method="GET" action="{{ route('report.unit.attendance.index') }}">
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="month" class="form-label">Bulan</label>
                                <select class="form-control" id="month" name="month">
                                    @for ($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>
                                            {{ \Carbon\Carbon::create()->month($m)->format('F') }}
                                        </option>
                                    @endfor
                                </select>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="year" class="form-label">Tahun</label>
                                <select class="form-control" id="year" name="year">
                                    @for ($y = date('Y') - 2; $y <= date('Y') + 1; $y++)
                                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>
                                            {{ $y }}
                                        </option>
                                    @endfor
                                </select>
                            </div>

                            <!-- Filter Buttons -->
                            <div class="col-md-4 mb-3 d-flex align-items-end">
                                <button type="submit" class="btn btn-sm btn-primary mr-2">
                                    <i class="fas fa-search"></i> Cari
                                </button>
                                <a href="{{ route('report.unit.attendance.index') }}" class="btn btn-sm btn-secondary mr-2">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                                <button class="btn btn-success btn-sm" type="button" id="exportToImageBtn">
                                    <i class="fas fa-download"></i> Download as Image
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-12 table-responsive" id="tableContainer">
            <div class="col-md-12 mb-3">
                <h4>Rekap Kehadiran Bulan {{ \Carbon\Carbon::create()->month($month)->locale('id')->translatedFormat('F') }} {{ $year }}</h4>
            </div>
            <table class="table table-striped table-bordered" id="attendanceReportTable">
                <thead>
                    <tr class="text-center">
                        <th>#</th>
                        <th>Nama Unit</th>
                        <th width="200">Week 1</th>
                        <th width="200">Week 2</th>
                        <th width="200">Week 3</th>
                        <th width="200">Week 4</th>
                        <th width="200">Week 5</th>
                        <th width="150">Export</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report as $index => $row)
                        <tr>
                            <td class="text-center">{{ $loop->iteration }}</td>
                            <td class="text-left">{{ $row['unit_name'] }}</td>
                            @foreach ($row['weeks'] as $weekNum => $weekData)
                                @php
                                    $isEmpty = empty($weekData);
                                    $shouldShowRed = $isEmpty && isset($weekStatus[$weekNum]) && $weekStatus[$weekNum]['should_check'];
                                @endphp
                                <td class="text-center" style="{{ $shouldShowRed ? 'background-color: #f8d7da; color: #721c24;' : '' }}">
                                    @if ($isEmpty)
                                        @if ($shouldShowRed)
                                            <strong>Belum Absensi</strong>
                                        @else
                                            -
                                        @endif
                                    @else
                                        @foreach ($weekData as $attendance)
                                            @if ($attendance->attendance_status != 'training')
                                                <a href="{{ route('attendance.coach.show', \Illuminate\Support\Facades\Crypt::encryptString($attendance->id)) }}">
                                                    {{ \Carbon\Carbon::parse($attendance->attendance_date)->toDateString() }}
                                                </a>
                                                <br>
                                                <span class="badge {{ App\Models\Attendance::mapAttendanceStatusToClass($attendance->attendance_status) }}">
                                                    {{ App\Models\Attendance::mapAttendanceStatus($attendance->attendance_status) }}
                                                </span>
                                                @if ($attendance->reason)
                                                    <br><small>({{ $attendance->reason }})</small>
                                                @endif
                                            @else
                                                <a href="{{ route('attendance.coach.show', \Illuminate\Support\Facades\Crypt::encryptString($attendance->id)) }}">
                                                    {{ \Carbon\Carbon::parse($attendance->attendance_date)->toDateString() }}
                                                </a>
                                            @endif
                                            @if (!$loop->last)
                                                <hr style="margin: 5px 0;">
                                            @endif
                                        @endforeach
                                    @endif
                                </td>
                            @endforeach
                            <td class="text-center" style="white-space: nowrap;">
                                <button type="button"
                                        class="btn btn-sm btn-outline-success btn-export-activity"
                                        data-unit-id="{{ $index }}"
                                        data-unit-name="{{ $row['unit_name'] }}"
                                        title="Export laporan aktivitas unit ini ke gambar PNG">
                                    <i class="fas fa-image"></i> Export Activity
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center">Data tidak ditemukan</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal pratinjau + download PNG laporan aktivitas per unit --}}
    <style>
        /* Batasi tinggi modal agar tombol aksi selalu terlihat dan sheet bisa di-scroll. */
        #activityExportModal .modal-dialog { max-height: calc(100vh - 60px); margin: 30px auto; }
        #activityExportModal .modal-content { max-height: calc(100vh - 60px); }
        #activityExportModal .modal-body { max-height: calc(100vh - 230px); overflow: auto; }
        #activityExportStage { min-height: 180px; }
    </style>
    <div class="modal fade" id="activityExportModal" tabindex="-1" role="dialog" aria-labelledby="activityExportTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Export Activity — <span id="activityExportTitle"></span></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="activityExportStatus" class="text-muted mb-2">Menyiapkan laporan…</div>
                    <div id="activityExportStage" class="table-responsive"></div>
                </div>
                <div class="modal-footer">
                    <a href="#" id="activityExportPrint" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener">
                        <i class="fas fa-external-link-alt"></i> Buka versi cetak
                    </a>
                    <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-sm btn-success" id="activityExportDownload" disabled>
                        <i class="fas fa-download"></i> Download PNG
                    </button>
                </div>
            </div>
        </div>
    </div>

@endsection
@section('script')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script>
        $('#attendanceReportTable').DataTable({
            pageLength: 25,
            ordering: false,
            paging: false,
            searching: false,
            info: false
        });

        // Function to export table to image
        function exportTableToImage(identifier) {
            const tableContainer = document.getElementById('tableContainer');
            const button = document.getElementById('exportToImageBtn');
            const table = document.getElementById('attendanceReportTable');
            
            // Store original styles
            const originalContainerStyle = tableContainer.style.cssText;
            const originalTableStyle = table.style.cssText;
            const originalOverflow = tableContainer.style.overflow;
            
            // Hide the button temporarily
            button.style.display = 'none';
            
            // Set fixed width for consistent rendering across devices
            tableContainer.style.overflow = 'visible';
            tableContainer.style.width = '1200px';
            tableContainer.style.maxWidth = 'none';
            table.style.width = '100%';
            
            // Wait a bit for styles to apply
            setTimeout(() => {
                html2canvas(tableContainer, {
                    scale: 2,
                    backgroundColor: '#ffffff',
                    logging: false,
                    useCORS: true,
                    width: 1200,
                    windowWidth: 1200
                }).then(canvas => {
                    // Convert canvas to image
                    const imgData = canvas.toDataURL('image/png');
                    
                    // Create download link
                    const link = document.createElement('a');
                    link.download = 'rekap-kehadiran-{{ $month }}-{{ $year }}.png';
                    link.href = imgData;
                    link.click();
                    
                    // Restore original styles
                    tableContainer.style.cssText = originalContainerStyle;
                    table.style.cssText = originalTableStyle;
                    button.style.display = '';
                }).catch(error => {
                    console.error('Error generating image:', error);
                    alert('Gagal mengekspor tabel ke gambar');
                    
                    // Restore original styles
                    tableContainer.style.cssText = originalContainerStyle;
                    table.style.cssText = originalTableStyle;
                    button.style.display = '';
                });
            }, 100);
        }

        // Attach click event to export button
        $('#exportToImageBtn').on('click', function() {
            exportTableToImage();
        });

        /* ------------------------------------------------------------------
         * Export Activity per unit -> PNG (format laporan latihan bulanan)
         * ------------------------------------------------------------------ */
        (function () {
            var reportMonth = {{ (int) $month }};
            var reportYear = {{ (int) $year }};
            var reportMonthName = @json(\Carbon\Carbon::create()->month((int) $month)->locale('id')->translatedFormat('F'));
            var activityUrlTemplate = @json(route('report.unit.attendance.activity', ['unit' => '__UNIT__']));

            var $modal = $('#activityExportModal');
            var $stage = $('#activityExportStage');
            var $status = $('#activityExportStatus');
            var $download = $('#activityExportDownload');
            var $print = $('#activityExportPrint');
            var $title = $('#activityExportTitle');

            var busy = false;
            var currentPng = null;
            var currentFileName = '';

            function slugify(text) {
                return String(text || '').toLowerCase()
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-+|-+$/g, '') || 'unit';
            }

            function pad2(num) {
                return (num < 10 ? '0' : '') + num;
            }

            function loadImage(url) {
                return new Promise(function (resolve) {
                    var img = new Image();
                    var settled = false;
                    var finish = function (ok) {
                        if (!settled) { settled = true; resolve(ok); }
                    };
                    var timer = setTimeout(function () { finish(false); }, 25000);

                    img.onload = function () { clearTimeout(timer); finish(true); };
                    img.onerror = function () { clearTimeout(timer); finish(false); };
                    img.src = url;
                });
            }

            function waitForImages(root) {
                var nodes = Array.prototype.slice.call(root.querySelectorAll('.act-photo'));

                return Promise.all(nodes.map(function (el) {
                    var match = (el.style.backgroundImage || '').match(/url\(['"]?(.*?)['"]?\)/);
                    if (!match || !match[1]) {
                        return Promise.resolve();
                    }
                    return loadImage(match[1]).then(function (ok) {
                        if (!ok) {
                            // Foto gagal dimuat (Drive privat/dihapus) -> jangan tampilkan kotak hitam.
                            el.style.visibility = 'hidden';
                        }
                    });
                })).then(function () {
                    // Bila semua foto dalam satu baris gagal, ganti dengan placeholder.
                    Array.prototype.forEach.call(root.querySelectorAll('.act-photos'), function (group) {
                        var photos = Array.prototype.slice.call(group.querySelectorAll('.act-photo'));
                        var visible = photos.filter(function (el) { return el.style.visibility !== 'hidden'; });

                        if (visible.length === 0) {
                            var placeholder = document.createElement('div');
                            placeholder.className = 'act-nofoto';
                            placeholder.textContent = '— tanpa dokumentasi —';
                            group.parentNode.replaceChild(placeholder, group);
                        }
                    });
                });
            }

            function triggerDownload(dataUrl, fileName) {
                var link = document.createElement('a');
                link.href = dataUrl;
                link.download = fileName;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            }

            function renderPng() {
                // Render elemen sheet-nya langsung (bukan wrapper modal) agar lebar
                // 1000px tidak terpotong oleh lebar container modal.
                var target = $stage[0].querySelector('.act-sheet') || $stage[0];

                return html2canvas(target, {
                    scale: 2,
                    backgroundColor: '#eef1f6',
                    useCORS: true,
                    logging: false,
                    imageTimeout: 20000,
                    windowWidth: 1100
                }).then(function (canvas) {
                    return canvas.toDataURL('image/png');
                });
            }

            $(document).on('click', '.btn-export-activity', function () {
                if (busy) {
                    return;
                }

                var $btn = $(this);
                var unitId = $btn.data('unit-id');
                var unitName = $btn.data('unit-name') || '';
                var url = activityUrlTemplate.replace('__UNIT__', encodeURIComponent(unitId))
                    + '?month=' + reportMonth + '&year=' + reportYear;

                busy = true;
                currentPng = null;
                currentFileName = 'laporan-aktivitas-' + slugify(unitName) + '-' + reportYear + '-' + pad2(reportMonth) + '.png';

                $btn.prop('disabled', true);
                $title.text(unitName + ' · ' + reportMonthName + ' ' + reportYear);
                $print.attr('href', url);
                $download.prop('disabled', true);
                $stage.empty();
                $status.removeClass('text-danger').addClass('text-muted').text('Menyiapkan laporan…');
                $modal.modal('show');

                fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                })
                    .then(function (response) {
                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }
                        return response.text();
                    })
                    .then(function (html) {
                        $stage.html(html);
                        $status.text('Mengunduh dokumentasi & merender gambar…');
                        return waitForImages($stage[0]);
                    })
                    .then(function () {
                        return new Promise(function (resolve) { setTimeout(resolve, 150); });
                    })
                    .then(renderPng)
                    .then(function (dataUrl) {
                        currentPng = dataUrl;
                        $download.prop('disabled', false);
                        $status.text('Gambar siap. Unduhan dimulai otomatis — klik "Download PNG" bila perlu ulang.');
                        triggerDownload(dataUrl, currentFileName);
                    })
                    .catch(function (error) {
                        console.error('Export activity gagal:', error);
                        $status.removeClass('text-muted').addClass('text-danger')
                            .text('Gagal membuat gambar (' + error.message + '). Coba "Buka versi cetak", lalu simpan halaman sebagai gambar/PDF.');
                    })
                    .then(function () {
                        busy = false;
                        $btn.prop('disabled', false);
                    });
            });

            $download.on('click', function () {
                if (currentPng) {
                    triggerDownload(currentPng, currentFileName);
                }
            });

            $modal.on('hidden.bs.modal', function () {
                $stage.empty();
                currentPng = null;
            });
        })();
    </script>

@endsection