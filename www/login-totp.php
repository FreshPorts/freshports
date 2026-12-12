<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# The second step of logging in, for users with two-factor authentication
	# on (#749): login.php has checked the password and set a short-lived
	# cookie (include/totp.php); here the user types the code from their
	# authenticator app, or a recovery code, and only then gets the login
	# cookie.
	#
	# There is no CSRF token on this form: the user is not logged in yet.
	# The pending cookie is SameSite=Strict, so a form on another site cannot
	# submit a code with it.
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/constants.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/totp.php');

if (IN_MAINTENANCE_MODE) {
	header('Location: /' . MAINTENANCE_PAGE, TRUE, 307);
	exit;
}

if (defined('NO_LOGIN')) {
	header('Location: /');
	exit;
}

$UserID = freshports_TotpPendingUser($db);

# no login waiting, or it has expired: start again
if ($UserID == 0 || IsSet($_POST['cancel'])) {
	freshports_TotpPendingClear($db);
	header('Location: /login.php');
	exit;
}

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && IsSet($_POST['code'])) {
	$Result = freshports_TotpCheck($db, $UserID, (string) $_POST['code']);

	if ($Result === TOTP_CHECK_OK || $Result === TOTP_CHECK_RECOVERY) {
		freshports_TotpPendingClear($db);
		freshports_UserLoginComplete($db, $UserID);

		# after a recovery code, show how many are left, and how to make new ones
		header('Location: ' . ($Result === TOTP_CHECK_RECOVERY ? '/totp-setup.php?recovery-used=1' : '/'));
		exit;
	}

	$error = freshports_TotpCheckMessage($Result);
}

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
<form action="<?php echo TOTP_PENDING_PAGE ?>" method="POST">
  <p><?php echo _('Type the 6-digit code from your authenticator app.'); ?></p>
  <p><label><?php echo _('Code:'); ?><br>
  <input type="text" name="code" size="20" maxlength="24" autocomplete="one-time-code" autofocus="" required></label></p>
  <p><input type="submit" value="<?php echo _('Log in'); ?>">
     <input type="submit" name="cancel" value="<?php echo _('Cancel'); ?>" formnovalidate></p>
</form>
<p><?php echo _('Lost your authenticator? Type one of your recovery codes instead. Each one works only once.'); ?></p>
<p><?php printf(_('If you have no recovery codes left, please contact %s.'), htmlspecialchars(PROBLEM_SOLVER_EMAIL_ADDRESS)); ?></p>
<?php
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
