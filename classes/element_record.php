<?php
	#
	# $Id: element_record.php,v 1.3 2013-04-08 12:15:34 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#


// base class used for resolving URI
class ElementRecord {

	var $dbh;
	var $id;
	var $name;
	var $type;
	var $status;
	var $iscategory;
	var $isport;
	var $element_pathname;

	function __construct($dbh) {
		$this->dbh = $dbh;
	}

	function PopulateValues($myrow) {
		$this->id               = $myrow['id'];
		$this->name             = $myrow['name'];
		$this->type             = $myrow['type'];
		$this->status           = $myrow['status'];
		$this->iscategory       = $myrow['iscategory'];
		$this->isport           = $myrow['isport'];

		$this->element_pathname	= $myrow['element_pathname'];
	}

	function FetchByName($Name, $caseSensitive = true) {
		$Debug = 0;
		
		# unset this so we can see we don't get anything.
		$this->id = null;

		if ($Debug) echo "looking for '$Name' and caseSensitive is '$caseSensitive'<br>";
		if (IsSet($Name)) {
			$this->element_pathname = $Name;
		}

		if ($caseSensitive) {
			$sql = "select * from elementGet($1)";
			if ($Debug) echo "invoking $sql<br>";
			$result = pg_query_params($this->dbh, $sql, array($Name));
		} else {
			$result = pg_query_params($this->dbh, 'select * from elementGetCaseInsensitive($1)', array($Name));
		}

		if ($result) {
			if ($Debug) echo "we got a result<br>";

			$numrows = pg_num_rows($result);
			if ($Debug) echo "we have '$numrows' rows<br>";
			if ($numrows == 0 ) {
				# nothing to do here
			}
			elseif ($numrows == 1) {
				$myrow = pg_fetch_array ($result, 0);
				$this->PopulateValues($myrow);
			} else {
				# multiple values. This happens on a case insensitive search when
				# a port was renamed by case only, e.g. graphics/OpenEXR -> graphics/openexr.
				# The deleted element remains. Use the active one, if there is only one.
				$active = array();
				while ($myrow = pg_fetch_array($result)) {
					if ($myrow['status'] == 'A') {
						$active[] = $myrow;
					}
				}
				if ($Debug) echo "we have '" . count($active) . "' active rows<br>";
				if (count($active) == 0) {
					# Every match is deleted, e.g. cad/scotch/files had
					# patch-src_Make.inc_Makefile.inc.FreeBSD (removed 2006) and
					# patch-src_Make.inc_Makefile.inc.freebsd (removed 2012).
					# Neither is current and neither is a better answer than the
					# other, so report no match: the caller gives a 404.
					return null;
				}
				if (count($active) > 1) {
					# two active elements differ only by case; the caller cannot
					# choose, and this is worth logging.
					return -1;
				}
				$this->PopulateValues($active[0]);
			}
		}

		return $this->id;
	}

	function IsPort() {
		return $this->isport == 't';
	}

	function IsCategory() {
		return $this->iscategory == 't';
	}

}
