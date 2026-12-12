<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# Turn two-factor authentication (TOTP, #749) on or off, and make new
	# recovery codes.  Linked from customize.php.  See include/totp.php.
	#
	# Turning it on: this page stores a new secret (not yet in use) and shows
	# it as a QR code and as text.  The user adds it to their authenticator
	# app and types the code the app shows.  Only a valid code turns TOTP on;
	# the page then shows the recovery codes, once.
	#
	# Turning it off, or making new recovery codes, needs a current code (or a
	# recovery code), so someone who has only the login cookie cannot do it.
	#
	# Setting up is offered only when TOTP_ENABLED is true in
	# constants.local.php.  A user who already has TOTP on can always use
	# this page to turn it off or make new recovery codes.
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/constants.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/totp.php');

	if (IN_MAINTENANCE_MODE) {
		header('Location: /' . MAINTENANCE_PAGE, TRUE, 307);
		exit;
	}

	# every form here carries the user's token: see include/csrf.php
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
		freshports_CsrfRequire();
	}

	GLOBAL $User;

	if (empty($User->id)) {
		header('Location: /login.php');
		exit;
	}

	$UserID  = intval($User->id);
	$Action  = (string) ($_POST['action'] ?? '');
	$Code    = (string) ($_POST['code']   ?? '');
	$Error   = '';
	$Notice  = '';
	$NewCodes = null;   # recovery codes to show, once

	switch ($Action) {
		case 'confirm':
			$Result = freshports_TotpConfirmSetup($db, $UserID, $Code);
			if (is_array($Result)) {
				$NewCodes = $Result;
				$Notice   = _('Two-factor authentication is now on. From now on, you will be asked for a code each time you log in.');
			} else {
				$Error = freshports_TotpCheckMessage($Result);
			}
			break;

		case 'regenerate':
		case 'disable':
			$Result = freshports_TotpCheck($db, $UserID, $Code);
			if ($Result === TOTP_CHECK_OK || $Result === TOTP_CHECK_RECOVERY) {
				if ($Action === 'disable') {
					freshports_TotpDisable($db, $UserID);
					$Notice = _('Two-factor authentication is now off. You can remove FreshPorts from your authenticator app.');
				} else {
					$NewCodes = freshports_TotpReplaceRecoveryCodes($db, $UserID);
					$Notice   = _('Your old recovery codes no longer work. Here are your new ones.');
				}
			} else {
				$Error = freshports_TotpCheckMessage($Result);
			}
			break;
	}

	$Enabled = freshports_TotpEnabled($db, $UserID);

	# the secret is on this page: never keep a copy anywhere
	header('Cache-Control: no-store');

	$Title = _('Two-factor authentication');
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

if ($Error !== '') {
	echo '<p><img src="/images/warning.gif" alt="Warning"> ' . htmlspecialchars($Error) . '</p>';
}

if ($Notice !== '') {
	echo '<p><b>' . htmlspecialchars($Notice) . '</b></p>';
}

if (IsSet($_GET['recovery-used']) && $Enabled) {
	echo '<p><b>' . _('You logged in with a recovery code. That code no longer works.') . '</b></p>';
}

if ($NewCodes !== null) {
	echo '<p>' . _('Keep these recovery codes somewhere safe, away from your authenticator. Each one lets you log in once if you lose your authenticator. This is the only time they are shown.') . '</p>';
	echo '<pre class="code">' . htmlspecialchars(implode("\n", $NewCodes)) . '</pre>';
}

$Field = '<label>' . _('Code:') . ' <input type="text" name="code" size="20" maxlength="24" autocomplete="one-time-code" required></label>';

if ($Enabled) {
	$Remaining = freshports_TotpRecoveryRemaining($db, $UserID);

	echo '<p>' . _('Two-factor authentication is on for this account.') . '</p>';
	echo '<p>' . sprintf(ngettext('You have %d recovery code left.', 'You have %d recovery codes left.', $Remaining), $Remaining) . '</p>';

	echo '<h3>' . _('Make new recovery codes') . '</h3>';
	echo '<p>' . _('Your old recovery codes will stop working. Type a code from your authenticator app, or a recovery code.') . '</p>';
	echo '<form action="/totp-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="regenerate">'
	   . $Field . ' <input type="submit" value="' . _('Make new recovery codes') . '"></form>';

	echo '<h3>' . _('Turn off two-factor authentication') . '</h3>';
	echo '<p>' . _('Type a code from your authenticator app, or a recovery code.') . '</p>';
	echo '<form action="/totp-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="disable">'
	   . $Field . ' <input type="submit" value="' . _('Turn off') . '"></form>';

} elseif (!freshports_TotpAvailable()) {
	echo '<p>' . _('Two-factor authentication is not available on this site yet.') . '</p>';

} else {
	$Secret = freshports_TotpStartSetup($db, $UserID);
	$Uri    = freshports_TotpUri($Secret, $User->name);
	$QR     = freshports_TotpQrSvg($Uri);

	echo '<p>' . _('Two-factor authentication is off. Turn it on, and each time you log in you will be asked for a code from an authenticator app on your phone or computer, as well as your password.') . '</p>';

	echo '<h3>' . _('1. Add FreshPorts to your authenticator app') . '</h3>';
	if ($QR !== '') {
		echo '<p>' . _('Scan this QR code with your authenticator app:') . '</p>';
		echo '<div class="totp-qr">' . $QR . '</div>';
		echo '<p>' . _('Or type this key into the app:') . '</p>';
	} else {
		echo '<p>' . _('Type this key into your authenticator app:') . '</p>';
	}
	echo '<p><code class="code">' . htmlspecialchars(freshports_TotpSecretForDisplay($Secret)) . '</code></p>';
	echo '<p>' . sprintf(_('It is a time-based key: %d digits, every %d seconds.'), TOTP_DIGITS, TOTP_PERIOD) . '</p>';

	echo '<h3>' . _('2. Type the code your app shows') . '</h3>';
	echo '<form action="/totp-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="confirm">'
	   . $Field . ' <input type="submit" value="' . _('Turn on') . '"></form>';
}

echo '<p><a href="/customize.php">' . _('Back to your account settings') . '</a></p>';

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
