<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('dish_id');
            $table->unsignedBigInteger('sku_id');
            $table->string('dish_name', 100)->comment('下单快照');
            $table->string('spec_name', 100)->default('默认');
            $table->unsignedInteger('unit_price')->comment('成交单价(分)');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('amount')->comment('小计(分)');
            $table->json('attrs')->nullable()->comment('加料/忌口快照');
            $table->dateTime('created_at')->useCurrent();

            $table->index('order_id', 'idx_order_items_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
