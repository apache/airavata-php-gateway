<?php

/** Tags for files under public/. */
class HTML
{
    public static function script($path)
    {
        return '<script src="' . asset($path) . '"></script>' . PHP_EOL;
    }

    public static function style($path)
    {
        return '<link media="all" type="text/css" rel="stylesheet" href="' . asset($path) . '">' . PHP_EOL;
    }

    public static function image($path, $alt, $attributes = [])
    {
        $tag = '<img src="' . asset($path) . '"';
        foreach ($attributes + ['alt' => $alt] as $name => $value) {
            $tag .= " $name=\"" . e($value) . '"';
        }
        return "$tag>";
    }
}
