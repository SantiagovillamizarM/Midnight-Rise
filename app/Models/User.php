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
    'aviso_recordatorios', 'aviso_gym', 'aviso_gym_min',
    'nut_goal', 'nut_activity', 'nut_kcal', 'nut_protein', 'nut_carbs', 'nut_fat', 'nut_water', 'nut_glass_ml', 'nut_exercise', 'nut_timezone', 'nut_setup_at',
    'aviso_agua', 'aviso_agua_horas', 'aviso_agua_desde', 'aviso_agua_hasta', 'aviso_agua_at', 'money_currency'])]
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
        'nut_glass_ml' => 250,
        'nut_exercise' => true,
        'aviso_agua' => false,
        'aviso_agua_horas' => 2,
        'aviso_agua_desde' => 8,
        'aviso_agua_hasta' => 21,
        'money_currency' => 'COP',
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
            'music_focus' => 'array',
            'profile_style' => 'array',
            'password' => 'hashed',
            'muted_alerts' => 'array',
            'tutoriales' => 'array',
            'money_tips' => 'array',
            'gym_birthdate' => 'date',
            'gym_limits' => 'array',
            'gym_profile_at' => 'datetime',
            'rec_alarma' => 'boolean',
            'aviso_recordatorios' => 'boolean',
            'aviso_gym' => 'boolean',
            'aviso_gym_min' => 'integer',
            'nut_exercise' => 'boolean',
            'nut_setup_at' => 'datetime',
            'aviso_agua' => 'boolean',
            'aviso_agua_at' => 'datetime',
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

    /** Grupos de rutinas del gym; el activo es routine_group_id. */
    public function routineGroups(): HasMany
    {
        return $this->hasMany(RoutineGroup::class);
    }

    /** Las rutinas del grupo activo: las que cuentan para hoy, el calendario, los avisos y la racha. */
    public function rutinasActivas(): HasMany
    {
        return $this->routines()->when($this->routine_group_id, fn ($q, $g) => $q->where('routine_group_id', $g));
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
    public function foods(): HasMany
    {
        return $this->hasMany(Food::class);
    }

    public function foodEntries(): HasMany
    {
        return $this->hasMany(FoodEntry::class);
    }

    public function savedMeals(): HasMany
    {
        return $this->hasMany(SavedMeal::class);
    }

    public function foodFavorites(): HasMany
    {
        return $this->hasMany(FoodFavorite::class);
    }

    public function waterDays(): HasMany
    {
        return $this->hasMany(WaterDay::class);
    }

    public function moneyAccounts(): HasMany
    {
        return $this->hasMany(MoneyAccount::class);
    }

    public function moneyCategories(): HasMany
    {
        return $this->hasMany(MoneyCategory::class);
    }

    public function moneyTransactions(): HasMany
    {
        return $this->hasMany(MoneyTransaction::class);
    }

    public function savingsGoals(): HasMany
    {
        return $this->hasMany(SavingsGoal::class);
    }

    public function debts(): HasMany
    {
        return $this->hasMany(Debt::class);
    }

    public function recurringPayments(): HasMany
    {
        return $this->hasMany(RecurringPayment::class);
    }

    public function songs(): HasMany
    {
        return $this->hasMany(Song::class);
    }

    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    public function musicLinks(): HasMany
    {
        return $this->hasMany(MusicLink::class);
    }

    public function focusSessions(): HasMany
    {
        return $this->hasMany(FocusSession::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** Tonos que trae la app (se generan en el navegador, no son archivos). */
    public const TONOS = ['campana' => 'Campana', 'digital' => 'Digital', 'suave' => 'Suave', 'pulso' => 'Pulso'];

    /** Lo que necesita el navegador para sonar los recordatorios. */
    /** La foto que se muestra: la que subió, si no la de Google; null = la inicial del nombre. */
    public function fotoUrl(): ?string
    {
        if ($this->photo === 'ninguna') {
            return null;
        }
        if ($this->photo) {
            return '/app/perfil/foto?v='.substr(md5($this->photo), 0, 8);
        }

        return $this->avatar;
    }

    /** La portada que subió (imagen o GIF). */
    public function bannerUrl(): ?string
    {
        return $this->banner ? '/app/perfil/portada?v='.substr(md5($this->banner), 0, 8) : null;
    }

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
