@extends('layout.index_admin')
@section("title", isset($schedule->id) ? 'Edit Jadwal Latihan' : 'Tambah Jadwal Latihan')
@section('breadcrumb')
<ol class="breadcrumb float-sm-end">
    <li class="breadcrumb-item"><a href="{{ route('scheduled-notification.index') }}">Reminder Latihan</a></li>
    <li class="breadcrumb-item active">{{ isset($schedule->id) ? 'Edit' : 'Tambah' }}</li>
</ol>
@endsection
@section('content')
@php
    $editing = isset($schedule->id);
    $selectedDays = array_map('intval', (array) old('days_of_week', $schedule->days_of_week ?? []));
    $dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
    $startDate = old('start_date', isset($schedule->start_date) ? \Illuminate\Support\Carbon::parse($schedule->start_date)->format('Y-m-d') : now()->toDateString());
    $endDate = old('end_date', isset($schedule->end_date) && $schedule->end_date ? \Illuminate\Support\Carbon::parse($schedule->end_date)->format('Y-m-d') : '');
    $targetRows = old('targets', $targets ?? []);
    if ($targetRows === []) {
        $targetRows = [['chat_id' => '', 'label' => '']];
    }
    $reminderRows = old('reminders', $reminders ?? []);
    if ($reminderRows === []) {
        $reminderRows = [['value' => 1, 'unit' => 'day']];
    }
