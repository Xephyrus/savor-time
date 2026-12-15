<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CoreSchemaTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function coreTableProvider(): iterable
    {
        yield 'stores' => ['stores'];
        yield 'tables' => ['tables'];
        yield 'categories' => ['categories'];
        yield 'dishes' => ['dishes'];
        yield 'dish_skus' => ['dish_skus'];
        yield 'orders' => ['orders'];
        yield 'order_items' => ['order_items'];
        yield 'payment_transactions' => ['payment_transactions'];
        yield 'print_jobs' => ['print_jobs'];
        yield 'idempotency_records' => ['idempotency_records'];
    }

    #[DataProvider('coreTableProvider')]
    public function test_creates_a_core_business_table(string $table): void
    {
        $this->assertTrue(Schema::hasTable($table), "Missing table [{$table}].");
    }

    public function test_orders_start_in_waiting_payment_state_with_integer_money(): void
    {
        DB::table('orders')->insert([
            'order_no' => 'ST20261216000001',
            'store_id' => 1,
            'user_id' => 1,
            'total_amount' => 2600,
            'pay_amount' => 2400,
        ]);

        $order = DB::table('orders')->where('order_no', 'ST20261216000001')->first();

        $this->assertNotNull($order);
        $this->assertSame('WAIT_PAY', $order->status);
        $this->assertSame(2600, $order->total_amount);
        $this->assertSame(2400, $order->pay_amount);
        $this->assertSame(0, $order->discount_amount);
        $this->assertSame(0, $order->paid_amount);
        $this->assertSame(0, $order->refund_amount);
    }

    public function test_table_qr_tokens_are_unique(): void
    {
        DB::table('tables')->insert([
            'store_id' => 1,
            'table_no' => 'A01',
            'qr_token' => str_repeat('a', 32),
        ]);

        $this->expectException(QueryException::class);

        DB::table('tables')->insert([
            'store_id' => 1,
            'table_no' => 'A02',
            'qr_token' => str_repeat('a', 32),
        ]);
    }

    public function test_idempotency_keys_are_unique_within_a_scope(): void
    {
        DB::table('idempotency_records')->insert([
            'scope' => 'order_create',
            'idem_key' => 'same-key',
        ]);

        $this->expectException(QueryException::class);

        DB::table('idempotency_records')->insert([
            'scope' => 'order_create',
            'idem_key' => 'same-key',
        ]);
    }
}
