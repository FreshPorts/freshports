<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# Tests for the parts of include/passkey.php which do not use the
	# database: base64url, the relying party ID, our own clientDataJSON checks
	# (exact origin, crossOrigin), decoding what the browser posts, the
	# signature counter rule and passkey names.
	#
	# Then a whole registration and login against the WebAuthn library
	# (security/php-lbuchs-webauthn), with no browser: an ES256 key made here
	# plays the authenticator, with a "none" attestation in CBOR, as a
	# security key would send.  Those tests are skipped, and say so, when the
	# library is not installed.
	#
	# Run from the command line:  php testing/passkey-test.php
	# It prints one line per failure and exits 1 if anything failed.
	# PASSKEY_WEBAUTHN_DIR in the environment points at another copy of the
	# library.
	#

if (getenv('PASSKEY_WEBAUTHN_DIR')) {
	define('PASSKEY_WEBAUTHN_DIR', rtrim(getenv('PASSKEY_WEBAUTHN_DIR'), '/') . '/');
}

# _() is gettext; the website loads it, the command line may not have it
if (!function_exists('_')) {
	function _(string $Text) : string { return $Text; }
}

require_once(__DIR__ . '/../include/passkey.php');

$Failures = 0;
$Tests    = 0;

function check(string $Name, $Got, $Expected) : void {
	GLOBAL $Failures, $Tests;

	$Tests++;
	if ($Got !== $Expected) {
		$Failures++;
		echo "FAIL: $Name: got " . var_export($Got, true) . ', expected ' . var_export($Expected, true) . "\n";
	}
}

# base64url, RFC 4648 section 10 vectors with the URL alphabet and no padding
foreach (array('' => '', 'f' => 'Zg', 'fo' => 'Zm8', 'foo' => 'Zm9v', 'foob' => 'Zm9vYg', 'fooba' => 'Zm9vYmE', 'foobar' => 'Zm9vYmFy') as $Plain => $Encoded) {
	check("base64url encode '$Plain'", freshports_PasskeyBase64UrlEncode($Plain), $Encoded);
	check("base64url decode '$Encoded'", freshports_PasskeyBase64UrlDecode($Encoded), $Plain);
}
check('base64url uses - and _',            freshports_PasskeyBase64UrlEncode("\xfb\xff"), '-_8');
check('base64url decodes - and _',         freshports_PasskeyBase64UrlDecode('-_8'), "\xfb\xff");
check('base64url decode allows padding',   freshports_PasskeyBase64UrlDecode('Zg=='), 'f');
check('base64url decode refuses + and /',  freshports_PasskeyBase64UrlDecode('+/8'), false);
check('base64url decode refuses spaces',   freshports_PasskeyBase64UrlDecode('Zm 9v'), false);
check('base64url decode refuses 1 extra',  freshports_PasskeyBase64UrlDecode('Zm9vY'), false);

# the relying party ID, from the request
$_SERVER['HTTP_HOST'] = 'Dev.FreshPorts.org:443';
check('rpId: lower case, no port', freshports_PasskeyRpId(), 'dev.freshports.org');
$_SERVER['HTTP_HOST'] = 'evil.example/x';
check('rpId: refuses a bad host',  freshports_PasskeyRpId(), '');
$_SERVER['HTTP_HOST'] = '-bad.example.org';
check('rpId: refuses a leading -', freshports_PasskeyRpId(), '');
$_SERVER['HTTP_HOST'] = 'dvl.freshports.org';
check('rpId: plain host',          freshports_PasskeyRpId(), 'dvl.freshports.org');
check('origin',                    freshports_PasskeyOrigin('dvl.freshports.org'), 'https://dvl.freshports.org');

