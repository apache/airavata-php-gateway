<?php

use Airavata\Model\Workspace\GatewayApprovalStatus;

class GatewayRequestUpdateController extends BaseController
{

    public function __construct()
    {
        $this->middleware('verifyeditadmin:gateway-provider');
    }

    public function updateGateway(){

        $gateway = AdminUtilities::update_form( Input::get("gateway-id"), Input::all() );
        if (!$gateway || !AdminUtilities::user_can_change_gateway($gateway)) {
            return Redirect::to("home")->with("admin-alert", true);
        }

        $gatewayData = array ("airavataInternalGatewayId" => $gateway->airavataInternalGatewayId,
                              "gatewayId" => $gateway->gatewayId,
                              "gatewayName" => $gateway->gatewayName,
                              "emailAddress" => $gateway->emailAddress,
                              "publicProjectDescription" => $gateway->gatewayPublicAbstract,
                              "gatewayURL" => $gateway->gatewayURL,
                              "adminFirstName" => $gateway->gatewayAdminFirstName,
                              "adminLastName" => $gateway->gatewayAdminLastName,
                              "adminUsername" => $gateway->identityServerUserName,
                              "adminEmail" => $gateway->gatewayAdminEmail,
                              "projectDetails" => $gateway->reviewProposalDescription);

        return View::make("account/update")->with(array('gatewayData'=>$gatewayData));

    }

    public function updateDetails(){

        $inputs = Input::all();
        $rules = array(
            "email" => "required|email:filter",
        );

        $messages = array();

        $checkValidation = array();
        $checkValidation["email"] = $inputs["email-address"];

        $validator = Validator::make( $checkValidation, $rules, $messages);
        if ($validator->fails()) {
            Session::put("validationMessages", $validator->messages() );
            return Redirect::back()->withErrors($validator);
        }
        else {
            $gateway = AdminUtilities::get_gateway(Input::get("internal-gateway-id"));
            // An update keeps the gateway approved, so a provider may not send one before an administrator approves it
            $isApproved = $gateway->gatewayApprovalStatus == GatewayApprovalStatus::APPROVED;
            if (!AdminUtilities::user_can_change_gateway($gateway) || !(Session::has("admin") || $isApproved)) {
                return Redirect::to("home")->with("admin-alert", true);
            }
            $returnVal = AdminUtilities::user_update_gateway(Input::get("internal-gateway-id"), Input::all());

            if ($returnVal == 1) {
                $email = Config::get('pga_config.portal')['admin-emails'];
                EmailUtilities::gatewayUpdateMailToProvider(Input::get("email-address"), Input::get("gateway-id"));
                EmailUtilities::gatewayUpdateMailToAdmin($email, Input::get("gateway-id"));
                Session::put("message", "Your Gateway has been updated");
            } else
                Session::put("errorMessages", "Error: Please try again or contact admin to report the issue.");
        }

        return Redirect::to("admin/dashboard");

    }

}