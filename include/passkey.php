<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# Optional passkey (WebAuthn) second factor for logins.
	# See https://github.com/FreshPorts/freshports/issues/758
	#
	# A passkey is a security key (such as a YubiKey), a platform
	# authenticator (Touch ID, Windows Hello), or a synced passkey from Apple,
	# Google or a password manager.  Here it is a second factor only, like the
	# TOTP code of include/totp.php (#749): the user types their password at
	# www/login.php, then uses a passkey at www/login-totp.php.  A user may
	# have TOTP, passkeys, or both; include/second-factor.php joins them.
	#
	# The browser does the cryptography: www/javascript/passkey.js asks this
	# server for options (a random challenge, and for login the user's
	# credential IDs), calls navigator.credentials.create() or .get(), and
	# posts the result back as JSON.  The server checks it with the
	# security/php-lbuchs-webauthn package (lbuchs/WebAuthn), which decodes the
	# CBOR, parses the COSE key and verifies the signature.  Before that, this
	# file checks the clientDataJSON itself:
	#   - origin must be exactly https://<rpId>.  The library only checks that
	#     the host ends with the rpId, so https://evilwww.example.org would
	#     pass for www.example.org (lbuchs/WebAuthn issue #122).
	#   - crossOrigin must not be true (the library ignores it, issue #124):
	#     FreshPorts never runs a ceremony inside another site's frame.
	#
	# Challenges are stored in user_webauthn_challenge, for one user and one
	# purpose (register, login, confirm), and deleted as they are checked, so
	# each is good once, and only for PASSKEY_CHALLENGE_SECONDS.
	#
	# Attestation is not checked: FreshPorts does not care which brand of
	# authenticator it is.  Every attestation format is accepted, and no root
	# certificate is needed.
	#
	# The signature counter is stored.  A counter of 0 is normal (synced
	# passkeys send 0); a counter above 0 which is not higher than the stored
	# one is refused, because it suggests a cloned key.  This file does that
	# check, not the library, which would also refuse a key whose counter goes
	# from above 0 back to 0.
	#
	# The rpId is the site's host name, so a passkey added on
	# dev.freshports.org does not work on www.freshports.org.
	#
	# Tables: user_passkey and user_webauthn_challenge, from
	# database-schema/updates-2026-12-13-user-passkey.ddl.  Recovery codes
	# are TOTP's (user_totp_recovery): one set per user, for both.
	#
	# The functions which do not touch the database are tested by
	# testing/passkey-test.php.
	#

const PASSKEY_CHALLENGE_SECONDS = 5 * 60;
const PASSKEY_TIMEOUT_SECONDS   = 120;   # how long the browser waits for the authenticator
const PASSKEY_MAX_PER_USER      = 10;
const PASSKEY_NAME_MAX          = 100;   # bytes, not characters: user_passkey.name CHECK, in an SQL_ASCII database
const PASSKEY_RESPONSE_FIELD    = 'passkey_response';

# formats lbuchs/WebAuthn knows.  We ask for attestation 'none', but a browser
# may still send another format; accept them all, and check no certificates.
const PASSKEY_ATTESTATION_FORMATS = array('android-key', 'android-safetynet', 'apple', 'fido-u2f', 'none', 'packed', 'tpm');

if (!defined('PASSKEY_WEBAUTHN_DIR')) {
	define('PASSKEY_WEBAUTHN_DIR', '/usr/local/share/pear/lbuchs/WebAuthn/');
}

#
# Is adding passkeys offered on this site?  PASSKEY_ENABLED in
# constants.local.php, off by default, and the library must be installed.
# As with TOTP, this controls only whether users can add passkeys: a user who
# has one is always offered it at login, and can always remove it.
#
function freshports_PasskeyAvailable() : bool {
	return defined('PASSKEY_ENABLED') && PASSKEY_ENABLED && freshports_PasskeyAutoload();
}

