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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $orderNo = $table->string('order_no', 32)->comment('业务订单号(唯一，幂等核心)');
            if (DB::connection()->getDriverName() === 'mysql') {
                $orderNo->collation('ascii_bin');
            }
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('table_id')->nullable();
            $table->string('table_no', 20)->nullable()->comment('下单时快照');
            $table->unsignedBigInteger('user_id');
            $table->tinyInteger('order_type')->default(1)->comment('1堂食 2自提');
            $table->string('status', 20)->default('WAIT_PAY')
                ->comment('WAIT_PAY/PAID/PREPARING/READY/COMPLETED/CLOSED/REFUNDING/REFUNDED');
            $table->unsignedInteger('total_amount')->comment('商品总额(分)');
            $table->unsignedInteger('discount_amount')->default(0)->comment('优惠(分)');
            $table->unsignedInteger('pay_amount')->comment('应付(分)');
            $table->unsignedInteger('paid_amount')->default(0)->comment('实付(分)');
            $table->unsignedInteger('refund_amount')->default(0)->comment('已退(分)');
            $table->unsignedBigInteger('coupon_id')->nullable();
            $table->string('remark', 255)->nullable();
            $table->unsignedTinyInteger('tableware_count')->default(0);
            $table->unsignedTinyInteger('dining_count')->default(1);
            $table->string('pay_trade_no', 64)->nullable()->comment('微信支付单号');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('expire_at')->nullable()->comment('待支付超时时间');
            $table->dateTime('completed_at')->nullable();
            $table->unsignedInteger('version')->default(0)->comment('乐观锁');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique('order_no', 'uk_order_no');
            $table->index(['store_id', 'status', 'created_at'], 'idx_store_status_created');
            $table->index(['user_id', 'created_at'], 'idx_user_created');
            $table->index(['table_id', 'status'], 'idx_table_status');
            $table->index(['status', 'expire_at'], 'idx_expire');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
