<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# The second step of logging in, for users with two-factor authentication
	# on: login.php has checked the password and set a short-lived cookie
	# (include/totp.php); here the user gives their second factor, and only
	# then gets the login cookie.  The second factor is one of:
	#   - a code from their authenticator app, if TOTP is on (#749)
	#   - a passkey, if they have one (#758): www/javascript/passkey.js asks
	#     this page for options (action passkey-options, JSON), runs
	#     navigator.credentials.get(), and posts the result here
	#   - a recovery code
	# See include/second-factor.php.
	#
	# There is no CSRF token on this form: the user is not logged in yet.
	# The pending cookie is SameSite=Strict, so a form on another site cannot
	# submit a code with it, and its path is this page only.
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/constants.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/second-factor.php');

if (IN_MAINTENANCE_MODE) {
	header('Location: /' . MAINTENANCE_PAGE, TRUE, 307);
	exit;
}

if (defined('NO_LOGIN')) {
	header('Location: /');
	exit;
}

$UserID = freshports_TotpPendingUser($db);

$IsPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

# the options for www/javascript/passkey.js, as JSON
if ($IsPost && ($_POST['action'] ?? '') === 'passkey-options') {
	if ($UserID == 0) {
		freshports_PasskeyJson(array('error' => _('Your login has expired. Please log in again.')), 403);
	}
	if (freshports_PasskeyCount($db, $UserID) === 0 || !freshports_PasskeyAutoload()) {
		freshports_PasskeyJson(array('error' => _('You have no passkeys.')), 400);
	}

	try {
		freshports_PasskeyJson(freshports_PasskeyGetOptions($db, $UserID, 'login'));
	} catch (\Throwable $e) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': passkey options failed: ' . $e->getMessage());
		freshports_PasskeyJson(array('error' => ''), 500);
	}
}

# no login waiting, or it has expired: start again
if ($UserID == 0 || IsSet($_POST['cancel'])) {
	freshports_TotpPendingClear($db);
	header('Location: /login.php');
	exit;
}

$error  = '';
$Result = null;

if ($IsPost && trim((string) ($_POST[PASSKEY_RESPONSE_FIELD] ?? '')) !== '') {
	$Result = freshports_PasskeyVerify($db, $UserID, (string) $_POST[PASSKEY_RESPONSE_FIELD], 'login') ? TOTP_CHECK_OK : SECOND_FACTOR_PASSKEY_FAILED;
} elseif ($IsPost && IsSet($_POST['code'])) {
	$Result = freshports_SecondFactorCheckCode($db, $UserID, (string) $_POST['code']);
}

if ($Result !== null) {
	if (freshports_SecondFactorOK($Result)) {
		freshports_TotpPendingClear($db);
		freshports_UserLoginComplete($db, $UserID);

		# after a recovery code, show how many are left, and how to make new ones
		if ($Result === TOTP_CHECK_RECOVERY) {
			header('Location: ' . (freshports_TotpEnabled($db, $UserID) ? '/totp-setup.php' : '/passkey-setup.php') . '?recovery-used=1');
		} else {
			header('Location: /');
		}
		exit;
	}

	$error = freshports_SecondFactorMessage($Result);
}

$Totp     = freshports_TotpEnabled($db, $UserID);
$Passkeys = freshports_PasskeyCount($db, $UserID) > 0;

# never keep this page: it is part of a login
header('Cache-Control: no-store');

$Title = _('Login');
freshports_Start($Title,
                 $Title,
                 'FreeBSD, index, applications, ports');

?>

<?php echo freshports_MainTable(); ?>
 <tr>
    <td class="content">
<?php

if ($error) {
?>
<?php echo freshports_ErrorContentTable(); ?>
<tr><td class="vtop">
<table class="fullwidth">
<tr>
    <?php echo freshports_PageBannerText(_("NOTICE")); ?>
</tr>

<tr>
<td>
  <table class="fullwidth borderless cellpadding0">
  <tr class="vtop">
   <td><img src="/images/warning.gif" alt="Warning"></td>
   <td class="fullwidth">
<?php echo htmlspecialchars($error) ?>
 </td>
 </tr>
 </table>
</td>
</tr>
</table>
</td>
</tr>
</table>
<br>
<?php
}

echo '<table class="fullwidth bordered">';
echo '<tr>';
echo freshports_PageBannerText(_('Two-factor authentication'));
echo '</tr>';

echo '<tr><td>';
?>
<?php if ($Passkeys) { ?>
<form action="<?php echo TOTP_PENDING_PAGE ?>" method="POST">
  <?php echo freshports_PasskeyResponseField(); ?>
  <p><?php echo _('Use your passkey: your security key, phone or computer, or your password manager.'); ?></p>
  <p><?php echo freshports_PasskeyButton(_('Use a passkey'), 'get', TOTP_PENDING_PAGE, 'passkey-options', true); ?></p>
  <noscript><p><?php echo _('Using a passkey needs JavaScript. You can type a recovery code instead.'); ?></p></noscript>
</form>
<?php } ?>
<form action="<?php echo TOTP_PENDING_PAGE ?>" method="POST">
<?php if ($Totp) { ?>
  <p><?php echo $Passkeys ? _('Or type the 6-digit code from your authenticator app.') : _('Type the 6-digit code from your authenticator app.'); ?></p>
<?php } else { ?>
  <p><?php echo _('Lost your passkeys? Type one of your recovery codes. Each one works only once.'); ?></p>
<?php } ?>
  <p><label><?php echo $Totp ? _('Code:') : _('Recovery code:'); ?><br>
  <input type="text" name="code" size="20" maxlength="24" autocomplete="one-time-code"<?php if (!$Passkeys) echo ' autofocus=""'; ?> required></label></p>
  <p><input type="submit" value="<?php echo _('Log in'); ?>">
     <input type="submit" name="cancel" value="<?php echo _('Cancel'); ?>" formnovalidate></p>
</form>
<?php if ($Totp) { ?>
<p><?php echo _('Lost your authenticator? Type one of your recovery codes instead. Each one works only once.'); ?></p>
<?php } ?>
<p><?php printf(_('If you have no recovery codes left, please contact %s.'), htmlspecialchars(PROBLEM_SOLVER_EMAIL_ADDRESS)); ?></p>
<?php
if ($Passkeys) {
	echo freshports_PasskeyScript();
}
echo "</td>";
echo "
</tr>
</table>
";

?>
</td>

  <td class="sidebar">
	<?php 	echo freshports_SideBar(); 	?>
  </td>

</tr>
</table>

<?php
echo freshports_ShowFooter();
?>

</body>
</html>
