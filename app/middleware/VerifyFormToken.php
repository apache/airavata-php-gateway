<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/** Checks the token of same-origin requests too: a missing one reveals an ended session or an upload over post_max_size. */
class VerifyFormToken extends PreventRequestForgery
{
    protected function hasValidOrigin($request)
    {
        return false;
    }
}
