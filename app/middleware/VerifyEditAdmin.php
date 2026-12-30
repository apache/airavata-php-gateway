<?php

/** Only administrators may edit; read-only administrators may not. Parameters name session flags of other roles that may. */
class VerifyEditAdmin
{
    public function handle($request, Closure $next, ...$otherRoles)
    {
        if (!CommonUtilities::verify_login()) {
            return Redirect::to('home')->with('login-alert', true);
        }
        if (!Session::hasAny(['admin', ...$otherRoles])) {
            return Redirect::to('home')->with('admin-alert', true);
        }
        return $next($request);
    }
}
