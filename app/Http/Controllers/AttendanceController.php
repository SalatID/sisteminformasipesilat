<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Attendance;
use App\Models\AttendanceMedia;
use App\Services\Notification\Media\DriveLinkResolver;
use App\Services\Notification\Media\MediaCache;
use App\Services\Notification\Media\MediaDownloader;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Artisan;
use Carbon\Carbon;
use App\Models\Unit;
use \App\Models\Contribution;
use \App\Models\ContributionDetail;
use \Log;

class AttendanceController extends Controller
{
    /** Jumlah foto dokumentasi maksimum yang ditampilkan per baris sheet export. */
    private const ACTIVITY_PHOTOS_PER_ROW = 2;

    /**
     * Status yang boleh dibuat lewat input rentang tanggal.
     *
     * `training` sengaja tidak ada di sini: kehadiran pelatih menggerakkan multiplier
     * dan nominal kontribusi, jadi input massal tidak boleh membuat baris latihan.
     */
    private const RANGE_HOLIDAY_STATUSES = ['cancelled', 'school_holiday', 'ramadhan_break'];

    /** Panjang maksimum satu rentang input libur (hari), mencegah salah ketik tahun. */
    private const RANGE_MAX_DAYS = 62;

    public function index(Request $request)
    {
        $user = auth()->user();
        $userRoles = $user->getRoleNames();
        
        $attendances = Attendance::with(['unit', 'reportMaker', 'attendanceDetails.coach.ts'])
            ->join('units', 'attendances.unit_id', '=', 'units.id')
            ->when(!$userRoles->contains('super-admin') && $userRoles->contains('pj-unit'), function ($query) use ($user) {
                $unitIds = \App\Models\Unit::where('pj_id', $user->coach_id)->pluck('id');
                return $query->whereIn('attendances.unit_id', $unitIds);
            })
            ->when($request->filled('start_date'), function ($query) use ($request) {
                return $query->where('attendances.attendance_date', '>=', $request->start_date);
            })
            ->when($request->filled('end_date'), function ($query) use ($request) {
                return $query->where('attendances.attendance_date', '<=', $request->end_date);
            })
            ->when($request->filled('attendance_status'), function ($query) use ($request) {
                return $query->where('attendances.attendance_status', $request->attendance_status);
            })
            ->when($request->filled('unit_id'), function ($query) use ($request) {
                return $query->where('attendances.unit_id', $request->unit_id);
            })
            ->when(!$request->hasAny(['start_date', 'end_date']), function ($query) {
                return $query->where('attendances.attendance_date', '>=', now()->subMonths(2));
            })
            ->orderBy('units.name', 'asc')
            ->orderBy('attendances.attendance_date', 'desc')
            ->select('attendances.*')
            ->get();

        if ($request->get('export') === 'json') {
            $json = $attendances->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            $filename = 'attendances_' . now()->format('Ymd_His') . '.json';
    
            return response()->streamDownload(function () use ($json) {
                echo $json;
            }, $filename, [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        }
            
        return view('pages.admin.attendance.coach.list', compact('attendances'));
    }
    

    public function show($id)
    {
        $id = Crypt::decryptString($id);
        $attendance = Attendance::with(['unit', 'reportMaker', 'attendanceDetails.coach.ts'])
            ->findOrFail($id);

        return view('pages.admin.attendance.coach.detail', compact('attendance'));
    }

    public function edit($id)
    {
        $id = Crypt::decryptString($id);
        $attendance = Attendance::findOrFail($id);

        return view('pages.admin.attendance.coach.edit', compact('attendance'));
    }

    public function update($id){
        $validatedData = request()->validate([
            'unit_id' => 'required|uuid|exists:units,id',
            'attendance_date' => 'required|date',
            'attendance_status' => 'required|in:training,cancelled,school_holiday,ramadhan_break',
            'reason' => 'required_unless:attendance_status,training|nullable|string|max:255',
        ]);

        $upd = Attendance::where('id', $id)->update($validatedData);
        if (!$upd){
            return redirect()->route('attendance.coach.index')->with(["error"=>true,"message"=>"Update Absensi Gagal"]);
        }
        return redirect()->route('attendance.coach.index')->with(["error"=>false,"message"=>"Update Absensi Berhasil"]);
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'unit_id' => 'required|uuid|exists:units,id',
            'attendance_date' => 'required|date',
            'attendance_status' => 'required|in:training,cancelled,school_holiday,ramadhan_break',
            'reason' => 'required_unless:attendance_status,training|nullable|string|max:255',
        ]);

        $attendanceDate = Carbon::parse($validatedData['attendance_date'])->toDateString();
        $validatedData['attendance_date'] = $attendanceDate;

        // Satu unit hanya boleh punya satu baris absensi per tanggal. Tanpa penjagaan ini,
        // input satu tanggal yang diulang (atau diinput setelah libur massal) membuat baris
        // dobel: rekap bulanan menampilkan tanggal itu dua kali. Tabel `attendances` tidak
        // punya unique index karena soft delete, jadi penjagaan dilakukan di sini.
        $existing = Attendance::with('unit')
            ->where('unit_id', $validatedData['unit_id'])
            ->whereDate('attendance_date', $attendanceDate)
            ->whereNull('deleted_at')
            ->first();

        if ($existing) {
            return redirect()->route('attendance.coach.index')->with([
                'error' => true,
                'message' => 'Absensi ' . ($existing->unit->name ?? 'unit ini') . ' tanggal '
                    . Carbon::parse($existing->attendance_date)->locale('id')->translatedFormat('d M Y')
                    . ' sudah ada (status: ' . Attendance::mapAttendanceStatus($existing->attendance_status) . '). '
                    . 'Gunakan tombol Edit pada baris tersebut untuk mengubahnya.',
            ]);
        }

        // Additional fields can be set here
        $validatedData['report_maker_id'] = auth()->user()->id; // Assuming the logged-in user is the report maker
        $validatedData['new_member_cnt'] = 0; // Default value, can be modified as needed
        $validatedData['old_member_cnt'] = 0; // Default value, can be modified as needed
        $validatedData['created_by'] = auth()->user()->id;

        $ins = Attendance::create($validatedData);
        if (!$ins){
            return redirect()->route('attendance.coach.index')->with(["error"=>true,"message"=>"Tambah Absensi Gagal"]);
        }

        return redirect()->route('attendance.coach.index')->with(["error"=>false,"message"=>"Tambah Absensi Berhasil"]);
    }

