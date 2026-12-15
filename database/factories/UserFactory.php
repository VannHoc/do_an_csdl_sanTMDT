<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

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
            'email' => strtolower(trim(fake()->unique()->safeEmail())),
            'password_hash' => static::$password ??= Hash::make('password123'),
            'role' => 'user',
            'locked_at' => null,
            'lock_reason' => null,
            'created_at' => now(),
        ];
    }

    /**
     * Tạo tài khoản quản trị viên.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin',
        ]);
    }

    /**
     * Tạo tài khoản bị khóa kèm lý do hợp lệ.
     */
    public function locked(string $reason = 'Vi phạm quy định sàn'): static
    {
        return $this->state(fn (array $attributes) => [
            'locked_at' => now(),
            'lock_reason' => $reason,
        ]);
    }
}
