<?php

declare(strict_types=1);

namespace App\Domain\Webhooks;

/**
 * Standard Webhooks signature (https://www.standardwebhooks.com):
 * base64(HMAC-SHA256("{id}.{timestamp}.{body}")) sent as "v1,<sig>".
 */
final class Signer
{
    public function sign(string $secret, string $id, int $timestamp, string $body): string
    {
        $key = str_starts_with($secret, 'whsec_') ? base64_decode(substr($secret, 6), true) : $secret;

        return 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", (string) $key, true));
    }

    public function verify(string $secret, string $id, int $timestamp, string $body, string $header, int $now, int $tolerance = 300): bool
    {
        if (abs($now - $timestamp) > $tolerance) {
            return false;
        }
        $expected = $this->sign($secret, $id, $timestamp, $body);
        foreach (explode(' ', $header) as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }
}
