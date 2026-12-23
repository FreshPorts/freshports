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

	# Nothing here depends on who is looking, so the table is kept in the cache
	# and worked out again only when it is this old.
	# See https://github.com/FreshPorts/freshports/issues/103
	const PORTS_CONFLICTS_CACHE_SECONDS = 6 * 60 * 60;
	const PORTS_CONFLICTS_CACHE_KEY     = 'ports-conflicts';

	# Which ports does each port conflict with?  The same answer as calling
	# PortConflictMatches() (see database-schema) for every port, which took 13
	# to 90 seconds: it runs one query for each of the thousands of entries.
	#
	# An entry can match only the names which start with the same text as the
	# entry does, up to its first special character: py3*-foo needs only the
	# names starting with py3.  With the names sorted, those are next to each
	# other, so each entry is tested against a few names, not all of them.
	#
	# $Ports: a list of arrays with package_name, package_name_version (both can
	#         be null) and entries, the port's CONFLICTS* values in one string.
	# $Regex: [entry] => the entry as a regex, from glob_to_regex().
	#
	# Returns [index in $Ports] => list of indexes in $Ports.  Ports without a
	# match are absent.
	function ports_conflicts_matches(array $Ports, array $Regex) : array {
		$PortsByName = array();
		foreach ($Ports as $i => $Port) {
			foreach (array($Port['package_name'], $Port['package_name_version']) as $Name) {
				if ($Name !== null) {
					$PortsByName[$Name][] = $i;
				}
			}
		}
		ksort($PortsByName, SORT_STRING);
		# PHP turns an array key such as '2048' into an integer
		$Names = array_map('strval', array_keys($PortsByName));
		$Count = count($Names);

		$MatchesByEntry = array();
		foreach ($Regex as $Entry => $EntryRegex) {
			$Entry   = (string) $Entry;
			$Pattern = '/^(' . $EntryRegex . ')$/D';
			if (@preg_match($Pattern, '') === false) {
				syslog(LOG_WARNING, __FILE__ . '::' . __FUNCTION__ . ' skipping ' . $Entry . ', not a valid pattern');
				continue;
			}

			$Start = substr($Entry, 0, strcspn($Entry, '*?[\\'));

			# find the first name which is not before $Start
			$Low  = 0;
			$High = $Count;
			while ($Low < $High) {
				$Middle = intdiv($Low + $High, 2);
				if (strcmp($Names[$Middle], $Start) < 0) {
					$Low = $Middle + 1;
				} else {
					$High = $Middle;
				}
			}

			$Found = array();
			for ($n = $Low; $n < $Count && str_starts_with($Names[$n], $Start); $n++) {
				if (preg_match($Pattern, $Names[$n])) {
					foreach ($PortsByName[$Names[$n]] as $i) {
						$Found[$i] = true;
					}
				}
			}
			$MatchesByEntry[$Entry] = $Found;
		}

		$Matches = array();
		foreach ($Ports as $i => $Port) {
			$Found = array();
			foreach (preg_split('/\s+/', $Port['entries'], -1, PREG_SPLIT_NO_EMPTY) as $Entry) {
				$Found += $MatchesByEntry[$Entry] ?? array();
			}
			# a port does not conflict with itself
			unset($Found[$i]);
			if ($Found) {
				$Matches[$i] = array_keys($Found);
			}
		}

		return $Matches;
	}

	function ports_conflicts_table($db) {
		# conflict_order puts the last column in order
		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
SELECT maintainer, category, name, package_name,
       package_name || '-' || version                                AS package_name_version,
       concat_ws(' ', conflicts, conflicts_build, conflicts_install) AS entries,
       row_number() OVER (ORDER BY category::text, name::text)       AS conflict_order
  FROM ports_active
 ORDER BY maintainer, category || '/' || name";

		$result = pg_query_params($db, $sql, array());
		if (!$result) {
			die(freshports_QueryFailed($db, $sql));
		}
		$Ports = pg_fetch_all($result);

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
SELECT entry, glob_to_regex(entry) AS regex
  FROM (SELECT DISTINCT I.entry
          FROM ports_active P,
               regexp_split_to_table(concat_ws(' ', P.conflicts, P.conflicts_build, P.conflicts_install), '\\s+') AS I(entry)
         WHERE I.entry <> '') AS E";

		$result = pg_query_params($db, $sql, array());
		if (!$result) {
			die(freshports_QueryFailed($db, $sql));
		}
		$Regex = array_column(pg_fetch_all($result), 'regex', 'entry');

		$HTML = '<table><tr><th>' . _('Maintainer') . '</th><th>' . _('port') . '</th><th>' . _('conflicts with') . '</th></tr>';
		foreach (ports_conflicts_matches($Ports, $Regex) as $i => $Found) {
			$Port     = $Ports[$i];
			$PortName = $Port['category'] . '/' . $Port['name'];
			usort($Found, fn($a, $b) => $Ports[$a]['conflict_order'] <=> $Ports[$b]['conflict_order']);
			foreach ($Found as $f) {
				$Conflict = $Ports[$f]['category'] . '/' . $Ports[$f]['name'];
				$HTML .= '<tr><td>' . $Port['maintainer'] . '</td><td><a href="/' . $PortName . '">' . $PortName .
				         '</a></td><td>' . _('conflicts with:') . ' <a href="/' . $Conflict . '">' . $Conflict . '</a></td></tr>';
			}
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
