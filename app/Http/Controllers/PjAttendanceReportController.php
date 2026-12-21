<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Coach;
use App\Models\UnitPjHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Laporan persentase kehadiran PJ (penanggung jawab unit) per unit per bulan.
 *
 * Rencana & keputusan: `docs/rencana-implementasi-persentase-kehadiran-pj.md`.
 *
 * - PJ yang bertugas ditentukan per TANGGAL SESI dari riwayat `unit_pj_histories`
 *   (Rev 4). Unit tanpa riwayat memakai `units.pj_id` untuk semua tanggal.
 * - "Total latihan" = jumlah sesi `attendances` berstatus `training` pada unit &
 *   bulan itu. Numerator "Di Unit" = sesi latihan yang PJ bertugas pada tanggal
 *   sesi tsb hadir. Baris libur (non-training) tidak dihitung.
 * - Bila PJ berganti di dalam rentang laporan, baris unit dipecah per PJ.
 * - Murni baca; tidak ada perubahan data.
 */
class PjAttendanceReportController extends Controller
{
    private const PERMISSION = 'report-pj-attendance_list';

    /** Batas rentang bulan per tampilan agar tabel (unit x bulan) tetap ringan. */
    private const MAX_RANGE_MONTHS = 24;

    /** Kunci query `sort` => field totals per metrik pengurutan (angka | persen). */
    private const SORT_KEYS = [
        'total_unit' => ['angka' => 'hadir_pj', 'persen' => 'kehadiran_pct'],
        'total_luar' => ['angka' => 'hadir_pj_luar', 'persen' => 'porsi_luar_pct'],
    ];

    private const SORT_METRICS = ['angka', 'persen'];

    /**
     * Unit yang tidak dihitung di laporan ini (tidak tampil sebagai baris dan
     * sesinya tidak masuk hitungan kehadiran/luar) — KALIDERES adalah unit
     * latihan gabungan (Almaka).
     */
    public const EXCLUDED_UNIT_IDS = [
        'a0cc1baa-2345-4c29-b2e9-5cb47b770f2b',
    ];

    public function index(Request $request)
    {
        $this->authorizeReport();

        [$startPeriod, $endPeriod] = $this->resolvePeriod($request);
        [$sortKey, $sortDirection, $sortMetric] = $this->resolveSort($request);

        $report = $this->buildReport($startPeriod, $endPeriod, $sortKey, $sortDirection, $sortMetric);

        return view('pages.admin.attendance.report.pj-attendance-percentage', [
            'units' => $report['units'],
            'months' => $report['months'],
            'monthLabels' => $report['month_labels'],
            'summary' => $report['summary'],
            'startPeriod' => $startPeriod,
            'endPeriod' => $endPeriod,
            'hasUnits' => count($report['units']) > 0,
            'sort' => $sortKey,
            'sortDirection' => $sortDirection,
            'sortMetric' => $sortMetric,
        ]);
    }

