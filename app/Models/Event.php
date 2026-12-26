<?php

namespace App\Models;

use App\Support\Zona;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Evento del calendario: de todo el día o con hora de inicio (y de fin), de uno o varios días,
 * que se puede repetir (como los recordatorios) y avisar un rato antes.
 */
class Event extends Model
{
    public const MAXIMO = 2000;

    /** Cuánto antes avisar (minutos => texto). En los de todo el día se cuenta desde las 8:00. */
    public const AVISOS = [
        0 => 'A la hora',
        5 => '5 min antes',
        10 => '10 min antes',
        15 => '15 min antes',
        30 => '30 min antes',
        60 => '1 hora antes',
        120 => '2 horas antes',
        1440 => '1 día antes',
    ];

    /** Los de todo el día se avisan a esta hora. */
    public const HORA_AVISO_DIA = 8;

    protected $fillable = [
        'title', 'notes', 'location', 'color', 'all_day', 'start_date', 'start_time', 'end_date', 'end_time',
        'repeat', 'repeat_until', 'remind_minutes', 'alarm', 'important', 'timezone', 'notified_for',
    ];

    protected $casts = [
        'all_day' => 'boolean',
        'alarm' => 'boolean',
        'important' => 'boolean',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'repeat_until' => 'date:Y-m-d',
        'remind_minutes' => 'integer',
        'notified_for' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zona(): string
    {
        return $this->timezone && in_array($this->timezone, timezone_identifiers_list(), true) ? $this->timezone : Zona::POR_DEFECTO;
    }

    /** Cuántos días dura además del primero (0 = un solo día). */
    public function diasExtra(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date, true);
    }

    /** ¿Empieza una repetición este día? */
    public function tocaEl(Carbon $dia): bool
    {
        $ini = $this->start_date;
        if ($dia->lt($ini) || ($this->repeat_until && $dia->gt($this->repeat_until))) {
            return false;
        }
        if (! $this->repeat) {
            return $dia->isSameDay($ini);
        }

        return match ($this->repeat) {
            'diario' => true,
            'laborables' => $dia->isWeekday(),
            'semanal' => $dia->dayOfWeek === $ini->dayOfWeek,
            // El 31 solo en los meses que lo tienen; el 29 de febrero solo en años bisiestos
            'mensual' => $dia->day === $ini->day,
            'anual' => $dia->day === $ini->day && $dia->month === $ini->month,
            default => false,
        };
    }

    /**
     * Fechas (AAAA-MM-DD) en que empieza una repetición que se ve entre $desde y $hasta
     * (contando los días que dura: un viaje que empezó antes también aparece).
     *
     * @return list<string>
     */
    public function ocurrencias(string $desde, string $hasta): array
    {
        $extra = $this->diasExtra();
        $d = Carbon::parse($desde)->subDays($extra)->max($this->start_date)->startOfDay();
        $fin = Carbon::parse($hasta)->startOfDay();
        if ($this->repeat_until) {
            $fin = $fin->min($this->repeat_until);
        }
        if (! $this->repeat) {
            return $this->start_date->lte(Carbon::parse($hasta)) && $this->end_date->gte(Carbon::parse($desde))
                ? [$this->start_date->toDateString()] : [];
        }
        $fechas = [];
        for ($n = 0; $d->lte($fin) && $n < 800; $d->addDay(), $n++) {
            if ($this->tocaEl($d)) {
                $fechas[] = $d->toDateString();
            }
        }

        return $fechas;
    }

    /** Cuándo empieza la repetición de ese día (en la zona del evento). */
    public function inicio(string $fecha): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $fecha.' '.($this->all_day || ! $this->start_time ? '00:00' : $this->start_time), $this->zona());
    }

    /** Cuándo avisar esa repetición (UTC), o null si no tiene aviso. */
    public function momentoAviso(string $fecha): ?Carbon
    {
        if ($this->remind_minutes === null) {
            return null;
        }
        $base = $this->inicio($fecha);
        if ($this->all_day || ! $this->start_time) {
            $base->setTime(self::HORA_AVISO_DIA, 0);
        }

        return $base->subMinutes($this->remind_minutes)->utc();
    }

    /** "3:00 p. m." */
    public static function hora12(?string $hhmm): ?string
    {
        if (! $hhmm) {
            return null;
        }
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return ($h % 12 ?: 12).':'.str_pad((string) $m, 2, '0', STR_PAD_LEFT).($h >= 12 ? ' p. m.' : ' a. m.');
    }

    /** Texto del aviso: "En 15 min · 3:00 p. m. · Oficina". */
    public function textoAviso(string $fecha): string
    {
        $min = (int) $this->remind_minutes;
        $sinHora = $this->all_day || ! $this->start_time;
        $cuando = match (true) {
            $sinHora && $min >= 1440 => 'Mañana · todo el día',
            $sinHora => 'Hoy · todo el día',
            $min === 0 => 'Ahora · '.self::hora12($this->start_time),
            $min >= 1440 => 'Mañana · '.self::hora12($this->start_time),
            $min >= 60 => 'En '.intdiv($min, 60).' h · '.self::hora12($this->start_time),
            default => "En {$min} min · ".self::hora12($this->start_time),
        };

        return $cuando.($this->location ? ' · '.$this->location : '');
    }

    /** Para el navegador. Con $fecha: esa repetición (con su fecha de inicio y fin). */
    public function json(?string $fecha = null): array
    {
        $j = [
            'id' => $this->id,
            'title' => $this->title,
            'notes' => $this->notes,
            'location' => $this->location,
            'color' => $this->color,
            'todo_dia' => $this->all_day,
            'inicio' => $this->start_date->toDateString(),
            'fin' => $this->end_date->toDateString(),
            'hora' => $this->all_day ? null : $this->start_time,
            'hora_fin' => $this->all_day ? null : $this->end_time,
            'repeat' => $this->repeat,
            'hasta' => $this->repeat_until?->toDateString(),
            'aviso' => $this->remind_minutes,
            'alarma' => $this->alarm,
            'importante' => $this->important,
        ];
        if ($fecha) {
            $j['fecha'] = $fecha;
            $j['fecha_fin'] = Carbon::parse($fecha)->addDays($this->diasExtra())->toDateString();
        }

        return $j;
    }
}
