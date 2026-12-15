<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dishes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('category_id');
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->string('cover_url', 500)->nullable();
            $table->unsignedInteger('price')->default(0)->comment('基础价(分)');
            $table->tinyInteger('is_recommend')->default(0);
            $table->tinyInteger('status')->default(1)->comment('1上架 0下架');
            $table->integer('sort')->default(0);
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['store_id', 'category_id', 'status'], 'idx_store_cat_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dishes');
    }
};
