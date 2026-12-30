<?php
use Airavata\Model\User\Status;

class IamAdminServicesUtilities {

    public static function registerUser($username, $email, $first_name, $last_name, $password) {

        $service_account_authz_token = Keycloak::getServiceAccountAuthzToken();
        return IamAdminServices::registerUser($service_account_authz_token, $username, $email, $first_name, $last_name, $password);
    }

    public static function addInitialRoleToUser($username) {

        $service_account_authz_token = Keycloak::getServiceAccountAuthzToken();
        $initialRoleName = CommonUtilities::getInitialRoleName();
        IamAdminServices::addRoleToUser($service_account_authz_token, $username, $initialRoleName);
    }

    public static function enableUser($username) {

        $service_account_authz_token = Keycloak::getServiceAccountAuthzToken();
        return IamAdminServices::enableUser($service_account_authz_token, $username);
    }

    public static function isUserEnabled($username) {
        $service_account_authz_token = Keycloak::getServiceAccountAuthzToken();
        return IamAdminServices::isUserEnabled($service_account_authz_token, $username);
    }

    public static function resetUserPassword($username, $new_password) {

        $service_account_authz_token = Keycloak::getServiceAccountAuthzToken();
        return IamAdminServices::resetUserPassword($service_account_authz_token, $username, $new_password);
    }

    public static function getUsersWithRole($role_name) {

        $authz_token = Session::get('authz-token');
        $user_profiles = IamAdminServices::getUsersWithRole($authz_token, $role_name);
        $users = [];
        foreach ($user_profiles as $user_profile) {
            array_push($users, (object)["firstName"=>$user_profile->firstName,"lastName"=>$user_profile->lastName,"email"=>implode(",",$user_profile->emails),"userName"=>$user_profile->userId, "userEnabled"=>$user_profile->State == Status::ACTIVE]);
        }
        return $users;
    }
}
 ?>
