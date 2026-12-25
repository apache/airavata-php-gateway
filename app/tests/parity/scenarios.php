<?php
/**
 * What a browser does in each scenario: name => [config => pga_config overrides, steps => [method, path, parameters, options]].
 * A callable step prepares files instead of sending a request. Every scenario starts with fresh fake data and no session.
 */

require_once __DIR__ . '/../fakes/accounts.php';

$projectId = fn ($number) => "projectp{$number}_00000000-0000-4000-8000-00000000000$number";
$experimentId = fn ($number) => "exp{$number}_00000000-0000-4000-8000-00000000000$number";
$createdId = fn ($prefix, $number = 1) => "{$prefix}_00000000-0000-4000-8000-00000000000$number";
$login = fn ($username) => ['POST', 'login', ['username' => $username, 'password' => TEST_PASSWORD, 'Submit' => 'Sign in']];
$sharing = ['airavata' => ['data-sharing-enabled' => true]];
$ajax = ['ajax' => true];

$externalProvider = ['oauth-grant-type' => 'authorization_code', 'name' => 'CILogon', 'oauth-authorize-url-extra-params' => 'kc_idp_hint=oidc', 'logo' => '/assets/x.png'];
$passwordProvider = ['oauth-grant-type' => 'password', 'name' => 'Password'];

// Every route without parameters, for each kind of user. Shows who may enter and that no route is missing.
$routeSteps = [];
foreach (file(__DIR__ . '/routes.txt', FILE_IGNORE_NEW_LINES) as $route) {
    // logout would end the session.
    if ($route !== 'GET logout') {
        [$method, $path] = explode(' ', $route);
        $routeSteps[] = [$method, str_replace('{theme_view}', 'about', $path)];
    }
}
$routeSteps = array_merge($routeSteps, [['GET', ''], ['GET', 'home'], ['GET', 'no/such/page'], ['POST', 'no/such/page'], ['GET', 'logout']]);

$scenarios = [];
foreach (['anonymous', 'pending1', 'user1', 'reader1', 'admin1'] as $username) {
    $scenarios["every route as $username"] = ['steps' => array_merge($username === 'anonymous' ? [] : [$login($username)], $routeSteps)];
}
// SciGaP gives new users the gateway-provider role; any other setting hides that role from the gateway.
$providerPortal = ['portal' => ['super-admin-portal' => true], 'wsis' => ['initial-role-name' => 'gateway-provider']];
$scenarios['every route as provider1'] = ['config' => $providerPortal, 'steps' => array_merge([$login('provider1')], $routeSteps)];
$scenarios['every route as super admin'] = ['config' => ['portal' => ['super-admin-portal' => true]], 'steps' => array_merge([$login('admin1')], $routeSteps)];

$scenarios['login'] = ['steps' => [
    ['GET', 'login'],
    ['POST', 'login', ['username' => 'user1', 'password' => 'wrong', 'Submit' => 'Sign in']],
    ['GET', 'login', ['status' => 'failed']],
    ['POST', 'login', ['username' => 'stale1', 'password' => TEST_PASSWORD, 'Submit' => 'Sign in']],
    ['GET', 'login', ['status' => 'failed']],
    ['POST', 'login', ['username' => 'USER1', 'password' => TEST_PASSWORD, 'Submit' => 'Sign in']],
    ['GET', 'account/dashboard', ['status' => 'ok']],
    ['GET', 'login'],
    ['GET', 'home'],
    ['GET', 'home/'],
    ['GET', 'setUserTimezone', ['timezone' => '5']],
    ['GET', 'logout'],
    ['GET', 'account/dashboard'],
    ['POST', 'api-login', ['username' => 'user1', 'password' => TEST_PASSWORD]],
    ['POST', 'api-login', ['username' => 'user1', 'password' => 'wrong']],
    ['GET', 'refreshed-token-desktop', ['refresh_code' => 'refresh-user1']],
    ['GET', 'refreshed-token-desktop', ['refresh_code' => 'refresh-nobody']],
]];
$scenarios['login through an identity provider'] = [
    'config' => ['wsis' => ['auth-options' => [$externalProvider]]],
    'steps' => [
        ['GET', 'login'],
        ['GET', 'login-desktop'],
        ['GET', 'create'],
        ['GET', 'callback-url', ['error' => 'denied']],
        ['GET', 'callback-url', ['code' => 'code-nobody']],
        ['GET', 'callback-url', ['code' => 'code-user1']],
        ['GET', 'account/dashboard'],
        ['GET', 'logout'],
        ['GET', 'callback-url', ['code' => 'code-firstlogin1']],
        ['GET', 'account/dashboard'],
    ],
];
$scenarios['login with several options'] = [
    'config' => ['wsis' => ['auth-options' => [$passwordProvider, $externalProvider, ['name' => 'Google'] + $externalProvider]]],
    'steps' => [['GET', 'login'], ['GET', 'login-desktop'], ['GET', 'create']],
];
$scenarios['token refresh'] = ['steps' => [$login('expiring1'), ['GET', 'account/dashboard'], ['GET', 'project/browse']]];
$scenarios['token refresh refused'] = ['steps' => [
    $login('expired1'),
    ['GET', 'project/browse'],
    ['GET', 'project/browse'],
]];
$scenarios['airavata down'] = ['steps' => [
    $login('user1'),
    fn () => touch('/shared/airavata-down'),
    ['GET', 'project/browse'],
    ['GET', 'home'],
    ['GET', 'home'],
    ['GET', 'airavata/down'],
    ['GET', 'logout'],
]];
$scenarios['reroute to django'] = ['config' => ['portal' => ['reroute-to-django' => true]], 'steps' => [$login('admin1'), ['GET', 'admin/dashboard']]];
$account = ['username' => 'newuser1', 'password' => TEST_PASSWORD, 'confirm_password' => TEST_PASSWORD, 'email' => 'new@example.org', 'confirm_email' => 'new@example.org', 'first_name' => 'New', 'last_name' => "O'User"];
$scenarios['create an account'] = ['steps' => [
    ['GET', 'create'],
    ['POST', 'create', ['username' => 'Bad Name', 'password' => 'weak', 'confirm_email' => 'x', 'email' => 'nonsense'] + $account],
    ['GET', 'create'],
    ['POST', 'create', ['username' => '', 'password' => '', 'email' => ''] + $account],
    ['GET', 'create'],
    ['POST', 'create', ['username' => 'provider1'] + $account],
    ['GET', 'create'],
    ['POST', 'create', $account],
    ['GET', 'confirm-user-registration', ['username' => 'newuser1', 'code' => 'wrong']],
    ['GET', 'confirm-user-registration', ['username' => 'newuser1', 'code' => '{mail-code}']],
    ['GET', 'login'],
    ['POST', 'confirm-user-registration', ['username' => 'newuser1', 'code' => '{mail-code}']],
    ['GET', 'confirm-user-registration', ['username' => 'nobody', 'code' => 'x']],
    $login('newuser1'),
]];
$scenarios['reset a password'] = ['steps' => [
    ['POST', 'forgot-password', ['username' => '']],
    ['POST', 'forgot-password', ['username' => 'nobody']],
    ['GET', 'forgot-password'],
    ['POST', 'forgot-password', ['username' => 'user1']],
    ['GET', 'forgot-password'],
    ['GET', 'reset-password', ['username' => 'user1', 'code' => '{mail-code}']],
    ['POST', 'reset-password', ['username' => 'user1', 'code' => '{mail-code}', 'new_password' => 'weak', 'confirm_new_password' => 'other']],
    ['GET', 'reset-password'],
    ['POST', 'reset-password', ['username' => 'user1', 'code' => '{mail-code}', 'new_password' => 'NewSecret2!', 'confirm_new_password' => 'NewSecret2!']],
    ['GET', 'login'],
    ['POST', 'login', ['username' => 'user1', 'password' => 'NewSecret2!', 'Submit' => 'Sign in']],
    ['POST', 'reset-password', ['username' => 'user1', 'code' => '{mail-code}', 'new_password' => 'NewSecret2!', 'confirm_new_password' => 'NewSecret2!']],
    ['GET', 'forgot-password'],
]];

