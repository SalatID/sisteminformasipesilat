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

    public function index(Request $request)
    {
        $this->authorizeReport();

        $defaultPeriod = Carbon::now()->format('Y-m');
        $startPeriod = (string) $request->get('start_period', $defaultPeriod);
        $endPeriod = (string) $request->get('end_period', $defaultPeriod);

        $this->validatePeriod($startPeriod, $endPeriod);

        $start = Carbon::createFromFormat('Y-m', $startPeriod)->startOfMonth();
        $end = Carbon::createFromFormat('Y-m', $endPeriod)->startOfMonth()->endOfMonth();

        $months = $this->periodsInRange($startPeriod, $endPeriod);

        $units = Controller::GetUnitList();
        $aggregates = $this->aggregates($units, $start, $end);

        $pjIds = $units->pluck('pj_id')->filter()->unique()->values();
        $pjNames = $pjIds->isEmpty()
            ? collect()
            : Coach::whereIn('id', $pjIds->all())->pluck('name', 'id');

        $rows = [];
        $summary = ['total_latihan' => 0, 'hadir_pj' => 0, 'total_libur' => 0];

        foreach ($units as $unit) {
            foreach ($months as $month) {
                $agg = $aggregates[$unit->id][$month] ?? null;

                $totalLatihan = (int) ($agg->total_latihan ?? 0);
                $hadirPj = (int) ($agg->hadir_pj ?? 0);
                $totalLibur = (int) ($agg->total_libur ?? 0);

                $summary['total_latihan'] += $totalLatihan;
                $summary['hadir_pj'] += $hadirPj;
                $summary['total_libur'] += $totalLibur;

                $rows[] = [
                    'unit_id' => $unit->id,
                    'unit_name' => trim((string) $unit->name),
                    'unit_active' => (bool) $unit->is_active,
                    'pj_name' => $unit->pj_id ? ($pjNames[$unit->pj_id] ?? '-') : '-',
                    'month' => $month,
                    'month_label' => Carbon::createFromFormat('Y-m', $month)->locale('id')->translatedFormat('F Y'),
                    'total_latihan' => $totalLatihan,
                    'hadir_pj' => $hadirPj,
                    'total_libur' => $totalLibur,
                    'persentase' => $totalLatihan > 0
                        ? (int) round($hadirPj / $totalLatihan * 100)
                        : null,
                ];
            }
        }

        return view('pages.admin.attendance.report.pj-attendance-percentage', [
            'rows' => $rows,
            'months' => $months,
            'startPeriod' => $startPeriod,
            'endPeriod' => $endPeriod,
            'summary' => $summary,
            'hasUnits' => $units->isNotEmpty(),
        ]);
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
        $unit = Controller::GetUnitList()->firstWhere('id', $validated['unit_id']);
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
