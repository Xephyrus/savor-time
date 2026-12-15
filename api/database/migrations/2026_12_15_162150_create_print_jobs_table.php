<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('order_id');
            $table->string('printer_id', 64)->nullable()->comment('云打印机SN');
            $table->tinyInteger('job_type')->default(1)->comment('1后厨单 2前台小票');
            $table->json('payload')->comment('打印内容快照');
            $table->tinyInteger('status')->default(0)->comment('0待打印 1成功 2失败');
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->dateTime('next_retry_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['store_id', 'status', 'next_retry_at'], 'idx_store_status_retry');
            $table->index('order_id', 'idx_print_jobs_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
    }
};
