<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Actividad del cronograma (una fila del Excel: área, responsables y concepto).
 */
class ClosingActivity extends BaseModel
{
    /** Ver solo las actividades en las que el usuario está asignado como responsable. */
    public const PERMISSION_VIEW_OWN = 'closing.view_own';

    /** Ver todas las actividades, sin importar el responsable (prevalece sobre "propias"). */
    public const PERMISSION_VIEW_ALL = 'closing.view_all';

    public const VIEW_PERMISSIONS = [self::PERMISSION_VIEW_OWN, self::PERMISSION_VIEW_ALL];

    protected $table = 'actividades_cierre';

    protected $primaryKey = 'id_actividades_cierre';

    protected $fillable = [
        'id_cronogramas_cierre',
        'id_areas_cierre',
        'seccion',
        'concepto',
        'observaciones',
        'campos_extra',
        'orden',
        'requiere_revision',
        'nota_revision',
        'is_active',
        'created_by',   
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'campos_extra' => 'array',
            'requiere_revision' => 'boolean',
            'is_active' => 'boolean',
            'orden' => 'integer',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ClosingSchedule::class, 'id_cronogramas_cierre');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(ClosingArea::class, 'id_areas_cierre');
    }

    public function responsibles(): BelongsToMany
    {
        return $this->belongsToMany(
            ClosingResponsible::class,
            'actividades_responsables_cierre',
            'id_actividades_cierre',
            'id_responsables_cierre'
        )->orderBy('nombre');
    }

    public function deadlines(): HasMany
    {
        return $this->hasMany(ClosingDeadline::class, 'id_actividades_cierre')->orderBy('mes');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('actividades_cierre.is_active', true);
    }

    /**
     * Restringe la consulta a las actividades que el usuario puede ver según su rol:
     * todas (closing.view_all), solo aquellas en las que es responsable (closing.view_own)
     * o ninguna si no tiene ninguno de los dos permisos.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match (self::visibilityFor($user)) {
            'all' => $query,
            'own' => $query->whereHas('responsibles', fn (Builder $r) => $r->where('responsables_cierre.user_id', $user->id)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** 'all', 'own' o 'none'. Si tiene ambos permisos prevalece "todas". */
    public static function visibilityFor(User $user): string
    {
        if ($user->hasPermission(self::PERMISSION_VIEW_ALL)) {
            return 'all';
        }

        return $user->hasPermission(self::PERMISSION_VIEW_OWN) ? 'own' : 'none';
    }

    public function isVisibleTo(User $user): bool
    {
        return match (self::visibilityFor($user)) {
            'all' => true,
            'own' => $this->responsibles()->where('responsables_cierre.user_id', $user->id)->exists(),
            default => false,
        };
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term): void {
            $q->where('concepto', 'like', "%{$term}%")
                ->orWhere('observaciones', 'like', "%{$term}%");
        });
    }

    /**
     * Agrupa las actividades por sección: primero las generales (sin sección) y luego cada
     * sección en el orden en que aparece, con todos sus conceptos juntos. Así una sección
     * nunca se repite aunque el orden de las filas quede intercalado.
     *
     * @param  Collection<int, self>  $activities
     * @return Collection<int, array{seccion: ?string, actividades: Collection<int, self>}>
     */
    public static function groupBySection(Collection $activities): Collection
    {
        $groups = [];

        foreach ($activities as $activity) {
            $section = filled($activity->seccion) ? $activity->seccion : null;
            $key = 's:' . $section;
            $groups[$key] ??= ['seccion' => $section, 'actividades' => collect()];
            $groups[$key]['actividades']->push($activity);
        }

        $general = $groups['s:'] ?? null;
        unset($groups['s:']);

        return collect($general ? [$general] : [])->concat(array_values($groups));
    }

    /** Ancla HTML de la fila de una sección en el cronograma. */
    public static function sectionAnchor(?string $section): string
    {
        return $section ? 'seccion-' . (Str::slug($section) ?: md5($section)) : 'seccion-general';
    }

    /** @return array<int, ClosingDeadline> */
    public function deadlinesByMonth(): array
    {
        return $this->deadlines->keyBy('mes')->all();
    }

    public function responsibleNames(string $glue = ' / '): string
    {
        return $this->responsibles->pluck('nombre')->implode($glue);
    }

    /**
     * Destinatarios actuales de las alertas de la actividad: los correos de sus responsables
     * activos (usuario de ColvaOne vinculado + correos configurados en Ajustes). Lo usan el
     * envío y el historial, así lo que se muestra en una alerta programada es lo que se enviará.
     *
     * @return array{recipients: array<int, array{email:string, responsable:string, tipo:string}>, without_email: array<int, string>}
     */
    public function alertRecipients(): array
    {
        $recipients = [];
        $withoutEmail = [];

        foreach ($this->responsibles->where('is_active', true) as $responsible) {
            /** @var ClosingResponsible $responsible */
            $emails = $responsible->alertEmails();

            if (! $emails) {
                $withoutEmail[] = $responsible->nombre;
            }

            foreach ($emails as $email) {
                $recipients[$email] ??= ['email' => $email, 'responsable' => $responsible->nombre, 'tipo' => 'para'];
            }
        }

        return ['recipients' => array_values($recipients), 'without_email' => $withoutEmail];
    }

    public function customValue(string $key): mixed
    {
        return $this->campos_extra[$key] ?? null;
    }
}
