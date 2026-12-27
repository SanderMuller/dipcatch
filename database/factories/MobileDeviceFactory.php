<?php declare(strict_types=1);

namespace Database\Factories;

use App\Models\MobileDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MobileDevice>
 */
class MobileDeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'user_id' => User::factory(),
            'push_token' => 'token-' . Str::random(40),
            'platform' => 'android',
            'app_version' => '1.0.0',
            'last_seen_at' => now(),
        ];
    }
}
