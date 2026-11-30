<?php
/* Copyright (C) 2016       Spiros Ioannou
 * Copyright (C) 2017       Marios Kaintatzis
 * Copyright (C) 2023       Nick Fragoulis
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *  \file       htdocs/societe/checkvat/checkVatGr.php
 *  \ingroup    societe
 *  \brief      Request VAT details from the Greek Ministry of Finance GSIS SOAP web service
 */

require "../../main.inc.php";

$username = getDolGlobalString('AADE_WEBSERVICE_USER'); // Get username from request
$password = getDolGlobalString('AADE_WEBSERVICE_KEY'); // Get password from request
$myafm = preg_replace('/\D/', '', getDolGlobalString('MAIN_INFO_TVAINTRA')); // Get Vat from request after removing non-digit characters
$afm = GETPOST('afm'); // Get client Vat from request

// Make call to check VAT for Greek client
$result = checkVATGR($username, $password, $myafm, $afm);

top_httphead('application/json');
echo json_encode($result); // Encode the result as JSON and output

/**
* Request VAT details
* @param 	string 	$username 			Company AADE username
* @param 	string 	$password 			Company AADE password
* @param 	string 	$AFMcalledby 		Company vat number
* @param 	string 	$AFMcalledfor 		Client vat number
* @return   mixed	Answer of the web service, or an error array with the same structure
*/
function checkVATGR($username, $password, $AFMcalledby, $AFMcalledfor)
{
	// Use the bundled nusoap client: pure PHP, so the PHP soap extension is not required
	require_once NUSOAP_PATH.'/nusoap.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

	$WS_DOL_URL_WSDL = "https://www1.gsis.gr/webtax2/wsgsis/RgWsPublic/RgWsPublicPort?WSDL";

	$params = getSoapParams();
	$client = new nusoap_client($WS_DOL_URL_WSDL, true, $params['proxy_host'], $params['proxy_port'], $params['proxy_login'], $params['proxy_password'], $params['connection_timeout'], $params['response_timeout']);

	$client->soap_defencoding = 'utf-8';
	$client->xml_encoding = 'utf-8';
	$client->decode_utf8 = false;

	// Check for an error
	$err = $client->getError();
	if ($err) {
		dol_syslog("Constructor error ".$WS_DOL_URL_WSDL, LOG_ERR);
	}

	// Set the credentials as a WS-Security UsernameToken header
	$headers = '<wsse:Security xmlns:wsse="https://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd" SOAP-ENV:mustUnderstand="1">'
		.'<wsse:UsernameToken><wsse:Username>'.htmlspecialchars($username, ENT_QUOTES, 'UTF-8').'</wsse:Username>'
		.'<wsse:Password>'.htmlspecialchars($password, ENT_QUOTES, 'UTF-8').'</wsse:Password></wsse:UsernameToken>'
		.'</wsse:Security>';
	$client->setHeaders($headers);

	$result = $client->call('rgWsPublicAfmMethod', array(
		'afmCalledBy' => "$AFMcalledby",
		'afmCalledFor' => "$AFMcalledfor",
	));

	// nusoap does not throw: return the error with the structure of the web service answer, so the caller can display it
	if ($client->getError()) {
		dol_syslog("checkVatGr.php: call to the GSIS web service failed: ".$client->getError(), LOG_ERR);
		return array(
			'RgWsPublicBasicRt_out' => array('afm' => null),
			'pErrorRec_out' => array('errorDescr' => $client->getError()),
		);
	}

	return $result;
}
