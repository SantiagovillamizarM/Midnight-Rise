<?php

namespace App\Models;

use App\Support\Zona;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Una sesión de deporte: entreno o partido, ya hecho o agendado para después. */
class SportSession extends Model
{
    protected $fillable = [
        'sport', 'title', 'date', 'time', 'timezone', 'duration_seconds', 'distance_m', 'calories', 'calories_manual',
        'is_match', 'opponent', 'score_for', 'score_against', 'goals', 'assists', 'minutes_played', 'position',
        'laps', 'notes', 'planned', 'remind_minutes', 'notified_for',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'duration_seconds' => 'integer',
        'distance_m' => 'integer',
        'calories' => 'integer',
        'calories_manual' => 'boolean',
        'is_match' => 'boolean',
        'score_for' => 'integer',
        'score_against' => 'integer',
        'goals' => 'integer',
        'assists' => 'integer',
        'minutes_played' => 'integer',
        'laps' => 'array',
        'planned' => 'boolean',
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

    /** Cuándo empieza (los que no tienen hora: 8:00, para el aviso). */
    public function inicio(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $this->date->toDateString().' '.($this->time ?: '08:00'), $this->zona());
    }

    public function momentoAviso(): ?Carbon
    {
        return $this->planned && $this->remind_minutes !== null ? $this->inicio()->subMinutes($this->remind_minutes)->utc() : null;
    }

    /** "Ganado" / "Empate" / "Perdido" o null si no es un partido con marcador. */
    public function resultado(): ?string
    {
        if (! $this->is_match || $this->score_for === null || $this->score_against === null) {
            return null;
        }

        return match ($this->score_for <=> $this->score_against) {
            1 => 'ganado',
            0 => 'empate',
            default => 'perdido',
        };
    }

    public function json(): array
    {
        return [
            'id' => $this->id,
            'sport' => $this->sport,
            'title' => $this->title,
            'fecha' => $this->date->toDateString(),
            'hora' => $this->time,
            'duracion' => $this->duration_seconds,
            'distancia' => $this->distance_m,
            'calorias' => $this->calories,
            'calorias_propias' => $this->calories_manual,
            'partido' => $this->is_match,
            'rival' => $this->opponent,
            'a_favor' => $this->score_for,
            'en_contra' => $this->score_against,
            'goles' => $this->goals,
            'asistencias' => $this->assists,
            'minutos' => $this->minutes_played,
            'posicion' => $this->position,
            'vueltas' => $this->laps ?? [],
            'notas' => $this->notes,
            'plan' => $this->planned,
            'aviso' => $this->remind_minutes,
            'resultado' => $this->resultado(),
        ];
    }
}