$userPreference = ['gatewayId' => 'test', 'loginUserName' => 'user1', 'preferredBatchQueue' => 'long', 'scratchLocation' => '/scratch/me', 'allocationProjectNumber' => 'A-2', 'qualityOfService' => '',
    'reservation' => '', 'reservationStartTime' => '', 'reservationEndTime' => '', 'resourceSpecificCredentialStoreToken' => 'ssh-2'];
$scenarios['user settings'] = ['steps' => [
    $login('user1'),
    ['GET', 'setUserTimezone', ['timezone' => '5']],
    ['GET', 'account/credential-store'],
    ['POST', 'account/add-credential', ['credential-description' => '']],
    ['GET', 'account/credential-store'],
    ['POST', 'account/add-credential', ['credential-description' => 'Laptop']],
    ['GET', 'account/credential-store'],
    ['POST', 'account/set-default-credential', ['defaultToken' => $createdId('ssh')]],
    ['POST', 'account/delete-credential', ['credentialStoreToken' => $createdId('ssh')]],
    ['POST', 'account/delete-credential', ['credentialStoreToken' => 'ssh-2']],
    ['GET', 'account/credential-store'],
    ['POST', 'account/add-user-crp', ['computeResourceId' => 'cr-2'] + $userPreference],
    ['GET', 'account/user-compute-resources'],
    ['POST', 'account/update-user-crp', ['computeResourceId' => 'cr-2', 'reservationStartTime' => '01/02/2020 3:04 AM', 'reservationEndTime' => '02/02/2020 3:04 PM'] + $userPreference],
    ['GET', 'account/user-compute-resources'],
    ['POST', 'account/delete-user-crp', ['rem-user-crId' => 'cr-2']],
    ['GET', 'account/user-compute-resources'],
    ['POST', 'account/add-user-srp', ['gatewayId' => 'test', 'storageResourceId' => 'sr-2', 'loginUserName' => 'user1', 'fileSystemRootLocation' => '/x', 'resourceSpecificCredentialStoreToken' => '']],
    ['GET', 'account/user-storage-resources'],
    ['POST', 'account/update-user-srp', ['gatewayId' => 'test', 'storageResourceId' => 'sr-2', 'loginUserName' => 'user2', 'fileSystemRootLocation' => '/y', 'resourceSpecificCredentialStoreToken' => 'ssh-1']],
    ['POST', 'account/delete-user-srp', ['rem-user-srId' => 'sr-2']],
    ['GET', 'account/user-profile'],
    ['POST', 'account/user-profile', ['firstName' => 'Zoë', 'lastName' => '<b>', 'homeOrganization' => '']],
    ['GET', 'account/user-profile'],
    ['GET', 'account/user-profile-update-email'],
    ['POST', 'account/user-profile-update-email', ['newEmail' => 'other@example.org']],
    ['GET', 'user-profile-confirm-email', ['username' => 'user1', 'code' => 'wrong']],
    ['GET', 'account/user-profile-update-email'],
    ['POST', 'account/user-profile-update-email', ['newEmail' => 'other@example.org']],
    ['GET', 'user-profile-confirm-email', ['username' => 'user1', 'code' => '{mail-code}']],
    ['GET', 'account/user-profile'],
    ['POST', 'notice-seen-ack', ['notice-count' => '2']],
    ['GET', 'home'],
]];

