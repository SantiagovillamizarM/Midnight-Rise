<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Support\GymDescanso;
use App\Support\Zona;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una rutina: sus ejercicios (con series y repeticiones objetivo) y los días que toca. */
class Routine extends Model
{
    /** 1 = lunes … 7 = domingo (como Carbon::dayOfWeekIso). */
    public const DIAS = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

    /** Cuánto antes se puede avisar "prepárate para entrenar" (minutos). */
    public const AVISO_MINUTOS = [10, 15, 30, 45, 60];

    /** Si el servidor se atrasa, hasta cuánto tarde todavía vale la pena avisar. */
    public const AVISO_TOLERANCIA = 15;

    protected $fillable = ['name', 'days', 'hora', 'timezone'];

    protected $casts = ['days' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exercises(): BelongsToMany
    {
        return $this->belongsToMany(Exercise::class, 'routine_exercise')
            ->withPivot(['id', 'position', 'sets', 'reps', 'superset', ...array_keys(GymDescanso::columna(null))])
            ->orderByPivot('position');
    }

    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class);
    }

    /** ¿Toca este día? (1 = lunes … 7 = domingo) */
    public function tocaEl(int $dia): bool
    {
        return in_array($dia, $this->days ?? [], true);
    }

    /** "Lun · Jue" o vacío si no tiene días. */
    public function diasTexto(): string
    {
        return collect($this->days ?? [])->sort()->map(fn ($d) => self::DIAS[$d] ?? null)->filter()->implode(' · ');
    }

    /** "6:00 p. m." o null si no tiene hora. */
    public function horaTexto(): ?string
    {
        if (! $this->hora) {
            return null;
        }
        [$h, $m] = array_map('intval', explode(':', $this->hora));

        return ($h % 12 ?: 12).':'.str_pad((string) $m, 2, '0', STR_PAD_LEFT).($h < 12 ? ' a. m.' : ' p. m.');
    }

    /**
     * Si toca avisar ahora ("prepárate para entrenar", `$minutos` antes), el entreno que viene:
     * ['fecha' => 'Y-m-d' (día local del entreno), 'inicio' => Carbon]. Mira hoy y mañana
     * (un entreno a las 00:15 se avisa el día anterior).
     */
    public function avisoPendiente(Carbon $ahora, int $minutos): ?array
    {
        if (! $this->hora || ! $this->days) {
            return null;
        }
        $zona = Zona::valida($this->timezone);
        $local = $ahora->copy()->setTimezone($zona);

        foreach ([$local->copy(), $local->copy()->addDay()] as $dia) {
            $fecha = $dia->format('Y-m-d');
            if (! $this->tocaEl($dia->dayOfWeekIso) || $this->notified_on === $fecha) {
                continue;
            }
            $inicio = Carbon::createFromFormat('Y-m-d H:i', $fecha.' '.$this->hora, $zona);
            $momento = $inicio->copy()->subMinutes($minutos);
            if ($ahora->gte($momento) && $ahora->lt($momento->copy()->addMinutes(self::AVISO_TOLERANCIA)) && $ahora->lt($inicio)) {
                return ['fecha' => $fecha, 'inicio' => $inicio];
            }
        }

        return null;
    }
}
