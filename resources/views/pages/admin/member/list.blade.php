@extends('layout.index_admin')
@section("title","Daftar Pesilat")
@section('breadcrumb')
<ol class="breadcrumb float-sm-end">
    <li class="breadcrumb-item active">Manajemen Pesilat</li>
    <li class="breadcrumb-item active">Daftar Pesilat</li>
</ol>
@endsection
@section('content')
<div class="row">
    <div class="col-12 d-flex justify-content-between align-items-center my-3">
        <div>
            @php($pending_count = \App\Models\Member::pending()->where('is_self_registered', true)->count())
            @if($pending_count > 0)
                <a href="{{ route('member.registrations.pending') }}" class="btn btn-warning btn-sm">
                    <i class="fas fa-hourglass-half"></i> Verifikasi Pendaftaran
                    <span class="badge bg-danger">{{ $pending_count }}</span>
                </a>
            @endif
        </div>
        <a href="{{ route('member.create') }}" class="btn btn-success btn-sm"> 
            <i class="fas fa-plus"></i> Tambah Pesilat
        </a>
    </div>
    <div class="col-md-12">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Daftar Pesilat (Member)</h2>
            </div>
            <div class="card-body">
                <!-- Search Form -->
                <form method="GET" action="{{ route('member.index') }}" class="mb-4">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="search_name">Cari Nama Pesilat</label>
                                <input type="text" class="form-control" id="search_name" name="search_name" 
                                       placeholder="Masukkan nama pesilat..." value="{{ request('search_name') }}">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="search_ts">Filter Tingkat Sabuk (TS)</label>
                                <select class="form-select" id="search_ts" name="search_ts">
                                    <option value="">-- Semua Tingkat Sabuk --</option>
                                    @foreach($ts_list as $ts)
                                        <option value="{{ $ts->id }}" {{ request('search_ts') == $ts->id ? 'selected' : '' }}>
                                            {{ $ts->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="search_unit">Filter Unit</label>
                                <select class="form-select" id="search_unit" name="search_unit">
                                    <option value="">-- Semua Unit --</option>
                                    @foreach($units as $unit)
                                        <option value="{{ $unit->id }}" {{ request('search_unit') == $unit->id ? 'selected' : '' }}>
                                            {{ $unit->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fas fa-search"></i> Cari
                            </button>
                            <a href="{{ route('member.index') }}" class="btn btn-secondary btn-sm">
                                <i class="fas fa-redo"></i> Reset
                            </a>
                            <a href="{{ route('member.export.pdf', ['search_name' => request('search_name'), 'search_ts' => request('search_ts'), 'search_unit' => request('search_unit')]) }}" class="btn btn-danger btn-sm" target="_blank">
                                <i class="fas fa-file-pdf"></i> Export PDF
                            </a>
                        </div>
                    </div>
                </form>

                @if($members->isEmpty())
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> Tidak ada data pesilat.
                    </div>
                @else
                    <div class="table-responsive">
                    <table class="table table-striped table-hover sip-table-stack align-middle">
                        <thead>
                            <tr>
                                <th class="text-center">#</th>
                                <th class="text-center">Nama Pesilat</th>
                                <th class="text-center">ID Member</th>
                                <th class="text-center">Tingkat Sabuk (TS)</th>
                                <th class="text-center">Unit</th>
                                <th class="text-center">Tanggal Bergabung</th>
                                <th class="text-center">Ujian Terakhir</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php($i = ($members->currentPage() - 1) * $members->perPage() + 1)
                            @foreach ($members as $member)
                            <tr>
                                <td data-label="#" class="text-center">{{ $i++ }}</td>
                                <td data-label="Nama Pesilat" class="text-center">{{ $member->name }}</td>
                                <td data-label="ID Member" class="text-center">
                                    <span class="badge bg-secondary">{{ $member->member_id }}</span>
                                </td>
                                <td data-label="Tingkat Sabuk (TS)" class="text-center">
                                    <span class="badge bg-info">{{ $member->ts->name ?? '-' }}</span>
                                </td>
                                <td data-label="Unit" class="text-center">{{ $member->unit->name ?? '-' }}</td>
                                <td data-label="Tanggal Bergabung" class="text-center">{{ $member->joined_date->format('d-m-Y') }}</td>
                                <td data-label="Ujian Terakhir" class="text-center">
                                    @if($member->exams && $member->exams->count() > 0)
                                        @php ($latestExam = $member->exams->first())
                                        <div class="small">
                                            <span class="d-block">{{ $latestExam->exam_date->format('d-m-Y') }} s.d {{ $latestExam->exam_end_date->format('d-m-Y') }}</span>
                                            {{ $latestExam->exam_location }} - {{ $latestExam->organizer }}
                                        </div>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td data-label="Aksi" class="text-center">
                                    <div class="btn-group" role="group">
                                        <a href="{{ route('member.show', $member->id) }}" class="btn btn-info btn-sm" title="Detail">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="{{ route('member.edit', $member->id) }}" class="btn btn-warning btn-sm" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form action="{{ route('member.destroy', $member->id) }}" method="POST" style="display: inline;" onsubmit="return confirm('Apakah Anda yakin ingin menghapus pesilat ini?');">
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

                    <!-- Pagination -->
                    <div class="d-flex justify-content-between mt-3">
                        {{ $members->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
