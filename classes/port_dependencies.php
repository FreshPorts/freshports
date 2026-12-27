<?php
	#
	# $Id: port_dependencies.php,v 1.4 2011-02-07 00:38:59 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#


// base class for port dependencies
class PortDependencies {

	var $port_id;
	var $port_id_dependent_upon;
	var $dependency_type;
	
	var $category;  // of the dependent port
	var $port;      // of the dependent port
	var $status;

	var $dbh;
	var $LocalResult;

	function __construct($dbh) {
		$this->dbh = $dbh;
	}

	function _PopulateValues($myrow) {
		$this->port_id                = $myrow['port_id'];
		$this->port_id_dependent_upon = $myrow['port_id_dependent_upon'];
		$this->dependency_type        = $myrow['dependency_type'];
		$this->category               = $myrow['category'];
		$this->port                   = $myrow['port'];
		$this->status                 = $myrow['status'];
	}

	function FetchInitialise( $PortID, $depends_type ) {
		# fetch all rows in port_dependencies with port_id = $PortID

		$Debug = 0;

		$sql = '
  SELECT port_id,
         port_id_dependent_upon,
         dependency_type,
         categories.name    AS category,
         element.name       AS port,
         ports.status       AS status
    FROM port_dependencies
         LEFT OUTER JOIN ports      ON ports.id         = port_dependencies.port_id
         LEFT OUTER JOIN categories ON categories.id    = ports.category_id
         LEFT OUTER JOIN element    ON ports.element_id = element.id
   WHERE port_id_dependent_upon = $1
     AND dependency_type        = $2
ORDER BY status, category, port ';

		if ($Debug) echo "<pre>$sql</pre>";

		$this->LocalResult = pg_query_params($this->dbh, $sql, array($PortID, $depends_type));
		if ($this->LocalResult) {
			$numrows = pg_num_rows($this->LocalResult);
			if ($numrows == 1) {
				$myrow = pg_fetch_array ($this->LocalResult);
				$this->_PopulateValues($myrow);

			}
		} else {
			echo freshports_QueryFailed($this->dbh, $sql);
		}

		return $numrows;
	}

	function FetchNth($N) {
		#
		# call FetchInitialiseTo first.
		# then call this function N times, where N is the number
		# returned by FetchInitialiseTo
		#

		$myrow = pg_fetch_array($this->LocalResult, $N);
		$this->_PopulateValues($myrow);
	}

	function FetchOptions( $PortID ) {
		#
		# The ports which require $PortID only when one of their options is
		# changed from the default (#15).  Deleted ports are left out.
		#
		# Returns an array, indexed by dependency type, of arrays of ports.
		# Each port has category, port, and options, an array of option name
		# => true if the option has to be enabled, false if disabled.
		#
		# If the query fails, that is logged, and the page goes without this
		# list, because the rest of the page does not depend on it.
		#
		$Found = array();

		$sql = "
  SELECT PDO.dependency_type,
         PDO.option_name,
         PDO.when_enabled,
         categories.name AS category,
         element.name    AS port
    FROM port_dependencies_options PDO
         JOIN ports      ON ports.id      = PDO.port_id
         JOIN categories ON categories.id = ports.category_id
         JOIN element    ON element.id    = ports.element_id
   WHERE PDO.port_id_dependent_upon = $1
     AND element.status             = 'A'
ORDER BY category, port, option_name";

		$result = @pg_query_params($this->dbh, $sql, array($PortID));
		if (!$result) {
			syslog(LOG_ERR, __FILE__ . '::' . __FUNCTION__ . ' failed: ' . pg_last_error($this->dbh));
			return $Found;
		}

		while ($myrow = pg_fetch_assoc($result)) {
			$origin = $myrow['category'] . '/' . $myrow['port'];
			$Found[$myrow['dependency_type']][$origin]['category'] = $myrow['category'];
			$Found[$myrow['dependency_type']][$origin]['port']     = $myrow['port'];
			$Found[$myrow['dependency_type']][$origin]['options'][$myrow['option_name']] = $myrow['when_enabled'] == 't';
		}

		return $Found;
	}

