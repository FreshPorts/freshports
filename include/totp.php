<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# Optional TOTP (authenticator app) two-factor login.
	# See https://github.com/FreshPorts/freshports/issues/749
	#
	# A user who turns this on (www/totp-setup.php) must type a 6-digit code
	# from their authenticator app after their password.  www/login.php checks
	# the password as always; for those users it then sets a short-lived
	# "pending" cookie instead of the login cookie, and sends them to
	# www/login-totp.php, which sets the login cookie only for a valid code.
	#
	# Codes follow RFC 6238: HMAC-SHA1 of the 30-second time step, 6 digits.
	# One step either side of now is accepted, for clocks which are a little
	# out.  A code is accepted only once: user_totp.last_step remembers the
	# last step used.  After TOTP_MAX_FAILURES wrong codes in a row, codes are
	# refused until TOTP_LOCKOUT_SECONDS after the last one, which keeps
	# guessing slow for someone who has the password.
	#
	# Recovery codes are for a user who has lost their authenticator: ten
	# one-use codes, shown once, when TOTP is turned on.  Only their SHA-256
	# hashes are stored.  There is one set per user, shared with passkeys
	# (#758, include/passkey.php): a user who already has codes from adding a
	# passkey keeps them when they turn TOTP on, and turning TOTP off keeps them
	# while the user still has a passkey.
	#
	# Moving to a new authenticator app (a new phone) does not turn TOTP off:
	# after a current code or a recovery code, a new secret is stored in
	# user_totp.pending_secret and shown once.  The old secret keeps working
	# until the user types a valid code for the new one; then the new one
	# replaces it.  The recovery codes stay as they are.
	#
	# The QR code on the setup page needs the graphics/php-bacon-qr-code package
	# (and devel/php-dasprid-enum, which it needs).  Without them, the page
	# shows the secret as text, which every authenticator app accepts.
	#
	# Tables: user_totp, user_totp_recovery, user_login_pending, from
	# database-schema/updates-2026-12-12-user-totp.ddl, and the pending_*
	# columns of user_totp, from updates-2026-12-13-user-totp-move.ddl.
	# freshports_TotpDisable() also reads user_passkey, from
	# updates-2026-12-13-user-passkey.ddl.
	#
	# The functions which do not touch the database are tested by
	# testing/totp-test.php.
	#

const TOTP_PERIOD            = 30;   # seconds per step
const TOTP_DIGITS            = 6;
const TOTP_WINDOW            = 1;    # steps accepted either side of now
const TOTP_SECRET_BYTES      = 20;   # 160 bits, as RFC 4226 recommends; 32 base32 characters
const TOTP_MAX_FAILURES      = 5;
const TOTP_LOCKOUT_SECONDS   = 15 * 60;
const TOTP_PENDING_SECONDS   = 5 * 60;
const TOTP_PENDING_COOKIE    = 'fp_totp_pending';
const TOTP_PENDING_PAGE      = '/login-totp.php';
const TOTP_RECOVERY_COUNT    = 10;
const TOTP_SETUP_SECONDS     = 30 * 60;  # how long the setup page keeps showing the same new secret
const TOTP_MOVE_SECONDS      = 10 * 60;  # how long a new secret for a move waits for its first code
const TOTP_BASE32_ALPHABET   = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

# the result of freshports_TotpCheck()
const TOTP_CHECK_OK          = 'ok';
const TOTP_CHECK_RECOVERY    = 'recovery';  # a recovery code was used
const TOTP_CHECK_WRONG       = 'wrong';
const TOTP_CHECK_LOCKED      = 'locked';    # too many wrong codes; try later
const TOTP_CHECK_NOT_ENABLED = 'not-enabled';
const TOTP_CHECK_EXPIRED     = 'expired';   # no move waiting, or it waited too long

#
# Is setting up TOTP offered on this site?  TOTP_ENABLED in
# constants.local.php; off by default.  This controls only whether users can
# turn TOTP on.  A user who already has it on is always asked for a code, and
# can still turn it off, whatever this says: turning the switch off must not
# quietly remove anyone's second factor.
#
function freshports_TotpAvailable() : bool {
	return defined('TOTP_ENABLED') && TOTP_ENABLED;
}

