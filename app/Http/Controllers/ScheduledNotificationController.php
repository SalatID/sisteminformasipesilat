<?php

namespace App\Http\Controllers;

use App\Http\Requests\ScheduledNotificationRequest;
use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationException;
use App\Models\ScheduledNotificationReminder;
use App\Models\ScheduledNotificationRun;
use App\Services\Notification\Reminder\AnnouncementSender;
use App\Services\Notification\Reminder\ReminderCalculator;
use App\Services\Notification\Reminder\ReminderPlanner;
use App\Services\Notification\Reminder\ReminderRunner;
use App\Services\Notification\Schedule\CancelOutcome;
use App\Services\Notification\Schedule\CancelScheduleService;
use App\Services\Notification\Schedule\MessageTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/**
 * CRUD jadwal latihan (reminder) + aksi per tanggal:
 * ubah jam/tempat, batalkan (libur), tanggal khusus, dan kirim ulang pengumuman.
 */
class ScheduledNotificationController extends Controller
{
    public function __construct(
        private readonly ReminderPlanner $planner,
        private readonly ReminderCalculator $calculator,
        private readonly CancelScheduleService $cancelService,
        private readonly AnnouncementSender $announcer,
        private readonly MessageTemplate $template,
        private readonly ReminderRunner $runner,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $schedules = ScheduledNotification::query()
            ->with(['reminders', 'targets'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhere('location', 'like', '%'.$search.'%')
                        ->orWhereHas('targets', function ($targets) use ($search) {
                            $targets->where('chat_id', 'like', '%'.$search.'%')
                                ->orWhere('label', 'like', '%'.$search.'%');
                        });
                });
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $schedules->getCollection()->each(function (ScheduledNotification $schedule) {
            $schedule->setAttribute('next_training_at', $this->nextTrainingAt($schedule));
        });

        return view('pages.admin.scheduled-notification.index', compact('schedules', 'search', 'status'));
    }

    public function create(): View
    {
        return view('pages.admin.scheduled-notification.form', [
            'schedule' => new ScheduledNotification([
                'time' => '19:30',
                'end_time' => '21:30',
                'days_of_week' => [3],
                'start_date' => now()->toDateString(),
                'is_active' => true,
                'message' => (string) config('notifications.schedules.default_training_message'),
            ]),
            'targets' => [['chat_id' => '', 'label' => '']],
            'reminders' => [['value' => 1, 'unit' => 'day']],
        ]);
    }

    public function store(ScheduledNotificationRequest $request): RedirectResponse
    {
        $payload = $request->payload();
        $targets = $payload['targets'];
        $reminders = $payload['reminders'];
        unset($payload['targets'], $payload['reminders']);

        $payload['code'] = ScheduledNotification::generateCode($payload['name']);
        $payload['created_by'] = auth()->id();

        try {
            $schedule = DB::transaction(function () use ($payload, $targets, $reminders) {
                $schedule = ScheduledNotification::create($payload);
                $schedule->syncTargets($targets);
                $this->syncReminders($schedule, $reminders);

                return $schedule;
            });
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with([
                'error' => true,
                'message' => 'Gagal menyimpan jadwal: '.$e->getMessage(),
            ]);
        }

        $planned = $this->planner->plan($schedule);

        return redirect()->route('scheduled-notification.show', $schedule->id)->with([
            'error' => false,
            'message' => "Jadwal {$schedule->name} ({$schedule->code}) dibuat dengan {$planned} pengingat terjadwal.",
        ]);
    }

