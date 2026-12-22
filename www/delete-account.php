<?php
	#
	# $Id: customize.php,v 1.3 2008-08-06 13:36:16 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/constants.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/htmlify.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/second-factor.php');

	if (IN_MAINTENANCE_MODE) {
                header('Location: /' . MAINTENANCE_PAGE, TRUE, 307);
                exit;
	}

	# The form on this page carries the user's token, and a POST without it
	# changes nothing: see include/csrf.php.  Before, a form on another site
	# could post here with the user's login cookie and delete the account.
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
		freshports_CsrfRequire();
	}

	GLOBAL $User;

	$errors          = 0;
	$AccountModified = 0;
	$deleted         = 0;

# Only a POST deletes, so only a POST (which has passed the token check
# above) may set submit.
$submit = $_POST['submit'] ?? '';

// if we don't know who they are, we'll make sure they login first
// a cookie which matches no login leaves $User->id at 0
if (empty($User->id)) {
	header('Location: /login.php');  /* Redirect browser to PHP web site */
	exit;  /* Make sure that code below does not get executed when we redirect. */
}

$SecondFactor = freshports_SecondFactorRequired($db, intval($User->id));

if ($submit) {
    #phpinfo();
    $Debug = 0;

    // process form
    syslog(LOG_ERR, 'into '. __FILE__);

	$confirmation = (string) ($_POST['confirmation'] ?? '');

	# with two-factor authentication on (TOTP #749 or a passkey #758),
	# deleting also needs a second factor.  It is checked only once the typed
	# name is right, because checking uses it up: a recovery code works once,
	# and must not be lost to a typing error in the other field.
	$Confirmed          = $confirmation === (string) $User->name;
	$SecondFactorResult = $Confirmed && $SecondFactor ? freshports_SecondFactorCheckPost($db, intval($User->id), 'totp_code') : TOTP_CHECK_OK;

	if ($Confirmed && !freshports_SecondFactorOK($SecondFactorResult)) {
		$errors = htmlspecialchars(freshports_SecondFactorMessage($SecondFactorResult));
	} elseif ($Confirmed) {
		$result = pg_exec($db, "BEGIN");
        
		// Delete from the user table. The database will take care of the rest
		$sql = "SELECT DeleteUser($1)";
		$result = pg_query_params($db, $sql, array($User->id));
		if ($result) {
			$numrows = pg_affected_rows($result);
			if ($numrows == 1) {
				pg_exec($db, "COMMIT");
				# clear the cookie so they don't get "Your user details were not found. You have been logged out. Please return to the home page."
				freshports_CookieClear();
				$deleted = 1;
			} else {
				pg_exec($db, "ROLLBACK");
				$errors = _('I really tried to delete your account. I failed. Sorry.');
				syslog(LOG_ERR, 'attempted to delete user failed ' . $User->name . ' failed when trying to delete ' . $numrows . ' rows.');
            }
        } else {
            pg_exec($db, "ROLLBACK");

            syslog(LOG_ERR, 'attempt to delete user failed ' . $User->name . ' failed with error ' . pg_last_error($db));
            $errors = _('I could not delete that account. Sorry.');
        }
	} else {
        syslog(LOG_ERR, 'confirmation did not match: "' . $confirmation . '" != "' . $User->name . '"');
        $errors = _('The confirmation was not correct.');
    }
}

#	echo '<br>the page size is ' . $page_size . ' : ' . $email;

	freshports_Start(_('Delete User Account'),
						'freshports - new ports, applications',
						'FreeBSD, index, applications, ports');
?>

<table class="fullwidth borderless">
<tr><td class="content">
<table class="fullwidth borderless">
  <tr>
    <td style="height: 20px"><?php


if ($errors) {
echo '<table class="fullwidth borderless">
<tr>
<td>
<table class="fullwidth borderless">
<tr class="accent"><td><b>' . _('Delete Failed!') . '</b></td>
</tr>
<tr>
<td>
  <table class="fullwidth borderless cellpadding3">
  <tr class="vtop">
   <td><img src="/images/warning.gif" alt="Warning"></td>
   <td class="fullwidth">
  <p>' . _('The delete failed.') . '</p>';

echo $errors;

echo '<p>' . _('If you need help, please email postmaster@.') . '</p>
 </td>
 </tr>
 </table>
</td>
</tr>
</table>
</td>
</tr>
</table>
<br>';
}  // if ($errors)

echo '<table class="fullwidth borderless">
<tr>
<td class="vtop">
<table class="fullwidth borderless">
<tr>
<td class="accent"><BIG>' . _('Delete account') . '</BIG></td>
</tr>
<tr>
<td>';


if ($deleted) {
    ?>
    <br><h2><?php echo _('Your account has been deleted.'); ?></h2>
    <p><?php echo _('Please click <a href="/">here</a> to return to the home page.'); ?></p>
    <?php
} else {
echo '<p>' . sprintf(_('To delete your account, please enter your account name and click on %s.'), '<i>' . _('Delete Account') . '</i>') . '</p><br>';

require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');

?>
<form action="<?php echo $_SERVER["PHP_SELF"] ?>" method="POST" NAME=f>
<?php echo freshports_CsrfField(); ?>
<table class="borderless">
          <tr>
            <td class="vtop">
               <p><?php printf(_('The account name is: %s'), htmlentities($User->name)); ?><p>
               <?php echo _('User Name:'); ?> <INPUT SIZE="15" NAME="confirmation" VALUE="">
<?php if ($SecondFactor) { ?>
               <br><br>
               <?php echo freshports_SecondFactorFields($db, intval($User->id), 'totp_code') . freshports_PasskeyScript(); ?>
<?php } ?>
            </td>
        </tr>
        <tr>
            <td>
                <br>
                <h2><?php echo _('There is no undo for this'); ?></h2>
                <INPUT TYPE="submit" VALUE="<?php echo _('Delete Account'); ?>" NAME="submit">
            </td>
        </tr>
  
    </table>
</FORM>

<?php
} // if ($deleted)
echo "</td>
</tr>
</table>
</td>
</tr>
</table>";

?>
</td>
</table>
</td>

  <td class="sidebar">
	<?php
	echo freshports_SideBar();
	?>
  </td>

</tr>
</table>

<?php
echo freshports_ShowFooter();
?>

</body>
</html>
