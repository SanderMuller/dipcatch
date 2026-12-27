<?php declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MobileDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A phone that gets push alerts through the DipCatch app. A row is its own
 * switch: turning alerts off in the app deletes it.
 *
 * @property string $id The installation id the app makes on its first start.
 * @property int $user_id
 * @property string $push_token Never log it.
 * @property string $platform
 * @property string $app_version
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property User $user
 */
#[Unguarded]
#[Hidden(['push_token'])]
final class MobileDevice extends Model
{
    /** @use HasFactory<MobileDeviceFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
