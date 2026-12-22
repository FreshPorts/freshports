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
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/cache-general.php');

	# PortConflictMatches() works out the matches for one port on each call, and
	# this page calls it for every port with conflicts: 13 to 50 seconds for
	# 2800 ports.  Nothing here depends on who is looking, so the table is kept
	# in the cache and worked out again only when it is this old.
	# See https://github.com/FreshPorts/freshports/issues/103
	const PORTS_CONFLICTS_CACHE_SECONDS = 6 * 60 * 60;
	const PORTS_CONFLICTS_CACHE_KEY     = 'ports-conflicts';

	function ports_conflicts_table($db) {
		$sql = "
SELECT DISTINCT P.maintainer, P.category || '/' || P.name AS port_name, f.category, f.port
  FROM ports_active P, LATERAL PortConflictMatches(P.id) AS f
 WHERE coalesce(P.conflicts, P.conflicts_build, P.conflicts_install) IS NOT NULL
 ORDER BY 1, 2, 3, 4";

		$result = pg_query_params($db, $sql, array());
		if (!$result) {
			die(freshports_QueryFailed($db, $sql));
		}

		$HTML = '<table><tr><th>' . _('Maintainer') . '</th><th>' . _('port') . '</th><th>' . _('conflicts with') . '</th></tr>';
		while ($myrow = pg_fetch_array($result)) {
			$HTML .= '<tr><td>' . $myrow['maintainer'] . '</td><td><a href="/' . $myrow['port_name'] . '">' .  $myrow['port_name'] .
			         '</a></td><td>' . _('conflicts with:') . ' <a href="/' . $myrow['category'] . '/' . $myrow['port'] . '">' . $myrow['category'] . '/' . $myrow['port'] . '</a></td></tr>';
		}

		return $HTML . '</table>';
	}

	# true when the cache has a table; $Fresh is set when it is new enough
	function ports_conflicts_retrieve($Cache, &$Fresh) {
		$Found = $Cache->Retrieve(PORTS_CONFLICTS_CACHE_KEY) == 0;
		$Fresh = $Found && $Cache->LastModifiedGet() > time() - PORTS_CONFLICTS_CACHE_SECONDS;

		return $Found;
	}

	# One request at a time works the table out.  Meanwhile the others get the
	# old one, or wait when there is none.  COMMIT releases the lock.
	$Cache = new CacheGeneral();
	$Fresh = false;
	$Found = ports_conflicts_retrieve($Cache, $Fresh);
	if (!$Fresh) {
		pg_query($db, 'BEGIN');
		$result = pg_query($db, "SELECT pg_try_advisory_xact_lock(hashtext('ports-conflicts.php'))");
		$Locked = $result && pg_fetch_result($result, 0, 0) === 't';
		if (!$Locked && !$Found) {
			pg_query($db, "SELECT pg_advisory_xact_lock(hashtext('ports-conflicts.php'))");
			$Locked = true;
			# whoever had the lock has most likely just stored it
			ports_conflicts_retrieve($Cache, $Fresh);
		}
		if ($Locked && !$Fresh) {
			$Cache->CacheDataSet(ports_conflicts_table($db));
			$Cache->LastModified = time();
			$Cache->Add(PORTS_CONFLICTS_CACHE_KEY);
		}
		pg_query($db, 'COMMIT');
	}
	$Table   = $Cache->CacheDataGet();
	$Updated = $Cache->LastModifiedGet();
?>

<h1><?php echo _('FreshPorts Conflict Matches'); ?></h1>

<p><?php echo _('This list was last updated at:') . ' ' . date('Y-m-d H:i:s T', $Updated); ?></p>

<p><?php echo _('Please look for the ports you maintain, and verify the conflicts are what you expect.  The middle column is the port you maintain. The right hand column are the conflicts.'); ?><p>

<p><?php printf(_('Please report any issues to %s'), 'dvl@FreeBSD.org'); ?></p>

<?php

echo $Table;