# There is no composer autoloader for the package; register our own, as
# include/totp.php does for the QR code.
function freshports_PasskeyAutoload() : bool {
	static $Available = null;
	if ($Available !== null) {
		return $Available;
	}

	$Available = is_readable(PASSKEY_WEBAUTHN_DIR . 'WebAuthn.php');
	if ($Available) {
		spl_autoload_register(function ($Class) {
			$Prefix = 'lbuchs\\WebAuthn\\';
			if (str_starts_with($Class, $Prefix)) {
				$File = PASSKEY_WEBAUTHN_DIR . str_replace('\\', '/', substr($Class, strlen($Prefix))) . '.php';
				if (is_readable($File)) {
					require $File;
				}
			}
		});
	}

	return $Available;
}


##########################################################################
# no database below here, until the next banner
##########################################################################

#
# The relying party ID: PASSKEY_RP_ID from constants.local.php, or the host
# name the browser used, without a port.  '' if the host name looks wrong,
# and then no ceremony can succeed.
#
function freshports_PasskeyRpId() : string {
	$Host = defined('PASSKEY_RP_ID') ? (string) PASSKEY_RP_ID : (string) ($_SERVER['HTTP_HOST'] ?? '');
	$Host = strtolower(preg_replace('/:[0-9]+$/', '', $Host));

	return preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $Host) ? $Host : '';
}

# the only origin accepted in clientDataJSON
function freshports_PasskeyOrigin(string $RpId) : string {
	return 'https://' . $RpId;
}

# RFC 4648 section 5, without padding
function freshports_PasskeyBase64UrlEncode(string $Binary) : string {
	return rtrim(strtr(base64_encode($Binary), '+/', '-_'), '=');
}

# the reverse; padding is allowed; false for anything else
function freshports_PasskeyBase64UrlDecode(string $Text) : string|false {
	$Text = rtrim($Text, '=');
	if (!preg_match('/^[A-Za-z0-9_-]*$/', $Text) || strlen($Text) % 4 === 1) {
		return false;
	}

	return base64_decode(strtr($Text, '-_', '+/'), true);
}

# the user handle for a user, the same every time: a hash, so it says nothing about the account
function freshports_PasskeyUserHandle(int $UserID, string $RpId) : string {
	return substr(hash('sha256', 'freshports-passkey-user|' . $RpId . '|' . $UserID, true), 0, 16);
}

#
# What the user typed as a name for a passkey, tidied; '' if nothing is left.
# Cut to PASSKEY_NAME_MAX bytes, never in the middle of a character: the
# databases are SQL_ASCII, so the CHECK on user_passkey.name counts bytes, and
# 60 Cyrillic letters are 120 of them.
#
function freshports_PasskeyCleanName(string $Name) : string {
	$Name = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $Name));
	$Name = preg_replace('/\s+/', ' ', $Name);

	return mb_strcut($Name, 0, PASSKEY_NAME_MAX, 'UTF-8');
}

#
# The JSON which www/javascript/passkey.js posts, decoded: an array with
#   id                 the credential ID, binary
#   clientDataJSON     binary (it is JSON text)
#   attestationObject  binary, after navigator.credentials.create()
#   authenticatorData  binary, after navigator.credentials.get()
#   signature          binary, after navigator.credentials.get()
# null if anything is missing or not base64url.
#
function freshports_PasskeyDecodeResponse(string $Json, string $Type) : ?array {
	$Data = json_decode($Json, true);
	if (!is_array($Data) || !isset($Data['id'], $Data['response']) || !is_string($Data['id']) || !is_array($Data['response'])) {
		return null;
	}

	$Fields = $Type === 'create' ? array('clientDataJSON', 'attestationObject') : array('clientDataJSON', 'authenticatorData', 'signature');

	$Result = array('id' => freshports_PasskeyBase64UrlDecode($Data['id']));
	foreach ($Fields as $Field) {
		$Value = $Data['response'][$Field] ?? null;
		$Result[$Field] = is_string($Value) ? freshports_PasskeyBase64UrlDecode($Value) : false;
	}

	foreach ($Result as $Value) {
		if ($Value === false || $Value === '') {
			return null;
		}
	}

	return $Result;
}

