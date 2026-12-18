<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_shifts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('opened_by_user_id');
            $table->unsignedBigInteger('closed_by_user_id')->nullable();
            $table->tinyInteger('status')->default(1)->comment('1当班中 0已结束');
            $table->string('opening_note', 255)->nullable();
            $table->string('closing_note', 255)->nullable();
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->json('summary')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['store_id', 'status'], 'idx_store_shifts_store_status');
            $table->index(['store_id', 'opened_at'], 'idx_store_shifts_store_opened');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_shifts');
    }
};
