@extends('layout.index_admin')
@section('title', 'Absensi Pelatih')
@section('breadcrumb')
    <ol class="breadcrumb float-sm-right">
        {{-- <li class="breadcrumb-item"><a href="#">User Management</a></li> --}}
        <li class="breadcrumb-item active">Manajemen Absensi</li>
        <li class="breadcrumb-item active">Absensi Pelatih</li>
    </ol>
@endsection
@section('content')

    <!-- Filter Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card card-sm">
                <div class="card-body">
                    <form id="filterForm" method="GET" action="{{ route('attendance.coach.index') }}">
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="start_date" class="form-label">Tanggal Latihan</label>
                                        <input type="date" class="form-control" id="start_date" name="start_date" 
                                            value="{{ request('start_date') }}" placeholder="Pilih tanggal mulai">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="end_date" class="form-label">&nbsp</label>
                                        <input type="date" class="form-control" id="end_date" name="end_date" 
                                            value="{{ request('end_date') }}" placeholder="Pilih tanggal akhir">
                                    </div>
                                </div>

                            </div>
                            
                            <!-- Status Latihan -->
                            <div class="col-md-4 mb-3">
                                <label for="attendance_status_filter" class="form-label">Status Latihan</label>
                                <select class="form-control" id="attendance_status_filter" name="attendance_status">
                                    <option value="">Semua Status</option>
                                    @foreach (App\Models\Attendance::$attendanceStatusMap as $key => $value)
                                        <option value="{{ $key }}" {{ request('attendance_status') == $key ? 'selected' : '' }}>
                                            {{ $value }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Nama Unit -->
                            <div class="col-md-4 mb-3">
                                <label for="unit_id_filter" class="form-label">Nama Unit</label>
                                <select class="form-control" id="unit_id_filter" name="unit_id">
                                    <option value="">Semua Unit</option>
                                    @foreach (App\Models\Unit::all() as $unit)
                                        <option value="{{ $unit->id }}" {{ request('unit_id') == $unit->id ? 'selected' : '' }}>
                                            {{ $unit->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Filter Buttons -->
                            <div class="col-md-8 mb-3 d-flex align-items-end">
                                <button type="submit" name="filter" value="filter" class="btn btn-sm btn-primary mr-2">
                                    <i class="fas fa-search"></i> Cari
                                </button>
                                <button type="submit" name="export" value="json" class="btn btn-sm btn-success mr-2">
                                    <i class="fas fa-file-export"></i> Export JSON
                                </button>
                                <a href="{{ route('attendance.coach.index') }}" class="btn btn-sm btn-secondary">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        @can('attendance-coach_create')
            <div class=" col-12 d-flex justify-content-end mb-3">
                <a class="btn btn-primary btn-sm mr-2" href="{{ route('attendance.coach.sync') }}"> <i
                        class="fas fa-plus"></i> Sync Data</a>
                @can('attendance-coach_delete')
                <button class="btn btn-outline-danger btn-sm mr-2" data-toggle="modal" data-target="#deleteRangeModal">
                    <i class="fas fa-calendar-times"></i> Hapus Libur (Rentang)</button>
                @endcan
                <button class="btn btn-success btn-sm" data-toggle="modal" data-target="#addAttendanceModal"> <i
                        class="fas fa-plus"></i> Tambah Absensi</button>
            </div>
        @endcan
        <div class="col-md-12 table-responsive">
            <table class="table table-striped" id="attendancesTable">
                <thead>
                    <tr>
                        <th class="text-center">#</th>
                        <th class="text-center">Nama Unit</th>
                        <th class="text-center">Tanggal Latihan</th>
                        <th class="text-center">Status Latihan</th>
                        <th class="text-center">Jumlah Anggota Baru</th>
                        <th class="text-center">Jumlah Anggota Lama</th>
                        <th class="text-center">Pembuat Laporan</th>
                        <th class="text-center">Total Pelatih</th>
                        <th class="text-center">Gambar Latihan</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @php($i = 1)
                    @foreach ($attendances as $item)
                        <tr>
                            <td class="text-center">{{ $i++ }}</td>
                            <td class="text-left">{{ $item->unit->name }}</td>
                            <td class="text-center">{{ date('Y-m-d', strtotime($item->attendance_date)) }}</td>
                            <td class="text-center">
                                <span style="font-size:100%"
                                    class="badge {{ App\Models\Attendance::mapAttendanceStatusToClass($item->attendance_status) }}">
                                    {{ App\Models\Attendance::mapAttendanceStatus($item->attendance_status) }}
                                </span>
                                @if($item->attendance_status != 'training' && $item->reason)
                                        <br><small>({{ $item->reason }})</small>
                                @endif
                            </td>
                            <td class="text-center">{{ $item->new_member_cnt }}</td>
                            <td class="text-center">{{ $item->old_member_cnt }}</td>
                            <td class="text-center">{{ $item->reportMaker->name??'' }}</td>
                            <td class="text-center">{{ $item->attendanceDetails->count() }}</td>
                            <td class="text-center">
                                @if ($item->attendance_image)
                                    @php($images = explode(',', $item->attendance_image))
                                    @foreach ($images as $image)
                                        <a href="{{ $image }}" target="_blank">View Image</a><br>
                                    @endforeach
                                @else
                                    No Image
                                @endif
                            <td class="text-center">
                                @include('partials.button_action', [
                                    'permision' => 'attendance-coach',
                                    'params' => $item->id,
                                    'target' => 'attendance.coach',
                                    'src' => 'attendance.coach',
                                ])
                                @can('attendance-coach_notify')
                                <a href="{{route('attendance.coach.resend.notif', $item->id)}}"><i class="fab fa-telegram"></i></a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <!-- Modal -->
    <div class="modal fade" id="addAttendanceModal" tabindex="-1" role="dialog" aria-labelledby="addAttendanceModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <form action="{{ route('attendance.coach.store') }}" method="POST" id="attendanceForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="addAttendanceModalLabel">Tambah Absensi</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="d-block">Mode Input</label>
                            <div class="btn-group btn-group-toggle" data-toggle="buttons">
                                <label class="btn btn-sm btn-outline-primary active">
                                    <input type="radio" name="attendance_mode" value="single" id="mode_single" autocomplete="off" checked>
                                    <i class="fas fa-calendar-day"></i> Satu tanggal
                                </label>
                                <label class="btn btn-sm btn-outline-primary">
                                    <input type="radio" name="attendance_mode" value="range" id="mode_range" autocomplete="off">
                                    <i class="fas fa-calendar-alt"></i> Rentang tanggal
                                </label>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="required" for="unit_id">Nama Unit</label>
                            <select class="form-control" name="unit_id" id="unit_id" required>
                                <option value="">Pilih Nama Unit</option>
                                @foreach (App\Models\Unit::all() as $unit)
                                    <option value="{{ $unit->id }}"
                                        data-training-day="{{ $unit->training_day }}"
                                        data-training-label="{{ $unit->trainingDayLabel() }}">{{ $unit->name }}</option>
                                @endforeach
                            </select>
                            @if ($errors->has('unit_id'))
                                <span class="text-danger">{{ $errors->first('unit_id') }}</span>
                            @endif
                            {{-- <span class="help-block">{{ trans('cruds.role.fields.title_helper') }}</span> --}}
                        </div>

                        <div class="form-group" id="singleDateGroup">
                            <label class="required" for="attendance_date">Tanggal Latihan</label>
                            <input class="form-control" type="date" name="attendance_date" id="attendance_date" required>
                            @if ($errors->has('attendance_date'))
                                <span class="text-danger">{{ $errors->first('attendance_date') }}</span>
                            @endif
                        </div>

                        <div id="rangeGroup" style="display: none;">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="required" for="range_start_date">Tanggal Mulai</label>
                                        <input class="form-control" type="date" name="start_date" id="range_start_date" disabled>
                                        @if ($errors->has('start_date'))
                                            <span class="text-danger">{{ $errors->first('start_date') }}</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="required" for="range_end_date">Tanggal Akhir</label>
                                        <input class="form-control" type="date" name="end_date" id="range_end_date" disabled>
                                        @if ($errors->has('end_date'))
                                            <span class="text-danger">{{ $errors->first('end_date') }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <input type="hidden" name="only_training_days" value="0" id="only_training_days_off" disabled>
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" name="only_training_days"
                                        id="only_training_days" value="1" checked disabled>
                                    <label class="custom-control-label" for="only_training_days">
                                        Hanya hari jadwal latihan
                                        <span id="trainingDayLabel" class="text-muted"></span>
                                    </label>
                                </div>
                            </div>

                            <div class="alert alert-light border" id="rangePreview" style="display: none;"></div>
                        </div>

                        <div class="form-group">
                            <label class="required" for="attendance_status">Status Latihan</label>
                            <select class="form-control" name="attendance_status" id="attendance_status" required>
                                <option value="">Pilih Status Latihan</option>
                                @foreach (App\Models\Attendance::$attendanceStatusMap as $key => $value)
                                    <option value="{{ $key }}" data-holiday="{{ $key === 'training' ? '0' : '1' }}">{{ $value }}</option>
                                @endforeach
                            </select>
                            @if ($errors->has('attendance_status'))
                                <span class="text-danger">{{ $errors->first('attendance_status') }}</span>
                            @endif
                            {{-- <span class="help-block">{{ trans('cruds.role.fields.title_helper') }}</span> --}}
                        </div>

                        <div class="alert alert-warning" id="rangeTrainingWarning" style="display: none;">
                            <i class="fas fa-exclamation-triangle"></i>
                            Mode rentang hanya untuk status libur. Status <strong>Latihan</strong> harus diinput
                            satu tanggal karena kehadiran pelatih memengaruhi nominal kontribusi.
                        </div>

                        <div class="form-group" id="reasonFormGroup" style="display: none;">
                            <label for="reason">Alasan</label>
                            <input class="form-control" type="text" name="reason" id="reason" placeholder="Masukkan alasan">
                            @if ($errors->has('reason'))
                                <span class="text-danger">{{ $errors->first('reason') }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary" id="attendanceSubmitBtn">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @can('attendance-coach_delete')
    <!-- Modal hapus libur per rentang -->
    <div class="modal fade" id="deleteRangeModal" tabindex="-1" role="dialog" aria-labelledby="deleteRangeModalLabel"
        aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form action="{{ route('attendance.coach.range.delete') }}" method="POST" id="deleteRangeForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="deleteRangeModalLabel">Hapus Libur (Rentang)</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted">
                            Menghapus <strong>hanya baris libur</strong> pada rentang ini. Baris latihan
                            tidak pernah dihapus lewat form ini.
                        </p>
                        <div class="form-group">
                            <label class="required" for="delete_unit_id">Nama Unit</label>
                            <select class="form-control" name="unit_id" id="delete_unit_id" required>
                                <option value="">Pilih Nama Unit</option>
                                @foreach (App\Models\Unit::all() as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="required" for="delete_start_date">Tanggal Mulai</label>
                                    <input class="form-control" type="date" name="start_date" id="delete_start_date" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="required" for="delete_end_date">Tanggal Akhir</label>
                                    <input class="form-control" type="date" name="end_date" id="delete_end_date" required>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-danger">Hapus Libur</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endcan
@endsection
@section('script')
    <script>
        $('#attendancesTable').DataTable({
            pageLength: 25
        });

        // ── Tambah Absensi: mode satu tanggal / rentang ─────────────────────────
        var DOW = {
            sunday: 0, minggu: 0, ahad: 0,
            monday: 1, senin: 1,
            tuesday: 2, selasa: 2,
            wednesday: 3, rabu: 3,
            thursday: 4, kamis: 4,
            friday: 5, jumat: 5, "jum'at": 5,
            saturday: 6, sabtu: 6
        };
        var RANGE_MAX_DAYS = 62;

        function isRangeMode() {
            return $('#mode_range').is(':checked');
        }

        function selectedUnitOption() {
            return $('#unit_id').find('option:selected');
        }

        function parseTrainingDays(value) {
            if (!value) {
                return [];
            }

            var seen = [];

            value.split(',').forEach(function (raw) {
                var dow = DOW[raw.trim().toLowerCase()];

                if (dow !== undefined && seen.indexOf(dow) === -1) {
                    seen.push(dow);
                }
            });

            return seen;
        }

        // Tanggal diurai sebagai UTC supaya iterasi tidak bergeser satu hari di zona +07:00.
        function parseIsoDate(value) {
            if (!value) {
                return null;
            }

            var parts = value.split('-');

            if (parts.length !== 3) {
                return null;
            }

            return new Date(Date.UTC(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10)));
        }

        function formatIsoDate(date) {
            return date.toLocaleDateString('id-ID', {
                day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'
            });
        }

        function generatedRangeDates() {
            var start = parseIsoDate($('#range_start_date').val());
            var end = parseIsoDate($('#range_end_date').val());

            if (!start || !end || end < start) {
                return null;
            }

            var onlyTrainingDays = $('#only_training_days').is(':checked');
            var dows = onlyTrainingDays ? parseTrainingDays(selectedUnitOption().attr('data-training-day')) : [];
            var dates = [];

            for (var cursor = new Date(start.getTime()); cursor <= end; cursor.setUTCDate(cursor.getUTCDate() + 1)) {
                if (dows.length > 0 && dows.indexOf(cursor.getUTCDay()) === -1) {
                    continue;
                }

                dates.push(new Date(cursor.getTime()));
            }

            return dates;
        }

        function updateRangePreview() {
            var $preview = $('#rangePreview');

            if (!isRangeMode()) {
                $preview.hide().empty();

                return;
            }

            var label = selectedUnitOption().attr('data-training-label') || '';
            $('#trainingDayLabel').text(label ? '(' + label + ')' : '(jadwal unit belum diisi)');

            var dates = generatedRangeDates();

            if (dates === null) {
                $preview.show().html('<span class="text-muted">Isi tanggal mulai dan tanggal akhir untuk melihat pratinjau.</span>');

                return;
            }

            if (dates.length === 0) {
                $preview.show().html('<span class="text-danger">Tidak ada tanggal jadwal latihan unit ini pada rentang tersebut.</span>');

                return;
            }

            var shown = dates.slice(0, 10).map(formatIsoDate).join(', ');
            var suffix = dates.length > 10 ? ', dan ' + (dates.length - 10) + ' tanggal lain' : '';

            $preview.show().html(
                '<i class="fas fa-info-circle"></i> Akan dibuat <strong>' + dates.length + ' tanggal</strong> libur: '
                + shown + suffix + '. Tanggal yang sudah punya absensi akan dilewati.'
            );
        }

        function updateSubmitState() {
            var isTraining = $('#attendance_status').find('option:selected').attr('data-holiday') === '0';
            var blocked = isRangeMode() && isTraining;

            $('#rangeTrainingWarning').toggle(blocked);
            $('#attendanceSubmitBtn').prop('disabled', blocked);

            if (isRangeMode()) {
                var dates = generatedRangeDates();
                var tooLong = dates === null && $('#range_start_date').val() && $('#range_end_date').val();

                if (tooLong) {
                    $('#rangePreview').show().html('<span class="text-danger">Rentang tidak valid atau melebihi '
                        + RANGE_MAX_DAYS + ' hari.</span>');
                    $('#attendanceSubmitBtn').prop('disabled', true);
                } else if (dates !== null && dates.length === 0) {
                    $('#attendanceSubmitBtn').prop('disabled', true);
                }
            }
        }

        function applyMode() {
            var range = isRangeMode();

            // Sinkronkan tampilan tombol toggle: class `active` hanya digeser oleh
            // plugin bootstrap saat label diklik, jadi cara lain (reset modal,
            // trigger programatik) bisa meninggalkan highlight di tombol salah.
            $('#mode_single').closest('label').toggleClass('active', !range);
            $('#mode_range').closest('label').toggleClass('active', range);

            $('#singleDateGroup').toggle(!range);
            $('#rangeGroup').toggle(range);
            $('#attendance_date').prop('disabled', range).prop('required', !range);
            $('#range_start_date, #range_end_date, #only_training_days, #only_training_days_off').prop('disabled', !range);
            $('#range_start_date, #range_end_date').prop('required', range);

            $('#attendanceForm').attr('action', range
                ? '{{ route('attendance.coach.range.store') }}'
                : '{{ route('attendance.coach.store') }}');

            updateRangePreview();
            updateSubmitState();
        }

        $('#mode_single, #mode_range').on('change', applyMode);

        // Show/hide reason field based on attendance_status
        $('#attendance_status').change(function() {
            var selectedValue = $(this).val();
            if (selectedValue && selectedValue != 'training') {
                $('#reasonFormGroup').show();
            } else {
                $('#reasonFormGroup').hide();
                $('#reason').val(''); // Clear the reason field when hiding
            }

            updateSubmitState();
        });

        $('#unit_id, #range_start_date, #range_end_date, #only_training_days').on('change', function () {
            updateRangePreview();
            updateSubmitState();
        });

        $('#addAttendanceModal').on('shown.bs.modal', function () {
            applyMode();
        });

        // Form di-reset oleh browser saat modal ditutup; kembalikan ke mode satu tanggal.
        $('#addAttendanceModal').on('hidden.bs.modal', function () {
            $('#mode_single').prop('checked', true).trigger('change');
        });

        function editData(e) {
            console.log($(e).data('target'))
            $.get($(e).data('target'), function(data) {
                id = $(e).data('id')
                $('input[name="name"]', $('#editPermissionModal')).val(data.name)
                action = $('#editPermissionForm').attr('action')
                $('#editPermissionForm').attr('action', action.substring(0, (action.length - 1)) + id)
                $('#editPermissionModal').modal('show')
            })
        }

    </script>
@endsection