#
# Our own checks on clientDataJSON, before the library's: the type
# ('webauthn.create' or 'webauthn.get'), the exact origin, and crossOrigin.
# Returns the challenge, binary, or null.
#
function freshports_PasskeyCheckClientData(string $ClientDataJSON, string $Type, string $Origin) : ?string {
	$Data = json_decode($ClientDataJSON, true);
	if (!is_array($Data)) {
		return null;
	}

	if (($Data['type'] ?? null) !== $Type) {
		return null;
	}

	if (!is_string($Data['origin'] ?? null) || !hash_equals($Origin, $Data['origin'])) {
		return null;
	}

	if (($Data['crossOrigin'] ?? false) !== false) {
		return null;
	}

	$Challenge = is_string($Data['challenge'] ?? null) ? freshports_PasskeyBase64UrlDecode($Data['challenge']) : false;

	return ($Challenge === false || strlen($Challenge) !== 32) ? null : $Challenge;
}

#
# Is the signature counter from this use acceptable, after $Stored?  0 is
# always fine (many authenticators never count); otherwise it must go up.
#
function freshports_PasskeyCounterOK(int $Stored, int $New) : bool {
	return $New === 0 || $New > $Stored;
}

# the library, set up for this site; binary values in its JSON are base64url
function freshports_PasskeyLibrary() : \lbuchs\WebAuthn\WebAuthn {
	freshports_PasskeyAutoload();

	# TOTP_ISSUER is the name authenticators show for this site; use it here too
	$Name = function_exists('freshports_TotpIssuer') ? freshports_TotpIssuer() : 'FreshPorts';

	return new \lbuchs\WebAuthn\WebAuthn($Name, freshports_PasskeyRpId(), PASSKEY_ATTESTATION_FORMATS, true);
}

# send $Data as the JSON answer to www/javascript/passkey.js, and stop
function freshports_PasskeyJson(array|object $Data, int $Status = 200) : never {
	http_response_code($Status);
	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: no-store');
	echo json_encode($Data);
	exit;
}

#
# The script, and a button which runs a ceremony.  The button is hidden
# until the script finds the browser supports passkeys, so a browser without
# JavaScript sees nothing it cannot use.
#   $Mode    'create' (add a passkey) or 'get' (use one)
#   $Url     where the script asks for options; the answer is JSON
#   $Action  the action it posts there for the options
#   $Submit  submit the button's form when the passkey has been used;
#            otherwise the script says so, and the user submits the form
# The form needs a hidden PASSKEY_RESPONSE_FIELD input, which the script
# fills; freshports_PasskeyResponseField() writes one.
#
function freshports_PasskeyScript() : string {
	$File    = $_SERVER['DOCUMENT_ROOT'] . '/javascript/passkey.js';
	$Version = is_readable($File) ? substr(hash_file('sha1', $File), 0, 8) : '0';

	return '<script src="/javascript/passkey.js?v=' . $Version . '" defer></script>';
}

function freshports_PasskeyResponseField() : string {
	return '<input type="hidden" name="' . PASSKEY_RESPONSE_FIELD . '" value="">';
}

function freshports_PasskeyButton(string $Label, string $Mode, string $Url, string $Action, bool $Submit) : string {
	$Attributes = array(
		'data-passkey'             => $Mode,
		'data-passkey-url'         => $Url,
		'data-passkey-action'      => $Action,
		'data-passkey-submit'      => $Submit ? '1' : '0',
		'data-msg-working'         => _('Waiting for your passkey...'),
		'data-msg-done'            => _('Passkey used. Now press the button below to save.'),
		'data-msg-cancelled'       => _('The passkey was not used: it was cancelled, or it took too long. Please try again.'),
		# the browser's InvalidStateError.  Adding: the passkey is already one
		# of theirs (the options list them in excludeCredentials).  Using one:
		# browsers report an unknown passkey as cancelled instead, but say
		# something true if one ever does report it this way.
		'data-msg-unknown'         => $Mode === 'create'
		                              ? _('That passkey is already registered for this account. To add another, use a different security key, device or password manager.')
		                              : _('That passkey is not registered for this account.'),
		'data-msg-failed'          => _('Something went wrong with the passkey. Please try again.'),
	);

	$HTML = '<button type="button" hidden';
	foreach ($Attributes as $Name => $Value) {
		$HTML .= ' ' . $Name . '="' . htmlspecialchars($Value) . '"';
	}
	$HTML .= '>' . htmlspecialchars($Label) . '</button> <span class="passkey-status" role="status"></span>';

	return $HTML;
}


