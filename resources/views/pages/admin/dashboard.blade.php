@extends('layout.index_admin')
@section('title', 'Dashboard')
@section('breadcrumb')
    <ol class="breadcrumb float-sm-right">
        <li class="breadcrumb-item active">Dashboard</li>
    </ol>
@endsection

<style>
    @media (min-width: 992px) {
        .chart-container {
            height: 350px;
        }
    }

    .chart-container canvas {
        max-height: 100% !important;
    }

    /* .card {
        display: flex;
        flex-direction: column;
    } */

    /* .card-body {
        flex: 1;
    } */

    /* KPI: #28a745 (3.13:1) dan #17a2b8 (3.04:1) gagal AA untuk label 16px.
    Shade di bawah lolos 5.0:1+ tanpa mengubah karakter warna status. */
    .sip-kpi {
        color: #fff;
    }

    .sip-kpi--success {
        background-color: var(--sip-action-success, #1e7e34);
    }

    .sip-kpi--info {
        background-color: #117a8b;
    }

    .sip-kpi--danger {
        background-color: #bd2130;
    }

    .sip-kpi--action {
        background-color: var(--sip-action, #0069d9);
    }

    .sip-kpi .inner p {
        margin: 0;
        font-size: 1rem;
    }

    .sip-kpi-unit {
        font-size: 1.1rem;
    }

    /* Tautan dari angka KPI ke daftar detailnya */
    .sip-kpi-link {
        display: inline-block;
        margin-top: .35rem;
        padding: .25rem 0;
        font-size: .875rem;
        color: #fff;
        text-decoration: underline;
    }

    .sip-kpi-link:hover,
    .sip-kpi-link:focus {
        color: #fff;
        opacity: .85;
    }

    .sip-help summary {
        cursor: pointer;
        padding: .25rem 0;
    }

    /* Semua judul kartu satu bahasa: netral, KPI yang tetap berwarna */
    .content-wrapper .card-header.bg-primary,
    .content-wrapper .card-header.bg-success,
    .content-wrapper .card-header.bg-info,
    .content-wrapper .card-header.bg-warning,
    .content-wrapper .card-header.bg-secondary {
        background-color: #fff !important;
        color: #212529 !important;
        border-bottom: 1px solid #dee2e6;
    }

    .sip-help-body {
        max-width: 34rem;
    }

    .sip-divider {
        color: #6c757d;
        margin: 0 .35rem;
    }

    @media (max-width: 991px) {
        .card.h-100 {
            height: auto !important;
        }
    }
</style>

@section('content')


    <div class="container-fluid py-3" id="dashboardContent">

        {{-- Header + Filter --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center  mb-3">
            <div>
                <p class="mb-0">Selamat Datang {{ auth()->user()->fullname }}, di {{ config('services.webenv.app_name') }}</p>
            </div>
            <form method="GET" action="{{ route('dashboard') }}" class="d-flex flex-wrap align-items-end">
                <div class="mr-2">
                    <label class="mb-1" for="dashboard-start">Dari</label>
                    <input type="date" id="dashboard-start" name="start_period" class="form-control form-control-sm @error('start_period') is-invalid @enderror"
                        value="{{ old('start_period', request('start_period')) }}"
                        @if (request('end_period')) max="{{ request('end_period') }}" @endif
                        @error('start_period') aria-describedby="dashboard-start-error" @enderror>
                    @error('start_period')
                        <div class="invalid-feedback d-block" id="dashboard-start-error">{{ $message }}</div>
                    @enderror
                </div>
                <div class="mr-2">
                    <label class="mb-1" for="dashboard-end">Sampai</label>
                    <input type="date" id="dashboard-end" name="end_period" class="form-control form-control-sm @error('end_period') is-invalid @enderror"
                        value="{{ old('end_period', request('end_period')) }}"
                        @if (request('start_period')) min="{{ request('start_period') }}" @endif
                        @error('end_period') aria-describedby="dashboard-end-error" @enderror>
                    @error('end_period')
                        <div class="invalid-feedback d-block" id="dashboard-end-error">{{ $message }}</div>
                    @enderror
                </div>
                {{-- <div>
        <label class="mb-1">Tingkatan Sabuk</label>
        <select name="ts_id" class="form-control form-control-sm">
          <option value="">Semua</option>
          @foreach ($tsOptions ?? [] as $ts)
            <option value="{{ $ts->id }}" @selected(request('ts_id') == $ts->id)>{{ $ts->name }}</option>
          @endforeach
        </select>
      </div> --}}
                <div class="mr-2">
                    <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
                    <a href="{{ url()->current() }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>

            {{-- Toolbar: rentang cepat di kiri, status periode + glosarium di kanan --}}
            @php
                $today = \Carbon\Carbon::now()->toDateString();
                $monthStart = \Carbon\Carbon::now()->startOfMonth()->toDateString();
                $presets = [
                    'Hari ini' => [$today, $today],
                    '7 hari' => [\Carbon\Carbon::now()->subDays(6)->toDateString(), $today],
                    'Bulan ini' => [$monthStart, $today],
                    'Tahun ini' => [\Carbon\Carbon::now()->startOfYear()->toDateString(), $today],
                ];
                $activeStart = request('start_period');
                $activeEnd = request('end_period');
                $effectiveStart = $activeStart ?: $monthStart;
                $effectiveEnd = $activeEnd ?: $today;
            @endphp
            <div class="d-flex flex-wrap align-items-center justify-content-between small mt-2 pt-2 border-top">
                <div class="d-flex flex-wrap align-items-center">
                    <span class="sip-hint mr-2">Rentang cepat:</span>
                    @foreach ($presets as $presetLabel => [$presetStart, $presetEnd])
                        @php $isActivePreset = $activeStart === $presetStart && $activeEnd === $presetEnd; @endphp
                        <a class="mr-3 sip-preset d-inline-block py-1 {{ $isActivePreset ? 'is-active' : '' }}"
                            href="{{ route('dashboard', ['start_period' => $presetStart, 'end_period' => $presetEnd]) }}"
                            @if ($isActivePreset) aria-current="true" @endif>{{ $presetLabel }}</a>
                    @endforeach
                    <span class="sip-hint ml-2" id="dashboard-period">
                        @if ($activeStart || $activeEnd)
                            <span class="sip-divider" aria-hidden="true">&middot;</span>
                            filter aktif &middot;
                            <a class="sip-preset d-inline-block py-1" href="{{ route('dashboard') }}">hapus filter</a>
                        @else
                            <span class="sip-divider" aria-hidden="true">&middot;</span>
                            default bulan berjalan
                            ({{ \Carbon\Carbon::parse($effectiveStart)->locale('id')->translatedFormat('j M') }}&ndash;{{ \Carbon\Carbon::parse($effectiveEnd)->locale('id')->translatedFormat('j M Y') }})
                        @endif
                    </span>
                </div>
                <details class="sip-help">
                    <summary class="sip-preset">Cara membaca dashboard</summary>
                    <ul class="mb-0 mt-1 pl-4 sip-help-body">
                        <li><b>Latihan</b> = pertemuan berstatus latihan; <b>Libur</b> = sesi yang ditandai libur/batal, bukan ketidakhadiran.</li>
                        <li>Semua angka KPI dihitung dari <b>rentang data</b> pada filter, bukan dari seluruh riwayat.</li>
                        <li><b>Hadir</b> pada tabel Top 10 = jumlah pertemuan pelatih tercatat di unit tersebut pada rentang yang sama.</li>
                    </ul>
                </details>
            </div>
        </div>

        {{-- KPI / Quick Stats (opsional) --}}
        <div class="row mb-3">
            <div class="col-lg-3 col-6">
                <!-- small box -->
                <div class="small-box sip-kpi sip-kpi--success">
                    <div class="inner">
                        <h3>{{ $kpi['total_training'] ?? '-' }}<sup class="sip-kpi-unit"> kali</sup></h3>

                        <p title="Dihitung dari rentang tanggal pada filter di atas">Total Latihan (Periode)</p>
                        @if (Route::has("attendance.coach.index"))
                            <a class="sip-kpi-link" href="{{ route("attendance.coach.index") }}">Lihat absensi pelatih</a>
                        @endif
                    </div>
                    <div class="icon">
                        <i class="ion ion-stats-bars"></i>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <!-- small box -->
                <div class="small-box sip-kpi sip-kpi--danger">
                    <div class="inner">
                        <h3>{{ $kpi['total_holiday_or_cancelled'] ?? '-' }}<sup class="sip-kpi-unit"> kali</sup></h3>
                        <p title="Dihitung dari rentang tanggal pada filter di atas">Total Libur (Periode)</p>
                        @if (Route::has("attendance.coach.index"))
                            <a class="sip-kpi-link" href="{{ route("attendance.coach.index") }}">Lihat sesi libur</a>
                        @endif
                    </div>
                    <div class="icon">
                        <i class="ion ion-calendar"></i>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <!-- small box -->
                <div class="small-box sip-kpi sip-kpi--info">
                    <div class="inner">
                        <h3>{{ $kpi['active_units'] ?? '-' }}<sup class="sip-kpi-unit"> unit</sup></h3>
                        <p title="Dihitung dari rentang tanggal pada filter di atas">Total Unit Aktif (Periode)</p>
                        @if (Route::has("unit.index"))
                            <a class="sip-kpi-link" href="{{ route("unit.index") }}">Lihat unit</a>
                        @endif
                    </div>
                    <div class="icon">
                        <i class="ion ion-home"></i>
                    </div>
                </div>
            </div>

            <div class="col-lg-3 col-6">
                <!-- small box -->
                <div class="small-box sip-kpi sip-kpi--action">
                    <div class="inner">
                        <h3>{{ $kpi['active_coaches'] ?? '-' }}<sup class="sip-kpi-unit"> orang</sup></h3>
                        <p title="Dihitung dari rentang tanggal pada filter di atas">Total Pelatih Aktif (Periode)</p>
                        @if (Route::has("coach.index"))
                            <a class="sip-kpi-link" href="{{ route("coach.index") }}">Lihat pelatih</a>
                        @endif
                    </div>
                    <div class="icon">
                        <i class="ion ion-person"></i>
                    </div>
                </div>
            </div>
        </div>

        {{-- 8 Cards: Top 10 (tabbed) --}}
        <div class="d-flex justify-content-between align-items-center mb-3">
            <ul class="nav nav-tabs" id="dashboardTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="absensi-tab" data-toggle="tab" data-target="#absensi" type="button" role="tab" aria-controls="absensi" aria-selected="true">Absensi</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="kontribusi-tab" data-toggle="tab" data-target="#kontribusi" type="button" role="tab" aria-controls="kontribusi" aria-selected="false">Kontribusi</button>
                </li>
            </ul>
            <button type="button" class="btn btn-success btn-sm" id="exportTabBtn">
                <i class="fa fa-download"></i> Ekspor Gambar
            </button>
        </div>

        <div class="tab-content" id="dashboardTabsContent">
            <div class="tab-pane fade show active" id="absensi" role="tabpanel" aria-labelledby="absensi-tab">
                <div class="row">

                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-info d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="font-weight-bold">Rata-rata Anggota Unit Per Bulan (6 Bulan Terakhir)</div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="unitMembersChart" role="img" aria-label="Grafik: Rata-rata Anggota Unit Per Bulan (6 Bulan Terakhir)"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 1) Top 10 pelatih hadir di unit --}}
                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-success d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="font-weight-bold">Top 10 Pelatih — Hadir di Unit</div>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 Pelatih — Hadir di Unit">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Nama Pelatih</th>
                                                <th class="text-center">Hadir</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topCoachesUnit ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">{{ $row->hadir_unit }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 2) Top 10 pelatih hadir di Almaka --}}
                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-success d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="font-weight-bold">Top 10 Pelatih — Hadir di Almaka</div>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 Pelatih — Hadir di Almaka">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Nama Pelatih</th>
                                                <th class="text-center">Hadir</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topCoachesAlmaka ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">{{ $row->hadir_almaka }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-success d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="font-weight-bold">Top 10 Asisten Pelatih — Hadir di Unit</div>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 Asisten Pelatih — Hadir di Unit">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Nama Pelatih</th>
                                                <th class="text-center">Hadir</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topAssCoachesUnit ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">{{ $row->hadir_unit }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 2) Top 10 pelatih hadir di Almaka --}}
                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-success d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="font-weight-bold">Top 10 AsistenPelatih — Hadir di Almaka</div>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 AsistenPelatih — Hadir di Almaka">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Nama Pelatih</th>
                                                <th class="text-center">Hadir</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topAssCoachesAlmaka ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">{{ $row->hadir_almaka }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 3) Top 10 unit paling banyak pelatih --}}
                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-primary d-flex justify-content-between align-items-center">
                                <div class="font-weight-bold">Top 10 Unit — Pelatih Terbanyak</div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 Unit — Pelatih Terbanyak">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Unit</th>
                                                <th class="text-center">Total Pelatih</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topUnitsMostCoaches ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">{{ $row->total_coach }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 4) Top 10 unit paling sedikit pelatih --}}
                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-warning d-flex justify-content-between align-items-center">
                                <div class="font-weight-bold">Top 10 Unit — Pelatih Tersedikit</div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 Unit — Pelatih Tersedikit">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Unit</th>
                                                <th class="text-center">Total Pelatih</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topUnitsLeastCoaches ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">{{ $row->total_coach }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 5) Top 10 unit anggota terbanyak --}}
                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-primary d-flex justify-content-between align-items-center">
                                <div class="font-weight-bold">Top 10 Unit — Anggota Terbanyak (Rata-rata)</div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 Unit — Anggota Terbanyak (Rata-rata)">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Unit</th>
                                                <th class="text-center">Total Anggota</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topUnitsMostMembersAvg ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">
                                                        {{ number_format(floor($row->avg_peserta), 0) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 6) Top 10 unit anggota tersedikit --}}
                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-warning d-flex justify-content-between align-items-center">
                                <div class="font-weight-bold">Top 10 Unit — Anggota Tersedikit (Rata-rata)</div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 Unit — Anggota Tersedikit (Rata-rata)">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Unit</th>
                                                <th class="text-center">Total Anggota</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topUnitsLeastMembers ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">{{ number_format(floor($row->avg_peserta), 0) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 7) Top 10 unit paling sering latihan --}}
                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-primary d-flex justify-content-between align-items-center">
                                <div class="font-weight-bold">Top 10 Unit — Paling Sering Latihan</div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 Unit — Paling Sering Latihan">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Unit</th>
                                                <th class="text-center">Total Latihan</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topUnitsMostTraining ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">{{ $row->total_latihan }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 8) Top 10 unit paling banyak liburnya --}}
                    <div class="col-12 col-lg-3">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-warning d-flex justify-content-between align-items-center">
                                <div class="font-weight-bold">Top 10 Unit — Paling Sering Libur</div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 10 Unit — Paling Sering Libur">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:56px;">No</th>
                                                <th>Unit</th>
                                                <th class="text-center">Total Libur</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($topUnitsMostNoTraining ?? [] as $i => $row)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td class="text-truncate" style="max-width: 280px;">{{ $row->name }}</td>
                                                    <td class="text-center font-weight-bold">{{ $row->total_tidak_latihan }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="kontribusi" role="tabpanel" aria-labelledby="kontribusi-tab">
                <div class="row">

                    {{-- Monthly Contributions Chart --}}
                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-success d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="font-weight-bold">Kontribusi Bulanan - Pelatih & Komwil (6 Bulan Terakhir)</div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="monthlyContributionsChart" role="img" aria-label="Grafik: Kontribusi Bulanan - Pelatih & Komwil (6 Bulan Terakhir)"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Total Monthly Contributions Chart --}}
                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm h-100">
                            <div class="card-header bg-info d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="font-weight-bold">Total Kontribusi Bulanan (6 Bulan Terakhir)</div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="totalContributionsChart" role="img" aria-label="Grafik: Total Kontribusi Bulanan (6 Bulan Terakhir)"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Average Unit Contribution Dates --}}
                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm">
                            <div class="card-header bg-secondary d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="font-weight-bold">Rata-Rata Tanggal Hitung Kontribusi Per Unit</div>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0" aria-label="Rata-Rata Tanggal Hitung Kontribusi Per Unit">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:50px;">No</th>
                                                <th>Nama Unit</th>
                                                <th style="width:150px;">Rata-Rata</th>
                                                <th style="width:180px;">Tanggal Hitung</th>
                                                <th>Periode {{ $unitAverageContributionDates['periode'] }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($unitAverageContributionDates['data'] ?? [] as $i => $data)
                                                <tr>
                                                    <td>{{ $i + 1 }}</td>
                                                    <td>{{ $data['unit_name'] }}</td>
                                                    <td class="font-weight-bold">Tanggal {{ $data['average_day'] }}</td>
                                                    <td>
                                                        @if($data['display_created_date']!= null)
                                                            {{ $data['display_created_date'] }}
                                                        @else
                                                            @if( $data['comparison_label'] != "Tidak Ada Latihan" )
                                                                <span class="badge badge-danger">Belum Ada Kontribusi</span>
                                                            @endif
                                                        @endif
                                                    </td>
                                                    <td>
                                                        <span class="{{ $data['comparison_class'] }}">
                                                            {{ $data['comparison_label'] }}
                                                        </span>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="5" class="text-center text-muted py-4">Belum ada data pada periode ini kontribusi</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Average Unit Members Monthly Chart --}}
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="row">
                            <div class="card shadow-sm h-100 col-12">
                                <div class="card-header bg-primary d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="font-weight-bold">Top 5 Pelatih — Kontribusi Terbesar</div>
                                    </div>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 5 Pelatih — Kontribusi Terbesar">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width:56px;">No</th>
                                                    <th>Nama Pelatih</th>
                                                    <th class="text-right">Total Kontribusi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse($topContributionGreatestResults ?? [] as $i => $row)
                                                    <tr>
                                                        <td>{{ $i + 1 }}</td>
                                                        <td class="text-truncate" style="max-width: 200px;">{{ $row->nama_pelatih }}</td>
                                                        <td class="text-right font-weight-bold">{{ number_format($row->total_contribution, 0, ',', '.') }}</td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="4" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="card shadow-sm h-100 col-12">
                                <div class="card-header bg-warning d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="font-weight-bold">Top 5 Pelatih — Kontribusi Terendah</div>
                                    </div>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 5 Pelatih — Kontribusi Terendah">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width:56px;">No</th>
                                                    <th>Nama Pelatih</th>
                                                    <th class="text-right">Total Kontribusi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse($topContributionLowestResults ?? [] as $i => $row)
                                                    <tr>
                                                        <td>{{ $i + 1 }}</td>
                                                        <td class="text-truncate" style="max-width: 200px;">{{ $row->nama_pelatih }}</td>
                                                        <td class="text-right font-weight-bold">{{ number_format($row->total_contribution, 0, ',', '.') }}</td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="4" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Top 5 Greatest Contributions --}}
                    <div class="col-12 col-md-6 col-lg-3">
                       <div class="row">
                            <div class="card shadow-sm h-100 col-12">
                                <div class="card-header bg-primary d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="font-weight-bold">Top 5 Asisten Pelatih — Kontribusi Terbesar</div>
                                    </div>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 5 Asisten Pelatih — Kontribusi Terbesar">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width:56px;">No</th>
                                                    <th>Nama Asisten Pelatih</th>
                                                    <th class="text-right">Total Kontribusi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse($topAssistantContributionGreatestResults ?? [] as $i => $row)
                                                    <tr>
                                                        <td>{{ $i + 1 }}</td>
                                                        <td class="text-truncate" style="max-width: 200px;">{{ $row->nama_pelatih }}</td>
                                                        <td class="text-right font-weight-bold">{{ number_format($row->total_contribution, 0, ',', '.') }}</td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="4" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                       </div>
                       <div class="row">
                            <div class="card shadow-sm h-100 col-12">
                                <div class="card-header bg-warning d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="font-weight-bold">Top 5 Asisten Pelatih — Kontribusi Terendah</div>
                                    </div>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0" aria-label="Top 5 Asisten Pelatih — Kontribusi Terendah">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width:56px;">No</th>
                                                    <th>Nama Asisten Pelatih</th>
                                                    <th class="text-right">Total Kontribusi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse($topAssistantContributionLowestResults ?? [] as $i => $row)
                                                    <tr>
                                                        <td>{{ $i + 1 }}</td>
                                                        <td class="text-truncate" style="max-width: 200px;">{{ $row->nama_pelatih }}</td>
                                                        <td class="text-right font-weight-bold">{{ number_format($row->total_contribution, 0, ',', '.') }}</td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="4" class="text-center text-muted py-4">Belum ada data pada periode ini</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                       </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Initialize Unit Members Monthly Chart - ensure chart library is ready
        document.addEventListener('DOMContentLoaded', function() {
            @if(!empty($unitMembersMonthly) && count($unitMembersMonthly) > 0)
                var canvasElement = document.getElementById('unitMembersChart');
                if (canvasElement && typeof Chart !== 'undefined') {
                    var ctx = canvasElement.getContext('2d');
                    var chartData = @json($unitMembersMonthly);
                    
                    var labels = chartData.map(item => {
                        const [year, month] = item.month.split('-');
                        const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                        return monthNames[parseInt(month) - 1] + ' ' + year;
                    });
                    
                    var data = chartData.map(item => parseFloat(item.avg_members).toFixed(2));
                    
                    try {
                        var unitMembersChart = new Chart(ctx, {
                            type: 'line',
                            data: {
                                labels: labels,
                                datasets: [{
                                    label: 'Rata-rata Anggota Unit',
                                    data: data,
                                    borderColor: '#0069d9',
                                    backgroundColor: 'rgba(0, 105, 217, 0.12)',
                                    borderWidth: 2,
                                    fill: true,
                                    tension: 0.4,
                                    pointRadius: 5,
                                    pointBackgroundColor: '#0069d9',
                                    pointBorderColor: '#fff',
                                    pointBorderWidth: 2,
                                    pointHoverRadius: 7
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: {
                                    mode: 'index',
                                    intersect: false
                                },
                                plugins: {
                                    legend: {
                                        display: true,
                                        position: 'top'
                                    },
                                    tooltip: {
                                        enabled: true,
                                        mode: 'index',
                                        intersect: false,
                                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                                        titleColor: '#fff',
                                        bodyColor: '#fff',
                                        callbacks: {
                                            label: function(context) {
                                                let label = context.dataset.label || '';
                                                if (label) {
                                                    label += ': ';
                                                }
                                                const value = parseInt(context.parsed.y);
                                                label += value.toLocaleString('id-ID');
                                                return label;
                                            }
                                        }
                                    }
                                },
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        title: {
                                            display: true,
                                            text: 'Jumlah Anggota'
                                        },
                                        ticks: {
                                            callback: function(value) {
                                                return parseInt(value).toLocaleString('id-ID');
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    } catch(e) {
                        console.error('Chart initialization error:', e);
                    }
                }
            @endif

            // Initialize Monthly Contributions Chart
            @if(!empty($monthlyContributions) && count($monthlyContributions) > 0)
                var monthlyCtx = document.getElementById('monthlyContributionsChart');
                if (monthlyCtx && typeof Chart !== 'undefined') {
                    var monthlyCtxReal = monthlyCtx.getContext('2d');
                    var monthlyData = @json($monthlyContributions);
                    
                    var monthlyLabels = monthlyData.map(item => {
                        const [year, month] = item.month.split('-');
                        const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                        return monthNames[parseInt(month) - 1] + ' ' + year;
                    });
                    
                    var coachData = monthlyData.map(item => parseFloat(item.coach_contribution).toFixed(0));
                    var komwilData = monthlyData.map(item => parseFloat(item.komwil_contribution).toFixed(0));
                    
                    try {
                        var monthlyContributionsChart = new Chart(monthlyCtxReal, {
                            type: 'line',
                            data: {
                                labels: monthlyLabels,
                                datasets: [
                                    {
                                        label: 'Kontribusi Pelatih',
                                        data: coachData,
                                        borderColor: '#1e7e34',
                                        backgroundColor: 'rgba(30, 126, 52, 0.12)',
                                        borderWidth: 2,
                                        fill: true,
                                        tension: 0.4,
                                        pointRadius: 5,
                                        pointBackgroundColor: '#1e7e34',
                                        pointBorderColor: '#fff',
                                        pointBorderWidth: 2,
                                        pointHoverRadius: 7
                                    },
                                    {
                                        label: 'Kontribusi Komwi',
                                        data: komwilData,
                                        borderColor: '#117a8b',
                                        backgroundColor: 'rgba(17, 122, 139, 0.12)',
                                        borderWidth: 2,
                                        fill: true,
                                        tension: 0.4,
                                        pointRadius: 5,
                                        pointBackgroundColor: '#117a8b',
                                        pointBorderColor: '#fff',
                                        pointBorderWidth: 2,
                                        pointHoverRadius: 7
                                    }
                                ]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: {
                                    mode: 'index',
                                    intersect: false
                                },
                                plugins: {
                                    legend: {
                                        display: true,
                                        position: 'top'
                                    },
                                    tooltip: {
                                        enabled: true,
                                        mode: 'index',
                                        intersect: false,
                                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                                        titleColor: '#fff',
                                        bodyColor: '#fff',
                                        callbacks: {
                                            label: function(context) {
                                                let label = context.dataset.label || '';
                                                if (label) {
                                                    label += ': ';
                                                }
                                                const value = parseInt(context.parsed.y);
                                                label += value.toLocaleString('id-ID');
                                                return label;
                                            }
                                        }
                                    }
                                },
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        title: {
                                            display: true,
                                            text: 'Total Kontribusi'
                                        },
                                        ticks: {
                                            callback: function(value) {
                                                return parseInt(value).toLocaleString('id-ID');
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    } catch(e) {
                        console.error('Monthly contributions chart initialization error:', e);
                    }
                }
            @endif

            // Initialize Total Contributions Chart
            @if(!empty($totalMonthlyContributions) && count($totalMonthlyContributions) > 0)
                var totalCtx = document.getElementById('totalContributionsChart');
                if (totalCtx && typeof Chart !== 'undefined') {
                    var totalCtxReal = totalCtx.getContext('2d');
                    var totalData = @json($totalMonthlyContributions);
                    
                    var totalLabels = totalData.map(item => {
                        const [year, month] = item.month.split('-');
                        const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                        return monthNames[parseInt(month) - 1] + ' ' + year;
                    });
                    
                    var totalContributionData = totalData.map(item => parseFloat(item.total_contribution).toFixed(0));
                    
                    try {
                        var totalContributionsChart = new Chart(totalCtxReal, {
                            type: 'line',
                            data: {
                                labels: totalLabels,
                                datasets: [{
                                    label: 'Total Kontribusi',
                                    data: totalContributionData,
                                    borderColor: '#5b4aa8',
                                    backgroundColor: 'rgba(91, 74, 168, 0.12)',
                                    borderWidth: 2,
                                    fill: true,
                                    tension: 0.4,
                                    pointRadius: 5,
                                    pointBackgroundColor: '#5b4aa8',
                                    pointBorderColor: '#fff',
                                    pointBorderWidth: 2,
                                    pointHoverRadius: 7
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: {
                                    mode: 'index',
                                    intersect: false
                                },
                                plugins: {
                                    legend: {
                                        display: true,
                                        position: 'top'
                                    },
                                    tooltip: {
                                        enabled: true,
                                        mode: 'index',
                                        intersect: false,
                                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                                        titleColor: '#fff',
                                        bodyColor: '#fff',
                                        callbacks: {
                                            label: function(context) {
                                                let label = context.dataset.label || '';
                                                if (label) {
                                                    label += ': ';
                                                }
                                                const value = parseInt(context.parsed.y);
                                                label += value.toLocaleString('id-ID');
                                                return label;
                                            }
                                        }
                                    }
                                },
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        title: {
                                            display: true,
                                            text: 'Total Kontribusi'
                                        },
                                        ticks: {
                                            callback: function(value) {
                                                return parseInt(value).toLocaleString('id-ID');
                                            }
                                        }
                                    }
                                }
                            }
                        });
                    } catch(e) {
                        console.error('Total contributions chart initialization error:', e);
                    }
                }
            @endif

            // Export current screen to image
            document.getElementById('exportTabBtn').addEventListener('click', function() {
                const dashboardContent = document.getElementById('dashboardContent');
                if (!dashboardContent) {
                    alert('Dashboard content not found');
                    return;
                }

                const btn = this;
                btn.style.display = 'none';

                // Dynamically load html2canvas
                const script = document.createElement('script');
                script.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js';
                script.onload = function() {
                    // Set fixed width for consistent export
                    const originalWidth = dashboardContent.style.width;
                    const originalOverflow = dashboardContent.style.overflow;
                    const originalMaxWidth = dashboardContent.style.maxWidth;
                    
                    dashboardContent.style.width = '1800px';
                    dashboardContent.style.maxWidth = '1800px';
                    dashboardContent.style.overflow = 'visible';

                    html2canvas(dashboardContent, {
                        allowTaint: true,
                        useCORS: true,
                        scale: 2,
                        logging: false,
                        backgroundColor: '#ffffff',
                        windowWidth: 1800,
                        windowHeight: document.documentElement.scrollHeight
                    }).then(canvas => {
                        // Restore original styles
                        dashboardContent.style.width = originalWidth;
                        dashboardContent.style.maxWidth = originalMaxWidth;
                        dashboardContent.style.overflow = originalOverflow;

                        const link = document.createElement('a');
                        const timestamp = new Date().toLocaleString('id-ID').replace(/[:\s/]/g, '-');
                        link.href = canvas.toDataURL('image/png');
                        link.download = `Dashboard-${timestamp}.png`;
                        link.click();
                        
                        btn.style.display = 'block';
                    }).catch(err => {
                        // Restore original styles on error
                        dashboardContent.style.width = originalWidth;
                        dashboardContent.style.maxWidth = originalMaxWidth;
                        dashboardContent.style.overflow = originalOverflow;

                        console.error('Export error:', err);
                        alert('Failed to export image');
                        btn.style.display = 'block';
                    });
                };
                document.head.appendChild(script);
            });
        });
    </script>
@endsection

