<?php

class RedirectWhenAiravataIsDown
{
    public function handle($request, Closure $next)
    {
        $isAuthorizedUser = Session::has('authorized-user') || Session::has('admin') || Session::has('admin-read-only');
        // Users can always log out. The "airavata-down" flash value prevents an infinite redirect.
        if ($request->path() != 'logout' && $isAuthorizedUser
            && !CommonUtilities::isAiravataUp() && !Session::has('airavata-down')) {
            return Redirect::to('home')->with('airavata-down', true);
        }
        return $next($request);
    }
}