    public function show(string $id): View|RedirectResponse
    {
        $schedule = $this->find($id);

        if (! $schedule) {
            return $this->notFound();
        }

        $schedule->load(['reminders', 'targets', 'exceptions']);

        $exceptions = $schedule->exceptions->keyBy(
            fn (ScheduledNotificationException $exception) => $exception->activity_date->format('Y-m-d'),
        );

        $runs = $schedule->runs()
            ->whereNotNull('reminder_id')
            ->orderBy('occurrence_at')
            ->get()
            ->groupBy(fn (ScheduledNotificationRun $run) => $run->activity_at->format('Y-m-d'));

        $upcoming = collect($this->calculator->trainingDates($schedule))
            ->map(function (array $row) use ($schedule, $runs, $exceptions) {
                $key = $row['date']->format('Y-m-d');
                [$hour, $minute] = explode(':', $row['time']);
                $activityAt = $row['date']->setTime((int) $hour, (int) $minute);
                $now = $this->now();

                $items = $schedule->reminders->map(function (ScheduledNotificationReminder $reminder) use ($runs, $key, $activityAt, $now) {
                    $run = $runs->get($key, collect())->firstWhere('reminder_id', $reminder->id);
                    $deliverAt = $activityAt->subMinutes((int) $reminder->offset_minutes);

                    return [
                        'reminder' => $reminder,
                        'run' => $run,
                        'activity_at' => $activityAt,
                        'deliver_at' => $deliverAt,
                        'passed' => $deliverAt->lessThan($now),
                    ];
                });

                return [
                    'date' => $row['date'],
                    'time' => $row['time'],
                    'end_time' => $row['end_time'] ?? '',
                    'is_extra' => $row['is_extra'],
                    'exception' => $exceptions->get($key),
                    'runs' => $runs->get($key, collect()),
                    'items' => $items,
                ];
            })
            ->sortBy(fn (array $row) => $row['date']->timestamp)
            ->take(20)
            ->values();

        $cancelled = $schedule->exceptions
            ->filter(fn (ScheduledNotificationException $exception) => $exception->isCancelled())
            ->filter(fn (ScheduledNotificationException $exception) => $exception->activity_date->greaterThanOrEqualTo(now()->startOfDay()))
            ->sortBy('activity_date')
            ->take(10)
            ->values();

        $history = $schedule->runs()
            ->whereNotNull('reminder_id')
            ->orderByDesc('activity_at')
            ->orderByDesc('occurrence_at')
            ->limit(20)
            ->get();

        return view('pages.admin.scheduled-notification.show', [
            'schedule' => $schedule,
            'upcoming' => $upcoming,
            'cancelled' => $cancelled,
            'history' => $history,
            'previewTraining' => $this->template->render(
                $this->template->trainingMessage($schedule),
                $this->template->sampleValues($schedule, null, $this->calculator),
            ),
        ]);
    }

    public function edit(string $id): View|RedirectResponse
    {
        $schedule = $this->find($id);

        if (! $schedule) {
            return $this->notFound();
        }

        $schedule->load('reminders');

        $reminders = $schedule->reminders
            ->map(fn (ScheduledNotificationReminder $reminder) => $this->splitOffset((int) $reminder->offset_minutes))
            ->values()
            ->all();

        return view('pages.admin.scheduled-notification.form', [
            'schedule' => $schedule,
            'targets' => $schedule->targetList(),
            'reminders' => $reminders === [] ? [['value' => 1, 'unit' => 'day']] : $reminders,
        ]);
    }

    public function update(ScheduledNotificationRequest $request, string $id): RedirectResponse
    {
        $schedule = $this->find($id);

        if (! $schedule) {
            return $this->notFound();
        }

        $payload = $request->payload();
        $targets = $payload['targets'];
        $reminders = $payload['reminders'];
        unset($payload['targets'], $payload['reminders']);

        $schedule->fill($payload);

        try {
            DB::transaction(function () use ($schedule, $targets, $reminders) {
                $schedule->save();
                $schedule->syncTargets($targets);
                $this->syncReminders($schedule, $reminders);
            });
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with([
                'error' => true,
                'message' => 'Gagal memperbarui jadwal: '.$e->getMessage(),
            ]);
        }

        $result = $this->planner->refresh($schedule);

        return redirect()->route('scheduled-notification.show', $schedule->id)->with([
            'error' => false,
            'message' => "Jadwal diperbarui: {$result['deleted']} jadwal pengingat lama diganti, {$result['created']} dibuat baru.",
        ]);
    }