$projectSteps = [
    $login('user1'),
    ['GET', 'project/browse'],
    ['GET', 'project/create'],
    ['POST', 'project/create', ['project-name' => "New <project> & 'more'", 'project-description' => 'About', 'save' => 'Save', 'share-settings' => '{"user2":{"read":true,"write":false}}']],
    ['GET', 'project/summary', ['projId' => $createdId('project')]],
    ['GET', 'project/summary', ['projId' => $projectId(1)]],
    ['GET', 'project/summary', ['projId' => $projectId(3)]],
    ['GET', 'project/summary', ['projId' => 'missing']],
    ['GET', 'project/edit', ['projId' => $projectId(2)]],
    ['GET', 'project/edit', ['projId' => $projectId(3)]],
    ['POST', 'project/edit', ['projectId' => $projectId(2), 'projectOwner' => 'user1', 'project-name' => 'Renamed', 'project-description' => '', 'save' => 'Save', 'share-settings' => '{"user2":{"read":true,"write":true}}']],
    ['GET', 'project/summary', ['projId' => $projectId(2)]],
    ['POST', 'project/edit', ['projectId' => $projectId(2), 'projectOwner' => 'user1', 'project-name' => 'reject', 'project-description' => 'x', 'save' => 'Save', 'share-settings' => '{"user2":{"read":true,"write":true}}']],
    ['POST', 'project/browse', ['search-key' => 'project-name', 'search-value' => 'def*', 'search' => 'Search']],
    ['POST', 'project/browse', ['search-key' => 'project-description', 'search-value' => 'zzz', 'search' => 'Search']],
    ['POST', 'project/browse', ['pageNo' => '1', 'next' => 'Next']],
    ['POST', 'project/browse', ['pageNo' => '2', 'prev' => 'Previous']],
    ['GET', 'project/shared-users', ['resourceId' => $projectId(1)]],
    ['GET', 'project/unshared-users', ['resourceId' => $projectId(1)]],
    ['GET', 'project/all-users'],
];
$scenarios['projects'] = ['steps' => $projectSteps];
$scenarios['projects with sharing'] = ['config' => $sharing, 'steps' => $projectSteps];

$experiment = ['experiment-name' => 'My #1 run', 'experiment-description' => "It's <new>", 'project' => $projectId(1), 'application' => 'app-echo'];
$queue = ['compute-resource' => 'cr-1', 'queue-name' => 'normal', 'node-count' => '1', 'cpu-count' => '16', 'wall-time' => '30', 'walltime-count' => '30', 'total-physical-memory' => ''];
$inputs = ['Message_Text' => 'hello world', 'Mode' => 'fast', 'Count' => '7', 'Scale' => '1.5'];
$notify = ['enableEmailNotification' => '1', 'emailAddresses' => ['a@example.org', '', 'a@example.org', 'b@example.org']];
$share = ['share-settings' => '{"user2":{"read":true,"write":false},"admin1":{"read":true,"write":true}}'];
$uploads = ['files' => ['Input_File' => 'my input.txt', 'optInputFiles[0]' => 'extra one.txt', 'optInputFiles[1]' => 'two.txt']];
$experimentSteps = [
    $login('user1'),
    ['GET', 'setUserTimezone', ['timezone' => '5']],
    ['GET', 'experiment/create'],
    ['POST', 'experiment/create', $experiment + ['continue' => 'Continue']],
    ['GET', 'experiment/getQueueView', ['crId' => 'cr-1'], $ajax],
    ['GET', 'experiment/getQueueView', ['crId' => 'cr-2'], $ajax],
    ['POST', 'experiment/create', $experiment + $queue + $inputs + $notify + $share + ['save' => 'Save'], $uploads],
    ['GET', 'experiment/summary', ['expId' => $createdId('experiment', 4)]],
    ['GET', 'experiment/edit', ['expId' => $createdId('experiment', 4)]],
    ['POST', 'experiment/edit', ['expId' => $createdId('experiment', 4), 'Count' => ''] + $experiment + $queue + $inputs + $share + ['save' => 'Save'], ['files' => ['Input_File' => 'second.txt']]],
    ['POST', 'experiment/edit', ['expId' => $createdId('experiment', 4)] + $experiment + $queue + $inputs + $share + ['launch' => 'Launch'], ['files' => ['Input_File' => 'third.txt']]],
    ['GET', 'experiment/summary', ['expId' => $createdId('experiment', 4)]],
    ['POST', 'experiment/summary', ['expId' => $createdId('experiment', 4), 'cancel' => 'Cancel']],
    ['GET', 'experiment/summary', ['expId' => $createdId('experiment', 4), 'isAutoRefresh' => 'true']],
    ['POST', 'experiment/create', ['experiment-name' => 'Launched run'] + $experiment + $queue + $inputs + $share + ['launch' => 'Launch'], ['files' => ['Input_File' => 'launch.txt']]],
    ['POST', 'experiment/create', ['node-count' => '999'] + $experiment + $queue + $inputs + $share + ['save' => 'Save'], $uploads],
    ['GET', 'experiment/create'],
    ['POST', 'experiment/create', ['experiment-name' => 'reject'] + $experiment + $queue + $inputs + $share + ['save' => 'Save'], $uploads],
    ['GET', 'experiment/browse'],
    ['GET', 'experiment/summary', ['expId' => $experimentId(1)]],
    ['GET', 'experiment/summary', ['expId' => $experimentId(1)], $ajax],
    ['GET', 'experiment/summary', ['expId' => $experimentId(2)]],
    ['GET', 'experiment/summary', ['expId' => $experimentId(3)]],
    ['GET', 'experiment/summary', ['expId' => $experimentId(4)]],
    ['GET', 'experiment/summary', ['expId' => $experimentId(5)]],
    ['GET', 'experiment/summary', ['expId' => 'missing']],
    ['POST', 'experiment/summary', ['expId' => $experimentId(2), 'launch' => 'Launch']],
    ['POST', 'experiment/summary', ['expId' => $experimentId(3), 'launch' => 'Launch']],
    ['POST', 'experiment/summary', ['expId' => $experimentId(1), 'update-sharing' => 'Update'] + $share],
    ['POST', 'experiment/clone', ['expId' => $experimentId(1), 'projectId' => $projectId(2)]],
    ['POST', 'experiment/clone', ['expId' => 'missing', 'projectId' => $projectId(2)]],
    ['GET', 'experiment/summary', ['expId' => $experimentId(1)]],
    ['GET', 'experiment/shared-users', ['resourceId' => $experimentId(1)]],
    ['GET', 'experiment/unshared-users', ['resourceId' => $experimentId(1)]],
    ['POST', 'experiment/update-sharing?expId=' . $experimentId(1), ['user2' => ['read' => true, 'write' => true]], ['json' => true]],
    ['POST', 'experiment/browse', ['status-type' => 'COMPLETED', 'search' => 'Search']],
    ['POST', 'experiment/browse', ['status-type' => 'ALL', 'search-key' => 'experiment-name', 'search-value' => 'run', 'search' => 'Search']],
    ['POST', 'experiment/browse', ['status-type' => 'ALL', 'search-key' => 'experiment-description', 'search-value' => 'x', 'search' => 'Search']],
    ['POST', 'experiment/browse', ['status-type' => 'ALL', 'search-key' => 'application', 'search-value' => 'x', 'search' => 'Search']],
    ['POST', 'experiment/browse', ['status-type' => 'ALL', 'search-key' => 'creation-time', 'search-value' => '', 'from-date' => '01/01/2017 1:00 AM', 'to-date' => '01/01/2018 1:00 AM', 'search' => 'Search']],
    ['POST', 'experiment/browse', ['pageNo' => '1', 'next' => 'Next']],
];
$scenarios['experiments'] = ['steps' => $experimentSteps];
$scenarios['experiments with sharing'] = ['config' => $sharing, 'steps' => $experimentSteps];
$scenarios['experiments shared by someone else'] = ['config' => $sharing, 'steps' => [
    $login('user2'),
    ['GET', 'experiment/summary', ['expId' => $experimentId(1)]],
    ['GET', 'experiment/edit', ['expId' => $experimentId(2)]],
    ['GET', 'project/summary', ['projId' => $projectId(1)]],
    ['GET', 'project/edit', ['projId' => $projectId(1)]],
    ['POST', 'experiment/create', $experiment + ['continue' => 'Continue']],
]];

