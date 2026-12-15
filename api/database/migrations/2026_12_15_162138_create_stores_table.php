<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(0)->comment('租户/品牌ID');
            $table->string('name', 100)->comment('门店名称');
            $table->string('contact_phone', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->json('business_hours')->nullable()->comment('营业时间配置');
            $table->tinyInteger('status')->default(1)->comment('1营业 0停业');
            $table->tinyInteger('pay_mode')->default(1)->comment('1直连商户 2服务商分账');
            $table->string('wx_mch_id', 64)->nullable()->comment('微信商户号');
            $table->string('wx_sub_mch_id', 64)->nullable()->comment('子商户号(分账模式)');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index('tenant_id', 'idx_tenant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
