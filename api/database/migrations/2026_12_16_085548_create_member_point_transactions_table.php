<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_point_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->integer('points')->comment('积分变动(正数增加负数扣减)');
            $table->tinyInteger('type')->comment('1获得 2抵扣 3返还 4退款冲销 5人工调整');
            $table->string('remark', 255)->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['store_id', 'user_id'], 'idx_member_points_store_user');
            $table->index('order_id', 'idx_member_points_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_point_transactions');
    }
};
