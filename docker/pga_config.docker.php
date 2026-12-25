<?php
/** Gateway configuration for docker compose: the shipped template pointed at the local fakes. */
$config = require app_path() . '/config/pga_config.php.template';

$overrides = array(
    'wsis' => array(
        'admin-role-name' => 'admin',
        'read-only-admin-role-name' => 'admin-read-only',
        'user-role-name' => 'gateway-user',
        'tenant-domain' => 'test',
        'admin-username' => 'keycloak-admin',
        'admin-password' => 'fake',
        'oauth-client-key' => 'pga',
        'oauth-client-secret' => 'fake',
        'oauth-callback-url' => 'http://localhost:8080/callback-url',
        'openid-connect-discovery-url' => 'http://fakes:8080/auth/realms/test/.well-known/openid-configuration',
        'service-url' => 'http://fakes:8080/auth',
    ),
    'airavata' => array(
        'airavata-server' => 'tls://fakes',
        'airavata-profile-service-server' => 'tls://fakes',
        'gateway-id' => 'test',
        'gateway-data-store-resource-id' => 'sr-1',
        'queue-name' => 'normal',
    ),
    'portal' => array(
        'admin-emails' => array('admin1@example.org', 'admin2@example.org'),
        'portal-email-username' => 'portal@example.org',
        'portal-email-password' => 'fake',
        'portal-smtp-server-host' => 'mail',
        'portal-smtp-server-port' => '1025',
        'reroute-to-django' => false,
    ),
);

// Lets a test change single values.
if (file_exists('/shared/pga_config.json')) {
    foreach (json_decode(file_get_contents('/shared/pga_config.json'), true) as $section => $values) {
        $overrides[$section] = array_replace($overrides[$section], $values);
    }
}

foreach ($overrides as $section => $values) {
    $config[$section] = array_replace($config[$section], $values);
}

return $config;