# the name authenticator apps show for this site; TOTP_ISSUER in constants.local.php
function freshports_TotpIssuer() : string {
	return defined('TOTP_ISSUER') ? (string) TOTP_ISSUER : 'FreshPorts';
}


##########################################################################
# no database below here, until the next banner
##########################################################################

# RFC 4648 base32, upper case, no padding
function freshports_TotpBase32Encode(string $Binary) : string {
	$Bits = '';
	foreach (str_split($Binary) as $Byte) {
		if ($Byte === '') {
			continue;
		}
		$Bits .= str_pad(decbin(ord($Byte)), 8, '0', STR_PAD_LEFT);
	}

	$Result = '';
	foreach (str_split($Bits, 5) as $Chunk) {
		if ($Chunk === '') {
			continue;
		}
		$Result .= TOTP_BASE32_ALPHABET[bindec(str_pad($Chunk, 5, '0', STR_PAD_RIGHT))];
	}

	return $Result;
}

# the reverse; ignores case, spaces and padding; false for anything else
function freshports_TotpBase32Decode(string $Text) : string|false {
	$Text = strtoupper(str_replace(array(' ', '='), '', $Text));
	if ($Text === '' || strspn($Text, TOTP_BASE32_ALPHABET) !== strlen($Text)) {
		return false;
	}

	$Bits = '';
	foreach (str_split($Text) as $Char) {
		$Bits .= str_pad(decbin(strpos(TOTP_BASE32_ALPHABET, $Char)), 5, '0', STR_PAD_LEFT);
	}

	$Result = '';
	# leftover bits (fewer than 8) are padding
	foreach (str_split($Bits, 8) as $Byte) {
		if (strlen($Byte) === 8) {
			$Result .= chr(bindec($Byte));
		}
	}

	return $Result;
}

# a new random secret, base32
function freshports_TotpNewSecret() : string {
	return freshports_TotpBase32Encode(random_bytes(TOTP_SECRET_BYTES));
}

# the time step for a unix time
function freshports_TotpStep(?int $Time = null) : int {
	return intdiv($Time ?? time(), TOTP_PERIOD);
}

#
# The code for one time step (RFC 4226 section 5.3, RFC 6238).
# $Digits and $Algorithm are there for the RFC test vectors; FreshPorts
# always uses 6 digits and SHA-1, which is what authenticator apps expect.
#
function freshports_TotpCode(string $Secret, int $Step, int $Digits = TOTP_DIGITS, string $Algorithm = 'sha1') : string {
	$Key = freshports_TotpBase32Decode($Secret);
	if ($Key === false) {
		return '';
	}

	$Hash   = hash_hmac($Algorithm, pack('J', $Step), $Key, true);
	$Offset = ord($Hash[strlen($Hash) - 1]) & 0x0F;
	$Value  = ((ord($Hash[$Offset])     & 0x7F) << 24)
	        | ((ord($Hash[$Offset + 1]) & 0xFF) << 16)
	        | ((ord($Hash[$Offset + 2]) & 0xFF) << 8)
	        |  (ord($Hash[$Offset + 3]) & 0xFF);

	return str_pad((string) ($Value % (10 ** $Digits)), $Digits, '0', STR_PAD_LEFT);
}

# what the user typed, without spaces and hyphens, upper case
function freshports_TotpNormalize(string $Input) : string {
	return strtoupper(preg_replace('/[\s-]+/', '', $Input));
}

# does this look like a TOTP code (as opposed to a recovery code)?
function freshports_TotpLooksLikeCode(string $Input) : bool {
	return preg_match('/^[0-9]{' . TOTP_DIGITS . '}$/', freshports_TotpNormalize($Input)) === 1;
}

