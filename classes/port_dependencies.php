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
}
