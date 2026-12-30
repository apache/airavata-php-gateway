<?php namespace Keycloak;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Config;

class KeycloakServiceProvider extends ServiceProvider {

    /**
    * Register the service provider.
    *
    * @return void
    */
    public function register()
    {
        //registering service provider
        $this->app->singleton('keycloak', function()
        {
            $identityServerConfig = Config::get('pga_config.wsis');
            $airavataConfig = Config::get('pga_config.airavata');
            return new Keycloak(
                $identityServerConfig['tenant-domain'],
                // TODO: we can derive this from tenant-domain and service-url
                $identityServerConfig['openid-connect-discovery-url'],
                $identityServerConfig['oauth-client-key'],
                $identityServerConfig['oauth-client-secret'],
                $identityServerConfig['oauth-callback-url'],
                isset($identityServerConfig['cafile-path']) ? $identityServerConfig['cafile-path'] : null,
                $identityServerConfig['verify-peer'],
                $identityServerConfig['service-url'],
                $identityServerConfig['admin-username'],
                $identityServerConfig['admin-password'],
                $airavataConfig['gateway-id']
            );
        });
    }

}
