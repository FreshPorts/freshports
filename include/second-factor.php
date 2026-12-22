<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# The second factor for logins and sensitive changes: a TOTP code (#749,
	# include/totp.php), a passkey (#758, include/passkey.php), or a recovery
	# code.  Pages ask here rather than asking TOTP or passkeys directly, so a
	# user with only passkeys, only TOTP, or both, is treated the same way.
	#
	# Recovery codes: one set per user (user_totp_recovery), whichever methods
	# they have.  The first second factor a user turns on makes them; later
	# ones keep them.  Removing the last second factor deletes them.
	#
	# Sensitive changes (changing the email address or password, deleting the
	# account, turning TOTP off, removing a passkey, making new recovery codes)
	# need one of: a TOTP code, a recovery code, or a passkey.  A passkey used
	# for that signs a challenge made for purpose 'confirm', which is no good
	# for logging in, and the reverse.
	#
	# Adding a second factor (a passkey, or turning TOTP on) is a sensitive
	# change too, once the user has one: otherwise someone with only the login
	# cookie could add their own, then use it for the changes above.  So a user
	# who has a second factor first proves it (freshports_SecondFactorUnlock()),
	# which lets them add one more within SECOND_FACTOR_UNLOCK_SECONDS.  The
	# proof is a user_webauthn_challenge row with purpose 'add-factor'; it is
	# never sent to the browser, and no challenge check accepts it.  It holds
	# for the login which gave it, not for the user's other ones: a stolen
	# login cookie must not profit from a proof the user gave elsewhere.  Adding
	# the first second factor needs no proof: there is nothing to prove.
	#

require_once(__DIR__ . '/totp.php');
require_once(__DIR__ . '/passkey.php');

# a passkey was offered for a sensitive change and did not verify
const SECOND_FACTOR_PASSKEY_FAILED  = 'passkey-failed';
# a user without TOTP typed something which is not one of their recovery codes
const SECOND_FACTOR_RECOVERY_WRONG  = 'recovery-wrong';
# nothing was typed and no passkey was used
const SECOND_FACTOR_MISSING         = 'missing';

# how long proving a second factor lets the user add another
const SECOND_FACTOR_UNLOCK_SECONDS  = 10 * 60;

# must this user give a second factor to log in?
function freshports_SecondFactorRequired($db, int $UserID) : bool {
	return freshports_TotpEnabled($db, $UserID) || freshports_PasskeyCount($db, $UserID) > 0;
}

# is the result of a check below a success?
function freshports_SecondFactorOK(string $Result) : bool {
	return $Result === TOTP_CHECK_OK || $Result === TOTP_CHECK_RECOVERY;
}

