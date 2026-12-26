<?php
	#
	# $Id: display_commit.php,v 1.14 2012-12-21 18:20:53 dan Exp $
	#
	# Copyright (c) 2003-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/constants.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/htmlify.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit_ports.php');

// base class for displaying commits
class DisplayCommit
{

	var $Debug = 0;
	var $dbh;

	var $result;
	var $MaxNumberOfPorts;

	var $BranchName;
	var $WatchListAsk = '';    // either default or ask.  the watch list to which add/remove works.
	var $UserID = 0;
	var $DaysMarkedAsNew = 10;
	var $LocalResult;
	var $HTML;
	var $PlainText;

	var $FlaggedCommits;

	var $CommitHashes = array();  # commit_log_id => commit_log.commit_hash, see _CommitHash()

	var $ShowAllPorts = FALSE;    # by default we show only the first few ports.
	var $ShowEntireCommit = 0;    # by default we show only the first few lines of the commit message.

	var $ShowLinkToSanityTestFailure = FALSE;

	# HTML to show after a commit's message, keyed by commit_log_id.
	# sanity_test_failures.php puts each commit's sanity test message here.
	var $HTMLAfterCommitMessage = array();

	#
	# Show the watch-list add/remove icon beside each port.  Off by default:
	# the icon depends on who is looking, so only a page whose cache is kept
	# per user, and cleared when that user changes their watch lists (see
	# include/cache-user.php), may turn it on.  The front page does.  Pages
	# whose cache is shared by everyone, such as commit.php and date.php, must
	# not: everyone would see the icons of whoever built the cache entry.
	# They use $WatchListTokens instead.
	# The result must carry element_id and onwatchlist for the user.
	#
	var $ShowWatchListStatus = FALSE;

	#
	# Instead of the icon, put a placeholder holding the port's element_id,
	# the same for every visitor, so the HTML may go in a cache shared by
	# everyone.  Before showing the page, ReplaceWatchListTokens() swaps each
	# placeholder for that visitor's icon.  Used by commit.php and date.php.
	# The result needs only element_id.
	#
	var $WatchListTokens = FALSE;

	const WATCH_LIST_TOKEN_START = '%%%$$$WATCHLIST:';
	const WATCH_LIST_TOKEN_END   = '$$$%%%';
	const WATCH_LIST_TOKEN_REGEX = '/%%%\$\$\$WATCHLIST:(\d+)\$\$\$%%%/';

	# the message_id for all the emails which originated from subversion contain freebsd.org
	# For git commits, we put the full has into message_id. Commits from git do not contain that value.
	# This is used to decide if commits are from svn or from git.
	# Commits imported before we started saving message_id are in the null.freshports.org domain,
	# so we just look for .org
	const MESSAGE_ID_DOMAIN = '.org';

	function __construct($dbh, $result, $BranchName = BRANCH_HEAD)
	{
		$this->dbh        = $dbh;
		$this->result     = $result;
		$this->BranchName = $BranchName;
	}

	function IsGitCommit($message_id)
	{
		return strpos($message_id, self::MESSAGE_ID_DOMAIN) == false;
	}

	#
	# The git commit of a Subversion commit, for rows which do not carry commit_hash.
	# Rows from the SQL functions, e.g. freshports_commit() behind commit.php, have a fixed
	# set of columns without it.  Rather than change those functions, look it up here,
	# once per commit: a commit has one row per port.  NULL if we do not know it, and the
	# commit keeps its svnweb link.
	#
	function _CommitHash($commit_log_id) {
		if (!array_key_exists($commit_log_id, $this->CommitHashes)) {
			$result = pg_query_params($this->dbh, 'SELECT commit_hash FROM commit_log WHERE id = $1', array($commit_log_id));
			$this->CommitHashes[$commit_log_id] = ($result && pg_num_rows($result) == 1) ? pg_fetch_result($result, 0, 0) : null;
		}

		return $this->CommitHashes[$commit_log_id];
	}

	function SetDaysMarkedAsNew($DaysMarkedAsNew)
	{
		$this->DaysMarkedAsNew = $DaysMarkedAsNew;
	}

	function SetUserID($UserID)
	{
		$this->UserID = $UserID;
	}

	function SetWatchListAsk($WatchListAsk)
	{
		$this->WatchListAsk = $WatchListAsk;
	}

