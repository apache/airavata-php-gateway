<?php
/**
 * Checks who may read files, edit and submit forms, against the gateway at http://web.
 * Each check names what a user must see; it fails with the response that broke it.
 */

require __DIR__ . '/../parity/GatewayClient.php';
require __DIR__ . '/../fakes/accounts.php';

$client = new GatewayClient('http://web');
$failures = 0;

$check = function (string $expectation, bool $isMet, array $response = []) use (&$failures) {
    $failures += $isMet ? 0 : 1;
    echo $isMet ? 'ok      ' : 'FAILED  ', $expectation;
    echo $isMet || !$response ? "\n" : " (status {$response['status']}, location {$response['location']})\n";
};
$signIn = function (string $username, array $config = []) use ($client): array {
    $client->startScenario($username, $config);
    return $client->send('POST', 'login', ['username' => $username, 'password' => TEST_PASSWORD, 'Submit' => 'Sign in']);
};
$experiment = fn ($number) => "exp{$number}_00000000-0000-4000-8000-00000000000$number";
$sharing = ['airavata' => ['data-sharing-enabled' => true]];
$superAdminPortal = ['portal' => ['super-admin-portal' => true]];
$providerPortal = $superAdminPortal + ['wsis' => ['initial-role-name' => 'gateway-provider']];
$file = 'user1/projectp1/run/in put.txt';
$content = "uploaded input\n";
$isServed = fn ($response) => $response['status'] === 200 && $response['body'] === $content;
$isListed = fn ($response) => $response['status'] === 200 && str_contains($response['body'], 'in put.txt');
$isMissing = fn ($response) => $response['status'] === 404;
$isSentHome = fn ($response) => $response['status'] === 302 && str_ends_with($response['location'], '/home');
$calls = fn ($response) => array_column($response['thrift'], 'call');

// Files of the signed-in user
$signIn('user1');
$client->send('GET', 'account/dashboard');
$response = $client->send('GET', 'download', ['path' => $file]);
$check('a user downloads an own file', $isServed($response), $response);
$response = $client->send('GET', 'download', ['path' => "/$file"]);
$check('a user downloads an own file by a path with a leading slash', $isServed($response), $response);
$response = $client->send('GET', 'download', ['id' => 'airavata-dp://input']);
$check('a user downloads an own data product', $isServed($response), $response);
$response = $client->send('GET', 'files/get', ['path' => 'user1/projectp1/run']);
$check('a user lists an own directory', $isListed($response), $response);
$response = $client->send('GET', 'files/get', ['path' => 'user1']);
$check('a user lists the own top directory', $response['status'] === 200 && str_contains($response['body'], 'projectp1'), $response);

mkdir(GatewayClient::DATA_ROOT . '/user10');
file_put_contents(GatewayClient::DATA_ROOT . '/user10/secret.txt', 'secret');
symlink(GatewayClient::DATA_ROOT . '/user10/secret.txt', GatewayClient::DATA_ROOT . '/user1/link.txt');
foreach (['user10/secret.txt', 'user1/../user10/secret.txt', 'user1/link.txt', 'user1/../../../../etc/passwd', '../portal/app/routes.php', '', '.', '..', 'user1/none.txt'] as $path) {
    foreach (['download', 'files/get'] as $route) {
        $response = $client->send('GET', $route, ['path' => $path]);
        $check("$route finds nothing at '$path'", $isMissing($response), $response);
    }
}
foreach (['user10', 'user1/../user10', 'user1";//'] as $path) {
    $response = $client->send('GET', 'files/browse', ['path' => $path]);
    $check("files/browse opens the own directory instead of '$path'", str_contains($response['body'], 'PATH = "user1"'), $response);
}

