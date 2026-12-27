<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pro bought through Google Play, one row per purchase token. Every column but
 * the two about a refusal repeats what Google said at `synced_at`.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('play_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('product_id', 100);
            $table->string('base_plan_id', 100)->nullable();
            // Google states no maximum length for either token.
            $table->text('purchase_token')->unique();
            $table->text('linked_purchase_token')->nullable();
            $table->string('state', 64);
            $table->timestampTz('expires_at')->nullable();
            $table->boolean('auto_renewing');
            $table->string('latest_order_id', 100)->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->string('refused_reason', 32)->nullable();
            $table->timestampTz('refusal_told_at')->nullable();
            $table->timestampTz('synced_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('play_subscriptions');
    }
};
