<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->integer('points')->default(0)->comment('可用积分(分)');
            $table->unsignedInteger('lifetime_points')->default(0)->comment('累计获得积分');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['store_id', 'user_id'], 'uk_member_account_store_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_accounts');
    }
};
