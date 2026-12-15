<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dish_skus', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('dish_id');
            $table->string('spec_name', 100)->default('默认')->comment('如 大份/加辣');
            $table->unsignedInteger('price')->comment('该规格实际售价(分)');
            $table->integer('stock')->default(-1)->comment('-1不限量，>=0为剩余可售');
            $table->tinyInteger('sold_out')->default(0)->comment('沽清开关');
            $table->tinyInteger('status')->default(1);
            $table->unsignedInteger('version')->default(0)->comment('乐观锁扣库存');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index('dish_id', 'idx_dish');
            $table->index(['store_id', 'status'], 'idx_dish_skus_store_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dish_skus');
    }
};
