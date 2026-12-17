<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# Passkeys as a second factor (#758): add, rename and remove them.  Linked
	# from customize.php.  See include/passkey.php and include/second-factor.php.
	#
	# Adding: the user names the passkey and presses the button;
	# www/javascript/passkey.js asks this page for options (action
	# register-options, JSON), runs navigator.credentials.create(), and posts
	# the result here (action register).  The first second factor a user has
	# also makes their recovery codes, shown once.
	#
	# A user who already has a second factor (TOTP or a passkey) must prove it
	# first (action unlock), and may then add one passkey within a few
	# minutes: see freshports_SecondFactorUnlock() in include/second-factor.php.
	# Without that, someone with only the login cookie could add their own
	# passkey and use it for the changes which need a second factor.
	#
	# Removing a passkey needs a second factor (a passkey, a TOTP code or a
	# recovery code), so someone who has only the login cookie cannot do it.
	# Removing the last second factor also removes the recovery codes.
	# Renaming needs nothing more than the login.
	#
	# A user without TOTP makes new recovery codes here (with a second
	# factor); a user with TOTP does it on totp-setup.php.
	#
	# This page also answers action confirm-options (JSON) for the passkey
	# button on other pages' sensitive forms: customize.php,
	# delete-account.php, totp-setup.php.
	#
	# Adding is offered only when PASSKEY_ENABLED is true in
	# constants.local.php and security/php-lbuchs-webauthn is installed.  A user
	# who already has passkeys can always rename and remove them here.
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/constants.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/second-factor.php');

	if (IN_MAINTENANCE_MODE) {
		header('Location: /' . MAINTENANCE_PAGE, TRUE, 307);
		exit;
	}

	GLOBAL $User;

	$IsPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	$Action = (string) ($_POST['action'] ?? '');

	# the JSON answers for www/javascript/passkey.js
	if ($IsPost && ($Action === 'register-options' || $Action === 'confirm-options')) {
		if (empty($User->id) || !freshports_CsrfValid()) {
			freshports_PasskeyJson(array('error' => freshports_CsrfMessage()), 403);
		}

		$UserID = intval($User->id);
		$Count  = freshports_PasskeyCount($db, $UserID);

		if ($Action === 'register-options') {
			if (!freshports_PasskeyAvailable()) {
				freshports_PasskeyJson(array('error' => _('Passkeys are not available on this site yet.')), 400);
			}
			if ($Count >= PASSKEY_MAX_PER_USER) {
				freshports_PasskeyJson(array('error' => sprintf(_('You already have %d passkeys, which is the most allowed. Remove one first.'), PASSKEY_MAX_PER_USER)), 400);
			}
			# no registration challenge without the proof: freshports_PasskeyRegister() needs one
			if (!freshports_SecondFactorUnlocked($db, $UserID)) {
				freshports_PasskeyJson(array('error' => _('Please prove it is you first, then add the passkey within 10 minutes.')), 403);
			}
		} elseif ($Count === 0 || !freshports_PasskeyAutoload()) {
			freshports_PasskeyJson(array('error' => _('You have no passkeys.')), 400);
		}

		try {
			$Options = $Action === 'register-options' ? freshports_PasskeyCreateOptions($db, $UserID, $User->name)
			                                          : freshports_PasskeyGetOptions($db, $UserID, 'confirm');
		} catch (\Throwable $e) {
			syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': passkey options failed: ' . $e->getMessage());
			freshports_PasskeyJson(array('error' => ''), 500);
		}

		freshports_PasskeyJson($Options);
	}

	# every form here carries the user's token: see include/csrf.php
	if ($IsPost) {
		freshports_CsrfRequire();
	}

	if (empty($User->id)) {
		header('Location: /login.php');
		exit;
	}

	$UserID    = intval($User->id);
	$PasskeyID = intval($_POST['passkey'] ?? 0);
	$Error     = '';
	$Notice    = '';
	# the result of proving a second factor (action unlock): shown in the
	# "Add a passkey" section, where the user carries on, not at the top
	$UnlockError  = '';
	$UnlockNotice = '';
	$NewCodes  = null;   # recovery codes to show, once

	switch ($Action) {
		case 'unlock':
			$Result = freshports_SecondFactorCheckPost($db, $UserID);
			if (freshports_SecondFactorOK($Result)) {
				freshports_SecondFactorUnlock($db, $UserID);
				$UnlockNotice = _('Thank you. You can now add a passkey, within 10 minutes.');
			} else {
				$UnlockError = freshports_SecondFactorMessage($Result);
			}
			break;

		case 'register':
			# a TOTP user, or one with a passkey already, had a second factor
			$HadSecondFactor = freshports_SecondFactorRequired($db, $UserID);
			if (!freshports_PasskeyAvailable()) {
				$Error = _('Passkeys are not available on this site yet.');
			} elseif (!freshports_SecondFactorUnlocked($db, $UserID)) {
				$Error = _('Please prove it is you first, then add the passkey within 10 minutes.');
			} else {
				$Error = freshports_PasskeyRegister($db, $UserID, (string) ($_POST[PASSKEY_RESPONSE_FIELD] ?? ''), (string) ($_POST['name'] ?? ''));
			}
			if ($Error === '') {
				freshports_SecondFactorUnlockUsed($db, $UserID);
				$Notice   = _('Your passkey has been added. From now on, you can use it when you log in, after your password.');
				# logins made before this never passed a second factor
				if (!$HadSecondFactor && freshports_UserLogoutOthers($db, $UserID, $_COOKIE[USER_COOKIE_NAME] ?? '') > 0) {
					$Notice .= ' ' . _('You have been logged out on any other browsers or devices.');
				}
				$NewCodes = freshports_SecondFactorEnsureRecovery($db, $UserID);
			}
			break;

		case 'rename':
			if (freshports_PasskeyRename($db, $UserID, $PasskeyID, (string) ($_POST['name'] ?? ''))) {
				$Notice = _('The passkey has been renamed.');
			} else {
				$Error = _('Please give the passkey a name, such as "YubiKey" or "work laptop".');
			}
			break;

		case 'regenerate':
			# refuse before checking the second factor, so it is not spent for nothing
			if (freshports_PasskeyCount($db, $UserID) === 0) {
				$Error = _('You have no passkeys.');
			} elseif (freshports_SecondFactorOK($Result = freshports_SecondFactorCheckPost($db, $UserID))) {
				$NewCodes = freshports_TotpReplaceRecoveryCodes($db, $UserID);
				$Notice   = _('Your old recovery codes no longer work. Here are your new ones.');
			} else {
				$Error = freshports_SecondFactorMessage($Result);
			}
			break;

		case 'delete':
			$Result = freshports_SecondFactorCheckPost($db, $UserID);
			if (!freshports_SecondFactorOK($Result)) {
				$Error = freshports_SecondFactorMessage($Result);
			} elseif (freshports_PasskeyDelete($db, $UserID, $PasskeyID)) {
				freshports_SecondFactorTidyRecovery($db, $UserID);
				$Notice = freshports_SecondFactorRequired($db, $UserID)
				        ? _('The passkey has been removed.')
				        : _('The passkey has been removed. You have no second factor now, so you will log in with your password alone, and your recovery codes no longer work.');
			} else {
				$Error = _('That passkey was not found.');
			}
			break;
	}

	$Passkeys = freshports_PasskeyList($db, $UserID);

	# never keep this page: it may show recovery codes
	header('Cache-Control: no-store');

	$Title = _('Passkeys');
	freshports_Start($Title,
	                 $Title,
	                 'FreeBSD, index, applications, ports');
	echo freshports_MainTable();
