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
    'gym_birthdate', 'gym_sex', 'gym_height', 'gym_level', 'gym_objective', 'gym_minutes', 'gym_limits', 'gym_profile_at'])]
#[Hidden(['password', 'remember_token', 'google_id'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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

    /** Dispositivos donde activó las notificaciones. */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }
}