    public function destroy(string $id): RedirectResponse
    {
        $schedule = $this->find($id);

        if (! $schedule) {
            return $this->notFound();
        }

        $cancelled = $this->planner->cancelPending($schedule, 'jadwal dihapus');
        $schedule->delete();

        return redirect()->route('scheduled-notification.index')->with([
            'error' => false,
            'message' => "Jadwal {$schedule->name} dihapus ({$cancelled} pengingat dibatalkan).",
        ]);
    }

    public function toggle(string $id): RedirectResponse
    {
        $schedule = $this->find($id);

        if (! $schedule) {
            return $this->notFound();
        }

        $schedule->is_active = ! $schedule->is_active;
        $schedule->save();

        if (! $schedule->is_active) {
            $cancelled = $this->planner->cancelPending($schedule, 'jadwal dinonaktifkan');

            return back()->with(['error' => false, 'message' => "Jadwal dinonaktifkan ({$cancelled} pengingat dibatalkan)."]);
        }

        // Pembatalan karena penonaktifan (bukan libur admin) dibuang agar
        // pengingat mendatang bisa dijadwalkan ulang.
        ScheduledNotificationRun::query()
            ->where('scheduled_notification_id', $schedule->id)
            ->where('status', ScheduledNotificationRun::STATUS_CANCELLED)
            ->where('cancel_reason', 'jadwal dinonaktifkan')
            ->whereDate('activity_at', '>=', $this->today()->toDateString())
            ->delete();

        $result = $this->planner->refresh($schedule);

        return back()->with(['error' => false, 'message' => "Jadwal diaktifkan kembali ({$result['created']} pengingat dijadwalkan)."]);
    }

    /**
     * Kirim pesan percobaan ke semua chat tujuan (mode test mengikuti config).
     */
    public function test(string $id): RedirectResponse
    {
        $schedule = $this->find($id);

        if (! $schedule) {
            return $this->notFound();
        }

        $schedule->load('reminders');

        $text = $this->template->render(
            $this->template->trainingMessage($schedule),
            $this->template->sampleValues($schedule, null, $this->calculator),
        );

        $result = $this->announcer->sendTest($schedule, $text);
        $targets = $schedule->chatIds();

        return back()->with([
            'error' => ! $result->success,
            'message' => $result->success
                ? count($targets).' pesan percobaan terkirim ke: '.implode(', ', $targets).'.'
                : 'Pesan percobaan gagal dikirim: '.($result->error ?? 'tanpa keterangan'),
        ]);
    }

    public function replan(string $id): RedirectResponse
    {
        $schedule = $this->find($id);

        if (! $schedule) {
            return $this->notFound();
        }

        $result = $this->planner->refresh($schedule);

        return back()->with([
            'error' => ! $schedule->is_active,
            'message' => $schedule->is_active
                ? "Pengingat disusun ulang: {$result['created']} baru, {$result['deleted']} dibersihkan."
                : 'Jadwal sedang nonaktif; aktifkan dulu untuk menyusun pengingat.',
        ]);
    }

