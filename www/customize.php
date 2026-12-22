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
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/page_options.php'); # needed to validate page_size
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/second-factor.php');
	
	if (IN_MAINTENANCE_MODE) {
                header('Location: /' . MAINTENANCE_PAGE, TRUE, 307);
                exit;
	}

	# Every form on this page carries the user's token, and a POST without it
	# changes nothing: see include/csrf.php.  Before, a form on another site
	# could post here with the user's login cookie.
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
		freshports_CsrfRequire();
	}

	GLOBAL $User;

	$errors          = 0;
	$AccountModified = 0;

if (IsSet($_POST['submit'])) $submit = $_POST['submit'];
$visitor = $_COOKIE[USER_COOKIE_NAME] ?? '';

// if we don't know who they are, we'll make sure they login first
// a cookie which matches no login leaves $User empty
if (empty($visitor) || empty($User->id)) {
	header('Location: /login.php');  /* Redirect browser to PHP web site */
	exit;  /* Make sure that code below does not get executed when we redirect. */
}

# include/new-user.php shows the TOTP status from $TotpEnabled and the
# passkey count from $PasskeyCount, and asks for a second factor (a code or
# a passkey) when $SecondFactor is true
$TotpEnabled  = freshports_TotpEnabled($db, intval($User->id));
$PasskeyCount = freshports_PasskeyCount($db, intval($User->id));
$SecondFactor = $TotpEnabled || $PasskeyCount > 0;

if (IsSet($submit)) {
	$Debug = 0;

	// process form

	# passed to the database as a parameter, so not escaped here
	$email         = (string) ($_POST['email'] ?? '');
	$Password      = (string) ($_POST['Password']  ?? '');
	$Password1     = (string) ($_POST['Password1'] ?? '');
	$Password2     = (string) ($_POST['Password2'] ?? '');
	$numberofdays  = pg_escape_string($db, intval($_POST['numberofdays']));
	$page_size     = pg_escape_string($db, intval($_POST['page_size']));

	# this is a checkbox
	if (IsSet($_POST['set_focus_search'])) {
		$set_focus_search = 'true';
	} else {
		$set_focus_search = 'false';
	}

	if (!is_numeric($numberofdays) || $numberofdays < 0 || $numberofdays > 9) {
		$numberofdays = 9;
	}

	$PageOptions = new ItemsPerPage();
	if (!is_numeric($page_size) || !array_key_exists($page_size, $PageOptions->Choices)) {
		$page_size = DEFAULT_NUMBER_OF_COMMITS;
	}

	if ($Debug) {
		foreach ($_REQUEST as $name => $value) {
			echo "$name = $value<br>\n";
		}
	}

	$OK = 1;

	$errors = '';

	if (!freshports_IsEmailValid($email)) {
		$errors .= _("That email address doesn't look right to me") . '<br>';
		$OK = 0;
	}
	
	# The password tests below compare with '' and use === and !==.  To PHP the
	# password "0" is false, so "if ($Password1)" let a new password of "0"
	# through without the current one, and == takes "1e3" and "1000" as equal.
	$NewPassword = $Password1 !== '' || $Password2 !== '';

	# new password supplied, but not existing password
	if ($NewPassword && $Password === '') {
		$errors .= _('If changing your password, remember to supply your existing password first.') . '<br>';
		$OK = 0;
	}

	if ($Password1 !== $Password2) {
		$errors .= _('The new password was not confirmed.  It must be entered twice.') . '<br>';
		$OK = 0;
	}

	# a new password is never set without checking the current one
	if ($OK && $NewPassword) {
		$result = getLoginDetails($db, $User->name, $Password);
		# there must be only 1 row in there.
		if (pg_num_rows($result) != 1) {
			$errors .= _('That is NOT your current password.') . '<br>';
			$OK = 0;
		}
	}

	# With two-factor authentication on (TOTP #749 or a passkey #758),
	# changing the email address or the password also needs a second factor:
	# someone with only the login cookie, or only the password, must not be
	# able to take the account.
	if ($OK && $SecondFactor && ($User->email !== $email || $NewPassword)) {
		$SecondFactorResult = freshports_SecondFactorCheckPost($db, intval($User->id), 'totp_code');
		if (!freshports_SecondFactorOK($SecondFactorResult)) {
			$errors .= _('To change your email address or password, use your passkey or type a code.') . ' '
			         . htmlspecialchars(freshports_SecondFactorMessage($SecondFactorResult)) . '<br>';
			$OK = 0;
		}
	}

	if ($OK) {
		// get the existing email in case we need to reset the bounce count
		if (IsSet($User)) {
			# Every value is a parameter.  The new password used to be written
			# into the SQL text, and that text was printed on the page when the
			# UPDATE failed.
			$params = array($email, intval($numberofdays), intval($page_size), $set_focus_search, $visitor);
			$sql = '
UPDATE users
   SET email            = $1,
       number_of_days   = $2,
       page_size        = $3,
       set_focus_search = $4';

			// if they are changing the email, reset the bouncecount.
			if ($User->email != $email) {
				$sql .= ", emailbouncecount = 0 ";
			}

			if ($NewPassword) {
				$params[] = $Password1;
				$sql .= ', password_hash = crypt($' . count($params) . ", gen_salt('" . PW_HASH_METHOD . "', " . intval(PW_HASH_COST) . '))';
			}

			$sql .= ' where users.id = (select user_id from user_cookie where cookie = $5)';

			if ($Debug) {
				echo '<pre>' . htmlentities($sql) . '</pre>';
			}

			$result = pg_query_params($db, $sql, $params);
			if ($result) {
				$AccountModified = 1;
				# whoever else had a login cookie got it with the old password
				if ($NewPassword && pg_affected_rows($result) == 1) {
					freshports_UserLogoutOthers($db, intval($User->id), $visitor);
				}
			}
		}

		if ($AccountModified == 1) {
			if ($Debug) {
				echo "I would have taken you to '' now, but debugging is on<br>\n";
			} else {
				header("Location: /");
				exit;  /* Make sure that code below does not get executed when we redirect. */
			}
		} else {
			$errors .= _('Something went terribly wrong there.') . '<br>';
			# the database's error goes to the log, not the page
			syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': account update failed for user id ' . intval($User->id) . ': ' . pg_last_error($db));
		}
	}
} else {

	$email            = $User->email;
	$numberofdays     = $User->number_of_days;
	$page_size        = $User->page_size;
	$set_focus_search = $User->set_focus_search;
}

