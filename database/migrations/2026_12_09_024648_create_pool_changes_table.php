<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The append-only audit trail of every pool a miner was pointed at, starting
 * with the pool it was added with (old_pool_url is null for that first row).
 *
 * Rows go away only when their miner does, which happens only when its owner
 * deletes their account; the app has no other way to edit or delete them.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pool_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('miner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('old_pool_url', 255)->nullable();
            $table->string('new_pool_url', 255);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at');

            $table->index(['miner_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pool_changes');
    }
};
