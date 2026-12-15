<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tables', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('area_name', 50)->nullable()->comment('区域/楼层');
            $table->string('table_no', 20)->comment('桌号');
            $qrToken = $table->char('qr_token', 32)->comment('桌码唯一token');
            if (DB::connection()->getDriverName() === 'mysql') {
                $qrToken->collation('ascii_bin');
            }
            $table->unsignedTinyInteger('capacity')->nullable()->default(4)->comment('容纳人数');
            $table->tinyInteger('status')->default(0)->comment('0空闲 1占用 2待清台');
            $table->unsignedBigInteger('current_order_id')->nullable();
            $table->unsignedInteger('version')->default(0)->comment('乐观锁');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['store_id', 'table_no'], 'uk_store_table');
            $table->unique('qr_token', 'uk_qr_token');
            $table->index(['store_id', 'status'], 'idx_tables_store_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tables');
    }
};
