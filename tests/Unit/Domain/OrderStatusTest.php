<?php

use App\Domain\Ordering\CreditPolicy;
use App\Domain\Ordering\OrderStatus;
use App\Domain\Shared\Money;

it('allows only the documented transitions', function (OrderStatus $from, OrderStatus $to, bool $ok) {
    expect($from->canMoveTo($to))->toBe($ok);
})->with([
    [OrderStatus::PendingApproval, OrderStatus::Confirmed, true],
    [OrderStatus::Confirmed, OrderStatus::Picking, true],
    [OrderStatus::Picking, OrderStatus::Shipped, true],
    [OrderStatus::Shipped, OrderStatus::Completed, true],
    [OrderStatus::Picking, OrderStatus::Cancelled, true],
    [OrderStatus::Shipped, OrderStatus::Cancelled, false],
    [OrderStatus::Confirmed, OrderStatus::Shipped, false],
    [OrderStatus::Cancelled, OrderStatus::Confirmed, false],
]);

it('holds stock only before shipping', function () {
    expect(collect(OrderStatus::cases())->filter->holdsStock()->values()->all())
        ->toBe([OrderStatus::PendingApproval, OrderStatus::Confirmed, OrderStatus::Picking]);
});

it('puts an order over the credit limit on hold', function () {
    $p = new CreditPolicy;
    expect($p->initialStatus(new Money(10000), new Money(6000), new Money(4000)))->toBe(OrderStatus::Confirmed)
        ->and($p->initialStatus(new Money(10000), new Money(6000), new Money(4001)))->toBe(OrderStatus::PendingApproval);
});