    /**
     * Ubah jam/tempat satu tanggal (latihan tetap ada).
     */
    public function changeDate(Request $request, string $id, string $date): RedirectResponse
    {
        $schedule = $this->find($id);
        $day = $this->parseDate($date);

        if (! $schedule || ! $day) {
            return $this->notFound();
        }

        $validated = $request->validate([
            'time' => ['required', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'location' => ['nullable', 'string', 'max:500'],
            'note' => ['required', 'string', 'min:3', 'max:255'],
            'announce' => ['nullable', 'boolean'],
        ], [
            'note.required' => 'Alasan perubahan wajib diisi.',
        ]);

        if ($day->lessThan($this->today())) {
            return back()->with(['error' => true, 'message' => 'Tanggal tersebut sudah lewat.']);
        }

        $exception = ScheduledNotificationException::firstOrNew([
            'scheduled_notification_id' => $schedule->id,
            'activity_date' => $day->toDateString(),
        ]);

        $exception->forceFill([
            'training_time' => $validated['time'],
            'end_time' => ($validated['end_time'] ?? null) ?: null,
            'location' => ($validated['location'] ?? '') !== '' ? $validated['location'] : null,
            'note' => $validated['note'],
        ])->save();

        $this->planner->refresh($schedule);

        $announceSent = null;

        if ((bool) ($validated['announce'] ?? false)) {
            $announceSent = $this->announcer->announceChange($exception->refresh())->success;
        }

        return back()->with([
            'error' => $announceSent === false,
            'message' => $announceSent === false
                ? 'Perubahan disimpan, tetapi pengumuman perubahan gagal dikirim.'
                : 'Perubahan jam/tempat disimpan'.($announceSent ? ' dan pengumuman perubahan sudah dikirim.' : '.'),
        ]);
    }

    /**
     * Batalkan satu tanggal (libur).
     */
    public function cancelDate(Request $request, string $id, string $date): RedirectResponse
    {
        $schedule = $this->find($id);
        $day = $this->parseDate($date);

        if (! $schedule || ! $day) {
            return $this->notFound();
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'announce' => ['nullable', 'boolean'],
        ], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.min' => 'Alasan minimal 3 karakter.',
        ]);

        $outcome = $this->cancelService->cancelDate(
            $schedule,
            $day,
            $validated['reason'],
            auth()->user()?->email ?? 'web',
            (bool) ($validated['announce'] ?? true),
        );

        if ($outcome->isCancelled()) {
            return back()->with([
                'error' => false,
                'message' => $outcome->announcementSent
                    ? 'Tanggal dibatalkan dan pengumuman libur sudah dikirim.'
                    : 'Tanggal dibatalkan, tetapi pengumuman libur gagal dikirim. Coba "Kirim ulang pengumuman".',
            ]);
        }

