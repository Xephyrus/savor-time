<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('member_accounts', function (Blueprint $table) {
            $table->integer('stored_value_balance')->default(0)->after('lifetime_points')->comment('储值余额(分)');
            $table->unsignedInteger('lifetime_stored_value')->default(0)->after('stored_value_balance')->comment('累计充入储值(分)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('member_accounts', function (Blueprint $table) {
            $table->dropColumn(['stored_value_balance', 'lifetime_stored_value']);
        });
    }
};
