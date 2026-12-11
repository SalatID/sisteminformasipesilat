{{-- Fragment laporan aktivitas latihan per unit.
     Dirender oleh tombol "Export Activity" (rekap kehadiran unit) menjadi PNG.
     Sengaja tanpa layout: CSS di-scope ke .act-sheet agar aman saat disuntik ke halaman lain. --}}
@php
    $monthName = \Carbon\Carbon::create()->month($month)->locale('id')->translatedFormat('F');
    $periodLabel = $monthName . ' ' . $year;
@endphp
<div class="act-sheet" data-unit="{{ $unitName }}" data-period="{{ $periodLabel }}">
    <style>
        .act-sheet {
            width: 1000px;
            box-sizing: border-box;
            font-family: "Source Sans Pro", -apple-system, "Segoe UI", Arial, sans-serif;
            color: #16202d;
            background: #eef1f6;
            padding: 34px;
            line-height: 1.4;
        }
        .act-sheet * { box-sizing: border-box; margin: 0; padding: 0; }
        .act-sheet .act-card {
            background: #fff;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(20, 35, 60, .12);
        }
        .act-sheet .act-head {
            background: linear-gradient(135deg, #0e2a47 0%, #173f68 55%, #1f5c96 100%);
            color: #fff;
            padding: 30px 34px 26px;
            position: relative;
            overflow: hidden;
        }
        .act-sheet .act-head::after {
            content: "";
            position: absolute;
            right: -40px;
            top: -60px;
            width: 220px;
            height: 220px;
            border-radius: 50%;
            background: rgba(255, 255, 255, .06);
        }
        .act-sheet .act-brandrow { display: flex; align-items: center; gap: 14px; margin-bottom: 16px; }
        .act-sheet .act-mark {
            width: 46px; height: 46px; border-radius: 12px;
            background: #d3222a; color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-weight: 800; font-size: 15px; letter-spacing: .5px;
        }
        .act-sheet .act-brand small {
            display: block; font-size: 11.5px; letter-spacing: 2.2px;
            text-transform: uppercase; opacity: .72;
        }
        .act-sheet .act-brand strong { font-size: 14px; font-weight: 600; letter-spacing: .3px; }
        .act-sheet h1 { font-size: 30px; letter-spacing: -.4px; font-weight: 700; color: #fff; }
        .act-sheet .act-sub { margin-top: 6px; font-size: 13.5px; opacity: .85; }
        .act-sheet .act-stats {
            display: flex; gap: 10px; padding: 20px 34px;
            background: #f6f8fc; border-bottom: 1px solid #e6ebf3;
        }
        .act-sheet .act-stat {
            flex: 1; background: #fff; border: 1px solid #e3e9f2;
            border-radius: 12px; padding: 12px 14px;
        }
        .act-sheet .act-stat b { display: block; font-size: 22px; line-height: 1.1; color: #173f68; }
        .act-sheet .act-stat span {
            font-size: 11px; letter-spacing: 1.1px; text-transform: uppercase; color: #7c8aa0;
        }
        .act-sheet .act-body { padding: 22px 34px 8px; }
        .act-sheet .act-sec {
            font-size: 11.5px; letter-spacing: 1.8px; text-transform: uppercase;
            color: #8493a8; font-weight: 700; margin: 6px 0 12px;
        }
        .act-sheet .act-row {
            display: flex; border: 1px solid #e4eaf2; border-radius: 14px;
            overflow: hidden; margin-bottom: 12px; background: #fff;
        }
        .act-sheet .act-row.is-libur { background: #fbfcfe; }
        .act-sheet .act-left {
            width: 150px; flex: 0 0 150px; padding: 16px 14px;
            border-right: 1px solid #edf1f7;
            display: flex; flex-direction: column; justify-content: center;
        }
        .act-sheet .act-dow {
            font-size: 11px; letter-spacing: 1.4px; text-transform: uppercase;
            color: #8a98ad; font-weight: 700;
        }
        .act-sheet .act-dnum { font-size: 26px; font-weight: 700; color: #12263d; line-height: 1.15; }
        .act-sheet .act-dmon { font-size: 12px; color: #5d6c81; }
        .act-sheet .act-badge {
            display: inline-block; margin-top: 9px; font-size: 10.5px; font-weight: 700;
            letter-spacing: .8px; text-transform: uppercase; padding: 4px 9px; border-radius: 20px;
        }
        .act-sheet .act-badge-lat { background: #e6f4ec; color: #1c7a4a; border: 1px solid #c6e6d5; }
        .act-sheet .act-badge-lib { background: #f1eefb; color: #5b4aa8; border: 1px solid #ded7f5; }
        .act-sheet .act-mid {
            flex: 1; min-width: 0; padding: 16px 18px;
            display: flex; flex-direction: column; justify-content: center;
        }
        .act-sheet .act-mid h3 { font-size: 15px; font-weight: 650; color: #16202d; margin-bottom: 4px; }
        .act-sheet .act-meta { font-size: 12.5px; color: #6b7a90; line-height: 1.6; }
        .act-sheet .act-meta b { color: #2a3a4f; font-weight: 600; }
        .act-sheet .act-chips { display: flex; gap: 6px; margin-top: 9px; flex-wrap: wrap; }
        .act-sheet .act-chip {
            font-size: 11px; background: #f2f5fa; border: 1px solid #e4eaf2;
            color: #4f5f75; padding: 3px 8px; border-radius: 7px;
        }
        .act-sheet .act-photos {
            flex: 0 0 268px; width: 268px; min-height: 150px;
            display: flex; gap: 2px;
            background: #0f1a26;
            position: relative;
            overflow: hidden;
        }
        .act-sheet .act-photo {
            flex: 1 1 0; min-width: 0;
            background-color: #0f1a26;
            background-position: center center;
            background-size: cover;
            background-repeat: no-repeat;
        }
        .act-sheet .act-more {
            position: absolute; top: 8px; right: 8px;
            background: rgba(0, 0, 0, .62); color: #fff;
            font-size: 10.5px; font-weight: 700; letter-spacing: .4px;
            padding: 3px 7px; border-radius: 20px;
        }
        .act-sheet .act-photos .act-cap {
            position: absolute; left: 0; right: 0; bottom: 0;
            padding: 7px 10px; font-size: 10.5px; color: #fff;
            background: linear-gradient(transparent, rgba(0, 0, 0, .72));
            letter-spacing: .4px;
        }
        .act-sheet .act-nofoto {
            flex: 0 0 268px; width: 268px;
            display: flex; align-items: center; justify-content: center;
            color: #aab4c4; font-size: 12px; letter-spacing: .6px;
            border-left: 1px dashed #e4eaf2; text-align: center; padding: 0 14px;
        }
        .act-sheet .act-empty {
            border: 1px dashed #d8e0ec; border-radius: 14px; padding: 28px;
            text-align: center; color: #8a98ad; font-size: 13px; margin-bottom: 12px;
        }
        .act-sheet .act-foot {
            display: flex; justify-content: space-between; align-items: center;
            padding: 16px 34px 22px; font-size: 11px; color: #93a0b2;
            border-top: 1px solid #eef2f8; margin-top: 8px;
        }
    </style>

    <div class="act-card">
        <div class="act-head">
            <div class="act-brandrow">
                <div class="act-mark">SMI</div>
                <div class="act-brand">
                    <small>Satria Muda Indonesia</small>
                    <strong>Komwil Jakarta Barat</strong>
                </div>
            </div>
            <h1>Laporan Latihan Bulanan</h1>
            <div class="act-sub">Unit <b>{{ $unitName }}</b> &nbsp;·&nbsp; Periode {{ $periodLabel }}</div>
        </div>

        <div class="act-stats">
            <div class="act-stat"><b>{{ $stats['jadwal'] }}</b><span>Jadwal</span></div>
            <div class="act-stat"><b>{{ $stats['latihan'] }}</b><span>Latihan</span></div>
            <div class="act-stat"><b>{{ $stats['libur'] }}</b><span>Libur</span></div>
            <div class="act-stat"><b>{{ $stats['kehadiran'] }}</b><span>Total Kehadiran</span></div>
        </div>

        <div class="act-body">
            <div class="act-sec">Jadwal &amp; Dokumentasi Latihan</div>

            @forelse ($rows as $row)
                @php
                    $date = $row['date'];
                @endphp
                <div class="act-row {{ $row['is_training'] ? '' : 'is-libur' }}">
                    <div class="act-left">
                        <div class="act-dow">{{ $date->locale('id')->translatedFormat('l') }}</div>
                        <div class="act-dnum">{{ $date->format('d') }}</div>
                        <div class="act-dmon">{{ $date->locale('id')->translatedFormat('F Y') }}</div>
                        <span class="act-badge {{ $row['is_training'] ? 'act-badge-lat' : 'act-badge-lib' }}">{{ $row['status_label'] }}</span>
                    </div>

                    <div class="act-mid">
                        @if ($row['is_training'])
                            <h3>Latihan Rutin</h3>
                            <div class="act-meta">
                                Pelatih: <b>{{ $row['coaches']->isNotEmpty() ? $row['coaches']->implode(', ') : '-' }}</b>
                                &nbsp;·&nbsp; Total hadir <b>{{ $row['new_member'] + $row['old_member'] }}</b> pesilat
                            </div>
                            <div class="act-chips">
                                <span class="act-chip">Anggota baru {{ $row['new_member'] }}</span>
                                <span class="act-chip">Anggota lama {{ $row['old_member'] }}</span>
                            </div>
                        @else
                            <h3>Tidak ada latihan</h3>
                            <div class="act-meta">Jadwal latihan pada tanggal ini ditiadakan.</div>
                        @endif
                    </div>

                    @if (! empty($row['photo_urls']))
                        <div class="act-photos">
                            @foreach ($row['photo_urls'] as $photoUrl)
                                <div class="act-photo" style="background-image: url('{{ $photoUrl }}');"></div>
                            @endforeach
                            @if ($row['photo_count'] > count($row['photo_urls']))
                                <span class="act-more">+{{ $row['photo_count'] - count($row['photo_urls']) }}</span>
                            @endif
                            <div class="act-cap">
                                Dokumentasi latihan · {{ $date->format('d') }} {{ $date->locale('id')->translatedFormat('M') }} {{ $date->format('Y') }}
                                @if ($row['photo_count'] > 1) ({{ $row['photo_count'] }} foto) @endif
                            </div>
                        </div>
                    @elseif ($row['video_count'] > 0)
                        <div class="act-nofoto">dokumentasi video ({{ $row['video_count'] }})</div>
                    @else
                        <div class="act-nofoto">— tanpa dokumentasi —</div>
                    @endif
                </div>
            @empty
                <div class="act-empty">Belum ada data absensi untuk unit ini pada periode {{ $periodLabel }}.</div>
            @endforelse
        </div>

        <div class="act-foot">
            <span>Rekap: {{ $stats['latihan'] }} latihan dilaksanakan · {{ $stats['libur'] }} jadwal ditiadakan</span>
            <span>Dicetak {{ $printedAt->locale('id')->translatedFormat('j F Y') }}</span>
        </div>
    </div>
</div>
