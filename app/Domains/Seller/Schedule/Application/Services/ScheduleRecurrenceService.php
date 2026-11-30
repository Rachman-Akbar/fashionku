<?php

declare(strict_types=1);

namespace App\Domains\Seller\Schedule\Application\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menjabarkan jadwal berulang menjadi baris konkret agar kalender, list, dan
 * export bisa menampilkan setiap kemunculan. Baris hasil turunan diberi
 * recurrence_parent_id sehingga bisa dibuat ulang saat jadwal induk berubah.
 */
final class ScheduleRecurrenceService
{
    public const RECURRENCES = ['none', 'daily', 'weekly', 'monthly', 'yearly'];

    /** Batas aman jumlah kemunculan yang dibuat dalam satu jadwal. */
    public const MAX_OCCURRENCES = 366;

    public function normalizeRecurrence(mixed $value): string
    {
        $value = strtolower(trim((string) $value));

        return in_array($value, self::RECURRENCES, true) ? $value : 'none';
    }

    public function normalizeInterval(mixed $value): int
    {
        return max(1, min(52, (int) $value));
    }

    /**
     * Buat ulang seluruh baris turunan untuk satu jadwal induk.
     *
     * @param  array<string, mixed>  $attributes  Kolom yang disalin ke tiap kemunculan.
     */
    public function syncOccurrences(int $scheduleId, array $attributes): void
    {
        // Buang kolom identitas baris induk agar tidak ikut tersalin ke baris
        // turunan yang baru dibuat.
        foreach (['id', 'created_at', 'updated_at', 'deleted_at', 'code', 'recurrence_parent_id'] as $key) {
            unset($attributes[$key]);
        }

        // Baris turunan bersifat hasil hitung, jadi dihapus permanen lalu dibuat
        // ulang. Baris induk tidak pernah punya recurrence_parent_id.
        DB::table('schedules')->where('recurrence_parent_id', $scheduleId)->delete();

        $recurrence = $this->normalizeRecurrence($attributes['recurrence'] ?? 'none');
        $until = $attributes['recurrence_until'] ?? null;
        $date = $attributes['date'] ?? null;

        if ($recurrence === 'none' || empty($until) || empty($date)) {
            return;
        }

        $start = Carbon::parse($date)->startOfDay();
        $limit = Carbon::parse($until)->startOfDay();

        if ($limit->lt($start)) {
            return;
        }

        $interval = $this->normalizeInterval($attributes['recurrence_interval'] ?? 1);
        $cursor = $start->copy();
        $created = 0;

        while ($created < self::MAX_OCCURRENCES) {
            $cursor = $this->advance($cursor, $recurrence, $interval);

            if ($cursor->gt($limit)) {
                break;
            }

            $row = $attributes;
            $row['code'] = null;
            $row['date'] = $cursor->toDateString();
            $row['recurrence'] = 'none';
            $row['recurrence_interval'] = 1;
            $row['recurrence_until'] = null;
            $row['recurrence_parent_id'] = $scheduleId;
            $row['created_at'] = now();
            $row['updated_at'] = now();

            DB::table('schedules')->insert($row);
            $created++;
        }
    }

    public function deleteOccurrences(int $scheduleId): void
    {
        DB::table('schedules')->where('recurrence_parent_id', $scheduleId)->delete();
    }

    private function advance(Carbon $cursor, string $recurrence, int $interval): Carbon
    {
        return match ($recurrence) {
            'daily' => $cursor->copy()->addDays($interval),
            'weekly' => $cursor->copy()->addWeeks($interval),
            'monthly' => $cursor->copy()->addMonthsNoOverflow($interval),
            'yearly' => $cursor->copy()->addYearsNoOverflow($interval),
            default => $cursor->copy(),
        };
    }
}
