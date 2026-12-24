<?php
	#
	# $Id: vuxml.php,v 1.10 2012-07-18 18:33:27 dan Exp $
	#
	# Copyright (c) 2004-2026 Dan Langille
	#

	# each of these is a single value; vid[]=x and the like would reach string
	# functions such as explode() and throw a TypeError, so ignore them
	foreach (array('all', 'list', 'package', 'vid', 'vuln') as $name) {
		if (IsSet($_REQUEST[$name]) && !is_string($_REQUEST[$name])) {
			unset($_REQUEST[$name], $_GET[$name], $_POST[$name]);
		}
	}

	if (IsSet($_REQUEST['all']) && strlen($_REQUEST['all'])) {
		echo "Just what do you think you're doing, Dave?";
		exit;
	}
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/bot-gate.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/cache-general.php');

	define('VUXMLURL',     'https://www.vuxml.org/freebsd/');

	# Caching - re #195
	#
	# Nothing on this page depends on who is looking at it, so the expensive
	# parts are cached: the ?list table, the ?all table, and one table row per
	# vid for ?vid / ?vuln. A request for several vids (a|b|c) is put together
	# from one entry per vid, so no cache file is named after a long list.
	#
	# Nothing removes these entries. Instead, an entry is used only if it is
	# newer than VUXML_LATEST, which vuln_latest.pl rewrites at the end of
	# every VuXML run (it is also the "last processed" time shown below).
	# Without that file there is no way to tell, so the cache is not used.
	#
	# The key becomes part of a file name as is (CacheGeneral does not clean
	# it), so callers pass only fixed keys or a vid that looks like a UUID.
	define('VUXML_CACHE_PREFIX', 'vuxml/');

	function vuxml_cache_retrieve($Key) {
		if ($Key == '' || !file_exists(VUXML_LATEST)) {
			return false;
		}

		$Cache = new CacheGeneral();
		if ($Cache->Retrieve(VUXML_CACHE_PREFIX . $Key) != 0) {
			return false;
		}

		# built in the same second as the VuXML run ended: it may hold the old data
		if ($Cache->LastModifiedGet() <= filemtime(VUXML_LATEST)) {
			return false;
		}

		return $Cache->CacheDataGet();
	}

	function vuxml_cache_add($Key, $HTML) {
		if ($Key == '' || $HTML == '' || !file_exists(VUXML_LATEST)) {
			return;
		}

		$Cache = new CacheGeneral();
		$Cache->CacheDataSet($HTML);
		$Cache->Add(VUXML_CACHE_PREFIX . $Key);
	}

	# only a vid shaped like a UUID gets a cache entry; anything else would let
	# a request choose the file name, or fill the disk with made-up vids
	function vuxml_vid_cache_key($VID) {
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $VID)) {
			return 'vid/' . $VID;
		}

		return '';
	}

	# if users must be logged in, and they aren't...  The bot gate, when configured, replaces this - re #732
	if (LOGIN_TO_VIEW_VUXML && !freshports_bot_gate_enabled() && !$User->id) {
	        # one message, twice invoked.
	        $msg = 'You must be logged in to use this feature.';
	        header('HTTP/1.1 401 ' . $msg);
	        die(_('You must be logged in to use this feature.'));
	} else {
		checkLoadBeforeProceeding();
        }

	# anyone else needs the bot gate's cookie - re #732
	freshports_bot_gate('/vuxml.php');

	if (IsSet($_REQUEST['vid'])) {
		# no SQL escaping needed: VuXML::FetchByVID() uses pg_query_params.
		# Values are HTML escaped on output.
		$vid = $_REQUEST['vid'];

		$vidArray = explode('|', $vid);
	}
	echo HTML_DOCTYPE;
?>
<html lang="<?php echo defined('FRESHPORTS_LOCALE') ? freshports_i18n_html_lang() : 'en'; ?>">
<head>
<title>FreshPorts - VuXML</title>
<meta name="robots" content="nofollow">
<?php
	# the stylesheet sets text and background colours for both light and dark mode - see issue #598
	echo freshports_HEAD_charset();
	freshports_style();
?>
</head>
<body>

<h1>FreshPorts - VuXML</h1>

<p>
<?php printf(_('This page displays %s about FreeBSD Ports.'), '<a href="' . VUXMLURL . '">' . _('vulnerability information') . '</a>'); ?>
</p>