$scenarios['unusual input'] = ['config' => $sharing, 'steps' => [
    ['GET', 'api-login'],
    ['POST', 'logout'],
    ['POST', 'create', ['username' => 'newuser2', 'email' => 'new@localhost', 'confirm_email' => 'new@localhost'] + $account],
    ['GET', 'create'],
    $login('user1'),
    ['POST', 'account/user-profile-update-email', ['newEmail' => 'a&b@example.org']],
    ['GET', 'account/user-profile'],
    ['POST', 'project/create', ['project-name' => 'R&amp;D & "more"', 'project-description' => '&lt;b&gt;', 'save' => 'Save', 'share-settings' => '{}']],
    ['GET', 'project/browse'],
    ['POST', 'project/create', ['project-name' => 'No sharing', 'project-description' => '', 'save' => 'Save', 'share-settings' => '']],
    ['POST', 'project/edit', ['projectId' => $projectId(1), 'project-name' => 'x', 'project-description' => '', 'projectOwner' => 'user1', 'save' => 'Save', 'share-settings' => '']],
    ['POST', 'experiment/update-sharing?expId=' . $experimentId(1), [], ['json' => true]],
    ['POST', 'experiment/create', ['share-settings' => '[]', 'save' => 'Save'] + $experiment + $queue + $inputs, $uploads],
    ['POST', 'experiment/create', ['share-settings' => '{}', 'emailAddresses' => 'a@example.org', 'enableEmailNotification' => '1', 'save' => 'Save'] + $experiment + $queue + $inputs, $uploads],
    fn () => symlink('/nowhere', '/var/www/experimentData/user1/projectp1/run/dangling'),
    ['GET', 'files/get', ['path' => 'user1/projectp1/run']],
]];
foreach (['-5', '5.5', ''] as $timezone) {
    $scenarios["time zone '$timezone'"] = ['config' => ['portal' => ['super-admin-portal' => true]], 'steps' => [
        $login('admin1'),
        ['GET', 'setUserTimezone', ['timezone' => $timezone]],
        ['GET', 'admin/dashboard/gateway'],
        ['GET', 'account/user-compute-resources'],
        ['POST', 'experiment/browse', ['status-type' => 'ALL', 'search-key' => 'creation-time', 'search-value' => '', 'from-date' => '01/01/2017 1:00 AM', 'to-date' => '01/01/2018 1:00 AM', 'search' => 'Search']],
    ]];
}

$scenarios['storage'] = ['steps' => [
    ['GET', 'download', ['path' => 'user1/projectp1/run/in put.txt']],
    ['GET', 'files/get', ['path' => 'user1']],
    $login('user1'),
    ['GET', 'files/browse'],
    ['GET', 'files/browse', ['path' => 'user1/projectp1/run']],
    ['GET', 'files/browse', ['path' => '/user1/projectp1']],
    ['GET', 'files/get', ['path' => 'user1/projectp1/run']],
    ['GET', 'files/get', ['path' => 'user1/projectp1/run/in put.txt']],
    ['GET', 'files/get', ['path' => 'user1/none']],
    ['GET', 'download', ['path' => 'user1/projectp1/run/in put.txt']],
    ['GET', 'download', ['path' => '/user1/projectp1/run/ARCHIVE/result.bin']],
    ['GET', 'download', ['path' => 'user1/../../etc/passwd']],
    ['GET', 'download', ['path' => 'user1/none.txt']],
    ['GET', 'download', ['id' => 'airavata-dp://input']],
    ['GET', 'download/', ['id' => 'airavata-dp://input']],
    ['GET', 'download', ['id' => 'airavata-dp://missing']],
]];

