<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('name', 100);
            $table->tinyInteger('type')->default(1)->comment('1固定金额满减');
            $table->unsignedInteger('amount');
            $table->unsignedInteger('min_order_amount')->default(0);
            $table->unsignedInteger('total_quantity')->default(0)->comment('0不限量');
            $table->unsignedInteger('per_user_limit')->default(1);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['store_id', 'status'], 'idx_coupons_store_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};
