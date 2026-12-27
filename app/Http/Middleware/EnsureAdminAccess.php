<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Services\Admin\ActivityLogger;
use App\Support\AdminAccess;
use App\Support\Auth\GuardSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one gate in front of every admin route (alias `superadmin`, its name from before staff roles existed). Ends the
 * admin sign-in of an account that is no longer staff or was suspended, refuses a route the person has no permission
 * for, and makes sure every change and every refusal leaves a line in the activity log.
 */
class EnsureAdminAccess
{
    public function __construct(private ActivityLogger $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = AdminAccess::user();

        // Role and status can change after sign-in: checked on every request, not only at login.
        if (! $user?->isStaff() || $user->status === 'inactive') {
            if ($user) {
                GuardSession::logout($request, GuardSession::ADMIN);
            }

            return redirect()->route('admin.login')->with('error', 'You do not have access to the admin panel.');
        }

        $route = $request->route()?->getName();
        $permission = AdminAccess::permissionFor($route);
        $module = $permission && $permission !== AdminAccess::ANY_STAFF ? strtok($permission, '.') : 'admin';

        if (! $route || ! AdminAccess::allowsRoute($route, $user)) {
            $this->log->record($module, 'access_refused', outcome: ActivityLog::DENIED, note: $request->method().' '.$route);

            abort(403, 'Your role does not allow this. Ask a Super Admin if you need it.');
        }

        $before = $this->log->written();
        $response = $next($request);

        $changes = ! $request->isMethodSafe();
        $exports = str_ends_with($route, '.export');

        // Anything the model observer did not already record: exports, refused forms, actions without a model change.
        if (($changes || $exports) && $this->log->written() === $before) {
            $failed = $response->getStatusCode() >= 400 || ($request->hasSession() && ($request->session()->has('errors') || $request->session()->has('error')));

            $this->log->record(
                $module,
                $exports ? 'exported' : str_replace('admin.', '', $route),
                outcome: $failed ? ActivityLog::FAILED : ActivityLog::SUCCESS,
                note: $exports && $request->query() ? 'Filters: '.implode(', ', array_keys($request->query())) : null,
            );
        }

        return $response;
    }
}
