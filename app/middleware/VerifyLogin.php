<?php

class VerifyLogin
{
    public function handle($request, Closure $next)
    {
        if (!CommonUtilities::verify_login()) {
            return Redirect::to('home')->with('login-alert', true);
        }
        return $next($request);
    }
}
