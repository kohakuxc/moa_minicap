<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSingleSession
{
    public const DISPLACED_MESSAGE = 'You have been logged out because your account was signed in on another device.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check() || ! User::hasActiveSessionColumn()) {
            return $next($request);
        }

        /** @var User $user */
        $user = Auth::user();
        $activeSessionToken = (string) (User::whereKey($user->getKey())->value('active_session_id') ?? '');
        $currentSessionToken = (string) $request->session()->get('moa_device_token', '');

        if ($activeSessionToken === '' || ($currentSessionToken !== '' && hash_equals($activeSessionToken, $currentSessionToken))) {
            return $next($request);
        }

        $isStaff = $user->isStaff();
        $redirectPath = $isStaff ? '/?staff-login=1&session_replaced=1' : '/?login=1&session_replaced=1';

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash('session_replaced_notice', self::DISPLACED_MESSAGE);
        $request->session()->flash('session_replaced_portal', $isStaff ? 'staff' : 'patient');

        if ($request->expectsJson() || $request->routeIs('auth.session-status')) {
            return response()->json([
                'active' => false,
                'replaced' => true,
                'message' => self::DISPLACED_MESSAGE,
                'redirect' => $redirectPath,
            ], 401);
        }

        return redirect($redirectPath);
    }
}
