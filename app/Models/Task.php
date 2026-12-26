<?php

namespace App\Models;

use App\Support\Recordatorios;
use App\Support\Zona;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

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

    /** Imágenes por recordatorio y peso máximo de cada una (KB). */
    public const MAX_IMAGENES = 4;

    public const MAX_KB_IMAGEN = 5120;

    /** Hora a la que se avisan los de todo el día (en la hora del usuario). */
    public const HORA_AVISO_DIA = 8;

    /** Posponer: [etiqueta, minutos] ('manana' = mañana a las 9:00). */
    public const POSPONER = [
        '10m' => ['10 minutos', 10],
        '1h' => ['1 hora', 60],
        '3h' => ['3 horas', 180],
        'manana' => ['Mañana', null],
    ];

    protected $fillable = ['title', 'done', 'notes', 'due_at', 'all_day', 'repeat', 'repeat_from', 'important', 'timezone', 'done_at', 'notified_for', 'task_list_id', 'steps', 'alarm', 'images'];

    protected $casts = [
        'done' => 'boolean',
        'all_day' => 'boolean',
        'important' => 'boolean',
        'alarm' => 'boolean',
        'due_at' => 'datetime',
        'repeat_from' => 'datetime',
        'done_at' => 'datetime',
        'notified_for' => 'datetime',
        'steps' => 'array',
        'images' => 'array',
    ];

    /** Carpeta (en el disco privado) con las imágenes de los recordatorios de un usuario. */
    public static function carpetaImagenes(int $userId): string
    {
        return "recordatorios/{$userId}";
    }

    protected static function booted(): void
    {
        // Al borrar un recordatorio se borran también sus imágenes
        static::deleted(function (Task $t) {
            foreach ($t->images ?? [] as $nombre) {
                Storage::delete(self::carpetaImagenes($t->user_id).'/'.$nombre);
            }
        });
    }

    /** Dueño de la tarea. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lista(): BelongsTo
    {
        return $this->belongsTo(TaskList::class, 'task_list_id');
    }

    /** Máximo de pasos por recordatorio. */
    public const MAX_PASOS = 30;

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

    /** Completar. Si se repite no queda hecho: pasa a la próxima fecha (devuelve true). */
    public function completar(): bool
    {
        Recordatorios::anotar($this);
        if ($this->repeat && $this->due_at) {
            $this->done = false;
            $this->due_at = $this->siguiente();

            return true;
        }
        $this->done = true;
        $this->done_at = now();

        return false;
    }

    /** Cuándo avisar: a su hora, o a las 8:00 de su día si es de todo el día. Null si no tiene fecha. */
    public function momentoAviso(): ?Carbon
    {
        $v = $this->vence();
        if (! $v) {
            return null;
        }

        return ($this->all_day ? $v->copy()->startOfDay()->setTime(self::HORA_AVISO_DIA, 0) : $v)->utc();
    }

    /** ¿Ya se avisó para la fecha que tiene ahora? */
    public function yaAvisado(): bool
    {
        return $this->notified_for && $this->due_at && $this->notified_for->equalTo($this->due_at);
    }

    /**
     * Pospone solo esta vez (si se repite, la serie sigue igual: se cuenta desde repeat_from).
     * '10m', '1h', '3h' desde ahora; 'manana' = mañana a las 9:00.
     */
    public function posponer(string $cuanto, ?Carbon $ahora = null): void
    {
        $ahora = ($ahora ?? now())->copy()->setTimezone($this->zona())->startOfMinute();
        $minutos = self::POSPONER[$cuanto][1] ?? null;
        $nueva = $minutos ? $ahora->addMinutes($minutos) : $ahora->addDay()->setTime(9, 0);

        $desde = $this->repeat ? ($this->repeat_from ?? $this->due_at) : null;
        $this->all_day = false;
        $this->due_at = $nueva->utc();
        $this->repeat_from = $desde ?? $this->due_at;
    }

    /** Lo que recibe la pantalla (fechas ya en la hora del usuario). */
    /** Si al llegar la hora suena el tono (true) o solo llega la notificación (false). */
    public function suena(): bool
    {
        return $this->alarm ?? (bool) ($this->user?->rec_alarma ?? true);
    }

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
            'lista' => $this->task_list_id,
            'pasos' => array_values($this->steps ?? []),
            'alarma' => $this->alarm,
            'imagenes' => array_map(fn ($n) => ['nombre' => $n, 'url' => "/app/recordatorios/imagen/{$this->id}/{$n}"], $this->images ?? []),
            'done_at' => $this->done_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
