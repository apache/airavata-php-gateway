<?php

/** A theme is a directory public/themes/<name> with Blade files in partials/ and views/. */
class Theme
{
    private $directory;

    private function __construct($name)
    {
        $this->directory = public_path("themes/$name");
        if (!is_dir($this->directory)) {
            throw new InvalidArgumentException("Theme [$name] not found.");
        }
    }

    public static function uses($name)
    {
        return new self($name ?: 'base');
    }

    public function partial($name)
    {
        return $this->file("partials/$name")->render();
    }

    /** @throws InvalidArgumentException if the theme has no such view */
    public function view($name)
    {
        return $this->file("views/$name");
    }

    private function file($path)
    {
        $file = "$this->directory/$path.blade.php";
        if (!is_file($file)) {
            throw new InvalidArgumentException("Theme file [$path] not found.");
        }
        return View::file($file);
    }
}
