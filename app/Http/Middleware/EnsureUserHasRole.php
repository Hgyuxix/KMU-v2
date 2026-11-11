<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $strict = in_array('strict', $roles, true);
        $roles = array_values(array_filter(
            $roles,
            fn (string $role) => $role !== 'strict'
        ));
        $user = $request->user();

        if (!$user || !in_array($user->role, $roles, true)) {
            // Kalau user belum login, biarkan middleware auth yang handle.
            // Kalau sudah login tapi role salah, arahkan ke home-nya sendiri
            // daripada tampilkan halaman error 403 yang membingungkan.
            if (!$user) {
                return redirect()->route('login');
            }

            if ($strict) {
                abort(403);
            }

            $home = match ($user->role) {
                'admin'     => route('admin.users.index'),
                'kecamatan' => route('dashboard'),
                'kelurahan', 'fo' => route('kelurahan.index'),
                'kasi_pemerintahan', 'lurah', 'kasi_umum', 'sekcam', 'camat' => route('workflow.index'),
                default     => route('login'),
            };

            return redirect($home)->with(
                'info',
                'Anda tidak memiliki akses ke halaman tersebut.'
            );
        }

        return $next($request);
    }
}