#	echo '<br>the page size is ' . $page_size . ' : ' . $email;

	$Title = _('Customize User Account');
	freshports_Start($Title,
						$Title,
						'FreeBSD, index, applications, ports');
	echo freshports_MainTable();
?>

<TR><td class="content">
<?php echo freshports_MainContentTable(NOBORDER);

if ($errors) {
echo '<TR><td class="accent">' . _('Access Code Failed!') . '</td></TR>
<TR>
   <td class="textcontent"><p><img src="/images/warning.gif" alt="Warning"> ' . _('Some errors have occurred which must be corrected before your login can be created.') . '</p>';

echo $errors;

echo '<p>' . _('If you need help, please email postmaster@.') . '</p>
</td>
</TR>';
}
if ($AccountModified) {
echo '<TR><td class="accent">' . _('Account updated!') . '</td></TR>
   <tr><td class="textcontent">' . _('Your account details were successfully updated.') . '</td></tr>';
} else {

echo '
<TR>
<td class="accent"><span>' . _('Customize') . '</span></td>
</TR>
<TR>
<td>';

echo '<p>' . _('If you wish to change your password, first type your existing password, then your new password twice.  Otherwise, leave them all blank.') . '</p><br>';
require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');

$Customize=1;
require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/new-user.php');

echo "</td>
</TR>
";
}

?>

<tr>
<td>

<?php require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/spam-filter-information.php'); ?>

</td>
</TR>
</table>
</td>

  <td class="sidebar">
	<?php
	echo freshports_SideBar();
	?>
  </td>

</TR>
</table>

<?php
echo freshports_ShowFooter();
?>

</body>
</html>
