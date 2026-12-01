<?php
	#
	# $Id: ports-ignore.php,v 1.2 2006-12-17 12:06:15 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
?>

<h1><?php echo _('FreshPorts Conflict Matches'); ?></h1>

<p><?php echo _('This page is manually generated and was last updated at:'); ?></P>

<p><?php echo _('Please look for the ports you maintain, and verify the conflicts are what you expect.  The middle column is the port you maintain. The right hand column are the conflicts.'); ?><p>

<p><?php printf(_('Please report any issues to %s'), 'dvl@FreeBSD.org'); ?></p>

<?php

# PortConflictMatches() works the matches out on each call, so this page is
# always current.  See https://github.com/FreshPorts/freshports/issues/103
$sql = "
SELECT DISTINCT P.maintainer, P.category || '/' || P.name AS port_name, f.category, f.port
  FROM ports_active P, LATERAL PortConflictMatches(P.id) AS f
 WHERE coalesce(P.conflicts, P.conflicts_build, P.conflicts_install) IS NOT NULL
 ORDER BY 1, 2, 3, 4";

$result = pg_query_params($db, $sql, array());
if (!$result) {
  die(freshports_QueryFailed($db, $sql));
}
$numrows = pg_num_rows($result);
echo '<table><tr><th>' . _('Maintainer') . '</th><th>' . _('port') . '</th><th>' . _('conflicts with') . '</th></tr>';
for ($i = 0; $i < $numrows; $i++) {
	 $myrow = pg_fetch_array($result, $i);
	 echo '<tr><td>' . $myrow['maintainer'] . '</td><td><a href="/' . $myrow['port_name'] . '">' .  $myrow['port_name'] . 
              '</a></td><td>' . _('conflicts with:') . ' <a href="/' . $myrow['category'] . '/' . $myrow['port'] . '">' . $myrow['category'] . '/' . $myrow['port'] . '</a></td></tr>';
}

echo '</table>';
