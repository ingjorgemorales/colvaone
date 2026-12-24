<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends BaseModel
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'created_by', 'group_id', 'responsible_user_id', 'name', 'description', 'area',
        'start_date', 'end_date', 'status',
    ];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];

    public const STATUSES = ['planificado' => 'Planificado', 'en_progreso' => 'En progreso', 'finalizado' => 'Finalizado', 'cancelado' => 'Cancelado', 'inactivo' => 'Inactivo', 'archivado' => 'Archivado'];

    public function scopeVisibleFor($query, User $user)
    {
        if ($user->hasPermission('group_tasks.view_all')) {
            return $query;
        }

        $canViewOwn = $user->hasPermission('group_tasks.view');
        $managedGroupIds = $user->hasPermission('group_tasks.view_group') ? $user->managedGroups()->pluck('groups.id') : collect();
        if (!$canViewOwn && $managedGroupIds->isEmpty()) return $query->whereRaw('1 = 0');

        return $query->where(function ($q) use ($user, $canViewOwn, $managedGroupIds) {
            if ($canViewOwn) {
                $q->where('created_by', $user->id)->orWhere('responsible_user_id', $user->id)
                    ->orWhereHas('tasks', fn ($tasks) => $tasks->visibleFor($user));
            }
            if ($managedGroupIds->isNotEmpty()) {
                $canViewOwn ? $q->orWhereIn('group_id', $managedGroupIds) : $q->whereIn('group_id', $managedGroupIds);
            }
        });
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function responsible()
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }
}
