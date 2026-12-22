<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Perfil del gym ya completo (adulto que empieza), para que el gym no pida llenarlo
            'gym_birthdate' => now()->subYears(25)->format('Y-m-d'),
            'gym_sex' => 'hombre',
            'gym_height' => 175,
            'gym_level' => 'nuevo',
            'gym_objective' => 'musculo',
            'gym_minutes' => 60,
            'gym_limits' => [],
            'gym_profile_at' => now(),
        ];
    }

    /** Sin el perfil del gym (como alguien que entra por primera vez). */
    public function sinPerfilGym(): static
    {
        return $this->state(fn () => [
            'gym_birthdate' => null, 'gym_sex' => null, 'gym_height' => null, 'gym_level' => null,
            'gym_objective' => null, 'gym_minutes' => null, 'gym_limits' => null, 'gym_profile_at' => null,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