##########################################################################
# the database
##########################################################################

function freshports_PasskeyQueryFailed($db, int $Line) : never {
	syslog(LOG_ERR, __FILE__ . '::' . $Line . ': ' . pg_last_error($db));
	die('something terrible has happened');
}

# the user's passkeys, oldest first
function freshports_PasskeyList($db, int $UserID) : array {
	$sql    = "SELECT id, credential_id, name,
	                  to_char(created   AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') AS created_utc,
	                  to_char(last_used AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') AS last_used_utc
	             FROM user_passkey
	            WHERE user_id = $1
	         ORDER BY created, id";
	$result = pg_query_params($db, $sql, array($UserID));
	if (!$result) {
		freshports_PasskeyQueryFailed($db, __LINE__);
	}

	return pg_fetch_all($result) ?: array();
}

# how many passkeys the user has; login.php calls this for every login
function freshports_PasskeyCount($db, int $UserID) : int {
	$result = pg_query_params($db, 'SELECT count(*) FROM user_passkey WHERE user_id = $1', array($UserID));
	if (!$result) {
		freshports_PasskeyQueryFailed($db, __LINE__);
	}

	return intval(pg_fetch_result($result, 0, 0));
}

#
# Store the challenge the library just made, for this user and purpose.
# Old challenges which were never used are tidied up here.
#
function freshports_PasskeyStoreChallenge($db, \lbuchs\WebAuthn\WebAuthn $Library, int $UserID, string $Purpose) : void {
	pg_query($db, 'DELETE FROM user_webauthn_challenge WHERE expires < now()');

	$sql = 'INSERT INTO user_webauthn_challenge (challenge, user_id, purpose, expires) VALUES ($1, $2, $3, now() + make_interval(secs => $4))';
	if (!pg_query_params($db, $sql, array($Library->getChallenge()->getHex(), $UserID, $Purpose, PASSKEY_CHALLENGE_SECONDS))) {
		freshports_PasskeyQueryFailed($db, __LINE__);
	}
}

# use up a challenge: true if it was this user's, for this purpose, and not expired
function freshports_PasskeyTakeChallenge($db, string $Challenge, int $UserID, string $Purpose) : bool {
	$sql    = 'DELETE FROM user_webauthn_challenge WHERE challenge = $1 AND user_id = $2 AND purpose = $3 AND expires > now()';
	$result = pg_query_params($db, $sql, array(bin2hex($Challenge), $UserID, $Purpose));

	return $result && pg_affected_rows($result) === 1;
}

#
# The options for navigator.credentials.create(), adding a passkey; the
# user's existing passkeys are excluded, so the same one is not added twice.
#
function freshports_PasskeyCreateOptions($db, int $UserID, string $UserName) : object {
	$Exclude = array();
	foreach (freshports_PasskeyList($db, $UserID) as $Row) {
		$Exclude[] = freshports_PasskeyBase64UrlDecode($Row['credential_id']);
	}

	$Library = freshports_PasskeyLibrary();
	$Options = freshports_PasskeyCreateArgs($Library, $UserID, $UserName, $Exclude);
	freshports_PasskeyStoreChallenge($db, $Library, $UserID, 'register');

	return $Options;
}

#
# The options themselves, without the database: not a resident key, and no
# PIN or fingerprint needed, because it is a second factor.  The library asks
# for 'indirect' attestation when it accepts formats other than 'none'; we
# accept them all but ask for none.
#
function freshports_PasskeyCreateArgs(\lbuchs\WebAuthn\WebAuthn $Library, int $UserID, string $UserName, array $Exclude) : object {
	$Options = $Library->getCreateArgs(freshports_PasskeyUserHandle($UserID, freshports_PasskeyRpId()), $UserName, $UserName,
	                                   PASSKEY_TIMEOUT_SECONDS, false, 'discouraged', null, $Exclude);
	$Options->publicKey->attestation = 'none';

	return $Options;
}

# the options for navigator.credentials.get(): login or confirm, for the user's own passkeys
function freshports_PasskeyGetOptions($db, int $UserID, string $Purpose) : object {
	$Allow = array();
	foreach (freshports_PasskeyList($db, $UserID) as $Row) {
		$Allow[] = freshports_PasskeyBase64UrlDecode($Row['credential_id']);
	}

	$Library = freshports_PasskeyLibrary();
	$Options = $Library->getGetArgs($Allow, PASSKEY_TIMEOUT_SECONDS, true, true, true, true, true, 'discouraged');
	freshports_PasskeyStoreChallenge($db, $Library, $UserID, $Purpose);

	return $Options;
}

#
# Add a passkey from the JSON of navigator.credentials.create().  Returns ''
# on success, or the message to show.  The caller deals with recovery codes.
#
function freshports_PasskeyRegister($db, int $UserID, string $Json, string $Name) : string {
	$Name = freshports_PasskeyCleanName($Name);
	if ($Name === '') {
		return _('Please give the passkey a name, such as "YubiKey" or "work laptop".');
	}

	if (freshports_PasskeyCount($db, $UserID) >= PASSKEY_MAX_PER_USER) {
		return sprintf(_('You already have %d passkeys, which is the most allowed. Remove one first.'), PASSKEY_MAX_PER_USER);
	}

	$Failed   = _('That passkey could not be added. Please try again.');
	$Response = freshports_PasskeyDecodeResponse($Json, 'create');
	if ($Response === null) {
		return $Failed;
	}

	$RpId      = freshports_PasskeyRpId();
	$Challenge = freshports_PasskeyCheckClientData($Response['clientDataJSON'], 'webauthn.create', freshports_PasskeyOrigin($RpId));
	if ($Challenge === null || !freshports_PasskeyTakeChallenge($db, $Challenge, $UserID, 'register')) {
		syslog(LOG_NOTICE, 'passkey: refused registration (client data or challenge) for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));
		return $Failed;
	}

	try {
		# no user verification needed, user presence needed, attestation roots not checked
		$Data = freshports_PasskeyLibrary()->processCreate($Response['clientDataJSON'], $Response['attestationObject'], $Challenge, false, true, false, false);
	} catch (\Throwable $e) {
		syslog(LOG_NOTICE, 'passkey: refused registration for user id ' . $UserID . ': ' . $e->getMessage());
		return $Failed;
	}

	$sql = 'INSERT INTO user_passkey (user_id, credential_id, public_key, sign_count, name)
	        VALUES ($1, $2, $3, $4, $5)
	        ON CONFLICT (credential_id) DO NOTHING';
	$result = pg_query_params($db, $sql, array($UserID, freshports_PasskeyBase64UrlEncode($Data->credentialId), $Data->credentialPublicKey, intval($Data->signatureCounter ?? 0), $Name));
	if (!$result) {
		freshports_PasskeyQueryFailed($db, __LINE__);
	}
	if (pg_affected_rows($result) !== 1) {
		return _('That passkey is already registered.');
	}

	syslog(LOG_NOTICE, 'passkey: added for user id ' . $UserID . ' (' . ($Data->attestationFormat ?? '?') . ') from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));

	return '';
}

#
# Check the JSON of navigator.credentials.get(): one of the user's passkeys
# signed a challenge made for them for $Purpose ('login' or 'confirm').
#
function freshports_PasskeyVerify($db, int $UserID, string $Json, string $Purpose) : bool {
	$Response = freshports_PasskeyDecodeResponse($Json, 'get');
	if ($Response === null) {
		return false;
	}

	$From      = ' for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? '');
	$Challenge = freshports_PasskeyCheckClientData($Response['clientDataJSON'], 'webauthn.get', freshports_PasskeyOrigin(freshports_PasskeyRpId()));
	if ($Challenge === null || !freshports_PasskeyTakeChallenge($db, $Challenge, $UserID, $Purpose)) {
		syslog(LOG_NOTICE, 'passkey: refused (client data or challenge)' . $From);
		return false;
	}

	$result = pg_query_params($db, 'SELECT id, public_key, sign_count FROM user_passkey WHERE user_id = $1 AND credential_id = $2',
	                          array($UserID, freshports_PasskeyBase64UrlEncode($Response['id'])));
	if (!$result) {
		freshports_PasskeyQueryFailed($db, __LINE__);
	}
	if (pg_num_rows($result) !== 1) {
		syslog(LOG_NOTICE, 'passkey: refused (not one of theirs)' . $From);
		return false;
	}
	$Row = pg_fetch_assoc($result, 0);

	$Library = freshports_PasskeyLibrary();
	try {
		# no previous counter given: freshports_PasskeyCounterOK() checks it, allowing 0
		$Library->processGet($Response['clientDataJSON'], $Response['authenticatorData'], $Response['signature'], $Row['public_key'], $Challenge, null, false, true);
	} catch (\Throwable $e) {
		syslog(LOG_NOTICE, 'passkey: refused (' . $e->getMessage() . ')' . $From);
		return false;
	}

	$Counter = intval($Library->getSignatureCounter() ?? 0);
	if (!freshports_PasskeyCounterOK(intval($Row['sign_count']), $Counter)) {
		syslog(LOG_WARNING, 'passkey: refused, signature counter ' . $Counter . ' not above ' . $Row['sign_count'] . ' (cloned key?), passkey id ' . $Row['id'] . $From);
		return false;
	}

	# Check the counter again as part of the update: two logins with the same
	# key at once both read the old value above, and only one may win.  With
	# a counter of 0 (many authenticators never count) both may.
	# The casts matter: a counter goes up to 2^32 - 1, and beside a plain 0
	# PostgreSQL would take $2 for an integer, which stops at 2^31 - 1.
	$sql = 'UPDATE user_passkey
	           SET sign_count = CASE WHEN $2::bigint > 0 THEN $2::bigint ELSE sign_count END,
	               last_used  = now()
	         WHERE id = $1
	           AND ($2::bigint = 0 OR $2::bigint > sign_count)';
	$result = pg_query_params($db, $sql, array($Row['id'], $Counter));
	if (!$result) {
		freshports_PasskeyQueryFailed($db, __LINE__);
	}
	if (pg_affected_rows($result) !== 1) {
		syslog(LOG_WARNING, 'passkey: refused, signature counter ' . $Counter . ' already used (cloned key, or two logins at once?), passkey id ' . $Row['id'] . $From);
		return false;
	}

	syslog(LOG_NOTICE, 'passkey: used (' . $Purpose . '), passkey id ' . $Row['id'] . $From);

	return true;
}

# rename one of the user's passkeys; false if it is not theirs or the name is empty
function freshports_PasskeyRename($db, int $UserID, int $PasskeyID, string $Name) : bool {
	$Name = freshports_PasskeyCleanName($Name);
	if ($Name === '') {
		return false;
	}

	$result = pg_query_params($db, 'UPDATE user_passkey SET name = $3 WHERE id = $1 AND user_id = $2', array($PasskeyID, $UserID, $Name));

	return $result && pg_affected_rows($result) === 1;
}

#
# Remove one of the user's passkeys.  The caller must have checked a second
# factor.  Removing the last second factor also removes the recovery codes,
# as turning TOTP off does: see freshports_SecondFactorTidyRecovery().
#
function freshports_PasskeyDelete($db, int $UserID, int $PasskeyID) : bool {
	$result = pg_query_params($db, 'DELETE FROM user_passkey WHERE id = $1 AND user_id = $2', array($PasskeyID, $UserID));
	$OK     = $result && pg_affected_rows($result) === 1;

	if ($OK) {
		syslog(LOG_NOTICE, 'passkey: removed passkey id ' . $PasskeyID . ' for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));
	}

	return $OK;
}
