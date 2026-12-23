<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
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

    private static ?bool $ccTable = null;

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

    /** Usuarios de ColvaOne en copia (CC): reciben los correos y pueden ver la actividad, sin editarla. */
    public function ccUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'actividades_copias_cierre', 'id_actividades_cierre', 'user_id')
            ->withTimestamps()
            ->orderBy('name')
            ->orderBy('last_name');
    }

    /** La tabla de copias existe (evita errores si la migración aún no se ha ejecutado). */
    public static function ccEnabled(): bool
    {
        return self::$ccTable ??= Schema::hasTable('actividades_copias_cierre');
    }

    /** Indica si el usuario está en copia de al menos una actividad (le da acceso de consulta al cronograma). */
    /** Enlace directo a la actividad en el cronograma (la fila queda resaltada). */
    public function url(): string
    {
        $year = $this->schedule?->anio;

        return route('financial.closing.index', array_filter(['anio' => $year, 'actividad' => $this->id_actividades_cierre]))
            . '#actividad-' . $this->id_actividades_cierre;
    }

    public static function hasCcAccess(User $user): bool
    {
        return self::ccEnabled()
            && \Illuminate\Support\Facades\DB::table('actividades_copias_cierre')->where('user_id', $user->id)->exists();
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
     * todas (closing.view_all) o aquellas en las que es responsable (closing.view_own).
     * Además, cualquier usuario ve (solo para consulta) las actividades en las que está en copia.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $responsible = fn (Builder $q) => $q->whereHas('responsibles', fn (Builder $r) => $r->where('responsables_cierre.user_id', $user->id));
        $inCopy = fn (Builder $q) => $q->whereHas('ccUsers', fn (Builder $u) => $u->where('users.id', $user->id));

        return match (self::visibilityFor($user)) {
            'all' => $query,
            'own' => self::ccEnabled()
                ? $query->where(fn (Builder $q) => $responsible($q)->orWhere(fn (Builder $c) => $inCopy($c)))
                : $responsible($query),
            default => self::ccEnabled() ? $inCopy($query) : $query->whereRaw('1 = 0'),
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
            'own' => $this->hasResponsibleUser($user) || $this->hasCcUser($user),
            default => $this->hasCcUser($user),
        };
    }

    /**
     * Puede editar, cambiar estados o activar/desactivar (además del permiso de la acción):
     * con "ver todas" o siendo responsable. Estar solo en copia no permite modificarla.
     */
    public function canBeManagedBy(User $user): bool
    {
        return self::visibilityFor($user) === 'all'
            || (self::visibilityFor($user) === 'own' && $this->hasResponsibleUser($user));
    }

    public function hasResponsibleUser(User $user): bool
    {
        return $this->relationLoaded('responsibles')
            ? $this->responsibles->contains(fn (ClosingResponsible $r) => (int) $r->user_id === (int) $user->id)
            : $this->responsibles()->where('responsables_cierre.user_id', $user->id)->exists();
    }

    public function hasCcUser(User $user): bool
    {
        if (! self::ccEnabled()) {
            return false;
        }

        return $this->relationLoaded('ccUsers')
            ? $this->ccUsers->contains('id', $user->id)
            : $this->ccUsers()->where('users.id', $user->id)->exists();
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

        // Usuarios en copia (CC). Si alguien ya recibe como responsable, no se repite.
        if (self::ccEnabled()) {
            foreach ($this->ccUsers as $user) {
                $email = mb_strtolower(trim((string) $user->email));

                if ($user->is_active && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $recipients[$email] ??= ['email' => $email, 'responsable' => ClosingResponsible::userFullName($user), 'tipo' => 'copia'];
                }
            }
        }

        return ['recipients' => array_values($recipients), 'without_email' => $withoutEmail];
    }

    /**
     * Para y CC de un correo de la actividad.
     *
     * @return array{to: array<int, string>, cc: array<int, string>, recipients: array<int, array>, without_email: array<int, string>}
     */
    public function mailRecipients(): array
    {
        $result = $this->alertRecipients();
        $list = collect($result['recipients']);

        return $result + [
            'to' => $list->where('tipo', 'para')->pluck('email')->values()->all(),
            'cc' => $list->where('tipo', 'copia')->pluck('email')->values()->all(),
        ];
    }

    public function customValue(string $key): mixed
    {
        return $this->campos_extra[$key] ?? null;
    }
}
