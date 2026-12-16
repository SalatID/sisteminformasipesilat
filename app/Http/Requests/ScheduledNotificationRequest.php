<?php

namespace App\Http\Requests;

use App\Services\Notification\Schedule\MessageTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validasi form jadwal latihan + pengingat.
 */
class ScheduledNotificationRequest extends FormRequest
{
    public const UNITS = ['minute' => 1, 'hour' => 60, 'day' => 1440];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:500'],
            'message' => ['required', 'string', 'max:4000'],
            'holiday_message' => ['nullable', 'string', 'max:4000'],
            'change_message' => ['nullable', 'string', 'max:4000'],

            'time' => ['required', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'days_of_week' => ['array', 'max:7'],
            'days_of_week.*' => ['integer', 'between:1,7'],

            'reminders' => ['required', 'array', 'min:1', 'max:5'],
            'reminders.*.value' => ['required', 'integer', 'min:1', 'max:60'],
            'reminders.*.unit' => ['required', 'in:minute,hour,day'],

            'targets' => ['nullable', 'array', 'max:50'],
            'targets.*.chat_id' => ['nullable', 'string', 'max:100', 'regex:/@(g\.us|c\.us|s\.whatsapp\.net)$/'],
            'targets.*.label' => ['nullable', 'string', 'max:120'],

            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama latihan wajib diisi.',
            'message.required' => 'Pesan pengingat wajib diisi.',
            'time.date_format' => 'Jam latihan harus berformat HH:MM, contoh 19:30.',
            'end_time.date_format' => 'Jam selesai harus berformat HH:MM, contoh 21:30.',
            'reminders.required' => 'Isi minimal satu pengingat.',
            'reminders.max' => 'Maksimal 5 pengingat per jadwal.',
            'reminders.*.value.min' => 'Nilai pengingat minimal 1.',
            'reminders.*.value.max' => 'Nilai pengingat maksimal 60.',
            'targets.*.chat_id.regex' => 'Chat ID harus diakhiri @g.us (grup) atau @c.us (pribadi).',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'days_of_week' => $this->intList($this->input('days_of_week')),
            'targets' => $this->normalizeTargets(),
            'reminders' => $this->normalizeReminders(),
            'is_active' => $this->boolean('is_active'),
            'location' => trim((string) $this->input('location')),
        ]);
    }

    /**
     * @return array<int, array{value: int, unit: string}>
     */
    private function normalizeReminders(): array
    {
        $raw = $this->input('reminders');

        if (! is_array($raw)) {
            return [];
        }

        $rows = [];

        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }

            $value = (int) ($item['value'] ?? 0);
            $unit = (string) ($item['unit'] ?? 'day');

            if ($value <= 0 || ! isset(self::UNITS[$unit])) {
                continue;
            }

            $rows[] = ['value' => $value, 'unit' => $unit];
        }

        return $rows;
    }

    /**
     * @return array<int, array{chat_id: string, label: string}>
     */
    private function normalizeTargets(): array
    {
        $raw = $this->input('targets');

        if (is_string($raw)) {
            $raw = preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $raw = array_map(fn ($chatId) => ['chat_id' => $chatId], $raw);
        }

        if (! is_array($raw)) {
            $raw = [];
        }

        $targets = [];

        foreach ($raw as $item) {
            if (is_string($item)) {
                $item = ['chat_id' => $item];
            }

            if (! is_array($item)) {
                continue;
            }

            $chatId = trim((string) ($item['chat_id'] ?? ''));
            $label = trim((string) ($item['label'] ?? ''));

            if ($chatId === '' && $label === '') {
                continue;
            }

            $targets[] = ['chat_id' => $chatId, 'label' => $label];
        }

        return $targets;
    }

    /**
     * @return array<int, int>
     */
    private function intList(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        if (! is_array($value)) {
            return [];
        }

        $numbers = array_values(array_unique(array_map('intval', $value)));
        sort($numbers);

        return $numbers;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $targets = $this->normalizeTargets();

            if ($targets === []) {
                $validator->errors()->add('targets', 'Isi minimal satu chat tujuan.');
            }

            $seen = [];

            foreach ($targets as $index => $target) {
                $chatId = (string) $target['chat_id'];

                if (isset($seen[$chatId])) {
                    $validator->errors()->add("targets.{$index}.chat_id", 'Chat ID ini sudah ada di daftar tujuan.');
                }

                $seen[$chatId] = true;
            }

            $start = (string) $this->input('start_date');
            $end = (string) $this->input('end_date');
            $singleDay = $end !== '' && $end === $start;

            if (! $singleDay && $this->intList($this->input('days_of_week')) === []) {
                $validator->errors()->add('days_of_week', 'Pilih minimal satu hari latihan.');
            }

            $offsets = $this->reminderOffsets();

            if (count($offsets) !== count(array_unique($offsets))) {
                $validator->errors()->add('reminders', 'Ada pengingat dengan jarak yang sama.');
            }

            $endTime = (string) $this->input('end_time', '');

            if ($endTime !== '' && $endTime <= (string) $this->input('time', '')) {
                $validator->errors()->add('end_time', 'Jam selesai harus setelah jam mulai.');
            }

            $template = new MessageTemplate;

            foreach (['message', 'holiday_message', 'change_message'] as $field) {
                $unknown = $template->unknownVariables((string) $this->input($field));

                if ($unknown !== []) {
                    $validator->errors()->add(
                        $field,
                        'Pesan memakai variabel tidak dikenal: {'.implode('}, {', $unknown).'}. '.
                        'Variabel yang tersedia: {'.implode('}, {', MessageTemplate::VARIABLES).'}.',
                    );
                }
            }
        });
    }

    /**
     * @return array<int, int>
     */
    public function reminderOffsets(): array
    {
        $offsets = [];

        foreach ($this->normalizeReminders() as $reminder) {
            $offsets[] = $reminder['value'] * self::UNITS[$reminder['unit']];
        }

        return array_values(array_unique($offsets));
    }

    /**
     * Payload siap disimpan (tanpa `code`).
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'name' => $data['name'],
            'location' => ($data['location'] ?? '') !== '' ? $data['location'] : null,
            'message' => $data['message'],
            'holiday_message' => ($data['holiday_message'] ?? null) ?: null,
            'change_message' => ($data['change_message'] ?? null) ?: null,
            'time' => $data['time'],
            'end_time' => ($data['end_time'] ?? null) ?: null,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? null,
            'days_of_week' => $data['days_of_week'] ?? [],
            'is_active' => (bool) ($data['is_active'] ?? false),
            'targets' => $this->normalizeTargets(),
            'reminders' => $this->reminderOffsets(),
        ];
    }
}
