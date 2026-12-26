<?php
	#
	# $Id: commit.php,v 1.11 2013-04-10 18:47:47 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/cache-commit.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/bot-gate.php');

	require_once('Pager/Pager.php');

	# if users must be logged in, and they aren't...  The bot gate, when configured, replaces this - re #732
	if (LOGIN_TO_VIEW_COMMIT && !freshports_bot_gate_enabled() && !$User->id) {
	        # one message, twice invoked.
	        $msg = 'You must be logged in to use this feature.';
	        header('HTTP/1.1 401 ' . $msg);
	        die($msg);
	} else {
		checkLoadBeforeProceeding();
        }

	# anyone else needs the bot gate's cookie - re #732
	freshports_bot_gate('/commit.php');

	$Debug = 0;

	DEFINE('MAX_PAGE_SIZE',     100);
	DEFINE('DEFAULT_PAGE_SIZE', 100);

	DEFINE('NEXT_PAGE',         'Next');

	$message_id = '';
	$page       = '';
	$page_size  = '';

	$message_id = pg_escape_string($db, $_REQUEST['message_id'] ?? '');
	$revision   = pg_escape_string($db, $_REQUEST['revision']   ?? '');

	if ($message_id === '' && $revision === '') {
		# you're going to have a bad time.
		header('HTTP/1.1 404 NOT FOUND');
	}
	$url_query = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
	$url_args  = array();
	if (IsSet($url_query)) {
		parse_str($url_query, $url_args);
	}

	$clean['category'] = pg_escape_string($db, $url_args['category'] ?? '');
	$clean['port']     = pg_escape_string($db, $url_args['port']     ?? '');

	$FilesForJustOnePort = IsSet($url_args['category']) && IsSet($url_args['port']);
	$files = isset($url_args['files']) ? $url_args['files'] : 'n';
	if (in_array($files, array('y', 'yes', 'n', 'no'))) {
		# normalize to just y/n
		if ($files == 'yes') $files = 'y';
		if ($files == 'no')  $files = 'n';
	} else {
		$files = 'n';
	}
	# from here, files must be just 'y' or 'n'

	# if message_id is not provided, but revision is, fetch the corresponding message_id
	# if found, we redirect using the message_id
	if ($message_id == '' && IsSet($revision) && $revision != '') {
		require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit.php');

		$Commit = new Commit($db);
		// Get the message IDs for this revision
		$message_id_array = $Commit->FetchByRevision($revision);
		if (count($message_id_array) == 0) {
			# no commit has that revision; the page says nothing was found
			header('HTTP/1.1 404 NOT FOUND');
		}
		if (count($message_id_array) == 1) {
			header('Location: /commit.php?message_id=' . $message_id_array[0]);
			exit;
		}

		if ($Debug) echo 'oh... got something back there: <pre>'. print_r($message_id_array, true) . '</pre>';
	}

	$HTML = '';
	if (IsSet($_REQUEST['page']))      $PageNo   = intval($_REQUEST['page']);
	if (IsSet($_REQUEST['page_size'])) $PageSize = intval($_REQUEST['page_size']);

	if ($Debug) {
		echo "\$page      = '$page'<br>\n";
		echo "\$page_size = '$page_size'<br>\n";
	}

	if (!IsSet($page) || $page == '') {
		$page = 1;
	}

	if (!IsSet($page_size) || $page_size == '') {
		$page_size = $User->page_size;
	}

	if ($Debug) {
		echo "\$page      = '$page'<br>\n";
		echo "\$page_size = '$page_size'<br>\n";
	}

	SetType($PageNo,   "integer");
	SetType($PageSize, "integer");

	if (!IsSet($PageNo)   || !str_is_int("$PageNo")   || $PageNo   < 1) {
		$PageNo = 1;
	}

	if (!IsSet($PageSize) || !str_is_int("$PageSize") || $PageSize < 1 || $PageSize > MAX_PAGE_SIZE) {
		$PageSize = DEFAULT_PAGE_SIZE;
	}

	if ($Debug) {
		echo "\$PageNo   = '$PageNo'<br>\n";
		echo "\$PageSize = '$PageSize'<br>\n";
	}

	# url category=devel&port=p5-Process-Status&files=yes&message_id=202009131257.08DCv7NJ031020@repo.freebsd.org
	$Cache = new CacheCommit();
	# page and page_size decide which ports the page lists, so they are part
	# of the cache key; without them, ?page_size=1 on an uncached commit
	# stored a one-port page and every later visitor got that.
	$Cache->PageSize = $PageSize;
	$Cache->PageNum  = $PageNo;
	$result = $Cache->RetrieveCommit($message_id, $clean['category'], $clean['port'], $files);
	if ($Debug) {
		if (!$result) {
			if ($Debug) echo 'found something from the cache for ' . $message_id . "<br>\n";
		} else {
			echo "found NOTHING in cache for '" . $message_id . "'<br>\n";
		}
	}

	if (!$result) {
		$HTML = $Cache->CacheDataGet();
		$cached = true;
		#
		# this code is similar to that around line 237 in rewrite/missing-port.php
		# we need to know the branch of this commit
		#
		$EndOfFirstLine = strpos($HTML, "\n");
		# === not ==: a commit with no branch (many Subversion-era src commits)
		# is cached with an empty first line, so the newline is at position 0,
		# and 0 == false is true in PHP.
		if ($EndOfFirstLine === false) {
			die('Internal error: I was expecting a Commit Branch and found nothing');
		}
		# extract the Commit Branch from the cache
		$CommitBranch = substr($HTML, 0, $EndOfFirstLine);
		# now remove the first line
		$HTML = substr($HTML, $EndOfFirstLine + 1);
	} else {
		$cached = false;
		if ($message_id != '') {
			require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit.php');

			$Commit = new Commit($db);
			$Commit->FetchByMessageId($message_id);
			$CommitBranch = $Commit->branch;
			if (empty($Commit->message_id)) {
				# no such commit; the page says nothing was found
				header('HTTP/1.1 404 NOT FOUND');
			}
		}
	}



	if (!empty($Commit->branch) && $Commit->branch != BRANCH_HEAD) {
		$Title = sprintf(_('Commit found by commit id on branch %s'), $CommitBranch);
	} else {
		$Title = _('Commit found by commit id');
	}
	freshports_Start($Title,
					$Title,
					'FreeBSD, index, applications, ports');

	function str_is_int($str) {
		$var = intval($str);
		return ($str == $var);
	}

	if ($Debug) echo "UserID='$User->id'";

	echo freshports_MainTable(); ?>

	<tr><td class="content">

