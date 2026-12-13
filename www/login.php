<?php
   #
   # $Id: login.php,v 1.4 2010-09-17 14:37:16 dan Exp $
   #
   # Copyright (c) 1998-2026 Dan Langille
   #

   require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
   require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
   require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');

   require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
   require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/constants.php');

   require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/user.php');
   require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/second-factor.php');


if (IN_MAINTENANCE_MODE) {
   header('Location: /' . MAINTENANCE_PAGE, TRUE, 307);
   exit;
}

if (defined('NO_LOGIN')) {
   ob_start();

   header( 'Location: /' );
   ob_end_flush();
   exit;
}

$Debug = 0;

$LoginFailed = 0;
$error       = '';

if ($Debug) phpinfo();

if (IsSet($_REQUEST['LOGIN']) && IsSet($_REQUEST['UserID']) && IsSet($_REQUEST['Password'])) {
   // process form

   if ($Debug) {
      foreach ($ $_REQUEST as $name => $value) {
         echo "$name = $value<br>\n";
      }
   }

   $OK = 1;

   $UserID    = $_REQUEST['UserID'];
   $Password  = $_REQUEST['Password'];

   // test for existence of user id
   $result = getLoginDetails($db, $UserID, $Password);
   if (!pg_num_rows($result)) {
      $LoginFailed = 1;
   } else {
      $row    = pg_fetch_array($result, 0);
      $status = $row["status"];
      $insecure_hash = $row["insecure_hash"];

      if ($Debug || 0) echo "\$status = $status\n<br>\$insecure_hash = $insecure_hash\n<br>";

      // now that we have the correct password, upgrade from the insecure hash if required
      if ($insecure_hash === 't' && PW_HASH_METHOD === 'bf') {
         $sql = 'UPDATE users SET password_hash = crypt($2, gen_salt($3, $4)) WHERE lower(name) = lower($1)';
         if ($Debug || 0) {
            echo '<pre>' . htmlentities($sql) . '<pre>';
         }

         $result = pg_query_params($db, $sql, array($UserID, $Password, PW_HASH_METHOD, PW_HASH_COST)) or die(freshports_QueryFailed($db));
      }
   }

   GLOBAL $UserStatusActive;
   GLOBAL $UserStatusDisabled;
   GLOBAL $UserStatusUnconfirmed;

   if ($Debug) echo "\$UserStatusActive = '$UserStatusActive'\n<br>";

   if (!$LoginFailed) {
	   if ($status == $UserStatusActive) {
	      if ($Debug) {
	         echo "well, debug was on, so I would have taken you to '/'<br>\n";
	         echo "Cookie = $Cookie<br>\n";
	      } else {
	         # A user with two-factor authentication on (TOTP #749, or a
	         # passkey #758) is not logged in yet: the password was right, so
	         # they get a short-lived cookie which lets them give their second
	         # factor at login-totp.php, and that page logs them in.  See
	         # include/second-factor.php.
	         if (freshports_SecondFactorRequired($db, intval($row['id']))) {
	            freshports_TotpPendingCreate($db, intval($row['id']));
	            header('Location: ' . TOTP_PENDING_PAGE);
	            exit;
	         }

	         freshports_UserLoginComplete($db, intval($row['id']));

	         header("Location: /");
	         //    Make sure that code below does not get executed when we redirect.
	         exit;
	      }
	   } else {
	      if (!$LoginFailed && $status == $UserStatusDisabled) {
	         $error .= sprintf(_('Your account has been disabled.  Please contact %s'), PROBLEM_SOLVER_EMAIL_ADDRESS);
	      } else {
	         if ($status == $UserStatusUnconfirmed) {
	            $error .= _('Your account needs to be enabled by following the directions in the email we have sent to you.') . "<br>\n";
	            $error .= _('To have your activation details resent to the email address you supplied, click on the resend button') . "<br>\n";
	            $error .= '<form action="' . $_SERVER["PHP_SELF"] . '" method="POST">' . "\n";
	            $error .= '<input type="hidden" name="user" value="' . htmlentities($UserID) . '">' . "\n";
	            $error .= '<input TYPE="submit" VALUE="' . _('Resend') . '" name=resend>' . "\n";
	            $error .= '</form>' . "\n";
	         } else {
	            $error .= _("I have no idea what your account status is.");
	         }
	      }
	   }
   } # !$LoginFailed
}


if (IsSet($_REQUEST["resend"]) && IsSet($_REQUEST["user"])) {

   $UserLogin = $_REQUEST["user"];

   // get user id for that name
   $sql = 'select id from users where lower(name) = lower($1)';

   if ($Debug) {
      echo "$sql<br>\n";
   }

   $result = pg_query_params($db, $sql, array($UserLogin)) or die(freshports_QueryFailed($db));

   if (pg_num_rows($result)) {
      $row = pg_fetch_array($result,0);
      $ID  = $row["id"];
      if (freshports_UserSendToken($ID, $db)) {
         $error .= _('You should soon receive an email at the mail address you supplied. It will contain instructions to enable your account.');
      } else {
         $error .= sprintf(_("I'm sorry but I couldn't send your token.  Please contact %s."), PROBLEM_SOLVER_EMAIL_ADDRESS);
      }
   } else {
      $error .= sprintf(_("Hmmm, I know nothing about you.  That can't be right.  Please contact %s"), PROBLEM_SOLVER_EMAIL_ADDRESS);
   }
}

$Title = _('Login');
freshports_Start($Title,
                 $Title,
                 'FreeBSD, index, applications, ports');

?>

<?php echo freshports_MainTable(); ?>
 <tr>
    <td class="content">
<?php
if ($LoginFailed) {
?>

<?php echo freshports_ErrorContentTable(); ?>

<tr><td class="vtop">
<table class="fullwidth">
<tr>
   <?php echo freshports_PageBannerText(_("Login Failed!")) ?>
</tr>
<tr>
<td>
  <table class="fullwidth borderless cellpadding0">
  <tr class="vtop">
   <td><img src="/images/warning.gif" alt="Warning"></td>
   <td class="fullwidth">
  <p><?php echo _('The User ID and password you supplied could not be used to login.  This could be for one of the following reasons:'); ?></p>
 <ul>
 <li><?php echo _('The login id is incorrect'); ?>
 <li><?php echo _('The password is incorrect'); ?>
 <li><?php echo _('Both of the above'); ?>
 </ul>
 <p><?php echo _('If you need help, please email postmaster@.'); ?></p>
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
<?php echo $error ?>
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

echo freshports_PageBannerText(_("Login"));
echo '</tr>';

echo '<tr><td>';
include ($_SERVER['DOCUMENT_ROOT'] . "/../include/login.php");

echo _("Your browser must allow cookies for this login to work.");

echo "</td>";
echo"
</tr>
</table>
";

echo '<br><a href="forgotten-password.php">' . _('Forgotten your password?') . '</a>';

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