// Files of others
$client->startScenario('anonymous', []);
foreach (['path' => $file, 'id' => 'airavata-dp://input'] as $parameter => $value) {
    $response = $client->send('GET', 'download', [$parameter => $value]);
    $check("a visitor signs in before a download by $parameter", $isSentHome($response), $response);
}
$reads = fn ($expId = null) => [
    'download by path' => $client->send('GET', 'download', ['path' => $file] + ($expId ? ['expId' => $expId] : [])),
    'download by id' => $client->send('GET', 'download', ['id' => 'airavata-dp://input'] + ($expId ? ['expId' => $expId] : [])),
    'directory listing' => $client->send('GET', 'files/get', ['path' => 'user1/projectp1/run'] + ($expId ? ['expId' => $expId] : [])),
];
$signIn('user2', $sharing);
foreach ($reads() as $kind => $response) {
    $check("another user gets no $kind", $isMissing($response), $response);
}
foreach ($reads($experiment(1)) as $kind => $response) {
    $check("a user with whom the experiment is shared gets the $kind", $isServed($response) || $isListed($response), $response);
}
foreach ($reads($experiment(5)) as $kind => $response) {
    $check("an own experiment that names another user's directory gives no $kind", $isMissing($response), $response);
}
$response = $client->send('GET', 'files/browse', ['path' => 'user1/projectp1/run', 'expId' => $experiment(1)]);
$check('a user with whom the experiment is shared browses its directory', str_contains($response['body'], $experiment(1)), $response);
file_put_contents(GatewayClient::DATA_ROOT . '/user1/private.txt', 'private');
$response = $client->send('GET', 'download', ['path' => 'user1/private.txt', 'expId' => $experiment(1)]);
$check('a shared experiment gives no file outside its directory', $isMissing($response), $response);
$summary = $client->send('GET', 'experiment/summary', ['expId' => $experiment(1)]);
preg_match_all('#href="http://web/download/?\?([^"]+)"#', $summary['body'], $links);
$check('the summary of a shared experiment links files', count($links[1]) > 0, $summary);
foreach (array_unique($links[1]) as $link) {
    parse_str(html_entity_decode($link), $parameters);
    $response = $client->send('GET', 'download', $parameters);
    $check("the link $link on the summary works", $isServed($response), $response);
}
$clone = $client->send('POST', 'experiment/clone', ['expId' => $experiment(1), 'projectId' => 'projectp3_00000000-0000-4000-8000-000000000003']);
$check('a clone copies single input files and collections', count(array_keys($calls($clone), 'Airavata.registerDataProduct')) === 2, $clone);
$signIn('user2');
foreach ($reads($experiment(1)) as $kind => $response) {
    $check("a user gets the $kind of an experiment that another portal shared", $isServed($response) || $isListed($response), $response);
}
$signIn('expiring1', $sharing);
foreach ($reads($experiment(1)) as $kind => $response) {
    $check("a user without access to the experiment gets no $kind", $isMissing($response), $response);
}
foreach (['admin1', 'reader1'] as $administrator) {
    $signIn($administrator);
    foreach ($reads($experiment(1)) as $kind => $response) {
        $check("$administrator gets the $kind of an experiment", $isServed($response) || $isListed($response), $response);
    }
}

// Editing
$editRoutes = array_filter(file(__DIR__ . '/edit-routes.txt', FILE_IGNORE_NEW_LINES));
$signIn('reader1', $superAdminPortal);
foreach ($editRoutes as $route) {
    [$method, $path] = explode(' ', $route);
    $response = $client->send($method, $path);
    $check("a read-only administrator is refused $route", $isSentHome($response) && !preg_grep('/^\w+\.(register|update|delete|add|generate|create|remove)/', $calls($response)), $response);
}
foreach (['admin/dashboard', 'admin/dashboard/gateway', 'admin/dashboard/users', 'admin/dashboard/notices', 'admin/dashboard/credential-store', 'app/module', 'app/interface', 'app/deployment', 'cr/browse', 'sr/browse', 'cr/edit?crId=cr-1', 'sr/edit?srId=sr-1'] as $path) {
    $response = $client->send('GET', $path);
    $check("a read-only administrator reads $path", $response['status'] === 200, $response);
}
$response = $client->send('POST', 'admin/check-roles', ['username' => 'user1'], ['ajax' => true]);
$check('a read-only administrator reads the roles of a user', $response['body'] === '["gateway-user"]', $response);
$signIn('provider1', $providerPortal);
$response = $client->send('POST', 'cr/create', ['hostname' => 'x']);
$check('a gateway provider is refused POST cr/create', $isSentHome($response), $response);
$response = $client->send('POST', 'provider/request-gateway', ['email-address' => 'nonsense']);
$check('a gateway provider may request a gateway', str_ends_with((string) $response['location'], '/admin/dashboard'), $response);
$response = $client->send('POST', 'provider/add-gateway', ['gateway-name' => 'x', 'email-address' => 'a@example.org']);
$check('a gateway provider cannot create an approved gateway', $isSentHome($response), $response);

