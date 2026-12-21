<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Coach;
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
 * - Denominator "total latihan" = jumlah sesi `attendances` berstatus `training`
 *   pada unit & bulan itu (definisi yang sama dengan dashboard dan menu
 *   Persentase Kehadiran).
 * - Numerator = sesi `training` unit itu yang punya `attendance_details.coach_id`
 *   sama dengan `units.pj_id` (PJ hadir).
 * - Baris libur (status non-training) hanya ditampilkan di detail, tidak dihitung.
 * - Murni baca; tidak ada perubahan data.
 */
class PjAttendanceReportController extends Controller
{
    private const PERMISSION = 'report-pj-attendance_list';

    /** Batas rentang bulan per tampilan agar tabel (unit x bulan) tetap ringan. */
    private const MAX_RANGE_MONTHS = 24;

    /** Kunci query `sort` => field totals yang dipakai untuk mengurutkan baris. */
    private const SORT_KEYS = [
        'total_unit' => 'hadir_pj',
        'total_luar' => 'hadir_pj_luar',
    ];

    public function index(Request $request)
    {
        $this->authorizeReport();

        [$startPeriod, $endPeriod] = $this->resolvePeriod($request);
        [$sortKey, $sortDirection] = $this->resolveSort($request);

        $report = $this->buildReport($startPeriod, $endPeriod, $sortKey, $sortDirection);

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
        ]);
    }

    /**
     * Export tabel ringkasan (format pivot bulanan) ke file Markdown (.md).
     */
    public function exportMarkdown(Request $request)
    {
        $this->authorizeReport();

        [$startPeriod, $endPeriod] = $this->resolvePeriod($request);
        [$sortKey, $sortDirection] = $this->resolveSort($request);

        $report = $this->buildReport($startPeriod, $endPeriod, $sortKey, $sortDirection);
        $markdown = $this->reportToMarkdown($report, $startPeriod, $endPeriod);

        $filename = 'Presentase_Kehadiran_PJ_' . $startPeriod . '_' . $endPeriod . '.md';

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * @return array{0: ?string, 1: string} [sort_key, direction]
     */
    private function resolveSort(Request $request): array
    {
        $sort = (string) $request->get('sort', '');
        $sortKey = array_key_exists($sort, self::SORT_KEYS) ? $sort : null;
        $direction = strtolower((string) $request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        return [$sortKey, $direction];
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
     * Susun data laporan pivot: satu baris per unit, satu sel (Di Unit + Di Luar Unit)
     * per bulan dalam rentang, plus total periode per unit. Bila `$sortKey` diisi
     * (`total_unit` / `total_luar`), baris diurutkan berdasarkan jumlah total tersebut.
     *
     * @return array{months: array<int, string>, month_labels: array<string, string>, units: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    private function buildReport(string $startPeriod, string $endPeriod, ?string $sortKey = null, string $sortDirection = 'desc'): array
    {
        $start = Carbon::createFromFormat('Y-m', $startPeriod)->startOfMonth();
        $end = Carbon::createFromFormat('Y-m', $endPeriod)->startOfMonth()->endOfMonth();

        $months = $this->periodsInRange($startPeriod, $endPeriod);

        $monthLabels = [];
        foreach ($months as $month) {
            $monthLabels[$month] = Carbon::createFromFormat('Y-m', $month)->locale('id')->translatedFormat('F Y');
        }

        $units = Controller::GetUnitList();
        $aggregates = $this->aggregates($units, $start, $end);

        $pjIds = $units->pluck('pj_id')->filter()->unique()->values();
        $pjNames = $pjIds->isEmpty()
            ? collect()
            : Coach::whereIn('id', $pjIds->all())->pluck('name', 'id');

        // Total kehadiran tiap PJ di SEMUA unit yang boleh dilihat user pada rentang
        // ini; kehadiran di luar unit baris = total itu dikurangi kehadiran di unit baris.
        $pjTotals = $this->pjAttendanceTotals(
            $pjIds->all(),
            $start,
            $end,
            $units->pluck('id')->values()->all(),
        );

        $summary = ['months' => [], 'hadir_pj' => 0, 'hadir_pj_luar' => 0];
        foreach ($months as $month) {
            $summary['months'][$month] = ['hadir_pj' => 0, 'hadir_pj_luar' => 0];
        }

        $unitRows = [];

        foreach ($units as $unit) {
            $monthCells = [];
            $sumH = 0;
            $sumL = 0;
            $sumT = 0;
            $sumLib = 0;

            foreach ($months as $month) {
                $agg = $aggregates[$unit->id][$month] ?? null;

                $totalLatihan = (int) ($agg->total_latihan ?? 0);
                $hadirPj = (int) ($agg->hadir_pj ?? 0);
                $totalLibur = (int) ($agg->total_libur ?? 0);

                $pjTotal = $unit->pj_id ? (int) ($pjTotals[$unit->pj_id][$month] ?? 0) : 0;
                $hadirPjLuar = max(0, $pjTotal - $hadirPj);

                $sumH += $hadirPj;
                $sumL += $hadirPjLuar;
                $sumT += $totalLatihan;
                $sumLib += $totalLibur;

                $summary['months'][$month]['hadir_pj'] += $hadirPj;
                $summary['months'][$month]['hadir_pj_luar'] += $hadirPjLuar;
                $summary['hadir_pj'] += $hadirPj;
                $summary['hadir_pj_luar'] += $hadirPjLuar;

                $monthCells[$month] = [
                    'total_latihan' => $totalLatihan,
                    'hadir_pj' => $hadirPj,
                    'hadir_pj_luar' => $hadirPjLuar,
                    'total_libur' => $totalLibur,
                    'persentase' => $totalLatihan > 0
                        ? (int) round($hadirPj / $totalLatihan * 100)
                        : null,
                ];
            }

            $allTotal = $sumH + $sumL;

            $unitRows[] = [
                'unit_id' => $unit->id,
                'unit_name' => trim((string) $unit->name),
                'unit_active' => (bool) $unit->is_active,
                'pj_name' => $unit->pj_id ? ($pjNames[$unit->pj_id] ?? '-') : '-',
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

        if ($sortKey !== null && array_key_exists($sortKey, self::SORT_KEYS)) {
            $field = self::SORT_KEYS[$sortKey];

            usort($unitRows, function (array $a, array $b) use ($field, $sortDirection): int {
                $cmp = $a['totals'][$field] <=> $b['totals'][$field];

                if ($cmp === 0) {
                    return strcasecmp($a['unit_name'], $b['unit_name']);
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
            $row = [$i + 1, $esc($unit['unit_name']) . ($unit['unit_active'] ? '' : ' (Nonaktif)'), $esc($unit['pj_name'])];

            foreach ($months as $month) {
                $cell = $unit['months'][$month];
                $row[] = $this->markdownMonthCell($cell['hadir_pj'], $cell);
                $row[] = $this->markdownMonthCell($cell['hadir_pj_luar'], $cell);
            }

            $row[] = $unit['totals']['hadir_pj']
                . ($unit['totals']['kehadiran_pct'] !== null ? ' (' . $unit['totals']['kehadiran_pct'] . '%)' : '');
            $row[] = $unit['totals']['hadir_pj_luar']
                . ($unit['totals']['porsi_luar_pct'] !== null ? ' (' . $unit['totals']['porsi_luar_pct'] . '%)' : '');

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
        $lines[] = '- **Di Unit** = PJ hadir di unitnya sendiri; **Di Luar Unit** = PJ hadir di unit lain pada bulan yang sama.';
        $lines[] = '- Format sel bulan `hadir/total latihan` (contoh `3/4`); `(libur N kali)` = hari libur tercatat dan tidak dihitung; `-` = belum ada latihan di unit itu bulan tersebut.';
        $lines[] = '- **Total di Unit**: jumlah kehadiran PJ di unitnya sepanjang periode; persentase = kehadiran di unit / total latihan unit.';
        $lines[] = '- **Total di Luar Unit**: jumlah kehadiran PJ di unit lain sepanjang periode; persentase = kehadiran di luar unit / seluruh kehadiran PJ.';
        $lines[] = '- PJ yang memegang beberapa unit dihitung pada tiap unitnya.';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $cell
     */
    private function markdownMonthCell(int $value, array $cell): string
    {
        if ($cell['total_latihan'] <= 0) {
            $text = '-';
        } else {
            $text = $value . '/' . $cell['total_latihan'];
        }

        if ($cell['total_libur'] > 0) {
            $text .= ' (libur ' . $cell['total_libur'] . ' kali)';
        }

        return $text;
    }

    /**
     * Fragment HTML modal detail kehadiran satu unit pada satu bulan.
     * Dipanggil lewat fetch dari halaman ringkasan.
     */
    public function detail(Request $request)
    {
        $this->authorizeReport();

        $validated = $request->validate([
            'unit_id' => ['required', 'string'],
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ], [
            'unit_id.required' => 'Unit tidak ditentukan.',
            'month.required' => 'Bulan tidak ditentukan.',
            'month.regex' => 'Format bulan harus YYYY-MM (contoh 2026-11).',
        ]);

        // Unit harus termasuk yang boleh dilihat user (scope sama dengan rekap unit).
        $accessibleUnits = Controller::GetUnitList();
        $unit = $accessibleUnits->firstWhere('id', $validated['unit_id']);
        abort_if($unit === null, 403, 'Unit tidak dapat diakses.');

        $start = Carbon::createFromFormat('Y-m', $validated['month'])->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $attendances = Attendance::with(['attendanceDetails.coach'])
            ->where('unit_id', $unit->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('attendance_date')
            ->get();

        $pjId = $unit->pj_id;
        $pjName = $pjId ? (Coach::find($pjId)->name ?? '-') : '-';

        // Sesi latihan di unit LAIN (dalam scope user) yang dihadiri PJ unit ini.
        $outsideRows = collect();
        if ($pjId !== null) {
            $accessibleIds = $accessibleUnits->pluck('id')->values()->all();

            $outsideRows = Attendance::with(['unit', 'attendanceDetails.coach'])
                ->where('unit_id', '<>', $unit->id)
                ->whereIn('unit_id', $accessibleIds)
                ->where('attendance_status', 'training')
                ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
                ->whereHas('attendanceDetails', fn ($query) => $query->where('coach_id', $pjId))
                ->orderBy('attendance_date')
                ->get()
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

    /**
     * Total kehadiran tiap PJ (sebagai coach di `attendance_details`) pada semua sesi
     * latihan di rentang tanggal, dibatasi unit yang boleh dilihat user.
     *
     * @param  array<int, string>  $pjIds
     * @param  array<int, string>  $unitIds
     * @return array<string, array<string, int>> [pj_id][periode] => jumlah sesi
     */
    private function pjAttendanceTotals(array $pjIds, Carbon $start, Carbon $end, array $unitIds): array
    {
        if ($pjIds === [] || $unitIds === []) {
            return [];
        }

        $pjPlaceholders = implode(',', array_fill(0, count($pjIds), '?'));
        $unitPlaceholders = implode(',', array_fill(0, count($unitIds), '?'));

        $sql = "
            SELECT
                ad.coach_id AS pj_id,
                DATE_FORMAT(a.attendance_date, '%Y-%m') AS periode,
                COUNT(DISTINCT a.id) AS total
            FROM attendance_details ad
            JOIN attendances a ON a.id = ad.attendance_id
            WHERE ad.deleted_at IS NULL
              AND a.deleted_at IS NULL
              AND a.attendance_status = 'training'
              AND a.attendance_date BETWEEN ? AND ?
              AND ad.coach_id IN ($pjPlaceholders)
              AND a.unit_id IN ($unitPlaceholders)
            GROUP BY ad.coach_id, periode
        ";

        $bindings = array_merge([$start->toDateString(), $end->toDateString()], $pjIds, $unitIds);
        $result = [];

        foreach (DB::select($sql, $bindings) as $row) {
            if ($row->periode === null) {
                continue;
            }
            $result[$row->pj_id][$row->periode] = (int) $row->total;
        }

        return $result;
    }

    /**
     * Agregat per (unit_id, periode `Y-m`) untuk unit yang boleh dilihat user.
     *
     * @return array<string, array<string, object>> [unit_id][periode] => object
     */
    private function aggregates(Collection $units, Carbon $start, Carbon $end): array
    {
        $unitIds = $units->pluck('id')->values()->all();

        if ($unitIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($unitIds), '?'));

        $sql = "
            SELECT
                u.id AS unit_id,
                DATE_FORMAT(a.attendance_date, '%Y-%m') AS periode,
                COUNT(DISTINCT CASE WHEN a.attendance_status = 'training' THEN a.id END) AS total_latihan,
                COUNT(DISTINCT CASE WHEN a.attendance_status = 'training' AND ad.coach_id = u.pj_id THEN a.id END) AS hadir_pj,
                COUNT(DISTINCT CASE WHEN a.attendance_status <> 'training' THEN a.id END) AS total_libur
            FROM units u
            LEFT JOIN attendances a
                ON a.unit_id = u.id
               AND a.deleted_at IS NULL
               AND a.attendance_date BETWEEN ? AND ?
            LEFT JOIN attendance_details ad
                ON ad.attendance_id = a.id
               AND ad.deleted_at IS NULL
            WHERE u.deleted_at IS NULL
              AND u.id IN ($placeholders)
            GROUP BY u.id, periode
        ";

        $bindings = array_merge([$start->toDateString(), $end->toDateString()], $unitIds);
        $result = [];

        foreach (DB::select($sql, $bindings) as $row) {
            if ($row->periode === null) {
                continue;
            }
            $result[$row->unit_id][$row->periode] = $row;
        }

        return $result;
    }
}
