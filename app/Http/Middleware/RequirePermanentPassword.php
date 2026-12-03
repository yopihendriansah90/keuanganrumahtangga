<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequirePermanentPassword
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->must_change_password) {
            return redirect()->route('password.form');
        }

        return $next($request);
    }
}
