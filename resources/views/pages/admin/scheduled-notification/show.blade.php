@extends('layout.index_admin')
@section("title", "Jadwal: ".$schedule->name)
@section('breadcrumb')
<ol class="breadcrumb float-sm-end">
    <li class="breadcrumb-item"><a href="{{ route('scheduled-notification.index') }}">Reminder Latihan</a></li>
    <li class="breadcrumb-item active">{{ $schedule->name }}</li>
</ol>
@endsection
@section('content')
@php
    $RC = \App\Services\Notification\Reminder\ReminderCalculator::class;
@endphp
<div class="row">
    <div class="col-md-5">
        <div class="card card-primary">
            <div class="card-header">
                <h2 class="card-title">{{ $schedule->name }}</h2>
                <div class="card-tools">
                    <span class="badge bg-{{ $schedule->is_active ? 'success' : 'secondary' }}">
                        {{ $schedule->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Kode</dt><dd class="col-sm-8"><code>{{ $schedule->code }}</code></dd>
                    <dt class="col-sm-4">Jadwal</dt><dd class="col-sm-8">{{ $schedule->scheduleSummary() }}</dd>
                    <dt class="col-sm-4">Pengingat</dt><dd class="col-sm-8">{{ $schedule->remindersLabel() }}</dd>
                    <dt class="col-sm-4">Tempat</dt><dd class="col-sm-8">{{ $schedule->location ?: '-' }}</dd>
                    <dt class="col-sm-4">Mulai</dt><dd class="col-sm-8">{{ $schedule->start_date?->format('d/m/Y') ?? '-' }}</dd>
                    <dt class="col-sm-4">Selesai</dt><dd class="col-sm-8">{{ $schedule->end_date?->format('d/m/Y') ?? 'Tanpa batas' }}</dd>
                    <dt class="col-sm-4">Chat Tujuan ({{ count($schedule->targetList()) }})</dt>
                    <dd class="col-sm-8">
                        <ul class="list-unstyled mb-0">
                            @foreach ($schedule->targetList() as $target)
                                <li>
                                    {{ $target['label'] !== '' ? $target['label'] : '-' }}
                                    @if ($target['label'] !== '')
                                        <small class="text-muted">{{ $target['chat_id'] }}</small>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </dd>
                </dl>
            </div>
            <div class="card-footer">
                <a href="{{ route('scheduled-notification.edit', $schedule->id) }}" class="btn btn-warning btn-sm">
                    <i class="fas fa-edit"></i> Edit
                </a>
                <a href="{{ route('scheduled-notification.index') }}" class="btn btn-secondary btn-sm">
                    <i class="fas fa-arrow-left"></i> Kembali
                </a>
                <form action="{{ route('scheduled-notification.toggle', $schedule->id) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-{{ $schedule->is_active ? 'secondary' : 'success' }} btn-sm">
                        <i class="fas fa-{{ $schedule->is_active ? 'pause' : 'play' }}"></i>
                        {{ $schedule->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                    </button>
                </form>
                <form action="{{ route('scheduled-notification.test', $schedule->id) }}" method="POST" class="d-inline"
                      onsubmit="return confirm('Kirim pesan percobaan ke {{ count($schedule->chatIds()) }} chat tujuan?');">
                    @csrf
                    <button type="submit" class="btn btn-info btn-sm"><i class="fas fa-paper-plane"></i> Kirim Tes</button>
                </form>
                <form action="{{ route('scheduled-notification.extra', $schedule->id) }}" method="POST" class="d-inline" id="extraForm">
                    @csrf
                    <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#extraModal">
                        <i class="fas fa-calendar-plus"></i> Tanggal Khusus
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Pratinjau Pesan</h2></div>
            <div class="card-body">
                <pre class="bg-light p-2 border rounded mb-0" style="white-space:pre-wrap">{{ $previewTraining }}</pre>
            </div>
        </div>
    </div>

    <div class="col-md-7">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Tanggal Latihan Mendatang</h2></div>
            <div class="card-body">
                @if ($upcoming->isEmpty())
                    <div class="alert alert-info mb-0"><i class="fas fa-info-circle"></i> Belum ada tanggal latihan mendatang.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Tanggal Latihan</th>
                                    <th>Pengingat</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($upcoming as $row)
                                    @php
                                        $dateKey = $row['date']->format('Y-m-d');
                                        $exception = $row['exception'];
                                        $changed = $exception && ($exception->training_time || $exception->location);
                                    @endphp
                                    <tr>
                                        <td>
                                            <div>
                                                <strong>{{ $RC::dayName($row['date']) }}, {{ $RC::dateLabel($row['date']) }}</strong>
                                                <span class="badge bg-primary ms-1">{{ $row['time'] }}@if (! empty($row['end_time'])) – {{ $row['end_time'] }}@endif</span>
                                                @if ($row['is_extra'])
                                                    <span class="badge bg-info">Tanggal khusus</span>
                                                @endif
                                                @if ($changed)
                                                    <span class="badge bg-warning">Diubah</span>
                                                @endif
                                            </div>
                                            @if ($changed && $exception->note)
                                                <small class="text-muted">Catatan: {{ $exception->note }}</small>
                                            @endif
                                            @if ($changed && $exception->location)
                                                <small class="text-muted d-block">Tempat: {{ $exception->location }}</small>
                                            @endif
                                        </td>
                                        <td>
                                            @forelse ($row['items'] as $item)
                                                <div class="small mb-1">
                                                    <span class="badge bg-light text-dark border">{{ $item['reminder']->label() }}</span>
                                                    {{ $item['deliver_at']->format('d/m H:i') }}
                                                    @if ($item['run'])
                                                        <span class="badge bg-{{ $item['run']->statusBadge() }}">{{ $item['run']->statusLabel() }}</span>
                                                        @if ($item['run']->status === \App\Models\ScheduledNotificationRun::STATUS_FAILED && $item['run']->last_error)
                                                            <div class="text-danger small">{{ \Illuminate\Support\Str::limit($item['run']->last_error, 70) }}</div>
                                                        @endif
                                                    @elseif ($item['passed'])
                                                        <span class="badge bg-dark">Terlewat</span>
                                                        <form action="{{ route('scheduled-notification.send-now', [$schedule->id, $dateKey, $item['reminder']->id]) }}"
                                                              method="POST" class="d-inline"
                                                              onsubmit="return confirm('Kirim pengingat {{ $item['reminder']->label() }} sekarang?');">
                                                            @csrf
                                                            <button type="submit" class="btn btn-outline-primary btn-sm py-0" title="Kirim sekarang">
                                                                <i class="fas fa-paper-plane"></i> Kirim sekarang
                                                            </button>
                                                        </form>
                                                    @else
                                                        <span class="badge bg-secondary">Belum dijadwalkan</span>
                                                    @endif
                                                </div>
                                            @empty
                                                <span class="text-muted">Belum ada pengingat.</span>
                                            @endforelse
                                        </td>
                                        <td class="text-center">
                                            <div class="btn-group flex-wrap">
                                                <button type="button" class="btn btn-outline-primary btn-sm js-change"
                                                        data-date="{{ $dateKey }}"
                                                        data-time="{{ $row['time'] }}"
                                                        data-end-time="{{ $row['end_time'] ?? '' }}"
                                                        data-location="{{ $exception->location ?? $schedule->location }}"
                                                        data-note="{{ $exception?->note ?? '' }}"
                                                        title="Ubah jam/tempat">
                                                    <i class="fas fa-clock"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-danger btn-sm js-cancel"
                                                        data-date="{{ $dateKey }}"
                                                        data-label="{{ $RC::dayName($row['date']) }}, {{ $RC::dateLabel($row['date']) }}"
                                                        title="Batalkan (libur)">
                                                    <i class="fas fa-ban"></i>
                                                </button>
                                                @if ($exception)
                                                    <form action="{{ route('scheduled-notification.reset-date', [$schedule->id, $dateKey]) }}" method="POST"
                                                          onsubmit="return confirm('Hapus perubahan pada tanggal ini?');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm" title="Hapus perubahan">
                                                            <i class="fas fa-undo"></i>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <small class="text-muted">Menampilkan 20 tanggal terdekat dalam horizon 60 hari.</small>
                @endif
            </div>
        </div>

        @if ($cancelled->isNotEmpty())
            <div class="card">
                <div class="card-header"><h2 class="card-title">Tanggal Dibatalkan</h2></div>
                <div class="card-body">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Tanggal</th><th>Alasan</th><th class="text-center">Aksi</th></tr></thead>
                        <tbody>
                            @foreach ($cancelled as $exception)
                                <tr>
                                    <td>{{ $RC::dayName($exception->activity_date) }}, {{ $RC::dateLabel($exception->activity_date) }}</td>
                                    <td>
                                        {{ $exception->note }}
                                        @if ($exception->announced_at)
                                            <span class="badge bg-success">Pengumuman terkirim</span>
                                        @else
                                            <span class="badge bg-danger">Pengumuman gagal</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <form action="{{ route('scheduled-notification.announce-date', [$schedule->id, $exception->activity_date->format('Y-m-d')]) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-warning btn-sm" title="Kirim ulang pengumuman">
                                                <i class="fas fa-bullhorn"></i>
                                            </button>
                                        </form>
                                        <form action="{{ route('scheduled-notification.reset-date', [$schedule->id, $exception->activity_date->format('Y-m-d')]) }}" method="POST" class="d-inline"
                                              onsubmit="return confirm('Batalkan pembatalan tanggal ini?');">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-secondary btn-sm" title="Pulihkan tanggal">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h2 class="card-title">Riwayat Kiriman</h2></div>
            <div class="card-body">
                @if ($history->isEmpty())
                    <div class="alert alert-secondary mb-0"><i class="fas fa-info-circle"></i> Belum ada riwayat.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Tanggal</th><th>Pengingat</th><th>Dikirim</th><th class="text-center">Status</th></tr></thead>
                            <tbody>
                                @foreach ($history as $run)
                                    <tr>
                                        <td>{{ $RC::dateLabel($run->activityAt()) }}</td>
                                        <td><span class="badge bg-light text-dark border">{{ $run->reminderLabel() }}</span></td>
                                        <td>{{ $run->sent_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                        <td class="text-center">
                                            <span class="badge bg-{{ $run->statusBadge() }}">{{ $run->statusLabel() }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="changeModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form method="POST" id="changeForm">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Ubah Jam / Tempat</h5>
                    <button type="button" data-bs-dismiss="modal" class="btn-close" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Tanggal: <strong id="changeDateLabel">-</strong></p>
                    <div class="mb-3">
                        <label>Jam Mulai <span class="text-danger">*</span></label>
                        <input type="time" name="time" id="changeTime" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Jam Selesai</label>
                        <input type="time" name="end_time" id="changeEndTime" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label>Tempat</label>
                        <input type="text" name="location" id="changeLocation" class="form-control" maxlength="500">
                    </div>
                    <div class="mb-3">
                        <label>Alasan Perubahan <span class="text-danger">*</span></label>
                        <input type="text" name="note" id="changeNote" class="form-control" maxlength="255" required
                               placeholder="Contoh: hujan, pindah ke GOR">
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="announce" id="changeAnnounce" value="1" checked>
                        <label class="form-check-label" for="changeAnnounce">Kirim pemberitahuan perubahan ke grup sekarang</label>
                    </div>
                    <small class="text-muted d-block mt-2">Pengingat yang belum terkirim otomatis memakai jam/tempat baru.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="cancelModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form method="POST" id="cancelForm">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Batalkan Latihan (Libur)</h5>
                    <button type="button" data-bs-dismiss="modal" class="btn-close" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Tanggal: <strong id="cancelDateLabel">-</strong></p>
                    <div class="mb-3">
                        <label>Alasan <span class="text-danger">*</span></label>
                        <input type="text" name="reason" id="cancelReason" class="form-control" required minlength="3" maxlength="255"
                               placeholder="Contoh: hujan deras">
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="announce" id="cancelAnnounce" value="1" checked>
                        <label class="form-check-label" for="cancelAnnounce">Kirim pengumuman libur ke grup sekarang</label>
                    </div>
                    <small class="text-muted d-block mt-2">Semua pengingat pada tanggal ini tidak akan dikirim.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-danger">Batalkan Tanggal</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="extraModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ route('scheduled-notification.extra', $schedule->id) }}">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Tanggal Latihan Khusus</h5>
                    <button type="button" data-bs-dismiss="modal" class="btn-close" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Tanggal <span class="text-danger">*</span></label>
                        <input type="date" name="date" class="form-control" required min="{{ now()->toDateString() }}">
                    </div>
                    <div class="mb-3">
                        <label>Jam Mulai <span class="text-danger">*</span></label>
                        <input type="time" name="time" class="form-control" required value="{{ $schedule->timeLabel() }}">
                    </div>
                    <div class="form-group">
                        <label>Jam Selesai</label>
                        <input type="time" name="end_time" class="form-control" value="{{ $schedule->endTimeLabel() }}">
                    </div>
                    <div class="mb-3">
                        <label>Tempat</label>
                        <input type="text" name="location" class="form-control" maxlength="500" value="{{ $schedule->location }}">
                    </div>
                    <div class="mb-3 mb-0">
                        <label>Catatan</label>
                        <input type="text" name="note" class="form-control" maxlength="255" placeholder="Contoh: pindah dari Rabu karena hujan">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-success">Tambahkan</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
@section('style')
<style>
    .modal-backdrop { z-index: 1040; }
    #changeModal, #cancelModal, #extraModal { z-index: 1050; }
</style>
@endsection
@section('script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const base = "{{ url('scheduled-notification/'.$schedule->id.'/date') }}";
    const scheduleId = "{{ $schedule->id }}";

    document.querySelectorAll('.js-change').forEach(function (button) {
        button.addEventListener('click', function () {
            const date = button.dataset.date;
            document.getElementById('changeForm').action = base + '/' + date + '/change';
            document.getElementById('changeDateLabel').textContent = date;
            document.getElementById('changeTime').value = button.dataset.time;
            document.getElementById('changeEndTime').value = button.dataset.endTime || '';
            document.getElementById('changeLocation').value = button.dataset.location || '';
            document.getElementById('changeNote').value = button.dataset.note || '';
            window.jQuery('#changeModal').modal('show');
        });
    });

    document.querySelectorAll('.js-cancel').forEach(function (button) {
        button.addEventListener('click', function () {
            const date = button.dataset.date;
            document.getElementById('cancelForm').action = base + '/' + date + '/cancel';
            document.getElementById('cancelDateLabel').textContent = button.dataset.label;
            document.getElementById('cancelReason').value = '';
            window.jQuery('#cancelModal').modal('show');
        });
    });
});
</script>
@endsection