$module = ['appModuleName' => 'Amber', 'appModuleVersion' => '', 'appModuleDescription' => 'MD & more'];
$interface = ['applicationName' => 'Amber', 'applicationDescription' => 'MD', 'applicationModules' => ['mod-echo'], 'archiveWorkingDirectory' => '1', 'hasOptionalFileInputs' => '0',
    'inputName' => ['A', 'B'], 'inputValue' => ['', '1'], 'inputType' => ['0', '3'], 'applicationArgumentInput' => ['-a', ''], 'standardInput' => ['0', '1'], 'userFriendlyDescription' => ['', 'b'], 'inputOrder' => ['2', ''],
    'dataStaged' => ['0', '1'], 'isRequiredInput' => ['1', '0'], 'requiredToAddedToCommandLineInput' => ['1', '0'], 'isReadOnly' => ['0', '1'], 'metaData' => ['', ''],
    'outputName' => ['O'], 'outputValue' => ['o.txt'], 'outputType' => ['5'], 'applicationArgumentOutput' => [''], 'dataMovement' => ['1'], 'isRequiredOutput' => ['1'], 'requiredToAddedToCommandLineOutput' => ['0'], 'searchQuery' => ['']];
$deployment = ['appModuleId' => 'mod-echo', 'computeHostId' => 'cr-2', 'executablePath' => '/bin/x', 'parallelism' => 'MPI', 'appDeploymentDescription' => '', 'moduleLoadCmds' => ['module load a', '', 'module load b'],
    'libraryPrependPathName' => ['P', ''], 'libraryPrependPathValue' => ['/p', ''], 'libraryAppendPathName' => ['Q'], 'libraryAppendPathValue' => ['/q'], 'environmentName' => ['E', 'F'], 'environmentValue' => ['1', '2'],
    'preJobCommand' => ['a'], 'postJobCommand' => ['b', 'c'], 'defaultQueueName' => 'long', 'defaultNodeCount' => '2', 'defaultCPUCount' => '', 'defaultWalltime' => '10'];
$applicationCatalog = [
    $login('admin1'),
    ['GET', 'app/module'],
    ['POST', 'app/module-create', $module],
    ['POST', 'app/module-edit', ['appModuleId' => 'mod-gauss', 'appModuleName' => 'Gaussian 16'] + $module],
    ['GET', 'app/module'],
    ['POST', 'app/module-delete', ['appModuleId' => 'mod-echo']],
    ['GET', 'app/module'],
    ['POST', 'app/module-delete', ['appModuleId' => $createdId('module')]],
    ['GET', 'app/interface'],
    ['POST', 'app/interface-create', $interface],
    ['GET', 'app/interface'],
    ['POST', 'app/interface-edit', ['app-interface-id' => 'app-gauss'] + $interface],
    ['POST', 'app/interface-edit', $interface],
    ['POST', 'app/interface-clone', ['applicationInterfaceId' => 'app-echo', 'applicationName' => 'Echo copy']],
    ['GET', 'app/interface'],
    ['POST', 'app/interface-delete', ['appInterfaceId' => 'app-gauss']],
    ['GET', 'app/deployment'],
    ['POST', 'app/deployment-create', $deployment],
    ['GET', 'app/deployment'],
    ['POST', 'app/deployment-edit', ['app-deployment-id' => 'dep-echo', 'parallelism' => 'CCM'] + $deployment],
    ['POST', 'app/deployment-edit', $deployment],
    ['POST', 'app/deployment-delete', ['appDeploymentId' => 'dep-gauss']],
    ['GET', 'app/deployment'],
];
$scenarios['application catalog'] = ['steps' => $applicationCatalog];
$scenarios['application catalog as read-only admin'] = ['steps' => array_replace($applicationCatalog, [$login('reader1')])];

$submission = ['cr-edit' => 'jsp', 'crId' => 'cr-1', 'resourceJobManagerType' => '2', 'pushMonitoringEndpoint' => '', 'jobManagerBinPath' => '/bin', 'jobManagerCommands' => ['0' => 'sbatch', '1' => '', '7' => '', '8' => 'squeue'], 'parallelismPrefix' => ['1' => 'mpirun'],
    'securityProtocol' => '1', 'alternativeSSHHostName' => 'alt', 'sshPort' => '22', 'monitorMode' => '1', 'unicoreEndPointURL' => 'https://u', 'nodeId' => 'n', 'executableType' => 'e', 'providerName' => '1', 'userAccountName' => 'u'];