#
# The step whose code matches, looking TOTP_WINDOW steps either side of
# $Time; null if none does.  This does not stop a code being used twice:
# freshports_TotpCheck() does that with user_totp.last_step.
#
function freshports_TotpMatchStep(string $Secret, string $Input, ?int $Time = null) : ?int {
	$Code = freshports_TotpNormalize($Input);
	if (!freshports_TotpLooksLikeCode($Code)) {
		return null;
	}

	$Now     = freshports_TotpStep($Time);
	$Matched = null;
	# check every step in the window, so a match takes no less time than a miss
	for ($Step = $Now - TOTP_WINDOW; $Step <= $Now + TOTP_WINDOW; $Step++) {
		if (hash_equals(freshports_TotpCode($Secret, $Step), $Code) && $Matched === null) {
			$Matched = $Step;
		}
	}

	return $Matched;
}

# the otpauth:// URI which authenticator apps read from the QR code
function freshports_TotpUri(string $Secret, string $Account) : string {
	$Issuer = freshports_TotpIssuer();

	return 'otpauth://totp/' . rawurlencode($Issuer) . ':' . rawurlencode($Account)
	     . '?secret=' . $Secret
	     . '&issuer=' . rawurlencode($Issuer)
	     . '&algorithm=SHA1&digits=' . TOTP_DIGITS . '&period=' . TOTP_PERIOD;
}

# the secret in groups of four, easier to type
function freshports_TotpSecretForDisplay(string $Secret) : string {
	return implode(' ', str_split($Secret, 4));
}

# a new recovery code: 80 random bits, shown as XXXX-XXXX-XXXX-XXXX
function freshports_TotpNewRecoveryCode() : string {
	return implode('-', str_split(freshports_TotpBase32Encode(random_bytes(10)), 4));
}

# does this look like a recovery code?
function freshports_TotpLooksLikeRecoveryCode(string $Input) : bool {
	return preg_match('/^[A-Z2-7]{16}$/', freshports_TotpNormalize($Input)) === 1;
}

# what is stored for a recovery code
function freshports_TotpRecoveryHash(string $Input) : string {
	return hash('sha256', freshports_TotpNormalize($Input));
}


##########################################################################
# QR code, from the graphics/php-bacon-qr-code package
##########################################################################

if (!defined('TOTP_BACON_QR_CODE_DIR')) {
	define('TOTP_BACON_QR_CODE_DIR', '/usr/local/share/pear/BaconQrCode/');
}
if (!defined('TOTP_DASPRID_ENUM_DIR')) {
	define('TOTP_DASPRID_ENUM_DIR', '/usr/local/share/pear/DASPRiD/Enum/');
}

# There is no composer autoloader for the packages, so register our own,
# the same way include/htmlify.php does for url-highlight.
function freshports_TotpQrAutoload() : bool {
	static $Available = null;
	if ($Available !== null) {
		return $Available;
	}

	$Available = is_readable(TOTP_BACON_QR_CODE_DIR . 'Writer.php') && is_readable(TOTP_DASPRID_ENUM_DIR . 'AbstractEnum.php');
	if ($Available) {
		spl_autoload_register(function ($Class) {
			foreach (array('BaconQrCode\\' => TOTP_BACON_QR_CODE_DIR, 'DASPRiD\\Enum\\' => TOTP_DASPRID_ENUM_DIR) as $Prefix => $Dir) {
				if (str_starts_with($Class, $Prefix)) {
					$File = $Dir . str_replace('\\', '/', substr($Class, strlen($Prefix))) . '.php';
					if (is_readable($File)) {
						require $File;
					}
					return;
				}
			}
		});
	}

	return $Available;
}

#
# The QR code for $Uri as inline SVG, or '' when the packages are not
# installed or rendering fails.  The page must be sent with
# Cache-Control: no-store: the QR code holds the secret.
#
function freshports_TotpQrSvg(string $Uri, int $Size = 200) : string {
	if (!freshports_TotpQrAutoload()) {
		return '';
	}

	try {
		$Renderer = new \BaconQrCode\Renderer\ImageRenderer(
			new \BaconQrCode\Renderer\RendererStyle\RendererStyle($Size),
			new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
		);
		$Svg = (new \BaconQrCode\Writer($Renderer))->writeString($Uri);
	} catch (\Throwable $e) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': QR code failed: ' . $e->getMessage());
		return '';
	}

	# inline SVG must not carry an XML declaration
	return preg_replace('/^<\?xml[^>]*\?>\s*/', '', $Svg);
}


