<?php

namespace App\Models;

use App\Support\Zona;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un recordatorio. Puede tener fecha (con o sin hora), repetirse, una nota y ser importante.
 * Al completar uno que se repite, no se marca como hecho: pasa a la próxima fecha.
 */
class Task extends Model
{
    public const REPETIR = [
        'diario' => 'Todos los días',
        'laborables' => 'De lunes a viernes',
        'semanal' => 'Cada semana',
        'mensual' => 'Cada mes',
        'anual' => 'Cada año',
    ];

    protected $fillable = ['title', 'done', 'notes', 'due_at', 'all_day', 'repeat', 'repeat_from', 'important', 'timezone', 'done_at'];

    protected $casts = [
        'done' => 'boolean',
        'all_day' => 'boolean',
        'important' => 'boolean',
        'due_at' => 'datetime',
        'repeat_from' => 'datetime',
        'done_at' => 'datetime',
    ];

    /** Dueño de la tarea. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zona(): string
    {
        return $this->timezone && in_array($this->timezone, timezone_identifiers_list(), true) ? $this->timezone : Zona::POR_DEFECTO;
    }

    /** La fecha en la hora del usuario. */
    public function vence(): ?Carbon
    {
        return $this->due_at?->copy()->setTimezone($this->zona());
    }

    /** Si ya pasó: los de todo el día vencen al terminar su día. */
    public function vencido(?Carbon $ahora = null): bool
    {
        if ($this->done || ! $this->due_at) {
            return false;
        }
        $ahora = ($ahora ?? now())->copy()->setTimezone($this->zona());

        return $this->all_day ? $this->vence()->toDateString() < $ahora->toDateString() : $this->due_at->lt($ahora);
    }

    /** "Hoy", "Mañana", "Ayer" o la fecha corta, con la hora si tiene. */
    public function cuando(?Carbon $ahora = null): ?string
    {
        $v = $this->vence();
        if (! $v) {
            return null;
        }
        $hoy = ($ahora ?? now())->copy()->setTimezone($this->zona())->startOfDay();
        $dias = (int) $hoy->diffInDays($v->copy()->startOfDay(), false);
        $dia = match ($dias) {
            0 => 'Hoy',
            1 => 'Mañana',
            -1 => 'Ayer',
            default => $v->locale('es')->translatedFormat($v->year === $hoy->year ? 'D j M' : 'j M Y'),
        };

        return $this->all_day ? $dia : $dia.' · '.$v->format('g:i a');
    }

    /** Pone la fecha (Y-m-d) y la hora (H:i, opcional) en la zona dada. */
    public function ponerFecha(?string $fecha, ?string $hora, string $zona): void
    {
        $this->timezone = $zona;
        if (! $fecha) {
            $this->due_at = null;
            $this->repeat_from = null;
            $this->all_day = false;

            return;
        }
        $this->all_day = ! $hora;
        $this->due_at = Carbon::createFromFormat('Y-m-d H:i', $fecha.' '.($hora ?: '00:00'), $zona)->utc();
        $this->repeat_from = $this->due_at;
    }

    /**
     * La próxima fecha de un recordatorio que se repite, después de ahora (si se completa
     * antes de tiempo, la siguiente después de la que tocaba).
     */
    public function siguiente(?Carbon $ahora = null): ?Carbon
    {
        if (! $this->repeat || ! $this->due_at) {
            return null;
        }
        $ahora = ($ahora ?? now())->copy()->setTimezone($this->zona());
        $actual = $this->vence();
        $base = ($this->repeat_from ?? $this->due_at)->copy()->setTimezone($this->zona());
        $limite = max($this->all_day ? $ahora->copy()->endOfDay() : $ahora, $actual);
        // Se cuenta desde la fecha original para que el 31 no se vuelva 28 después de febrero
        $n = 0;
        do {
            $n++;
            $t = match ($this->repeat) {
                'diario' => $base->copy()->addDays($n),
                'laborables' => $base->copy()->addWeekdays($n),
                'semanal' => $base->copy()->addWeeks($n),
                'mensual' => $base->copy()->addMonthsNoOverflow($n),
                'anual' => $base->copy()->addYearsNoOverflow($n),
            };
        } while ($t->lte($limite) && $n < 5000);

        return $t->utc();
    }

    /** Lo que recibe la pantalla (fechas ya en la hora del usuario). */
    public function json(): array
    {
        $v = $this->vence();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'notes' => $this->notes,
            'done' => $this->done,
            'important' => $this->important,
            'repeat' => $this->repeat,
            'fecha' => $v?->format('Y-m-d'),
            'hora' => $v && ! $this->all_day ? $v->format('H:i') : null,
            'done_at' => $this->done_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
