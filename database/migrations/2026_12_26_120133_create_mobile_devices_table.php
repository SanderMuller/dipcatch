<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The phones that get push alerts through the DipCatch app. The id is the
 * installation id the app makes on its first start, so a phone that changes
 * accounts keeps its one row.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('mobile_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->text('push_token')->unique();
            $table->string('platform', 16);
            $table->string('app_version', 32);
            $table->timestampTz('last_seen_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_devices');
    }
};