	function SetShowWatchListStatus($ShowWatchListStatus)
	{
		$this->ShowWatchListStatus = $ShowWatchListStatus;
	}

	function SetWatchListTokens($WatchListTokens)
	{
		$this->WatchListTokens = $WatchListTokens;
	}

	#
	# Swap each watch-list placeholder in $HTML (see $WatchListTokens) for
	# this visitor's icon: add or remove, as on the port page.  Anonymous
	# visitors have no watch lists, so theirs are just removed.  One query
	# for all the ports on the page.  HTML without placeholders, such as a
	# cache entry made before they existed, comes back unchanged.
	#
	static function ReplaceWatchListTokens($dbh, $User, $HTML)
	{
		if (!preg_match_all(self::WATCH_LIST_TOKEN_REGEX, $HTML, $matches)) {
			return $HTML;
		}

		if (empty($User->id)) {
			return preg_replace(self::WATCH_LIST_TOKEN_REGEX, '', $HTML);
		}

		# counted as OnWatchList() does, for the port page
		$ElementIDs = array_unique(array_map('intval', $matches[1]));
		$sql = '
  SELECT WLE.element_id, COUNT(WLE.watch_list_id) AS onwatchlist
    FROM watch_list WL JOIN watch_list_element WLE ON WL.id = WLE.watch_list_id
   WHERE WL.user_id = $1
     AND WL.in_service
     AND WLE.element_id = ANY ($2::integer[])
GROUP BY WLE.element_id';

		$OnWatchList = array();
		$result = pg_query_params($dbh, $sql, array(intval($User->id), '{' . implode(',', $ElementIDs) . '}'));
		if ($result) {
			while ($myrow = pg_fetch_array($result)) {
				$OnWatchList[$myrow['element_id']] = intval($myrow['onwatchlist']);
			}
		} else {
			syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($dbh));
		}

