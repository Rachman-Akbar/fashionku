<?php

declare(strict_types=1);

namespace App\Domains\Seller\Schedule\Presentation\Http\Controllers;

use App\Domains\Identity\User\Domain\Entities\User;
use App\Domains\Seller\Schedule\Application\Services\ScheduleRecurrenceService;
use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ScheduleController extends Controller
{
    private const RECURRENCE_OPTIONS = 'none,daily,weekly,monthly,yearly';

    public function __construct(private ScheduleRecurrenceService $recurrences) {}

    public function index(Request $request): JsonResponse
    {
        $query = DB::table('schedules')
            ->leftJoin('users as schedule_owner', 'schedule_owner.id', '=', 'schedules.user_id')
            ->leftJoin('users as schedule_assignee', 'schedule_assignee.id', '=', 'schedules.assigned_to')
            ->leftJoin('users as schedule_creator', 'schedule_creator.id', '=', 'schedules.created_by')
            ->leftJoin('users as schedule_updater', 'schedule_updater.id', '=', 'schedules.updated_by')
            ->select(
                'schedules.*',
                'schedule_owner.name as user_name',
                'schedule_assignee.name as assigned_to_name',
                'schedule_assignee.email as assigned_to_email',
                'schedule_creator.name as created_by_name',
                'schedule_updater.name as updated_by_name',
            )
            ->whereNull('schedules.deleted_at')
            ->when($request->filled('date'), fn ($q) => $q->where('schedules.date', $request->query('date')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('schedules.date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('schedules.date', '<=', $request->query('to')))
            ->when($request->filled('type'), fn ($q) => $q->where('schedules.type', $request->query('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('schedules.status', $request->query('status')))
            ->when($request->filled('assigned_to'), fn ($q) => $q->where('schedules.assigned_to', $request->query('assigned_to')))
            ->when($request->filled('is_active'), fn ($q) => $q->where('schedules.is_active', $request->boolean('is_active')))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.mb_strtolower((string) $request->query('search')).'%';
                $q->where(function ($inner) use ($term): void {
                    $inner->whereRaw('LOWER(schedules.title) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(COALESCE(schedules.description, \'\')) LIKE ?', [$term]);
                });
            })
            ->orderBy('schedules.date', 'asc')
            ->orderBy('schedules.start_time', 'asc');

        $perPage = min(500, max(1, (int) $request->query('per_page', 20)));
        $rows = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    /**
     * Daftar pengguna yang bisa ditugaskan (marketing, kurir, dll) beserta
     * perannya agar dropdown bisa menampilkan konteks.
     */
    public function assignees(): JsonResponse
    {
        $users = User::query()
            ->where('is_active', true)
            ->with('roles')
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $user): array => [
                'id' => (string) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('name')->values()->all(),
            ])
            ->all();

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateSchedule($request);

        $userId = (string) $request->user()->id;
        $attributes = $this->attributes($data, $userId);

        $id = DB::table('schedules')->insertGetId($attributes);

        $this->recurrences->syncOccurrences((int) $id, array_merge($attributes, [
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil dibuat.',
            'data' => ['id' => $id],
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $row = DB::table('schedules')
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->first();

        if (! $row) {
            return response()->json(['success' => false, 'message' => 'Jadwal tidak ditemukan.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $row,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $current = DB::table('schedules')
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->first();

        if (! $current) {
            return response()->json(['success' => false, 'message' => 'Jadwal tidak ditemukan.'], 404);
        }

        $data = $this->validateSchedule($request, partial: true);

        $updateData = $this->attributes($data, (string) $current->user_id, partial: true);
        $updateData['updated_at'] = now();

        DB::table('schedules')
            ->where('id', $id)
            ->update($updateData);

        if ($current->recurrence_parent_id === null) {
            $merged = array_merge((array) $current, $updateData);
            $this->recurrences->syncOccurrences($id, $merged);
        }

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil diperbarui.',
            'data' => ['id' => $id],
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $exists = DB::table('schedules')
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->exists();

        if (! $exists) {
            return response()->json(['success' => false, 'message' => 'Jadwal tidak ditemukan.'], 404);
        }

        DB::table('schedules')
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);

        // Hapus juga seluruh kemunculan hasil pengulangan dari jadwal ini.
        DB::table('schedules')
            ->where('recurrence_parent_id', $id)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil dihapus.',
            'data' => ['id' => $id],
        ]);
    }

    /**
     * Ekspor kalender bulan berjalan sebagai PNG agar bisa dicetak/dibagikan.
     * Digambar dengan GD memakai font bawaan sehingga tidak butuh aset font.
     */
    public function calendarImage(Request $request): Response
    {
        $month = (string) $request->query('month', now()->format('Y-m'));
        if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            $month = now()->format('Y-m');
        }

        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $rows = DB::table('schedules')
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();

        $byDate = [];
        foreach ($rows as $row) {
            $byDate[(string) $row->date][] = $row;
        }

        $binary = $this->renderCalendarPng($start, $byDate);

        return response($binary, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="jadwal-'.$month.'.png"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @param  array<string, array<int, object>>  $byDate
     */
    private function renderCalendarPng(Carbon $start, array $byDate): string
    {
        $width = 1600;
        $height = 1100;
        $margin = 40;
        $headerHeight = 120;
        $weekdayHeight = 42;

        $image = imagecreatetruecolor($width, $height);

        $white = imagecolorallocate($image, 255, 255, 255);
        $slate900 = imagecolorallocate($image, 15, 23, 42);
        $slate600 = imagecolorallocate($image, 71, 85, 105);
        $slate300 = imagecolorallocate($image, 203, 213, 225);
        $slate100 = imagecolorallocate($image, 241, 245, 249);
        $emerald = imagecolorallocate($image, 16, 185, 129);

        imagefilledrectangle($image, 0, 0, $width, $height, $white);

        $monthNames = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $title = 'Jadwal '.$monthNames[(int) $start->month].' '.$start->year;
        imagestring($image, 5, $margin, 30, $this->ascii($title), $slate900);
        imagestring($image, 3, $margin, 62, $this->ascii('Diekspor '.now()->format('d/m/Y H:i')), $slate600);

        $cellWidth = (int) (($width - ($margin * 2)) / 7);
        $cellHeight = (int) (($height - $headerHeight - $weekdayHeight - $margin) / 6);
        $gridTop = $headerHeight + $weekdayHeight;

        imagefilledrectangle($image, $margin, $headerHeight, $width - $margin, $gridTop, $slate100);

        $weekdays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        foreach ($weekdays as $index => $label) {
            imagestring($image, 3, $margin + ($index * $cellWidth) + 8, $headerHeight + 14, $this->ascii($label), $slate600);
        }

        $startWeekday = ((int) $start->dayOfWeekIso) - 1;
        $daysInMonth = (int) $start->daysInMonth;

        // Grid 7 kolom x 6 baris.
        for ($row = 0; $row < 6; $row++) {
            for ($col = 0; $col < 7; $col++) {
                $x1 = $margin + ($col * $cellWidth);
                $y1 = $gridTop + ($row * $cellHeight);
                $x2 = $x1 + $cellWidth;
                $y2 = $y1 + $cellHeight;

                $dayNumber = ($row * 7) + $col - $startWeekday + 1;

                if ($dayNumber < 1 || $dayNumber > $daysInMonth) {
                    imagerectangle($image, $x1, $y1, $x2, $y2, $slate300);
                    imagefilledrectangle($image, $x1 + 1, $y1 + 1, $x2 - 1, $y2 - 1, $slate100);

                    continue;
                }

                imagerectangle($image, $x1, $y1, $x2, $y2, $slate300);
                imagestring($image, 3, $x1 + 8, $y1 + 6, (string) $dayNumber, $slate900);

                $dateKey = $start->copy()->day($dayNumber)->toDateString();
                $items = $byDate[$dateKey] ?? [];
                $visible = array_slice($items, 0, 4);

                foreach ($visible as $itemIndex => $item) {
                    $barTop = $y1 + 26 + ($itemIndex * 22);
                    if ($barTop + 18 > $y2) {
                        break;
                    }

                    [$r, $g, $b] = $this->hexToRgb((string) ($item->color ?? '#10B981'));
                    $fill = imagecolorallocate($image, $r, $g, $b);
                    imagefilledrectangle($image, $x1 + 5, $barTop, $x2 - 5, $barTop + 18, $fill);

                    $time = trim((string) ($item->start_time ?? ''));
                    $label = ($time !== '' ? substr($time, 0, 5).' ' : '').$this->ascii((string) $item->title);
                    imagestring($image, 2, $x1 + 9, $barTop + 3, $this->truncate($label, max(8, (int) (($cellWidth - 24) / 6))), $white);
                }

                if (count($items) > count($visible)) {
                    imagestring($image, 2, $x1 + 8, $y2 - 18, '+'.(count($items) - count($visible)).' lainnya', $slate600);
                }
            }
        }

        imagestring($image, 2, $margin, $height - 24, $this->ascii('Sumber: modul jadwal'), $slate600);
        imagestring($image, 2, $width - $margin - 40, $height - 24, '', $emerald);

        ob_start();
        imagepng($image);
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return $binary;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function hexToRgb(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');

        if (preg_match('/^[0-9a-fA-F]{6}$/', $hex) !== 1) {
            return [16, 185, 129];
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }

    private function ascii(string $value): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E]/', '', $value);
    }

    private function truncate(string $value, int $max): string
    {
        return mb_substr($value, 0, $max);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSchedule(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'nullable' : 'required';

        return $request->validate([
            'title' => [$required, 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'type' => [$partial ? 'nullable' : 'required', 'string', 'max:50'],
            'priority' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'in:todo,in_progress,done'],
            'color' => ['nullable', 'string', 'max:20'],
            'date' => [$required, 'date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'is_all_day' => ['nullable', 'boolean'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
            'is_completed' => ['nullable', 'boolean'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'remove_image' => ['nullable', 'boolean'],
            'assigned_to' => [
                'nullable',
                'uuid',
                Rule::exists('users', 'id')->whereNull('deleted_at'),
            ],
            'assignee' => ['nullable', 'string', 'max:120'],
            'label' => ['nullable', 'string', 'max:80'],
            'position' => ['nullable', 'integer', 'min:0'],
            'recurrence' => ['nullable', 'in:'.self::RECURRENCE_OPTIONS],
            'recurrence_interval' => ['nullable', 'integer', 'min:1', 'max:52'],
            'recurrence_until' => [
                'nullable',
                'date',
                Rule::requiredIf(! $partial && $request->input('recurrence', 'none') !== 'none'),
            ],
            'metadata' => ['nullable', 'array'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, string $userId, bool $partial = false): array
    {
        $attributes = [];
        $fields = [
            'title', 'description', 'type', 'priority', 'status', 'color',
            'assigned_to', 'assignee', 'label', 'position', 'capacity',
            'is_all_day', 'is_active', 'is_completed', 'recurrence',
            'recurrence_interval',
        ];

        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = $data[$field];
            }
        }

        if (! $partial) {
            $attributes['user_id'] = $userId;
            $attributes['status'] ??= 'todo';
            $attributes['priority'] ??= 'normal';
            $attributes['color'] ??= '#10B981';
            $attributes['capacity'] ??= 1;
            $attributes['recurrence'] ??= 'none';
            $attributes['recurrence_interval'] ??= 1;
            $attributes['position'] ??= 0;
            $attributes['is_all_day'] = (bool) ($data['is_all_day'] ?? false);
            $attributes['is_active'] = (bool) ($data['is_active'] ?? true);
            $attributes['is_completed'] = (bool) ($data['is_completed'] ?? false);
            $attributes['start_time'] = $attributes['is_all_day'] ? null : ($data['start_time'] ?? null);
            $attributes['end_time'] = $attributes['is_all_day'] ? null : ($data['end_time'] ?? null);
            $attributes['created_by'] = $userId;
            $attributes['updated_by'] = $userId;
            $attributes['created_at'] = now();
            $attributes['updated_at'] = now();
        } else {
            $attributes['updated_by'] = $userId;

            if (array_key_exists('is_all_day', $attributes) && $attributes['is_all_day']) {
                $attributes['start_time'] = null;
                $attributes['end_time'] = null;
            }
        }

        if (array_key_exists('date', $data)) {
            $attributes['date'] = Carbon::parse($data['date'])->toDateString();
        }

        if (array_key_exists('recurrence_until', $data)) {
            $attributes['recurrence_until'] = $data['recurrence_until']
                ? Carbon::parse($data['recurrence_until'])->toDateString()
                : null;
        }

        if (array_key_exists('completed_at', $attributes) || array_key_exists('is_completed', $attributes)) {
            $attributes['completed_at'] = ($attributes['is_completed'] ?? false) ? now() : null;
        }

        if (array_key_exists('is_completed', $data)) {
            $attributes['completed_at'] = $data['is_completed'] ? now() : null;
        }

        if (array_key_exists('image_url', $data)) {
            $attributes['image_url'] = StoredImagePath::toStoragePath($data['image_url']);
        }

        if (! empty($data['remove_image'])) {
            $attributes['image_url'] = null;
        }

        if (array_key_exists('metadata', $data)) {
            $attributes['metadata'] = $data['metadata'] === null ? null : json_encode($data['metadata']);
        }

        if ($partial) {
            unset($attributes['created_by'], $attributes['created_at']);
        }

        return $attributes;
    }
}