$movement = ['cr-edit' => 'dmp', 'crId' => 'cr-1', 'securityProtocol' => '1', 'alternativeSSHHostName' => 'alt', 'sshPort' => '', 'gridFTPEndPoints' => ['g1', 'g2'], 'unicoreEndPointURL' => 'https://u'];
$computeResourceSteps = [
    $login('admin1'),
    ['GET', 'cr/browse'],
    ['GET', 'cr/create'],
    ['POST', 'cr/create', ['hostname' => ' new.example.org ', 'hostaliases' => ['a', '', 'a'], 'ips' => ['192.0.2.9'], 'description' => 'New']],
    ['GET', 'cr/edit', ['crId' => $createdId('compute')]],
    ['GET', 'cr/edit', ['crId' => 'cr-1']],
    ['GET', 'cr/view', ['crId' => 'cr-1']],
    ['POST', 'cr/edit', ['cr-edit' => 'resDesc', 'crId' => 'cr-1', 'hostname' => 'renamed.example.org', 'hostaliases' => ['b'], 'ips' => [''], 'description' => '', 'maxMemoryPerNode' => '']],
    ['POST', 'cr/edit', ['cr-edit' => 'queue', 'crId' => 'cr-1', 'qname' => 'gpu', 'qdesc' => '', 'qmaxruntime' => '10', 'qmaxnodes' => '', 'qmaxprocessors' => '64', 'qmaxjobsinqueue' => '', 'qmaxmemoryinqueue' => '', 'cpuPerNode' => '8',
        'defaultNodeCount' => '1', 'defaultCPUCount' => '1', 'defaultWalltime' => '5', 'queueSpecificMacros' => '', 'isDefaultQueue' => 'on']],
    ['POST', 'cr/edit', ['cr-edit' => 'delete-queue', 'crId' => 'cr-1', 'queueName' => 'long']],
    ['POST', 'cr/edit', ['cr-edit' => 'fileSystems', 'crId' => 'cr-1', 'fileSystems' => ['0' => '/h', '1' => '', '3' => '/s']]],
    ['POST', 'cr/edit', ['cr-edit' => 'jsi-priority', 'crId' => 'cr-1', 'jsi-id' => ['jsi-1'], 'jsi-priority' => ['3']], $ajax],
    ['POST', 'cr/edit', ['cr-edit' => 'dmi-priority', 'crId' => 'cr-1', 'dmi-id' => ['dmi-1'], 'dmi-priority' => ['2']], $ajax],
    ['POST', 'cr/edit', ['cr-edit' => 'enableReporting', 'crId' => 'cr-1', 'gatewayUsageReporting' => '1', 'gatewayUsageModuleLoadCommand' => 'm', 'gatewayUsageExecutable' => 'x']],
    ['POST', 'cr/edit', ['cr-edit' => 'enableReporting', 'crId' => 'cr-1']],
    ['GET', 'cr/edit', ['crId' => 'cr-1']],
];
foreach (range(0, 5) as $protocol) {
    $computeResourceSteps[] = ['POST', 'cr/edit', ['jobSubmissionProtocol' => "$protocol"] + $submission];
    $computeResourceSteps[] = ['POST', 'cr/edit', ['jobSubmissionProtocol' => "$protocol", 'cr-edit' => 'edit-jsp', 'jsiId' => 'jsi-1'] + $submission];
}
foreach (range(0, 5) as $protocol) {
    $computeResourceSteps[] = ['POST', 'cr/edit', ['dataMovementProtocol' => "$protocol"] + $movement];
    $computeResourceSteps[] = ['POST', 'cr/edit', ['dataMovementProtocol' => "$protocol", 'cr-edit' => 'edit-dmi', 'dmiId' => 'dmi-1'] + $movement];
}
$scenarios['compute resources'] = ['steps' => array_merge($computeResourceSteps, [
    ['POST', 'cr/delete-jsi', ['crId' => 'cr-1', 'jsiId' => 'jsi-1']],
    ['POST', 'cr/delete-dmi', ['crId' => 'cr-1', 'dmiId' => 'dmi-1']],
    ['POST', 'admin/disable-cr', ['resourceId' => 'cr-1'], $ajax],
    ['GET', 'admin/dashboard/resources'],
    ['POST', 'admin/enable-cr', ['resourceId' => 'cr-1'], $ajax],
    ['POST', 'cr/delete-cr', ['del-crId' => $createdId('compute')]],
    ['GET', 'cr/browse'],
])];

$storageResourceSteps = [
    $login('admin1'),
    ['GET', 'sr/browse'],
    ['GET', 'sr/create'],
    ['POST', 'sr/create', ['hostname' => ' disk.example.org ', 'description' => ' New ']],
    ['GET', 'sr/edit', ['srId' => $createdId('storage')]],
    ['GET', 'sr/edit', ['srId' => 'sr-1']],
    ['POST', 'sr/edit', ['sr-edit' => 'resDesc', 'srId' => 'sr-1', 'hostname' => 'renamed.example.org', 'description' => 'x']],
    ['POST', 'sr/edit', ['sr-edit' => 'dmi-priority', 'srId' => 'sr-1', 'dmi-id' => ['sdmi-1'], 'dmi-priority' => ['2']], $ajax],
];
foreach (range(0, 4) as $protocol) {
    $storageResourceSteps[] = ['POST', 'sr/edit', ['dataMovementProtocol' => "$protocol", 'sr-edit' => 'dmp', 'srId' => 'sr-1'] + $movement];
    $storageResourceSteps[] = ['POST', 'sr/edit', ['dataMovementProtocol' => "$protocol", 'sr-edit' => 'edit-dmi', 'srId' => 'sr-1', 'dmiId' => 'sdmi-1'] + $movement];
}
$scenarios['storage resources'] = ['steps' => array_merge($storageResourceSteps, [
    ['POST', 'sr/delete-dmi', ['srId' => 'sr-1', 'dmiId' => 'sdmi-1']],
    ['POST', 'admin/disable-sr', ['resourceId' => 'sr-1'], $ajax],
    ['GET', 'sr/browse'],
    ['POST', 'admin/enable-sr', ['resourceId' => 'sr-1'], $ajax],
    ['POST', 'sr/delete-sr', ['del-srId' => 'sr-2']],
    ['GET', 'sr/browse'],
])];

$computePreference = ['gatewayId' => 'test', 'computeResourceId' => 'cr-2', 'overridebyAiravata' => '1', 'loginUserName' => 'gw', 'preferredJobSubmissionProtocol' => '1', 'preferredDataMovementProtocol' => '1', 'preferredBatchQueue' => 'long',
    'scratchLocation' => '/s', 'allocationProjectNumber' => '', 'usageReportingGatewayId' => '', 'qualityOfService' => '', 'reservation' => '', 'reservationStartTime' => '', 'reservationEndTime' => '', 'resourceSpecificCredentialStoreToken' => 'ssh-1'];