<?php
	echo freshports_MainContentTable(BORDER);

	# the cache is shared by everyone, so it holds watch-list placeholders, not
	# icons; see DisplayCommit::$WatchListTokens
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/display_commit.php');

	if ($cached) {
		echo '<tr>' . freshports_PageBannerText($Title) . '</tr>';
		echo DisplayCommit::ReplaceWatchListTokens($db, $User, $HTML);
	} else if ($message_id != '' || (IsSet($revision) && $revision != '')) {
		echo '<tr>' . freshports_PageBannerText($Title) . '</tr>';

		$DoTheSave = true;
		$database = $db;
		if ($database) {

			if (!empty($revision) && count($message_id_array)) {
				// we have multiple messages for that commit
				echo '<tr><td class="content">';
				echo _("We have multiple emails for that revision:") . ' ';
				$Commit->FetchNth(0);
				$clean_revision = htmlentities($Commit->svn_revision);
				if (freshports_svn_commit_git_hash($Commit->commit_hash)) {
					// the revision number, linked to its git commit (#661)
					echo freshports_git_commit_Link_Hash($Commit->commit_hash, $clean_revision, DEFAULT_GIT_REPO, freshports_git_path_for_svn_path($Commit->path_to_repo));
				} else {
					// e.g. http://svnweb.freebsd.org/base?view=revision&revision=177821
					// repo_hostname: Commit has no svn_hostname, which left this link without a host
					echo '<a href="http://' . htmlentities($Commit->repo_hostname) . htmlentities($Commit->path_to_repo) . '?view=revision&amp;revision=' . $clean_revision .
						'">' . $clean_revision . '</a>';
				}

				echo "<ol>\n";
				foreach($message_id_array as $i => $message_id) {
					$Commit->FetchNth($i);
					$clean_message_id = htmlentities($Commit->message_id);
					echo '<li><a href="/commit.php?message_id=' . $clean_message_id . '">' . htmlentities($clean_message_id) . '</a></li>' . "\n";
				}
				echo "</ol></td></tr>";


			} else {

				if ($HTML == '')  {

					$HTML = '';

					# Count what freshports_commit() lists: the elements in the ports tree, or,
					# when the commit touches no port, every file.  This used to count only the
					# first, so all src commits had 0 items.
					$sql = 'SELECT CASE WHEN EXISTS (SELECT 1
					                                   FROM commit_log       CL
					                                   JOIN commit_log_ports CLP ON CLP.commit_log_id = CL.id
					                                  WHERE CL.message_id = $1)
					                    THEN freshports_commit_count_elements($1)
					                    ELSE (SELECT count(*)
					                            FROM commit_log          CL
					                            JOIN commit_log_elements CLE ON CLE.commit_log_id = CL.id
					                           WHERE CL.message_id = $1)
					               END AS count';
					if ($Debug) echo "\n<pre>sql=$sql</pre>\n";

					$result = pg_query_params($database, $sql, array($message_id));
					if ($result) {
						$numrows = pg_num_rows($result);
						if ($numrows == 1) {
							$myrow = pg_fetch_array($result, 0);
						} else {
							die('could not determine the number of commit elements');
						}

						$NumFilesTouched = $myrow['count'];
					}

					$ActualPageNum = ($PageNo - 1) * $PageSize;

					$client_encoding = pg_client_encoding($database);
					// not sure why we need iso-8859-15 specifically
					pg_set_client_encoding($database, 'ISO-8859-15');
					$sql ='SELECT FPC.*, STF.message as stf_message
						FROM freshports_commit($1, $2, $3, $4::integer) FPC
						LEFT OUTER JOIN sanity_test_failures STF
						ON FPC.commit_log_id = STF.commit_log_id
						ORDER BY port, element_pathname';

					if ($Debug) echo "\n<pre>sql=$sql</pre>\n";

					$result = pg_query_params($database, $sql, array($message_id, $PageSize, $ActualPageNum, $User->id,));

					// restore original client encoding
					pg_set_client_encoding($database, $client_encoding);

					if ($result) {
						$numrows = pg_num_rows($result);
						if ($numrows) {
							require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/display_commit.php');

							$DisplayCommit = new DisplayCommit($database, $result);
							$DisplayCommit->Debug = $Debug;
							$DisplayCommit->SetShowAllPorts(true);
							$DisplayCommit->SetShowEntireCommit(true);
							$DisplayCommit->ShowLinkToSanityTestFailure = true;
							$DisplayCommit->SetWatchListTokens(true);
							$RetVal = $DisplayCommit->CreateHTML();

							$NumItemsHTML = '<tr><td><p>' . sprintf(_('Number of items [ports &amp; non-ports] in this commit: %d'), $NumFilesTouched);

							# more items than fit on one page: say so, and link to the other pages,
							# both above and below the list
							if ($NumFilesTouched > $PageSize) {
								# keep what was asked for, such as the files of just one port
								$PageArgs = array('message_id' => $message_id);
								foreach (array('category', 'port', 'files') as $arg) {
									if (IsSet($url_args[$arg]) && is_string($url_args[$arg])) {
										$PageArgs[$arg] = $url_args[$arg];
									}
								}
								if ($PageSize != DEFAULT_PAGE_SIZE) {
									$PageArgs['page_size'] = $PageSize;
								}

								# use @ to suppress: Non-static method Pager::factory() should not be called statically
								$Pager = @Pager::factory(array(
									'mode'                  => 'Sliding',
									'perPage'               => $PageSize,
									'delta'                 => 5,
									'totalItems'            => $NumFilesTouched,
									'urlVar'                => 'page',
									'currentPage'           => $PageNo,
									'spacesBeforeSeparator' => 1,
									'spacesAfterSeparator'  => 1,
									'append'                => false,
									'path'                  => '',
									'fileName'              => 'commit.php?' . http_build_query($PageArgs) . '&page=%d',
									'altFirst'              => _('First Page'),
									'firstPageText'         => _('First Page'),
									'altLast'               => _('Last Page'),
									'lastPageText'          => _('Last Page'),
								));
								$links = $Pager->GetLinks();

								$NumItemsHTML .= ' ' . sprintf(_('(showing only %d on this page)'), $numrows) . '</p>';
								$NumItemsHTML .= '<p class="pagination">' . $links['all'] . '</p></td></tr>';

								$HTML .= $NumItemsHTML;
							} else {
								$NumItemsHTML .= '</p></td></tr>';
							}

							$HTML .= $DisplayCommit->HTML . $NumItemsHTML;
						} else {
							$HTML .=  '<tr><td><P>' . _('Sorry, nothing found in the database....') . '</P>' . "\n";
							$HTML .=  '</td></tr>';
							$DoTheSave = false;
						}
					} else {
						syslog(LOG_NOTICE, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
						exit;
					}

					$HTML .=  "<tr><td>\n";

					$ShowAllFilesURL = '<a href="' . htmlspecialchars(($_SERVER['SCRIPT_URL'] ?? '') . '?message_id=' .  $message_id . '&files=yes') . '">' . _('show all files') . '</a>';

					$HideAllFilesURL = '<a href="' . htmlspecialchars(($_SERVER['SCRIPT_URL'] ?? '') . '?message_id=' .  $message_id) . '">' . _('hide all files') . '</a>';

					if ($FilesForJustOnePort) {
						// TODO need to validate category/port here!
						require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/categories.php');

						$Category = new Category($database);
						$CategoryID = $Category->FetchByName($clean['category']);
						if (!$CategoryID) {
							die(sprintf(_("I don't know that category: %s"), htmlentities($clean['category'])));
						}

						require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/element_record.php');

						$elementName = '/ports/head/' . $clean['category'] . '/' . $clean['port'];

						$Element = new ElementRecord($database);
						$ElementID = $Element->FetchByName($elementName);

						if (!$ElementID) {
							die(_("I don't know that port."));
						}

						if (!$Element->IsPort()) {
							die(_('That is not a port.'));
						}


						$PortURL = '<a href="/' . $clean['category'] . '/' . $clean['port'] . '/">' . $clean['category'] . '/' . $clean['port'] . '</a>';
						$HTML .=  '<p>' . sprintf(_('Showing files for just one port: %s'), '<span class="element-details">' . $PortURL . '</span>') . '</p>';
						$HTML .=  "<p>$ShowAllFilesURL</p>";
					} # FilesForJustOnePort

					# if we ask for files=yes or files=y
					if (!strcasecmp($files, 'y')) {
						$HTML .=  "<p>$HideAllFilesURL</p>";

						$WhichRepo = freshports_MessageIdToRepoName($message_id);

						require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/files.php');

						$Files = new CommitFiles($database);
						$Files->Debug = $Debug;
						$Files->MessageIDSet($message_id);
						$Files->UserIDSet($User->id);
						if (IsSet($url_args['category'])) {
							$Files->CategorySet(pg_escape_string($database, $url_args['category']));
						}

						if (IsSet($url_args['port'])) {
							$Files->PortSet(pg_escape_string($database, $url_args['port']));
						}

						$NumRows = $Files->Fetch();
						if ($Debug) echo 'numrows = ' . $NumRows;

						require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/files-display.php');

						$FilesDisplay = new FilesDisplay($Files->LocalResult);

						$HTML .= '<br>' . $FilesDisplay->CreateHTML($WhichRepo);
						#$HTML = $FilesDisplay->CreateHTML($WhichRepo);
					} else {
						$HTML .=  "<p>$ShowAllFilesURL</p>";
					} # files == 'y'

					$HTML .= "\n</table></td>\n";

					# save the HTML
					if ($DoTheSave) {
						# save the branch, because we need that later
						# see https://github.com/FreshPorts/freshports/issues/154
						$Cache->CacheDataSet($CommitBranch . "\n" . $HTML);
						$Cache->AddCommit($message_id, $clean['category'], $clean['port'], $files);
					}
				} // $HTML != ''
			} # count($message_id_array)

			echo DisplayCommit::ReplaceWatchListTokens($database, $User, $HTML);

		} else {
			echo '<tr><td class="content">' . _('Database connection could not be established!') . '</td></tr></table></td>';
		} # if ($database )
	} else { # if ($message_id != '' || $revision != '')
		echo '<tr><td class="content">' . _('nothing supplied, nothing found!') . '</td></tr></table></td>';
	} # if ($cached)


?>

  <td class="sidebar">

	<?php
	echo freshports_SideBar();
	?>

  </td>
</tr>
</table>

<br>

<?php
echo freshports_ShowFooter();
?>

</body>
</html>
