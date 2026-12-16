@extends('layout.index_admin')
@section('title', 'Tanda Terima Kontribusi Unit')
@section('breadcrumb')
    <ol class="breadcrumb float-sm-end">
        <li class="breadcrumb-item active">Manajemen Absensi</li>
        <li class="breadcrumb-item active">Tanda Terima Kontribusi</li>
    </ol>
@endsection
@section('content')
    @if(auth()->user()->hasRole('super-admin') || (!($existingContribution->is_transfer ?? false) && ($existingContribution->created_by ?? auth()->user()->id) == auth()->user()->id))
    <!-- Alert Messages -->
    @if($errors->any())
        <div class="row mb-4">
            <div class="col-12">
                <div class="alert alert-danger alert-dismissible fade show">
                    <button type="button" data-bs-dismiss="alert" class="btn-close" aria-label="Tutup"></button>
                    <h4 class="alert-heading"><i class="fas fa-exclamation-triangle"></i> Validasi Error</h4>
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    @if(session('message'))
        <div class="row mb-4">
            <div class="col-12">
                <div class="alert alert-{{ session('error') ? 'danger' : 'success' }} alert-dismissible fade show">
                    <button type="button" data-bs-dismiss="alert" class="btn-close" aria-label="Tutup"></button>
                    <i class="fas fa-{{ session('error') ? 'times-circle' : 'check-circle' }}"></i> {{ session('message') }}
                </div>
            </div>
        </div>
    @endif

    <!-- Filter Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card card-sm">
                <div class="card-body">
                    <form id="filterForm" method="POST" action="{{ route('receipt.contribution.unit.index') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="row">
                            <div class="col-md-2 mb-3">
                                <label for="unit_id" class="">Unit</label>
                                <select class="form-select @error('unit_id') is-invalid @enderror" id="unit_id" name="unit_id" required>
                                    <option value="">Pilih Unit</option>
                                    @foreach ($units as $unitItem)
                                        <option value="{{ $unitItem->id }}" {{ request('unit_id') == $unitItem->id ? 'selected' : '' }}>
                                            {{ $unitItem->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('unit_id')
                                    <div class="invalid-feedback d-block">
                                        <i class="fas fa-exclamation-circle"></i> {{ $message }}
                                    </div>
                                @enderror
                            </div>
                            <div class="col-md-2 mb-3">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="month" class="">Bulan</label>
                                        <select class="form-select @error('month') is-invalid @enderror" id="month" name="month" required>
                                            @for ($m = 1; $m <= 12; $m++)
                                                <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>
                                                    {{ \Carbon\Carbon::create()->month($m)->format('F') }}
                                                </option>
                                            @endfor
                                        </select>
                                        @error('month')
                                            <div class="invalid-feedback d-block">
                                                <i class="fas fa-exclamation-circle"></i> {{ $message }}
                                            </div>
                                        @enderror
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label for="year" class="">Tahun</label>
                                        <select class="form-select @error('year') is-invalid @enderror" id="year" name="year" required>
                                            @for ($y = date('Y') - 2; $y <= date('Y') + 1; $y++)
                                                <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>
                                                    {{ $y }}
                                                </option>
                                            @endfor
                                        </select>
                                        @error('year')
                                            <div class="invalid-feedback d-block">
                                                <i class="fas fa-exclamation-circle"></i> {{ $message }}
                                            </div>
                                        @enderror
                                    </div>
                                </div>

                            </div>
                            
                            <div class="col-md-2 mb-3">
                                <label for="contribution_amount" class="">Uang Kontribusi</label>
                                <input type="number" class="form-control @error('contribution_amount') is-invalid @enderror" id="contribution_amount" name="contribution_amount" value="{{ request('contribution_amount') ?? $contributionAmount }}" required>
                                @error('contribution_amount')
                                    <div class="invalid-feedback d-block">
                                        <i class="fas fa-exclamation-circle"></i> {{ $message }}
                                    </div>
                                @enderror
                            </div>

                            <!-- Image Upload Field -->
                            <div class="col-md-3 mb-3">
                                <label for="contribution_receipt_img" class="">Tanda Terima Kontribusi</label>
                                <input type="file" class="form-control @error('contribution_receipt_img') is-invalid @enderror" id="contribution_receipt_img" name="contribution_receipt_img" accept="image/*" required>
                                <small class="form-text text-muted">Format: JPG, PNG, GIF (Max: 2MB)</small>
                                @error('contribution_receipt_img')
                                    <div class="invalid-feedback d-block">
                                        <i class="fas fa-exclamation-circle"></i> {{ $message }}
                                    </div>
                                @enderror
                            </div>
                            @if(auth()->user()->hasRole('super-admin'))
                            <div class="col-md-2 mb-3">
                                <label class="d-block">Opsi</label>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="tanpa_st" id="tanpa_st" value="1" {{ request('tanpa_st') ? 'checked' : '' }}>
                                    <label class="form-check-label" for="tanpa_st">Tanpa ST</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="tanpa_ketua" id="tanpa_ketua" value="1" {{ request('tanpa_ketua') ? 'checked' : '' }}>
                                    <label class="form-check-label" for="tanpa_ketua">Tanpa Ketua</label>
                                </div>
                            </div>
                            @endif
                            
                            <!-- Filter Buttons -->
                            <div class="col-md-3 mb-3 d-flex align-items-end">
                                <button type="submit" class="btn btn-sm btn-primary me-2">
                                    <i class="fas fa-search"></i> Hitung
                                </button>
                                <a href="{{ route('receipt.contribution.unit.index') }}" class="btn btn-sm btn-secondary me-2">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                                
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($unitData)
    <div class="row">
        <div class="col-md-6 pb-4">
                <button type="button" class="btn btn-success btn-sm" id="exportToImage">
                    <i class="fas fa-image"></i> Export ke Gambar
                </button>
        </div>
        <div class="col-12">
            
            <div class="card" id="receiptContainer">
                <div class="card-body" >
                    <!-- Header -->
                    <div class="mb-4">
                        <h2 class="text-center mb-0"><strong>Tanda Terima Kontribusi</strong></h2>
                        <div class="row">

                            <div class="col-md-6">
                                <h3 class="h4"><strong>Bulan:</strong> {{ \Carbon\Carbon::create()->month($month)->locale('id')->translatedFormat('F') }} {{ $year }}</h3>
                                <h3 class="h4"><strong>Unit:</strong> {{ $unit->name }}</h3>
                            </div>
                            <div class="col-md-6 text-end">
                                <h3 class="h4"><strong>Tanggal Hitung:</strong> {{ isset($existingContribution) && $existingContribution ? $existingContribution->created_at->locale('id')->translatedFormat('d F Y') : \Carbon\Carbon::now()->locale('id')->translatedFormat('d F Y') }}</h3>
                                @if(isset($createdAtComparison) && $createdAtComparison)
                                    <p class="mb-0 mt-2 text-end">
                                        <span class="badge small text-wrap text-start fw-normal lh-sm sip-receipt-note {{ $createdAtComparison['is_faster'] ? 'bg-success' : 'bg-warning text-dark' }}">
                                            {{ $createdAtComparison['label'] }}
                                        </span>
                                    </p>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Attendance Table -->
                    <div class="mb-4">
                        <h3 class="h5 mb-3"><strong>Absensi</strong></h3>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm sip-receipt-table">
                                <thead class="table-light">
                                    <tr class="text-center">
                                        <th width="50">No</th>
                                        <th>Nama Pelatih</th>
                                        <th width="80">TS</th>
                                        <th width="150">Week 1</th>
                                        <th width="150">Week 2</th>
                                        <th width="150">Week 3</th>
                                        <th width="150">Week 4</th>
                                        <th width="150">Week 5</th>
                                        <th width="80">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php($i = 1)
                                    @php($weekTotals = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0])
                                    @foreach ($coachAttendance as $data)
                                        <tr>
                                            <td class="text-center">{{ $i++ }}</td>
                                            <td>{{ $data['coach']->name }}</td>
                                            <td class="text-center">{{ $data['coach']->ts->alias ?? '-' }}</td>
                                            @foreach ($data['weeks'] as $weekNum => $weekData)
                                                <td class="text-center">
                                                    @if(count($weekData) > 0)
                                                        @foreach ($weekData as $attendanceData)
                                                            @if($attendanceData['status'] != 'training')
                                                                {{ $attendanceData['date'] }}<br>
                                                                <span class="badge {{ App\Models\Attendance::mapAttendanceStatusToClass($attendanceData['status']) }}" style="font-size: 90%;">
                                                                    {{ App\Models\Attendance::mapAttendanceStatus($attendanceData['status']) }}
                                                                </span>
                                                                <br><small>({{ $attendanceData['reason'] ?? 'Tidak ada keterangan' }})</small>
                                                            @else
                                                                {{ $attendanceData['date'] }}
                                                                @php($weekTotals[$weekNum]++)
                                                            @endif
                                                            @if (!$loop->last)
                                                                <hr style="margin: 5px 0;">
                                                            @endif
                                                        @endforeach
                                                    @else
                                                        -
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td class="text-center"><strong>{{ $data['total_attendance'] }}</strong></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="table-light">
                                    <tr class="text-center">
                                        <th colspan="3" class="text-end">Total per Week:</th>
                                        @foreach ([1, 2, 3, 4, 5] as $weekNum)
                                            <th>{{ $weekTotals[$weekNum] }}</th>
                                        @endforeach
                                        <th>{{ $totalAttendance }}</th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- Contribution Table -->
                    <div class="mb-4">
                        <h3 class="h5 mb-3"><strong>Kontribusi</strong></h3>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm sip-receipt-table">
                                <thead class="table-light">
                                    <tr class="text-center">
                                        <th width="50">No</th>
                                        <th>Nama Pelatih</th>
                                        <th width="80">TS</th>
                                        <th width="100">Kehadiran</th>
                                        <th width="100">Pengali</th>
                                        <th width="80">PJ</th>
                                        <th width="120">Nilai Akhir</th>
                                        <th width="150">Nominal Pertemuan</th>
                                        <th width="150">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php($i = 1)
                                    @foreach ($coachAttendance as $data)
                                        <tr>
                                            <td class="text-center">{{ $i++ }}</td>
                                            <td>{{ $data['coach']->name }}</td>
                                            <td class="text-center">{{ $data['coach']->ts->alias ?? '-' }}</td>
                                            <td class="text-center">{{ $data['total_attendance'] }}</td>
                                            <td class="text-center">{{ number_format($data['multiplier'], 2) }}</td>
                                            <td class="text-center">{{ $data['is_pj']=="0" ? '' : $data['is_pj'] }}</td>
                                            <td class="text-center">{{ number_format($data['final_value'], 2) }}</td>
                                            <td class="text-end">Rp {{ number_format($nominalPerMeeting, 0, ',', '.') }}</td>
                                            <td class="text-end">Rp {{ number_format($data['total_amount'], 0, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="table-light">
                                    <tr>
                                        <th colspan="3" class="text-end">Total:</th>
                                        <th class="text-center">{{ $totalAttendance }}</th>
                                        <td class="text-center"></td>
                                        <td class="text-center"></td>
                                        <th class="text-center">{{ number_format($totalFinalValue, 2) }}</th>
                                        <td></td>
                                        <td class="text-end">
                                            <strong>Rp {{ number_format($totalContribution, 0, ',', '.') }}</strong>
                                        </th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- Summary -->
                    <div class="row">
                        <div class="col-md-6">
                            @if(isset($existingContribution) && $existingContribution && $existingContribution->contribution_receipt_img)
                                <div class="mb-3">
                                    <strong>Tanda Terima Kontribusi:</strong><br>
                                    @if (file_exists(public_path($existingContribution->contribution_receipt_img)))
                                        <img src="{{ asset($existingContribution->contribution_receipt_img) }}"
                                            alt="Tanda Terima Kontribusi" class="img-fluid img-thumbnail mt-2 w-100"
                                            style="max-width: 100%; height: auto;">
                                    @else
                                        <span class="text-muted small d-inline-block mt-2">
                                            Berkas tanda terima tidak ditemukan di server.
                                        </span>
                                    @endif
                                </div>
                            @endif
                            <p>
                                35% Kas Komwil Dapat Di Transfer Ke Rekeing<br>
                                Bank BNI a.n Mursalat Asyidiq<br>
                                <b>1990539150</b>
                            </p>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-sm">
                                <tr>
                                    <td><strong>Uang Kontribusi:</strong></td>
                                    <td class="text-end"><strong>Rp {{ number_format($contributionAmount, 0, ',', '.') }}</strong></td>
                                </tr>
                                <tr>
                                    <td>65% PJ:</td>
                                    <td class="text-end">Rp {{ number_format($pjShare, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td>20% KAS:</td>
                                    <td class="text-end">Rp {{ number_format($kasShare, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td>15% Tabungan:</td>
                                    <td class="text-end">Rp {{ number_format($savingsShare, 0, ',', '.') }}</td>
                                </tr>
                                 <tr class="bg-success">
                                    <td><strong>Total Transfer Ke Komwil:</strong></td>
                                    <td class="text-end"><strong>Rp {{ number_format($savingsShare + $kasShare, 0, ',', '.') }}</strong></td>
                                </tr>
                                <tr>
                                    <td><strong>Nominal Pertemuan:</strong></td>
                                    <td class="text-end"><strong>Rp {{ number_format($nominalPerMeeting, 0, ',', '.') }}</strong></td>
                                </tr>
                                <tr>
                                    <td><strong>Selisih:</strong></td>
                                    <td class="text-end"><strong>Rp {{ number_format($difference, 0, ',', '.') }}</strong></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @else
    <div class="row">
        <div class="col-12">
            <div class="alert alert-info text-center">
                <i class="fas fa-info-circle"></i> Silakan pilih unit, bulan, dan tahun untuk melihat tanda terima kontribusi
            </div>
        </div>
    </div>
    @endif

@endsection
@section('script')
    <!-- html2canvas library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    
    <script>
        // Export div to image
        document.getElementById('exportToImage')?.addEventListener('click', function() {
            const button = this;
            const originalText = button.innerHTML;
            
            // Show loading state
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';
            
            const element = document.getElementById('receiptContainer');
            
            // Store original width and set fixed width for export
            const originalWidth = element.style.width;
            const originalMaxWidth = element.style.maxWidth;
            element.style.width = '1200px';
            element.style.maxWidth = '1200px';
            
            // Wait a bit for the layout to adjust
            setTimeout(() => {
                html2canvas(element, {
                    scale: 2, // Higher quality
                    logging: false,
                    useCORS: true,
                    allowTaint: true,
                    backgroundColor: '#ffffff',
                    width: 1200,
                    windowWidth: 1200
                }).then(canvas => {
                    // Restore original width
                    element.style.width = originalWidth;
                    element.style.maxWidth = originalMaxWidth;
                    
                    // Convert canvas to blob
                    canvas.toBlob(function(blob) {
                        // Create download link
                        const url = URL.createObjectURL(blob);
                        const link = document.createElement('a');
                        const fileName = 'Tanda_Terima_Kontribusi_{{ $unit->name??'' }}_{{ \Carbon\Carbon::create()->month($month)->format("F") }}_{{ $year }}.png';
                        
                        link.download = fileName;
                        link.href = url;
                        link.click();
                        
                        // Cleanup
                        URL.revokeObjectURL(url);
                        
                        // Restore button state
                        button.disabled = false;
                        button.innerHTML = originalText;
                    }, 'image/png');
                }).catch(error => {
                    // Restore original width on error
                    element.style.width = originalWidth;
                    element.style.maxWidth = originalMaxWidth;
                    
                    console.error('Error exporting image:', error);
                    alert('Gagal mengexport gambar. Silakan coba lagi.');
                    
                    // Restore button state
                    button.disabled = false;
                    button.innerHTML = originalText;
                });
            }, 100);
        });
    </script>
@endsection