# our own checks on clientDataJSON
$Challenge = random_bytes(32);
$Origin    = 'https://dvl.freshports.org';
function client_data(array $Data) : string {
	return json_encode($Data, JSON_UNESCAPED_SLASHES);
}
$Good = array('type' => 'webauthn.get', 'challenge' => freshports_PasskeyBase64UrlEncode($Challenge), 'origin' => $Origin, 'crossOrigin' => false);
check('client data: good',                 freshports_PasskeyCheckClientData(client_data($Good), 'webauthn.get', $Origin), $Challenge);
check('client data: no crossOrigin is ok', freshports_PasskeyCheckClientData(client_data(array_diff_key($Good, array('crossOrigin' => 1))), 'webauthn.get', $Origin), $Challenge);
check('client data: wrong type',           freshports_PasskeyCheckClientData(client_data($Good), 'webauthn.create', $Origin), null);
check('client data: crossOrigin true',     freshports_PasskeyCheckClientData(client_data(array('crossOrigin' => true) + $Good), 'webauthn.get', $Origin), null);
check('client data: crossOrigin "true"',   freshports_PasskeyCheckClientData(client_data(array('crossOrigin' => 'true') + $Good), 'webauthn.get', $Origin), null);
# lbuchs/WebAuthn issue #122: its own check would let these through
check('client data: lookalike origin',     freshports_PasskeyCheckClientData(client_data(array('origin' => 'https://evildvl.freshports.org') + $Good), 'webauthn.get', $Origin), null);
check('client data: subdomain origin',     freshports_PasskeyCheckClientData(client_data(array('origin' => 'https://x.dvl.freshports.org') + $Good), 'webauthn.get', $Origin), null);
check('client data: http origin',          freshports_PasskeyCheckClientData(client_data(array('origin' => 'http://dvl.freshports.org') + $Good), 'webauthn.get', $Origin), null);
check('client data: origin with port',     freshports_PasskeyCheckClientData(client_data(array('origin' => $Origin . ':8443') + $Good), 'webauthn.get', $Origin), null);
check('client data: short challenge',      freshports_PasskeyCheckClientData(client_data(array('challenge' => 'AAAA') + $Good), 'webauthn.get', $Origin), null);
check('client data: not JSON',             freshports_PasskeyCheckClientData('nope', 'webauthn.get', $Origin), null);

# what the browser posts
$Posted = json_encode(array('id' => 'AQID', 'type' => 'public-key', 'response' => array(
	'clientDataJSON' => 'e30', 'authenticatorData' => 'AAAA', 'signature' => 'BBBB')));
check('decode response: get', freshports_PasskeyDecodeResponse($Posted, 'get'),
      array('id' => "\x01\x02\x03", 'clientDataJSON' => '{}', 'authenticatorData' => "\x00\x00\x00", 'signature' => "\x04\x10\x41"));
check('decode response: create needs attestationObject', freshports_PasskeyDecodeResponse($Posted, 'create'), null);
check('decode response: bad base64url',  freshports_PasskeyDecodeResponse(str_replace('AQID', 'AQ+D', $Posted), 'get'), null);
check('decode response: not JSON',       freshports_PasskeyDecodeResponse('[', 'get'), null);
check('decode response: response a string', freshports_PasskeyDecodeResponse('{"id":"AQID","response":"x"}', 'get'), null);

# the signature counter
check('counter: 0 after 0',   freshports_PasskeyCounterOK(0, 0), true);
check('counter: 0 after 7',   freshports_PasskeyCounterOK(7, 0), true);
check('counter: up',          freshports_PasskeyCounterOK(7, 8), true);
check('counter: same',        freshports_PasskeyCounterOK(7, 7), false);
check('counter: down',        freshports_PasskeyCounterOK(7, 3), false);

# names
check('name: trimmed',         freshports_PasskeyCleanName("  work   laptop \n"), 'work laptop');
check('name: control chars',   freshports_PasskeyCleanName("Yubi\x00\x07Key"), 'Yubi Key');
check('name: empty',           freshports_PasskeyCleanName(" \t "), '');
# the limit is in bytes, and a character is never cut in half
check('name: cut at the limit',         strlen(freshports_PasskeyCleanName(str_repeat('é', 150))), PASSKEY_NAME_MAX);
check('name: no half character',        freshports_PasskeyCleanName('x' . str_repeat('é', 150)), 'x' . str_repeat('é', 49));
check('name: ASCII cut at the limit',   freshports_PasskeyCleanName(str_repeat('a', 150)), str_repeat('a', PASSKEY_NAME_MAX));
check('name: exactly at the limit',     freshports_PasskeyCleanName(str_repeat('é', 50)), str_repeat('é', 50));

# user handles: the same for a user on one site, different elsewhere
check('user handle: 16 bytes', strlen(freshports_PasskeyUserHandle(42, 'dvl.freshports.org')), 16);
check('user handle: stable',   freshports_PasskeyUserHandle(42, 'dvl.freshports.org'), freshports_PasskeyUserHandle(42, 'dvl.freshports.org'));
check('user handle: per user', freshports_PasskeyUserHandle(42, 'dvl.freshports.org') === freshports_PasskeyUserHandle(43, 'dvl.freshports.org'), false);
check('user handle: per site', freshports_PasskeyUserHandle(42, 'dvl.freshports.org') === freshports_PasskeyUserHandle(42, 'dev.freshports.org'), false);


##########################################################################
# a whole registration and login, with the library
##########################################################################

