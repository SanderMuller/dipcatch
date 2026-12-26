<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shopping list changes of the app that were applied, so a repeat is not. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('applied_list_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('change_hash', 64);
            $table->timestampTz('applied_at')->index();
            $table->unique(['user_id', 'change_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applied_list_changes');
    }
};