##########################################################################
# the database
##########################################################################

# the user's user_totp row, or null
function freshports_TotpFetch($db, int $UserID) : ?array {
	$result = pg_query_params($db, 'SELECT * FROM user_totp WHERE user_id = $1', array($UserID));
	if (!$result) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
		die('something terrible has happened');
	}

	return pg_num_rows($result) ? pg_fetch_assoc($result, 0) : null;
}

# must this user type a code to log in?
function freshports_TotpEnabled($db, int $UserID) : bool {
	$Row = freshports_TotpFetch($db, $UserID);

	return $Row !== null && $Row['enabled'] === 't';
}

#
# The secret for a user setting up TOTP: the one already waiting to be
# confirmed, so a reload shows the same QR code, or a new one.  null if
# TOTP is already on.
#
# A secret older than TOTP_SETUP_SECONDS is replaced.  Otherwise someone who
# once saw this page in the user's browser would know the secret the user
# turns on months later.  The failure count stays, so starting again does not
# end a lockout.  The UPDATE checks the age itself, so of two requests at once
# only one replaces the secret, and both then show that one.
#
function freshports_TotpStartSetup($db, int $UserID) : ?string {
	$sql = 'UPDATE user_totp
	           SET secret  = $2,
	               created = now()
	         WHERE user_id = $1
	           AND NOT enabled
	           AND created < now() - make_interval(secs => $3)';
	if (!pg_query_params($db, $sql, array($UserID, freshports_TotpNewSecret(), TOTP_SETUP_SECONDS))) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
		die('something terrible has happened');
	}

	$Row = freshports_TotpFetch($db, $UserID);
	if ($Row !== null) {
		return $Row['enabled'] === 't' ? null : $Row['secret'];
	}

	$Secret = freshports_TotpNewSecret();
	$sql    = 'INSERT INTO user_totp (user_id, secret) VALUES ($1, $2) ON CONFLICT (user_id) DO NOTHING';
	if (!pg_query_params($db, $sql, array($UserID, $Secret))) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
		die('something terrible has happened');
	}

	# another request may have got there first; use whichever secret was stored
	$Row = freshports_TotpFetch($db, $UserID);

	return $Row['enabled'] === 't' ? null : $Row['secret'];
}

#
# Count an attempt before its code is looked at: false if the user is locked
# out by too many wrong codes.  A right code then sets the count back to 0
# (freshports_TotpAcceptStep(), freshports_TotpUseRecoveryCode(), or the end
# of a move), so only wrong ones stay counted.
#
# Checking the lockout and counting are one statement, so requests sent all
# at once are counted one after the other, and no more than TOTP_MAX_FAILURES
# of them get as far as the code.  Counting after the check let any number of
# them through, because each had read the count before the others wrote it.
#
function freshports_TotpClaimAttempt($db, int $UserID) : bool {
	# after a lockout has passed, start counting again
	$sql = 'UPDATE user_totp
	           SET failed_attempts = CASE WHEN last_failure < now() - make_interval(secs => $3) THEN 1 ELSE failed_attempts + 1 END,
	               last_failure    = now()
	         WHERE user_id = $1
	           AND (failed_attempts < $2 OR last_failure < now() - make_interval(secs => $3))';
	$result = pg_query_params($db, $sql, array($UserID, TOTP_MAX_FAILURES, TOTP_LOCKOUT_SECONDS));
	if (!$result) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
		die('something terrible has happened');
	}

	return pg_affected_rows($result) === 1;
}

