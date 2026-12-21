<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Presentase Kehadiran PJ</title>
    @php
        $monthCount = count($months);
        $isA3 = $monthCount > 6;
        $baseFont = $isA3
            ? ($monthCount <= 12 ? 7.2 : 6)
            : ($monthCount <= 2 ? 9 : ($monthCount <= 4 ? 8 : 7));
        $pad = $monthCount <= 4 ? '2px 3px' : '1.5px 2px';
        $firstLabel = $monthLabels[$months[0]] ?? $startPeriod;
        $lastLabel = $monthLabels[$months[count($months) - 1]] ?? $endPeriod;
        $sortLabel = $sort === 'total_unit' ? 'Total di Unit' : ($sort === 'total_luar' ? 'Total di Luar Unit' : null);
        $metricLabel = $sortMetric === 'persen' ? 'persen' : 'angka';
        $dirLabel = $sortDirection === 'asc' ? 'menaik' : 'menurun';
        $printedText = $printedAt->locale('id')->translatedFormat('d M Y H:i');
    @endphp
    <style>
        @page {
            margin: 18px 20px 26px 20px;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            font-family: 'DejaVu Sans', sans-serif;
            font-size: {{ $baseFont }}px;
            color: #1f2937;
        }
        .titlebar {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
        }
        .titlebar td {
            border: none;
            padding: 0;
            vertical-align: bottom;
        }
        h1 {
            font-size: {{ $baseFont + 4 }}px;
            margin: 0;
            color: #0f5132;
        }
        .periode {
            margin-top: 2px;
            color: #4b5563;
        }
        .printed {
            text-align: right;
            color: #6b7280;
        }
        table.pivot {
            width: 100%;
            border-collapse: collapse;
        }
        table.pivot thead {
            display: table-header-group;
        }
        table.pivot tr {
            page-break-inside: avoid;
        }
        table.pivot th,
        table.pivot td {
            border: 0.5px solid #9ca3af;
            padding: {{ $pad }};
            text-align: center;
            vertical-align: middle;
        }
        table.pivot th.pj-head {
            background-color: #007bff;
            color: #ffffff;
            font-weight: bold;
        }
        table.pivot th.pj-head-total {
            background-color: #198754;
            color: #ffffff;
            font-weight: bold;
        }
        table.pivot th.pj-month {
            background-color: #0b5ed7;
            color: #ffffff;
            font-weight: bold;
        }
        table.pivot th.pj-sub {
            background-color: #e7f0ff;
            color: #0b3d91;
            font-weight: bold;
        }
        table.pivot th.pj-sub-alt {
            background-color: #fff3e0;
            color: #b26a00;
            font-weight: bold;
        }
        table.pivot th.pj-total-head {
            background-color: #e8f5ee;
            color: #0f5132;
            font-weight: bold;
        }
        table.pivot td.unit-name {
            text-align: left;
        }
        .unit-name b {
            color: #111827;
        }
        .pj-name,
        .pj-note {
            color: #6b7280;
            font-size: 0.9em;
        }
        .badge-off {
            color: #6b7280;
            font-size: 0.85em;
        }
        .val-di {
            color: #0d6efd;
        }
        .val-luar {
            color: #b26a00;
        }
        .muted {
            color: #adb5bd;
        }
        .libur {
            display: block;
            color: #8a5a00;
            font-size: 0.85em;
        }
        .bignum {
            display: block;
            font-weight: bold;
            color: #0f5132;
        }
        .pct {
            display: block;
            color: #3d6b55;
            font-size: 0.9em;
        }
        table.pivot tfoot td {
            background-color: #f1f5f9;
            color: #0f5132;
            font-weight: bold;
        }
        .notes {
            margin-top: 6px;
            font-size: 0.88em;
            color: #4b5563;
            line-height: 1.35;
        }
        .notes b {
            color: #1f2937;
        }
        .footer {
            position: fixed;
            bottom: -14px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 0.8em;
            color: #6b7280;
        }
    </style>
</head>
<body>
<table class="titlebar">
    <tr>
        <td>
            <h1>Data Presentase Kehadiran PJ</h1>
            <div class="periode">
                Periode: {{ $firstLabel }} &ndash; {{ $lastLabel }}
                @if ($sortLabel)
                    &middot; Urutan: {{ $sortLabel }} ({{ $metricLabel }}) {{ $dirLabel }}
                @endif
            </div>
        </td>
        <td class="printed">Dicetak: {{ $printedText }}</td>
    </tr>
</table>