		return preg_replace_callback(self::WATCH_LIST_TOKEN_REGEX, function($match) use ($User, $OnWatchList) {
			$ElementID = intval($match[1]);
			$Count     = $OnWatchList[$ElementID] ?? 0;
			if ($Count) {
				return freshports_Watch_Link_Remove($User->watch_list_add_remove, $Count, $ElementID) . ' ';
			} else {
				return freshports_Watch_Link_Add   ($User->watch_list_add_remove, $Count, $ElementID) . ' ';
			}
		}, $HTML);
	}

	function SetShowAllPorts($ShowAllPorts)
	{
		$this->ShowAllPorts = $ShowAllPorts;
	}

	function SetShowEntireCommit($ShowEntireCommit)
	{
		$this->ShowEntireCommit = $ShowEntireCommit;
	}

	#
	# When the port was added, in seconds since 1970, or 0 if not known.
	#
	# Most queries supply date_added that way, but some supply a date as text:
	# freshports_commit(), used by commit.php, for one.  PHP compares such text
	# with a number as if both were text, so every port on commit.php was marked
	# as new.
	#
	function _DateAddedAsTime($DateAdded) {
		if (is_numeric($DateAdded)) {
			return (int)$DateAdded;
		}

		return (int)strtotime($DateAdded ?? '');
	}

	function _DisplayDateBanner($mycommit) {
		$HTML = '';

		$HTML .= '<tr><td class="accent">' . "\n";
		$HTML .= '   ' . FormatTime($mycommit->commit_date, 0, "l, j M Y") . "\n";
		$HTML .= "</td></tr>\n\n";

		return $HTML;
	}

	function _DisplayStartofCommit($mycommit)
	{
		global $freshports_mail_archive;

		$HTML = '';

		$this->HTML .= "<tr><td class=\"commit-details\">\n";

		$this->HTML .= '<span class="meta">';
		$this->HTML .= $mycommit->commit_time . ' ';

		#
		# THIS CODE IS SIMILAR TO THAT IN classes/display_commit.php & classes/port-display.php
		#
		#
		# the committer may not be the author
		# committer name and author name came into the database with git.
		# For other commits, such as git or cvs, those fields will not be present.
		# committer will always be present.
		#
		$CommitterIsNotAuthor = !empty($mycommit->author_name) && !empty($mycommit->committer_name) && $mycommit->author_name != $mycommit->committer_name;

		# if no author name, it's an older commit, and we have only committer
		if (empty($mycommit->committer_name)) {
			$HTML .= freshports_CommitterEmailLink_Old($mycommit->committer);
		} else {
			$HTML .= freshports_AuthorEmailLink($mycommit->committer_name, $mycommit->committer_email);
			# display the committer id, just because
			$HTML .= '&nbsp;(' . $mycommit->committer . ')';
		}

		# after the committer, display a search-by-committer link
		$HTML .= '&nbsp;' . freshports_Search_Committer($mycommit->committer);

		if ($CommitterIsNotAuthor) {
			$HTML .= '&nbsp;' . _('Author:') . '&nbsp;' . freshports_AuthorEmailLink($mycommit->author_name, $mycommit->author_email);
		}
		$HTML .= '</span>';

		# The first comparison was here before the second, which was added as part of
		# https://github.com/FreshPorts/freshports/issues/221 - date.php is not quarterly aware
		if (!empty($mycommit->branch) && $this->BranchName != $mycommit->branch || $this->BranchName != BRANCH_HEAD) {
			$HTML .= ' <span class="commit-branch">' . $mycommit->branch . '</span>';
		}

		return $HTML;
	}

	function _DisplayPortDetails($mycommit, $QueryArgs)
	{
		$Debug = $this->Debug;

		$HTML_Array = array();
		$Max_line_length = 0; # The number of elements on this line, which becomes the number of columns in the tab.

		$HTML = '';

		# the watch-list icon, for ports only; see $ShowWatchListStatus
		if ($this->ShowWatchListStatus && !empty($mycommit->category) && !empty($mycommit->element_id)) {
			$OnWatchList = intval($mycommit->onwatchlist ?? 0);
			if ($OnWatchList) {
				$HTML .= freshports_Watch_Link_Remove($this->WatchListAsk, $OnWatchList, $mycommit->element_id) . ' ';
			} else {
				$HTML .= freshports_Watch_Link_Add   ($this->WatchListAsk, $OnWatchList, $mycommit->element_id) . ' ';
			}
		} elseif ($this->WatchListTokens && !empty($mycommit->category) && !empty($mycommit->element_id)) {
			# see $WatchListTokens
			$HTML .= self::WATCH_LIST_TOKEN_START . intval($mycommit->element_id) . self::WATCH_LIST_TOKEN_END;
		}

		# This is a non-port element...
		$HTML .= '<span class="element-details">';

		$PathName = preg_replace('|^/?ports/|', '', $mycommit->element_pathname);
		if ($Debug) echo "PathName='$PathName' " . " reponame='" . $mycommit->repo_name . "'<br>";
		switch ($mycommit->repo_name) {
			case 'ports':
				// strip off the leading directories
				if ($Debug && !empty($mycommit->branch)) echo 'Branch is ' . $mycommit->branch . '<br>';
				if (empty($mycommit->branch) || $mycommit->branch == BRANCH_HEAD) {
					if ($Debug) echo 'replacing head<br>';
					$PathName = preg_replace('|^head/|', '', $PathName);
				} else {
					if ($Debug) echo 'replacing branches<br>';
					$PathName = preg_replace('|^branches/' . $mycommit->branch . '/|', '', $PathName);
				}
				break;
		}

		if ($PathName != $mycommit->element_pathname) {
			# the replace changes encoded / to plain text / - not sure why may have been present
			$HTML .= '<a href="/' . str_replace('%2F', '/', $PathName);
			if (!empty($mycommit->port)) $HTML .= '/';
			$HTML .= $QueryArgs . '"';
			$HTML .= ' title="' . $PathName;
			if (IsSet($mycommit->short_description)) {
				$HTML .= ': ' . htmlentities($mycommit->short_description);
			}
			$HTML .= '"';
			$HTML .= '>' . $PathName . '</a>';
		} else {
			#$HTML .= '<a href="' . FRESHPORTS_FREEBSD_CVS_URL . $PathName . '#rev' . $mycommit->revision . '">' . $PathName . '</a>';
			$HTML .= $PathName;
		}

		$HTML .= ' ';
		$HTML .= freshports_PackageVersion($mycommit->version, $mycommit->revision, $mycommit->epoch);
		$HTML .= "</span>\n"; /* element-details*/

		$HTML .= ' ';
		$HTML .= htmlspecialchars($mycommit->short_description ?? '');

		if (isset($mycommit->category) && $mycommit->category != '') {
			// indicate if this port has been removed from cvs
			if ($mycommit->status == "D") {
				$HTML .= " " . freshports_Deleted_Icon_Link() . "\n";
			}

			// indicate if this port needs refreshing from the repo
			if ($mycommit->needs_refresh) {
				$HTML .= " " . freshports_Refresh_Icon_Link() . "\n";
			}
			if ($mycommit->branch == BRANCH_HEAD && $this->_DateAddedAsTime($mycommit->date_added) > Time() - 3600 * 24 * $this->DaysMarkedAsNew) {
				$MarkedAsNew = "Y";
				$HTML .= freshports_New_Icon() . "\n";
			}

			if ($mycommit->forbidden) {
				$HTML .= ' ' . freshports_Forbidden_Icon_Link() . "\n";
			}

			if ($mycommit->broken) {
				$HTML .= ' ' . freshports_Broken_Icon_Link() . "\n";
			}

			if ($mycommit->deprecated) {
				$HTML .= ' ' . freshports_Deprecated_Icon_Link() . "\n";
			}

			if ($mycommit->expiration_date) {
				if (date('Y-m-d') >= $mycommit->expiration_date) {
					$HTML .= freshports_Expired_Icon_Link($mycommit->expiration_date) . "\n";
				} else {
					$HTML .= freshports_Expiration_Icon_Link($mycommit->expiration_date) . "\n";
				}
			}

			if ($mycommit->ignore) {
				$HTML .= ' ' . freshports_Ignore_Icon_Link() . "\n";
			}

			if ($mycommit->vulnerable_current) {
				$HTML .= '&nbsp;' . freshports_VuXML_Icon() . '&nbsp;';
			}

			if ($mycommit->restricted) {
				$HTML .= freshports_Restricted_Icon_Link($mycommit->restricted) . '&nbsp;';
			}

			if ($mycommit->no_cdrom) {
				$HTML .= freshports_No_CDROM_Icon_Link($mycommit->no_cdrom) . '&nbsp;';
			}

			if ($mycommit->is_interactive) {
				$HTML .= freshports_Is_Interactive_Icon_Link($mycommit->is_interactive) . '&nbsp;';
			}

		}

		return $HTML;
	}

	function _DisplayEndOfCommit($mycommit, $Lines, $DetailsWillBePresented, $NumberOfPortsInThisCommit, $MaxNumberPortsToShow)
	{
		$Debug = $this->Debug;
		$HTML = '';

		# if we had too many ports, let them know we aren't showing them all.
		# we show this only with the end of commit message.
		if (($NumberOfPortsInThisCommit > $MaxNumberPortsToShow) && !$this->ShowAllPorts) {
			if ($DetailsWillBePresented) {
				$HTML .= '</ul>';
			}
			$HTML .= freshports_MorePortsToShow($mycommit->message_id, $NumberOfPortsInThisCommit, $MaxNumberPortsToShow);
		} else {
			if ($DetailsWillBePresented) {
				$HTML .= '</ul>';
			}
		}

		# display the commit message
		$HTML .= "\n<blockquote class=\"description\">";
		$HTML .= freshports_CommitDescriptionPrint(
			$mycommit->commit_description,
			$mycommit->encoding_losses,
			$Lines,
			freshports_MoreCommitMsgToShow($mycommit->message_id, $Lines));
		# close off the previous commit first
		$HTML .= "\n</blockquote>\n";

		if (isset($this->HTMLAfterCommitMessage[$mycommit->commit_log_id])) {
			$HTML .= $this->HTMLAfterCommitMessage[$mycommit->commit_log_id];
		}


		# display a link to the old mailing list
		if ($this->IsGitCommit($mycommit->message_id)) {
			# do nothing
		} else {
			$HTML .= freshports_Email_Link($mycommit->message_id);
		}


		# we use element-details so the icons on the hash align with the icons on the elements which appear below it.
		$HTML .= '<span class="hash">';

		if ($this->UserID) {
			if (isset($this->FlaggedCommits[$mycommit->commit_log_id])) {
				$HTML .= freshports_Commit_Flagged_Link($mycommit->message_id);
			} else {
				$HTML .= freshports_Commit_Flagged_Not_Link($mycommit->message_id);
			}
		}

		if ($mycommit->EncodingLosses()) {
			$HTML .= '&nbsp;' . freshports_Encoding_Errors();
		}

		if ($mycommit->svn_revision != '') {
			if ($this->IsGitCommit($mycommit->message_id)) {
				$HTML .= freshports_git_commit_Link_freebsd($mycommit->svn_revision, $mycommit->repo_hostname, $mycommit->path_to_repo) . '&nbsp;';
				$HTML .= freshports_git_commit_Link_codeberg($mycommit->svn_revision, $mycommit->repo_hostname, $mycommit->path_to_repo) . '&nbsp;';
				$HTML .= freshports_git_commit_Link_github($mycommit->svn_revision, $mycommit->repo_hostname, $mycommit->path_to_repo) . '&nbsp;';
				$HTML .= freshports_git_commit_Link_gitlab($mycommit->svn_revision, $mycommit->repo_hostname, $mycommit->path_to_repo) . '&nbsp;';
				$HTML .= freshports_git_commit_Link_Hash($mycommit->svn_revision, $mycommit->commit_hash_short, $mycommit->repo_hostname, $mycommit->path_to_repo);
			} elseif (freshports_svn_commit_git_hash($mycommit->commit_hash)) {
				# a Subversion commit whose git commit we know: git links, then the hash, then the revision
				$HTML .= freshports_svn_commit_Links($mycommit->svn_revision, $mycommit->commit_hash, $mycommit->repo_hostname, $mycommit->path_to_repo, '&nbsp;') . '&nbsp;';
				# rows from the SQL functions carry no commit_hash_short either; see _CommitHash()
				$HTML .= freshports_git_commit_Link_Hash($mycommit->commit_hash, $mycommit->commit_hash_short ?: substr($mycommit->commit_hash, 0, 12), DEFAULT_GIT_REPO, freshports_git_path_for_svn_path($mycommit->path_to_repo)) . '&nbsp;';
				$HTML .= freshports_svn_revision_Text($mycommit->svn_revision);
			} else {
				$HTML .= freshports_svnweb_ChangeSet_Link($mycommit->svn_revision, $mycommit->repo_hostname, $mycommit->path_to_repo) . '&nbsp;';
			}
		}

		if ($mycommit->stf_message != '' && $this->ShowLinkToSanityTestFailure) {
			$HTML .= '&nbsp;' . freshports_SanityTestFailure_Link($mycommit->message_id);
		}

		$HTML .= '</span>'; /* hash */

		return $HTML;
	}

	function CreateHTML() {
		global $freshports_CommitMsgMaxNumOfLinesToShow;

		$Debug = $this->Debug;

		$URLBranchSuffix = BranchSuffix($this->BranchName);

		if (!$this->result) {
			syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': no result set supplied');
			die("read from database failed");
			exit;
		}

		$NumRows = pg_num_rows($this->result);
		if ($this->Debug) echo __FILE__ . ':' . __LINE__ . " Number of rows = $NumRows<br>\n";
		if (!$NumRows) {
			$this->HTML = "<tr><td>\n<P>" . _('Sorry, nothing found in the database....') . "</P>\n</td></tr>\n";
			return $this->HTML;
		}

		# if we have a UserID, but no flagged commits, grab them
		#
		if ($this->UserID && !isset($this->FlaggedCommits)) {
			require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit_flag.php');

			$FlaggedCommits = new CommitFlag($this->dbh);
			$NumFlaggedCommits = $FlaggedCommits->Fetch($this->UserID);
			for ($i = 0; $i < $NumFlaggedCommits; $i++) {
				$FlaggedCommits->FetchNth($i);
				$this->FlaggedCommits[$FlaggedCommits->commit_log_id] = $FlaggedCommits->commit_log_id;
				if ($this->Debug) echo "fetching record # $i -> $FlaggedCommits->commit_log_id<br>";
			}
		}


		$GlobalHideLastChange = "N";

		$this->HTML = "";

		# leave it all empty as a comparison point
		$PreviousCommit = new Commit_Ports($this->dbh);

		$NumberOfPortsInThisCommit = 0;
		$MaxNumberPortsToShow = 10;
		$TooManyPorts = false;    # we might not show all of a commit, just for the big ones.
		for ($i = 0; $i < $NumRows; $i++) {
			$myrow = pg_fetch_array($this->result, $i);
			if ($Debug) echo '<pre>processing row ' . $i . ' ' . $myrow['commit_log_id'] . ' ' . $myrow['message_id'] . ' ' . $myrow['element_pathname'] . "</pre><br>\n";
			unset($mycommit);
			$mycommit = new Commit_Ports($this->dbh);
			$mycommit->PopulateValues($myrow);

			if (SVN_COMMITS_LINK_TO_GIT && !array_key_exists('commit_hash', $myrow) && !empty($mycommit->svn_revision) && !$this->IsGitCommit($mycommit->message_id)) {
				$mycommit->commit_hash = $this->_CommitHash($mycommit->commit_log_id);
			}

			if ($mycommit->branch && $mycommit->branch != BRANCH_HEAD) {
				$QueryArgs = '?branch=' . $mycommit->branch;
			} else {
				$QueryArgs = '';
			}

			$DetailsWillBePresented = !empty($mycommit->element_pathname);

			// OK, while we have the log change log, let's put the port details here.

			# not sure if this should be here or elsewhere
			$Lines = 0;
			if ($mycommit->commit_log_id != $PreviousCommit->commit_log_id) {
				if (!empty($PreviousCommit->commit_log_id)) {
					# display the end of the previous commit
					$this->HTML .= $this->_DisplayEndOfCommit($PreviousCommit, $Lines, $DetailsWillBePresented, $NumberOfPortsInThisCommit, $MaxNumberPortsToShow);
				}

				$TooManyPorts = false;
				# count the number of ports in this commit.
				# first time into the loop, this will be executed.
				$NumberOfPortsInThisCommit = 0;
				$MaxNumberPortsToShow = 10;

				if ($mycommit->commit_date != $PreviousCommit->commit_date) {
					$this->HTML .= $this->_DisplayDateBanner($mycommit);
				}

				$this->HTML .= $this->_DisplayStartofCommit($mycommit);

				if ($DetailsWillBePresented) {
					$this->HTML .= '<ul class="element-list">' . "\n";
				}
			}

			$NumberOfPortsInThisCommit++;
			if (($NumberOfPortsInThisCommit > $MaxNumberPortsToShow) && !$this->ShowAllPorts) {
				$TooManyPorts = true;
			}

			if ($Debug) echo 'at too many<br>';

			if (!$TooManyPorts) {
				if ($DetailsWillBePresented) {
					$this->HTML .= '<li>';
				}
				if (!$DetailsWillBePresented) {
					# we do nothing
					# this is a non-port. All the rest of the stuff is not displayed
					if ($Debug) echo 'details will not be presented<br>';
				} else {
					# for future consideration
					# we could display this as a table
					# get _DisplayPortDetails() to return an array of arrays, one for each port to be displayed
					# create a table, with enough columns to accommodate the longest line
					# display that resulting table just before displaying the end of the commit message.
					#
					$this->HTML .= $this->_DisplayPortDetails($mycommit, $QueryArgs);
				}
				if ($DetailsWillBePresented) {
					$this->HTML .= "</li>\n";
				}

				global $freshports_CommitMsgMaxNumOfLinesToShow;
				if ($this->ShowEntireCommit) {
					$Lines = 0;
				} else {
					$Lines = $freshports_CommitMsgMaxNumOfLinesToShow;
				}
			} # !$TooManyPorts

			$PreviousCommit = $mycommit;
		}

		$this->HTML .= $this->_DisplayEndOfCommit($PreviousCommit, $Lines, $DetailsWillBePresented, $NumberOfPortsInThisCommit, $MaxNumberPortsToShow);

		unset($mycommit);

		return $this->HTML;
	}

	function CreatePlainText() {
		$Debug = $this->Debug;

		$URLBranchSuffix = BranchSuffix($this->BranchName);

		if (!$this->result) {
			syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': no result set supplied');
			die("read from database failed");
			exit;
		}

		$NumRows = pg_num_rows($this->result);
		if ($this->Debug) echo __FILE__ . ':' . __LINE__ . " Number of rows = $NumRows<br>\n";
		if (!$NumRows) {
			$this->PlainText = 'Sorry, nothing found in the database....';
			return $this->PlainText;
		}

		$this->PlainText = "";

		# leave it all empty as a comparison point

		for ($i = 0; $i < $NumRows; $i++) {
			$myrow = pg_fetch_array($this->result, $i);
			$this->PlainText .= $myrow['message_id'] . "\n";
		}

		unset($mycommit);

		return $this->PlainText;
	}

	function SetBranch($BranchName) {
		# usually, this is set during __construct
		$this->BranchName = $BranchName;
	}

}
