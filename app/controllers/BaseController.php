<?php

use Illuminate\Routing\Controller;

class BaseController extends Controller {

	/** Puts the theme and portal title from pga_config in the session before every action. */
	public function callAction($method, $parameters)
	{
		Session::put( "theme", Config::get('pga_config.portal')['theme']);
		Session::put( "portal-title", Config::get('pga_config.portal')['portal-title']);

		return parent::callAction($method, $parameters);
	}

}
