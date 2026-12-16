@extends('layout.index_admin')
@section("title","Reminder Latihan")
@section('breadcrumb')
<ol class="breadcrumb float-sm-end">
    <li class="breadcrumb-item active">Reminder Latihan</li>
</ol>
@endsection
@section('content')
<div class="row">
    <div class="col-12 d-flex justify-content-between align-items-center my-3">
        <form method="GET" action="{{ route('scheduled-notification.index') }}" class="d-flex align-items-center flex-wrap gap-2">
            <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm me-2"
                   placeholder="Cari nama / kode / tempat / chat" aria-label="Cari jadwal">
            <select name="status" class="form-select form-select-sm me-2" aria-label="Saring status">
                <option value="">Semua status</option>
                <option value="active" @selected($status === 'active')>Aktif</option>
                <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
            </select>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Cari</button>
        </form>
        <a href="{{ route('scheduled-notification.create') }}" class="btn btn-success btn-sm">
            <i class="fas fa-plus"></i> Tambah Jadwal
        </a>
    </div>
    <div class="col-md-12">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Jadwal Latihan &amp; Pengingat</h2>
            </div>
            <div class="card-body">
                @if($schedules->isEmpty())
                    <div class="alert alert-info mb-0">
                        <i class="fas fa-info-circle"></i> Belum ada jadwal latihan.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-striped table-hover sip-table-stack">
                            <thead>
                                <tr>
                                    <th class="text-center">#</th>
                                    <th>Nama</th>
                                    <th class="text-center">Kode</th>
                                    <th>Jadwal</th>
                                    <th>Pengingat</th>
                                    <th>Chat Tujuan</th>
                                    <th>Latihan Berikutnya</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $i = ($schedules->currentPage() - 1) * $schedules->perPage() + 1; @endphp
                                @foreach ($schedules as $schedule)
                                <tr>
                                    <td data-label="#" class="text-center">{{ $i++ }}</td>
                                    <td data-label="Nama">
                                        <div>{{ $schedule->name }}</div>
                                        @if ($schedule->location)
                                            <small class="text-muted">{{ \Illuminate\Support\Str::limit($schedule->location, 60) }}</small>
                                        @endif
                                    </td>
                                    <td data-label="Kode" class="text-center"><code>{{ $schedule->code }}</code></td>
                                    <td data-label="Jadwal">{{ $schedule->scheduleSummary() }}</td>
                                    <td data-label="Pengingat">{{ $schedule->remindersLabel() }}</td>
                                    <td data-label="Chat Tujuan">
                                        @foreach ($schedule->targetList() as $target)
                                            <div>{{ $target['label'] !== '' ? $target['label'] : $target['chat_id'] }}</div>
                                        @endforeach
                                        @if (count($schedule->targetList()) > 1)
                                            <span class="badge bg-info">{{ count($schedule->targetList()) }} chat</span>
                                        @endif
                                    </td>
                                    <td data-label="Latihan Berikutnya">
                                        @if ($schedule->next_training_at)
                                            {{ $schedule->next_training_at->locale('id')->translatedFormat('D, d M Y') }}
                                            <small class="text-muted d-block">{{ $schedule->next_training_at->format('H:i') }}</small>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td data-label="Status" class="text-center">
                                        <span class="badge bg-{{ $schedule->is_active ? 'success' : 'secondary' }}">
                                            {{ $schedule->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                    <td data-label="Aksi" class="text-center">
                                        <div class="btn-group" role="group">
                                            <a href="{{ route('scheduled-notification.show', $schedule->id) }}" class="btn btn-info btn-sm" title="Detail">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="{{ route('scheduled-notification.edit', $schedule->id) }}" class="btn btn-warning btn-sm" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form action="{{ route('scheduled-notification.toggle', $schedule->id) }}" method="POST" style="display:inline">
                                                @csrf
                                                <button type="submit" class="btn btn-{{ $schedule->is_active ? 'secondary' : 'success' }} btn-sm"
                                                        title="{{ $schedule->is_active ? 'Nonaktifkan' : 'Aktifkan' }}">
                                                    <i class="fas fa-{{ $schedule->is_active ? 'pause' : 'play' }}"></i>
                                                </button>
                                            </form>
                                            <form action="{{ route('scheduled-notification.destroy', $schedule->id) }}" method="POST" style="display:inline"
                                                  onsubmit="return confirm('Hapus jadwal ini? Pengingat yang masih menunggu akan dibatalkan.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger btn-sm" title="Hapus">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-center mt-3">{{ $schedules->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