@endphp
<div class="row">
    <div class="col-md-12">
        <div class="card card-primary">
            <div class="card-header">
                <h2 class="card-title">
                    {{ $editing ? 'Edit Jadwal: '.$schedule->name.' ('.$schedule->code.')' : 'Jadwal Latihan Baru' }}
                </h2>
            </div>
            @if ($errors->any())
                <div class="alert alert-danger mx-3 mt-3">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <form method="POST"
                  action="{{ $editing ? route('scheduled-notification.update', $schedule->id) : route('scheduled-notification.store') }}">
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="sn-name">Nama Latihan <span class="text-danger">*</span></label>
                            <input type="text" id="sn-name" name="name" class="form-control" required maxlength="120"
                                   value="{{ old('name', $schedule->name ?? '') }}"
                                   placeholder="Contoh: TC SMI Jakarta Barat">
                            <small class="text-muted">Kode untuk perintah WhatsApp dibuat otomatis dan tidak berubah.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="sn-location">Tempat Latihan</label>
                            <input type="text" id="sn-location" name="location" class="form-control" maxlength="500"
                                   value="{{ old('location', $schedule->location ?? '') }}"
                                   placeholder="Masjid Al Firdaus, Pegadungan ( https://maps.app.goo.gl/... )">
                            <small class="text-muted">Muncul sebagai <code>{tempat}</code>. Link Maps boleh langsung ditempel.</small>
                        </div>
                    </div>

                    <h3 class="h5 mt-2">Jadwal Latihan</h3>
                    <div class="row">
                        <div class="col-md-2 mb-3">
                            <label for="sn-time">Jam Latihan <span class="text-danger">*</span></label>
                            <input type="time" id="sn-time" name="time" class="form-control" required
                                   value="{{ old('time', substr((string) ($schedule->time ?? '19:30'), 0, 5)) }}">
                        </div>
                        <div class="col-md-2 mb-3">
                            <label for="sn-end-time">Jam Selesai</label>
                            <input type="time" id="sn-end-time" name="end_time" class="form-control"
                                   value="{{ old('end_time', old('end_time', isset($schedule->end_time) && $schedule->end_time ? substr((string) $schedule->end_time, 0, 5) : '')) }}">
                            <small class="text-muted">Kosongkan bila tidak perlu.</small>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="sn-start-date">Mulai Tanggal <span class="text-danger">*</span></label>
                            <input type="date" id="sn-start-date" name="start_date" class="form-control" required value="{{ $startDate }}">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="sn-end-date">Sampai Tanggal</label>
                            <input type="date" id="sn-end-date" name="end_date" class="form-control" value="{{ $endDate }}">
                            <small class="text-muted">Kosongkan bila tanpa batas. Isi sama dengan tanggal mulai untuk latihan sekali jalan.</small>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label>Hari Latihan</label><br>
                        @foreach ($dayNames as $value => $label)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="days_of_week[]"
                                       id="day-{{ $value }}" value="{{ $value }}" @checked(in_array($value, $selectedDays, true))>
                                <label class="form-check-label" for="day-{{ $value }}">{{ $label }}</label>
                            </div>
                        @endforeach
                        <small class="text-muted d-block">Diabaikan bila tanggal mulai = tanggal selesai (sekali jalan).</small>
                    </div>

                    <h3 class="h5 mt-3">Pengingat</h3>
                    <p class="text-muted mb-2">
                        Waktu kirim dihitung dari <strong>jam latihan</strong> dikurangi jarak di bawah ini.
                        Contoh: latihan 19:30, H-1 hari → dikirim sehari sebelumnya pukul 19:30; H-6 jam → 13:30 hari H.
                    </p>
                    @error('reminders')
                        <div class="text-danger mb-2">{{ $message }}</div>
                    @enderror
                    <div id="reminder-rows">
                        @foreach ($reminderRows as $index => $row)
                            <div class="row reminder-row align-items-start">
                                <div class="col-md-3 mb-3">
                                    <div class="input-group">
                                        <span class="input-group-text">H-</span>
                                        <input type="number" name="reminders[{{ $index }}][value]" class="form-control" aria-label="Jarak pengingat sebelum latihan"
                                               min="1" max="60" value="{{ $row['value'] ?? 1 }}" required>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <select name="reminders[{{ $index }}][unit]" class="form-select" aria-label="Satuan jarak pengingat">
                                        @foreach (['minute' => 'menit', 'hour' => 'jam', 'day' => 'hari'] as $unit => $unitLabel)
                                            <option value="{{ $unit }}" @selected(($row['unit'] ?? 'day') === $unit)>{{ $unitLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-2 mb-3">
                                    <button type="button" class="btn btn-outline-danger btn-sm btn-remove-reminder" title="Hapus">&times;</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm mb-3" id="add-reminder">+ Tambah Pengingat</button>
                    <small class="text-muted d-block mb-3">Maksimal 5 pengingat per jadwal.</small>

                    <h3 class="h5 mt-3">Chat Tujuan <span class="text-danger">*</span></h3>
                    <p class="text-muted mb-2">Pesan yang sama dikirim ke semua chat di bawah ini.</p>
                    @error('targets')
                        <div class="text-danger mb-2">{{ $message }}</div>
                    @enderror
                    <div id="target-rows">
                        @foreach ($targetRows as $index => $row)
                            <div class="row target-row align-items-start">
                                <div class="col-md-5 mb-3">
                                    <input type="text" name="targets[{{ $index }}][chat_id]" class="form-control @error("targets.{$index}.chat_id") is-invalid @enderror"
                                           value="{{ $row['chat_id'] ?? '' }}" maxlength="100" placeholder="1203634...@g.us">
                                    @error("targets.{$index}.chat_id")
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="col-md-5 mb-3">
                                    <input type="text" name="targets[{{ $index }}][label]" class="form-control"
                                           value="{{ $row['label'] ?? '' }}" maxlength="120" placeholder="Label, mis. Grup TC Al Firdaus">
                                </div>
                                <div class="col-md-2 mb-3">
                                    <button type="button" class="btn btn-outline-danger btn-sm btn-remove-target" title="Hapus">&times;</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm mb-3" id="add-target">+ Tambah Chat</button>
                    <small class="text-muted d-block mb-3">
                        Akhiri dengan <code>@g.us</code> (grup), <code>@c.us</code> (pribadi), atau <code>@s.whatsapp.net</code>.
                    </small>

                    <hr>
                    <h3 class="h5">Pesan Pengingat <span class="text-danger">*</span></h3>
                    <p class="text-muted small mb-2">
                        Variabel: <code>{nama_jadwal}</code> <code>{tanggal}</code> <code>{tanggal_angka}</code>
                        <code>{hari}</code> <code>{jam}</code> <code>{jam_selesai}</code> <code>{tempat}</code>.
                        <code>{tanggal}</code> berisi hari + tanggal (mis. Kamis, 17 Desember 2026); pakai
                        <code>{tanggal_angka}</code> bila hanya tanggal.
                    </p>
                    <textarea name="message" id="sn-message" class="form-control" rows="16" required aria-label="Isi pesan pengingat"
                              maxlength="4000">{{ old('message', $schedule->message ?? '') }}</textarea>

                    <hr class="my-4">
                    <h3 class="h5">Pesan Pengumuman <small class="text-muted">(opsional)</small></h3>
                    <p class="text-muted small mb-2">
                        Dipakai saat tombol <strong>Batalkan</strong> (libur) dan <strong>Ubah jam/tempat</strong>.
                        Kosongkan untuk memakai template bawaan di config. Variabel yang sama tetap berlaku,
                        termasuk <code>{alasan}</code>.
                    </p>
                    <div class="form-group">
                        <label for="holiday_message">Pesan Libur</label>
                        <textarea name="holiday_message" id="holiday_message" class="form-control" rows="6" maxlength="4000"
                                  placeholder="{{ config('notifications.schedules.default_holiday_message') }}">{{ old('holiday_message', $schedule->holiday_message ?? '') }}</textarea>
                        <small class="text-muted">Contoh variabel: <code>{nama_jadwal}</code> <code>{hari}</code> <code>{tanggal}</code> <code>{jam}</code> <code>{tempat}</code> <code>{alasan}</code>.</small>
                    </div>
                    <div class="form-group">
                        <label for="change_message">Pesan Perubahan Jadwal</label>
                        <textarea name="change_message" id="change_message" class="form-control" rows="6" maxlength="4000"
                                  placeholder="{{ config('notifications.schedules.default_change_message') }}">{{ old('change_message', $schedule->change_message ?? '') }}</textarea>
                        <small class="text-muted">Dipakai saat jam/tempat satu tanggal diubah dan pemberitahuan dicentang.</small>
                    </div>

                    <button type="button" id="preview-btn" class="btn btn-outline-info btn-sm mt-3">
                        <i class="fas fa-eye"></i> Pratinjau Pesan &amp; Waktu Kirim
                    </button>
                    <div class="row mt-2" id="preview-box" style="display:none">
                        <div class="col-md-7">
                            <label>Pratinjau Pesan</label>
                            <pre id="preview-training" class="bg-light p-3 border rounded" style="white-space:pre-wrap"></pre>
                        </div>
                        <div class="col-md-5">
                            <label>Waktu Kirim Pengingat</label>
                            <ul class="list-group" id="preview-reminders"></ul>
                        </div>
                    </div>

                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1"
                               @checked(old('is_active', $schedule->is_active ?? true))>
                        <label class="form-check-label" for="is_active">Jadwal aktif</label>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> {{ $editing ? 'Perbarui' : 'Simpan' }}</button>
                    <a href="{{ route('scheduled-notification.index') }}" class="btn btn-secondary"><i class="fas fa-times"></i> Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    function reindex(container, rowClass, prefix) {
        Array.from(container.querySelectorAll(rowClass)).forEach(function (row, index) {
            row.querySelectorAll('input, select').forEach(function (input) {
                input.name = input.name.replace(new RegExp('^' + prefix + '\\[\\d+\\]'), prefix + '[' + index + ']');
            });
        });
    }

    const targetRows = document.getElementById('target-rows');
    document.getElementById('add-target').addEventListener('click', function () {
        const template = targetRows.querySelector('.target-row');
        const clone = template.cloneNode(true);
        clone.querySelectorAll('input').forEach(function (input) { input.value = ''; });
        clone.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        clone.querySelectorAll('.invalid-feedback').forEach(function (el) { el.remove(); });
        targetRows.appendChild(clone);
        reindex(targetRows, '.target-row', 'targets');
    });

    targetRows.addEventListener('click', function (event) {
        const button = event.target.closest('.btn-remove-target');
        if (!button) return;
        const rows = targetRows.querySelectorAll('.target-row');
        if (rows.length <= 1) {
            rows[0].querySelectorAll('input').forEach(function (input) { input.value = ''; });
            return;
        }
        button.closest('.target-row').remove();
        reindex(targetRows, '.target-row', 'targets');
    });

    const reminderRows = document.getElementById('reminder-rows');
    const addReminder = document.getElementById('add-reminder');

    addReminder.addEventListener('click', function () {
        if (reminderRows.querySelectorAll('.reminder-row').length >= 5) {
            alert('Maksimal 5 pengingat.');
            return;
        }
        const template = reminderRows.querySelector('.reminder-row');
        const clone = template.cloneNode(true);
        clone.querySelector('input').value = '1';
        reminderRows.appendChild(clone);
        reindex(reminderRows, '.reminder-row', 'reminders');
    });

    reminderRows.addEventListener('click', function (event) {
        const button = event.target.closest('.btn-remove-reminder');
        if (!button) return;
        const rows = reminderRows.querySelectorAll('.reminder-row');
        if (rows.length <= 1) {
            alert('Minimal satu pengingat.');
            return;
        }
        button.closest('.reminder-row').remove();
        reindex(reminderRows, '.reminder-row', 'reminders');
    });

    function offsets() {
        const units = { minute: 1, hour: 60, day: 1440 };
        const result = [];
        reminderRows.querySelectorAll('.reminder-row').forEach(function (row) {
            const value = parseInt(row.querySelector('input').value, 10) || 0;
            const unit = row.querySelector('select').value;
            const minutes = value * (units[unit] || 1440);
            if (minutes > 0) result.push(minutes);
        });
        return result;
    }

    document.getElementById('preview-btn').addEventListener('click', function () {
        const body = new URLSearchParams({
            message: document.getElementById('sn-message').value,
            name: document.querySelector('input[name="name"]').value,
            location: document.querySelector('input[name="location"]').value,
            time: document.querySelector('input[name="time"]').value,
            end_time: document.querySelector('input[name="end_time"]').value,
            start_date: document.querySelector('input[name="start_date"]').value,
            end_date: document.querySelector('input[name="end_date"]').value,
        });

        document.querySelectorAll('input[name^="days_of_week"]:checked')
            .forEach(function (input) { body.append('days_of_week[]', input.value); });
        offsets().forEach(function (value) { body.append('reminders[]', value); });

        fetch('{{ route('scheduled-notification.preview') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
            },
            body: body.toString(),
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            document.getElementById('preview-training').textContent = data.training;

            const list = document.getElementById('preview-reminders');
            list.innerHTML = '';
            (data.reminders || []).forEach(function (row) {
                const item = document.createElement('li');
                item.className = 'list-group-item d-flex justify-content-between align-items-center';
                item.innerHTML = '<span>' + row.label + '</span><small class="text-muted">'
                    + row.deliver_at + '<br>latihan: ' + row.activity_at + '</small>';
                list.appendChild(item);
            });

            document.getElementById('preview-box').style.display = '';
        })
        .catch(function () { alert('Gagal memuat pratinjau.'); });
    });
});
</script>
@endsection