# just enough CBOR (RFC 8949) for an attestation object and a COSE key
function cbor_head(int $Major, int $Value) : string {
	if ($Value < 24)      return chr(($Major << 5) | $Value);
	if ($Value < 0x100)   return chr(($Major << 5) | 24) . chr($Value);
	if ($Value < 0x10000) return chr(($Major << 5) | 25) . pack('n', $Value);
	return chr(($Major << 5) | 26) . pack('N', $Value);
}
function cbor_int(int $Value) : string  { return $Value >= 0 ? cbor_head(0, $Value) : cbor_head(1, -1 - $Value); }
function cbor_bytes(string $Value) : string { return cbor_head(2, strlen($Value)) . $Value; }
function cbor_text(string $Value) : string  { return cbor_head(3, strlen($Value)) . $Value; }
# $Pairs: list of array(encoded key, encoded value)
function cbor_map(array $Pairs) : string {
	$Result = cbor_head(5, count($Pairs));
	foreach ($Pairs as $Pair) {
		$Result .= $Pair[0] . $Pair[1];
	}
	return $Result;
}

if (!freshports_PasskeyAutoload()) {
	echo 'SKIPPED: the library is not in ' . PASSKEY_WEBAUTHN_DIR . ", so registration and login were not tested\n";
} else {
	$RpId     = 'dvl.freshports.org';
	$RpIdHash = hash('sha256', $RpId, true);

	# the authenticator's key pair, and a credential ID
	$Key     = openssl_pkey_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'));
	$Details = openssl_pkey_get_details($Key);
	$X       = str_pad($Details['ec']['x'], 32, "\0", STR_PAD_LEFT);
	$Y       = str_pad($Details['ec']['y'], 32, "\0", STR_PAD_LEFT);
	$CredID  = random_bytes(32);

	# COSE_Key: kty EC2, alg ES256, crv P-256, x, y
	$Cose = cbor_map(array(
		array(cbor_int(1),  cbor_int(2)),
		array(cbor_int(3),  cbor_int(-7)),
		array(cbor_int(-1), cbor_int(1)),
		array(cbor_int(-2), cbor_bytes($X)),
		array(cbor_int(-3), cbor_bytes($Y)),
	));

	# registration: flags UP (0x01) and AT (0x40), counter 0, then the credential
	$AuthData = $RpIdHash . chr(0x41) . pack('N', 0) . str_repeat("\0", 16) . pack('n', strlen($CredID)) . $CredID . $Cose;
	$Attestation = cbor_map(array(
		array(cbor_text('fmt'),      cbor_text('none')),
		array(cbor_text('attStmt'),  cbor_map(array())),
		array(cbor_text('authData'), cbor_bytes($AuthData)),
	));
	$RegChallenge = random_bytes(32);
	$RegClient    = client_data(array('type' => 'webauthn.create', 'challenge' => freshports_PasskeyBase64UrlEncode($RegChallenge), 'origin' => 'https://' . $RpId, 'crossOrigin' => false));

	# as the browser would post it, through our own decoding and checks
	$Posted = json_encode(array('id' => freshports_PasskeyBase64UrlEncode($CredID), 'type' => 'public-key', 'response' => array(
		'clientDataJSON'    => freshports_PasskeyBase64UrlEncode($RegClient),
		'attestationObject' => freshports_PasskeyBase64UrlEncode($Attestation))));
	$Response = freshports_PasskeyDecodeResponse($Posted, 'create');
	check('registration: decoded', is_array($Response), true);
	check('registration: our checks give the challenge', freshports_PasskeyCheckClientData($Response['clientDataJSON'], 'webauthn.create', freshports_PasskeyOrigin($RpId)), $RegChallenge);

	$_SERVER['HTTP_HOST'] = $RpId;
	try {
		$Data = freshports_PasskeyLibrary()->processCreate($Response['clientDataJSON'], $Response['attestationObject'], $RegChallenge, false, true, false, false);
		check('registration: credential ID',  $Data->credentialId, $CredID);
		check('registration: format',         $Data->attestationFormat, 'none');
		check('registration: PEM public key', str_starts_with($Data->credentialPublicKey, '-----BEGIN PUBLIC KEY-----'), true);
		$Pem = $Data->credentialPublicKey;
	} catch (\Throwable $e) {
		check('registration: no exception', $e->getMessage(), '');
		$Pem = '';
	}

	try {
		freshports_PasskeyLibrary()->processCreate($Response['clientDataJSON'], $Response['attestationObject'], random_bytes(32), false, true, false, false);
		check('registration: wrong challenge refused', 'accepted', 'refused');
	} catch (\Throwable $e) {
		check('registration: wrong challenge refused', 'refused', 'refused');
	}

	# login: flags UP, counter 5; the signature is over authData + SHA-256(clientDataJSON)
	function assertion($Key, string $RpIdHash, int $Counter, string $Challenge, string $RpId) : array {
		$AuthData = $RpIdHash . chr(0x01) . pack('N', $Counter);
		$Client   = client_data(array('type' => 'webauthn.get', 'challenge' => freshports_PasskeyBase64UrlEncode($Challenge), 'origin' => 'https://' . $RpId, 'crossOrigin' => false));
		openssl_sign($AuthData . hash('sha256', $Client, true), $Signature, $Key, OPENSSL_ALGO_SHA256);
		return array($Client, $AuthData, $Signature);
	}

	$LoginChallenge = random_bytes(32);
	list($Client, $AuthData, $Signature) = assertion($Key, $RpIdHash, 5, $LoginChallenge, $RpId);
	$Library = freshports_PasskeyLibrary();
	try {
		$Library->processGet($Client, $AuthData, $Signature, $Pem, $LoginChallenge, null, false, true);
		check('login: accepted', true, true);
		check('login: counter',  $Library->getSignatureCounter(), 5);
	} catch (\Throwable $e) {
		check('login: no exception', $e->getMessage(), '');
	}

	try {
		$Library->processGet($Client, $AuthData, substr($Signature, 0, -1) . chr(ord(substr($Signature, -1)) ^ 1), $Pem, $LoginChallenge, null, false, true);
		check('login: bad signature refused', 'accepted', 'refused');
	} catch (\Throwable $e) {
		check('login: bad signature refused', 'refused', 'refused');
	}

	# another key's signature
	$Other = openssl_pkey_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'));
	list($Client2, $AuthData2, $Signature2) = assertion($Other, $RpIdHash, 6, $LoginChallenge, $RpId);
	try {
		$Library->processGet($Client2, $AuthData2, $Signature2, $Pem, $LoginChallenge, null, false, true);
		check('login: other key refused', 'accepted', 'refused');
	} catch (\Throwable $e) {
		check('login: other key refused', 'refused', 'refused');
	}

	# signed for another site
	list($Client3, $AuthData3, $Signature3) = assertion($Key, hash('sha256', 'dev.freshports.org', true), 7, $LoginChallenge, $RpId);
	try {
		$Library->processGet($Client3, $AuthData3, $Signature3, $Pem, $LoginChallenge, null, false, true);
		check('login: other rpId refused', 'accepted', 'refused');
	} catch (\Throwable $e) {
		check('login: other rpId refused', 'refused', 'refused');
	}

	# a counter of 0 is not the library's business: we pass no previous counter
	list($Client4, $AuthData4, $Signature4) = assertion($Key, $RpIdHash, 0, $LoginChallenge, $RpId);
	$Library = freshports_PasskeyLibrary();
	try {
		$Library->processGet($Client4, $AuthData4, $Signature4, $Pem, $LoginChallenge, null, false, true);
		check('login: counter 0 accepted', true, true);
		check('login: counter 0 reads as null', $Library->getSignatureCounter(), null);
	} catch (\Throwable $e) {
		check('login: counter 0, no exception', $e->getMessage(), '');
	}

	# the options the browser gets: binary values are base64url strings
	$Options = json_decode(json_encode($Library->getGetArgs(array($CredID), PASSKEY_TIMEOUT_SECONDS, true, true, true, true, true, 'discouraged')), true);
	check('get options: challenge is base64url', strlen((string) freshports_PasskeyBase64UrlDecode($Options['publicKey']['challenge'])), 32);
	check('get options: credential ID',          freshports_PasskeyBase64UrlDecode($Options['publicKey']['allowCredentials'][0]['id']), $CredID);
	check('get options: rpId',                   $Options['publicKey']['rpId'], $RpId);
	check('get options: challenge is the stored one', $Library->getChallenge()->getHex(), bin2hex(freshports_PasskeyBase64UrlDecode($Options['publicKey']['challenge'])));

	$Library = freshports_PasskeyLibrary();
	$Options = json_decode(json_encode(freshports_PasskeyCreateArgs($Library, 42, 'dan', array($CredID))), true);
	check('create options: user handle',  freshports_PasskeyBase64UrlDecode($Options['publicKey']['user']['id']), freshports_PasskeyUserHandle(42, $RpId));
	check('create options: excluded',     freshports_PasskeyBase64UrlDecode($Options['publicKey']['excludeCredentials'][0]['id']), $CredID);
	check('create options: attestation',  $Options['publicKey']['attestation'], 'none');
	check('create options: ES256 offered', in_array(-7, array_column($Options['publicKey']['pubKeyCredParams'], 'alg'), true), true);
	check('create options: RS256 offered', in_array(-257, array_column($Options['publicKey']['pubKeyCredParams'], 'alg'), true), true);
}

echo "$Tests tests, $Failures failed\n";
exit($Failures ? 1 : 0);