$storagePreference = ['gatewayId' => 'test', 'storageResourceId' => 'sr-2', 'loginUserName' => 'gw', 'fileSystemRootLocation' => '/d', 'resourceSpecificCredentialStoreToken' => ''];
$scenarios['gateway profile'] = ['steps' => [
    $login('admin1'),
    ['GET', 'gp/create'],
    ['GET', 'gp/browse'],
    ['POST', 'gp/create', ['gatewayName' => 'g', 'gatewayDescription' => 'd']],
    ['POST', 'gp/edit', ['edit-gpId' => 'test', 'gatewayName' => 'g', 'gatewayDescription' => 'd']],
    ['POST', 'gp/add-crp', $computePreference],
    ['POST', 'gp/update-crp', ['reservationStartTime' => '01/02/2020 3:04 AM', 'reservationEndTime' => '01/03/2020 3:04 AM'] + $computePreference, $ajax],
    ['POST', 'gp/add-srp', $storagePreference],
    ['POST', 'gp/update-srp', $storagePreference, $ajax],
    ['POST', 'gp/update-idp', ['gatewayId' => 'test', 'identityServerTenant' => '', 'identityServerPwdCredToken' => 'DO-NOT-SET']],
    ['POST', 'gp/update-idp', ['gatewayId' => 'test', 'identityServerTenant' => 't', 'identityServerPwdCredToken' => 'pwd-1'], $ajax],
    ['POST', 'gp/remove-cr', ['gpId' => 'test', 'rem-crId' => 'cr-2']],
    ['POST', 'gp/remove-sr', ['gpId' => 'test', 'rem-srId' => 'sr-1']],
    ['POST', 'gp/delete-gp', ['del-gpId' => 'test']],
    ['GET', 'admin/dashboard/gateway'],
    ['POST', 'gp/credential-store-token-change', ['gateway_id' => 'test', 'cst' => 'ssh-2']],
]];

$notice = ['title' => 'Maintenance <soon>', 'notificationMessage' => "We're down", 'publishedTime' => '01/02/2020 3:04 AM', 'expirationTime' => '01/02/2035 3:04 AM', 'priority' => '1'];
$timeRange = ['from-date' => '01/01/2017 1:00 AM', 'to-date' => '01/01/2018 1:00 AM', 'username' => '', 'appname' => 'app-echo', 'hostname' => ''];
$scenarios['admin dashboard'] = ['steps' => [
    $login('admin1'),
    ['GET', 'admin/dashboard'],
    ['GET', 'admin/dashboard/users'],
    ['GET', 'admin/dashboard/users', ['role' => 'gateway-user']],
    ['GET', 'manage/users', ['role' => 'nobody<x>']],
    ['POST', 'admin/dashboard/users', ['search_val' => 'user']],
    ['POST', 'admin/dashboard/users', ['search_val' => 'zzz']],
    ['GET', 'admin/getusercountinrole', ['role' => 'gateway-user']],
    ['POST', 'admin/check-roles', ['username' => 'pending1']],
    ['POST', 'admin/add-roles-to-user', ['username' => 'pending1', 'roles' => ['gateway-user', 'user-pending']]],
    ['POST', 'admin/add-roles-to-user', ['username' => 'pending1', 'roles' => ['admin']]],
    ['POST', 'admin/add-roles-to-user', ['username' => 'user2', 'roles' => ['offline_access']]],
    ['POST', 'admin/remove-role-from-user', ['username' => 'user1', 'roleName' => 'gateway-user']],
    ['POST', 'admin/check-roles', ['username' => 'user1']],
    ['POST', 'admin/addgatewayadmin', ['username' => 'nobody']],
    ['POST', 'admin/addgatewayadmin', ['username' => 'user1']],
    ['GET', 'admin/dashboard/credential-store'],
    ['POST', 'admin/create-ssh-token', ['description' => 'New key']],
    ['POST', 'admin/create-pwd-token', ['username' => 'u', 'password' => 'p', 'description' => 'd']],
    ['GET', 'admin/dashboard/credential-store'],
    ['POST', 'admin/remove-ssh-token', ['token' => 'ssh-2']],
    ['POST', 'admin/remove-pwd-token', ['token' => 'pwd-1']],
    ['GET', 'admin/dashboard/notices'],
    ['POST', 'add-notice', $notice, $ajax],
    ['POST', 'update-notice', ['notificationId' => 'notice-1'] + $notice, $ajax],
    ['POST', 'delete-notice', ['notificationId' => 'notice-2'], $ajax],
    ['GET', 'admin/dashboard/notices'],
    ['GET', 'admin/dashboard/experiments'],
    ['GET', 'admin/dashboard/experimentStatistics', ['fromTime' => '01/01/2017 1:00 AM', 'toTime' => '01/01/2018 1:00 AM', 'username' => '', 'appname' => '', 'hostname' => ''], $ajax],
    ['GET', 'admin/dashboard/experimentsOfTimeRange', ['status-type' => 'ALL'] + $timeRange, $ajax],
    ['GET', 'admin/dashboard/experimentsOfTimeRange', ['status-type' => 'FAILED'] + $timeRange, $ajax],
    ['GET', 'admin/dashboard/experiment/summary', ['expId' => $experimentId(1)]],
    ['GET', 'experiment/summary', ['expId' => $experimentId(1), 'dashboard' => 'true'], $ajax],
    ['GET', 'experiment/summary', ['expId' => $experimentId(1), 'dashboard' => 'true']],
    ['GET', 'experiment/summary', ['expId' => $experimentId(5), 'dashboard' => 'true'], $ajax],
    ['GET', 'experiment/summary', ['expId' => 'missing', 'dashboard' => 'true'], $ajax],
    ['POST', 'experiment/clone', ['expId' => $experimentId(1), 'projectId' => $projectId(4)]],
]];

$gatewayRequest = ['gateway-name' => 'My New Gateway!', 'email-address' => 'gw@example.org', 'public-project-description' => 'Public'];
$gatewayAdmin = ['gateway-url' => 'https://gw.example.org', 'admin-firstname' => 'Ada', 'admin-lastname' => 'L', 'admin-email' => 'ada@example.org', 'admin-username' => 'ada', 'admin-password' => TEST_PASSWORD, 'admin-password-confirm' => TEST_PASSWORD, 'project-details' => 'Details'];
$gatewayForm = ['gateway_id' => 'requested', 'internal_gateway_id' => 'internal-2', 'gatewayName' => 'Requested', 'gatewayURL' => 'https://r', 'declinedReason' => 'n/a', 'emailAddress' => 'r@example.org', 'gatewayAdminFirstName' => 'A',
    'gatewayAdminLastName' => 'B', 'gatewayAdminEmail' => 'ab@example.org', 'identityServerUserName' => 'ab', 'gatewayAdminPassword' => TEST_PASSWORD, 'gatewayAdminPasswordConfirm' => TEST_PASSWORD, 'reviewProposalDescription' => 'p',
    'gatewayPublicAbstract' => 'q', 'oauthClientId' => 'x', 'oauthClientSecret' => 'y'];
