<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The portal is for customer users. Staff go to the admin panel. */
class EnsureCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->customer_id === null) {
            return redirect('/admin');
        }

        return $next($request);
    }
}
