<?php

namespace App\Http\Middleware;

use App\Support\Problem;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency-Key on POST (IETF draft-ietf-httpapi-idempotency-key-header).
 * Same key + same body: the first response is replayed. Same key + other body: 422.
 * Same key while the first request still runs: 409. Keys live 24 h.
 */
class Idempotency
{
    public function handle(Request $request, Closure $next, string $required = 'required'): Response
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null || $key === '') {
            return $required === 'required'
                ? Problem::make(400, 'Idempotency-Key header required', 'Send a unique key (for example a UUID) with every POST that creates something.', 'idempotency-key-missing')
                : $next($request);
        }
        if (strlen($key) > 128) {
            return Problem::make(400, 'Idempotency-Key too long', 'Use at most 128 characters.', 'idempotency-key-invalid');
        }

        $userId = (int) $request->user()?->getAuthIdentifier();
        $hash = hash('sha256', $request->method().' '.$request->path()."\n".$request->getContent());

        try {
            DB::table('idempotency_keys')->insert(['user_id' => $userId, 'key' => $key, 'request_hash' => $hash, 'created_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            $row = DB::table('idempotency_keys')->where(['user_id' => $userId, 'key' => $key])->first();
            if ($row === null) {
                return Problem::make(409, 'Request in progress', 'Retry shortly.', 'idempotency-in-progress');
            }
            if (! hash_equals($row->request_hash, $hash)) {
                return Problem::make(422, 'Idempotency-Key reused', 'This key was already used with a different request body.', 'idempotency-key-reused');
            }
            if ($row->status === null) {
                return Problem::make(409, 'Request in progress', 'The first request with this key has not finished. Retry shortly.', 'idempotency-in-progress')
                    ->header('Retry-After', '1');
            }

            return response((string) $row->response, (int) $row->status, ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true']);
        }

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            DB::table('idempotency_keys')->where(['user_id' => $userId, 'key' => $key])->delete();
            throw $e;
        }

        // Keep final answers (2xx and 4xx). 5xx and 409 conflicts may succeed on retry, so free the key.
        $status = $response->getStatusCode();
        if ($status >= 500 || $status === 409 || $status === 429) {
            DB::table('idempotency_keys')->where(['user_id' => $userId, 'key' => $key])->delete();
        } else {
            DB::table('idempotency_keys')->where(['user_id' => $userId, 'key' => $key])->update(['status' => $status, 'response' => $response->getContent()]);
        }

        return $response;
    }
}