<?php
	if (file_exists(VUXML_LATEST) && is_readable(VUXML_LATEST)) {
		echo '<p>' . sprintf(_('The VUXML data was last processed by FreshPorts on %s'), date('Y-m-d H:i:s T', filemtime(VUXML_LATEST))) . '</p>';
	} else {
		echo '<p><b> * * * ' . _('We have no information on when we last processed VUXML. This should never happen.') . ' * * * </b></p>';
	}

	if (!IsSet($_REQUEST['list'])) {
		echo '<p><a href="' . htmlspecialchars($_SERVER["PHP_SELF"]) . '?list">' . _('List all Vulnerabilities, by package') . '</a></p>';
	}

	if (!IsSet($_REQUEST['all'])) {
		echo '<p><a href="' . htmlspecialchars($_SERVER["PHP_SELF"]) . '?all">' . _('List all Vulnerabilities, by date') . '</a></p>';
	}



	if (IsSet($_REQUEST['vuln']) || IsSet($_REQUEST['vid'])) {

		require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/vuxml.php');

?>

<p>
<?php echo _('These are the vulnerabilities relating to the commit you have selected:'); ?>
</p>

<table class="cellpadding5 bordered">
<tr><th class="hleft"><b><?php echo _('VuXML ID'); ?></b></th><th class="hleft"><b><?php echo _('Description'); ?></b></th></tr>
<?php
	if (!IsSet($vidArray)) {
		$vuln = $_REQUEST['vuln'];

		$vidArray = explode('|', $vuln);
	}

	$VuXML = new VuXML($db);

	foreach($vidArray as $key => $value) {
		$CacheKey = vuxml_vid_cache_key($value);
		$HTML = vuxml_cache_retrieve($CacheKey);
		if ($HTML === false) {
			# FetchByVID() stops the page if the vid is not found, so only
			# vids that exist reach vuxml_cache_add() below
			$VuXML->FetchByVID($value);

			# $value comes straight from the request; escape it - see reflected XSS
			$URL = VUXMLURL . rawurlencode($value) . '.html';
			ob_start();
			echo '<tr><td class="vtop nowrap"><a href="' . htmlspecialchars($URL) . '">' . htmlspecialchars($value) . '</a></td><td>';
			$VuXML->display();

			echo "</td></tr>\n";
			$HTML = ob_get_clean();

			vuxml_cache_add($CacheKey, $HTML);
		}

		echo $HTML;
	}

?>

</table>
<?php
}
	if (IsSet($_REQUEST['list']) || IsSet($_REQUEST['package']) ) {

		# ?list and ?all can be asked for together, so each listing has its own function
		function vuxml_list_name_link($VID, $Name, $Count) {
			$HTML = '<tr><td>';

			$HTML .= '<a href="/vuxml.php?vid=' . htmlspecialchars(urlencode($VID)) . '">' . htmlspecialchars($Name) . '</a></td><td class="hcentered">';
			if ($Count > 1) {
				$HTML .= ' (' . $Count . ')';
			} else {
				$HTML .= '&nbsp;';
			}

			$HTML .= '</td><td class="hcentered">';
			$HTML .= '<a href="/?package=' . htmlspecialchars(urlencode($Name)) . '">' . _('port') . '</a>';
			$HTML .= '</td></tr>' . "\n";

			return $HTML;
		}



		# ?package= takes any string, so only the full list is cached
		$CacheKey = IsSet($_REQUEST['package']) ? '' : 'list';
		$HTML = vuxml_cache_retrieve($CacheKey);
		if ($HTML === false) {
			ob_start();
			$Cacheable = false;

			$params = array();
			$sql = "
SELECT V.vid,
       VN.name
  FROM vuxml_affected VA, vuxml_names VN, vuxml V
 WHERE VN.vuxml_affected_id = VA.id
   AND VA.vuxml_id          = V.id";

	   	if (IsSet($_REQUEST['package'])) {
			$sql .= "\n   AND lower(VN.name) = $1";
			# PostgreSQL rejects a parameter which is not valid UTF-8 when the
			# connection uses UTF8, as it does on production. mb_scrub() replaces
			# the bad bytes with ?, so the name matches nothing.
			$params = array(strtolower(mb_scrub($_REQUEST['package'], 'UTF-8')));
	   	}

	   	$sql .= "\nORDER BY lower(VN.name), V.vid\n";

			$result = pg_query_params($db, $sql, $params);
			if ($result) {
				$numrows = pg_num_rows($result);
				$Cacheable = $numrows > 0;

				$LastName    = '';
				$LastVID     = '';
				$Count       = 0;
				$NumPackages = 0;
				$VIDs        = array();
				echo '<table class="bordered">' . "\n";
				echo '<tr><th colspan="3">' . _('VuXML entries as processed by FreshPorts') . '</th></tr>';
				echo '<tr><td><b>';
				echo _('package');
				echo '</b></td><td class="hcentered"><b>';
				echo _('vuln count<br>[blank means (1)]');
				echo '</b></td><td class="hcentered"><b>' . _('Port(s)') . '</b></td></tr>' . "\n";
				for ($i = 0; $i < $numrows; $i++) {
					$myrow = pg_fetch_array ($result, $i);

					if (IsSet($VIDs[$myrow['vid']])) {
						$VIDs[$myrow['vid']] += 1;
					} else {
						$VIDs[$myrow['vid']] = 1;
					}
					$NumPackages += 1;
					if ($LastName == '') {
						$LastName = $myrow['name'];
					}
					if (strtolower($LastName) == strtolower($myrow['name'])) {
						if ($LastVID != '') {
							$LastVID .= '|';
						}
						$LastVID .= $myrow['vid'];
						$Count += 1;
					} else {
						echo vuxml_list_name_link($LastVID, $LastName, $Count);
						$LastName = $myrow['name'];
						$LastVID  = $myrow['vid'];
						$Count    = 1;
					}
				}
				echo vuxml_list_name_link($LastVID, $LastName, $Count);
				echo "</table>\n";

				echo '<p>' . sprintf(_('Number of packages: %d'), $NumPackages) . "<br>\n";
				echo '<p>' . sprintf(_('Number of vulns: %d'), count($VIDs)) . "<br>\n";
			} else {
				echo freshports_QueryFailed($db);
			}
			$HTML = ob_get_clean();

			if ($Cacheable) {
				vuxml_cache_add($CacheKey, $HTML);
			}
		}

		echo $HTML;

	}


	if (IsSet($_REQUEST['all'])) {
		function vuxml_all_name_link($VID, $Date, $Description, $PortArray, $IsNew) {
			$HTML = '<tr><td class="vtop nowrap">';

			$HTML .= htmlspecialchars($Date);
			if ($IsNew == 'f') {
				$HTML .= '<sup>*</sup>';
			}
			$HTML .= '</td><td class="vtop">';

			# the description is XHTML from vuxml.xml and is intentionally output as-is
			$Narrative = $Description;
			$HTML .= '<b>' . _('VuXML ID') . '</b> <span class="code">' . htmlspecialchars($VID) . '</span><br>' . $Narrative . ' <a href="' . htmlspecialchars(VUXMLURL . rawurlencode($VID) . '.html') . '">' . _('more...') . '</a>';
			$HTML .= '</td><td class="hleft vtop">';

			foreach ($PortArray as $package) {
				$HTML .= '<a href="/?package=' . htmlspecialchars(urlencode($package)) . '">' . htmlspecialchars($package) . '</a> ';
				$HTML .= '<br>';
			}


			$HTML .= '<br><a href="vuxml.php?vid=' . htmlspecialchars(urlencode($VID)) . '">' . _('more detail') . '</a></td></tr>' . "\n";

			return $HTML;
		}




		$CacheKey = 'all';
		$HTML = vuxml_cache_retrieve($CacheKey);
		if ($HTML === false) {
			ob_start();
			$Cacheable = false;

			$sql = "
SELECT V.vid,
       VN.name,
       V.description,
       coalesce(V.date_modified, V.date_entry, V.date_discovery)::date as date,
       V.date_modified IS NULL AS new
  FROM vuxml V left outer join vuxml_affected VA on VA.vuxml_id          = V.id
       left outer join vuxml_names VN on VN.vuxml_affected_id = VA.id
ORDER BY coalesce(V.date_modified, V.date_entry, V.date_discovery)::date desc, V.vid, lower(VN.name)
";

			$result = pg_query_params($db, "set client_encoding = 'ISO-8859-15'", array()) or die(freshports_QueryFailed($db));
			$result = pg_query_params($db, $sql, array());
			if ($result) {
				$numrows = pg_num_rows($result);
				$Cacheable = $numrows > 0;
				if ($numrows == 0) {
					echo '<p>' . _('no vulnerabilities found.  it looks as if the data is missing.') . '</p>';
				} else {

					$PortArray   = array();
					$LastVID     = '';
					$NumPackages = 0;
					$VIDs        = 0;
					echo '<table class="bordered cellpadding5">' . "\n";
					echo '<tr><th colspan="3">' . _('VuXML entries as processed by FreshPorts') . '</th></tr>';
					echo '<tr><td><b>' . _('Date') . '</b></td><td><b>';
					echo _('Description');
					echo '</b></td><td class="hcentered"><b>' . _('Port(s)') . '</b></td></tr>' . "\n";
					for ($i = 0; $i < $numrows; $i++) {
						$myrow = pg_fetch_array($result, $i);

						$NumPackages += 1;
						if ($LastVID == '') {
							$LastVID = $myrow['vid'];
						}

						if ($LastVID != $myrow['vid']) {
							$VIDs++;
							echo vuxml_all_name_link($LastVID, $Date, $Description, $PortArray, $IsNew);
							$PortArray = array();
							$LastVID = $myrow['vid'];
						}

						$PortArray[$myrow['name']] = $myrow['name'];
						$Description = $myrow['description'];
						$IsNew       = $myrow['new'];
						$Date        = $myrow['date'];
					}
					$VIDs++;
					echo vuxml_all_name_link($LastVID, $Date, $Description, $PortArray, $IsNew);
					echo "</table>\n";

					echo '<p>' . sprintf(_('Number of vulns/ports: %d'), $numrows) . "<br>\n";
					echo '<p>' . sprintf(_('Number of vulns: %d'), $VIDs) . "<br>\n";
					echo '<p>' . _('A date marked with <sup>*</sup> indicates an updated vuxml entry.') . "<br>\n";
				}
			}
			$HTML = ob_get_clean();

			if ($Cacheable) {
				vuxml_cache_add($CacheKey, $HTML);
			}
		}

		echo $HTML;

	}

	# This page has no freshports_ShowFooter(), which is where the other
	# pages record how long they took to compose; record it here (#177).
	if ($Statistics) $Statistics->Save();

?>

</body>
</html>