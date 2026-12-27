<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the account's own trial was used. `trial_ends_at` cannot tell: Cashier
 * clears it when Stripe creates a subscription, also one that is never paid.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'trial_used_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->timestampTz('trial_used_at')->nullable();
            });
        }

        DB::table('users')
            ->whereNotNull('trial_ends_at')
            ->whereNull('trial_used_at')
            ->update(['trial_used_at' => DB::raw('trial_ends_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('trial_used_at');
        });
    }
};
