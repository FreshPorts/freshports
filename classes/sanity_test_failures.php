<?php
	#
	# $Id: sanity_test_failures.php,v 1.3 2013-04-07 01:19:59 dan Exp $
	#
	# Copyright (c) 2003-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/constants.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit_record.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/display_commit.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/sanity_test_failure.php');

// base class for keeping statistics on page rendering issues
class SanityTestFailures {

	var $Debug = 0;
	var $dbh;
	var $MaxNumberOfPorts;

	var $Filter;
	var $WatchListAsk    = '';	// either default or ask.  the watch list to which add/remove works.
	var $UserID          = 0;
	var $DaysMarkedAsNew = 10;
	var $MessageID       = '';
	var $Limit           = 0;	// number of commits per page; 0 means all
	var $Offset          = 0;
	var $LocalResult;
	var $HTML;

	function __construct($dbh) {
		$this->dbh = $dbh;
	}

	function SetMaxNumberOfPorts($MaxNumberOfPorts) {
		$this->MaxNumberOfPorts = $MaxNumberOfPorts;
	}

	function SetDaysMarkedAsNew($DaysMarkedAsNew) {
		$this->DaysMarkedAsNew = $DaysMarkedAsNew;
	}

	function SetUserID($UserID) {
		$this->UserID = $UserID;
	}

	function SetWatchListAsk($WatchListAsk) {
		$this->WatchListAsk = $WatchListAsk;
	}

	function SetFilter($Filter) {
		$this->Filter = $Filter;
	}
	
	function SetMessageID($MessageID) {
		$this->MessageID = $MessageID;
	}

	function SetLimit($Limit) {
		$this->Limit = $Limit;
	}

	function SetOffset($Offset) {
		$this->Offset = $Offset;
	}

	function Count() {
		# the number of commits CreateHTML() can show, i.e. those which touched at least one port
		$sql = '
SELECT count(DISTINCT STF.commit_log_id) AS count
  FROM sanity_test_failures STF
 WHERE EXISTS (SELECT 1 FROM commit_log_ports CLP WHERE CLP.commit_log_id = STF.commit_log_id)';

		$result = pg_query_params($this->dbh, $sql, array());
		if (!$result) {
			die("read from database failed");
		}
		$myrow = pg_fetch_array($result);

		return intval($myrow['count']);
	}

	function CreateHTML() {
		GLOBAL	$freshports_CommitMsgMaxNumOfLinesToShow;

		#
		# Whether each port is on the user's watch lists, for the watch-list
		# icons; counted as on the port page.  SanityTestFailures() has a
		# "watch" column, but it is always 0.  This page's cache is kept per
		# user and emptied when that user changes their watch lists, see
		# www/sanity_test_failures.php and include/cache-user.php.
		# $1 is the user in each query below.
		#
		$WatchColumn = $this->UserID ? ', OnWatchList($1, S.element_id) AS onwatchlist' : '';

		if (IsSet($this->Filter)) {
			$sql = 'select * from SanityTestFailures($1, $2)';
			$params = array($this->UserID, $this->Filter);
		} else {
			# we don't need/use the value for stf_message here but a non-empty value is required
			# to get port-display to provide a link to the sanity test failure message.
			# to reduce the data set set, let's just pull back 1.
			# SanityTestFailures() already joins sanity_test_failures, so we don't join it again.
			$sql = "
SELECT S.*, 1 as stf_message$WatchColumn
  FROM SanityTestFailures($1) S";
    			$params = array($this->UserID);
		}
		
		if ($this->MessageID != '') {
			$sql .= ' WHERE message_id = $' . count($params) + 1;
			$params[] = $this->MessageID;
		} elseif ($this->Limit) {
			# page by commit, not by row, so a commit is never split across two pages.
			# PAGE picks this page's commits, then the LATERAL fetches the rows for each one.
			# OFFSET 0 stops the planner flattening the LATERAL, so it does one index lookup per commit.
			#
			# This needs SanityTestFailures() to be LANGUAGE sql, so the planner inlines it.
			# The PL/pgSQL version builds every failure on each call, i.e. once per commit here.
			#
			# GROUP BY gives PAGE one row per commit.  A commit can have more than one
			# sanity_test_failures row (nothing stops a second insert), and without it
			# such a commit took two LIMIT slots and showed its ports twice, and OFFSET
			# no longer matched Count(), which counts distinct commits.
			$params = array($this->UserID, $this->Limit, $this->Offset);
			$sql = '
SELECT S.*, 1 as stf_message' . $WatchColumn . '
  FROM (SELECT STF.commit_log_id
          FROM sanity_test_failures STF JOIN commit_log CL ON CL.id = STF.commit_log_id
         WHERE EXISTS (SELECT 1 FROM commit_log_ports CLP WHERE CLP.commit_log_id = STF.commit_log_id)
         GROUP BY STF.commit_log_id, CL.commit_date
         ORDER BY CL.commit_date DESC, STF.commit_log_id DESC
         LIMIT $2 OFFSET $3) PAGE
 CROSS JOIN LATERAL (SELECT *
                       FROM SanityTestFailures($1) S1
                      WHERE S1.commit_log_id = PAGE.commit_log_id
                     OFFSET 0) S';
		}

		# commit_log_id keeps each commit together when two commits share a commit_date
		$sql .= " ORDER BY S.commit_date_raw DESC, S.commit_log_id DESC, S.category, S.port";
		
		if ($this->Debug) echo "\n<p>sql=$sql</p>\n";

		$result = pg_query_params($this->dbh, "set client_encoding = 'ISO-8859-15'", array()) or die(freshports_QueryFailed($this->dbh));

		$result = pg_query_params($this->dbh, $sql, $params);
		if (!$result) {
            die("read from database failed");
			exit;
		}
		
		$DisplayCommit = new DisplayCommit($this->dbh, $result);
		$DisplayCommit->Debug = $this->Debug;
		
		$DisplayCommit->SetDaysMarkedAsNew($this->DaysMarkedAsNew);
		$DisplayCommit->SetUserID($this->UserID);
		$DisplayCommit->SetWatchListAsk($this->WatchListAsk);
		$DisplayCommit->SetShowWatchListStatus($WatchColumn != '');
		if ($this->MessageID == '') {
			$DisplayCommit->ShowLinkToSanityTestFailure = true;
			$DisplayCommit->HTMLAfterCommitMessage = $this->_MessagesHTML($result);
		}

		$RetVal = $DisplayCommit->CreateHTML();
		
		$this->HTML = $DisplayCommit->HTML;

		return $RetVal;

	}

