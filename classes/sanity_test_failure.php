<?php
	#
	# $Id: sanity_test_failure.php,v 1.2 2006-12-17 11:37:21 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#


// base class for a single sanity test failure
class SanityTestFailure {

	var $id;
	var $commit_log_id;
	var $message;
	
	var $dbh;

	function __construct($dbh) {
		$this->dbh = $dbh;
	}

	function _PopulateValues($myrow) {
		$this->id		= $myrow['id'];
		$this->commit_log_id	= $myrow['commit_log_id'];
		$this->message		= $myrow['message'];
	}
	
	#
	# The sanity test failure for one commit.  A commit can have several rows;
	# their messages are joined, in the order they were saved, as the list of
	# failures does (_MessagesHTML() in sanity_test_failures.php).  id and
	# commit_log_id are those of the first row.
	#
	function FetchByMessageID($message_id) {
		$Debug = 0;
		$id    = -1;

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
SELECT STF.id,
       STF.commit_log_id,
       STF.message
  FROM sanity_test_failures STF, commit_log CL
 WHERE CL.message_id     = $1
   AND STF.commit_log_id = CL.id
 ORDER BY STF.id";
   
		$result = pg_query_params($this->dbh, $sql, array($message_id));
		if ($result) {
			$numrows = pg_num_rows($result);
			if ($numrows >= 1) {
				if ($Debug) echo "fetched by ID succeeded<br>k";
				$myrow = pg_fetch_array ($result);
				$this->_PopulateValues($myrow);
				while ($myrow = pg_fetch_array($result)) {
					$this->message .= "\n" . $myrow['message'];
				}
				$id = $this->id;
			} else {
				die(__CLASS__ . ':' . __FUNCTION__ . " got $numrows rows at line " . __LINE__);
			}
		} else {
			echo freshports_QueryFailed($this->dbh, $sql);
		}

		return $id;
	}

	#
	# Returns a sanity test message as HTML, escaped for display.
	# With $MaxLines > 0, only that many lines are shown, followed by a
	# <details> element holding the whole message.  When the visitor opens
	# it, CSS hides the shortened copy, so the message reads as one block
	# instead of being split at line $MaxLines (see .sanity-test-short in
	# freshports.css).  The list of failures on sanity_test_failures.php
	# uses 20; the page for one commit shows it all.
	#
	# With $MaxLinesOpen > 0, at most that many lines are included at all.
	# A message cut short there, or one the caller says is $Truncated
	# (fetched only in part), ends with a link to $FullURL, the page that
	# shows the whole message.  Some messages are megabytes long (e.g.
	# commit_log_id 683102, 1.9 MB), too much to put in a list page.
	#
	static function MessageHTML($message, $MaxLines = 0, $MaxLinesOpen = 0, $FullURL = '', $Truncated = false) {
		$lines = explode("\n", rtrim(str_replace("\r", '', $message ?? '')));

		if ($MaxLinesOpen > 0 && count($lines) > $MaxLinesOpen) {
			$lines     = array_slice($lines, 0, $MaxLinesOpen);
			$Truncated = true;
		}

		$TruncatedHTML = '';
		if ($Truncated && $FullURL != '') {
			$TruncatedHTML = '<p class="sanity-test-truncated"><a href="' . htmlspecialchars($FullURL) . '">'
			               . _('Message truncated; see the full sanity test results') . "</a></p>\n";
		}

		$HTML = '';
		if ($MaxLines > 0 && count($lines) > $MaxLines) {
			$hidden = count($lines) - $MaxLines;
			$HTML .= '<pre class="description sanity-test-short">' . _forDisplay(implode("\n", array_slice($lines, 0, $MaxLines))) . "</pre>\n";
			$HTML .= '<details class="sanity-test-full"><summary>';
			$HTML .= '<span class="when-closed">' . sprintf(ngettext('Show %d more line', 'Show %d more lines', $hidden), $hidden) . '</span>';
			$HTML .= '<span class="when-open">' . _('Show fewer lines') . '</span>';
			$HTML .= "</summary>\n";
			$HTML .= '<pre class="description">' . _forDisplay(implode("\n", $lines)) . "</pre>\n";
			$HTML .= $TruncatedHTML;
			$HTML .= "</details>\n";
		} else {
			$HTML .= '<pre class="description">' . _forDisplay(implode("\n", $lines)) . "</pre>\n";
			$HTML .= $TruncatedHTML;
		}

		return $HTML;
	}

}