	function FetchArchDifferences( $PortID ) {
		#
		# The dependencies of $PortID which differ from amd64 on another
		# architecture (#752).
		#
		# Returns an array, indexed by dependency type, then by category/port,
		# then by arch: true if only that arch has the dependency, false if
		# amd64 has it and that arch does not.
		#
		$Found = array();

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
  SELECT PDA.dependency_type,
         PDA.arch,
         PDA.present,
         categories.name AS category,
         element.name    AS port
    FROM port_dependencies_arch PDA
         JOIN ports      ON ports.id      = PDA.port_id_dependent_upon
         JOIN categories ON categories.id = ports.category_id
         JOIN element    ON element.id    = ports.element_id
   WHERE PDA.port_id = $1
ORDER BY category, port, arch";

		foreach ($this->_FetchArch($sql, $PortID) as $myrow) {
			$Found[$myrow['dependency_type']][$myrow['category'] . '/' . $myrow['port']][$myrow['arch']] = $myrow['present'] == 't';
		}

		return $Found;
	}

	function FetchArchRequiredBy( $PortID ) {
		#
		# As FetchArchDifferences(), but the ports which depend upon $PortID.
		# Deleted ports are left out.
		#
		# Returns two arrays, each indexed by dependency type, then by
		# category/port.  Each port has category, port, and arches.
		#
		# only: the ports which require $PortID on those arches, and not on
		#       amd64.  A port which port_dependencies has by now is left out.
		# not:  the ports which require it on amd64, and not on those arches.
		#
		$Found = array( 'only' => array(), 'not' => array() );

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
  SELECT PDA.dependency_type,
         PDA.arch,
         PDA.present,
         categories.name AS category,
         element.name    AS port
    FROM port_dependencies_arch PDA
         JOIN ports      ON ports.id      = PDA.port_id
         JOIN categories ON categories.id = ports.category_id
         JOIN element    ON element.id    = ports.element_id
   WHERE PDA.port_id_dependent_upon = $1
     AND element.status             = 'A'
     AND NOT (PDA.present AND EXISTS (SELECT 1
                                        FROM port_dependencies PD
                                       WHERE PD.port_id                = PDA.port_id
                                         AND PD.port_id_dependent_upon = PDA.port_id_dependent_upon
                                         AND PD.dependency_type        = PDA.dependency_type))
ORDER BY category, port, arch";

		foreach ($this->_FetchArch($sql, $PortID) as $myrow) {
			$Which  = $myrow['present'] == 't' ? 'only' : 'not';
			$origin = $myrow['category'] . '/' . $myrow['port'];
			$Found[$Which][$myrow['dependency_type']][$origin]['category'] = $myrow['category'];
			$Found[$Which][$myrow['dependency_type']][$origin]['port']     = $myrow['port'];
			$Found[$Which][$myrow['dependency_type']][$origin]['arches'][] = $myrow['arch'];
		}

		return $Found;
	}

	function _FetchArch( $sql, $PortID ) {
		#
		# If the query fails, that is logged, and the page goes without this,
		# as in FetchOptions().
		#
		$result = @pg_query_params($this->dbh, $sql, array($PortID));
		if (!$result) {
			syslog(LOG_ERR, __FILE__ . '::' . __FUNCTION__ . ' failed: ' . pg_last_error($this->dbh));
			return array();
		}

		return pg_fetch_all($result);
	}

	static function ArchNotes( $Shown, $All, $Differences ) {
		#
		# Work out what to say about other architectures in the lists of
		# dependencies on the page for a port.
		#
		# $Shown:       the category/port of each dependency in each list, as
		#               shown for amd64, indexed by dependency type
		# $All:         the same, before BUILD_RUN_DEPENDS (A) was taken out of
		#               the build (B) and run (R) lists
		# $Differences: from FetchArchDifferences()
		#
		# Returns two arrays, indexed by dependency type, then by
		# category/port.  Each value is a list of arches.
		#
		# not:  what is shown, but that arch does not have
		# only: what is not shown in that list, but would be on that arch
		#
		# Rows alone are not enough.  When amd64 needs a port to build and run,
		# and an arch needs it only to build, the only rows are "not run" and
		# "not build and run".  It is missing from the build list for amd64,
		# where it was taken out, and that arch needs it there.
		#
		$Notes  = array( 'not' => array(), 'only' => array() );
		$Arches = array();
		foreach ($Differences as $Ports) {
			foreach ($Ports as $PortArches) {
				$Arches += $PortArches;
			}
		}
		ksort($Arches);

		foreach (array_keys($Arches) as $arch) {
			# everything that arch has
			$Has = array();
			foreach (array_keys($All + $Differences) as $type) {
				$Has[$type] = array_fill_keys($All[$type] ?? array(), true);
				foreach ($Differences[$type] ?? array() as $origin => $PortArches) {
					if (isset($PortArches[$arch])) {
						$Has[$type][$origin] = $PortArches[$arch];
					}
				}
				$Has[$type] = array_filter($Has[$type]);
			}

			foreach ($Has as $type => $Origins) {
				$ShownHere = array_fill_keys($Shown[$type] ?? array(), true);

				foreach (array_keys(array_diff_key($ShownHere, $Origins)) as $origin) {
					$Notes['not'][$type][$origin][] = $arch;
				}

				if ($type == 'B' || $type == 'R') {
					$Origins = array_diff_key($Origins, $Has['A'] ?? array());
				}
				foreach (array_keys(array_diff_key($Origins, $ShownHere)) as $origin) {
					$Notes['only'][$type][$origin][] = $arch;
				}
			}
		}

		return $Notes;
	}