	#
	# The list shows the first lines of each commit's sanity test message
	# under the commit message; the icon still links to the whole message.
	# The query above returns one row per port and does not carry the
	# message (see stf_message), so fetch the messages for this page's
	# commits here, in one query.  Returns HTML keyed by commit_log_id.
	#
	# A message shows 20 lines, and opens to at most 200; a longer one
	# ends with a link to its own page.  Only the first $MaxBytes of each
	# message are fetched: some are megabytes long (commit_log_id 683102
	# is 1.9 MB) and the list never shows more than 200 lines of them.
	#
	function _MessagesHTML($result) {
		$MaxLines     = 20;
		$MaxLinesOpen = 200;
		$MaxBytes     = 50000;
		$HTML         = array();

		if (pg_num_rows($result) == 0) {
			return $HTML;
		}

		# commit_log_id => message_id, for the link to the full message
		$MessageIDs = array();
		while ($myrow = pg_fetch_array($result)) {
			$MessageIDs[intval($myrow['commit_log_id'])] = $myrow['message_id'];
		}
		pg_result_seek($result, 0);	# DisplayCommit reads the rows by number, but leave the result as we found it

		# a commit can have more than one sanity_test_failures row; show them in the order they were saved
		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
SELECT commit_log_id,
       left(message, $2)    AS message,
       length(message) > $2 AS truncated
  FROM sanity_test_failures
 WHERE commit_log_id = ANY($1::integer[])
 ORDER BY commit_log_id, id";

		$messages = pg_query_params($this->dbh, $sql, array('{' . implode(',', array_keys($MessageIDs)) . '}', $MaxBytes));
		if (!$messages) {
			die("read from database failed");
		}

		$text      = array();
		$truncated = array();
		while ($myrow = pg_fetch_array($messages)) {
			$id = $myrow['commit_log_id'];
			$text[$id]      = isset($text[$id]) ? $text[$id] . "\n" . $myrow['message'] : $myrow['message'];
			$truncated[$id] = !empty($truncated[$id]) || $myrow['truncated'] == 't';
		}

		foreach ($text as $id => $message) {
			$FullURL = '/sanity_test_failures.php?message_id=' . urlencode($MessageIDs[$id]);
			$HTML[$id] = '<blockquote class="sanity-test-message">' . "\n"
			           . '<p class="sanity-test-heading">' . freshports_SanityTestFailure_Icon() . ' ' . _('Sanity test results:') . "</p>\n"
			           . SanityTestFailure::MessageHTML($message, $MaxLines, $MaxLinesOpen, $FullURL, $truncated[$id])
			           . "</blockquote>\n";
		}

		return $HTML;
	}
}
