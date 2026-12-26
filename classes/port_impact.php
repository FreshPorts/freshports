<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# How many ports on head need a port, at every level (#581).
	#
	# The numbers are in port_impact, one row per port, updated daily by
	# scripts/port_impact_update.pl.
	#

class PortImpact {

	# column => the order for ties
	const SORTS = array(
		'to_run'      => 'PI.to_build DESC',
		'to_build'    => 'PI.to_run DESC',
		'direct'      => 'PI.to_run DESC',
		'watch_lists' => 'PI.to_run DESC',
	);

	const DEFAULT_SORT = 'to_run';

	var $dbh;

	function __construct($dbh) {
		$this->dbh = $dbh;
	}

	# the numbers for one port, or null
	function Fetch($PortID) {
		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
SELECT direct, to_run, to_build, watch_lists
  FROM port_impact
 WHERE port_id = $1";

		# The page for a port can do without this: no die() if it fails.
		$result = @pg_query_params($this->dbh, $sql, array($PortID));
		if (!$result) {
			syslog(LOG_ERR, __FILE__ . '::' . __FUNCTION__ . ' failed: ' . pg_last_error($this->dbh));
			return null;
		}

		return pg_fetch_assoc($result) ?: null;
	}

	# The ports with the highest $Sort first.  $Limit null: all of them.
	function FetchTop($Sort, $Limit = null) {
		if (!array_key_exists($Sort, self::SORTS)) {
			$Sort = self::DEFAULT_SORT;
		}

		# a port deleted since the last update is left out
		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
  SELECT C.name AS category,
         E.name AS port,
         P.maintainer,
         PI.direct,
         PI.to_run,
         PI.to_build,
         PI.watch_lists
    FROM port_impact PI
    JOIN ports       P ON P.id = PI.port_id
    JOIN categories  C ON C.id = P.category_id
    JOIN element     E ON E.id = P.element_id AND E.status = 'A'
ORDER BY PI." . $Sort . " DESC, " . self::SORTS[$Sort] . ", C.name, E.name
   LIMIT $1";

		$result = pg_query_params($this->dbh, $sql, array($Limit));
		if (!$result) {
			die(freshports_QueryFailed($this->dbh, $sql));
		}

		return pg_fetch_all($result) ?: array();
	}
}
