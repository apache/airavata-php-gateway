<?php

use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;

return [

    'name' => 'Airavata PHP Gateway',

    'providers' => ServiceProvider::defaultProviders()->merge([
        Airavata\AiravataServiceProvider::class,
        GatewayServiceProvider::class,
        Keycloak\KeycloakServiceProvider::class,
    ])->toArray(),

    'aliases' => Facade::defaultAliases()->merge([
        'Airavata' => Airavata\Facades\Airavata::class,
        'GroupManagerService' => Airavata\Facades\GroupManagerServices::class,
        'IamAdminServices' => Airavata\Facades\IamAdminServices::class,
        'Keycloak' => Keycloak\Facades\Keycloak::class,
        'TenantProfileService' => Airavata\Facades\TenantProfileServices::class,
        'UserProfileService' => Airavata\Facades\UserProfileServices::class,
    ])->toArray(),

];
