<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'google_id', 'avatar', 'gym_goal',
    'gym_birthdate', 'gym_sex', 'gym_height', 'gym_level', 'gym_objective', 'gym_minutes', 'gym_limits', 'gym_profile_at',
    'rec_tono', 'rec_tono_archivo', 'rec_tono_nombre', 'rec_alarma',
    'aviso_recordatorios', 'aviso_gym', 'aviso_gym_min'])]
#[Hidden(['password', 'remember_token', 'google_id', 'rec_tono_archivo'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Los mismos valores por defecto de la base de datos (para un usuario recién creado en memoria). */
    protected $attributes = [
        'rec_tono' => 'campana',
        'rec_alarma' => true,
        'aviso_recordatorios' => true,
        'aviso_gym' => true,
        'aviso_gym_min' => 30,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'muted_alerts' => 'array',
            'gym_birthdate' => 'date',
            'gym_limits' => 'array',
            'gym_profile_at' => 'datetime',
            'rec_alarma' => 'boolean',
            'aviso_recordatorios' => 'boolean',
            'aviso_gym' => 'boolean',
            'aviso_gym_min' => 'integer',
        ];
    }

    /** Ejercicios del gym. */
    public function exercises(): HasMany
    {
        return $this->hasMany(Exercise::class);
    }

    /** Rutinas del gym. */
    public function routines(): HasMany
    {
        return $this->hasMany(Routine::class);
    }

    /** Entrenos (terminados y el que esté en curso). */
    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class);
    }

    public function bodyWeights(): HasMany
    {
        return $this->hasMany(BodyWeight::class);
    }

    /** Tareas de este usuario. */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** Listas de recordatorios. */
    public function taskLists(): HasMany
    {
        return $this->hasMany(TaskList::class);
    }

    public function sportSessions(): HasMany
    {
        return $this->hasMany(SportSession::class);
    }

    public function userSports(): HasMany
    {
        return $this->hasMany(UserSport::class);
    }

    public function sportGoals(): HasMany
    {
        return $this->hasMany(SportGoal::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** Dispositivos donde activó las notificaciones. */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** Tonos que trae la app (se generan en el navegador, no son archivos). */
    public const TONOS = ['campana' => 'Campana', 'digital' => 'Digital', 'suave' => 'Suave', 'pulso' => 'Pulso'];

    /** Lo que necesita el navegador para sonar los recordatorios. */
    public function tonoJson(): array
    {
        $propio = $this->rec_tono_archivo !== null;

        return [
            'tono' => $this->rec_tono === 'propio' && ! $propio ? 'campana' : ($this->rec_tono ?: 'campana'),
            'alarma' => (bool) ($this->rec_alarma ?? true),
            'tonos' => self::TONOS,
            // Grupos de avisos (cada uno se puede apagar)
            'grupos' => [
                'recordatorios' => (bool) ($this->aviso_recordatorios ?? true),
                'gym' => (bool) ($this->aviso_gym ?? true),
                'gym_min' => (int) ($this->aviso_gym_min ?: 30),
            ],
            'propio' => $propio ? [
                'nombre' => $this->rec_tono_nombre,
                // El nombre del archivo cambia con cada subida: sirve para que no quede uno viejo en caché
                'url' => '/api/tono/archivo?v='.substr(md5($this->rec_tono_archivo), 0, 8),
            ] : null,
        ];
    }
}
