<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('play_subscriptions', 'replaced_at')) {
            Schema::table('play_subscriptions', function (Blueprint $table): void {
                // Ours, not Google's: a sync overwrites `state`, but not this.
                $table->timestampTz('replaced_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('play_subscriptions', function (Blueprint $table): void {
            $table->dropColumn('replaced_at');
        });
    }
};
