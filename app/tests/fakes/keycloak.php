<?php
/** Fake Keycloak: OpenID Connect endpoints and the admin REST calls the gateway makes. */

require __DIR__ . '/accounts.php';

const ALL_ROLES = ['admin', 'admin-read-only', 'gateway-user', 'user-pending', 'gateway-provider', 'offline_access'];

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$body = file_get_contents('php://input');
$accounts = accounts();

file_put_contents('/shared/keycloak.log', json_encode([
    'call' => "$method {$_SERVER['REQUEST_URI']}",
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'body' => $body,
]) . "\n", FILE_APPEND);

function respond($payload, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json');
    if ($payload !== null) {
        echo json_encode($payload);
    }
    exit;
}

function tokenResponse($username)
{
    return [
        'access_token' => "access-$username",
        'refresh_token' => $username === 'expired1' ? 'revoked' : "refresh-$username",
        // Below the gateway's 300 second margin, so every request refreshes.
        'expires_in' => in_array($username, ['expiring1', 'expired1']) ? 200 : 1800,
        'token_type' => 'bearer',
    ];
}

function representation($account)
{
    unset($account['password'], $account['roles']);
    return $account;
}

$realm = '/auth/realms/test';
$adminApi = '/auth/admin/realms/test';

if ($path === "$realm/.well-known/openid-configuration") {
    $endpoints = "http://fakes:8080$realm/protocol/openid-connect";
    respond([
        'authorization_endpoint' => "$endpoints/auth",
        'token_endpoint' => "$endpoints/token",
        'userinfo_endpoint' => "$endpoints/userinfo",
        'end_session_endpoint' => "$endpoints/logout",
    ]);
}

if ($path === "$realm/protocol/openid-connect/token") {
    switch ($_POST['grant_type'] ?? '') {
        case 'password':
            if ($_POST['username'] === 'keycloak-admin') {
                respond(['access_token' => 'admin-token']);
            }
            $account = $accounts[$_POST['username']] ?? null;
            if ($account && $account['enabled'] && !$account['requiredActions'] && $account['password'] === $_POST['password']) {
                respond(tokenResponse($account['username']));
            }
            break;
        case 'client_credentials':
            respond(['access_token' => 'admin-token']);
        case 'authorization_code':
            $username = substr($_POST['code'], strlen('code-'));
            if (isset($accounts[$username])) {
                respond(tokenResponse($username));
            }
            break;
        case 'refresh_token':
            $username = substr($_POST['refresh_token'], strlen('refresh-'));
            if (isset($accounts[$username])) {
                respond(tokenResponse($username));
            }
            break;
    }
    respond(['error' => 'invalid_grant'], 401);
}

if ($path === "$realm/protocol/openid-connect/userinfo") {
    $account = $accounts[substr($_SERVER['HTTP_AUTHORIZATION'], strlen('Bearer access-'))];
    respond([
        'sub' => $account['id'],
        'preferred_username' => $account['username'],
        'given_name' => $account['firstName'],
        'family_name' => $account['lastName'],
        'email' => $account['email'],
    ]);
}

if ($path === "$adminApi/roles") {
    respond(array_map(fn ($name) => ['id' => "role-$name", 'name' => $name], ALL_ROLES));
}

if ($path === "$adminApi/users") {
    $needle = $_GET['username'] ?? $_GET['search'] ?? '';
    $matches = array_filter($accounts, fn ($account) => $needle === ''
        || str_contains($account['username'], $needle) || str_contains($account['email'], $needle));
    respond(array_map('representation', array_values($matches)));
}

if (preg_match("#^$adminApi/users/id-([^/]+)/role-mappings/realm$#", $path, $match)) {
    $account = &$accounts[$match[1]];
    if ($method === 'GET') {
        respond(array_map(fn ($name) => ['id' => "role-$name", 'name' => $name], array_values($account['roles'])));
    }
    $names = array_column(json_decode($body, true), 'name');
    $account['roles'] = $method === 'POST'
        ? array_values(array_unique(array_merge($account['roles'], $names)))
        : array_values(array_diff($account['roles'], $names));
    saveAccounts($accounts);
    respond(null, 204);
}

respond(['error' => "unhandled $method $path"], 404);
