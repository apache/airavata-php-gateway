<?php

$app_directory = dirname(__DIR__);

if (file_exists($maintenance = "$app_directory/app/storage/framework/maintenance.php")) {
    require $maintenance;
}

require "$app_directory/vendor/autoload.php";

$app = require "$app_directory/bootstrap/app.php";

$app->handleRequest(Illuminate\Http\Request::capture());