        return back()->with(['error' => true, 'message' => $this->cancelErrorMessage($outcome)]);
    }

    /**
     * Hapus pengecualian (kembali ke pola normal).
     */
    public function resetDate(string $id, string $date): RedirectResponse
    {
        $schedule = $this->find($id);
        $day = $this->parseDate($date);

        if (! $schedule || ! $day) {
            return $this->notFound();
        }

        $deleted = $schedule->exceptions()
            ->where('activity_date', $day->toDateString())
            ->delete();

        $this->planner->refresh($schedule);

        return back()->with([
            'error' => $deleted === 0,
            'message' => $deleted > 0 ? 'Perubahan tanggal dihapus; jadwal kembali ke pola normal.' : 'Tidak ada perubahan pada tanggal tersebut.',
        ]);
    }

    public function announceDate(string $id, string $date): RedirectResponse
    {
        $schedule = $this->find($id);
        $day = $this->parseDate($date);

        if (! $schedule || ! $day) {
            return $this->notFound();
        }

        $exception = $schedule->exceptions()
            ->where('activity_date', $day->toDateString())
            ->first();

        if (! $exception || ! $exception->isCancelled()) {
            return back()->with(['error' => true, 'message' => 'Tanggal ini belum dibatalkan.']);
        }

        $result = $this->announcer->announceHoliday($exception);

        return back()->with([
            'error' => ! $result->success,
            'message' => $result->success
                ? 'Pengumuman libur berhasil dikirim.'
                : 'Pengumuman libur gagal dikirim: '.($result->error ?? 'tanpa keterangan'),
        ]);
    }

    /**
     * Kirim satu pengingat sekarang (mis. jam kirimnya sudah lewat sebelum
     * jadwal dibuat, sehingga run tidak pernah terbentuk).
     */
    public function sendNow(string $id, string $date, string $reminderId): RedirectResponse
    {
        $schedule = $this->find($id);
        $day = $this->parseDate($date);

        if (! $schedule || ! $day) {
            return $this->notFound();
        }

        $reminder = $schedule->reminders()->find($reminderId);

        if (! $reminder) {
            return back()->with(['error' => true, 'message' => 'Pengingat tidak ditemukan pada jadwal ini.']);
        }

        if ($day->lessThan($this->today())) {
            return back()->with(['error' => true, 'message' => 'Tanggal tersebut sudah lewat.']);
        }

        $effective = $this->calculator->effectiveFor($schedule, $day);
        $activityAt = $day->setTimeFromTimeString($effective['time'].':00');

        $run = ScheduledNotificationRun::firstOrNew([
            'reminder_id' => $reminder->id,
            'activity_at' => $activityAt->format('Y-m-d H:i:s'),
        ]);

        if ($run->exists && $run->status === ScheduledNotificationRun::STATUS_SENT) {
            return back()->with(['error' => true, 'message' => 'Pengingat ini sudah terkirim.']);
        }

        $run->fill([
            'scheduled_notification_id' => $schedule->id,
            'offset_minutes' => $reminder->offset_minutes,
            'occurrence_at' => $this->now()->format('Y-m-d H:i:s'),
            'status' => ScheduledNotificationRun::STATUS_PENDING,
            'attempts' => 0,
            'next_attempt_at' => null,
            'last_error' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
        ])->save();

        $report = $this->runner->run([
            'schedule_id' => $schedule->id,
            'run_id' => $run->id,
            'force' => true,
            'limit' => 1,
        ]);

        return back()->with([
            'error' => ($report['sent'] ?? 0) < 1,
            'message' => ($report['sent'] ?? 0) >= 1
                ? 'Pengingat '.$reminder->label().' berhasil dikirim sekarang.'
                : 'Gagal mengirim pengingat. Periksa kolom error pada riwayat.',
        ]);
    }

    /**
     * Tambah satu tanggal latihan di luar pola (mis. pindah hari).
     */
    public function extraDate(Request $request, string $id): RedirectResponse
    {
        $schedule = $this->find($id);

        if (! $schedule) {
            return $this->notFound();
        }

        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'location' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'date.after_or_equal' => 'Tanggal tambahan tidak boleh di masa lalu.',
        ]);

        $day = $this->parseDate($validated['date']);

        if (! $day) {
            return back()->with(['error' => true, 'message' => 'Tanggal tidak valid.']);
        }

        ScheduledNotificationException::updateOrCreate(
            [
                'scheduled_notification_id' => $schedule->id,
                'activity_date' => $day->toDateString(),
            ],
            [
                'is_extra' => true,
                'training_time' => $validated['time'],
                'end_time' => ($validated['end_time'] ?? null) ?: null,
                'location' => ($validated['location'] ?? '') !== '' ? $validated['location'] : null,
                'note' => $validated['note'] ?? null,
                'cancelled_at' => null,
            ],
        );

        $created = $this->planner->refresh($schedule);

        return back()->with([
            'error' => false,
            'message' => 'Tanggal khusus ditambahkan ('.$created['created'].' pengingat dijadwalkan).',
        ]);
    }

    /**
     * Pratinjau pesan + waktu kirim pengingat (tanpa menyimpan).
     */
    public function preview(Request $request): JsonResponse
    {
        $schedule = new ScheduledNotification([
            'name' => (string) $request->input('name', 'Latihan'),
            'location' => (string) $request->input('location', ''),
            'message' => (string) $request->input('message', ''),
            'time' => (string) $request->input('time', '19:30'),
            'end_time' => (string) $request->input('end_time', '') ?: null,
            'days_of_week' => $this->intList($request->input('days_of_week')),
            'start_date' => (string) $request->input('start_date', now()->toDateString()),
            'end_date' => $request->input('end_date') ?: null,
            'is_active' => true,
        ]);

        $offsets = $this->intList($request->input('reminders'));

        $schedule->setRelation('reminders', collect($offsets)
            ->values()
            ->map(fn (int $offset, int $index) => (new ScheduledNotificationReminder)->forceFill([
                'id' => 'preview-'.$index,
                'offset_minutes' => $offset,
                'sort_order' => $index,
            ])));

        $occurrences = $this->calculator->occurrences($schedule);

        $rows = array_map(fn ($occurrence) => [
            'label' => (new ScheduledNotificationReminder(['offset_minutes' => $occurrence->offsetMinutes]))->label(),
            'activity_at' => $occurrence->activityAt->format('Y-m-d H:i'),
            'deliver_at' => $occurrence->deliverAt->format('Y-m-d H:i'),
        ], array_slice($occurrences, 0, 6));

        return response()->json([
            'training' => $this->template->render(
                $this->template->trainingMessage($schedule),
                $this->template->sampleValues($schedule, null, $this->calculator),
            ),
            'reminders' => $rows,
            'unknown' => $this->template->unknownVariables((string) $request->input('message', '')),
        ]);
    }

    /**
     * @param  array<int, int>  $offsets
     */
    private function syncReminders(ScheduledNotification $schedule, array $offsets): void
    {
        $offsets = array_values(array_unique(array_map('intval', $offsets)));

        $existing = $schedule->reminders()->get();

        foreach ($existing as $reminder) {
            if (! in_array((int) $reminder->offset_minutes, $offsets, true)) {
                ScheduledNotificationRun::query()
                    ->where('reminder_id', $reminder->id)
                    ->where('status', ScheduledNotificationRun::STATUS_PENDING)
                    ->delete();

                $reminder->delete();
            }
        }

        foreach ($offsets as $index => $offset) {
            $schedule->reminders()->firstOrCreate(
                ['offset_minutes' => $offset],
                ['sort_order' => $index],
            );
        }
    }

    /**
     * @return array{value: int, unit: string}
     */
    private function splitOffset(int $minutes): array
    {
        if ($minutes % 1440 === 0) {
            return ['value' => intdiv($minutes, 1440), 'unit' => 'day'];
        }

        if ($minutes % 60 === 0) {
            return ['value' => intdiv($minutes, 60), 'unit' => 'hour'];
        }

        return ['value' => $minutes, 'unit' => 'minute'];
    }

    private function nextTrainingAt(ScheduledNotification $schedule): ?CarbonImmutable
    {
        $dates = $this->calculator->trainingDates($schedule, null, 60);

        if ($dates === []) {
            return null;
        }

        return $dates[0]['date']->setTimeFromTimeString($dates[0]['time'].':00');
    }

    private function find(string $id): ?ScheduledNotification
    {
        return ScheduledNotification::query()->find($id);
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        $timezone = (string) config('notifications.schedules.timezone', config('app.timezone', 'Asia/Jakarta'));

        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $value, $timezone);
        } catch (Throwable) {
            return null;
        }

        return $date ? $date->startOfDay() : null;
    }

    private function today(): CarbonImmutable
    {
        return $this->now()->startOfDay();
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->setTimezone($this->timezone());
    }

    private function timezone(): string
    {
        return (string) config('notifications.schedules.timezone', config('app.timezone', 'Asia/Jakarta'));
    }

    /**
     * @return array<int, int>
     */
    private function intList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $value)));
    }

    private function notFound(): RedirectResponse
    {
        return redirect()->route('scheduled-notification.index')->with([
            'error' => true,
            'message' => 'Jadwal latihan tidak ditemukan.',
        ]);
    }

    private function cancelErrorMessage(CancelOutcome $outcome): string
    {
        return match ($outcome->status) {
            'already' => 'Tanggal ini sudah dibatalkan sebelumnya.',
            'past' => 'Tanggal tersebut sudah lewat.',
            'inactive' => 'Jadwal sedang nonaktif.',
            'not_found' => 'Tanggal latihan tidak ditemukan pada jadwal ini.',
            default => 'Gagal membatalkan: '.($outcome->error ?? $outcome->status),
        };
    }
}