?>

<tr><td class="content">
<?php echo freshports_MainContentTable(NOBORDER); ?>
<tr><td class="accent"><span><?php echo htmlspecialchars($Title); ?></span></td></tr>
<tr><td class="textcontent">
<?php

echo '<p><a href="/customize.php">' . _('Back to your account settings') . '</a></p>';

if ($Error !== '') {
	echo '<p><img src="/images/warning.gif" alt="Warning"> ' . htmlspecialchars($Error) . '</p>';
}

if ($Notice !== '') {
	echo '<p><b>' . htmlspecialchars($Notice) . '</b></p>';
}

if (IsSet($_GET['recovery-used']) && $Passkeys) {
	echo '<p><b>' . _('You logged in with a recovery code. That code no longer works.') . '</b></p>';
}

echo '<p>' . _('A passkey is a security key such as a YubiKey, your phone or computer (Touch ID, Windows Hello), or a passkey saved in your password manager. Once you add one, you will be asked for it each time you log in, after your password.') . '</p>';

# end the current section and start another, under its own banner; $Id
# lets a form's action (#id) bring the user back to this section
function freshports_PasskeySection(string $Heading, string $Id = '') : void {
	echo "</td></tr>\n" . '<tr><td class="accent"' . ($Id === '' ? '' : ' id="' . htmlspecialchars($Id) . '"') . '>' . htmlspecialchars($Heading) . "</td></tr>\n" . '<tr><td class="textcontent">';
}

if ($NewCodes !== null) {
	freshports_PasskeySection(_('Your recovery codes'));
	echo '<p>' . _('Keep these recovery codes somewhere safe, away from your passkeys. Each one lets you log in once if you lose your passkeys. This is the only time they are shown.') . '</p>';
	echo '<pre class="code">' . htmlspecialchars(implode("\n", $NewCodes)) . '</pre>';
}

