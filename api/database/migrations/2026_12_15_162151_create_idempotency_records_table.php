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
        Schema::create('idempotency_records', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 32)->comment('order_create/pay_notify/refund');
            $idemKey = $table->string('idem_key', 128)->comment('幂等键');
            if (DB::connection()->getDriverName() === 'mysql') {
                $idemKey->collation('ascii_bin');
            }
            $table->json('result')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->unique(['scope', 'idem_key'], 'uk_scope_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_records');
    }
};