    /**
     * Export tabel ringkasan (format pivot bulanan) ke file Markdown (.md).
     */
    public function exportMarkdown(Request $request)
    {
        $this->authorizeReport();

        [$startPeriod, $endPeriod] = $this->resolvePeriod($request);
        [$sortKey, $sortDirection, $sortMetric] = $this->resolveSort($request);

        $report = $this->buildReport($startPeriod, $endPeriod, $sortKey, $sortDirection, $sortMetric);
        $markdown = $this->reportToMarkdown($report, $startPeriod, $endPeriod);

        $filename = 'Presentase_Kehadiran_PJ_' . $startPeriod . '_' . $endPeriod . '.md';

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Export tabel ringkasan ke file PDF (A4 landscape, dompdf).
     */
    public function exportPdf(Request $request)
    {
        $this->authorizeReport();

        [$startPeriod, $endPeriod] = $this->resolvePeriod($request);
        [$sortKey, $sortDirection, $sortMetric] = $this->resolveSort($request);

        $report = $this->buildReport($startPeriod, $endPeriod, $sortKey, $sortDirection, $sortMetric);

        $pdf = Pdf::loadView('pages.admin.attendance.report.pdf.pj-attendance-percentage-pdf', [
            'units' => $report['units'],
            'months' => $report['months'],
            'monthLabels' => $report['month_labels'],
            'summary' => $report['summary'],
            'startPeriod' => $startPeriod,
            'endPeriod' => $endPeriod,
            'sort' => $sortKey,
            'sortDirection' => $sortDirection,
            'sortMetric' => $sortMetric,
            'printedAt' => Carbon::now(),
        ]);
        $pdf->setPaper(count($report['months']) > 6 ? 'A3' : 'A4', 'landscape');

        $filename = 'Presentase_Kehadiran_PJ_' . $startPeriod . '_' . $endPeriod . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * @return array{0: ?string, 1: string, 2: string} [sort_key, direction, metric]
     */
    private function resolveSort(Request $request): array
    {
        $sort = (string) $request->get('sort', '');
        $sortKey = array_key_exists($sort, self::SORT_KEYS) ? $sort : null;
        $direction = strtolower((string) $request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $metric = (string) $request->get('metric', 'angka');
        $metric = in_array($metric, self::SORT_METRICS, true) ? $metric : 'angka';

        return [$sortKey, $direction, $metric];
    }

    /**
     * @return array{0: string, 1: string} [start_period, end_period]
     *
     * @throws ValidationException
     */
    private function resolvePeriod(Request $request): array
    {
        $defaultPeriod = Carbon::now()->format('Y-m');
        $startPeriod = (string) $request->get('start_period', $defaultPeriod);
        $endPeriod = (string) $request->get('end_period', $defaultPeriod);

        $this->validatePeriod($startPeriod, $endPeriod);

        return [$startPeriod, $endPeriod];
    }

    /**
     * Susun data laporan pivot: satu baris per (unit, PJ yang bertugas pada rentang),
     * satu sel (Di Unit + Di Luar Unit) per bulan, plus total periode per baris.
     *
     * @return array{months: array<int, string>, month_labels: array<string, string>, units: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    private function buildReport(string $startPeriod, string $endPeriod, ?string $sortKey = null, string $sortDirection = 'desc', string $sortMetric = 'angka'): array
    {
        $start = Carbon::createFromFormat('Y-m', $startPeriod)->startOfMonth();
        $end = Carbon::createFromFormat('Y-m', $endPeriod)->startOfMonth()->endOfMonth();

        $months = $this->periodsInRange($startPeriod, $endPeriod);

        $monthLabels = [];
        foreach ($months as $month) {
            $monthLabels[$month] = Carbon::createFromFormat('Y-m', $month)->locale('id')->translatedFormat('F Y');
        }

        $units = $this->reportUnits();
        $unitIds = $units->pluck('id')->values()->all();
        $episodesByUnit = UnitPjHistory::episodesByUnit($unitIds);

        $stats = $this->sessionStats($units, $start, $end, $episodesByUnit);

        // Episode PJ yang ditampilkan per unit pada rentang ini.
        $displayEpisodes = [];
        $allPjIds = [];

        foreach ($units as $unit) {
            $episodes = $episodesByUnit[$unit->id] ?? collect();

            if ($episodes->isEmpty()) {
                $list = [['pj_id' => $unit->pj_id, 'from' => null, 'to' => null]];
            } else {
                $list = UnitPjHistory::episodesForRange($episodes, $start, $end)
                    ->map(fn (UnitPjHistory $episode) => [
                        'pj_id' => $episode->pj_id,
                        'from' => $episode->effective_from->toDateString(),
                        'to' => $episode->effective_to?->toDateString(),
                    ])
                    ->values()
                    ->all();
            }

            foreach ($list as &$episode) {
                if ($episode['pj_id'] !== null) {
                    $allPjIds[$episode['pj_id']] = true;
                }

                $notes = [];
                if ($episode['from'] !== null && $episode['from'] > $start->toDateString()) {
                    $notes[] = 'sejak ' . Carbon::parse($episode['from'])->locale('id')->translatedFormat('d M Y');
                }
                if ($episode['to'] !== null && $episode['to'] < $end->toDateString()) {
                    $notes[] = 's.d. ' . Carbon::parse($episode['to'])->locale('id')->translatedFormat('d M Y');
                }
                $episode['note'] = implode(' · ', $notes) ?: null;
            }
            unset($episode);

            $displayEpisodes[$unit->id] = $list;
        }

        $pjNames = $allPjIds === []
            ? collect()
            : Coach::whereIn('id', array_keys($allPjIds))->pluck('name', 'id');

        $summary = ['months' => [], 'hadir_pj' => 0, 'hadir_pj_luar' => 0];
        foreach ($months as $month) {
            $summary['months'][$month] = ['hadir_pj' => 0, 'hadir_pj_luar' => 0];
        }

        $unitRows = [];

        foreach ($units as $unit) {
            foreach ($displayEpisodes[$unit->id] as $episode) {
                $pjId = $episode['pj_id'];
                $monthCells = [];
                $sumH = 0;
                $sumL = 0;
                $sumT = 0;
                $sumLib = 0;

                foreach ($months as $month) {
                    $monthStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
                    $monthEnd = $monthStart->copy()->endOfMonth();

                    $covers = $episode['from'] === null
                        || ($episode['from'] <= $monthEnd->toDateString()
                            && ($episode['to'] === null || $episode['to'] >= $monthStart->toDateString()));

                    if (! $covers) {
                        $monthCells[$month] = null;

                        continue;
                    }

                    $owned = $pjId === null ? 0 : (int) ($stats['owned_total'][$unit->id][$month][$pjId] ?? 0);
                    $hadir = $pjId === null ? 0 : (int) ($stats['owned_hadir'][$unit->id][$month][$pjId] ?? 0);
                    $libur = $pjId === null ? 0 : (int) ($stats['owned_libur'][$unit->id][$month][$pjId] ?? 0);

                    // Opsi A: luar = sesi latihan di mana PJ hadir dan dia BUKAN PJ yang
                    // bertugas pada tanggal sesi itu (KALIDERES tidak dihitung).
                    $luar = $pjId === null ? 0 : (int) ($stats['coach_month_luar'][$pjId][$month] ?? 0);

                    $sumH += $hadir;
                    $sumL += $luar;
                    $sumT += $owned;
                    $sumLib += $libur;

                    $summary['months'][$month]['hadir_pj'] += $hadir;
                    $summary['hadir_pj'] += $hadir;

                    $monthCells[$month] = [
                        'total_latihan' => $owned,
                        'hadir_pj' => $hadir,
                        'hadir_pj_luar' => $luar,
                        'total_libur' => $libur,
                        'persentase' => $owned > 0
                            ? (int) round($hadir / $owned * 100)
                            : null,
                    ];
                }

                $allTotal = $sumH + $sumL;

                $unitRows[] = [
                    'unit_id' => $unit->id,
                    'unit_name' => trim((string) $unit->name),
                    'unit_active' => (bool) $unit->is_active,
                    'pj_id' => $pjId,
                    'pj_name' => $pjId ? ($pjNames[$pjId] ?? '-') : '-',
                    'pj_note' => $episode['note'],
                    'episode_from' => $episode['from'] ?? '',
                    'months' => $monthCells,
                    'totals' => [
                        'total_latihan' => $sumT,
                        'hadir_pj' => $sumH,
                        'hadir_pj_luar' => $sumL,
                        'total_libur' => $sumLib,
                        // % kehadiran PJ di unitnya (di unit / total latihan)
                        'kehadiran_pct' => $sumT > 0 ? (int) round($sumH / $sumT * 100) : null,
                        // % porsi kehadiran PJ yang terjadi di luar unit (luar / semua kehadiran PJ)
                        'porsi_luar_pct' => $allTotal > 0 ? (int) round($sumL / $allTotal * 100) : null,
                    ],
                ];
            }
        }

        // Footer kolom luar: unik per PJ per bulan (PJ yang memegang beberapa unit
        // tidak dihitung berulang di tiap baris unitnya).
        foreach (array_keys($allPjIds) as $pjKey) {
            foreach ($months as $month) {
                $n = (int) ($stats['coach_month_luar'][$pjKey][$month] ?? 0);
                $summary['months'][$month]['hadir_pj_luar'] += $n;
                $summary['hadir_pj_luar'] += $n;
            }
        }

        if ($sortKey !== null && array_key_exists($sortKey, self::SORT_KEYS)) {
            $metric = array_key_exists($sortMetric, self::SORT_KEYS[$sortKey]) ? $sortMetric : 'angka';
            $field = self::SORT_KEYS[$sortKey][$metric];

            usort($unitRows, function (array $a, array $b) use ($field, $sortDirection): int {
                $aVal = $a['totals'][$field] ?? null;
                $bVal = $b['totals'][$field] ?? null;

                // Nilai kosong (persentase tanpa penyebut) selalu diletakkan di bawah.
                if ($aVal === null || $bVal === null) {
                    if ($aVal === null && $bVal !== null) {
                        return 1;
                    }
                    if ($aVal !== null && $bVal === null) {
                        return -1;
                    }
                }

                $cmp = $aVal <=> $bVal;

                if ($cmp === 0) {
                    $nameCmp = strcasecmp($a['unit_name'], $b['unit_name']);

                    if ($nameCmp !== 0) {
                        return $nameCmp;
                    }

                    return strcmp((string) $a['episode_from'], (string) $b['episode_from']);
                }

                return $sortDirection === 'asc' ? $cmp : -$cmp;
            });
        }

        return [
            'months' => $months,
            'month_labels' => $monthLabels,
            'units' => $unitRows,
            'summary' => $summary,
        ];
    }

    /**
     * Statistik per sesi: siapa PJ yang bertugas pada tiap sesi & kehadiran per coach.
     *
     * @param  array<string, Collection<int, UnitPjHistory>>  $episodesByUnit
     * @return array<string, array<string, mixed>>
     */
    private function sessionStats(Collection $units, Carbon $start, Carbon $end, array $episodesByUnit): array
    {
        $stats = [
            'owned_total' => [],
            'owned_hadir' => [],
            'owned_libur' => [],
            'coach_month_luar' => [],
        ];

        $unitIds = $units->pluck('id')->values()->all();

        if ($unitIds === []) {
            return $stats;
        }

        $placeholders = implode(',', array_fill(0, count($unitIds), '?'));
        $bindings = array_merge([$start->toDateString(), $end->toDateString()], $unitIds);

        $sessions = DB::select("
            SELECT a.id, a.unit_id, a.attendance_date, a.attendance_status
            FROM attendances a
            WHERE a.deleted_at IS NULL
              AND a.attendance_date BETWEEN ? AND ?
              AND a.unit_id IN ($placeholders)
        ", $bindings);

        $detailRows = DB::select("
            SELECT ad.attendance_id, ad.coach_id
            FROM attendance_details ad
            JOIN attendances a ON a.id = ad.attendance_id
            WHERE ad.deleted_at IS NULL
              AND a.deleted_at IS NULL
              AND a.attendance_date BETWEEN ? AND ?
              AND a.unit_id IN ($placeholders)
        ", $bindings);

        $present = [];
        foreach ($detailRows as $detail) {
            $present[$detail->attendance_id][$detail->coach_id] = true;
        }

        $unitsById = $units->keyBy('id');

        foreach ($sessions as $session) {
            $date = Carbon::parse($session->attendance_date);
            $month = $date->format('Y-m');
            $unitId = $session->unit_id;

            $episodes = $episodesByUnit[$unitId] ?? null;
            $onDuty = ($episodes !== null && $episodes->isNotEmpty())
                ? UnitPjHistory::pjIdAt($episodes, $date)
                : ($unitsById[$unitId]->pj_id ?? null);

            if ($session->attendance_status === 'training') {
                if ($onDuty !== null) {
                    $stats['owned_total'][$unitId][$month][$onDuty] = ($stats['owned_total'][$unitId][$month][$onDuty] ?? 0) + 1;

                    if (! empty($present[$session->id][$onDuty])) {
                        $stats['owned_hadir'][$unitId][$month][$onDuty] = ($stats['owned_hadir'][$unitId][$month][$onDuty] ?? 0) + 1;
                    }
                }

                foreach (array_keys($present[$session->id] ?? []) as $coachId) {
                    // Opsi A: hanya kehadiran pada sesi di mana dia bukan PJ bertugas.
                    if ($coachId !== $onDuty) {
                        $stats['coach_month_luar'][$coachId][$month] = ($stats['coach_month_luar'][$coachId][$month] ?? 0) + 1;
                    }
                }
            } elseif ($onDuty !== null) {
                $stats['owned_libur'][$unitId][$month][$onDuty] = ($stats['owned_libur'][$unitId][$month][$onDuty] ?? 0) + 1;
            }
        }

        return $stats;
    }

    /**
     * @param  array{months: array<int, string>, month_labels: array<string, string>, units: array<int, array<string, mixed>>, summary: array<string, mixed>}  $report
     */
    private function reportToMarkdown(array $report, string $startPeriod, string $endPeriod): string
    {
        $months = $report['months'];
        $labels = $report['month_labels'];

        $header = ['No', 'Nama Unit', 'PJ'];
        foreach ($months as $month) {
            $header[] = $labels[$month] . ' - Di Unit';
            $header[] = $labels[$month] . ' - Di Luar Unit';
        }
        $header[] = 'Total di Unit';
        $header[] = 'Total di Luar Unit';

        $lines = [];
        $lines[] = '# Presentase Kehadiran PJ per Unit';
        $lines[] = '';
        $lines[] = 'Periode: ' . ($labels[$months[0]] ?? $startPeriod) . ' - ' . ($labels[$months[count($months) - 1]] ?? $endPeriod);
        $lines[] = '';
        $lines[] = '| ' . implode(' | ', $header) . ' |';
        $lines[] = '|' . implode('|', array_map(fn ($column) => $column === 'No' ? '---:' : '---', $header)) . '|';

        $esc = fn (string $text): string => str_replace('|', '\\|', $text);

        foreach ($report['units'] as $i => $unit) {
            $pjLabel = $esc($unit['pj_name']);
            if (! empty($unit['pj_note'])) {
                $pjLabel .= ' (' . $esc($unit['pj_note']) . ')';
            }

            $row = [$i + 1, $esc($unit['unit_name']) . ($unit['unit_active'] ? '' : ' (Nonaktif)'), $pjLabel];

            foreach ($months as $month) {
                $cell = $unit['months'][$month];
                $row[] = $this->markdownMonthCell($cell['hadir_pj'] ?? 0, $cell);
                $row[] = $this->markdownMonthCell($cell['hadir_pj_luar'] ?? 0, $cell);
            }

            $row[] = $this->markdownTotalCell(
                $unit['totals']['hadir_pj'],
                $unit['totals']['total_latihan'],
                $unit['totals']['kehadiran_pct'],
            );
            $row[] = $this->markdownTotalCell(
                $unit['totals']['hadir_pj_luar'],
                $unit['totals']['hadir_pj'] + $unit['totals']['hadir_pj_luar'],
                $unit['totals']['porsi_luar_pct'],
            );

            $lines[] = '| ' . implode(' | ', $row) . ' |';
        }

        if ($report['units'] !== []) {
            $foot = ['', '**Total semua unit**', ''];
            foreach ($months as $month) {
                $foot[] = (string) $report['summary']['months'][$month]['hadir_pj'];
                $foot[] = (string) $report['summary']['months'][$month]['hadir_pj_luar'];
            }
            $foot[] = (string) $report['summary']['hadir_pj'];
            $foot[] = (string) $report['summary']['hadir_pj_luar'];
            $lines[] = '| ' . implode(' | ', $foot) . ' |';
        }

        $lines[] = '';
        $lines[] = '## Keterangan';
        $lines[] = '';
        $lines[] = '- **Di Unit** = PJ hadir di unitnya sendiri; **Di Luar Unit** = PJ hadir pada sesi latihan saat dia bukan PJ yang bertugas pada tanggal sesi itu (kehadiran di unit yang juga ia pimpin tidak dihitung luar).';
        $lines[] = '- Format sel bulan `hadir/total latihan` (contoh `3/4`); `(libur N kali)` = hari libur tercatat dan tidak dihitung; `-` = belum ada latihan di unit itu bulan tersebut atau bukan bulan tugas PJ baris tsb.';
        $lines[] = '- **Total di Unit**: format `kehadiran/total latihan` (total latihan unit sepanjang periode); persentase = kehadiran di unit / total latihan unit.';
        $lines[] = '- **Total di Luar Unit**: format `kehadiran di luar/total kehadiran PJ` (kehadiran PJ di unit + di luar); persentase = kehadiran di luar unit / seluruh kehadiran PJ.';
        $lines[] = '- PJ yang bertugas ditentukan per tanggal sesi dari riwayat PJ unit; bila PJ berganti di dalam periode, baris unit dipecah per PJ.';
        $lines[] = '- Unit KALIDERES (latihan gabungan) tidak ditampilkan dan sesinya tidak dihitung di mana pun.';
        $lines[] = '- PJ yang memegang beberapa unit dihitung pada tiap baris unitnya untuk Di Unit; baris Total di Luar Unit menjumlah unik per PJ.';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>|null  $cell
     */
    private function markdownMonthCell(int $value, ?array $cell): string
    {
        if ($cell === null) {
            return '-';
        }

        if ($cell['total_latihan'] <= 0) {
            $text = $value > 0 ? (string) $value : '-';
        } else {
            $text = $value . '/' . $cell['total_latihan'];
        }

        if ($cell['total_libur'] > 0) {
            $text .= ' (libur ' . $cell['total_libur'] . ' kali)';
        }

        return $text;
    }

    /**
     * Sel total untuk Export MD: `kehadiran/total latihan` (+ persen di belakang),
     * atau jumlah kehadiran saja bila total latihan 0, atau `-` bila tidak ada data.
     */
    private function markdownTotalCell(int $hadir, int $totalLatihan, ?int $pct): string
    {
        if ($totalLatihan > 0) {
            $text = $hadir . '/' . $totalLatihan;
        } elseif ($hadir > 0) {
            $text = (string) $hadir;
        } else {
            return '-';
        }

        if ($pct !== null) {
            $text .= ' (' . $pct . '%)';
        }

        return $text;
    }

    /**
     * Fragment HTML modal detail kehadiran satu unit pada satu bulan (opsional
     * untuk PJ tertentu bila unit punya lebih dari satu PJ pada bulan itu).
     * Dipanggil lewat fetch dari halaman ringkasan.
     */
    public function detail(Request $request)
    {
        $this->authorizeReport();

        $validated = $request->validate([
            'unit_id' => ['required', 'string'],
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'pj_id' => ['nullable', 'string'],
        ], [
            'unit_id.required' => 'Unit tidak ditentukan.',
            'month.required' => 'Bulan tidak ditentukan.',
            'month.regex' => 'Format bulan harus YYYY-MM (contoh 2026-11).',
        ]);

        // Unit harus termasuk yang boleh dilihat user (scope sama dengan rekap unit).
        // Unit yang dikecualikan (KALIDERES — latihan gabungan) tidak dapat dibuka.
        $accessibleUnits = $this->reportUnits();
        $unit = $accessibleUnits->firstWhere('id', $validated['unit_id']);
        abort_if($unit === null, 403, 'Unit tidak dapat diakses.');

        $start = Carbon::createFromFormat('Y-m', $validated['month'])->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $episodes = UnitPjHistory::episodesByUnit([$unit->id])[$unit->id] ?? collect();
        $hasHistory = $episodes->isNotEmpty();

        $monthPjIds = $hasHistory
            ? UnitPjHistory::episodesForRange($episodes, $start, $end)->pluck('pj_id')->unique()->values()->all()
            : array_values(array_filter([$unit->pj_id]));

        $requestedPjId = $validated['pj_id'] ?? null;

        if ($requestedPjId !== null) {
            abort_unless(in_array($requestedPjId, $monthPjIds, true), 403, 'PJ tidak dapat diakses untuk unit ini.');
            $pjId = $requestedPjId;
        } elseif ($hasHistory) {
            $pjId = UnitPjHistory::pjIdAt($episodes, $end->toDateString());
        } else {
            $pjId = $unit->pj_id;
        }

        $attendancesAll = Attendance::with(['attendanceDetails.coach'])
            ->where('unit_id', $unit->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('attendance_date')
            ->get();

        // Bila unit punya riwayat, tampilkan hanya sesi pada tanggal saat PJ target bertugas.
        $attendances = $hasHistory && $pjId !== null
            ? $attendancesAll->filter(fn (Attendance $attendance) => UnitPjHistory::pjIdAt($episodes, Carbon::parse($attendance->attendance_date)) === $pjId)->values()
            : $attendancesAll;

        $pjName = $pjId ? (Coach::find($pjId)->name ?? '-') : '-';

        $pjNote = null;
        if ($hasHistory && $pjId !== null) {
            $episode = $episodes->first(fn (UnitPjHistory $item) => $item->pj_id === $pjId
                && $item->effective_from->toDateString() <= $end->toDateString()
                && ($item->effective_to === null || $item->effective_to->toDateString() >= $start->toDateString()));

            if ($episode !== null) {
                $from = $episode->effective_from->copy();
                $to = $episode->effective_to?->copy();
                $parts = [];
                if ($from->gt($start)) {
                    $parts[] = 'sejak ' . $from->locale('id')->translatedFormat('d M Y');
                }
                if ($to !== null && $to->lt($end)) {
                    $parts[] = 's.d. ' . $to->locale('id')->translatedFormat('d M Y');
                }
                $pjNote = $parts !== [] ? implode(' · ', $parts) : null;
            }
        }

        // Sesi latihan (dalam scope user, di luar KALIDERES) yang dihadiri PJ target
        // pada saat dia BUKAN PJ yang bertugas pada tanggal sesi itu (Opsi A).
        $outsideRows = collect();
        if ($pjId !== null) {
            $accessibleIds = $accessibleUnits->pluck('id')->values()->all();
            $outsideEpisodes = UnitPjHistory::episodesByUnit($accessibleIds);
            $accessibleById = $accessibleUnits->keyBy('id');

            $outsideRows = Attendance::with(['unit', 'attendanceDetails.coach'])
                ->whereIn('unit_id', $accessibleIds)
                ->where('attendance_status', 'training')
                ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
                ->whereHas('attendanceDetails', fn ($query) => $query->where('coach_id', $pjId))
                ->orderBy('attendance_date')
                ->get()
                ->filter(function (Attendance $attendance) use ($outsideEpisodes, $accessibleById, $pjId) {
                    $episodes = $outsideEpisodes[$attendance->unit_id] ?? collect();
                    $onDuty = $episodes->isNotEmpty()
                        ? UnitPjHistory::pjIdAt($episodes, Carbon::parse($attendance->attendance_date))
                        : ($accessibleById[$attendance->unit_id]->pj_id ?? null);

                    return $onDuty !== $pjId;
                })
                ->values()
                ->map(fn (Attendance $attendance) => [
                    'date' => Carbon::parse($attendance->attendance_date),
                    'unit_name' => trim((string) ($attendance->unit->name ?? '-')),
                    'coaches' => $attendance->attendanceDetails
                        ->map(fn ($detail) => [
                            'name' => $detail->coach->name ?? '(pelatih dihapus)',
                            'is_pj' => $detail->coach_id === $pjId,
                        ])
                        ->unique('name')
                        ->values(),
                    'detail_url' => route('attendance.coach.show', Crypt::encryptString($attendance->id)),
                ]);
        }

        $totalLatihan = 0;
        $hadirPj = 0;
        $totalLibur = 0;

        $rows = $attendances->map(function (Attendance $attendance) use ($pjId, &$totalLatihan, &$hadirPj, &$totalLibur) {
            $isTraining = $attendance->attendance_status === 'training';

            $pjHadir = $isTraining
                && $pjId !== null
                && $attendance->attendanceDetails->contains(fn ($detail) => $detail->coach_id === $pjId);

            if ($isTraining) {
                $totalLatihan++;
                if ($pjHadir) {
                    $hadirPj++;
                }
            } else {
                $totalLibur++;
            }

            $coaches = $attendance->attendanceDetails
                ->map(fn ($detail) => [
                    'name' => $detail->coach->name ?? '(pelatih dihapus)',
                    'is_pj' => $pjId !== null && $detail->coach_id === $pjId,
                ])
                ->unique('name')
                ->values();

            return [
                'date' => Carbon::parse($attendance->attendance_date),
                'is_training' => $isTraining,
                'status_label' => Attendance::mapAttendanceStatus($attendance->attendance_status),
                'status_class' => Attendance::mapAttendanceStatusToClass($attendance->attendance_status),
                'reason' => $attendance->reason,
                'pj_hadir' => $pjHadir,
                'coaches' => $coaches,
                'detail_url' => route('attendance.coach.show', Crypt::encryptString($attendance->id)),
            ];
        });

        return view('pages.admin.attendance.report.partials.pj-attendance-detail', [
            'unitName' => trim((string) $unit->name),
            'unitActive' => (bool) $unit->is_active,
            'pjName' => $pjName,
            'pjNote' => $pjNote,
            'month' => $validated['month'],
            'monthLabel' => $start->copy()->locale('id')->translatedFormat('F Y'),
            'rows' => $rows,
            'totalLatihan' => $totalLatihan,
            'hadirPj' => $hadirPj,
            'hadirPjLuar' => $outsideRows->count(),
            'outsideRows' => $outsideRows,
            'totalLibur' => $totalLibur,
            'persentase' => $totalLatihan > 0 ? (int) round($hadirPj / $totalLatihan * 100) : null,
        ]);
    }

    /**
     * Unit yang boleh dilihat user untuk laporan ini: scope GetUnitList tanpa
     * unit yang dikecualikan (KALIDERES = unit latihan gabungan).
     */
    private function reportUnits(): Collection
    {
        return Controller::GetUnitList()
            ->reject(fn ($unit) => in_array($unit->id, self::EXCLUDED_UNIT_IDS, true))
            ->values();
    }

    private function authorizeReport(): void
    {
        abort_unless(auth()->user()?->can(self::PERMISSION), 403, 'Anda tidak memiliki izin melihat laporan ini.');
    }

    /**
     * @throws ValidationException
     */
    private function validatePeriod(string $startPeriod, string $endPeriod): void
    {
        $rules = ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'];

        $validator = validator(
            ['start_period' => $startPeriod, 'end_period' => $endPeriod],
            ['start_period' => $rules, 'end_period' => $rules],
            [
                'start_period.required' => 'Periode awal wajib diisi.',
                'start_period.regex' => 'Format periode awal harus YYYY-MM (contoh 2026-11).',
                'end_period.required' => 'Periode akhir wajib diisi.',
                'end_period.regex' => 'Format periode akhir harus YYYY-MM (contoh 2026-11).',
                'start_period.date_format' => 'Format periode awal harus YYYY-MM (contoh 2026-11).',
                'end_period.date_format' => 'Format periode akhir harus YYYY-MM (contoh 2026-11).',
            ],
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $start = Carbon::createFromFormat('Y-m', $startPeriod)->startOfMonth();
        $end = Carbon::createFromFormat('Y-m', $endPeriod)->startOfMonth();

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'end_period' => 'Periode akhir tidak boleh lebih awal dari periode awal.',
            ]);
        }

        if ($start->diffInMonths($end) + 1 > self::MAX_RANGE_MONTHS) {
            throw ValidationException::withMessages([
                'end_period' => 'Rentang maksimum ' . self::MAX_RANGE_MONTHS . ' bulan per tampilan.',
            ]);
        }
    }

    /**
     * @return array<int, string> daftar bulan `Y-m` dari start s.d. end inklusif
     */
    private function periodsInRange(string $startPeriod, string $endPeriod): array
    {
        $months = [];
        $cursor = Carbon::createFromFormat('Y-m', $startPeriod)->startOfMonth();
        $last = Carbon::createFromFormat('Y-m', $endPeriod)->startOfMonth();

        while ($cursor->lte($last)) {
            $months[] = $cursor->format('Y-m');
            $cursor->addMonthNoOverflow();
        }

        return $months;
    }
}
