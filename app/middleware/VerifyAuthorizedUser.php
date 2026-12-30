<?php

class VerifyAuthorizedUser
{
    public function handle($request, Closure $next)
    {
        if (!CommonUtilities::verify_login()) {
            return Redirect::to('home')->with('login-alert', true);
        }
        if (!Session::has('admin') && !Session::has('admin-read-only') && !Session::has('authorized-user')) {
            return Redirect::to('home');
        }
        return $next($request);
    }
}
