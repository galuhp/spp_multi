<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user instanceof User
            && $user->isSiswa()
            && (bool) $user->must_change_password
            && ! $request->routeIs('password.force-change', 'password.force-change.update', 'logout', 'filament.*.auth.logout')
        ) {
            return redirect()->route('password.force-change');
        }

        return $next($request);
    }
}
