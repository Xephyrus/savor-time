<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_waiting_payment_order_can_only_be_paid_or_closed(): void
    {
        $this->assertTrue(OrderStatus::WaitPay->canTransitionTo(OrderStatus::Paid));
        $this->assertTrue(OrderStatus::WaitPay->canTransitionTo(OrderStatus::Closed));
        $this->assertFalse(OrderStatus::WaitPay->canTransitionTo(OrderStatus::Completed));
        $this->assertFalse(OrderStatus::WaitPay->canTransitionTo(OrderStatus::Preparing));
    }

    public function test_after_payment_order_follows_kitchen_lifecycle(): void
    {
        $this->assertTrue(OrderStatus::Paid->canTransitionTo(OrderStatus::Preparing));
        $this->assertTrue(OrderStatus::Preparing->canTransitionTo(OrderStatus::Ready));
        $this->assertTrue(OrderStatus::Ready->canTransitionTo(OrderStatus::Completed));
        $this->assertFalse(OrderStatus::Paid->canTransitionTo(OrderStatus::Ready));
        $this->assertFalse(OrderStatus::Paid->canTransitionTo(OrderStatus::Completed));
    }

    public function test_refund_flow_can_finish_or_return_to_paid(): void
    {
        $this->assertTrue(OrderStatus::Paid->canTransitionTo(OrderStatus::Refunding));
        $this->assertTrue(OrderStatus::Preparing->canTransitionTo(OrderStatus::Refunding));
        $this->assertTrue(OrderStatus::Ready->canTransitionTo(OrderStatus::Refunding));
        $this->assertTrue(OrderStatus::Refunding->canTransitionTo(OrderStatus::Refunded));
        $this->assertTrue(OrderStatus::Refunding->canTransitionTo(OrderStatus::Paid));
        $this->assertTrue(OrderStatus::Refunding->canTransitionTo(OrderStatus::Preparing));
        $this->assertTrue(OrderStatus::Refunding->canTransitionTo(OrderStatus::Ready));
        $this->assertFalse(OrderStatus::Refunding->canTransitionTo(OrderStatus::Closed));
    }

    public function test_terminal_states_have_no_outgoing_transitions(): void
    {
        $this->assertSame([], OrderStatus::Completed->allowedTransitions());
        $this->assertSame([], OrderStatus::Closed->allowedTransitions());
        $this->assertSame([], OrderStatus::Refunded->allowedTransitions());
    }
}
