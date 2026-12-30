<?php

return [

    'driver' => 'file',

    'files' => storage_path('sessions'),

    'cookie' => 'laravel_session',

    // Sessions hold Thrift objects such as the user's authorization token.
    'serialization' => 'php',

];