#
# Check a code the user typed: a TOTP code or a recovery code.  Returns a
# TOTP_CHECK_* value or SECOND_FACTOR_RECOVERY_WRONG.  With TOTP on, this is
# freshports_TotpCheck(), with its lockout.  Without TOTP, only recovery
# codes are possible; they are 80 random bits, so guessing needs no lockout.
#
function freshports_SecondFactorCheckCode($db, int $UserID, string $Input) : string {
	if (freshports_TotpEnabled($db, $UserID)) {
		return freshports_TotpCheck($db, $UserID, $Input);
	}

	if (freshports_PasskeyCount($db, $UserID) === 0) {
		return TOTP_CHECK_NOT_ENABLED;
	}

	if (freshports_TotpLooksLikeRecoveryCode($Input) && freshports_TotpUseRecoveryCode($db, $UserID, $Input)) {
		return TOTP_CHECK_RECOVERY;
	}

	syslog(LOG_NOTICE, 'second factor: wrong recovery code for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));

	return SECOND_FACTOR_RECOVERY_WRONG;
}

#
# Check the second factor sent with a form: the passkey filled in by
# www/javascript/passkey.js, and/or the code typed in $CodeField.  If both
# were sent and the passkey fails, the code still gets its chance: the user
# may have tried the passkey, given up on it, and typed a code instead.
# $Purpose is the challenge's purpose: 'confirm' for a sensitive change,
# 'login' for login-totp.php.  Returns a result for
# freshports_SecondFactorOK() and freshports_SecondFactorMessage().
#
function freshports_SecondFactorCheckPost($db, int $UserID, string $CodeField = 'totp_code', string $Purpose = 'confirm') : string {
	$Passkey = trim((string) ($_POST[PASSKEY_RESPONSE_FIELD] ?? ''));
	$Code    = trim((string) ($_POST[$CodeField] ?? ''));

	if ($Passkey !== '') {
		if (freshports_PasskeyVerify($db, $UserID, $Passkey, $Purpose)) {
			return TOTP_CHECK_OK;
		}
		if ($Code === '') {
			return SECOND_FACTOR_PASSKEY_FAILED;
		}
	}

	# an empty field is a forgotten field, not a wrong guess: don't count it
	if ($Code === '') {
		return SECOND_FACTOR_MISSING;
	}

	return freshports_SecondFactorCheckCode($db, $UserID, $Code);
}

# the message for a result which is not a success
function freshports_SecondFactorMessage(string $Result) : string {
	switch ($Result) {
		case SECOND_FACTOR_PASSKEY_FAILED:
			return _('That passkey could not be checked. Please try again.');

		case SECOND_FACTOR_RECOVERY_WRONG:
			return _('That is not one of your recovery codes, or it has already been used.');

		case SECOND_FACTOR_MISSING:
			return _('Please use your passkey, or type a code.');

		default:
			return freshports_TotpCheckMessage($Result);
	}
}

#
# The fields for a sensitive change: a code field when TOTP is on or the
# user has recovery codes, and a passkey button when they have passkeys.
# The page must also echo freshports_PasskeyScript() once.  '' for a user
# with no second factor.
#
# $Submit: post the form as soon as the passkey has been used.  Only for a
# form whose button does nothing more than prove it is them (the unlock
# form below).  Forms which change something leave it false, so the user
# presses that form's own button.
#
function freshports_SecondFactorFields($db, int $UserID, string $CodeField = 'totp_code', bool $Submit = false) : string {
	$Totp     = freshports_TotpEnabled($db, $UserID);
	$Passkeys = freshports_PasskeyCount($db, $UserID) > 0;
	if (!$Totp && !$Passkeys) {
		return '';
	}

	$HTML = '';
	if ($Passkeys) {
		$HTML .= freshports_PasskeyResponseField()
		       . freshports_PasskeyButton(_('Use a passkey'), 'get', '/passkey-setup.php', 'confirm-options', $Submit) . '<br>';
	}

	$Label = $Totp ? _('Authenticator code or recovery code:') : _('Or a recovery code:');
	$HTML .= '<label>' . $Label . ' <input type="text" name="' . htmlspecialchars($CodeField) . '" size="20" maxlength="24" autocomplete="one-time-code"></label>';

	return $HTML;
}

#
# A user has just turned on a second factor: make recovery codes if they have
# none left.  Returns the new codes, to be shown once, or null when their
# existing codes still work.
#
function freshports_SecondFactorEnsureRecovery($db, int $UserID) : ?array {
	if (freshports_TotpRecoveryRemaining($db, $UserID) > 0) {
		return null;
	}

	return freshports_TotpReplaceRecoveryCodes($db, $UserID);
}

#
# What a proof is stored as: a hash of the login cookie, so it is tied to this
# login, and the cookie itself is not in the table.  '' when there is no login
# cookie; nothing is stored or found for that.
#
function freshports_SecondFactorUnlockKey(int $UserID) : string {
	$Cookie = $_COOKIE[USER_COOKIE_NAME] ?? '';
	if (!is_string($Cookie) || $Cookie === '') {
		return '';
	}

	return hash('sha256', 'freshports-add-factor|' . $UserID . '|' . $Cookie);
}

#
# The user has just proved a second factor, to add another: record it, for
# this login only.  Any earlier proof is replaced, so there is at most one per
# user.
#
function freshports_SecondFactorUnlock($db, int $UserID) : void {
	$Key = freshports_SecondFactorUnlockKey($UserID);
	if ($Key === '') {
		return;
	}

	pg_query_params($db, "DELETE FROM user_webauthn_challenge WHERE user_id = $1 AND purpose = 'add-factor'", array($UserID));

	# ON CONFLICT: the form sent twice at once stores the same key twice
	$sql = "INSERT INTO user_webauthn_challenge (challenge, user_id, purpose, expires)
	        VALUES ($1, $2, 'add-factor', now() + make_interval(secs => $3))
	        ON CONFLICT (challenge) DO UPDATE SET expires = EXCLUDED.expires";
	if (!pg_query_params($db, $sql, array($Key, $UserID, SECOND_FACTOR_UNLOCK_SECONDS))) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
		die('something terrible has happened');
	}

	syslog(LOG_NOTICE, 'second factor: proved, to add another, for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}

#
# May the user add a second factor now?  Yes if they have none, or if they
# proved one, in this login, within SECOND_FACTOR_UNLOCK_SECONDS.
#
function freshports_SecondFactorUnlocked($db, int $UserID) : bool {
	if (!freshports_SecondFactorRequired($db, $UserID)) {
		return true;
	}

	$Key = freshports_SecondFactorUnlockKey($UserID);
	if ($Key === '') {
		return false;
	}

	$result = pg_query_params($db, "SELECT 1 FROM user_webauthn_challenge WHERE challenge = $2 AND user_id = $1 AND purpose = 'add-factor' AND expires > now()", array($UserID, $Key));

	return $result && pg_num_rows($result) > 0;
}

# a second factor has been added: the proof is used up
function freshports_SecondFactorUnlockUsed($db, int $UserID) : void {
	pg_query_params($db, "DELETE FROM user_webauthn_challenge WHERE user_id = $1 AND purpose = 'add-factor'", array($UserID));
}

#
# The form which asks a user to prove a second factor before adding another.
# It posts action=unlock to $Page; $CodeField is the name that page reads
# with freshports_SecondFactorCheckPost().  The page must also echo
# freshports_PasskeyScript() once.
#
# Using a passkey here posts the form at once: there is nothing else to fill
# in, and a user who used the passkey and saw no change thought it had not
# worked (dev, 2026-12-17).  $Anchor, the id of the page's section for
# adding a factor, brings the user back to that section, where the page
# shows the result and the next step.
#
function freshports_SecondFactorUnlockForm($db, int $UserID, string $Page, string $CodeField, string $Anchor = '') : string {
	$Action = $Page . ($Anchor === '' ? '' : '#' . $Anchor);

	return '<form action="' . htmlspecialchars($Action) . '" method="POST">' . freshports_CsrfField()
	     . '<input type="hidden" name="action" value="unlock">'
	     . '<p>' . _('You already have two-factor authentication. To add another way to log in, first prove it is you: use a passkey, or type a code.') . '</p>'
	     . '<p>' . freshports_SecondFactorFields($db, $UserID, $CodeField, true) . '</p>'
	     . '<p><input type="submit" value="' . htmlspecialchars(_('Continue')) . '"></p>'
	     . '</form>';
}

# a second factor has been removed: if none is left, the recovery codes go too
function freshports_SecondFactorTidyRecovery($db, int $UserID) : void {
	if (!freshports_SecondFactorRequired($db, $UserID)) {
		pg_query_params($db, 'DELETE FROM user_totp_recovery WHERE user_id = $1', array($UserID));
	}
}
