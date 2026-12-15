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
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('order_id');
            $orderNo = $table->string('order_no', 32);
            if (DB::connection()->getDriverName() === 'mysql') {
                $orderNo->collation('ascii_bin');
            }
            $outTradeNo = $table->string('out_trade_no', 64)->comment('商户支付单号(唯一)');
            if (DB::connection()->getDriverName() === 'mysql') {
                $outTradeNo->collation('ascii_bin');
            }
            $table->string('transaction_id', 64)->nullable()->comment('微信支付单号');
            $table->string('channel', 20)->default('wechat');
            $table->tinyInteger('type')->default(1)->comment('1支付 2退款');
            $table->unsignedInteger('amount');
            $table->tinyInteger('status')->default(0)->comment('0待处理 1成功 2失败');
            $table->json('raw_notify')->nullable()->comment('回调原文脱敏保存');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique('out_trade_no', 'uk_out_trade_no');
            $table->index('order_no', 'idx_order_no');
            $table->index('transaction_id', 'idx_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