<table class="pivot">
    <thead>
        <tr>
            <th class="pj-head" rowspan="3" style="width: 16px;">No</th>
            <th class="pj-head" rowspan="3">Nama Unit / PJ</th>
            @if ($monthCount > 0)
                <th class="pj-head" colspan="{{ $monthCount * 2 }}">Bulan</th>
            @endif
            <th class="pj-head-total" colspan="2">Total Kehadiran PJ (Periode)</th>
        </tr>
        <tr>
            @foreach ($months as $month)
                <th class="pj-month" colspan="2">{{ $monthLabels[$month] }}</th>
            @endforeach
            <th class="pj-total-head" rowspan="2">Total di Unit</th>
            <th class="pj-total-head" rowspan="2">Total di Luar Unit</th>
        </tr>
        <tr>
            @foreach ($months as $month)
                <th class="pj-sub">Di Unit</th>
                <th class="pj-sub pj-sub-alt">Di Luar Unit</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($units as $unit)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td class="unit-name">
                    <b>{{ $unit['unit_name'] }}</b>@if (!$unit['unit_active'])
                        <span class="badge-off">(Nonaktif)</span>
                    @endif
                    <div class="pj-name">
                        PJ: {{ $unit['pj_name'] }}@if (!empty($unit['pj_note']))
                            <span class="pj-note">({{ $unit['pj_note'] }})</span>
                        @endif
                    </div>
                </td>
                @foreach ($months as $month)
                    @php $cell = $unit['months'][$month] ?? null; @endphp
                    @if ($cell === null)
                        <td colspan="2" class="muted">&ndash;</td>
                    @else
                        <td>
                            @if ($cell['total_latihan'] > 0)
                                <span class="val-di"><b>{{ $cell['hadir_pj'] }}</b>/{{ $cell['total_latihan'] }}</span>
                            @else
                                <span class="muted">&ndash;</span>
                            @endif
                            @if ($cell['total_libur'] > 0)
                                <span class="libur">libur {{ $cell['total_libur'] }}&times;</span>
                            @endif
                        </td>
                        <td>
                            @if ($cell['total_latihan'] > 0)
                                <span class="val-luar"><b>{{ $cell['hadir_pj_luar'] }}</b>/{{ $cell['total_latihan'] }}</span>
                            @elseif ($cell['hadir_pj_luar'] > 0)
                                <span class="val-luar"><b>{{ $cell['hadir_pj_luar'] }}</b></span>
                            @else
                                <span class="muted">&ndash;</span>
                            @endif
                            @if ($cell['total_libur'] > 0)
                                <span class="libur">libur {{ $cell['total_libur'] }}&times;</span>
                            @endif
                        </td>
                    @endif
                @endforeach
                <td>
                    @if ($unit['totals']['total_latihan'] > 0)
                        <span class="val-di"><b>{{ $unit['totals']['hadir_pj'] }}</b>/{{ $unit['totals']['total_latihan'] }}</span>
                    @elseif ($unit['totals']['hadir_pj'] > 0)
                        <span class="val-di"><b>{{ $unit['totals']['hadir_pj'] }}</b></span>
                    @else
                        <span class="muted">&ndash;</span>
                    @endif
                    <span class="pct">{{ $unit['totals']['kehadiran_pct'] !== null ? $unit['totals']['kehadiran_pct'] . '%' : '-' }}</span>
                </td>
                <td>
                    @if ($unit['totals']['total_latihan'] > 0)
                        <span class="val-luar"><b>{{ $unit['totals']['hadir_pj_luar'] }}</b>/{{ $unit['totals']['total_latihan'] }}</span>
                    @elseif ($unit['totals']['hadir_pj_luar'] > 0)
                        <span class="val-luar"><b>{{ $unit['totals']['hadir_pj_luar'] }}</b></span>
                    @else
                        <span class="muted">&ndash;</span>
                    @endif
                    <span class="pct">{{ $unit['totals']['porsi_luar_pct'] !== null ? $unit['totals']['porsi_luar_pct'] . '%' : '-' }}</span>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ 4 + $monthCount * 2 }}" class="muted">Tidak ada unit pada periode yang dipilih</td>
            </tr>
        @endforelse
    </tbody>
    @if (count($units) > 0 && $monthCount > 0)
        <tfoot>
            <tr>
                <td></td>
                <td class="unit-name"><b>Total semua unit</b></td>
                @foreach ($months as $month)
                    <td>{{ $summary['months'][$month]['hadir_pj'] }}</td>
                    <td>{{ $summary['months'][$month]['hadir_pj_luar'] }}</td>
                @endforeach
                <td>{{ $summary['hadir_pj'] }}</td>
                <td>{{ $summary['hadir_pj_luar'] }}</td>
            </tr>
        </tfoot>
    @endif
</table>

<div class="notes">
    <b>Keterangan:</b><br>
    &bull; <b>Di Unit</b> = PJ hadir di unitnya sendiri; <b>Di Luar Unit</b> = PJ hadir pada sesi latihan saat dia bukan PJ yang bertugas pada tanggal sesi itu (kehadiran di unit yang juga ia pimpin tidak dihitung luar).<br>
    &bull; Format sel bulan <b>hadir/total latihan</b> (contoh 3/4); <b>libur N&times;</b> = hari libur tercatat dan tidak dihitung; <b>&ndash;</b> = belum ada latihan di unit itu bulan tersebut atau bukan bulan tugas PJ baris tsb.<br>
    &bull; <b>Total di Unit</b>: format <b>kehadiran/total latihan</b> (total latihan unit sepanjang periode); persentase = kehadiran di unit / total latihan unit.<br>
    &bull; <b>Total di Luar Unit</b>: format <b>kehadiran/total latihan</b>; persentase = kehadiran di luar unit / seluruh kehadiran PJ.<br>
    &bull; PJ yang bertugas ditentukan per tanggal sesi dari riwayat PJ unit; bila PJ berganti di dalam periode, baris unit dipecah per PJ.<br>
    &bull; Unit KALIDERES (latihan gabungan) tidak ditampilkan dan sesinya tidak dihitung di mana pun. PJ yang memegang beberapa unit dihitung pada tiap baris unitnya untuk Di Unit; baris Total di Luar Unit menjumlah unik per PJ.<br>
    &bull; Baris Total = jumlah nilai tiap kolom dari semua unit (PJ yang memegang beberapa unit dihitung pada tiap unitnya).
</div>

<div class="footer">Presentase Kehadiran PJ &middot; {{ $firstLabel }} &ndash; {{ $lastLabel }}</div>
</body>
</html>
