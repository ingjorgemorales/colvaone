<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Responsable del cronograma de cierre. El Excel solo trae nombres, por eso cada
 * responsable se relaciona con un usuario de ColvaOne y/o con uno o varios correos.
 */
class ClosingResponsible extends BaseModel
{
    protected $table = 'responsables_cierre';

    protected $primaryKey = 'id_responsables_cierre';

    protected $fillable = ['nombre', 'nombre_normalizado', 'user_id', 'correos', 'is_active', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $responsible): void {
            $responsible->nombre = self::clean($responsible->nombre);
            $responsible->nombre_normalizado = self::normalize($responsible->nombre);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(
            ClosingActivity::class,
            'actividades_responsables_cierre',
            'id_responsables_cierre',
            'id_actividades_cierre'
        );
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(ClosingResponsibleAlias::class, 'id_responsables_cierre', 'id_responsables_cierre')->orderBy('nombre');
    }

    /** Nombre completo del usuario de ColvaOne tal como se muestra en el cronograma. */
    public static function userFullName(User $user): string
    {
        return self::clean($user->name . ' ' . $user->last_name);
    }

    /**
     * Responsable del cronograma que corresponde a un usuario de ColvaOne. Reutiliza el que ya
     * está vinculado (o uno importado con el mismo nombre, que queda vinculado) y si no existe
     * lo crea con el nombre del usuario. Las alertas usan el correo del usuario.
     */
    public static function forUser(User $user, ?int $by = null): self
    {
        $fullName = self::userFullName($user);
        $responsible = self::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_active')
            ->orderBy('id_responsables_cierre')
            ->first()
            ?? self::query()->whereNull('user_id')->where('nombre_normalizado', self::normalize($fullName))->first();

        if (! $responsible) {
            return self::query()->create([
                'nombre' => self::availableName($fullName, $user),
                'user_id' => $user->id,
                'is_active' => true,
                'created_by' => $by,
                'updated_by' => $by,
            ]);
        }

        $responsible->linkUser($user, $by);

        return $responsible;
    }

    /** Vincula el responsable al usuario y toma su nombre; el nombre anterior queda como alias. */
    public function linkUser(User $user, ?int $by = null): void
    {
        $oldName = $this->nombre;
        $this->user_id = $user->id;
        $this->nombre = self::availableName(self::userFullName($user), $user, $this);

        if ($this->isDirty()) {
            $this->updated_by = $by;
            $this->save();
            self::rememberAlias($oldName, $this, $by);
        }
    }

    /** Nombre libre para el usuario: si otro responsable ya lo usa, se agrega el correo. */
    private static function availableName(string $fullName, User $user, ?self $except = null): string
    {
        $taken = self::query()
            ->where('nombre_normalizado', self::normalize($fullName))
            ->when($except, fn (Builder $q) => $q->whereKeyNot($except->getKey()))
            ->exists();

        return $taken ? "{$fullName} ({$user->email})" : $fullName;
    }