foreach (['approveRequest', 'denyRequest', 'cancelRequest'] as $button) {
    $response = $client->send('POST', 'admin/update-gateway-request', ['internal_gateway_id' => 'internal-2', $button => 'true']);
    $check("a gateway provider is refused $button of another gateway", $isSentHome($response), $response);
}
$response = $client->send('POST', 'admin/update-gateway-request', ['internal_gateway_id' => 'internal-1', 'approveRequest' => 'true']);
$check('a gateway provider cannot approve an own gateway', $isSentHome($response), $response);
$response = $client->send('GET', 'account/update-gateway', ['gateway-id' => 'internal-2', 'updateRequest' => 'true']);
$check('a gateway provider cannot open another gateway', $isSentHome($response), $response);
$response = $client->send('POST', 'provider/update-details', ['internal-gateway-id' => 'internal-2', 'email-address' => 'a@example.org', 'gateway-id' => 'x', 'gateway-url' => 'x', 'project-details' => 'x', 'public-project-description' => 'x']);
$check('a gateway provider cannot update another gateway', $isSentHome($response), $response);
$response = $client->send('POST', 'provider/update-details', ['internal-gateway-id' => 'internal-4', 'email-address' => 'a@example.org', 'gateway-id' => 'x', 'gateway-url' => 'x', 'project-details' => 'x', 'public-project-description' => 'x']);
$check('a gateway provider cannot approve an own denied gateway by updating it', $isSentHome($response), $response);
$response = $client->send('GET', 'account/update-gateway', ['gateway-id' => 'internal-1']);
$check('an update form without a request returns home', $isSentHome($response), $response);

$changes = ['launch' => 'launchExperiment', 'cancel' => 'terminateExperiment'];
foreach (['reader1' => $sharing, 'user2' => $sharing] as $username => $config) {
    $signIn($username, $config);
    foreach ($changes as $button => $call) {
        $response = $client->send('POST', 'experiment/summary', ['expId' => $experiment(4), $button => 'x']);
        $check("$username cannot $button an experiment without write access", !in_array("Airavata.$call", $calls($response)), $response);
    }
    $response = $client->send('POST', 'experiment/update-sharing?expId=' . $experiment(1), [$username => ['read' => true, 'write' => true]], ['json' => true]);
    $check("$username cannot share an experiment without write access", str_contains($response['body'], '"success":false'), $response);
}
$signIn('reader1');
$response = $client->send('POST', 'experiment/edit', ['expId' => $experiment(2), 'save' => 'Save']);
$check('a read-only administrator cannot edit an experiment of another user', !in_array('Airavata.updateExperiment', $calls($response)), $response);
$signIn('user1');
$response = $client->send('POST', 'experiment/summary', ['expId' => $experiment(4), 'cancel' => 'x']);
$check('a user cancels an own experiment', in_array('Airavata.terminateExperiment', $calls($response)), $response);

// Addresses after sign-in
foreach (['admin1', 'user1', 'pending1'] as $username) {
    $response = $signIn($username);
    $check("no token is in the address after $username signs in", !preg_match('/code=|access-|refresh-/', (string) $response['location']), $response);
}
$client->startScenario('identity provider', []);
$response = $client->send('GET', 'callback-url', ['code' => 'code-user1']);
$check('no token is in the address after an identity provider', $response['status'] === 302 && !preg_match('/code=|access-|refresh-/', (string) $response['location']), $response);

