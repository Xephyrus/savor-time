<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_refund_applications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('user_id');
            $table->string('reason', 255);
            $table->tinyInteger('status')->default(0)->comment('0待处理 1已同意退款 2已拒绝');
            $table->string('review_note', 255)->nullable();
            $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['store_id', 'status'], 'idx_order_refund_applications_store_status');
            $table->index('order_id', 'idx_order_refund_applications_order');
            $table->index('user_id', 'idx_order_refund_applications_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_refund_applications');
    }
};
