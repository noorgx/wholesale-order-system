<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Context;

/** RFC 9457 problem details. */
final class Problem
{
    /** @param array<string, mixed> $extra */
    public static function make(int $status, string $title, ?string $detail = null, ?string $type = null, array $extra = []): JsonResponse
    {
        $body = array_filter([
            'type' => $type !== null ? url('/problems/'.$type) : 'about:blank',
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => request()->getRequestUri(),
            'request_id' => Context::get('request_id'),
        ], fn ($v) => $v !== null) + $extra;

        return new JsonResponse($body, $status, ['Content-Type' => 'application/problem+json']);
    }
}
