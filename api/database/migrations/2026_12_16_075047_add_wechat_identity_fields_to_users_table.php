<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('openid', 64)->nullable()->after('password');
            $table->string('unionid', 64)->nullable()->after('openid');
            $table->string('phone', 20)->nullable()->after('unionid');
            $table->string('nickname', 100)->nullable()->after('phone');
            $table->string('avatar_url', 500)->nullable()->after('nickname');
            $table->dateTime('last_login_at')->nullable()->after('avatar_url');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('openid', 'uk_users_openid');
            $table->index('unionid', 'idx_users_unionid');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('uk_users_openid');
            $table->dropIndex('idx_users_unionid');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'openid',
                'unionid',
                'phone',
                'nickname',
                'avatar_url',
                'last_login_at',
            ]);
        });
    }
};
