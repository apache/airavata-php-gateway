<?php
/**
 * Test accounts shared by the fake Keycloak and the fake Airavata.
 * State lives in /shared/accounts.json; deleting that file restores the seed.
 */

const ACCOUNTS_FILE = '/shared/accounts.json';
const TEST_PASSWORD = 'Secret1!';

function accounts()
{
    if (file_exists(ACCOUNTS_FILE)) {
        return json_decode(file_get_contents(ACCOUNTS_FILE), true);
    }
    $accounts = [];
    $rolesByUsername = [
        'admin1' => ['admin'],
        'reader1' => ['admin-read-only'],
        'user1' => ['gateway-user'],
        'user2' => ['gateway-user'],
        'provider1' => ['gateway-provider'],
        'pending1' => ['user-pending'],
        'firstlogin1' => [],
        'expiring1' => ['gateway-user'],
        'expired1' => ['gateway-user'],
    ];
    foreach ($rolesByUsername as $username => $roles) {
        $accounts[$username] = newAccount($username, ucfirst($username), "O'Test", "$username@example.org", true, $roles);
    }
    $accounts['stale1'] = newAccount('stale1', 'Stale', 'Test', 'stale1@example.org', true, ['gateway-user'], ['UPDATE_PASSWORD']);
    return $accounts;
}

function newAccount($username, $firstName, $lastName, $email, $enabled, $roles, $requiredActions = [])
{
    return compact('username', 'firstName', 'lastName', 'email', 'enabled', 'roles', 'requiredActions')
        + ['id' => "id-$username", 'password' => TEST_PASSWORD];
}

function saveAccounts($accounts)
{
    file_put_contents(ACCOUNTS_FILE, json_encode($accounts), LOCK_EX);
}
