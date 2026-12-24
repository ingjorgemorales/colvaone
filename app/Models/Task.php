<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends BaseModel
{
    use HasFactory, SoftDeletes;

    public const LOCKED_STATUSES = ['finalizada', 'completada', 'cancelada', 'archivada', 'inactiva'];

    public const STATUSES = [
        'pendiente' => ['label' => 'Pendiente', 'color' => '#f59e0b'],
        'asignada' => ['label' => 'Asignada', 'color' => '#8b5cf6'],
        'en_progreso' => ['label' => 'En progreso', 'color' => '#6366f1'],
        'bloqueada' => ['label' => 'Bloqueada', 'color' => '#ef4444'],
        'en_revision' => ['label' => 'En revision', 'color' => '#f97316'],
        'finalizada' => ['label' => 'Finalizada', 'color' => '#059669'],
        'completada' => ['label' => 'Completada', 'color' => '#059669'],
        'cancelada' => ['label' => 'Cancelada', 'color' => '#94a3b8'],
        'archivada' => ['label' => 'Archivada', 'color' => '#64748b'],
        'inactiva' => ['label' => 'Inactiva', 'color' => '#a16207'],
        'vencida' => ['label' => 'Vencida', 'color' => '#ef4444'],
    ];

    protected $fillable = [
        'created_by',
        'group_id',
        'project_id',
        'assigned_by',
        'responsible_user_id',
        'title',
        'description',
        'area',
        'start_date',
        'end_date',
        'priority',
        'status',
        'progress',
        'observations',
        'block_reason',
        'days_delayed',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_assignments')
            ->withPivot(['progress', 'status'])
            ->withTimestamps();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->whereNull('task_comment_id');
    }

    public function allAttachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class);
    }

    public function isDelayed(): bool
    {
        return !$this->isLocked()
            && $this->end_date->startOfDay()->lt(today());
    }

    public function isLocked(): bool
    {
        return in_array($this->status, self::LOCKED_STATUSES, true) || $this->isInactive();
    }

    public function isInactive(): bool
    {
        return $this->status === 'inactiva' || $this->project?->status === 'inactivo';
    }

    public function scopeWithoutArchived($query)
    {
        return $query->where('tasks.status', '!=', 'archivada')->where(function ($q) {
            $q->whereNull('tasks.status_before_pause')->orWhere('tasks.status_before_pause', '!=', 'archivada');
        });
    }

    public function getDaysDelayedAttribute(): int
    {
        if ($this->isInactive()) return 0;

        if ($this->isDelayed()) {
            return max(1, (int) $this->end_date->startOfDay()->diffInDays(today()));
        }

        return (int) ($this->attributes['days_delayed'] ?? 0);
    }

    public function getPriorityColorAttribute(): string
    {
        return match ($this->priority) {
            'baja' => '#94a3b8',
            'media' => '#f59e0b',
            'alta' => '#f97316',
            'urgente' => '#ef4444',
            default => '#94a3b8',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function getStatusColorAttribute(): string
    {
        return self::STATUSES[$this->status]['color'] ?? '#94a3b8';
    }

    public function scopeVisibleFor($query, User $user)
    {
        if ($user->hasPermission('group_tasks.view_all')) {
            return $query;
        }

        $canViewOwnTasks = $user->hasPermission('group_tasks.view');
        $canViewManagedGroupTasks = $user->hasPermission('group_tasks.view_group');
        $managedGroupIds = $canViewManagedGroupTasks
            ? $user->managedGroups()->pluck('groups.id')
            : collect();

        if (!$canViewOwnTasks && (!$canViewManagedGroupTasks || $managedGroupIds->isEmpty())) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($user, $canViewOwnTasks, $managedGroupIds) {
            if ($canViewOwnTasks) {
                $q->where('tasks.created_by', $user->id)
                    ->orWhere('tasks.responsible_user_id', $user->id)
                    ->orWhereHas('assignees', fn ($assignees) => $assignees->where('users.id', $user->id));
            }

            if ($managedGroupIds->isNotEmpty()) {
                $canViewOwnTasks
                    ? $q->orWhereIn('tasks.group_id', $managedGroupIds)
                    : $q->whereIn('tasks.group_id', $managedGroupIds);
            }
        });
    }
}
