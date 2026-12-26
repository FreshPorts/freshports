<?php
	#
	# Copyright (c) 2016-2026 Dan Langille
	#


/* base class for System Status, such as 
   * number of commits queued for processing
   * number of commits in processed directory (resets each day after archiving)
   * is commit processing enabled
   * are logins enabled
   * are we in maintenance mode
   * when each package repo was imported
   * how often each package repo is built, and how much a build changes
   * how many users last logged in on each recent day
*/

class SystemStatus {

  var $dbh;

  function __construct($dbh) {
    $this->dbh = $dbh;
  }
  
  function InMaintenanceMode() {
    return defined('IN_MAINTENANCE_MODE') && IN_MAINTENANCE_MODE;
  }

  function LoginsAreAllowed() {
    return !defined('NO_LOGIN');
  }

  function VuXMLToProcess() {
    # the vulns process_vuxml.pl selects for update: new, or with a changed checksum
    # it commits only at the end, so during a run this stays at the run's total
    $result = @pg_query_params($this->dbh, 'SELECT count(*) FROM GetListOfVulnsForUpdate()', array());
    if (!$result) {
      # e.g. www lacks SELECT on vuxml_import; leave the line off the page
      return null;
    }

    return pg_fetch_result($result, 0, 0);
  }

  function PackageImports() {
    # one row for each ABI and package set
    $result = pg_query_params($this->dbh, 'SELECT * FROM GetPackageStatus()', array());

    return $result ? pg_fetch_all($result) : array();
  }

  function PackageBuildStats() {
    # one row for each ABI and package set built in the past year
    $result = @pg_query_params($this->dbh, 'SELECT * FROM GetPackageBuildStats()', array());

    # false when the database does not have the function yet: leave the table off the page
    return $result ? pg_fetch_all($result) : array();
  }

  function LoginCounts($days) {
    # for each of the past $days days: the date, and how many users last logged in then
    $result = pg_query_params($this->dbh, 'SELECT * FROM LoginCounts($1)', array($days));

    return $result ? pg_fetch_all($result, PGSQL_NUM) : array();
  }

}
