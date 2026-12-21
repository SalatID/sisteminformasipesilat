@php
    $persentaseText = $persentase === null ? '-' : $persentase . '%';
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <div class="h5 mb-1">
            {{ $unitName }}
            @if (!$unitActive)
                <span class="badge badge-secondary ms-1">Nonaktif</span>
            @endif
        </div>
        <div class="text-muted small">
            PJ: <strong>{{ $pjName }}</strong>
            @if (!empty($pjNote))
                <span class="text-muted">({{ $pjNote }})</span>
            @endif
            &middot; Bulan: <strong>{{ $monthLabel }}</strong>
        </div>
    </div>
    <div class="text-end">
        <div class="h4 mb-1">{{ $hadirPj }} / {{ $totalLatihan }} latihan</div>
        <span class="badge badge-success">{{ $persentaseText }} kehadiran PJ</span>
        @if ($hadirPjLuar > 0)
            <div class="small text-muted mt-1">{{ $hadirPjLuar }} sesi di luar unit</div>
        @endif
    </div>
</div>

@if ($totalLibur > 0)
    <div class="alert alert-warning py-2 mb-3">
        <i class="fas fa-info-circle" aria-hidden="true"></i>
        Ada <strong>{{ $totalLibur }} hari libur</strong> tercatat pada bulan ini — ditampilkan di tabel
        di bawah, <strong>tidak dihitung</strong> dalam persentase.
    </div>
@endif

@if ($rows->isEmpty())
    <div class="alert alert-light border text-center mb-0">
        Belum ada data absensi unit ini pada bulan tersebut.
    </div>
@else
    <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0">
            <thead class="table-light">
                <tr class="text-center">
                    <th style="width: 40px;">No</th>
                    <th>Tanggal</th>
                    <th>Status</th>
                    <th>PJ Hadir</th>
                    <th>Pelatih yang Hadir</th>
                    <th style="width: 70px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="{{ $row['is_training'] ? '' : 'table-light text-muted' }}">
                        <td class="text-center">{{ $loop->iteration }}</td>
                        <td>{{ $row['date']->locale('id')->translatedFormat('l, d F Y') }}</td>
                        <td class="text-center">
                            <span class="badge {{ $row['status_class'] }}">{{ $row['status_label'] }}</span>
                            @if ($row['reason'])
                                <div class="small text-muted">({{ $row['reason'] }})</div>
                            @endif
                        </td>
                        <td class="text-center">
                            @if (!$row['is_training'])
                                <span class="text-muted">-</span>
                            @elseif ($row['pj_hadir'])
                                <span class="badge badge-success">Ya</span>
                            @else
                                <span class="badge badge-danger">Tidak</span>
                            @endif
                        </td>
                        <td>
                            @forelse ($row['coaches'] as $coach)
                                <span class="badge {{ $coach['is_pj'] ? 'badge-primary' : 'badge-light text-dark border' }}">
                                    {{ $coach['name'] }}@if ($coach['is_pj']) (PJ)@endif
                                </span>
                            @empty
                                <span class="text-muted">-</span>
                            @endforelse
                        </td>
                        <td class="text-center">
                            <a href="{{ $row['detail_url'] }}" class="btn btn-sm btn-outline-primary" target="_blank"
                               rel="noopener" title="Buka detail absensi">
                                <i class="fas fa-eye" aria-hidden="true"></i>
                                <span class="visually-hidden">Detail absensi</span>
                            </a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

{{-- Kehadiran PJ unit ini di unit lain pada bulan yang sama (tidak memengaruhi persentase unit) --}}
@if ($outsideRows->isNotEmpty())
    <h6 class="mt-4 mb-2">
        <strong>Kehadiran PJ di Luar Unit</strong>
        <span class="badge badge-info">{{ $outsideRows->count() }} sesi</span>
    </h6>
    <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0">
            <thead class="table-light">
                <tr class="text-center">
                    <th style="width: 40px;">No</th>
                    <th>Tanggal</th>
                    <th>Unit</th>
                    <th>Pelatih yang Hadir</th>
                    <th style="width: 70px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($outsideRows as $row)
                    <tr>
                        <td class="text-center">{{ $loop->iteration }}</td>
                        <td>{{ $row['date']->locale('id')->translatedFormat('l, d F Y') }}</td>
                        <td>{{ $row['unit_name'] }}</td>
                        <td>
                            @forelse ($row['coaches'] as $coach)
                                <span class="badge {{ $coach['is_pj'] ? 'badge-primary' : 'badge-light text-dark border' }}">
                                    {{ $coach['name'] }}@if ($coach['is_pj']) (PJ)@endif
                                </span>
                            @empty
                                <span class="text-muted">-</span>
                            @endforelse
                        </td>
                        <td class="text-center">
                            <a href="{{ $row['detail_url'] }}" class="btn btn-sm btn-outline-primary" target="_blank"
                               rel="noopener" title="Buka detail absensi">
                                <i class="fas fa-eye" aria-hidden="true"></i>
                                <span class="visually-hidden">Detail absensi</span>
                            </a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@elseif ($pjName !== '-')
    <p class="small text-muted mt-3 mb-0">
        <i class="far fa-info-circle" aria-hidden="true"></i>
        PJ tidak tercatat hadir di luar unitnya pada bulan ini.
    </p>
@endif