	function FetchRecursive( $PortID ) {
		#
		# Everything $PortID depends upon: its own dependencies, their
		# dependencies, and so on (#109).  Test dependencies, and deleted
		# ports, are left out.
		#
		# Returns an array with two lists, each in order of category/port:
		#
		# installed: what is installed with the package.  Only library and
		#            runtime dependencies are followed.
		# source:    what is needed to build the port, and all of these, from
		#            source.  Every other type of dependency is followed too.
		#
		# Each port has category, port, and via: the port which brought it into
		# the list, or null when $PortID itself needs it.  When several ports
		# need it, via is one of those fewest steps away from $PortID.
		#
		# The query follows every dependency once, however many ports share it,
		# so a loop in the dependencies does no harm.  In December 2026, it took
		# 10 ms for the 520 ports of editors/libreoffice.
		#
		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
WITH RECURSIVE needed AS (
  SELECT $1::integer AS id
   UNION
  SELECT PD.port_id_dependent_upon
    FROM needed            N
    JOIN port_dependencies PD ON PD.port_id = N.id AND PD.dependency_type <> 'T'
)
  SELECT PD.port_id,
         PD.port_id_dependent_upon,
         bool_or(PD.dependency_type IN ('A', 'L', 'R')) AS installed,
         C.name AS category,
         E.name AS port
    FROM needed            N
    JOIN port_dependencies PD ON PD.port_id = N.id AND PD.dependency_type <> 'T'
    JOIN ports             P  ON P.id       = PD.port_id_dependent_upon
    JOIN categories        C  ON C.id       = P.category_id
    JOIN element           E  ON E.id       = P.element_id AND E.status = 'A'
GROUP BY PD.port_id, PD.port_id_dependent_upon, C.name, E.name
ORDER BY C.name, E.name";

		$result = pg_query_params($this->dbh, $sql, array($PortID));
		if (!$result) {
			die(freshports_QueryFailed($this->dbh, $sql));
		}

		# [port id] => the ids of the ports it needs
		$Needs = array( 'installed' => array(), 'source' => array() );
		$Ports = array();
		while ($myrow = pg_fetch_assoc($result)) {
			$From = (int) $myrow['port_id'];
			$To   = (int) $myrow['port_id_dependent_upon'];

			$Ports[$To] = array( 'category' => $myrow['category'], 'port' => $myrow['port'] );

			$Needs['source'][$From][] = $To;
			if ($myrow['installed'] == 't') {
				$Needs['installed'][$From][] = $To;
			}
		}

		$Lists = array();
		foreach ($Needs as $List => $NeededBy) {
			# Go through the ports in the order they are found, so those the
			# fewest steps away come first.  $Via doubles as the list of ports
			# already seen.
			$Via   = array( $PortID => null );
			$Queue = array( $PortID );
			for ($i = 0; $i < count($Queue); $i++) {
				foreach ($NeededBy[$Queue[$i]] ?? array() as $To) {
					if (!array_key_exists($To, $Via)) {
						$Via[$To] = $Queue[$i];
						$Queue[]  = $To;
					}
				}
			}
			unset($Via[$PortID]);

			# $Ports is in order of category/port
			$Lists[$List] = array();
			foreach ($Ports as $id => $Port) {
				if (array_key_exists($id, $Via)) {
					$Port['via']    = $Via[$id] == $PortID ? null : $Ports[$Via[$id]];
					$Lists[$List][] = $Port;
				}
			}
		}

		return $Lists;
	}
}
