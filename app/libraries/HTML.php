<?php

/** Tags for files under public/; scripts and styles carry their version. */
class HTML
{
    public static function script($path)
    {
        return '<script src="' . self::versioned($path) . '"></script>' . PHP_EOL;
    }

    public static function style($path)
    {
        return '<link media="all" type="text/css" rel="stylesheet" href="' . self::versioned($path) . '">' . PHP_EOL;
    }

    private static function versioned($path)
    {
        return asset($path) . '?v=' . filemtime(public_path($path));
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
