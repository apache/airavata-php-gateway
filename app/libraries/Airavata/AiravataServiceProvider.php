<?php namespace Airavata;

use Airavata\API\AiravataClient;
use Airavata\Service\Iam\Admin\Services\CPI\IamAdminServicesClient;
use Airavata\Service\Profile\Groupmanager\CPI\GroupManagerServiceClient;
use Airavata\Service\Profile\Tenant\CPI\TenantProfileServiceClient;
use Airavata\Service\Profile\User\CPI\UserProfileServiceClient;
use Illuminate\Support\ServiceProvider;
use Thrift\Transport\TSSLSocket;

/** Registers the Thrift clients behind the facades in Airavata\Facades. Each connects on first use. */
class AiravataServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->singleton('airavata', fn () => new AiravataClient($this->connect('airavata')));

        $this->registerProfileService('group_manager_services', 'GroupManagerService', GroupManagerServiceClient::class);
        $this->registerProfileService('iam_admin_services', 'IamAdminServices', IamAdminServicesClient::class);
        $this->registerProfileService('tenant_profile_services', 'TenantProfileService', TenantProfileServiceClient::class);
        $this->registerProfileService('user_profile_services', 'UserProfileService', UserProfileServiceClient::class);
    }

    private function registerProfileService($abstract, $serviceName, $clientClass)
    {
        $this->app->singleton($abstract, fn () => new $clientClass($this->connect('airavata-profile-service', $serviceName)));
    }

    /** @param string $server prefix of the "-server" and "-port" settings */
    private function connect($server, $serviceName = null)
    {
        $config = config('pga_config.airavata');
        $host = $config["$server-server"];
        // Airavata's certificate is self-signed and its server speaks TLS 1.2.
        $context = stream_context_create(['ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT,
        ]]);
        $transport = new TSSLSocket(str_contains($host, '://') ? $host : "tcp://$host", $config["$server-port"], $context);
        $transport->setRecvTimeout($config['airavata-timeout']);
        $transport->setSendTimeout($config['airavata-timeout']);
        try {
            $transport->open();
        } catch (\Exception $ex) {
            throw new \Exception('Unable to connect to ' . ($serviceName ?: 'Airavata'), 0, $ex);
        }
        return new AiravataProtocol($transport, $serviceName);
    }
}