$scenarios['super admin'] = ['config' => ['portal' => ['super-admin-portal' => true]], 'steps' => [
    $login('admin1'),
    ['GET', 'admin/dashboard'],
    ['GET', 'admin/dashboard/gateway'],
    ['GET', 'gp/browse'],
    ['GET', 'admin/add-gateway'],
    ['POST', 'admin/add-new-gateway', $gatewayRequest + $gatewayAdmin, ['referer' => 'admin/add-gateway']],
    ['GET', 'admin/add-gateway'],
    ['POST', 'admin/add-new-gateway', ['gateway-name' => 'Test'] + $gatewayRequest + $gatewayAdmin, ['referer' => 'admin/add-gateway']],
    ['GET', 'admin/add-gateway'],
    ['POST', 'admin/add-new-gateway', ['admin-password' => 'weak', 'admin-email' => 'bad'] + $gatewayRequest + $gatewayAdmin, ['referer' => 'admin/add-gateway']],
    ['GET', 'admin/add-gateway'],
    ['POST', 'admin/update-gateway-request', ['approveRequest' => 'approveRequest'] + $gatewayForm, $ajax],
    ['POST', 'admin/update-gateway-request', ['createTenant' => 'createTenant'] + $gatewayForm, $ajax],
    ['POST', 'admin/update-gateway-request', ['denyRequest' => 'denyRequest'] + $gatewayForm, $ajax],
    ['POST', 'admin/update-gateway-request', ['updateGateway' => 'updateGateway', 'gatewayAdminPassword' => '', 'gatewayAdminPasswordConfirm' => ''] + $gatewayForm, $ajax],
    ['POST', 'admin/update-gateway-request', ['updateGateway' => 'updateGateway', 'gatewayAdminPassword' => 'weak'] + $gatewayForm, $ajax],
    ['POST', 'admin/update-gateway-request', ['updateGateway' => 'updateGateway', 'gatewayAdminPassword' => 'weak'] + $gatewayForm, ['referer' => 'admin/dashboard/gateway']],
    ['POST', 'admin/update-gateway-request', ['deployGateway' => 'deployGateway'] + $gatewayForm, $ajax],
    ['POST', 'admin/update-gateway-request', ['deactivateGateway' => 'deactivateGateway'] + $gatewayForm, $ajax],
    ['GET', 'admin/dashboard/gateway'],
    ['GET', 'experiment/summary', ['expId' => $experimentId(5)]],
]];
$scenarios['gateway provider'] = ['config' => $providerPortal, 'steps' => [
    $login('provider1'),
    ['GET', 'admin/dashboard'],
    ['GET', 'admin/dashboard', ['gatewayId' => 'created']],
    ['GET', 'admin/dashboard/gateway'],
    ['POST', 'provider/request-gateway', $gatewayRequest],
    ['GET', 'admin/dashboard'],
    ['POST', 'provider/request-gateway', $gatewayRequest],
    ['GET', 'admin/dashboard'],
    ['POST', 'provider/request-gateway', ['email-address' => 'bad'] + $gatewayRequest],
    ['GET', 'admin/dashboard'],
    ['POST', 'provider/add-gateway', ['gateway-name' => 'Another'] + $gatewayRequest + $gatewayAdmin],
    ['POST', 'provider/add-gateway', ['gateway-name' => 'Another', 'admin-password' => 'weak'] + $gatewayRequest + $gatewayAdmin],
    ['GET', 'admin/dashboard'],
    ['GET', 'account/update-gateway', ['gateway-id' => 'internal-1', 'updateRequest' => 'updateRequest']],
    ['POST', 'provider/update-details', ['internal-gateway-id' => 'internal-1', 'gateway-id' => 'test', 'gateway-url' => 'https://new', 'project-details' => 'pd'] + $gatewayRequest],
    ['POST', 'provider/update-details', ['email-address' => 'bad', 'internal-gateway-id' => 'internal-1'] + $gatewayRequest, ['referer' => 'admin/dashboard']],
    ['GET', 'admin/dashboard'],
    ['POST', 'admin/update-gateway-request', ['cancelRequest' => 'cancelRequest', 'gateway_id' => 'created', 'internal_gateway_id' => 'internal-3'], ['referer' => 'admin/dashboard']],
    ['GET', 'admin/dashboard'],
]];
$scenarios['administrator who is also a gateway provider'] = ['config' => $providerPortal, 'steps' => [
    $login('admin1'),
    ['POST', 'admin/add-roles-to-user', ['username' => 'reader1', 'roles' => ['admin-read-only', 'gateway-provider']]],
    ['GET', 'logout'],
    $login('reader1'),
    ['GET', 'admin/dashboard'],
    ['GET', 'account/settings'],
    ['GET', 'logout'],
    $login('admin1'),
    ['POST', 'admin/add-roles-to-user', ['username' => 'admin1', 'roles' => ['admin', 'gateway-provider']]],
    ['GET', 'logout'],
    $login('admin1'),
    ['GET', 'admin/dashboard'],
    ['POST', 'provider/request-gateway', $gatewayRequest],
    ['GET', 'admin/dashboard'],
    ['GET', 'admin/dashboard/gateway'],
]];
$scenarios['read-only administrator'] = ['config' => $providerPortal + $sharing, 'steps' => [
    $login('reader1'),
    ['GET', 'cr/edit', ['crId' => 'cr-1']],
    ['GET', 'cr/view', ['crId' => 'cr-1']],
    ['GET', 'account/user-storage-resources'],
]];

return $scenarios;
