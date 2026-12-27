<?php

namespace App\Models;

use App\Support\Zona;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Pago fijo (arriendo, servicios, suscripciones) o ingreso fijo (salario) que se repite. */
class RecurringPayment extends Model
{
    public const FRECUENCIAS = ['mensual' => 'Cada mes', 'anual' => 'Cada año'];

    public const AVISOS = [0 => 'El mismo día', 1 => '1 día antes', 2 => '2 días antes', 3 => '3 días antes', 5 => '5 días antes', 7 => '1 semana antes'];

    /** Hora (local) a la que llega el aviso. */
    public const HORA_AVISO = 9;

    public const MAXIMO = 40;

    protected $fillable = ['name', 'type', 'amount', 'account_id', 'category_id', 'frequency', 'next_date', 'remind_days', 'auto', 'timezone', 'notified_for'];

    protected $casts = ['amount' => 'float', 'next_date' => 'date:Y-m-d', 'remind_days' => 'integer', 'auto' => 'boolean', 'notified_for' => 'date:Y-m-d'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zona(): string
    {
        return $this->timezone && in_array($this->timezone, timezone_identifiers_list(), true) ? $this->timezone : Zona::POR_DEFECTO;
    }

    /** La fecha siguiente a $f (se queda en el mismo día del mes; si no existe, el último). */
    public function siguiente(Carbon $f): Carbon
    {
        return $this->frequency === 'anual' ? $f->copy()->addYearNoOverflow() : $f->copy()->addMonthNoOverflow();
    }

    /** Fechas en las que toca entre dos días (para el calendario). */
    public function ocurrencias(string $desde, string $hasta): array
    {
        $lista = [];
        $f = $this->next_date->copy();
        $dia = $f->day;
        for ($i = 0; $i < 30 && $f->toDateString() <= $hasta; $i++) {
            if ($f->toDateString() >= $desde) {
                $lista[] = $f->toDateString();
            }
            $f = $this->siguiente($f);
            // Si el mes anterior lo cortó (31 → 30), vuelve al día original cuando se pueda
            if ($f->day !== $dia && $f->daysInMonth >= $dia) {
                $f->day($dia);
            }
        }

        return $lista;
    }

    /** Cuándo avisar (UTC) para la fecha que viene, o null si no tiene aviso. */
    public function momentoAviso(): ?Carbon
    {
        if ($this->remind_days === null) {
            return null;
        }

        return Carbon::parse($this->next_date->toDateString().sprintf(' %02d:00', self::HORA_AVISO), $this->zona())->subDays($this->remind_days)->utc();
    }

    public function json(): array
    {
        return [
            'id' => $this->id, 'nombre' => $this->name, 'tipo' => $this->type, 'monto' => $this->amount,
            'cuenta' => $this->account_id, 'categoria' => $this->category_id, 'frecuencia' => $this->frequency,
            'fecha' => $this->next_date->toDateString(), 'aviso' => $this->remind_days, 'auto' => $this->auto,
        ];
    }
}
