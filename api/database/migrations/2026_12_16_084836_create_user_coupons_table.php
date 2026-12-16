<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_coupons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('coupon_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->tinyInteger('status')->default(0)->comment('0未使用 1已使用');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->dateTime('used_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['user_id', 'status'], 'idx_user_coupons_user_status');
            $table->index(['coupon_id', 'status'], 'idx_user_coupons_coupon_status');
            $table->index('order_id', 'idx_user_coupons_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_coupons');
    }
};