    /**
     * Input libur latihan untuk satu rentang tanggal (libur semester / libur ramadhan).
     *
     * Aturan (lihat `docs/rencana-implementasi-libur-rentang-tanggal.md`):
     *  - hanya status libur yang boleh dibuat; `training` ditolak karena kehadiran
     *    pelatih menggerakkan multiplier dan nominal kontribusi;
     *  - tanggal digenerate dari `units.training_day` (bukan semua hari kalender);
     *  - tanggal yang sudah punya baris absensi DILEWATI, tidak ditimpa;
     *  - semua baris ditulis dalam satu transaksi dengan `is_notif_send = false`.
     */
    public function storeRange(Request $request)
    {
        abort_unless(auth()->user()->can('attendance-coach_create'), 403);

        $validatedData = $request->validate([
            'unit_id' => 'required|uuid|exists:units,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'attendance_status' => 'required|in:' . implode(',', self::RANGE_HOLIDAY_STATUSES),
            'reason' => 'required|string|max:255',
            'only_training_days' => 'nullable|boolean',
        ], [
            'attendance_status.in' => 'Mode rentang hanya untuk status libur (Diliburkan Pelatih, Diliburkan Sekolah, Libur Ramadhan).',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ]);

        $unit = Unit::findOrFail($validatedData['unit_id']);
        $start = Carbon::parse($validatedData['start_date'])->startOfDay();
        $end = Carbon::parse($validatedData['end_date'])->startOfDay();

        if ($start->diffInDays($end) + 1 > self::RANGE_MAX_DAYS) {
            return redirect()->route('attendance.coach.index')->with([
                'error' => true,
                'message' => 'Rentang maksimum ' . self::RANGE_MAX_DAYS . ' hari. Persempit rentang lalu ulangi.',
            ]);
        }

        $onlyTrainingDays = $request->boolean('only_training_days', true);
        $dates = $this->holidayDates($unit, $start, $end, $onlyTrainingDays);

        if ($dates === []) {
            return redirect()->route('attendance.coach.index')->with([
                'error' => true,
                'message' => 'Tidak ada tanggal jadwal latihan "' . $unit->name . '" pada rentang tersebut. '
                    . 'Matikan centang "hanya hari jadwal latihan" bila unit memang libur setiap hari.',
            ]);
        }

        // Satu query: baris apa pun (termasuk `training`) yang sudah ada di rentang.
        $existing = Attendance::where('unit_id', $unit->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->whereNull('deleted_at')
            ->get(['attendance_date', 'attendance_status'])
            ->keyBy(fn ($row) => Carbon::parse($row->attendance_date)->toDateString());

        $toCreate = [];
        $skipped = [];

        foreach ($dates as $date) {
            $row = $existing->get($date);

            if ($row === null) {
                $toCreate[] = $date;

                continue;
            }

            $skipped[] = [
                'date' => $date,
                'reason' => $row->attendance_status === 'training' ? 'conflict_training' : 'already_holiday',
                'status' => $row->attendance_status,
            ];
        }

        $created = [];

        if ($toCreate !== []) {
            \DB::transaction(function () use ($toCreate, $validatedData, $unit, &$created) {
                foreach ($toCreate as $date) {
                    $attendance = Attendance::create([
                        'unit_id' => $unit->id,
                        'attendance_date' => $date,
                        'attendance_status' => $validatedData['attendance_status'],
                        'reason' => $validatedData['reason'],
                        'new_member_cnt' => 0,
                        'old_member_cnt' => 0,
                        'report_maker_id' => auth()->user()->id,
                        'created_by' => auth()->user()->id,
                        'is_notif_send' => false,
                    ]);

                    if ($attendance) {
                        $created[] = $date;
                    }
                }
            });
        }

        $summary = $this->summarizeRange($unit, $start, $end, $created, $skipped);

        return redirect()->route('attendance.coach.index')->with([
            'error' => $created === [],
            'message' => $summary,
        ]);
    }

    /**
     * Hapus (soft delete) baris libur dalam satu rentang. Baris `training` tidak pernah
     * disentuh jalur ini — koreksi kehadiran tetap lewat edit per baris.
     */
    public function destroyRange(Request $request)
    {
        abort_unless(auth()->user()->can('attendance-coach_delete'), 403);

        $validatedData = $request->validate([
            'unit_id' => 'required|uuid|exists:units,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ]);

        $unit = Unit::findOrFail($validatedData['unit_id']);
        $start = Carbon::parse($validatedData['start_date'])->startOfDay();
        $end = Carbon::parse($validatedData['end_date'])->startOfDay();

        if ($start->diffInDays($end) + 1 > self::RANGE_MAX_DAYS) {
            return redirect()->route('attendance.coach.index')->with([
                'error' => true,
                'message' => 'Rentang maksimum ' . self::RANGE_MAX_DAYS . ' hari. Persempit rentang lalu ulangi.',
            ]);
        }

        $rows = Attendance::where('unit_id', $unit->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->where('attendance_status', '!=', 'training')
            ->whereNull('deleted_at')
            ->get();

        $deleted = 0;

        \DB::transaction(function () use ($rows, &$deleted) {
            foreach ($rows as $row) {
                $row->deleted_by = auth()->user()->id;
                $row->save();

                if ($row->delete()) {
                    $deleted++;
                }
            }
        });

        $keptTraining = Attendance::where('unit_id', $unit->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->where('attendance_status', 'training')
            ->whereNull('deleted_at')
            ->count();

        $message = $deleted > 0
            ? 'Hapus libur ' . $unit->name . ': ' . $deleted . ' baris dihapus untuk rentang '
                . $this->rangeLabel($start, $end) . '.'
            : 'Tidak ada baris libur pada rentang ' . $this->rangeLabel($start, $end) . ' untuk ' . $unit->name . '.';

        if ($keptTraining > 0) {
            $message .= ' ' . $keptTraining . ' baris latihan tidak dihapus (hapus manual bila memang salah input).';
        }

        return redirect()->route('attendance.coach.index')->with([
            'error' => $deleted === 0,
            'message' => $message,
        ]);
    }

    /**
     * Tanggal sesi latihan pada satu rentang.
     *
     * @return array<int, string> daftar tanggal `Y-m-d`
     */
    private function holidayDates(Unit $unit, Carbon $start, Carbon $end, bool $onlyTrainingDays): array
    {
        $dayOfWeeks = $onlyTrainingDays ? Unit::dayOfWeeks($unit->training_day) : [];
        $dates = [];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if ($dayOfWeeks !== [] && ! in_array($date->dayOfWeek, $dayOfWeeks, true)) {
                continue;
            }

            $dates[] = $date->toDateString();
        }

        return $dates;
    }

    /**
     * Ringkasan hasil input rentang: jumlah dibuat, tanggal dilewati + alasannya, dan
     * peringatan bila periode itu sudah punya baris kontribusi (nominal tidak dihitung ulang).
     *
     * @param  array<int, string>  $created
     * @param  array<int, array{date: string, reason: string, status: string}>  $skipped
     */
    private function summarizeRange(Unit $unit, Carbon $start, Carbon $end, array $created, array $skipped): string
    {
        $format = fn (string $date) => Carbon::parse($date)->locale('id')->translatedFormat('d M Y');

        if ($created === []) {
            $message = 'Tidak ada baris baru untuk ' . $unit->name . ' pada ' . $this->rangeLabel($start, $end) . '.';
        } else {
            $message = 'Libur ' . $unit->name . ' dibuat untuk ' . count($created) . ' tanggal: '
                . implode(', ', array_map($format, $created)) . '.';
        }

        if ($skipped !== []) {
            $shown = array_slice($skipped, 0, 8);
            $parts = array_map(function (array $row) use ($format) {
                $label = $row['reason'] === 'conflict_training'
                    ? 'sudah ada laporan latihan'
                    : 'sudah ada libur';

                return $format($row['date']) . ' (' . $label . ')';
            }, $shown);

            $message .= ' ' . count($skipped) . ' dilewati: ' . implode(', ', $parts);

            if (count($skipped) > count($shown)) {
                $message .= ', dan ' . (count($skipped) - count($shown)) . ' tanggal lain';
            }

            $message .= '.';
        }

        $periods = $this->periodsInRange($start, $end);
        $existingPeriods = Contribution::where('unit_id', $unit->id)
            ->whereIn('periode', $periods)
            ->whereNull('deleted_at')
            ->orderBy('periode')
            ->pluck('periode')
            ->all();

        if ($existingPeriods !== []) {
            $message .= ' Perhatian: kontribusi periode ' . implode(', ', $existingPeriods)
                . ' sudah ada dan nominalnya tidak dihitung ulang — hitung ulang lewat menu kontribusi bila perlu.';
        }

        return $message;
    }

    /**
     * Daftar periode `Y-m` yang tercakup rentang tanggal.
     *
     * @return array<int, string>
     */
    private function periodsInRange(Carbon $start, Carbon $end): array
    {
        $periods = [];

        for ($cursor = $start->copy()->startOfMonth(); $cursor->lte($end); $cursor->addMonth()) {
            $periods[] = $cursor->format('Y-m');
        }

        return $periods;
    }

    private function rangeLabel(Carbon $start, Carbon $end): string
    {
        $format = fn (Carbon $date) => $date->copy()->locale('id')->translatedFormat('d M Y');

        return $start->isSameDay($end)
            ? $format($start)
            : $format($start) . ' – ' . $format($end);
    }

    public function destroy($id)
    {
        $id = Crypt::decryptString($id);
        $attendance = Attendance::findOrFail($id);
        $attendance->deleted_by = auth()->user()->id;
        $attendance->save();
        $delete = $attendance->delete();

        if (!$delete){
            return response()->json(["error"=>true,"message"=>"Hapus Absensi Gagal"]);
        }

        return response()->json(["error"=>false,"message"=>"Hapus Absensi Berhasil"]);
    }
    public function syncAttendance()
    {
        Artisan::call('attendance:import');

        return redirect()->back()->with(["error"=>false,"message"=>"Sync Berjalan Di Latar Belakang, Mohon Cek Berkala"]);
    }

    public function resendNotif($id)
    {
        $artisanlog = Artisan::call('attendance:notify', [
            'attendance_id' => $id,
        ]);

        Log::info("Resend notification for attendance ID $id, Artisan output: " . Artisan::output());

        return redirect()->back()->with(["error"=>false,"message"=>"Pengiriman Ulang Notifikasi Berjalan Di Latar Belakang, Mohon Cek Berkala"]);
    }

    public function unitAttendanceReport(Request $request)
    {
       // Bulan & tahun (default bulan ini)
        $month = (int) $request->get('month', Carbon::now()->month);
        $year  = (int) $request->get('year', Carbon::now()->year);

        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate   = Carbon::create($year, $month, 1)->endOfMonth();

        // Get user and roles
        $user = auth()->user();
        $userRoles = $user->getRoleNames();

        // Initialize report with all units (filtered by role)
        $allUnits = self::GetUnitList();
        $report = [];
        
        foreach ($allUnits as $unit) {
            $report[$unit->id] = [
                'unit_name' => $unit->name,
                'weeks' => [
                    1 => [],
                    2 => [],
                    3 => [],
                    4 => [],
                    5 => [],
                ]
            ];
        }

        // Ambil attendance dalam bulan tsb
        $attendances = Attendance::with('unit')
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->whereNull('deleted_at')
            ->get();

        foreach ($attendances as $attendance) {
            $unitId = $attendance->unit_id;
            $date = Carbon::parse($attendance->attendance_date);
            
            // Calculate week number using weeks that start on Sunday.
            // Week 1 = first Sunday..first Saturday, Week 2 = next Sunday..Saturday, etc.
            $dayOfMonth = $date->day;
            $firstDayOfMonthDow = $startDate->dayOfWeek; // 0 = Sunday
            $week = (int) floor((($dayOfMonth + $firstDayOfMonthDow - 1) / 7)) + 1;
            if ($week < 1) $week = 1;
            if ($week > 5) $week = 5;

            // Store attendance data for view formatting (support multiple per week)
            if (!isset($report[$unitId])) {
                continue; // Skip if unit not in report
            }
            $report[$unitId]['weeks'][$week][] = $attendance;
        }

        // Determine which weeks have passed
        $currentDate = Carbon::now();
        $currentWeek = 0;
        
        if ($year == $currentDate->year && $month == $currentDate->month) {
            $firstDayOfMonthDow = $startDate->dayOfWeek; // 0 = Sunday
            $currentWeek = (int) floor((($currentDate->day + $firstDayOfMonthDow - 1) / 7)) + 1;
            if ($currentWeek < 1) $currentWeek = 1;
            if ($currentWeek > 5) $currentWeek = 5;
        } elseif ($year < $currentDate->year || ($year == $currentDate->year && $month < $currentDate->month)) {
            // Past month, all weeks have passed
            $currentWeek = 5;
        }
        // If future month, currentWeek stays 0 (no weeks have passed)

        return view('pages.admin.attendance.report.monthly-unit', [
            'report' => $report,
            'month' => $month,
            'year' => $year,
            'currentWeek' => $currentWeek
        ]);
    }

    /**
     * Fragment HTML laporan aktivitas latihan satu unit untuk satu bulan.
     *
     * Dipakai tombol "Export Activity" pada rekap kehadiran unit: fragment ini
     * di-fetch ke halaman rekap lalu dirender menjadi PNG lewat html2canvas,
     * dengan tata letak mengikuti laporan latihan bulanan (sheet + foto
     * dokumentasi, tanpa alasan pada tanggal libur).
     */
    public function unitActivityExport(Request $request, $unit)
    {
        $month = (int) $request->get('month', Carbon::now()->month);
        $year  = (int) $request->get('year', Carbon::now()->year);

        if ($month < 1 || $month > 12) {
            $month = Carbon::now()->month;
        }
        if ($year < 2000 || $year > 2100) {
            $year = Carbon::now()->year;
        }

        // Unit harus termasuk unit yang boleh dilihat user (aturan sama dengan rekap).
        $unitModel = self::GetUnitList()->firstWhere('id', $unit);
        abort_if($unitModel === null, 403, 'Unit tidak dapat diakses.');

        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate   = Carbon::create($year, $month, 1)->endOfMonth();

        $attendances = Attendance::with(['attendanceDetails.coach', 'reportMaker', 'media'])
            ->where('unit_id', $unitModel->id)
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->whereNull('deleted_at')
            ->orderBy('attendance_date')
            ->get();

        $rows = $attendances->map(function (Attendance $attendance) {
            $isTraining = $attendance->attendance_status === 'training';

            $videos = $attendance->media
                ->filter(fn ($media) => $media->kind === 'video'
                    && !in_array($media->status, [AttendanceMedia::STATUS_FAILED, AttendanceMedia::STATUS_SKIPPED], true)
                    && filled($media->path))
                ->values();

            $photoCount = count($this->activityPhotoCandidates($attendance));

            $coachNames = $attendance->attendanceDetails
                ->map(fn ($detail) => $detail->coach->name ?? null)
                ->filter()
                ->unique()
                ->values();

            return [
                'date'         => Carbon::parse($attendance->attendance_date),
                'is_training'  => $isTraining,
                'status_label' => $isTraining ? 'Latihan' : 'Libur',
                'coaches'      => $coachNames,
                'new_member'   => (int) $attendance->new_member_cnt,
                'old_member'   => (int) $attendance->old_member_cnt,
                // Foto diambil lewat route sendiri (bukan URL Drive langsung) agar
                // same-origin: html2canvas tidak menandai canvas sebagai tainted.
                'photo_urls'   => $photoCount > 0
                    ? array_map(
                        fn (int $i) => route('report.unit.attendance.photo', ['attendance' => $attendance->id, 'i' => $i]),
                        range(0, min($photoCount, self::ACTIVITY_PHOTOS_PER_ROW) - 1)
                    )
                    : [],
                'photo_count'  => $photoCount,
                'video_count'  => $videos->count(),
            ];
        });

        $trainingRows = $rows->where('is_training', true);
        $stats = [
            'jadwal'     => $rows->count(),
            'latihan'    => $trainingRows->count(),
            'libur'      => $rows->count() - $trainingRows->count(),
            'kehadiran'  => $trainingRows->sum(fn ($row) => $row['new_member'] + $row['old_member']),
        ];

        return response()
            ->view('pages.admin.attendance.report.unit-activity-sheet', [
                'unitName'  => $unitModel->name,
                'month'     => $month,
                'year'      => $year,
                'rows'      => $rows,
                'stats'     => $stats,
                'printedAt' => Carbon::now(),
            ])
            ->header('X-Robots-Tag', 'noindex');
    }

    /**
     * Sumber foto dokumentasi sebuah attendance, berurutan prioritas:
     *   1. file yang sudah ada di cache media (`attendance_media.path`)
     *   2. link Google Drive di kolom `attendances.attendance_image`
     *
     * Tidak ada unduhan jaringan di sini — hanya resolusi metadata, supaya
     * render sheet tetap cepat. Unduhan dilakukan saat foto diminta.
     *
     * @return array<int, array{type: string, path?: string, url?: string, id?: string}>
     */
    private function activityPhotoCandidates(Attendance $attendance, ?DriveLinkResolver $resolver = null): array
    {
        $resolver ??= app(DriveLinkResolver::class);
        $candidates = [];
        $cachedIds = [];

        foreach ($attendance->media as $media) {
            if ($media->kind !== 'image') {
                continue;
            }

            if (in_array($media->status, [AttendanceMedia::STATUS_FAILED, AttendanceMedia::STATUS_SKIPPED], true)) {
                continue;
            }

            if (! filled($media->path)) {
                continue;
            }

            $candidates[] = ['type' => 'cache', 'path' => $media->path];
            $cachedIds[] = $media->drive_file_id;
        }

        foreach ($resolver->splitLinks($attendance->attendance_image) as $link) {
            $fileId = $resolver->resolveFileId($link);

            if ($fileId === null || in_array($fileId, $cachedIds, true)) {
                continue;
            }

            $candidates[] = ['type' => 'drive', 'url' => $link, 'id' => $fileId];
        }

        return $candidates;
    }

    /**
     * Sajikan satu foto dokumentasi untuk sheet Export Activity.
     *
     * Kalau foto belum ada di cache, link Drive-nya diunduh dulu (lalu ikut
     * ter-cache), sehingga browser menerima byte gambar dari origin sendiri dan
     * html2canvas bisa merender tanpa memicu canvas tainted.
     */
    public function unitActivityPhoto(
        Request $request,
        Attendance $attendance,
        MediaCache $cache,
        MediaDownloader $downloader,
        DriveLinkResolver $resolver
    ) {
        // Hak akses mengikuti daftar unit milik user (sama seperti rekap).
        $unitModel = self::GetUnitList()->firstWhere('id', $attendance->unit_id);
        abort_if($unitModel === null, 403, 'Unit tidak dapat diakses.');

        $index = max(0, (int) $request->get('i', 0));
        $candidates = $this->activityPhotoCandidates($attendance->loadMissing('media'), $resolver);
        $candidate = $candidates[$index] ?? null;

        abort_if($candidate === null, 404, 'Foto tidak tersedia.');

        if ($candidate['type'] === 'cache') {
            $absolute = $cache->absolutePath($candidate['path']);
        } else {
            $item = $downloader->download($candidate['url'], $candidate['id']);
            $absolute = ($item->isDownloaded() && $item->isImage()) ? $item->path : null;
        }

        abort_if($absolute === null || ! is_file($absolute), 404, 'Foto tidak tersedia.');

        // Anti path traversal: file wajib berada di folder cache media.
        $relative = $cache->relativePath($absolute);
        $base = trim((string) config('notifications.media.cache_path', 'attendance_media'), '/\\');
        abort_unless(str_starts_with($relative, $base.'/'), 404, 'Foto tidak tersedia.');

        return response()->file($absolute, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function contributionReceiptUnit(Request $request){
        // Nilai dari query string adalah string; Carbon::month() menolak string
        // pada PHP 8 (TypeError), jadi dikonversi di batas controller.
        $month = (int) $request->get('month', Carbon::now()->month);
        $year  = (int) $request->get('year', Carbon::now()->year);

        if ($month < 1 || $month > 12) {
            $month = Carbon::now()->month;
        }
        if ($year < 2000 || $year > 2100) {
            $year = Carbon::now()->year;
        }

        $unitId = $request->get('unit_id');
        $tanpaST = $request->has('tanpa_st')??0;
        $tanpaKetua = $request->has('tanpa_ketua')??0;
        $excludeKetuaId = 'a0cbe45f-4bdd-4d40-90a7-592107fced6c';
        $contributionAmount = $request->get('contribution_amount');

        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate   = Carbon::create($year, $month, 1)->endOfMonth();

        // Get user and roles
        $user = auth()->user();
        $userRoles = $user->getRoleNames();

        // Get all units for filter
        $units = self::GetUnitList();
        
        // Handle form submission with image upload
        if ($request->isMethod('post') && $unitId && $contributionAmount) {
            // Now save to database
            $validatedData = $request->validate([
                'unit_id' => 'required|uuid|exists:units,id',
                'month' => 'required|integer|min:1|max:12',
                'year' => 'required|integer',
                'contribution_amount' => 'required|numeric',
                'contribution_receipt_img' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:10048',
            ]);

            // First, calculate all the data
            $unit = \App\Models\Unit::findOrFail($unitId);
            
            // Get attendances for the unit in selected month
            $attendances = Attendance::with(['unit', 'attendanceDetails.coach.ts'])
                ->where('unit_id', $unitId)
                ->whereBetween('attendance_date', [$startDate, $endDate])
                ->whereNull('deleted_at')
                ->orderBy('attendance_date')
                ->get();

            // Get all coaches who attended in this month
            $coachIds = $attendances->pluck('attendanceDetails')->flatten()->pluck('coach_id')->unique();
            $coachesQuery = \App\Models\Coach::with(['ts', 'tsVariant'])
                ->join('ts', 'coachs.ts_id', '=', 'ts.id')
                ->whereIn('coachs.id', $coachIds);

            if ($tanpaST) {
                $coachesQuery->where('ts.ts_seq', '>=', 5);
            }
            if ($tanpaKetua) {
                $coachesQuery->where('coachs.id', '!=', $excludeKetuaId);
            }

            $coaches = $coachesQuery
                ->orderBy('ts.ts_seq', 'desc')
                ->orderBy('coachs.name', 'asc')
                ->select('coachs.*')
                ->get();

            // Build attendance report per coach
            $coachAttendance = [];
            foreach ($coaches as $coach) {
                $coachAttendance[$coach->id] = [
                    'coach' => $coach,
                    'weeks' => [1 => [], 2 => [], 3 => [], 4 => [], 5 => []],
                    'total_attendance' => 0
                ];
            }

            if (!isset($coachAttendance[$unit->pj_id])) {
                // If Tanpa Ketua selected and PJ is the excluded id, skip adding PJ
                if (!($tanpaKetua && $unit->pj_id === $excludeKetuaId)) {
                    $coachAttendance[$unit->pj_id] = [
                        'coach' => \App\Models\Coach::with(['ts', 'tsVariant'])->where('id', $unit->pj_id)->first(),
                        'weeks' => [1 => [], 2 => [], 3 => [], 4 => [], 5 => []],
                        'total_attendance' => 0
                    ];
                }
            }

            // Fill attendance dates
            foreach ($attendances as $attendance) {
                $date = Carbon::parse($attendance->attendance_date);
                $dayOfMonth = $date->day;
                // Weeks starting on Sunday
                $firstDayOfMonthDow = $startDate->dayOfWeek; // 0 = Sunday
                $week = (int) floor((($dayOfMonth + $firstDayOfMonthDow - 1) / 7)) + 1;
                if ($week < 1) $week = 1;
                if ($week > 5) $week = 5;

                $isTraining = $attendance->attendance_status == 'training';
                
                if ($isTraining) {
                    foreach ($attendance->attendanceDetails as $detail) {
                        if (isset($coachAttendance[$detail->coach_id])) {
                            $coachAttendance[$detail->coach_id]['weeks'][$week][] = [
                                'date' => $date->toDateString(),
                                'status' => $attendance->attendance_status,
                                'reason' => $attendance->reason
                            ];
                            $coachAttendance[$detail->coach_id]['total_attendance']++;
                        }
                    }
                } else {
                    foreach ($coachAttendance as $coachId => &$coachData) {
                        $coachData['weeks'][$week][] = [
                            'date' => $date->toDateString(),
                            'status' => $attendance->attendance_status,
                            'reason' => $attendance->reason
                        ];
                    }
                }
            }
           
            // Calculate contributions
            $totalFinalValue = 0;
            $totalAttendance = 0;
            foreach ($coachAttendance as &$data) {
                $coach = $data['coach'];
                $attendance = $data['total_attendance'];
                $multiplier = (float) ($coach->tsVariant->multiplier ?? 0);
                $isPJ = ($unit->pj_id == $coach->id) ? 1 : 0;

                $finalValue = $attendance * $multiplier + $isPJ;
                
                $data['multiplier'] = $multiplier;
                $data['is_pj'] = $isPJ;
                $data['final_value'] = $finalValue;
                
                $totalFinalValue += $finalValue;
                $totalAttendance += $data['total_attendance'];
            }
            // Calculate nominal per meeting from contribution amount
            $pjShare = $contributionAmount * 0.65;
            $kasShare = $contributionAmount * 0.20;
            $savingsShare = $contributionAmount * 0.15;
            $nominalPerMeeting = $totalFinalValue > 0 ? ($pjShare / $totalFinalValue) : 0;
            $nominalPerMeeting = floor($nominalPerMeeting / 100) * 100;
            $totalContribution = 0;
            
            // Second pass: calculate amounts
            foreach ($coachAttendance as &$data) {
                $totalAmount = $data['final_value'] * $nominalPerMeeting;
                $data['total_amount'] = $totalAmount;
                $totalContribution += $totalAmount;
            }
            $difference = $pjShare - $totalContribution;

            $periode = sprintf('%04d-%02d', $validatedData['year'], $validatedData['month']);

            try {
                \DB::beginTransaction();

                // Handle image upload
                $imagePath = null;
                if ($request->hasFile('contribution_receipt_img')) {
                    $image = $request->file('contribution_receipt_img');
                    
                    // Additional security validation
                    $allowedMimes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
                    $fileMimeType = $image->getMimeType();
                    
                    if (!in_array($fileMimeType, $allowedMimes)) {
                        \DB::rollBack();
                        return redirect()->back()->with(['error' => true, 'message' => 'File harus berupa gambar (JPEG, PNG, GIF)']);
                    }
                    
                    // Verify it's actually an image by checking image properties
                    $imageInfo = @getimagesize($image->getRealPath());
                    if ($imageInfo === false) {
                        \DB::rollBack();
                        return redirect()->back()->with(['error' => true, 'message' => 'File yang diupload bukan gambar yang valid']);
                    }
                    
                    // Move to appropriate directory based on environment
                    if (app()->environment('production')) {
                        // Production: public_html structure
                        $dir = base_path('../../public_html/sip/contribution_receipts/');
                    } else {
                        // Local development: standard public folder
                        $dir = public_path('contribution_receipts/');
                    }
                    
                    if (!file_exists($dir)) {
                        mkdir($dir, 0755, true);
                    }
                    
                    $imageName = 'receipt_' . $unitId . '_' . $periode . '_' . time() . '.' . $image->getClientOriginalExtension();
                    $image->move($dir, $imageName);
                    $imagePath = 'contribution_receipts/' . $imageName;
                }

                // Check if contribution exists
                $existingContribution = Contribution::where('unit_id', $validatedData['unit_id'])
                    ->where('periode', $periode)
                    ->first();

                // Prepare data for update/create
                $contributionData = [
                    'contribution_amount' => $validatedData['contribution_amount'],
                    'pj_share' => $pjShare,
                    'pj_percentage' => 65.00,
                    'kas_share' => $kasShare,
                    'kas_percentage' => 20.00,
                    'saving_share' => $savingsShare,
                    'saving_percentage' => 15.00,
                    'difference' => $difference,
                    'revision_count' => $existingContribution ? ($existingContribution->revision_count + 1) : 1,
                    'updated_by' => auth()->user()->id,
                ];

                // Set created_by only for new records
                if (!$existingContribution) {
                    $contributionData['created_by'] = auth()->user()->id;
                } else {
                    $deleteExistingContribution = Contribution::where('id', $existingContribution->id)->delete();
                    if ($deleteExistingContribution === false) {
                        \DB::rollBack();
                        return redirect()->back()->with(['error' => true, 'message' => 'Gagal menghapus data kontribusi lama sebelum penyimpanan ulang']);
                    }
                    $deleteExistingContributionDetails = ContributionDetail::where('contribution_id', $existingContribution->id)->delete();
                    if ($deleteExistingContributionDetails === false) {
                        \DB::rollBack();
                        return redirect()->back()->with(['error' => true, 'message' => 'Gagal menghapus data detail kontribusi lama sebelum penyimpanan ulang']);
                    }
                    $contributionData['created_by'] = auth()->user()->id;
                }

                // Only update image path if a new image was uploaded
                if ($imagePath) {
                    $contributionData['contribution_receipt_img'] = $imagePath;
                }

                // Create or update contribution
                $contribution = Contribution::updateOrCreate(
                    [
                        'unit_id' => $validatedData['unit_id'],
                        'periode' => $periode,
                    ],
                    $contributionData
                );
                
                // Create or update contribution details
                foreach ($coachAttendance as &$data) {
                    // Check if detail exists
                    $existingDetail = ContributionDetail::where('contribution_id', $contribution->id)
                        ->where('coach_id', $data['coach']->id)
                        ->first();

                    $detailData = [
                        'multiplier' => $data['multiplier'],
                        'attendance' => $data['total_attendance'],
                        'is_pj' => $data['is_pj'],
                        'final_value' => $data['final_value'],
                        'amount_per_attendance' => $nominalPerMeeting,
                        'total' => $data['total_amount'],
                        'updated_by' => auth()->user()->id,
                    ];

                    // Set created_by only for new records
                    if (!$existingDetail) {
                        $detailData['created_by'] = auth()->user()->id;
                    }
                    // print_r($detailData);

                    ContributionDetail::updateOrCreate(
                        [
                            'contribution_id' => $contribution->id,
                            'coach_id' => $data['coach']->id,
                        ],
                        $detailData
                    );
                }

                \DB::commit();
                // After saving, redirect to GET request to show data from database
                return redirect()->route('receipt.contribution.unit.index', [
                    'unit_id' => $validatedData['unit_id'],
                    'month' => $validatedData['month'],
                    'year' => $validatedData['year'],
                    'contribution_amount' => $validatedData['contribution_amount'],
                    'tanpa_st' => $tanpaST ? 1 : 0,
                    'tanpa_ketua' => $tanpaKetua ? 1 : 0,

                ])->with(['error' => false, 'message' => 'Data kontribusi berhasil disimpan']);

            } catch (\Exception $e) {
                \DB::rollBack();
                return redirect()->back()->with(['error' => true, 'message' => 'Gagal menyimpan data kontribusi: ' . $e->getMessage()]);
            }
        }
        
        // If no unit selected, return view with units list
        if (!$unitId) {
            return view('pages.admin.attendance.receipt.contribution-unit', [
                'units' => $units,
                'month' => $month,
                'year' => $year,
                'unitData' => null,
                'contributionAmount' => $contributionAmount,
                'tanpa_st' => $tanpaST ? 1 : 0,
                'tanpa_ketua' => $tanpaKetua ? 1 : 0,

            ]);
        }

        // GET request: Check if data exists in database first
        $periode = sprintf('%04d-%02d', $year, $month);
        $existingContribution = \App\Models\Contribution::with(['contributionDetails.coach.ts', 'unit'])
            ->where('unit_id', $unitId)
            ->where('periode', $periode)
            ->first();

        $unit = \App\Models\Unit::findOrFail($unitId);

        // Get attendances for the unit in selected month (for attendance table display)
        $attendances = Attendance::with(['unit', 'attendanceDetails.coach.ts'])
            ->where('unit_id', $unitId)
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->whereNull('deleted_at')
            ->orderBy('attendance_date')
            ->get();

        // If data exists in DB, use it
        if ($existingContribution && $contributionAmount == $existingContribution->contribution_amount) {
            // Build coachAttendance array from database
            $coachAttendance = [];
            $totalAttendance = 0;
            $totalFinalValue = 0;
            $totalContribution = 0;

            foreach ($existingContribution->contributionDetails as $detail) {
                $coach = $detail->coach;
                
                // Build weeks data from attendances
                $weeks = [1 => [], 2 => [], 3 => [], 4 => [], 5 => []];
                foreach ($attendances as $attendance) {
                        $date = Carbon::parse($attendance->attendance_date);
                        $dayOfMonth = $date->day;
                        $firstDayOfMonthDow = $startDate->dayOfWeek; // 0 = Sunday
                        $week = (int) floor((($dayOfMonth + $firstDayOfMonthDow - 1) / 7)) + 1;
                        if ($week < 1) $week = 1;
                        if ($week > 5) $week = 5;

                    $isTraining = $attendance->attendance_status == 'training';
                    
                    if ($isTraining) {
                        foreach ($attendance->attendanceDetails as $attDetail) {
                            if ($attDetail->coach_id == $coach->id) {
                                $weeks[$week][] = [
                                    'date' => $date->toDateString(),
                                    'status' => $attendance->attendance_status,
                                    'reason' => $attendance->reason
                                ];
                            }
                        }
                    } else {
                        $weeks[$week][] = [
                            'date' => $date->toDateString(),
                            'status' => $attendance->attendance_status,
                            'reason' => $attendance->reason
                        ];
                    }
                }

                $coachAttendance[$coach->id] = [
                    'coach' => $coach,
                    'weeks' => $weeks,
                    'total_attendance' => $detail->attendance,
                    'multiplier' => $detail->multiplier,
                    'is_pj' => $detail->is_pj,
                    'final_value' => $detail->final_value,
                    'total_amount' => $detail->total,
                ];

                $totalAttendance += $detail->attendance;
                $totalFinalValue += $detail->final_value;
                $totalContribution += $detail->total;
            }

            return view('pages.admin.attendance.receipt.contribution-unit', [
                'units' => $units,
                'unit' => $unit,
                'month' => $month,
                'year' => $year,
                'coachAttendance' => $coachAttendance,
                'nominalPerMeeting' => $existingContribution->contributionDetails->first()->amount_per_attendance ?? 0,
                'totalContribution' => $totalContribution,
                'pjShare' => $existingContribution->pj_share,
                'kasShare' => $existingContribution->kas_share,
                'savingsShare' => $existingContribution->saving_share,
                'difference' => $existingContribution->difference,
                'unitData' => true,
                'contributionAmount' => $existingContribution->contribution_amount,
                'totalAttendance' => $totalAttendance,
                'totalFinalValue' => $totalFinalValue,
                'existingContribution' => $existingContribution,
                'createdAtComparison' => $this->getCreatedAtComparison($unitId, $periode, $existingContribution->created_at),
                'tanpa_st' => $tanpaST ? 1 : 0,
                'tanpa_ketua' => $tanpaKetua ? 1 : 0,

            ]);
        }

        // If no data in DB or different amount, calculate fresh data for preview
        // Get all coaches who attended in this month
        $coachIds = $attendances->pluck('attendanceDetails')->flatten()->pluck('coach_id')->unique();
        $coaches = \App\Models\Coach::with(['ts', 'tsVariant'])
            ->join('ts', 'coachs.ts_id', '=', 'ts.id')
            ->whereIn('coachs.id', $coachIds)
            ->orderBy('ts.ts_seq', 'desc')
            ->orderBy('coachs.name', 'asc')
            ->select('coachs.*')
            ->get();

        // Build attendance report per coach
        $coachAttendance = [];
        foreach ($coaches as $coach) {
            $coachAttendance[$coach->id] = [
                'coach' => $coach,
                'weeks' => [1 => [], 2 => [], 3 => [], 4 => [], 5 => []],
                'total_attendance' => 0
            ];
        }

        // Fill attendance dates
        foreach ($attendances as $attendance) {
            $date = Carbon::parse($attendance->attendance_date);
            $dayOfMonth = $date->day;
            $firstDayOfMonthDow = $startDate->dayOfWeek; // 0 = Sunday
            $week = (int) floor((($dayOfMonth + $firstDayOfMonthDow - 1) / 7)) + 1;
            if ($week < 1) $week = 1;
            if ($week > 5) $week = 5;

            $isTraining = $attendance->attendance_status == 'training';
            
            if ($isTraining) {
                foreach ($attendance->attendanceDetails as $detail) {
                    if (isset($coachAttendance[$detail->coach_id])) {
                        $coachAttendance[$detail->coach_id]['weeks'][$week][] = [
                            'date' => $date->toDateString(),
                            'status' => $attendance->attendance_status,
                            'reason' => $attendance->reason
                        ];
                        $coachAttendance[$detail->coach_id]['total_attendance']++;
                    }
                }
            } else {
                foreach ($coachAttendance as $coachId => &$coachData) {
                    $coachData['weeks'][$week][] = [
                        'date' => $date->toDateString(),
                        'status' => $attendance->attendance_status,
                        'reason' => $attendance->reason
                    ];
                }
            }
        }

        // Calculate contributions
        $totalFinalValue = 0;
        $totalAttendance = 0;
        
        foreach ($coachAttendance as &$data) {
            $coach = $data['coach'];
            $attendance = $data['total_attendance'];
            $multiplier = (float) ($coach->tsVariant->multiplier ?? 0);
            $isPJ = ($unit->pj_id == $coach->id) ? 1 : 0;
            
            $finalValue = $attendance * $multiplier + $isPJ;
            
            $data['multiplier'] = $multiplier;
            $data['is_pj'] = $isPJ;
            $data['final_value'] = $finalValue;
            
            $totalFinalValue += $finalValue;
            $totalAttendance += $data['total_attendance'];
        }
            
        // Calculate nominal per meeting from contribution amount
        $pjShare = $contributionAmount * 0.65;
        $kasShare = $contributionAmount * 0.20;
        $savingsShare = $contributionAmount * 0.15;
        $nominalPerMeeting = $totalFinalValue > 0 ? ($pjShare / $totalFinalValue) : 0;
        $nominalPerMeeting = floor($nominalPerMeeting / 100) * 100;
        $totalContribution = 0;
        
        // Second pass: calculate amounts
        foreach ($coachAttendance as &$data) {
            $totalAmount = $data['final_value'] * $nominalPerMeeting;
            $data['total_amount'] = $totalAmount;
            $totalContribution += $totalAmount;
        }
        
        $difference = $pjShare - $totalContribution;

        return view('pages.admin.attendance.receipt.contribution-unit', [
            'units' => $units,
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'coachAttendance' => $coachAttendance,
            'nominalPerMeeting' => $nominalPerMeeting,
            'totalContribution' => $totalContribution,
            'pjShare' => $pjShare,
            'kasShare' => $kasShare,
            'savingsShare' => $savingsShare,
            'difference' => $difference,
            'unitData' => true,
            'contributionAmount' => $contributionAmount,
            'totalAttendance' => $totalAttendance,
            'totalFinalValue' => $totalFinalValue,
            'existingContribution' => $existingContribution,
            'createdAtComparison' => $existingContribution ? $this->getCreatedAtComparison($unitId, $periode, $existingContribution->created_at) : null,
            'tanpa_st' => $tanpaST ? 1 : 0,
            'tanpa_ketua' => $tanpaKetua ? 1 : 0,

        ]);
    }

    public function contributionHistory(Request $request)
    {
        $user = auth()->user();
        $userRoles = $user->getRoleNames();
        
        // Get all units for filter
        $units = self::GetUnitList();
        
        // Build query
        $contributions = Contribution::with(['unit'])
            ->when(!$userRoles->contains('super-admin') && $userRoles->contains('pj-unit'), function ($query) use ($user) {
                $unitIds = \App\Models\Unit::where('pj_id', $user->coach_id)->pluck('id');
                return $query->whereIn('unit_id', $unitIds);
            })
            ->when($request->filled('unit_id'), function ($query) use ($request) {
                return $query->where('unit_id', $request->unit_id);
            })
            ->when($request->filled('periode'), function ($query) use ($request) {
                return $query->where('periode', 'like', $request->periode . '%');
            })
            ->orderBy('periode', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return view('pages.admin.attendance.receipt.contribution-history', [
            'contributions' => $contributions,
            'units' => $units
        ]);
    }

    public function deleteContribution($id)
    {
        try {
            $contribution = Contribution::findOrFail($id);
            
            // Delete contribution details first
            ContributionDetail::where('contribution_id', $id)->delete();
            
            // Delete contribution
            $contribution->delete();
            
            return response()->json([
                'error' => false,
                'message' => 'Data kontribusi berhasil dihapus'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => true,
                'message' => 'Gagal menghapus data kontribusi: ' . $e->getMessage()
            ], 500);
        }
    }

    public function attendancePercentageReport(Request $request)
    {
        // Handle month picker format (YYYY-MM)
        $startPeriod = $request->get('start_period', date('Y') . '-01');
        $endPeriod = $request->get('end_period', date('Y') . '-12');
        $tsFrom = $request->get('ts_from');
        $tsTo = $request->get('ts_to');
        $isShowKaIndra = $request->get('is_ketua', false);
        
        // Extract year and month from period
        $startDate = Carbon::parse($startPeriod . '-01');
        $endDate = Carbon::parse($endPeriod . '-01')->endOfMonth();
        
        // Get all belt levels for filter (urut dari jenjang tertinggi)
        $tsList = \App\Models\Ts::orderByDesc('ts_seq')->orderBy('name')->get();

        // Resolve rentang tingkatan sabuk berdasarkan ts_seq (urutan bebas, mis. PMT -> SM)
        $tsSeqById = $tsList->pluck('ts_seq', 'id');
        $tsFromSeq = ($tsFrom && $tsSeqById->has($tsFrom)) ? (int) $tsSeqById[$tsFrom] : null;
        $tsToSeq = ($tsTo && $tsSeqById->has($tsTo)) ? (int) $tsSeqById[$tsTo] : null;
        $tsRangeSql = '';
        $tsRangeBindings = [];
        if ($tsFromSeq !== null && $tsToSeq !== null) {
            $tsRangeSql = ' AND ts.ts_seq BETWEEN ? AND ?';
            $tsRangeBindings = [min($tsFromSeq, $tsToSeq), max($tsFromSeq, $tsToSeq)];
        } elseif ($tsFromSeq !== null) {
            $tsRangeSql = ' AND ts.ts_seq >= ?';
            $tsRangeBindings = [$tsFromSeq];
        } elseif ($tsToSeq !== null) {
            $tsRangeSql = ' AND ts.ts_seq <= ?';
            $tsRangeBindings = [$tsToSeq];
        }
        
        // Get Kalideres unit ID
        $kalideresUnitId = 'a0cc1baa-2345-4c29-b2e9-5cb47b770f2b';

        // Total sesi latihan seluruh periode (pembagi yang sama untuk semua pelatih).
        // Jangan dijumlahkan dari bulan yang hanya dimiliki masing-masing pelatih.
        $sessionTotals = \DB::selectOne("
            SELECT
                COALESCE(SUM(CASE WHEN CAST(unit_id AS BINARY(16)) <> CAST(? AS BINARY(16)) THEN 1 ELSE 0 END), 0) AS total_sesi_unit,
                COALESCE(SUM(CASE WHEN CAST(unit_id AS BINARY(16)) = CAST(? AS BINARY(16)) THEN 1 ELSE 0 END), 0) AS total_sesi_kalideres
            FROM attendances
            WHERE deleted_at IS NULL
              AND attendance_status = 'training'
              AND attendance_date BETWEEN ? AND ?
        ", [
            $kalideresUnitId, $kalideresUnitId,
            $startDate->toDateString(), $endDate->toDateString()
        ]);
        $totalSesiUnit = (int) $sessionTotals->total_sesi_unit;
        $totalSesiAlmaka = (int) $sessionTotals->total_sesi_kalideres;
        
        // Execute raw SQL query
        $results = \DB::select("
           WITH monthly_sessions AS (
            SELECT
                DATE_FORMAT(a.attendance_date, '%Y-%m') AS periode,
                SUM(CASE
                    WHEN CAST(a.unit_id AS BINARY(16)) <> CAST(? AS BINARY(16))
                    THEN 1 ELSE 0
                    END) AS total_sesi_unit_bulan,
                SUM(CASE
                    WHEN CAST(a.unit_id AS BINARY(16)) = CAST(? AS BINARY(16))
                    THEN 1 ELSE 0
                    END) AS total_sesi_kalideres_bulan
            FROM attendances a
            WHERE
                a.deleted_at IS NULL
                AND a.attendance_status = 'training'
                AND a.attendance_date BETWEEN ? AND ?
            GROUP BY
                periode
            )

            SELECT
            q.periode,
            q.coach_id,
            q.nama_pelatih,
            q.tingkatan_sabuk,
            q.ts_seq,
            q.kehadiran_di_unit,
            q.kehadiran_di_kalideres,

            /* total sesi per bulan (dari attendances) */
            COALESCE(ms.total_sesi_unit_bulan, 0)      AS total_sesi_unit_bulan,
            COALESCE(ms.total_sesi_kalideres_bulan, 0) AS total_sesi_kalideres_bulan

            FROM (
            SELECT
                DATE_FORMAT(a.attendance_date, '%Y-%m') AS periode,
                u.id AS coach_id,
                u.name AS nama_pelatih,
                ts.name AS tingkatan_sabuk,
                ts.ts_seq AS ts_seq,

                /* Kehadiran di semua unit selain Kalideres */
                COALESCE(SUM(
                CASE
                    WHEN a.id IS NOT NULL
                    AND CAST(a.unit_id AS BINARY(16)) <> CAST(? AS BINARY(16))
                    THEN 1 ELSE 0
                END
                ), 0) AS kehadiran_di_unit,

                /* Kehadiran di unit Kalideres */
                COALESCE(SUM(
                CASE
                    WHEN a.id IS NOT NULL
                    AND CAST(a.unit_id AS BINARY(16)) = CAST(? AS BINARY(16))
                    THEN 1 ELSE 0
                END
                ), 0) AS kehadiran_di_kalideres

            FROM coachs u
            JOIN ts ON ts.id = u.ts_id

            LEFT JOIN attendance_details ad
                ON ad.coach_id = u.id
            AND ad.deleted_at IS NULL

            LEFT JOIN attendances a
                ON a.id = ad.attendance_id
            AND a.deleted_at IS NULL
            AND a.attendance_status = 'training'
            AND a.attendance_date BETWEEN ? AND ?

            WHERE 1=1
                 ". $tsRangeSql . ($isShowKaIndra?"":" AND u.name !='Indra Madya Permana'"). " 

            GROUP BY
                periode, u.id, u.name, ts.name, ts.ts_seq
            ) q
            LEFT JOIN monthly_sessions ms
            ON ms.periode = q.periode

            ORDER BY
            q.periode ASC,
            q.ts_seq DESC,
            q.nama_pelatih ASC;

        ", array_merge(
            [
                $kalideresUnitId, $kalideresUnitId,
                $startDate->toDateString(), $endDate->toDateString()
            ],
            [
                $kalideresUnitId, $kalideresUnitId,
                $startDate->toDateString(), $endDate->toDateString()
            ],
            $tsRangeBindings
        ));
        
        // Generate all months in the selected range
        $months = [];
        $current = $startDate->copy();
        while ($current->lte($endDate)) {
            $months[] = $current->format('Y-m');
            $current->addMonth();
        }
        
        // Transform data: Group by coach and pivot by month
        $coaches = [];
        
        foreach ($results as $row) {
            $coachKey = $row->coach_id;
            
            if (!isset($coaches[$coachKey])) {
                $coaches[$coachKey] = [
                    'coach_id' => $row->coach_id,
                    'nama_pelatih' => $row->nama_pelatih,
                    'tingkatan_sabuk' => $row->tingkatan_sabuk,
                    'ts_seq' => (int) $row->ts_seq,
                    'months' => []
                ];
            }
            
            // Add monthly data
            $coaches[$coachKey]['months'][$row->periode] = [
                'kehadiran_di_unit' => $row->kehadiran_di_unit,
                'kehadiran_di_kalideres' => $row->kehadiran_di_kalideres,
                'total_sesi_unit_bulan' => $row->total_sesi_unit_bulan,
                'total_sesi_kalideres_bulan' => $row->total_sesi_kalideres_bulan
            ];
        }
        
        // Convert to indexed array
        $coaches = array_values($coaches);

        // Hitung total per pelatih untuk kebutuhan sorting
        foreach ($coaches as &$coach) {
            $totalUnit = 0;
            $totalAlmaka = 0;
            foreach ($coach['months'] as $monthData) {
                $totalUnit += (int) ($monthData['kehadiran_di_unit'] ?? 0);
                $totalAlmaka += (int) ($monthData['kehadiran_di_kalideres'] ?? 0);
            }
            $coach['total_unit'] = $totalUnit;
            $coach['total_almaka'] = $totalAlmaka;
            $coach['total_all'] = $totalUnit + $totalAlmaka;
        }
        unset($coach);

        // Sort berdasarkan kolom Total Unit / Total Almaka / Total (opsional via query string)
        $sortMap = [
            'total_unit' => 'total_unit',
            'total_almaka' => 'total_almaka',
            'total' => 'total_all',
        ];
        $sortKey = $request->get('sort');
        $sortColumn = $sortMap[$sortKey] ?? null;
        $sortDirection = strtolower((string) $request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        usort($coaches, function ($a, $b) use ($sortColumn, $sortDirection) {
            if ($sortColumn !== null) {
                $cmp = $a[$sortColumn] <=> $b[$sortColumn];
                if ($cmp !== 0) {
                    return $sortDirection === 'asc' ? $cmp : -$cmp;
                }
            }
            if ($a['ts_seq'] === $b['ts_seq']) {
                return strcmp($a['nama_pelatih'], $b['nama_pelatih']);
            }
            return $b['ts_seq'] <=> $a['ts_seq'];
        });

        return view('pages.admin.attendance.report.attendance-percentage', [
            'coaches' => $coaches,
            'months' => $months,
            'startPeriod' => $startPeriod,
            'endPeriod' => $endPeriod,
            'tsFrom' => $tsFromSeq !== null ? $tsFrom : null,
            'tsTo' => $tsToSeq !== null ? $tsTo : null,
            'tsList' => $tsList,
            'totalSesiUnit' => $totalSesiUnit,
            'totalSesiAlmaka' => $totalSesiAlmaka,
            'sort' => $sortColumn ? $sortKey : null,
            'sortDirection' => $sortDirection,
        ]);
    }

    private function getContributionPerCoachRaw($startPeriod, $endPeriod)
    {
        return \DB::select(
            "SELECT c.id AS coach_id, c.name AS nama_pelatih, ts.alias AS tingkatan_sabuk, ts.ts_seq, cn.periode, COALESCE(SUM(cd.total),0) AS total
            FROM coachs c
            JOIN ts ts ON c.ts_id = ts.id
            LEFT JOIN contribution_details cd ON cd.coach_id = c.id and cd.deleted_at IS NULL
            LEFT JOIN contributions cn ON cn.id = cd.contribution_id AND cn.periode BETWEEN ? AND ? and cn.deleted_at IS NULL
            GROUP BY c.id, c.name, ts.alias, ts.ts_seq, cn.periode
            ORDER BY cn.periode ASC, ts.ts_seq DESC, c.name ASC",
            [$startPeriod, $endPeriod]
        );
    }

    public function contributionPerCoach(Request $request)
    {
        // Handle month picker format (YYYY-MM)
        $startPeriod = $request->get('start_period', date('Y') . '-01');
        $endPeriod = $request->get('end_period', date('Y') . '-12');

        // Build months list
        $startDate = Carbon::parse($startPeriod . '-01');
        $endDate = Carbon::parse($endPeriod . '-01')->endOfMonth();
        $months = [];
        $current = $startDate->copy();
        while ($current->lte($endDate)) {
            $months[] = $current->format('Y-m');
            $current->addMonth();
        }

        // Run aggregated query: sum per coach per periode
        $results = $this->getContributionPerCoachRaw($startPeriod, $endPeriod);

        // Pivot results into coaches array initialized with zeroes for all months
        $coaches = [];
        foreach ($results as $row) {
            $key = $row->coach_id;
            if (!isset($coaches[$key])) {
                $coaches[$key] = [
                    'coach_id' => $row->coach_id,
                    'nama_pelatih' => $row->nama_pelatih,
                    'tingkatan_sabuk' => $row->tingkatan_sabuk,
                    'ts_seq' => (int) $row->ts_seq,
                    'months' => array_fill_keys($months, 0),
                ];
            }

            if ($row->periode) {
                $coaches[$key]['months'][$row->periode] = (float) $row->total;
            }
        }

        // Ensure all coaches are listed (including those with zero contributions)
        $allCoaches = \App\Models\Coach::with('ts')
            ->orderByDesc('ts.ts_seq')
            ->join('ts', 'coachs.ts_id', '=', 'ts.id')
            ->orderBy('coachs.name')
            ->select('coachs.*')
            ->get();

        foreach ($allCoaches as $coach) {
            if (!isset($coaches[$coach->id])) {
                $coaches[$coach->id] = [
                    'coach_id' => $coach->id,
                    'nama_pelatih' => $coach->name,
                    'tingkatan_sabuk' => $coach->ts->name ?? '',
                    'ts_seq' => $coach->ts->ts_seq ?? 0,
                    'months' => array_fill_keys($months, 0),
                ];
            }
        }

        // Convert to indexed array and sort by ts_seq desc then coach name asc
        $coaches = array_values($coaches);
        usort($coaches, function ($a, $b) {
            if ($a['ts_seq'] === $b['ts_seq']) {
                return strcmp($a['nama_pelatih'], $b['nama_pelatih']);
            }
            return $b['ts_seq'] <=> $a['ts_seq'];
        });

        return view('pages.admin.attendance.report.contribution-summary', [
            'coaches' => $coaches,
            'months' => $months,
            'startPeriod' => $startPeriod,
            'endPeriod' => $endPeriod,
        ]);
    }

    public function topContribution(Request $request)
    {
        // Handle month picker format (YYYY-MM)
        $startPeriod = $request->get('start_period', date('Y') . '-01');
        $endPeriod = $request->get('end_period', date('Y') . '-12');
        $type = $request->get('type', 'greatest'); // greatest or lowest

        // Build months list
        $startDate = Carbon::parse($startPeriod . '-01');
        $endDate = Carbon::parse($endPeriod . '-01')->endOfMonth();
        $months = [];
        $current = $startDate->copy();
        while ($current->lte($endDate)) {
            $months[] = $current->format('Y-m');
            $current->addMonth();
        }

        // Get raw results
        $results = $this->getContributionPerCoachRaw($startPeriod, $endPeriod);

        // Pivot results into coaches array
        $coaches = [];
        foreach ($results as $row) {
            $key = $row->coach_id;
            if (!isset($coaches[$key])) {
                $coaches[$key] = [
                    'coach_id' => $row->coach_id,
                    'nama_pelatih' => $row->nama_pelatih,
                    'tingkatan_sabuk' => $row->tingkatan_sabuk,
                    'ts_seq' => (int) $row->ts_seq,
                    'months' => array_fill_keys($months, 0),
                    'total_contribution' => 0,
                ];
            }

            if ($row->periode) {
                $coaches[$key]['months'][$row->periode] = (float) $row->total;
                $coaches[$key]['total_contribution'] += (float) $row->total;
            }
        }

        // Sort by total contribution
        $coaches = array_values($coaches);
        usort($coaches, function ($a, $b) {
            if ($a['total_contribution'] === $b['total_contribution']) {
                return strcmp($a['nama_pelatih'], $b['nama_pelatih']);
            }
            return $b['total_contribution'] <=> $a['total_contribution'];
        });

        // Filter top 10 or bottom 10
        if ($type === 'lowest') {
            $coaches = array_reverse($coaches);
        }
        $coaches = array_slice($coaches, 0, 10);

        $pageTitle = $type === 'greatest' ? '10 Teratas Kontribusi Pelatih' : '10 Terendah Kontribusi Pelatih';

        return view('pages.admin.attendance.report.top-contribution', [
            'coaches' => $coaches,
            'months' => $months,
            'startPeriod' => $startPeriod,
            'endPeriod' => $endPeriod,
            'type' => $type,
            'pageTitle' => $pageTitle,
        ]);
    }

    public function contributionApprove($id){
        $contribution = Contribution::where('id',$id);
        if ($contribution->update(['is_transfer' => true])) {
            return redirect()->back()->with([
                'error' => false,
                'message' => 'Kontribusi berhasil disetujui.'
            ]);
        }

        return redirect()->back()->with([
                'error' => true,
                'message' => 'Kontribusi gagal disetujui.'
            ]);
    }

    private function calculateAverageCreatedAtComparison($unitId, $currentPeriode)
    {
        // Get the current period's year and month
        [$currentYear, $currentMonth] = explode('-', $currentPeriode);
        
        // Get 6 months back from current period
        $sixMonthsAgo = Carbon::create($currentYear, $currentMonth, 1)->subMonths(6);
        
        // Get contributions from 6 months ago to current month (excluding current period)
        $pastContributions = Contribution::where('unit_id', $unitId)
            ->where('periode', '!=', $currentPeriode)
            ->whereBetween('periode', [
                $sixMonthsAgo->format('Y-m'),
                Carbon::create($currentYear, $currentMonth, 1)->subMonth()->format('Y-m')
            ])
            ->get();
        if ($pastContributions->isEmpty()) {
            return null;
        }

        // Collect day of month from created_at dates only
        $createdDays = [];
        
        foreach ($pastContributions as $contribution) {
            $createdDate = Carbon::parse($contribution->created_at);
            // Extract only the day of month (1-31)
            $day = $createdDate->day;
            $createdDays[] = $day;
        }
        
        // Calculate average day
        $averageDay = round(array_sum($createdDays) / count($createdDays));
        
        return [
            'average_day' => $averageDay,
            'count' => count($pastContributions),
            'created_days' => $createdDays
        ];
    }

    private function getCreatedAtComparison($unitId, $currentPeriode, $currentCreatedAt)
    {
        $averageData = $this->calculateAverageCreatedAtComparison($unitId, $currentPeriode);
        if (!$averageData) {
            return null;
        }

        // Get day of month from current created_at
        $currentDay = Carbon::parse($currentCreatedAt)->day;
        $averageDay = $averageData['average_day'];
        $daysDifference = abs($currentDay - $averageDay);

        if ($currentDay < $averageDay) {
            $label = "Lebih Cepat {$daysDifference} Hari Dari Rata-Rata Hitung 6 Bulan Terakhir, Rata-rata hitung kontribusi pada tanggal {$averageDay}";
            $isFaster = true;
        } else {
            $label = "Lebih Lambat {$daysDifference} Hari Dari Rata-Rata Hitung 6 Bulan Terakhir, Rata-rata hitung kontribusi pada tanggal {$averageDay}";
            $isFaster = false;
        }

        return [
            'label' => $label,
            'is_faster' => $isFaster,
            'days_difference' => $daysDifference,
            'current_day' => $currentDay,
            'average_day' => $averageDay
        ];
    }
}
