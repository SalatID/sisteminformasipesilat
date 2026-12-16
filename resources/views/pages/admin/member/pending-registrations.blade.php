@extends('layout.index_admin')
@section("title","Verifikasi Pendaftaran Pesilat")
@section('breadcrumb')
<ol class="breadcrumb float-sm-end">
    <li class="breadcrumb-item"><a href="{{ route('member.index') }}">Manajemen Pesilat</a></li>
    <li class="breadcrumb-item active">Verifikasi Pendaftaran</li>
</ol>
@endsection
@section('content')
<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">
                    <i class="fas fa-clipboard-check"></i> Pendaftaran Pesilat Menunggu Verifikasi
                </h2>
                <div class="card-tools">
                    <a href="{{ route('member.index') }}" class="btn btn-sm btn-secondary">
                        <i class="fas fa-arrow-left"></i> Kembali
                    </a>
                </div>
            </div>
            <div class="card-body">
                @if ($pending_members->isEmpty())
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> Tidak ada pendaftaran yang menunggu verifikasi.
                    </div>
                @else
                    <form id="bulkApproveForm" action="{{ route('member.registration.bulkApprove') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <button type="submit" class="btn btn-success" id="bulkApproveBtn" disabled>
                                <i class="fas fa-check-double"></i> Setujui yang Dipilih (<span id="selectedCount">0</span>)
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-striped table-hover sip-table-stack">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width: 50px;">
                                        <input type="checkbox" id="selectAll" class="" style="cursor: pointer;">
                                    </th>
                                    <th class="text-center">#</th>
                                    <th class="text-center">Nama</th>
                                    <th class="text-center">ID Member</th>
                                    <th class="text-center">TS</th>
                                    <th class="text-center">Unit</th>
                                    <th class="text-center">Tingkat Pendidikan</th>
                                    <th class="text-center">Tanggal Daftar</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php($i = ($pending_members->currentPage() - 1) * $pending_members->perPage() + 1)
                                @foreach ($pending_members as $member)
                                <tr>
                                    <td data-label="" class="text-center">
                                        <input type="checkbox" name="member_ids[]" value="{{ $member->id }}" class="member-checkbox" style="cursor: pointer;">
                                    </td>
                                    <td data-label="#" class="text-center">{{ $i++ }}</td>
                                    <td data-label="Nama">{{ $member->name }}</td>
                                    <td data-label="ID Member" class="text-center">
                                        <span class="badge bg-secondary">{{ $member->member_id }}</span>
                                    </td>
                                    <td data-label="TS" class="text-center">
                                        <span class="badge bg-info">{{ $member->ts->name ?? '-' }}</span>
                                    </td>
                                    <td data-label="Unit" class="text-center">{{ $member->unit->name ?? '-' }}</td>
                                    <td data-label="Tingkat Pendidikan" class="text-center">{{ $member->school_level ?? '-' }}</td>
                                    <td data-label="Tanggal Daftar" class="text-center">
                                        {{ $member->created_at->format('d-m-Y H:i') }}
                                    </td>
                                    <td data-label="Aksi" class="text-center">
                                        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" 
                                                data-bs-target="#viewModal{{ $member->id }}">
                                            <i class="fas fa-eye"></i> Lihat
                                        </button>
                                    </td>
                                </tr>

                                <!-- View & Action Modal -->
                                <div class="modal fade" id="viewModal{{ $member->id }}" tabindex="-1">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Detail Pendaftaran - {{ $member->name }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="row mb-3">
                                                    <div class="col-md-6">
                                                        <strong>Nama:</strong>
                                                        <p>{{ $member->name }}</p>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <strong>ID Member:</strong>
                                                        <p><span class="badge bg-secondary">{{ $member->member_id }}</span></p>
                                                    </div>
                                                </div>

                                                <div class="row mb-3">
                                                    <div class="col-md-6">
                                                        <strong>Tempat Lahir:</strong>
                                                        <p>{{ $member->birth_place ?? '-' }}</p>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <strong>Tanggal Lahir:</strong>
                                                        <p>{{ $member->birth_date ? $member->birth_date->format('d-m-Y') : '-' }}</p>
                                                    </div>
                                                </div>

                                                <div class="row mb-3">
                                                    <div class="col-md-6">
                                                        <strong>Tingkat Sabuk:</strong>
                                                        <p><span class="badge bg-info">{{ $member->ts->name ?? '-' }}</span></p>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <strong>Tanggal Bergabung:</strong>
                                                        <p>{{ $member->joined_date->format('d-m-Y') }}</p>
                                                    </div>
                                                </div>

                                                <div class="row mb-3">
                                                    <div class="col-md-6">
                                                        <strong>Unit:</strong>
                                                        <p>{{ $member->unit->name ?? '-' }}</p>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <strong>Jenis Kelamin:</strong>
                                                        <p>
                                                            @if($member->gender === 'male')
                                                                <span class="badge bg-info"><i class="fas fa-mars"></i> Laki-laki</span>
                                                            @elseif($member->gender === 'female')
                                                                <span class="badge bg-danger"><i class="fas fa-venus"></i> Perempuan</span>
                                                            @else
                                                                <span class="text-muted">-</span>
                                                            @endif
                                                        </p>
                                                    </div>
                                                </div>

                                                <div class="row mb-3">
                                                    <div class="col-md-12">
                                                        <strong>Tingkat Pendidikan:</strong>
                                                        <p>{{ $member->school_level ?? '-' }}</p>
                                                    </div>
                                                </div>

                                                @if($member->picture)
                                                <div class="row mb-3">
                                                    <div class="col-md-12">
                                                        <strong>Foto Profil:</strong>
                                                        <div class="mt-2">
                                                            <img src="{{ asset($member->picture) }}" 
                                                                 alt="{{ $member->name }}" 
                                                                 style="max-width: 200px; max-height: 280px; border-radius: 8px; border: 2px solid #dee2e6;">
                                                        </div>
                                                    </div>
                                                </div>
                                                @endif

                                                <hr>

                                                <!-- Identification Documents -->
                                                <div class="row mb-3">
                                                    <div class="col-md-4">
                                                        <div class="card border-primary">
                                                            <div class="card-header bg-primary p-2">
                                                                <h6 class="mb-0 text-white">KTP</h6>
                                                            </div>
                                                            <div class="card-body p-2">
                                                                <small><strong>Nomor KTP:</strong></small>
                                                                <p class="mb-2" class="sip-numeric text-xs">{{ $member->citizen_number ?? '-' }}</p>
                                                                @if($member->citizen_img)
                                                                    <img src="{{ asset($member->citizen_img) }}" alt="KTP" class="img-fluid" style="max-width: 100%; border-radius: 4px;">
                                                                @else
                                                                    <small class="text-muted">Belum diupload</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <div class="card border-success">
                                                            <div class="card-header bg-success p-2">
                                                                <h6 class="mb-0 text-white">Kartu Keluarga</h6>
                                                            </div>
                                                            <div class="card-body p-2">
                                                                <small><strong>Nomor KK:</strong></small>
                                                                <p class="mb-2" class="sip-numeric text-xs">{{ $member->family_card_number ?? '-' }}</p>
                                                                @if($member->family_card_img)
                                                                    <img src="{{ asset($member->family_card_img) }}" alt="Kartu Keluarga" class="img-fluid" style="max-width: 100%; border-radius: 4px;">
                                                                @else
                                                                    <small class="text-muted">Belum diupload</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <div class="card border-warning">
                                                            <div class="card-header bg-warning p-2">
                                                                <h6 class="mb-0">BPJS Kesehatan</h6>
                                                            </div>
                                                            <div class="card-body p-2">
                                                                <small><strong>Nomor BPJS:</strong></small>
                                                                <p class="mb-2" class="sip-numeric text-xs">{{ $member->bpjs_number ?? '-' }}</p>
                                                                @if($member->bpjs_img)
                                                                    <img src="{{ asset($member->bpjs_img) }}" alt="BPJS" class="img-fluid" style="max-width: 100%; border-radius: 4px;">
                                                                @else
                                                                    <small class="text-muted">Belum diupload</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <hr>

                                                <div class="row mb-3">
                                                    <div class="col-md-12">
                                                        <strong>Tanggal Pendaftaran:</strong>
                                                        <p>{{ $member->created_at->format('d-m-Y H:i:s') }}</p>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <!-- Approve Form -->
                                                <form action="{{ route('member.registration.approve', $member->id) }}" method="POST" style="display: inline;">
                                                    @csrf
                                                    <button type="submit" class="btn btn-success" onclick="return confirm('Setujui pendaftaran ini?')">
                                                        <i class="fas fa-check"></i> Setujui
                                                    </button>
                                                </form>

                                                <!-- Reject Button -->
                                                <button type="button" class="btn btn-danger" data-bs-toggle="modal" 
                                                        data-bs-target="#rejectModal{{ $member->id }}">
                                                    <i class="fas fa-times"></i> Tolak
                                                </button>

                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                                    Tutup
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Reject Modal -->
                                <div class="modal fade" id="rejectModal{{ $member->id }}" tabindex="-1">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Tolak Pendaftaran</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <form action="{{ route('member.registration.reject', $member->id) }}" method="POST">
                                                @csrf
                                                <div class="modal-body">
                                                    <p>Anda akan menolak pendaftaran <strong>{{ $member->name }}</strong></p>
                                                    <div class="mb-3">
                                                        <label for="rejection_reason{{ $member->id }}" class="">Alasan Penolakan <span class="text-danger">*</span></label>
                                                        <textarea class="form-control @error('rejection_reason') is-invalid @enderror" 
                                                                  id="rejection_reason{{ $member->id }}" 
                                                                  name="rejection_reason" 
                                                                  rows="3"
                                                                  placeholder="Jelaskan alasan penolakan pendaftaran"
                                                                  required></textarea>
                                                        @error('rejection_reason')
                                                            <span class="invalid-feedback">{{ $message }}</span>
                                                        @enderror
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                                        Batal
                                                    </button>
                                                    <button type="submit" class="btn btn-danger">
                                                        <i class="fas fa-times"></i> Tolak Pendaftaran
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div class="d-flex justify-content-center mt-3">
                        {{ $pending_members->links() }}
                    </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
<script>
$(document).ready(function() {
    // Handle select all checkbox
    $('#selectAll').on('change', function() {
        const isChecked = $(this).is(':checked');
        $('.member-checkbox').prop('checked', isChecked);
        updateBulkApproveButton();
    });

    // Handle individual checkbox changes
    $('.member-checkbox').on('change', function() {
        updateSelectAllState();
        updateBulkApproveButton();
    });

    // Update the "Select All" checkbox state
    function updateSelectAllState() {
        const totalCheckboxes = $('.member-checkbox').length;
        const checkedCheckboxes = $('.member-checkbox:checked').length;
        
        $('#selectAll').prop('checked', totalCheckboxes === checkedCheckboxes && totalCheckboxes > 0);
    }

    // Enable/disable bulk approve button and update count
    function updateBulkApproveButton() {
        const checkedCount = $('.member-checkbox:checked').length;
        $('#selectedCount').text(checkedCount);
        $('#bulkApproveBtn').prop('disabled', checkedCount === 0);
    }

    // Confirm before bulk approve
    $('#bulkApproveForm').on('submit', function(e) {
        const checkedCount = $('.member-checkbox:checked').length;
        
        if (checkedCount === 0) {
            e.preventDefault();
            alert('Pilih minimal satu pesilat untuk disetujui');
            return false;
        }

        if (!confirm(`Anda yakin ingin menyetujui ${checkedCount} pendaftaran pesilat?`)) {
            e.preventDefault();
            return false;
        }
    });
});
</script>
@endsection