    /** Guarda el nombre anterior como alias para que una reimportación no recree el responsable. */
    public static function rememberAlias(string $oldName, self $responsible, ?int $userId = null): void
    {
        $key = self::normalize($oldName);

        if ($key === '' || $key === $responsible->nombre_normalizado) {
            return;
        }

        ClosingResponsibleAlias::query()->firstOrCreate(
            ['nombre_normalizado' => $key, 'id_responsables_cierre' => $responsible->id_responsables_cierre],
            ['nombre' => $oldName, 'created_by' => $userId]
        );
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Devuelve una función que traduce nombres (del Excel o del formulario) a los nombres
     * vigentes: un responsable existente gana; si no existe, se aplican los alias de
     * responsables fusionados o reemplazados. Los nombres desconocidos se conservan.
     *
     * @return \Closure(array<int, string>): array<int, string>
     */
    public static function nameResolver(): \Closure
    {
        $existing = self::query()->pluck('nombre', 'nombre_normalizado');
        $aliases = ClosingResponsibleAlias::query()
            ->join('responsables_cierre as r', 'r.id_responsables_cierre', '=', 'alias_responsables_cierre.id_responsables_cierre')
            ->orderBy('r.nombre')
            ->get(['alias_responsables_cierre.nombre_normalizado', 'r.nombre'])
            ->groupBy('nombre_normalizado')
            ->map(fn ($rows) => $rows->pluck('nombre')->all());

        return function (array $names) use ($existing, $aliases): array {
            return collect($names)
                ->flatMap(function (string $name) use ($existing, $aliases): array {
                    $key = self::normalize($name);

                    return $existing->has($key) ? [$existing[$key]] : ($aliases[$key] ?? [self::clean($name)]);
                })
                ->unique(fn (string $name) => self::normalize($name))
                ->values()
                ->all();
        };
    }

    public static function clean(?string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    }

    public static function normalize(?string $text): string
    {
        return (string) Str::of((string) $text)->ascii()->lower()->squish();
    }

    /**
     * Divide el texto de la columna "Responsable" en nombres individuales.
     * Separadores reconocidos: "/", ",", ";", " y ", "-".
     *
     * @return array<int, string>
     */
    public static function splitNames(?string $text): array
    {
        $text = self::clean($text);

        if ($text === '') {
            return [];
        }

        $parts = preg_split('/\s*(?:\/|,|;|\s+y\s+|-)\s*/iu', $text) ?: [];

        return collect($parts)
            ->map(fn ($part) => self::clean($part))
            ->filter(fn ($part) => mb_strlen($part) > 1)
            ->unique(fn ($part) => self::normalize($part))
            ->values()
            ->all();
    }

    /** Separa una lista de correos escrita con comas, punto y coma o saltos de línea. */
    public static function parseEmails(?string $text): array
    {
        return collect(preg_split('/[\s,;]+/', (string) $text) ?: [])
            ->map(fn ($email) => mb_strtolower(trim($email)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public static function findOrCreateByName(string $name, ?int $userId = null): self
    {
        $name = self::clean($name);
        $existing = self::query()->where('nombre_normalizado', self::normalize($name))->first();

        if ($existing) {
            return $existing;
        }

        return self::query()->create([
            'nombre' => $name,
            'user_id' => self::guessUserId($name),
            'is_active' => true,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
    }

    /**
     * Vinculación automática conservadora: el nombre debe tener al menos dos palabras
     * y coincidir con un único usuario activo que las contenga todas.
     */
    public static function guessUserId(string $name): ?int
    {
        $tokens = array_values(array_filter(explode(' ', self::normalize($name)), fn ($t) => mb_strlen($t) > 2));

        if (count($tokens) < 2) {
            return null;
        }

        $matches = User::query()
            ->where('is_active', true)
            ->where(function (Builder $q) use ($tokens): void {
                foreach ($tokens as $token) {
                    $q->where(fn (Builder $n) => $n->where('name', 'like', "%{$token}%")->orWhere('last_name', 'like', "%{$token}%"));
                }
            })
            ->limit(5)
            ->get(['id', 'name', 'last_name'])
            ->filter(function (User $user) use ($tokens): bool {
                $userTokens = explode(' ', self::normalize($user->name . ' ' . $user->last_name));

                return collect($tokens)->every(fn ($t) => in_array($t, $userTokens, true));
            });

        return $matches->count() === 1 ? $matches->first()->id : null;
    }

    /**
     * Correos que reciben las alertas: el del usuario de ColvaOne vinculado (si está activo)
     * más los correos adicionales configurados en Ajustes.
     *
     * @return array<int, string>
     */
    public function alertEmails(): array
    {
        $emails = self::parseEmails($this->correos);

        if ($this->user && $this->user->is_active) {
            array_unshift($emails, mb_strtolower(trim($this->user->email)));
        }

        return array_values(array_unique(array_filter($emails, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    }
}
