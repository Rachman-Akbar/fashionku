<?php

declare(strict_types=1);

namespace App\Domains\Seller\Schedule\Infrastructure\Persistence\Models;

use App\Domains\Identity\User\Domain\Entities\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Model tipis untuk modul jadwal. Sebagian besar query controller masih memakai
 * query builder, tetapi import/export Excel membutuhkan model agar bisa ikut
 * memakai BaseImport/BaseExport yang sama dengan modul lain.
 */
final class ScheduleModel extends Model
{
    use SoftDeletes;

    protected $table = 'schedules';

    protected $fillable = [
        'code',
        'user_id',
        'assigned_to',
        'title',
        'description',
        'type',
        'status',
        'position',
        'assignee',
        'label',
        'priority',
        'color',
        'date',
        'capacity',
        'recurrence',
        'recurrence_interval',
        'recurrence_until',
        'recurrence_parent_id',
        'start_time',
        'end_time',
        'is_all_day',
        'is_completed',
        'completed_at',
        'image_url',
        'metadata',
        'completion_proof',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'date' => 'date',
        'recurrence_until' => 'date',
        'is_all_day' => 'boolean',
        'is_completed' => 'boolean',
        'is_active' => 'boolean',
        'capacity' => 'integer',
        'position' => 'integer',
        'recurrence_interval' => 'integer',
        'metadata' => 'array',
        'completed_at' => 'datetime',
    ];

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