// The desktop client reads its tokens from the address.
foreach ([TEST_PASSWORD => 'signs in', 'wrong' => 'signs in after a wrong password'] as $firstPassword => $case) {
    $client->startScenario("desktop client $case", []);
    $client->send('GET', 'login-desktop');
    if ($firstPassword !== TEST_PASSWORD) {
        $response = $client->send('POST', 'login', ['username' => 'user1', 'password' => $firstPassword, 'Submit' => 'Sign in']);
        $client->send('GET', substr($response['location'], strlen('http://web/')));
    }
    $response = $client->send('POST', 'login', ['username' => 'user1', 'password' => TEST_PASSWORD, 'Submit' => 'Sign in']);
    $check("the desktop client gets its tokens when a user $case", str_contains((string) $response['location'], '&code=access-') && str_contains($response['location'], '&refresh_code='), $response);
}

// Forms
$signIn('admin1', $superAdminPortal);
foreach (array_filter(file(__DIR__ . '/../parity/routes.txt', FILE_IGNORE_NEW_LINES)) as $route) {
    [$method, $path] = explode(' ', $route);
    if ($method === 'POST' && $path !== 'api-login') {
        $response = $client->send('POST', $path, [], ['token' => false, 'ajax' => true]);
        $check("POST $path needs the token of the session", $response['status'] === 419, $response);
    }
}
$response = $client->send('POST', 'api-login', ['username' => 'user1', 'password' => TEST_PASSWORD], ['token' => false]);
$check('a client without a session signs in with api-login', str_contains($response['body'], 'access_token'), $response);
foreach (['admin/add-new-gateway', 'admin/update-gateway-request', 'provider/request-gateway', 'provider/add-gateway', 'provider/update-details'] as $path) {
    $response = $client->send('GET', $path);
    $check("GET $path changes nothing", $isMissing($response), $response);
}
$pages = [
    'login-desktop', 'create', 'forgot-password', 'reset-password?username=user1&code=x', 'allocation-request', 'project/create', 'project/browse', 'experiment/create', 'experiment/browse',
    'project/edit?projId=projectp1_00000000-0000-4000-8000-000000000001', 'experiment/summary?expId=' . $experiment(1), 'experiment/edit?expId=' . $experiment(2),
    'account/dashboard', 'account/user-profile', 'account/user-profile-update-email', 'account/credential-store', 'account/user-compute-resources', 'account/user-storage-resources',
    'group/create', 'app/module', 'app/interface', 'app/deployment', 'cr/create', 'cr/browse', 'cr/edit?crId=cr-1', 'sr/create', 'sr/browse', 'sr/edit?srId=sr-1', 'gp/create',
    'admin/dashboard', 'admin/dashboard/gateway', 'admin/dashboard/users', 'admin/dashboard/roles', 'admin/dashboard/credential-store', 'admin/dashboard/notices', 'admin/add-gateway',
];
$client->startScenario('login page', []);
$response = $client->send('POST', 'login', ['username' => 'user1', 'password' => TEST_PASSWORD, 'Submit' => 'Sign in'], ['token' => false, 'referer' => 'login']);
$check('an expired login form does not sign in and opens again', $response['location'] === 'http://web/login', $response);
$response = $client->send('GET', 'login');
$check('the opened form says why', str_contains($response['body'], 'The page had expired'), $response);
$check('the login form has the token', (bool) preg_match('/name="_token" value="\w+"/', $response['body']), $response);
$signIn('admin1', $superAdminPortal);
foreach ($pages as $page) {
    $response = $client->send('GET', $page);
    preg_match_all('#<form\b[^>]*>.*?</form>#si', $response['body'], $forms);
    $unprotected = array_filter($forms[0], fn ($form) => preg_match('/^<form\b[^>]*method="post"/i', $form) && !preg_match('/name="_token" value="\w+"/', $form));
    $check("every form on $page has the token", $response['status'] === 200 && !$unprotected, $response);
}

// Gateway providers are not administrators
$signIn('provider1', $providerPortal);
foreach (['admin/dashboard/users', 'admin/dashboard/gateway', 'admin/dashboard/credential-store', 'cr/browse', 'sr/browse', 'app/module'] as $path) {
    $response = $client->send('GET', $path);
    $check("a gateway provider cannot open $path", $isSentHome($response), $response);
}
$response = $client->send('GET', 'admin/dashboard');
$check('a gateway provider opens the own dashboard', $response['status'] === 200 && str_contains($response['body'], 'Request a New Gateway'), $response);

echo $failures, " failed\n";
exit($failures ? 1 : 0);
