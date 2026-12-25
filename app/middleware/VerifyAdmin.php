<?php

/** Only administrators may enter, also read-only ones. Parameters name session flags of other roles that may. */
class VerifyAdmin
{
    public function handle($request, Closure $next, ...$otherRoles)
    {
        if (!CommonUtilities::verify_login()) {
            return Redirect::to('home')->with('login-alert', true);
        }
        if (!Session::hasAny(['admin', 'admin-read-only', ...$otherRoles])) {
            return Redirect::to('home')->with('admin-alert', true);
        }
        return $next($request);
    }
}