# log a wrong code; freshports_TotpClaimAttempt() has already counted it
function freshports_TotpLogFailure(int $UserID) : void {
	syslog(LOG_NOTICE, 'TOTP: wrong code for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}

#
# Accept $Step for the user if it is later than the last step used, and
# clear the failure count.  The check and the update are one statement, so
# two requests with the same code cannot both succeed.
#
# $EnableSecret also turns TOTP on, if that is still the user's secret:
# freshports_TotpStartSetup() may have replaced it since the code was checked,
# and then the user's app has the wrong one.
#
function freshports_TotpAcceptStep($db, int $UserID, int $Step, ?string $EnableSecret = null) : bool {
	$params = array($UserID, $Step);
	if ($EnableSecret !== null) {
		$params[] = $EnableSecret;
	}

	$sql = 'UPDATE user_totp
	           SET last_step       = $2,
	               failed_attempts = 0,
	               last_failure    = NULL' .
	       ($EnableSecret !== null ? ', enabled = true, enabled_date = now()' : '') . '
	         WHERE user_id = $1
	           AND (last_step IS NULL OR last_step < $2)' .
	       ($EnableSecret !== null ? ' AND secret = $3' : '');
	$result = pg_query_params($db, $sql, $params);

	return $result && pg_affected_rows($result) === 1;
}

# use a recovery code: true if it was one of the user's and had not been used
function freshports_TotpUseRecoveryCode($db, int $UserID, string $Input) : bool {
	$sql = 'UPDATE user_totp_recovery
	           SET used = now()
	         WHERE user_id = $1
	           AND code_hash = $2
	           AND used IS NULL';
	$result = pg_query_params($db, $sql, array($UserID, freshports_TotpRecoveryHash($Input)));
	if (!$result || pg_affected_rows($result) !== 1) {
		return false;
	}

	pg_query_params($db, 'UPDATE user_totp SET failed_attempts = 0, last_failure = NULL WHERE user_id = $1', array($UserID));
	syslog(LOG_NOTICE, 'TOTP: recovery code used for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));

	return true;
}

#
# Check what a user with TOTP on typed: a code from their app, or a
# recovery code.  Returns one of the TOTP_CHECK_* values.  Wrong codes count
# towards the lockout; while locked out, even a right code is refused, so
# guessing gains nothing.
#
function freshports_TotpCheck($db, int $UserID, string $Input) : string {
	$Row = freshports_TotpFetch($db, $UserID);
	if ($Row === null || $Row['enabled'] !== 't') {
		return TOTP_CHECK_NOT_ENABLED;
	}

	if (!freshports_TotpClaimAttempt($db, $UserID)) {
		return TOTP_CHECK_LOCKED;
	}

	if (freshports_TotpLooksLikeRecoveryCode($Input)) {
		if (freshports_TotpUseRecoveryCode($db, $UserID, $Input)) {
			return TOTP_CHECK_RECOVERY;
		}
	} else {
		$Step = freshports_TotpMatchStep($Row['secret'], $Input);
		if ($Step !== null && freshports_TotpAcceptStep($db, $UserID, $Step)) {
			return TOTP_CHECK_OK;
		}
	}

	freshports_TotpLogFailure($UserID);

	return TOTP_CHECK_WRONG;
}

# the message for a TOTP_CHECK_* value which is not a success
function freshports_TotpCheckMessage(string $Result) : string {
	switch ($Result) {
		case TOTP_CHECK_LOCKED:
			return sprintf(_('Too many wrong codes. Please wait %d minutes and try again.'), intdiv(TOTP_LOCKOUT_SECONDS, 60));

		case TOTP_CHECK_NOT_ENABLED:
			return _('Two-factor authentication is not turned on for this account.');

		case TOTP_CHECK_EXPIRED:
			return _('That new key has expired, or was never made. Please start the move again. Your old authenticator app still works.');

		default:
			return _('That code is not correct. Codes change every 30 seconds, and each one can be used only once.');
	}
}

#
# Turn TOTP on: $Input must be a valid code for the secret waiting to be
# confirmed.  Returns the new recovery codes, to be shown once, or a
# TOTP_CHECK_* value which says why not.  The array is empty when the user
# already has unused recovery codes (from a passkey, #758): those stay.
#
function freshports_TotpConfirmSetup($db, int $UserID, string $Input) : array|string {
	$Row = freshports_TotpFetch($db, $UserID);
	if ($Row === null || $Row['enabled'] === 't') {
		return TOTP_CHECK_NOT_ENABLED;
	}

	if (!freshports_TotpClaimAttempt($db, $UserID)) {
		return TOTP_CHECK_LOCKED;
	}

	$Step = freshports_TotpMatchStep($Row['secret'], $Input);
	if ($Step === null) {
		freshports_TotpLogFailure($UserID);
		return TOTP_CHECK_WRONG;
	}

	pg_query($db, 'BEGIN');
	if (!freshports_TotpAcceptStep($db, $UserID, $Step, $Row['secret'])) {
		pg_query($db, 'ROLLBACK');
		return TOTP_CHECK_WRONG;
	}
	$Codes = freshports_TotpRecoveryRemaining($db, $UserID) > 0 ? array() : freshports_TotpReplaceRecoveryCodes($db, $UserID);
	pg_query($db, 'COMMIT');

	syslog(LOG_NOTICE, 'TOTP: turned on for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));

	return $Codes;
}

# delete the user's recovery codes and store new ones; returns them, to be shown once
function freshports_TotpReplaceRecoveryCodes($db, int $UserID) : array {
	pg_query_params($db, 'DELETE FROM user_totp_recovery WHERE user_id = $1', array($UserID));

	$Codes = array();
	$sql   = 'INSERT INTO user_totp_recovery (user_id, code_hash) VALUES ($1, $2)';
	while (count($Codes) < TOTP_RECOVERY_COUNT) {
		$Code = freshports_TotpNewRecoveryCode();
		if (pg_query_params($db, $sql, array($UserID, freshports_TotpRecoveryHash($Code)))) {
			$Codes[] = $Code;
		} else {
			syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
			die('something terrible has happened');
		}
	}

	return $Codes;
}

#
# Start moving TOTP to a new authenticator app.  The caller must already have
# checked a current code or a recovery code with freshports_TotpCheck().
# Returns the new secret, to be shown once, or null if TOTP is not on.
#
# A move started less than TOTP_MOVE_SECONDS ago keeps its secret and its
# start time, so a user who scanned the QR code and then typed a wrong code
# can start again without scanning again, but cannot keep a secret alive
# for ever.
#
function freshports_TotpStartMove($db, int $UserID) : ?string {
	$sql = 'UPDATE user_totp
	           SET pending_secret  = CASE WHEN pending_created > now() - make_interval(secs => $3) THEN pending_secret  ELSE $2    END,
	               pending_created = CASE WHEN pending_created > now() - make_interval(secs => $3) THEN pending_created ELSE now() END
	         WHERE user_id = $1
	           AND enabled
	     RETURNING pending_secret';
	$result = pg_query_params($db, $sql, array($UserID, freshports_TotpNewSecret(), TOTP_MOVE_SECONDS));
	if (!$result) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
		die('something terrible has happened');
	}

	return pg_num_rows($result) ? pg_fetch_result($result, 0, 0) : null;
}

#
# Finish a move: $Input must be a valid code for the pending secret.  Then
# the pending secret replaces the old one, in one statement which also
# checks the move has not expired.  Returns a TOTP_CHECK_* value.  Wrong
# codes count towards the lockout, as everywhere else.
#
function freshports_TotpConfirmMove($db, int $UserID, string $Input) : string {
	$Row = freshports_TotpFetch($db, $UserID);
	if ($Row === null || $Row['enabled'] !== 't') {
		return TOTP_CHECK_NOT_ENABLED;
	}

	# no move under way: there is no code to check, so nothing to count
	if ($Row['pending_secret'] === null) {
		return TOTP_CHECK_EXPIRED;
	}

	if (!freshports_TotpClaimAttempt($db, $UserID)) {
		return TOTP_CHECK_LOCKED;
	}

	$Step = freshports_TotpMatchStep($Row['pending_secret'], $Input);
	if ($Step === null) {
		freshports_TotpLogFailure($UserID);
		return TOTP_CHECK_WRONG;
	}

	# last_step never goes backwards: a code already used, from either app, stays used
	$sql = 'UPDATE user_totp
	           SET secret          = pending_secret,
	               pending_secret  = NULL,
	               pending_created = NULL,
	               last_step       = GREATEST(last_step, $2),
	               failed_attempts = 0,
	               last_failure    = NULL
	         WHERE user_id = $1
	           AND enabled
	           AND pending_secret = $3
	           AND pending_created > now() - make_interval(secs => $4)';
	$result = pg_query_params($db, $sql, array($UserID, $Step, $Row['pending_secret'], TOTP_MOVE_SECONDS));
	if (!$result || pg_affected_rows($result) !== 1) {
		return TOTP_CHECK_EXPIRED;
	}

	syslog(LOG_NOTICE, 'TOTP: moved to a new authenticator for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));

	return TOTP_CHECK_OK;
}

# how many recovery codes the user has left
function freshports_TotpRecoveryRemaining($db, int $UserID) : int {
	$result = pg_query_params($db, 'SELECT count(*) FROM user_totp_recovery WHERE user_id = $1 AND used IS NULL', array($UserID));

	return $result ? intval(pg_fetch_result($result, 0, 0)) : 0;
}

# turn TOTP off: the secret is deleted, and the recovery codes too unless the user has a passkey (#758)
function freshports_TotpDisable($db, int $UserID) : void {
	pg_query($db, 'BEGIN');
	pg_query_params($db, 'DELETE FROM user_totp_recovery
	                       WHERE user_id = $1
	                         AND NOT EXISTS (SELECT 1 FROM user_passkey WHERE user_id = $1)', array($UserID));
	pg_query_params($db, 'DELETE FROM user_totp          WHERE user_id = $1', array($UserID));
	pg_query($db, 'COMMIT');

	syslog(LOG_NOTICE, 'TOTP: turned off for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}


##########################################################################
# a login waiting for its code
##########################################################################

function freshports_TotpPendingSetCookie(string $Token, int $Expires) : void {
	SetCookie(TOTP_PENDING_COOKIE, $Token, array(
		'expires'  => $Expires,
		'path'     => TOTP_PENDING_PAGE,
		'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
		'httponly' => TRUE,
		# only our own pages can submit the code form with this cookie
		'samesite' => 'Strict',
	));
}

# the password was right: remember that for TOTP_PENDING_SECONDS, in a cookie
function freshports_TotpPendingCreate($db, int $UserID) : void {
	# tidy up old logins which were never finished
	pg_query($db, 'DELETE FROM user_login_pending WHERE expires < now()');

	$Token = bin2hex(random_bytes(32));
	$sql   = 'INSERT INTO user_login_pending (token, user_id, expires) VALUES ($1, $2, now() + make_interval(secs => $3))';
	if (!pg_query_params($db, $sql, array($Token, $UserID, TOTP_PENDING_SECONDS))) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
		die('something terrible has happened');
	}

	freshports_TotpPendingSetCookie($Token, time() + TOTP_PENDING_SECONDS);
}

# the user id of the login waiting for a code in this browser, or 0
function freshports_TotpPendingUser($db) : int {
	$Token = $_COOKIE[TOTP_PENDING_COOKIE] ?? '';
	if (!is_string($Token) || !preg_match('/^[0-9a-f]{64}$/', $Token)) {
		return 0;
	}

	$result = pg_query_params($db, 'SELECT user_id FROM user_login_pending WHERE token = $1 AND expires > now()', array($Token));

	return ($result && pg_num_rows($result)) ? intval(pg_fetch_result($result, 0, 0)) : 0;
}

# the login is finished, or abandoned
function freshports_TotpPendingClear($db) : void {
	$Token = $_COOKIE[TOTP_PENDING_COOKIE] ?? '';
	if (is_string($Token) && $Token !== '') {
		pg_query_params($db, 'DELETE FROM user_login_pending WHERE token = $1', array($Token));
	}

	freshports_TotpPendingSetCookie('', 1);
}
