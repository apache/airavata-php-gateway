<?php

use Illuminate\Support\EncodedHtmlString;
use Illuminate\Support\ServiceProvider;

class GatewayServiceProvider extends ServiceProvider
{
    public function boot()
    {
        // As in Laravel 4: {{ }} prints a value as it is, {{{ }}} escapes it but keeps entities it already has.
        Blade::setEchoFormat('%s');
        EncodedHtmlString::encodeUsing(fn ($value) => EncodedHtmlString::convert($value, doubleEncode: false));
    }
}
