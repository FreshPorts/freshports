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
	# Turning it off, making new recovery codes, or moving to a new
	# authenticator app needs a current code (or a recovery code), so someone
	# who has only the login cookie cannot do it.
	#
	# Moving to a new app: after that code, the page shows a new secret, once.
	# It replaces the old one only when the user types a valid code from the
	# new app, so TOTP stays on throughout.  After a wrong code the new
	# secret is not shown again until the user types a current code again;
	# within TOTP_MOVE_SECONDS it is the same secret, so they need not scan
	# again.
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
	$MoveSecret = null; # the new secret for a move, shown only right after a valid code

	# the QR code and the key for $Secret, for setting up or for a move
	function freshports_TotpShowKey(string $Secret, string $Account) : void {
		$QR = freshports_TotpQrSvg(freshports_TotpUri($Secret, $Account));

		if ($QR !== '') {
			echo '<p>' . _('Scan this QR code with your authenticator app:') . '</p>';
			echo '<div class="totp-qr">' . $QR . '</div>';
			echo '<p>' . _('Or type this key into the app:') . '</p>';
		} else {
			echo '<p>' . _('Type this key into your authenticator app:') . '</p>';
		}
		echo '<p><code class="code">' . htmlspecialchars(freshports_TotpSecretForDisplay($Secret)) . '</code></p>';
		echo '<p>' . sprintf(_('It is a time-based key: %d digits, every %d seconds.'), TOTP_DIGITS, TOTP_PERIOD) . '</p>';
	}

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

		case 'move-confirm':
			$Result = freshports_TotpConfirmMove($db, $UserID, $Code);
			if ($Result === TOTP_CHECK_OK) {
				$Notice = _('Your new authenticator app is now in use. Codes from the old one no longer work, so you can remove FreshPorts from it. Your recovery codes have not changed.');
			} else {
				$Error = freshports_TotpCheckMessage($Result);
			}
			break;

		case 'move-start':
		case 'regenerate':
		case 'disable':
			$Result = freshports_TotpCheck($db, $UserID, $Code);
			if ($Result === TOTP_CHECK_OK || $Result === TOTP_CHECK_RECOVERY) {
				if ($Action === 'disable') {
					freshports_TotpDisable($db, $UserID);
					$Notice = _('Two-factor authentication is now off. You can remove FreshPorts from your authenticator app.');
				} elseif ($Action === 'move-start') {
					$MoveSecret = freshports_TotpStartMove($db, $UserID);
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

echo '<p><a href="/customize.php">' . _('Back to your account settings') . '</a></p>';

if ($Error !== '') {
	echo '<p><img src="/images/warning.gif" alt="Warning"> ' . htmlspecialchars($Error) . '</p>';
}

if ($Notice !== '') {
	echo '<p><b>' . htmlspecialchars($Notice) . '</b></p>';
}

if (IsSet($_GET['recovery-used']) && $Enabled) {
	echo '<p><b>' . _('You logged in with a recovery code. That code no longer works.') . '</b></p>';
}

# end the current section and start another, under its own banner
function freshports_TotpSection(string $Heading, string $Class = '') : void {
	echo "</td></tr>\n" . '<tr><td class="accent">' . htmlspecialchars($Heading) . "</td></tr>\n" . '<tr><td class="textcontent' . ($Class === '' ? '' : ' ' . $Class) . '">';
}

if ($NewCodes !== null) {
	freshports_TotpSection(_('Your recovery codes'));
	echo '<p>' . _('Keep these recovery codes somewhere safe, away from your authenticator. Each one lets you log in once if you lose your authenticator. This is the only time they are shown.') . '</p>';
	echo '<pre class="code">' . htmlspecialchars(implode("\n", $NewCodes)) . '</pre>';
}

$Field = '<label>' . _('Code:') . ' <input type="text" name="code" size="20" maxlength="24" autocomplete="one-time-code" required></label>';

if ($Enabled && $MoveSecret !== null) {
	freshports_TotpSection(_('Move to a new authenticator app'));
	echo '<p>' . sprintf(_('Your old app keeps working until you finish this, within %d minutes.'), intdiv(TOTP_MOVE_SECONDS, 60)) . '</p>';

	echo '<h3>' . _('1. Add FreshPorts to your new authenticator app') . '</h3>';
	freshports_TotpShowKey($MoveSecret, $User->name);

	echo '<h3>' . _('2. Type the code your new app shows') . '</h3>';
	echo '<form action="/totp-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="move-confirm">'
	   . $Field . ' <input type="submit" value="' . _('Use the new app') . '"></form>';

	echo '<p><a href="/totp-setup.php">' . _('Cancel: keep using your old app') . '</a></p>';

} elseif ($Enabled) {
	$Remaining = freshports_TotpRecoveryRemaining($db, $UserID);

	freshports_TotpSection(_('Status'), 'totp-status');
	echo '<ul>';
	echo '<li>' . _('Two-factor authentication is on for this account.') . '</li>';
	echo '<li>' . sprintf(ngettext('You have %d recovery code left.', 'You have %d recovery codes left.', $Remaining), $Remaining) . '</li>';
	echo '</ul>';

	freshports_TotpSection(_('Move to a new authenticator app'));
	echo '<p>' . _('For a new phone, or another app. Two-factor authentication stays on, and your recovery codes do not change. Type a code from your current authenticator app, or a recovery code if you no longer have it.') . '</p>';
	echo '<form action="/totp-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="move-start">'
	   . $Field . ' <input type="submit" value="' . _('Show a new key') . '"></form>';

	freshports_TotpSection(_('Make new recovery codes'));
	echo '<p>' . _('Your old recovery codes will stop working. Type a code from your authenticator app, or a recovery code.') . '</p>';
	echo '<form action="/totp-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="regenerate">'
	   . $Field . ' <input type="submit" value="' . _('Make new recovery codes') . '"></form>';

	freshports_TotpSection(_('Turn off two-factor authentication'));
	echo '<p>' . _('Type a code from your authenticator app, or a recovery code.') . '</p>';
	echo '<form action="/totp-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="disable">'
	   . $Field . ' <input type="submit" value="' . _('Turn off') . '"></form>';

} elseif (!freshports_TotpAvailable()) {
	echo '<p>' . _('Two-factor authentication is not available on this site yet.') . '</p>';

} else {
	$Secret = freshports_TotpStartSetup($db, $UserID);

	freshports_TotpSection(_('Turn on two-factor authentication'));
	echo '<p>' . _('Two-factor authentication is off. Turn it on, and each time you log in you will be asked for a code from an authenticator app on your phone or computer, as well as your password.') . '</p>';

	echo '<h3>' . _('1. Add FreshPorts to your authenticator app') . '</h3>';
	freshports_TotpShowKey($Secret, $User->name);

	echo '<h3>' . _('2. Type the code your app shows') . '</h3>';
	echo '<form action="/totp-setup.php" method="POST">' . freshports_CsrfField()
	   . '<input type="hidden" name="action" value="confirm">'
	   . $Field . ' <input type="submit" value="' . _('Turn on') . '"></form>';
}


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
