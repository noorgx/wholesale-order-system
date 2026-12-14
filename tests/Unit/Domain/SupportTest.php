<?php

use App\Domain\Billing\InvoiceNumber;
use App\Domain\Shared\Backoff;
use App\Domain\Shared\Money;
use App\Domain\Webhooks\Signer;

it('formats invoice numbers and due dates', function () {
    expect(InvoiceNumber::format(2026, 42))->toBe('INV-2026-000042')
        ->and(InvoiceNumber::dueDate(new DateTimeImmutable('2026-12-01'), 30)->format('Y-m-d'))->toBe('2026-12-31');
});

it('keeps backoff inside the equal-jitter window and under the cap', function () {
    expect(Backoff::seconds(1, 5, 3600, fn ($a, $b) => $a))->toBe(2)
        ->and(Backoff::seconds(4, 5, 3600, fn ($a, $b) => $b))->toBe(40)
        ->and(Backoff::seconds(30, 5, 3600, fn ($a, $b) => $b))->toBe(3600);
});

it('rounds percentages half up', function () {
    expect((new Money(250))->percentBps(100)->cents)->toBe(3)
        ->and((new Money(249))->percentBps(100)->cents)->toBe(2);
});

it('signs and verifies Standard Webhooks payloads', function () {
    $s = new Signer;
    $secret = 'whsec_'.base64_encode('0123456789abcdef0123456789abcdef');
    $sig = $s->sign($secret, 'msg_1', 1_700_000_000, '{"a":1}');

    expect($sig)->toStartWith('v1,')
        ->and($s->verify($secret, 'msg_1', 1_700_000_000, '{"a":1}', "v1,bogus {$sig}", 1_700_000_100))->toBeTrue()
        ->and($s->verify($secret, 'msg_1', 1_700_000_000, '{"a":2}', $sig, 1_700_000_100))->toBeFalse()
        ->and($s->verify($secret, 'msg_1', 1_700_000_000, '{"a":1}', $sig, 1_700_001_000))->toBeFalse();
});
