<?php

/** Renews the user's access token once it has expired; ends the session if Keycloak refuses. */
class RefreshOAuthToken
{
    public function handle($request, Closure $next)
    {
        if (Session::has('authz-token') && time() > Session::get('oauth-expiration-time')) {
            $response = Keycloak::getRefreshedOAuthToken(Session::get('oauth-refresh-code'));
            if (!isset($response->access_token)) {
                Session::flush();
                return Redirect::to('home');
            }
            $authzToken = Session::get('authz-token');
            $authzToken->accessToken = $response->access_token;
            $authzToken->claimsMap['gatewayID'] = Config::get('pga_config.airavata')['gateway-id'];
            $authzToken->claimsMap['userName'] = Session::get('username');
            Session::put('authz-token', $authzToken);
            Session::put('oauth-refresh-code', $response->refresh_token);
            Session::put('oauth-expiration-time', time() + $response->expires_in - 300); // 5 minutes safe margin
        }
        return $next($request);
    }
}
