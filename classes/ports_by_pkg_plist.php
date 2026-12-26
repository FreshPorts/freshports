<?php
	#
	# $Id: commits_by_committer.php,v 1.4 2010-07-11 18:23:26 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#


	require_once($_SERVER['DOCUMENT_ROOT'] . "/../classes/ports.php");
	require_once($_SERVER['DOCUMENT_ROOT'] . "/../include/constants.php");

// base class for fetching commits by a particular committer
class PortsByPkgPlist extends Port {

	var $Query;
	var $PortStatus = PORT_STATUS_ACTIVE;
	var $Limit  = 0;
	var $Offset = 0;

	var $LocalResult = null;
	
	const WITH_CLAUSE = 'WITH short_list AS MATERIALIZED (
    SELECT
        DISTINCT port_id
    FROM
        generate_plist
    WHERE
        textsearchable_index_col  @@ websearch_to_tsquery(\'english\', $1)
     OR textsearchable_index_col2 @@ websearch_to_tsquery(\'english\', $1)
     OR textsearchable_index_col3 @@ websearch_to_tsquery(\'english\', $1)
)';

	function __construct($dbh) {
		parent::__construct($dbh);
	}
	
	function PkgPlistSet($Query) {
		$this->Query = $Query;
	}

	function IncludeDeletedPorts($IncludeDeletedPorts = false) {
		if ($IncludeDeletedPorts) {
			$this->PortStatus = PORT_STATUS_DELETED;
			if (parent::getDebug()) echo 'deleted';
		} else {
			$this->PortStatus = PORT_STATUS_ACTIVE;
			if (parent::getDebug()) echo 'active';
		}
	}

	function GetQueryCount($Branch = BRANCH_HEAD) {
		$count = 0;
		
		# The conditions are those of FetchPorts(), so the total agrees with what is shown.
		$sql = $this::WITH_CLAUSE . 'select count(*) as count from short_list, ports P, element E, element_pathname EP WHERE P.id = short_list.port_id
   AND P.element_id = EP.element_id and EP.pathname like \'' . pg_escape_string($this->dbh, $this->GetBranchPath($Branch)) . '/%\' and P.element_id = E.id
   AND EXISTS (SELECT 1
                 FROM commit_log_branches CLB
                 JOIN system_branch       SB ON SB.id = CLB.branch_id
                WHERE CLB.commit_log_id = P.last_commit_id
                  AND SB.branch_name    = $2)';
		if ($this->PortStatus == PORT_STATUS_ACTIVE) {
			# restrict this to active ports only
			$sql .= " AND E.status = 'A'" ;
		}
		if ($this->getDebug()) echo "<br>sql is <br>$sql<br>";
		if ($this->getDebug()) "query is '" . htmlentities($this->Query) . "'";
		$result = pg_query_params($this->dbh, $sql, array($this->Query, $Branch));
		if ($result) {
			$myrow = pg_fetch_array($result);
			$count = $myrow['count'];
		} else {
			syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($this->dbh));
			die('SQL ERROR');
		}

		return $count;
	}

	function FetchPorts($UserID = null, $sqlOrderBy = null, $Branch = BRANCH_HEAD) {
		# but yeah, it's not really ports we are fetching.
	

		$sqlFrom = "
       FROM short_list, ports P
       LEFT OUTER JOIN ports_vulnerable    PV  ON PV.port_id       = P.id
       LEFT OUTER JOIN commit_log          CL  ON P.last_commit_id = CL.id
       LEFT OUTER JOIN repo                R   ON CL.repo_id       = R.id
       LEFT OUTER JOIN commit_log_branches CLB ON CL.id            = CLB.commit_log_id
                  JOIN system_branch       SB  ON SB.branch_name   = '" . pg_escape_string($this->dbh, $Branch) . "'
                                               AND SB.id            = CLB.branch_id,
       element_pathname EP,
       categories C, element E ";


		$sqlWatchListFrom = '';
		# $User is not defined in here; the caller passes the user's id.  Without a
		# logged-in user there is no watch list, and every port shows the Add icon.
		$UserID         = intval($UserID);
		$sqlExtraFields = ",\n         NULL AS onwatchlist";
		if ($UserID) {
			$sqlExtraFields = ",\n         onwatchlist";
			$sqlWatchListFrom .= "
      LEFT OUTER JOIN
 (SELECT element_id as wle_element_id, COUNT(watch_list_id) as onwatchlist
    FROM watch_list JOIN watch_list_element
        ON watch_list.id      = watch_list_element.watch_list_id
       AND watch_list.user_id = $UserID
       AND watch_list.in_service
  GROUP BY wle_element_id) AS TEMP
       ON TEMP.wle_element_id = E.id";
		}
			
		$sqlWhere =  "
 WHERE P.id = short_list.port_id
   AND P.element_id = EP.element_id and EP.pathname like '" . pg_escape_string($this->dbh, $this->GetBranchPath($Branch)) . "/%'
   AND P.category_id  = C.id
   AND P.element_id   = E.id " ;

		if ($this->PortStatus == PORT_STATUS_ACTIVE) {
			# restrict this to active ports only
			$sqlWhere .= " AND E.status = 'A'" ;
		}

   		# the CTE (Common Table Expression) exists because the LIMIT would hit performance
		$sql = "WITH t as (" . $this::WITH_CLAUSE . SEARCH_SELECT_FIELD . $sqlExtraFields . $sqlFrom . $sqlWatchListFrom . 
			$sqlWhere . ") SELECT  * from t " . $sqlOrderBy;

		$sql = $this::WITH_CLAUSE . SEARCH_SELECT_FIELD . $sqlExtraFields . $sqlFrom . $sqlWatchListFrom . 
			$sqlWhere . $sqlOrderBy;

	
		if ($this->Limit) {
			$sql .= " LIMIT " . $this->Limit;
		}
		
		if ($this->Offset) {
			$sql .= " OFFSET " . $this->Offset;
		}

		if (parent::getDebug()) echo '<pre>' . $sql . '</pre>';
		$this->LocalResult = pg_query_params($this->dbh, $sql, array($this->Query));
		if ($this->LocalResult) {
			$numrows = pg_num_rows($this->LocalResult);
			if (parent::getDebug()) echo "That would give us $numrows rows";
		} else {
			$numrows = -1;
			echo freshports_QueryFailed($this->dbh, $sql);
		}

		return $numrows;
	}

	function SetLimit($Limit) {
		$this->Limit = $Limit;
	}
	
	function SetOffset($Offset) {
		$this->Offset = $Offset;
	}

}
