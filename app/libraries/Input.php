<?php

use Illuminate\Support\Facades\Request;

/** The request facade with the meaning Laravel 4 gave to Input: `has` is false for an empty value. */
class Input extends Request
{
    public static function get($key = null, $default = null)
    {
        return static::getFacadeRoot()->input($key, $default);
    }

    public static function has($key)
    {
        return static::getFacadeRoot()->filled($key);
    }
}