freshports_PasskeySection(_('Your passkeys'));
if ($Passkeys) {
	$Remaining = freshports_TotpRecoveryRemaining($db, $UserID);

	echo '<table class="bordered passkeys">';
	echo '<tr><th>' . _('Name') . '</th><th>' . _('Added (UTC)') . '</th><th>' . _('Last used (UTC)') . '</th></tr>';
	foreach ($Passkeys as $Row) {
		echo '<tr><td><form action="/passkey-setup.php" method="POST">' . freshports_CsrfField()
		   . '<input type="hidden" name="action" value="rename">'
		   . '<input type="hidden" name="passkey" value="' . intval($Row['id']) . '">'
		   . '<input type="text" name="name" size="25" maxlength="' . PASSKEY_NAME_MAX . '" required value="' . htmlspecialchars($Row['name']) . '" aria-label="' . htmlspecialchars(_('Name')) . '"> '
		   . '<input type="submit" value="' . htmlspecialchars(_('Rename')) . '"></form></td>'
		   . '<td>' . htmlspecialchars($Row['created_utc']) . '</td>'
		   . '<td>' . htmlspecialchars($Row['last_used_utc'] ?? _('never')) . '</td></tr>';
	}
	echo '</table>';

	echo '<p>' . sprintf(ngettext('You have %d recovery code left.', 'You have %d recovery codes left.', $Remaining), $Remaining);
	if (freshports_TotpEnabled($db, $UserID)) {
		echo ' <a href="/totp-setup.php">' . _('Make new recovery codes') . '</a>';
	}
	echo '</p>';
} else {
	echo '<p>' . _('You have no passkeys.') . '</p>';
}

if (!freshports_PasskeyAvailable()) {
	if (!$Passkeys) {
		echo '<p>' . _('Passkeys are not available on this site yet.') . '</p>';
	}
} elseif (count($Passkeys) < PASSKEY_MAX_PER_USER) {
	freshports_PasskeySection(_('Add a passkey'), 'add-passkey');
	if ($UnlockError !== '') {
		echo '<p><img src="/images/warning.gif" alt="Warning"> ' . htmlspecialchars($UnlockError) . '</p>';
	}
	if ($UnlockNotice !== '') {
		echo '<p><b>' . htmlspecialchars($UnlockNotice) . '</b></p>';
	}
	echo '<p>' . sprintf(_('A passkey added here works only on %s.'), '<b>' . htmlspecialchars(freshports_PasskeyRpId()) . '</b>') . '</p>';
	if (!freshports_SecondFactorRequired($db, $UserID)) {
		echo '<p>' . _('When you add your first passkey, you will also get recovery codes, for logging in if you lose it.') . '</p>';
	}
	if (!freshports_SecondFactorUnlocked($db, $UserID)) {
		echo freshports_SecondFactorUnlockForm($db, $UserID, '/passkey-setup.php', 'totp_code', 'add-passkey');
	} else {
		echo '<form action="/passkey-setup.php" method="POST">' . freshports_CsrfField()
		   . '<input type="hidden" name="action" value="register">'
		   . freshports_PasskeyResponseField()
		   . '<p><label>' . _('Name for this passkey, such as "YubiKey" or "work laptop":') . '<br>'
		   . '<input type="text" name="name" size="25" maxlength="' . PASSKEY_NAME_MAX . '" required' . ($UnlockNotice !== '' ? ' autofocus' : '') . '></label></p>'
		   . '<p>' . freshports_PasskeyButton(_('Add a passkey'), 'create', '/passkey-setup.php', 'register-options', true) . '</p>'
		   . '<noscript><p>' . _('Adding a passkey needs JavaScript.') . '</p></noscript>'
		   . '</form>';
	}
}

if ($Passkeys && !freshports_TotpEnabled($db, $UserID)) {
	freshports_PasskeySection(_('Make new recovery codes'));
	echo '<form action="/passkey-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="regenerate">'
	   . '<p>' . _('Your old recovery codes will stop working. Use a passkey, or type a recovery code.') . '</p>'
	   . '<p>' . freshports_SecondFactorFields($db, $UserID) . '</p>'
	   . '<p><input type="submit" value="' . htmlspecialchars(_('Make new recovery codes')) . '"></p>'
	   . '</form>';
}

if ($Passkeys) {
	freshports_PasskeySection(_('Remove a passkey'));
	echo '<form action="/passkey-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="delete">'
	   . '<p><label>' . _('Passkey:') . ' <select name="passkey">';
	foreach ($Passkeys as $Row) {
		echo '<option value="' . intval($Row['id']) . '">' . htmlspecialchars($Row['name']) . '</option>';
	}
	echo '</select></label></p>'
	   . '<p>' . _('To prove it is you, use a passkey, or type a code.') . '</p>'
	   . '<p>' . freshports_SecondFactorFields($db, $UserID) . '</p>'
	   . '<p><input type="submit" value="' . htmlspecialchars(_('Remove')) . '"></p>'
	   . '</form>';
}

echo freshports_PasskeyScript();

?>
</td></tr>
</table>
</td>

  <td class="sidebar">
	<?php echo freshports_SideBar(); ?>
  </td>

</tr>
</table>

<?php
echo freshports_ShowFooter();
?>

</body>
</html>
