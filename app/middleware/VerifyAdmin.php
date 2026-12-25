<?php

class VerifyAdmin
{
    public function handle($request, Closure $next)
    {
        if (!CommonUtilities::verify_login()) {
            return Redirect::to('home')->with('login-alert', true);
        }
        if (!Session::has('admin') && !Session::has('admin-read-only') && !Session::has('gateway-provider')) {
            return Redirect::to('home')->with('admin-alert', true);
        }
        return $next($request);
    }
}
