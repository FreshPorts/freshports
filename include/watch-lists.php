<?php
	#
	# $Id: watch-lists.php,v 1.4 2012-09-18 20:51:39 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/watch_lists.php');

	function freshports_WatchListDDLB($dbh, $UserID, $selected = '', $size = 0, $multiple = 0, $show_active = 1) {
		# return the HTML which crates a dropdown list box.
		# optionally, select the item identified by $selected.
	
		$Debug = 0;
	
		$HTML = '<select name="wlid';
		if ($multiple) {
			$HTML .= '[]';
		}
		
		$HTML .= '" title="' . htmlspecialchars(_('Select a watch list')) . '"';
	
		if ($size) {
			$HTML .= ' size="' . $size . '"';
		}
		if ($multiple) {
			$HTML .= ' multiple';
		}
		$HTML .= ">\n";
	
		$WatchLists = new WatchLists($dbh);
		$NumRows = $WatchLists->Fetch($UserID);
	
		if ($Debug) {
			echo "$NumRows rows found!<br>";
			echo "selected = '$selected'<br>";
		}
	
		if ($NumRows) {
			for ($i = 0; $i < $NumRows; $i++) {
				$WatchList = $WatchLists->FetchNth($i);
				$HTML .= '<option value="' . htmlspecialchars($WatchList->id) . '"';
				if ($selected != '' && $WatchList->id == $selected) {
					$HTML .= ' selected';
				}
				$HTML .= '>' . htmlspecialchars($WatchList->name);
				if ($show_active && $WatchList->in_service == 't') {
					$HTML .= '*';
				}
				$HTML .= "</option>\n";
			}
		}
	
		$HTML .= '</select>';

		if (!$NumRows) {
			$HTML .= '<br><h2> ' . _('You have no watch lists.  You must <a href="watch-list-maintenance.php">create one</a>.') . '</h2>';
		}
	
		return $HTML;
	}

function freshports_WatchListCheckboxes($dbh, $UserID, $element_id, $tick_defaults = false) {
	#
	# One checkbox for each of the user's watch lists, for choosing which of
	# them should contain $element_id.  The lists which contain it now start
	# out ticked, and with $tick_defaults, the user's default lists as well.
	#
	# This used to be a list box (<select multiple>).  A plain click does not
	# deselect an entry there; it takes Ctrl-click, or Cmd-click on a Mac.  So
	# someone removing a port left its list selected, and Update put the port
	# straight back on that list.
	#
	$WatchLists = new WatchLists($dbh);
	$NumRows = $WatchLists->Fetch($UserID, $element_id);

	if ($NumRows <= 0) {
		return '<h2>' . _('You have no watch lists.  You must <a href="watch-list-maintenance.php">create one</a>.') . '</h2>';
	}

	$HTML = '';
	for ($i = 0; $i < $NumRows; $i++) {
		$WatchList = $WatchLists->FetchNth($i);
		$OnList    = $WatchList->watch_list_count > 0;
		$IsDefault = $WatchList->in_service == 't';

		$HTML .= '<label><input type="checkbox" name="wlid[]" value="' . htmlspecialchars($WatchList->id) . '"';
		if ($OnList || ($tick_defaults && $IsDefault)) {
			$HTML .= ' checked';
		}
		$HTML .= '> ' . htmlspecialchars($WatchList->name);
		if ($IsDefault) {
			$HTML .= '*';
		}
		if ($OnList) {
			$HTML .= ' +';
		}
		$HTML .= "</label><br>\n";
	}

	return $HTML;
}

function freshports_WatchListSelectGoButton($name = 'watch_list_select') {
	return '	<input type="image" name="' . $name . '" src="/images/go.gif" alt="' . htmlspecialchars(_('Go')) . '" title="' . htmlspecialchars(_('Display the selected watch list')) . '">';
}

function freshports_WatchListDDLBForm($db, $UserID, $WatchListID, $Extra = '') {
	
	$HTML = '
<form class="watchlist-selector" action="' . $_SERVER["PHP_SELF"] . '" method="POST" NAME=f>
';

	$HTML .= freshports_WatchListDDLB($db, $UserID, $WatchListID);
	$HTML .= freshports_CsrfField();

$HTML .=  '
'  . freshports_WatchListSelectGoButton() . $Extra .  '</form>
';

	return $HTML;

}

function freshports_WatchListCountDefault($dbh, $UserID) {
	$sql = "select WatchListCountDefault($1) as count";

#	echo $sql;

	$result = pg_query_params($dbh, $sql, array($UserID));
	if (!$result) {
		echo freshports_QueryFailed($dbh);
		exit;
	}

	$myrow = pg_fetch_array($result, 0);

#	echo $myrow["count"];

	return $myrow["count"];
}

function freshports_WatchListVerifyToken($dbh, $token) {
	$id = '';

	$sql = "SELECT id from watch_list where token = $1";

#	echo $sql;

	$result = pg_query_params($dbh, $sql, array($token));
	if ($result) {
		$numrows = pg_num_rows($result);
		switch ($numrows) {
			case 0:
				// nothing found, do nothing
				break;

			case 1:
				$row = pg_fetch_array($result, 0);
				$id = $row['id'];
				break;

			default:
				syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ' more than one watch list with this token ' . $token);
				header('HTTP/1.1 500 OK******');
				exit;
		}
	}

	return $id;
}

