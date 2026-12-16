<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role', 20)->default('cashier');
            $table->tinyInteger('status')->default(1);
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['store_id', 'user_id'], 'uk_store_user');
            $table->index(['user_id', 'status'], 'idx_store_users_user_status');
            $table->index(['store_id', 'status'], 'idx_store_users_store_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_users');
    }
};
