<?php declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A shopping list change of the app that was applied, so the same one sent
 * again is not. Kept for six months: a phone keeps a change until it gets an
 * answer, however long that takes.
 *
 * @property int $id
 * @property int $user_id
 * @property string $change_hash
 * @property CarbonImmutable $applied_at
 */
#[WithoutTimestamps]
#[Unguarded]
final class AppliedListChange extends Model
{
    use MassPrunable;

    /**
     * @return EloquentQueryBuilder<self>
     */
    public function prunable(): EloquentQueryBuilder
    {
        return self::query()->where('applied_at', '<=', now()->subMonths(6));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['applied_at' => 'datetime'];
    }
}
