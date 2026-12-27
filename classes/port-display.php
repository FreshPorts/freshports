<?php
	#
	# $Id: port-display.php,v 1.20 2013-03-25 16:09:08 dan Exp $
	#
	# Copyright (c) 2005-2026 Dan Langille
	#

require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit_log_ports.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/master_slave.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/port_dependencies.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/port_impact.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/port_configure_plist.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/package_flavors.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/packages.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/htmlify.php');

define('port_display_WATCH_LIST_ADD_REMOVE', '%%%$$$WATCHLIST$$$%%%');
define('port_display_AD',                    '%%%$$$ADGOESHERE$$$%%%');
define('DEPENDS_SUMMARY', 7 );
define('PLIST_SUMMARY',   0 );
define('DISTINFO_LINES',  3 );

class port_display {

	var $db;

	protected $port;
	protected $Branch;

	var $User;		# used for matching against watch lists
	var $DaysMarkedAsNew;

	var $ShowEverything;

	var $LinkToPort;
	var $ShowBasicInfo;
	# the version line (status icons, links, quarterly version) and the
	# FORBIDDEN, BROKEN, etc. notes below it: the parts of ShowBasicInfo
	# shown above the maintainer.  See watch-list.php.
	var $ShowVersionLine;
	var $ShowCategory;
	var $ShowChangesLink;
	var $ShowConfig;
	var $ShowConfigurePlist;
	var $ShowConflicts;
	var $ShowDateAdded;
	var $ShowDepends;
	var $ShowDescriptionLink;
	var $ShowDescriptionLong;
	var $ShowDistInfo;
	var $ShowDownloadPortLink;
	var $ShowHomepageLink;
	var $ShowLastChange;        # who made the last change - useful for knowing last commit
	var $ShowLastCommitDate;    # when was the last change - useful when searching by committer
	var $ShowMaintainedBy;
	var $ShowManPageLinks;
	var $ShowMasterSites;
	var $ShowMasterSlave;
	var $ShowPackageLink;
	var $ShowPackages;
	var $ShowPKGMessage;
	var $ShowPortCreationDate;
	var $ShowShortDescription;
	var $ShowUpstream;          # a newer version found upstream by portscout, see #626
	var $ShowUpdateFrequency;   # how often it gets a new version or revision, see #275; runs a query
	var $ShowUses;
	var $ShowWatchListCount;
	var $ShowWatchListStatus;
	var $UseFullPathNames;

	var $_last_commit;		# see _lastCommit()
	var $_last_commit_id;

	# taken from https://www.php.net/manual/en/function.strpos.php
	function strpos_nth(string $string, string $needle, int $occurrence, int $offset = 0) {
	        if ((0 < $occurrence) && ($length = strlen($needle))) {
		        do {
		        } while ((false !== $offset = strpos($string, $needle, $offset)) && --$occurrence && ($offset += $length));
		        return $offset;
	        }
	        return false;
	}

	function __construct(&$db, $User = 0, $Branch = BRANCH_HEAD) {
		$this->db     = $db;
		$this->User   = $User;
		$this->Branch = NormalizeBranch($Branch);
		$this->DaysMarkedAsNew = 10;

		$this->SetDetailsNil();
	}

	function _isUCL($text) {
		return substr($text, 0, 1) == '[';
	}

	# a section's id and its # link, but only on the port page: a list of
	# ports, such as search results, would repeat the same id for each port
	function SectionID($ID) {
		return $this->UseFullPathNames ? '' : ' id="' . htmlentities($ID) . '"';
	}

	function SectionAnchorLink($ID) {
		return $this->UseFullPathNames ? '' : freshports_AnchorLink($ID);
	}

	function _isGitCommit($revision) {
		return strlen($revision) >= MIN_GIT_HASH_LENGTH;
	}

	function _pkgmessage_UCL($port) {
		#
		# see also _pkgmessage()
		#
		$Debug = 0;

		$HTML = '<dt' . $this->SectionID('message') . '><b>pkg-message:</b>' . $this->SectionAnchorLink('message') . '</dt><dd><dl>';
		# save the pkgmessage to a temp file
		# from https://www.php.net/manual/en/function.tmpfile.php
		$temp = tmpfile();
		fwrite($temp, $port->pkgmessage);
		$filename = stream_get_meta_data($temp)['uri'];
		if ($Debug) syslog(LOG_ERR, '_pkgmessage_UCL temp file is : ' . $filename);

		# convert the file to json
		$json = shell_exec('/usr/local/bin/ucl_tool --in ' . $filename . '  --format json');
		if ($Debug) echo '<pre>' . var_dump($json) . '</pre>';
		if (is_null($json)) {
			# log under a separate tag so logcheck can ignore these
			openlog('FreshPorts-pkgmessage', LOG_PID, LOG_LOCAL3);
			syslog(LOG_ERR, 'shell_exec returned null');
			openlog('FreshPorts', LOG_PID, LOG_LOCAL3);
			$json = '[ { "message": "WARNING: The FreshPorts parser failed.  ucl_tool failed.  Please report this.", "type": "ERROR" } ]';
		} else {
			if ($Debug) syslog(LOG_ERR, 'shell_exec returned ' . $json);
		}

		$pkg_message_parts = json_decode($json);
		$Actions = '';
		if ($Debug) {
			echo 'this is the var_dump:<pre>';
			var_dump($pkg_message_parts);
			echo '</pre>';
		}
		if (is_array($pkg_message_parts)) {
			foreach ($pkg_message_parts as $part) {
				if (empty($part->type)) {
					if ($Debug) syslog(LOG_ERR, '$part->type is empty');
					$HTML .= '<dd class="pkg-message">' . htmlspecialchars($part->message) . '</dd>';
				} else {
					# sometimes we get arrays, for install/upgrade
					# make sure we always have an array for the later join to create $Actions
					if (is_array($part->type)) {
						# see https://news.freshports.org/2021/10/14/pkg-message-ucl-type-gives-_pkgmessage_ucl-found-a-type-is-it-not-prepared-for-array/
						# and https://github.com/FreshPorts/freshports/issues/345
						#
						if ($Debug) echo 'we have an array';
						$types = $part->type;
					} else {
						if ($Debug) echo 'creating an array';
						$types = array($part->type);
					}

					#
					# Build the action phrase (install, remove, etc)
					# I think the orginal intention of doing $Actions .= was catering
					# for the same message for multiple actions (e.g. for install, upgrade)
					#
					$Actions = sprintf(_('For %s'), join(' ' . _('or') . ' ', $types));

					if (is_array($part->type)) {
						$HTML .= "<dt>$Actions:</dt>" . '<dd class="pkg-message">' . htmlspecialchars($part->message) . '</dd>';
						$HTML .= "\n";
						$HTML .= "\n";
					} else {

						foreach ($types as $type) {
							switch($type) {
								case 'install':
									$HTML .= "<dt>$Actions:</dt>" . '<dd class="pkg-message">' . htmlspecialchars($part->message) . '</dd>';
									$HTML .= "\n";
									$HTML .= "\n";
									break;

								case 'upgrade':
									if (!empty($part->minimum_version) && !empty($part->maximum_version)) {
										$HTML .= '<dt>' . sprintf(_('If upgrading from &gt; %1$s and &lt; %2$s:'), htmlspecialchars($part->minimum_version), htmlspecialchars($part->maximum_version)) . '</dt>';
										$HTML .= '<dd class="pkg-message">' . htmlspecialchars($part->message) . '</dd>';
									} elseif (!empty($part->minimum_version)) {
										$HTML .= '<dt>' . sprintf(_('If upgrading from &gt; %s:'), htmlspecialchars($part->minimum_version)) . '</dt>';
										$HTML .= '<dd class="pkg-message">' . htmlspecialchars($part->message) . '</dd>';
									} elseif (!empty($part->maximum_version)) {
										$HTML .= '<dt>' . sprintf(_('If upgrading from &lt; %s:'), htmlspecialchars($part->maximum_version)) . '</dt>';
										$HTML .= '<dd class="pkg-message">' . htmlspecialchars($part->message) . '</dd>';
									} else {
										$HTML .= '<dt>' . _('If upgrading') . '</dt>';
										$HTML .= '<dd class="pkg-message">' . htmlspecialchars($part->message) . '</dd>';
									}
									$HTML .= "\n";
									$HTML .= "\n";
									break;

								case 'remove':
									$HTML .= '<dt>' . _('If removing:') . '</dt><dd class="pkg-message">' . htmlspecialchars($part->message) . '</dd>';
									$HTML .= "\n";
									$HTML .= "\n";
									break;

								default:
									# log under a separate tag so logcheck can ignore the whole multi-line pkg-message
									openlog('FreshPorts-pkgmessage', LOG_PID, LOG_LOCAL3);
									syslog(LOG_ERR, '_pkgmessage_UCL found a type is it not prepared for : ' . $type . ' in ' . $port->pkgmessage);
									openlog('FreshPorts', LOG_PID, LOG_LOCAL3);
									$HTML .= '<dt>' . htmlspecialchars($part->type) . '</dt><dd class="pkg-message">' . htmlspecialchars($part->message) . '</dd>';
									$HTML .= "\n";
									$HTML .= "\n";
									break;

							} # switch
						} # foreach
					} # if (is_array($part->type))

				}
			}
		}  # if is_array
		# remove the temp file
		fclose($temp);

		$HTML .= '</dl></dd>';

		return $HTML;
	}

	function _pkgmessage($port) {
		#
		# construct the HTML to display pkg-message (stored as pkgmessage)
		# see also _pkgmessage_UCL()
		#
		$HTML = '';

		#
		# pkg-message can be plain text or UCL
		# see https://www.freebsd.org/doc/en_US.ISO8859-1/books/porters-handbook/pkg-files.html#porting-message-ucl-short-ex
		#
		if (defined('PKG_MESSAGE_UCL') && PKG_MESSAGE_UCL && $this->_isUCL($port->pkgmessage)) {
			$HTML .= $this->_pkgmessage_UCL($port);
		} else {
			$HTML .= "<dt id=\"message\"><b>pkg-message: </b>" . freshports_AnchorLink('message') . "</dt>\n" . '<dd class="pkg-message">';
			$HTML .= htmlspecialchars($port->pkgmessage);

			$HTML .= "</dd>\n</dl>\n<hr>\n<dl>";
		}

		return $HTML;
	}

	function htmlConflicts($conflicts, $matches = null) {
		#
		# $conflicts: a CONFLICTS* value, entries separated by white space
		# $matches:   for this value, entry => list of matching ports, from
		#             Port::ConflictMatches(); null shows no links.
		#
		# Each entry is followed by links to the head ports it matches.  An
		# entry can match several (php[0-9][0-9]-exif), or none, which is
		# normal when the port it names has been deleted.
		#
		$HTML = '';

		$HTML .= "<ul>\n";
		$data = preg_split('/\s+/', trim($conflicts));
		foreach($data as $item) {
			$HTML .= '<li class="conflicts">' . htmlspecialchars($item);
			if (!empty($matches[$item])) {
				$links = array();
				foreach ($matches[$item] as $match) {
					$links[] = freshports_link_to_port($match['category'], $match['port']);
				}
				$HTML .= ': ' . implode(', ', $links);
			}
			$HTML .= "</li>\n";
		}
		$HTML .= "</ul>\n";

		return $HTML;
	}

    function html_use_rc_subr($use_rc_subr) {
        $HTML = '';

        $HTML .= "<ul>\n";
        $data = explode(':', $use_rc_subr);
        foreach($data as $item) {
            $HTML .= '<li class="use_rc_subr">' . $item . "</li>\n";
        }
        $HTML .= "</ul>\n";

        return $HTML;
    }

	function _lastCommit() {
	  #
	  # The last commit of a deleted port, for the links to the repo.  Each repo link wants it;
	  # fetch it once per port, not once per link.
	  #
	  if (!IsSet($this->_last_commit) || $this->_last_commit_id != $this->port->last_commit_id) {
	    require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit.php');

	    $this->_last_commit    = new Commit($this->db);
	    $this->_last_commit->FetchById($this->port->last_commit_id);
	    $this->_last_commit_id = $this->port->last_commit_id;
	  }

	  return $this->_last_commit;
	}

	function SetPort($port, $Branch = BRANCH_HEAD) {
	  //
	  // We could derive branch from element_pathname(port->element_id) but let's try passing in branch explicitly.
	  //
	  $this->port = $port;
	  $this->Branch = NormalizeBranch($Branch);
	}

	function link_to_repo_svn() {
          # we want something like
          # https://svn.freebsd.org/ports/head/x11-wm/awesome/
          $link_title = 'SVNWeb';
          $link = 'https://' . DEFAULT_SVN_REPO;

          $link .= $this->port->element_pathname . '/';
          if ($this->port->IsDeleted()) {
            #
            # If the port has been deleted, let's link to the last commit.
            # Deleted ports don't change much.  It's easier to do this here
            # than to do it for ALL ports.
            #
            require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit.php');

            $commit = $this->_lastCommit();

            if (!empty($commit->svn_revision)) {
              if ($this->_isGitCommit($commit->svn_revision)) {
                # no modification to the link, because we cannot use this commit
                # the user will get Unknown location: /head/devel/py-Pint
                # We could search for the last known subversion commit
                # but we aren't. Yet.
                # Instead, we show them a strikethrough.
                $link = null;
			  } else {
                # For subversion, we link to the revision one less
                # so that the user has something to see
               $link .= '?pathrev=' . ($commit->svn_revision - 1);
	          }
            } else {
              # if there is no last revision, we can't link to it.
              $link = null;
            }
          }

          if (!empty($link)) {
            $link = '<a href="' . $link . '">' . freshports_Subversion_Icon($link_title) . '</a>';
          } else {
            $link = $this->link_to_repo_svn_greyed();
          }

          return $link;
	}

	function link_to_repo_svn_greyed() {
          $link_title = _('SVNWeb - no subversion history for this port');
          $link = freshports_Subversion_Icon_Greyed($link_title);

          return $link;
	}

	function _link_to_repo_git_freebsd() {
          # we want something like
          # was: https://github.com/freebsd/freebsd-ports/tree/master/x11-wm/awesome
          # now: https://cgit.freebsd.org/ports/tree/x11-wm/awesome
          $link_title = 'cgit';
          $link = 'https://';
          if (!empty($this->port->git_hostname)) {
            $link .= $this->port->git_hostname;
          } else {
            $link .= DEFAULT_GIT_REPO;
            # Yeah, this won't show the expected results if we're viewing ?branch=2020Q3, but close enough.
            $link .= '/ports';
          }

          # echo 'link so far is ' . $link . '<br>';
          if ($this->port->IsDeleted()) {
            #
            # If the port has been deleted, let's link to the last commit
            # Deleted ports don't change much.  It's easier to do this here
            # than to do it for ALL ports.
            #
            require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit.php');

            $commit = $this->_lastCommit();

            if (!empty($commit->svn_revision)) {
              if ($this->_isGitCommit($commit->svn_revision)) {
                # no modification to the link, because we cannot use this commit
                # the user will get Unknown location: /head/devel/py-Pint
                # We could search for the last known subversion commit
                # but we aren't. Yet.
                # Instead, we show them a strikethrough.
                $link .= '/commit/?id=' . htmlentities($commit->commit_hash_short);
              } elseif (freshports_svn_commit_git_hash($commit->commit_hash)) {
                # a Subversion commit whose git commit we know (#661)
                $link .= '/commit/?id=' . htmlentities($commit->commit_hash);
              } else {
                # For subversion, we link to the revision one less
                # so that the user has something to see.
                # But this is a git commit, so we can't do that.
                # We show them a striketrough instead.
                # echo 'oh, we are going null #1';
	        $link = null;
	      }
            } else {
              # if there is no last revision, we can't link to it.
              if (!empty($Debug)) echo 'oh, we are going null #2';
              $link = null;
            }
          } else {
            # this is a usual link
            $link .= '/tree/' . $this->port->category . '/' .  $this->port->port;
          } # IsDeleted
          # echo 'hmm, still going with ' . $link . '<br>';

          if (!empty($link)) {
            # A deleted port's link names one commit (/commit/?id=...), which is
            # the same on every branch.  Only the tree link takes a branch.
            if ($this->Branch != BRANCH_HEAD && !$this->port->IsDeleted()) {
              $link .= '?h=' . $this->Branch;
            }
            $link = '<a href="' . $link . '">' . freshports_Git_Icon($link_title) . '</a>';
          } else {
            $link = '<del>cgit</del>';
          }

          # echo 'returning ' . $link . '<br>';
          return $link;
	}

	function _link_to_repo_git_github() {
          # we want something like https://github.com/freebsd/freebsd-ports/tree/main/x11-wm/awesome
          $link_title = 'GitHub';
          $link = 'https://';
          $link .= DEFAULT_GITHUB;
          # Yeah, this won't show the expected results if we're viewing ?branch=2020Q3, but close enough.
          $link .= '/freebsd/freebsd-ports';

          # echo 'link so far is ' . $link . '<br>';
          if ($this->port->IsDeleted()) {
            #
            # If the port has been deleted, let's link to the last commit
            # Deleted ports don't change much.  It's easier to do this here
            # than to do it for ALL ports.
            #
            require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit.php');

            $commit = $this->_lastCommit();

            if (!empty($commit->svn_revision)) {
              if ($this->_isGitCommit($commit->svn_revision)) {
                # no modification to the link, because we cannot use this commit
                # the user will get Unknown location: /head/devel/py-Pint
                # We could search for the last known subversion commit
                # but we aren't. Yet.
                # Instead, we show them a strikethrough.
                $link .= '/commit/' . htmlentities($commit->commit_hash_short);
              } elseif (freshports_svn_commit_git_hash($commit->commit_hash)) {
                # a Subversion commit whose git commit we know (#661)
                $link .= '/commit/' . htmlentities($commit->commit_hash);
              } else {
                # For subversion, we link to the revision one less
                # so that the user has something to see.
                # But this is a git commit, so we can't do that.
                # We show them a strike-through instead.
                # echo 'oh, we are going null #1';
	        $link = null;
              }
            } else {
              # if there is no last revision, we can't link to it.
              if (!empty($Debug)) echo 'oh, we are going null #2';
              $link = null;
            }
          } else {
            # this is a usual link
            $link .= '/tree/main/' . $this->port->category . '/' .  $this->port->port;
          } # IsDeleted
          # echo 'hmm, still going with ' . $link . '<br>';

          if (!empty($link)) {
            if ($this->Branch != BRANCH_HEAD) {
              $link .= '?h=' . $this->Branch;
            }
            $link = '<a href="' . $link . '">' . freshports_GitHub_Icon($link_title) . '</a>';
          } else {
            $link = '<del>GitHub</del>';
          }

          # echo 'returning ' . $link . '<br>';
          return $link;
	}

	function _link_to_repo_git_codeberg() {
          # we want something like https://codeberg.org/FreeBSD/freebsd-ports/commit/5fe8e9128dadba571e8db3b5d56079ff8ab10736
          $link_title = 'Codeberg';
          $link = 'https://';
          $link .= DEFAULT_CODEBERG;
          # Yeah, this won't show the expected results if we're viewing ?branch=2020Q3, but close enough.
          $link .= '/freebsd/freebsd-ports';

          # echo 'link so far is ' . $link . '<br>';
          if ($this->port->IsDeleted()) {
            #
            # If the port has been deleted, let's link to the last commit
            # Deleted ports don't change much.  It's easier to do this here
            # than to do it for ALL ports.
            #
            require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit.php');

            $commit = $this->_lastCommit();

            if (!empty($commit->svn_revision)) {
              if ($this->_isGitCommit($commit->svn_revision)) {
                # no modification to the link, because we cannot use this commit
                # the user will get Unknown location: /head/devel/py-Pint
                # We could search for the last known subversion commit
                # but we aren't. Yet.
                # Instead, we show them a strikethrough.
                $link .= '/commit/' . htmlentities($commit->commit_hash_short);
              } elseif (freshports_svn_commit_git_hash($commit->commit_hash)) {
                # a Subversion commit whose git commit we know (#661)
                $link .= '/commit/' . htmlentities($commit->commit_hash);
              } else {
                # For subversion, we link to the revision one less
                # so that the user has something to see.
                # But this is a git commit, so we can't do that.
                # We show them a striketrough instead.
                # echo 'oh, we are going null #1';
	        $link = null;
              }
            } else {
              # if there is no last revision, we can't link to it.
              if (!empty($Debug)) echo 'oh, we are going null #2';
              $link = null;
            }
          } else {
            # this is a usual link
            $link .= '/src/branch/main/' . $this->port->category . '/' .  $this->port->port;
          } # IsDeleted
          # echo 'hmm, still going with ' . $link . '<br>';

          if (!empty($link)) {
            if ($this->Branch != BRANCH_HEAD) {
              $link .= '?h=' . $this->Branch;
            }
            $link = '<a href="' . $link . '">' . freshports_Codeberg_Icon($link_title) . '</a>';
          } else {
            $link = '<del>Codeberg</del>';
          }

          # echo 'returning ' . $link . '<br>';
          return $link;
	}

	function _link_to_repo_git_gitlab() {
          # we want something like https://gitlab.com/FreeBSD/freebsd-ports/-/tree/main/sysutils/anvil
          $link_title = 'GitLab';
          $link = 'https://';
          $link .= DEFAULT_GITLAB;
          # Yeah, this won't show the expected results if we're viewing ?branch=2020Q3, but close enough.
          $link .= '/freebsd/freebsd-ports';

          # echo 'link so far is ' . $link . '<br>';
          if ($this->port->IsDeleted()) {
            #
            # If the port has been deleted, let's link to the last commit
            # Deleted ports don't change much.  It's easier to do this here
            # than to do it for ALL ports.
            #
            require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit.php');

            $commit = $this->_lastCommit();

            if (!empty($commit->svn_revision)) {
              if ($this->_isGitCommit($commit->svn_revision)) {
                # no modification to the link, because we cannot use this commit
                # the user will get Unknown location: /head/devel/py-Pint
                # We could search for the last known subversion commit
                # but we aren't. Yet.
                # Instead, we show them a strikethrough.
                $link .= '/commit/' . htmlentities($commit->commit_hash_short);
              } elseif (freshports_svn_commit_git_hash($commit->commit_hash)) {
                # a Subversion commit whose git commit we know (#661)
                $link .= '/commit/' . htmlentities($commit->commit_hash);
              } else {
                # For subversion, we link to the revision one less
                # so that the user has something to see.
                # But this is a git commit, so we can't do that.
                # We show them a striketrough instead.
                # echo 'oh, we are going null #1';
	        $link = null;
              }
            } else {
              # if there is no last revision, we can't link to it.
              if (!empty($Debug)) echo 'oh, we are going null #2';
              $link = null;
            }
          } else {
            # this is a usual link
            $link .= '/-/tree/main/' . $this->port->category . '/' .  $this->port->port;
          } # IsDeleted
          # echo 'hmm, still going with ' . $link . '<br>';

          if (!empty($link)) {
            if ($this->Branch != BRANCH_HEAD) {
              $link .= '?h=' . $this->Branch;
            }
            $link = '<a href="' . $link . '">' . freshports_GitLab_Icon($link_title) . '</a>';
          } else {
            $link = '<del>GitLab</del>';
          }

          # echo 'returning ' . $link . '<br>';
          return $link;
	}

	function SetDetailsNil() {
		$this->ShowEverything          = false;

		$this->LinkToPort              = false;
		$this->ShowBasicInfo           = false;
		$this->ShowVersionLine         = false;
		$this->ShowCategory            = false;
		$this->ShowChangesLink         = false;
		$this->ShowConfig              = false;
		$this->ShowConfigurePlist      = false;
		$this->ShowConflicts           = false;
		$this->ShowDateAdded           = false;
		$this->ShowDepends             = false;
		$this->ShowDescriptionLink     = false;
		$this->ShowDescriptionLong     = false;
		$this->ShowDistInfo            = false;
		$this->ShowDownloadPortLink    = false;
		$this->ShowHomepageLink        = false;
		$this->ShowLastChange          = false;
		$this->ShowLastCommitDate      = false;
		$this->ShowMaintainedBy        = false;
		$this->ShowManPageLinks        = false;
		$this->ShowMasterSites         = false;
		$this->ShowMasterSlave         = false;
		$this->ShowPackageLink         = false;
		$this->ShowPackages            = false;
		$this->ShowPKGMessage          = false;
		$this->ShowPortCreationDate    = false;
		$this->ShowShortDescription    = false;
		$this->ShowUpstream            = false;
		$this->ShowUpdateFrequency     = false;
		$this->ShowUses                = false;
		$this->ShowWatchListCount      = false;
		$this->ShowWatchListStatus     = false;
		$this->UseFullPathNames        = false;
	}

	function UpdateFrequency() {
		# the lines which say how often this port gets a new version, and how
		# often only its revision changes

		$CommitLogPorts = new Commit_Log_Ports($this->db);
		$frequency      = $CommitLogPorts->UpdateFrequency($this->port->id);
		if (!$frequency) {
			return '';
		}

		return $this->UpdateFrequencyLine(_('New versions:'),
				_('Commits which changed PORTVERSION. Click for details.'),
				intval($frequency['versions']), $frequency['days']) .
			$this->UpdateFrequencyLine(_('Revisions:'),
				_('Commits which changed only PORTREVISION or PORTEPOCH. Click for details.'),
				intval($frequency['revisions']), $frequency['days']);
	}

	function UpdateFrequencyLine($label, $title, $count, $days) {
		# $count: how many there were in the past $days days, two years at most

		if ($count == 0) {
			# "none in the past two years" would be odd for a port added last week
			if ($days < 730) {
				return '';
			}
			$text = _('none in the past two years');
		} else {
			$text = sprintf(ngettext('%d in the past two years', '%d in the past two years', $count), $count);

			if ($count >= 2) {
				$every = max(1, intval(round($days / $count)));
				$text .= ', ' . sprintf(ngettext('about one every %d day', 'about one every %d days', $every), $every);
			}
		}

		return '<dt><b><a href="/faq.php#updates" title="' . $title . '">' . $label . '</a></b> ' . $text . "</dt>\n";
	}

	function SetDetailsFull() {
		$this->SetDetailsNil();
		$this->ShowEverything = true;
	}

	function SetDetailsPackages() {
		$this->SetDetailsNil();
		$this->ShowEverything          = false;
		$this->ShowPackages            = true;
	}

	function SetDetailsBeforePackages() {
		$this->SetDetailsNil();

		$this->ShowBasicInfo           = true;
		$this->ShowCategory            = true;
		$this->ShowChangesLink         = true;
		$this->ShowConfigurePlist      = true;
		$this->ShowConflicts           = true;
		$this->ShowDateAdded           = true;
		$this->ShowDescriptionLong     = true;
		$this->ShowDistInfo            = true;
		$this->ShowHomepageLink        = true;
		$this->ShowLastCommitDate      = true;
		$this->ShowMaintainedBy        = true;
		$this->ShowManPageLinks        = true;
		$this->ShowPackageLink         = true;
		$this->ShowShortDescription    = true;
		$this->ShowUpdateFrequency     = true;
		$this->ShowUpstream            = true;
		$this->ShowWatchListStatus     = true;
		$this->ShowWatchListCount      = true;
	}

	function SetDetailsAfterPackages() {
		$this->SetDetailsNil();

		$this->LinkToPort              = true;
		$this->ShowConfig              = true;
		$this->ShowDepends             = true;
		$this->ShowDownloadPortLink    = true;
		$this->ShowMasterSites         = true;
		$this->ShowMasterSlave         = true;
		$this->ShowPKGMessage          = true;
		$this->ShowPortCreationDate    = true;
		$this->ShowUses                = true;
	}

	function SetDetailsSearch() {
		$this->SetDetailsNil();

		$this->LinkToPort              = true;
		$this->ShowBasicInfo           = true;
		$this->ShowCategory            = true;
		$this->ShowChangesLink         = true;
		$this->ShowDescriptionLink     = true;
		$this->ShowDownloadPortLink    = true;
		$this->ShowHomepageLink        = true;
		$this->ShowLastCommitDate      = true;
		$this->ShowMaintainedBy        = true;
		$this->ShowPackageLink         = true;
		$this->ShowPortCreationDate    = true;
		$this->ShowShortDescription    = true;
		$this->ShowWatchListStatus     = true;

		# when showing links such as #history, include the full path to the port
		# because we are linking to another page. Otherwise, just use #history
		# because the link is on this page.
		#
		$this->UseFullPathNames        = true;
	}

	function SetDetailsPkgMessage() {
		$this->SetDetailsNil();
		$this->SetDetailsSearch();
		$this->ShowPKGMessage          = true;
	}

	function SetDetailsReports() {
		$this->SetDetailsNil();

		$this->SetDetailsSearch();

		$this->ShowDateAdded = true;
	}

	function SetDetailsWatchList() {
		$this->SetDetailsNil();

		$this->SetDetailsSearch();

		$this->ShowDateAdded  = true;
		$this->ShowLastChange = true;
	}

	function SetDetailsCategory() {
		$this->SetDetailsNil();

		$this->LinkToPort           = true;
		$this->ShowBasicInfo        = true;
		$this->ShowDateAdded        = true;
		$this->ShowDescriptionLink  = true;
		$this->ShowMaintainedBy     = true;
		$this->ShowPortCreationDate = true;
		$this->ShowShortDescription = true;
		$this->ShowWatchListStatus  = true;
	}

	function SetDetailsIndex() {
		$this->SetDetailsNil();

		$this->LinkToPort           = true;
		$this->ShowBasicInfo        = true;
		$this->ShowDateAdded        = true;
		$this->ShowDescriptionLink  = true;
		$this->ShowMaintainedBy     = true;
		$this->ShowPortCreationDate = true;
		$this->ShowShortDescription = true;
		$this->ShowWatchListStatus  = true;
	}

	function SetDetailsMinimal() {
		$this->SetDetailsNil();

		$this->LinkToPort           = true;
		$this->ShowShortDescription = true;
		$this->ShowWatchListStatus  = true;
	}

	function DisplayPlainText() {
		$result = $this->port->category . '/' . $this->port->port;

		return $result;
	}

	function Is_A_Python_Port_Prefix(&$matches) {
		# find out of the python port starts with pyXX-
		$Is_A_Python_Port_Prefix = preg_match('/^py[0-9]+-(.*)/', $this->port->package_name ?? '', $matches);

		return $Is_A_Python_Port_Prefix;
	}

	function Is_A_Python_Port_Suffix(&$matches) {
		# find out of the python port end with -pyXX
		$Is_A_Python_Port_Suffix = preg_match('/(.*)-py[0-9]+$/', $this->port->package_name ?? '', $matches);

		return $Is_A_Python_Port_Suffix;
	}

	function Is_A_PHP_Port_Prefix(&$matches) {
		# find out of the python port starts with phpXX-
		$Is_A_PHP_Port_Prefix = preg_match('/^php[0-9]+-(.*)/', $this->port->package_name ?? '', $matches);

		return $Is_A_PHP_Port_Prefix;
	}

	function Is_A_PHP_Port_Suffix(&$matches) {
		# find out of the python port end with -phpXX
		$Is_A_PHP_Port_Suffix = preg_match('/(.*)-php[0-9]+$/', $this->port->package_name ?? '', $matches);

		return $Is_A_PHP_Port_Suffix;
	}

	function DisplayDependencyLine() {
		$port = $this->port;

		$HTML = '';

		# we assume there is no prefix/suffix in use
		$Is_A_Python_Port_Prefix = false;
		$Is_A_Python_Port_Suffix = false;

		$Is_A_PHP_Port_Prefix    = false;
		$Is_A_PHP_Port_Suffix    = false;

		# assume the default package name		
		$package_name = $port->package_name;

		// check to see if USES= contains python
		if (!empty($port->uses)) {
			$USES_PYTHON = $port->UsesPython();
		}

		// check to see if USES= contains php
		if (!empty($port->uses)) {
			$USES_PHP = $port->UsesPHP();
		}

		# if there is python in there...
                if (!empty($USES_PYTHON)) {
			# it is a python port if it starts with py37-, for example.
                        $Is_A_Python_Port_Prefix = $this->Is_A_Python_Port_Prefix($prefix_matches);
                        # if a match for py37-django-js-asset, $matches[0]=> "py37-django-js-asset", $matches[1]=> "django-js-asset"

			# it is a python port if it end with -py37, for example.
                        $Is_A_Python_Port_Suffix = $this->Is_A_Python_Port_Suffix($suffix_matches);
                        # if a match for uwsgi-py311, $matches[0]=> "uwsgi-py311", $matches[1]=> "uwsgi"
                }


		# if there is PHP in there...
                if (!empty($USES_PHP)) {
			# it is a PHP port if it starts with php84-, for example.
                        $Is_A_PHP_Port_Prefix = $this->Is_A_PHP_Port_Prefix($prefix_matches);
                        # if a match for php84-pecl-imap, $matches[0]=> "php84-pecl-imap", $matches[1]=> "pecl-imap"

			# it is a PHP port if it end with -py84, for example.
                        $Is_A_PHP_Port_Suffix = $this->Is_A_PHP_Port_Suffix($suffix_matches);
                        # if a match for arcanist-lib-php82, $matches[0]=> "arcanist-lib-php82", $matches[1]=> "arcanist-lib"
                }


		# This code presumes that only one of PYTHON_PKGNAMEPREFIX and PYTHON_PKGNAMESUFFIX appears in a given port
		# Similarly, when adding PHP_PKGNAMEPREFIX/SUFFIX, I'm assuming only one of the four is used at a time.
		# Right now, I don't want to code that possibility that my assumption is false.
                if ($Is_A_Python_Port_Prefix) {
                        $package_name = '${PYTHON_PKGNAMEPREFIX}' . $prefix_matches[1];
		}

                if ($Is_A_Python_Port_Suffix) {
                        $package_name = $suffix_matches[1] . '${PYTHON_PKGNAMESUFFIX}';
		}

                if ($Is_A_PHP_Port_Prefix) {
                        $package_name = '${PHP_PKGNAMEPREFIX}' . $prefix_matches[1];
		}

                if ($Is_A_PHP_Port_Suffix) {
                        $package_name = $suffix_matches[1] . '${PHP_PKGNAMESUFFIX}';
		}

                $HTML .= $package_name . '>0:' . $this->DisplayPlainText();
                if ($Is_A_Python_Port_Prefix) {
                        $HTML .= '@${PY_FLAVOR}';
                }

                return $HTML;
	}

	function DisplayDependencyLineLibraries($PlainText = false) {
		$port = $this->port;

		$HTML = '';
		if (empty($port->pkg_plist_library_matches)) {
			return $HTML;
		}

		// pkg_plist_library_matches is a JSON array
		$lib_depends = json_decode($port->pkg_plist_library_matches, true);
		if (is_array($lib_depends) && count($lib_depends) > 0) {
			foreach($lib_depends as $library) {
				if (!$PlainText) $HTML .= '<li>';
				$HTML .= preg_replace('/^lib\//', '', $library) . ':' . $this->DisplayPlainText();
				if (!$PlainText) $HTML .= '</li>';
			}
		}

		return $HTML;
	}

	function packageToolTipText($last_checked, $repo_date, $processed_date) {
		# repo_date       - date on packagesite.txz (e.g. https://pkg.freebsd.org/FreeBSD:11:amd64/latest/
		# processed_date  - when the above mentioned data was last parsed into FreshPorts
		# last_checked    - when we last checked for an update

		$title = '';

		$MsgProcessedDate = _('last time FreshPorts imported a new release of this repo');
		$MsgLastChecked   = _('last checked by FreshPorts');

		if (empty($repo_date)) {
			$title .= _('repo not found - no repo build date') . "\n";
		} else {
			$title .= $repo_date . ' &#8211; ' . _('repo build date') . "\n";
		}

		if (empty($processed_date)) {
			$title .= _('nil') . ' - ' . $MsgProcessedDate . "\n";
		} else {
			$title .= $processed_date . ' &#8211; ' . $MsgProcessedDate . "\n";
		}

		if (empty($last_checked)) {
			$title .= _('never') . ' - ' . $MsgLastChecked;
		} else {
			$title .= $last_checked . ' &#8211; ' . $MsgLastChecked;
		}

		return $title;
	}

	#
	# How many days ago a package repo was last built, if that is more than
	# PACKAGES_STALE_REPO_DAYS, otherwise 0.  $repo_date is as PortPackages()
	# returns it, e.g. '2025-09-23 22:00', in UTC like every pop-up time.
	# Empty (repo not found) or unreadable dates are not stale - re #751.
	#
	function packageRepoStaleDays($repo_date) {
		if (!defined('PACKAGES_STALE_REPO_DAYS') || PACKAGES_STALE_REPO_DAYS <= 0 || empty($repo_date)) {
			return 0;
		}

		$built = strtotime($repo_date . ' UTC');
		if ($built === false) {
			return 0;
		}

		$days = intdiv(time() - $built, 86400);

		return $days > PACKAGES_STALE_REPO_DAYS ? $days : 0;
	}

	function Display() {
		#
		# this function gets called three times for each port
		# what is displayed depends upon the flags used.
		# see SetDetailsNil(), SetDetailsFull(), SetDetailsPackages(), SetDetailsPackages(), etc
		# If you add a new item for display, and you see it listed three times in the output,
		# it's because that output is not controlled by one of those flags.
		#
		# Why three times? There are three sections to a page. The top (see SetDetailsBeforePackages()),
		# the middle (see SetDetailsPackages()), and the end (see SetDetailsPackages()), 
		#

		$port = $this->port;

		$Debug = 0;

		$HTML = '';

		$MarkedAsNew = false;


		# date_added is in 22 Jan 2021 17:34:22 format. Convert it to  a unix timestamp
		# for comparison
		# We don't set NEW on branches.
		if ($this->Branch == BRANCH_HEAD && IsSet($port->{'date_added'}) && strtotime($port->{'date_added'}) > (Time() - 3600 * 24 * $this->DaysMarkedAsNew)) {
			$MarkedAsNew = true;
		}

		#####################################################
		### START of items for SetDetailsBeforePackages() ###
		#####################################################

		# start the description list for this port
		$HTML .= "<dl class=\"port-description\">\n";


		if ($this->ShowEverything || $this->ShowShortDescription || $this->ShowCategory) {
			# first term/name, is the port itself
			$HTML .= "<dt>";
			$HTML .= port_display_WATCH_LIST_ADD_REMOVE;

			$HTML .= '<span class="element-details">';

			if ($this->LinkToPort) {
				$HTML .= $this->LinkToPort();
			} else {
				$HTML .= $port->port;
			}

			$HTML .= "</span>";

			// description
			if ($port->short_description && ($this->ShowShortDescription || $this->ShowEverything)) {
				$HTML .= ' <span class="fp_description_short">' . htmlify(_forDisplay($port->short_description)) . '</span>';
				$HTML .= "<br>\n";
			}

			$HTML .= "</dt>\n";

			# version
			$HTML .= "<dt><b>";
			$PackageVersion = freshports_PackageVersion($port->{'version'}, $port->{'revision'}, $port->{'epoch'});
			if (strlen($PackageVersion) > 0) {
				$HTML .= ' <a href="';
				if ($this->UseFullPathNames) {
					$HTML .= '/' . htmlentities($this->port->category) . '/' .  htmlentities($this->port->port) . '/';
				}
				$HTML .= '#history">' . $PackageVersion . '</a>';
			}

			#
			# The package is not always named after PORTVERSION, PORTREVISION
			# and PORTEPOCH alone.  The kmod ports and a few others have
			# ${OSVERSION} spliced in by the framework, so the package built
			# for one release of FreeBSD is not named the same as the package
			# built for another, and the version above is not the whole story.
			#
			# ports.pkgversion is make -V PKGVERSION, so where it differs from
			# what we just composed, something else is in there.  Show it.
			#
			if (!empty($port->pkgversion) && $port->pkgversion != $PackageVersion) {
				$HTML .= ' <span title="' . _('The package version for this port includes the version of FreeBSD it is built for, so packages for other releases are named differently.') . '">' .
				         sprintf(_('(package %s)'), htmlspecialchars($port->pkgversion)) . '</span>';
			}

			if (IsSet($port->category_looking_at)) {
				if ($port->category_looking_at != $port->category) {
					$HTML .= '<sup>*</sup>';
				}
			}

			$HTML .= "</b>";
		}

		if ($this->ShowEverything || $this->ShowCategory) {
			$HTML .= ' <a href="/' . $port->category . '/';
			if ($this->Branch != BRANCH_HEAD) {
				$HTML .= '?branch=' . htmlspecialchars($this->Branch);
			}
			$HTML .= '" title="' . _('The category for this port') . '">' . $port->category . '</a>';
		}

		if ($this->ShowEverything || $this->ShowBasicInfo || $this->ShowVersionLine) {
			// indicate if this port has been removed from cvs
			if ($port->IsDeleted()) {
				$HTML .= " " . freshports_Deleted_Icon_Link() . "\n";
			}

			// indicate if this port needs refreshing from CVS
			if ($port->{'needs_refresh'}) {
				$HTML .= " " . freshports_Refresh_Icon_Link() . "\n";
			}

			if ($MarkedAsNew) {
				$HTML .= freshports_New_Icon() . "\n";
			}
		}

		if ($this->ShowEverything || $this->ShowWatchListCount) {
			$HTML .= ' ' . freshports_WatchListCount_Icon_Link() . '=' . $port->WatchListCount();
		}

		if ($this->ShowEverything || $this->ShowBasicInfo || $this->ShowVersionLine) {
			$HTML .= ' ' . freshports_Search_Depends_All($port->category . '/' . $port->port);


			# if this port is, or every has been, vulnerable, display the right skull
			# and a link to the list of all such vulnerabilities
			if ($port->IsVulnerable() || $port->WasVulnerable()) {
				$HTML .= ' ' . freshports_VuXML_Link($port->package_name, $port->IsVulnerable());
			}

			# search for bugs related to this port
			$HTML .= ' ' . freshports_Search_For_Bugs($port->category . '/' . $port->port);

			# report a bug related to this port
			$HTML .= ' ' . freshports_Report_A_Bug($port->category . '/' . $port->port);

			# link to https://repology.org : re https://github.com/FreshPorts/freshports/issues/148
			$HTML .= ' ' . freshports_Repology_Link($port->category . '/' . $port->port);

			$HTML.= ' ' . freshports_Fallout_Link($port->category, $port->port);

			$HTML .=  ' <span class="tooltip">';
			if (empty($port->quarterly_revision)) {

				$HTML .= _('Package not present on quarterly.');
				if (IsSet($port->date_added) && date("Y-m-d", strtotime($port->date_added)) > FirstDateOfCurrentQuarter()) {
					$ToolTipText = _('This port was created during this quarter. It will be in the next quarterly branch but not the current one.');
				} else {
					$ToolTipText = _('This is expected early in the quarter (because the new package repo has not been built yet.). Otherwise, this missing version is most likely a FreshPorts error.');
				}
			} else {
				$HTML .= $port->quarterly_revision;
				$ToolTipText = _('Version of this port present on the latest quarterly branch.');
				if ($port->IsSlavePort()) $ToolTipText .= ' ' . _('NOTE: Slave port - quarterly revision is most likely wrong.');
			}
			$HTML .= '<span class="tooltiptext tooltip-top">' . $ToolTipText;
			$HTML .= '</span></span>';
		}

		#
		# a newer version found upstream by portscout.  See https://github.com/FreshPorts/freshports/issues/626
		# Shown only when there is one; most ports are current, and saying so on
		# every page would be noise.  Links to the maintainer's page on portscout,
		# which did the work.
		#
		if (($this->ShowEverything || $this->ShowUpstream) && !$port->IsDeleted() && $port->LoadUpstream()) {
			$Version = htmlspecialchars($port->upstream_version);

			# portscout names its pages after the maintainer's address.  It comes
			# from outside, so link only to one which looks like an address.
			if (preg_match('/^[a-z0-9._+-]+@[a-z0-9.-]+$/', $port->upstream_maintainer)) {
				$Version = '<a href="https://portscout.freebsd.org/' . htmlspecialchars($port->upstream_maintainer) . '.html" rel="noopener noreferrer">' . $Version . '</a>';
			}

			# No "last checked" date: portscout checks every port daily, and
			# showing it would mean clearing every one of these pages daily.
			if (!empty($port->upstream_discovered)) {
				$ToolTipText = sprintf(_('A newer version was found upstream by portscout, first on %s.'),
				                       $port->upstream_discovered);
			} else {
				$ToolTipText = _('A newer version was found upstream by portscout.');
			}

			$HTML .= ' <span class="tooltip">' . sprintf(_('upstream: %s'), $Version);
			$HTML .= '<span class="tooltiptext tooltip-top">' . $ToolTipText;
			$HTML .= '</span></span>';
		}

		if ($this->ShowEverything || $this->ShowShortDescription || $this->ShowCategory) {
			// this dt was opened before all the icons, just before the start of the version number
			$HTML .= '</dt>';
		}

		# if you add content to this IF statement, you may need to addition more conditions to the if
		if (($this->ShowEverything || $this->ShowBasicInfo || $this->ShowVersionLine) && 
		    ($port->forbidden || $port->broken || $port->deprecated || $port->expiration_date || $port->ignore || $port->restricted || $port->no_cdrom || $port->is_interactive)) {

			# various details about this port
			$HTML .= "<dd>";

			# show forbidden and broken
			if ($port->forbidden) {
				$HTML .= freshports_Forbidden_Icon_Link($port->forbidden)   . ' FORBIDDEN: '  . htmlify(_forDisplay($port->forbidden))  . "<br>";
			}

			if ($port->broken) {
				$HTML .= freshports_Broken_Icon_Link($port->broken)         . ' BROKEN: '     . htmlify(_forDisplay($port->broken))     . "<br>";
			}

			if ($port->deprecated) {
				$HTML .= freshports_Deprecated_Icon_Link($port->deprecated) . ' DEPRECATED: ' . htmlify(_forDisplay($port->deprecated)) . "<br>";
			}

			if ($port->expiration_date) {
				if (date('Y-m-d') >= $port->expiration_date) {
					$HTML .= freshports_Expired_Icon_Link($port->expiration_date) . ' ' . sprintf(_('This port expired on: %s'), $port->expiration_date) . '<br>';
					} else {
					$HTML .= freshports_Expiration_Icon_Link($port->expiration_date) . ' EXPIRATION DATE: ' . $port->expiration_date . '<br>';
				}
			}

			if ($port->ignore) {
				$HTML .= freshports_Ignore_Icon_Link($port->ignore)         . ' IGNORE: '     . htmlify(_forDisplay($port->ignore))     . '<br>';
			}

			if ($port->restricted) {
				$HTML .= freshports_Restricted_Icon_Link($port->restricted) . ' RESTRICTED: ' . htmlify(_forDisplay($port->restricted)) . '<br>';
			}

			if ($port->no_cdrom) {
				$HTML .= freshports_No_CDROM_Icon_Link($port->no_cdrom)      . ' NO CDROM: '  . htmlify(_forDisplay($port->no_cdrom))   . '<br>';
			}

			if ($port->is_interactive) {
				$HTML .= freshports_Is_Interactive_Icon_Link($port->is_interactive) . ' IS INTERACTIVE: '  . htmlify(_forDisplay($port->is_interactive)) . '<br>';
			}

			$HTML .= "</dd>";
		}

		// maintainer
		if ($port->maintainer && ($this->ShowMaintainedBy || $this->ShowEverything)) {
			if (strtolower($port->maintainer) == UNMAINTAINTED_ADDRESS) {
				$HTML .= '<dt class="nomaintainer">' . _('There is no maintainer for this port.') . '</dt>';
				$MailingList  = '<a href="' . MAILTO . ':' . freshportsObscureHTML($port->maintainer);
				$MailingList .= '?subject=FreeBSD%20Port:%20' . $port->category . '/' . $port->port . '" title="' . _('email the FreeBSD Ports mailing list') . '">';
				$MailingList .= freshportsObscureHTML($port->maintainer) . '</a>';
				$HTML .= '<dd>' . sprintf(_('Any concerns regarding this port should be directed to the FreeBSD Ports mailing list via %s'), $MailingList) . ' ' . freshports_Search_Maintainer($port->maintainer) . '</dd>';
			} else {
				$HTML .= '<dt><b>';

				$HTML .= _('Maintainer:') . '</b> <a href="' . MAILTO . ':' . freshportsObscureHTML($port->maintainer);
				$HTML .= '?subject=FreeBSD%20Port:%20' . $port->category . '/' . $port->port . '" title="' . _('email the maintainer') . '">';
				$HTML .= freshportsObscureHTML($port->maintainer) . '</a> ';
				$HTML .= freshports_Search_Maintainer($port->maintainer) . '</dt>';
			}

		}

		// there are only a few places we want to show the last change.
		// e.g. www/watch.php
		// therefore, we do not check ShowEverything here
		if ($this->ShowLastChange) {
			$HTML .= "<dt>\n";
			if ($port->updated != 0) {
				$HTML .= _('last change committed by') . '&nbsp;';

				#
				# THIS CODE IS SIMILAR TO THAT IN classes/display_commit.php & include/freshports.php
				#
				#
				# the committer may not be the author
				# committer name and author name came into the database with git.
				# For other commits, such as git or cvs, those fields will not be present.
				# committer will always be present.
				#
				$CommitterIsNotAuthor = !empty($port->author_name) && !empty($port->committer_name) && $port->author_name != $port->committer_name;

				# if no author name, it's an older commit, and we have only committer
				if (empty($port->committer_name)) {
					$HTML .= freshports_CommitterEmailLink_Old($port->committer);
				} else {
					$HTML .= freshports_AuthorEmailLink($port->committer_name, $port->committer_email);
					# display the committer id, just because
					$HTML .= '&nbsp;(' . $port->committer . ')';
				}

				# after the committer, display a search-by-commiter link
				$HTML .= '&nbsp;' . freshports_Search_Committer($port->committer);

				if ($CommitterIsNotAuthor) {
					$HTML .= '&nbsp;' . _('Author:') . '&nbsp;' . freshports_AuthorEmailLink($port->author_name, $port->author_email);
				}



				$HTML .= ' ' . sprintf(_('on %s'), $port->updated) . "\n";

				$HTML .= freshports_Email_Link($port->message_id);

				if ($port->EncodingLosses()) {
					$HTML .= ' ' . freshports_Encoding_Errors_Link();
				}

				$HTML .= ' ' . freshports_Commit_Link($port->message_id);
				$HTML .= ' ' . freshports_Commit_Link_Port($port->message_id, $port->category, $port->port);

				GLOBAL $freshports_CommitMsgMaxNumOfLinesToShow;

				$HTML .= freshports_PortDescriptionPrint($port->update_description, $port->encoding_losses,
			 				$freshports_CommitMsgMaxNumOfLinesToShow,
			 				freshports_MoreCommitMsgToShow($port->message_id,
							$freshports_CommitMsgMaxNumOfLinesToShow));
			} else {
				$HTML .= _('no changes recorded in FreshPorts') . "<br>\n";
			}
			$HTML .= "</dt>\n";
		}

		# show the date added, if asked

		if ($this->ShowDateAdded || $this->ShowEverything) {
			$HTML .= '<dt><b>' . _('Port Added:') . '</b> ';
			if ($port->date_added) {
				$HTML .= FormatTime($port->date_added, 0, "Y-m-d H:i:s");
			} else {
				$HTML .= _('unknown');
			}
			$HTML .= "</dt>\n";
		}

		# show the date modified, if asked

		if ($this->ShowLastCommitDate || $this->ShowEverything) {
			$HTML .= '<dt><b>' . _('Last Update:') . '</b> ';
			if ($port->last_commit_date) {
				$HTML .= FormatTime($port->last_commit_date, 0, "Y-m-d H:i:s");
			} else {
				$HTML .= _('unknown');
			}
			$HTML .= "</dt>\n";

			# not on a quarterly branch, which gets only some of the updates
			if (($this->ShowUpdateFrequency || $this->ShowEverything) && $this->Branch == BRANCH_HEAD && !$port->IsDeleted()) {
				$HTML .= $this->UpdateFrequency();
			}

			if (!empty($port->message_id)) {
				#
				# Checking for freebsd.org in the message id harks back to subversion days.
				# That's when FreshPorts received and parsed emails from the mailing lists.
				# Message-ID was taken from the email headers.
				# Thus, this if is checking to see if this is a subversion email, and if not, assume it is a git commit.
				# However, there is a another class of commits which did not store message_id.
				# When that column was added, existing commits were given a value similar to: fp1.9826@dev.null.freshports.org
				# This if says: if not a subversion commit, display the git commit.
				# e.g. https://www.freshports.org/devel/mips64orion-rtems-gdb/
				#
				if (strpos($port->message_id, LOOKS_LIKE_SUBVERSON) === false && strpos($port->message_id, PREDATES_MESSAGE_ID) === false) {
				# !empty($port->commit_hash_short)) {
					$HTML .= '<dt><b>' . _('Commit Hash:') . '</b> ';
					$HTML .= freshports_git_commit_Link_Hash($port->svn_revision, $port->commit_hash_short, $port->repo_hostname, $port->path_to_repo);
				} else {
					$HTML .= '<dt><b>' . _('SVN Revision:') . '</b> ';
					if (isset($port->svn_revision) && freshports_svn_commit_git_hash($port->commit_hash)) {
						# the revision number, linked to its git commit (#661)
						$HTML .= freshports_git_commit_Link_Hash($port->commit_hash, $port->svn_revision, DEFAULT_GIT_REPO, freshports_git_path_for_svn_path($port->path_to_repo));
					} elseif (isset($port->svn_revision)) {
						$HTML .= freshports_svnweb_ChangeSet_Link_Text($port->svn_revision, $port->repo_hostname, $port->path_to_repo);
					} else {
						$HTML .= _('UNKNOWN');
					}
				}
				$HTML .= "</dt>\n";
			}
		}

		if ($this->ShowEverything || $this->ShowBasicInfo) {
			# this is interesting... I do not recall writing this.
			# I wonder if it works.

			$HTML .= PeopleWatchingThisPortAlsoWatch($this->db, $port->element_id);

			if ($port->categories) {
				// remove the primary category and remove any double spaces or trailing/leading spaces
				// this ensures that explode gives us the right stuff
				if (IsSet($port->category_looking_at)) {
					$CategoryToRemove = $port->category_looking_at;
				} else {
					$CategoryToRemove = $port->category;
				}

				# display the other categories, if they exist.
				$CategoriesArray = array_diff(explode(" ", $port->categories), array($CategoryToRemove));
				$Count = count($CategoriesArray);
				if ($Count > 0) {
					$OtherCategories = '<dt><b>' . _('Also Listed In:') . '</b> ';

					# sort the list by name
					asort($CategoriesArray);

					foreach ($CategoriesArray as $Category) {
						$OtherCategories .= '<a href="/' . $Category . '/';
						if ($this->Branch != BRANCH_HEAD) {
							$OtherCategories .= '?branch=' . htmlspecialchars($this->Branch);
						}
						$OtherCategories .= '">' . $Category . '</a> ';
					}

					# get rid of that trailing space from above.
					$HTML .= rtrim($OtherCategories) . "</dt>\n";
				}
			}

			$HTML .= '<dt><b>' . _('License:') . '</b> ';
			if ($port->license) {
			        $HTML .= htmlentities($port->license);
			} else {
			        $HTML .= _('not specified in port');
			}

			$HTML .= "</dt>\n";
		}


		# sometimes the description can get very wide. This causes problems on mobile.
		if ($this->ShowDescriptionLong || $this->ShowEverything) {
			# homepage is not always present. e.g. security/gnome-keyring
			if ($port->homepage) {
				$HTML .= '<dt class="www">WWW: </dt>';
				foreach (preg_split('/\s+/', $port->homepage, -1, PREG_SPLIT_NO_EMPTY) as $page) {
					$HTML .= '<dd class="www-description"><a href="' . _forDisplay($page) . '" title="' . _('Homepage for this port') . '">' . _forDisplay($page) . '</a>';
				}
				$HTML .= '</dd>';
			}
			$HTML .= '<dt class="description" id="description">' . _('Description:') . freshports_AnchorLink('description') . '</dt><dd class="port-description">' . htmlify(_forDisplay($port->long_description)) . '</dd>';
		}

		# this if covers several items, and wraps them in dt tags
		# this if could be consolidated, but I've just copied the conditions from the if statements contained herein
		if (($this->ShowChangesLink || $this->ShowEverything) || ($port->PackageExists() && ($this->ShowPackageLink || $this->ShowEverything)) || ($port->homepage && ($this->ShowHomepageLink || $this->ShowEverything))) {
			$HTML .= '<dt>';

			if ($port->homepage && ($this->ShowHomepageLink || $this->ShowEverything)) {
				foreach (preg_split('/\s+/', $port->homepage, -1, PREG_SPLIT_NO_EMPTY) as $page) {
					$HTML .= '<a href="' . _forDisplay($page) . '" title="' . _('Homepage for this port') . '">' . freshports_Homepage_Icon() . '</a>';
				}
				$HTML .= '&nbsp;&nbsp;&nbsp;&nbsp;';
			}

			if ($this->ShowChangesLink || $this->ShowEverything) {
				# we link to both svn and git because we can
				# we could reduce this to just one link at some time in the future.
				$HTML .= $this->_link_to_repo_git_freebsd();
				$HTML .= ICON_SEPARATOR;
				$HTML .= $this->_link_to_repo_git_codeberg();
				$HTML .= ICON_SEPARATOR;
				$HTML .= $this->_link_to_repo_git_github();
				$HTML .= ICON_SEPARATOR;
				$HTML .= $this->_link_to_repo_git_gitlab();
				$HTML .= ICON_SEPARATOR;
				if (IsSet($port->{'date_added'}) && strtotime($port->{'date_added'}) < strtotime(LAST_SUBVERSION_COMMIT)) {
					$HTML .= $this->link_to_repo_svn();
				} else {
					$HTML .= $this->link_to_repo_svn_greyed();
				}
			}

			if ($port->PackageExists() && ($this->ShowPackageLink || $this->ShowEverything)) {
				// package
				$HTML .= ' <b>:</b> ';
				$HTML .= '<a href="' . FRESHPORTS_FREEBSD_FTP_URL . '/' . freshports_PackageVersion($port->version, $port->revision, $port->epoch);
				$HTML .= '.tgz">' . _('Package') . '</a>';
			}

			$HTML .= '</dt>';
		}

		# Grab the data used for both man pages and pkg-plist, but only when
		# one of them will be shown: Display() runs for every port on list,
		# search, and watch list pages, which show neither.
		$ShowManPages = $this->ShowManPageLinks || $this->ShowEverything;
		$ShowPlist    = defined('CONFIGUREPLISTSHOW') && ($this->ShowConfigurePlist || $this->ShowEverything);
		if ($ShowManPages || $ShowPlist) {
			$ConfigurePlist = new PortConfigurePlist( $this->db );
			$NumRows = $ConfigurePlist->FetchInitialise( $this->port->id );

			if ($ShowManPages) {
				$HTML .= $this->ShowManPageLinks($ConfigurePlist, $NumRows);
			}

			if ($ShowPlist) {
				$HTML .= $this->ShowConfigurePlist($ConfigurePlist, $NumRows);
			}
		}

        # output use_rc_subr, if provided.
        #
        if ($this->ShowEverything|| $this->ShowBasicInfo) {
            $HTML .= '<dt><b>USE_RC_SUBR (' . _('Service Scripts') . ')</b></dt><dd>';
            $HTML .= $this->html_use_rc_subr($this->port->use_rc_subr ? $this->port->use_rc_subr : _('no SUBR information found for this port'));
            $HTML .= '</dd>';
        }

        if ($this->ShowEverything || $this->ShowBasicInfo) {
			// pkg_plist_library_matches is a JSON array
			if (!empty($port->pkg_plist_library_matches)) {
				$lib_depends = json_decode($port->pkg_plist_library_matches, true);
				$HasLibraries = is_array($lib_depends) && count($lib_depends) > 0;
			}
			$HTML .= '<dt class="pkg-plist"><b>' . _('Dependency lines') . '</b>:</dt>';
			$HTML .= '<dd class="pkg-plist">' . "\n";

			if (!empty($HasLibraries)) {
				$HTML .= '<ul class="pkg-plist"><li>' . sprintf(_('For %s depends:'), 'RUN/BUILD');
			}

			$HTML .= '<ul class="pkg-plist">';
			$HTML .= '<li class="file">' . $this->DisplayDependencyLine();
			$HTML .= '</li></ul>';

			if (!empty($HasLibraries)) {
				# close tags for RUN/BUILD depends
				$HTML .= "</li></ul>\n";
				# open tags for LIB DEPEND
				$HTML .= '<ul class="pkg-plist"><li>' . sprintf(_('For %s depends:'), 'LIB');
				$HTML .= '<ul class="pkg-plist">';
			}

			if (!empty($HasLibraries)) {
				foreach($lib_depends as $library) {
					# XXX this span should be replaced with some CSS
					$HTML .= '<li>' . preg_replace('/^lib\//', '', $library) . ':' . $this->DisplayPlainText() . '</li>';
				}

				# close tags for RUN/BUILD depends
				$HTML .= "</ul></li></ul>\n";
			}

			$HTML .= '</dd>';
		}

		# if there are conflicts
		if (($this->ShowEverything || $this->ShowConflicts) && ($port->conflicts || $port->conflicts_build || $port->conflicts_install)) {
			$HTML .= '<dt id="conflicts"><b>' . _('Conflicts:') . '</b>' . freshports_AnchorLink('conflicts') . '</dt>';

			# links to the ports each entry matches; see CONFLICTS_LINK_TO_PORTS
			$matches = null;
			if (CONFLICTS_LINK_TO_PORTS) {
				$port->ConflictMatches();
				$matches = $port->conflicts_matches;
			}

			if ($port->conflicts) {
				$HTML .= "<dd>CONFLICTS:";
				$HTML .= $this->htmlConflicts($port->conflicts, $matches['conflicts'] ?? null);
				$HTML .= "\n</dd>\n";
			}

			if ($port->conflicts_build) {
				$HTML .= "<dd>CONFLICTS_BUILD:";
				$HTML .= $this->htmlConflicts($port->conflicts_build, $matches['conflicts_build'] ?? null);
				$HTML .= "\n</dd>\n";
			}

			if ($port->conflicts_install) {
				$HTML .= "<dd>CONFLICTS_INSTALL:";
				$HTML .= $this->htmlConflicts($port->conflicts_install, $matches['conflicts_install'] ?? null);
				$HTML .= "\n</dd>\n";
			}

			$HTML .= "\n";
		}




		# only show if we're meant to show, and if the port has not been deleted.
		if ($this->ShowPackageLink || $this->ShowEverything) {
#			$HTML .= "\n</dl><dl>\n";
			if ($port->IsDeleted()) {
				$HTML .= '<dt>' . _('No installation instructions:') . '</dt><dd>' . _('This port has been deleted.') . '</dd>';
			} else {
				$HTML .= '<dt' . $this->SectionID('add') . '><b>' . _('To install <a href="/faq.php#port" title="what is a port?">the port</a>:') . '</b>' . $this->SectionAnchorLink('add') . '</dt><dd> <kbd class="code">cd /usr/ports/'  . $port->category . '/' . $port->port . '/ && make install clean</kbd></dd>';
				#
				# USES=kmod ports build a kernel module, and Mk/Uses/kmod.mk stops
				# the build unless the kernel source is in /usr/src or SRC_TOP.
				# Say so before someone finds out the hard way - see #365
				#
				if ($port->UsesKmod()) {
					$HTML .= '<dd>' . sprintf(_('Building this port needs the FreeBSD kernel source in %1$s, or in the directory %2$s names.'), '<kbd class="code">/usr/src</kbd>', '<kbd class="code">SRC_TOP</kbd>') . '</dd>';
				}
				if (IsSet($port->no_package) && $port->no_package != '') {
					$HTML .= '<dt><b>' . _('No <a href="/faq.php#package" title="what is a package?">package</a> is available:') . '</b> ' . $port->no_package . '</dt>';
				} else {
					if ($port->forbidden || $port->broken || $port->ignore || $port->restricted || !$port->PackageIsAvailable()) {
						$HTML .= '<dt>' . _('We doubt a <b><a href="/faq.php#package" title="what is a package?">package</a></b> is available for this port because we see it marked as:') . '</dt><dd>';

						$HTML .= "<ul>\n";
						if ($port->forbidden)  $HTML .= '<li><b>' . _('Forbidden') . '</b></li>';
						if ($port->broken)     $HTML .= '<li><b>' . _('Broken') . '</b></li>';
						if ($port->ignore)     $HTML .= '<li><b>' . _('Ignore') . '</b></li>';
						if ($port->restricted) $HTML .= '<li><b>' . _('Restricted') . '</b></li>';
						if (!$port->PackageIsAvailable()) $HTML .= '<li><b>' . _('Package not available') . '</b></li>';

						$HTML .= "</ul>\n";
						$HTML .= _('Packages are normally not provided for ports that are marked as above.') . '</dd>';
					}
					$HTML .= '<dt><b>' . _('To add the <a href="/faq.php#package" title="what is a package?">package</a>, run one of these commands:') . '</b></dt>';
					$HTML .= '<dd><ul><li><kbd class="code">pkg install ' . $port->category . '/' . $port->port . '</kbd></li>';
					$HTML .= '<li><kbd class="code">pkg install ' . $port->package_name . '</kbd></li></ul>';
					$HTML .= _('NOTE: If this package has multiple flavors (see below), then use one of them instead of the name specified above.');

					if ($this->Is_A_Python_Port_Prefix($matches)) {
						$HTML .= '<br>' . sprintf(_('NOTE: This is a Python port. Instead of %s listed in the above command, you can pick from the names under the <a href="#packages">Packages</a> section.'), '<kbd class="code">' . $port->package_name . '</kbd>');
					}
					$HTML .= '</dd>';
				}
			}

			$HTML .= '<dt class="pkgname"><b>PKGNAME:</b> ';
			if ($port->PackageIsAvailable()) {
			  $HTML .= '<span class="pkgname">' . $port->package_name . '</span>';
			} else {
			  $HTML .= sprintf(_('there is no package for this port: %s'), '<span class="file">' . $port->PackageNotAvailableReason() . '</span>');
			}
			$HTML .= '</dt>';

			$HTML .= $this->ShowPackageFlavors();

			if ($port->only_for_archs) {
			  $HTML .= '<dt><b>ONLY_FOR_ARCHS:</b> ';
			  $HTML .= '<span class="only_for_archs">' . htmlify($port->only_for_archs) . '</span>';
			  $HTML .= '</dt>';
			}

			if ($port->not_for_archs) {
			  $HTML .= '<dt><b>NOT_FOR_ARCHS:</b> ';
			  $HTML .= htmlify($port->not_for_archs);
			  $HTML .= '</dt>';
			}

			if ($this->ShowEverything || $this->ShowDistInfo) {
				$HTML .= '<dt id="distinfo"><b>distinfo:</b>' . freshports_AnchorLink('distinfo') . '</dt>';

				if ($port->distinfo) {
					$distinfo_line_count = substr_count( $port->distinfo, "\n" );
					if ($distinfo_line_count <= DISTINFO_LINES) {
						$HTML .= '<dd class="distinfo">';
						$HTML .= $port->distinfo;
						$HTML .= '</dd>';
					} else {
						# show only the first three lines, collpse the rest
						$nth_line = $this->strpos_nth($port->distinfo, "\n", 3);

						$HTML .= '<dd class="distinfo">';
						$HTML .= substr($port->distinfo, 0, $nth_line);
						$HTML .= '<p><a href="#" id="distinfo-Extra-show" class="showLink" onclick="showHide(\'distinfo-Extra\');return false;">' . sprintf(_('Expand this list (%d items)'), $distinfo_line_count - DISTINFO_LINES + 1) . '</a></p>';
						$HTML .= '</dd>';

						$HTML .= '<dd id="distinfo-Extra" class="more distinfo">';
						$HTML .= '<p><a href="#" id="distinfo-Extra-hide" class="hideLink" onclick="showHide(\'distinfo-Extra\');return false;">' . _('Collapse this list.') . '</a></p>';
						$HTML .= substr($port->distinfo, $nth_line + 1);

						$HTML .= '<p><a href="#" class="hideLink" onclick="showHide(\'distinfo-Extra\');return false;">' . _('Collapse this list.') . '</a></p>';
						$HTML .= '</dd>';
					}
				} else {
					$HTML .= '<dd>' . _('There is no distinfo for this port.') . "</dd>\n";
				}
			}


		}
		###################################################
		### END of items for SetDetailsBeforePackages() ###
		###################################################


		###############################################
		### START of items for SetDetailsPackages() ###
		###############################################

		if ($this->ShowEverything || $this->ShowPackages) {
			$packages = new Packages($this->db);
			$numrows = $packages->Fetch($this->port->id);

			if ($numrows > 0) {
				# if we have multiple packages, we create an enclosing table
				# At some time, it seemed like knowing we had $MultiplePackageNames... but that var is never used.
				$MultiplePackageNames = count($packages->packages) > 1;

				if (1) { # showing new format for packages table.
					$packages_array = array();
					foreach ($packages->packages as $package_name => $package) {

						$archs = $packages->GetListOfArchs($package);
						$Previous_ABI_Prefix = '';
						foreach ($package as $package_line) {
							# convert FreeBSD:13:aarch64 to FreeBSD:13
							$abi_prefix = substr($package_line['abi'], 0, strrpos($package_line['abi'], ':'));
							$arch       = substr($package_line['abi'],    strrpos($package_line['abi'], ':') + 1);

							$package_version_latest    = empty($package_line['package_version_latest'])    ? '-' : $package_line['package_version_latest'];
							$package_version_quarterly = empty($package_line['package_version_quarterly']) ? '-' : $package_line['package_version_quarterly'];

							$packages_array[$package_name][$abi_prefix . ':latest']   [$arch]['version'] = $package_version_latest;
							$packages_array[$package_name][$abi_prefix . ':quarterly'][$arch]['version'] = $package_version_quarterly;

							$packages_array[$package_name][$abi_prefix . ':latest'][$arch]['title'] = $this->packageToolTipText($package_line['last_checked_latest'], $package_line['repo_date_latest'], $package_line['processed_date_latest']);
							$packages_array[$package_name][$abi_prefix . ':latest'][$arch]['class'] = 'class="version ' . ($package_version_latest == '-' ? 'noversion' : '');

							$packages_array[$package_name][$abi_prefix . ':quarterly'][$arch]['title'] = $this->packageToolTipText($package_line['last_checked_quarterly'], $package_line['repo_date_quarterly'], $package_line['processed_date_quarterly']);
							$packages_array[$package_name][$abi_prefix . ':quarterly'][$arch]['class'] = 'class="version ' . ($package_version_quarterly == '-' ? 'noversion' : '');

							# a repo pkg.freebsd.org still has but no longer builds (#751)
							$packages_array[$package_name][$abi_prefix . ':latest']   [$arch]['stale_days'] = $this->packageRepoStaleDays($package_line['repo_date_latest']);
							$packages_array[$package_name][$abi_prefix . ':quarterly'][$arch]['stale_days'] = $this->packageRepoStaleDays($package_line['repo_date_quarterly']);
						}

					}


					# Now let's convert $packages_array into HTML

					$HTML .= '<dt id="packages" class="h3"><hr><b>' . _('Packages') . '</b> ' . _('(timestamps in pop-ups are UTC):') . freshports_AnchorLink('packages') . '</dt>';
					$HTML .= '<dd>';
					$HTML .= '<div class="scrollmenu">';
					
					# we try to sort the packages by name, which is not always a regular sort.
					# e.g. array('py39-Jinja2', 'py27-Jinja2', 'py37-Jinja2', 'py311-Jinja2')
					# should be sorted as Array( py27-Jinja2, py37-Jinja2, py39-Jinja2, py311-Jinja2)
					# But that does not apply to all ports.
					# This only applies to packages with lettternumber- prefixes, such as Python.
					#

					$package_names = array_keys($packages_array);
					if (count($package_names) > 1 && $this->port->UsesPython()) {
						$package_names = pkg_prefix_sort($package_names);
					}

					# label each ABI row: CURRENT, or EOL for a FreeBSD major
					# version no longer supported (see Packages::ReleaseStatus)
					$packages->FetchSupportedReleases();

					# here, we access the data in package name sorted order
					# it's easier to sort the names along, then used that to access the data.
					foreach ($package_names as $key => $package_name) {
						# get the package data for this package name
						$package = $packages_array[$package_name];
						$HTML .= '<table class="packages"><caption>' . $package_name . '</caption><tr><th>ABI</th>';


						foreach ($archs as $arch) {
							$HTML .= '<th>' . $arch . '</th>';
						}
						$HTML .= '</tr>';

						#
						# Packages are not built for the quarterly branch of FreeBSD
						# CURRENT, so that row would only ever show "-" (#554).  Skip it.
						# CURRENT is the major version of branch 'main' in
						# supported_releases (#743), e.g. FreeBSD:16:quarterly.
						# If that is unknown (empty table, failed query), show every row.
						#
						$CurrentQuarterly = isset($packages->CurrentMajor)
							? 'FreeBSD:' . $packages->CurrentMajor . ':quarterly'
							: null;
						foreach ($package as $ABI => $ABI_q_l) {
							if ($ABI === $CurrentQuarterly) {
								continue;
							}
							#
							# The label is a word, not just a colour: blue for CURRENT,
							# orange for EOL, and an EOL row is dimmed.  "n/a" and "-"
							# in the version cells keep their meanings.
							#
							$ABI_parts = explode(':', $ABI);
							$major     = $ABI_parts[1] ?? '';
							$ReleaseStatus = $packages->ReleaseStatus($ABI);
							switch ($ReleaseStatus) {
								case 'current':
									$HTML .= '<tr class="abi-current">';
									$HTML .= '<td>' . $ABI . ' <span class="abi-label abi-label-current" title="'
										. htmlspecialchars(sprintf(_('FreeBSD %s is -CURRENT, the development branch'), $major)) . '">'
										. _('CURRENT') . '</span></td>';
									break;

								case 'eol':
									$HTML .= '<tr class="abi-eol">';
									$HTML .= '<td><span class="abi-name">' . $ABI . '</span> <span class="abi-label abi-label-eol" title="'
										. htmlspecialchars(sprintf(_('FreeBSD %s is no longer supported (end of life)'), $major)) . '">'
										. _('EOL') . '</span></td>';
									break;

								default:
									$HTML .= '<tr>';
									$HTML .= '<td>' . $ABI . '</td>';
							}

							foreach ($archs as $arch) {
								$StaleDays = 0;
								if (isset($ABI_q_l[$arch]['version'])) {
									$version   = $ABI_q_l[$arch]['version'];
									$title     = $ABI_q_l[$arch]['title'];
									$StaleDays = $ABI_q_l[$arch]['stale_days'];
								} else {
									$version = 'n/a';
									$title = 'n/a';
								}

								#
								# A repo pkg.freebsd.org still has but has not rebuilt for
								# PACKAGES_STALE_REPO_DAYS (#751), e.g. FreeBSD:14:armv7:
								# its version is dimmed and followed by the word "stale",
								# and the pop-up says how long ago it was built.  Not on
								# an EOL row, which already says why, and not on "-",
								# which already means there is no package.
								#
								$classes = 'version';
								$label   = '';
								if ($version == '-') {
									$classes .= ' noversion';
								} elseif ($StaleDays > 0 && $ReleaseStatus != 'eol') {
									$classes .= ' stale';
									// TRANSLATORS: a short label after a package version, meaning its repo is no longer rebuilt
									$label    =' <span class="abi-label abi-label-stale">' . _('stale') . '</span>';
								}
								if ($StaleDays > 0) {
									$title = sprintf(_('This repo has not been rebuilt for %d days.'), $StaleDays) . "\n" . $title;
								}

								$HTML .= '<td tabindex="-1" class="' . $classes . '" data-title="' . $title . '">';
								if ($label == '') {
									$HTML .= $version;
								} else {
									$HTML .= '<span class="pkg-version">' . $version . '</span>' . $label;
								}
								$HTML .= '</td>';
							}
							$HTML .= '</tr>';
						}
						$HTML .= '</table>';

						if (count($packages_array) > 1) {
							$HTML .= '&nbsp';
							if (count($packages_array) % 2 == 0) {
								$HTML .= '<br><br>';
							}
						}
					}
					$HTML .= '</div>';
					$HTML .= '</dd>';

				} else {
					# use the old version
					$HTML .= '<dt id="packages" class="h3"><hr><b>' . _('Packages') . '</b> ' . _('(timestamps in pop-ups are UTC):') . freshports_AnchorLink('packages') . '</dt>';
					$HTML .= '<dd>';
					$HTML .= '<div class="scrollmenu">';

					# if we have multiple packages, we create an enclosing table
					$MultiplePackageNames = count($packages->packages) > 1;


					foreach ($packages->packages as $package_name => $package) {

						$HTML .= '<table class="packages"><caption>' . $package_name . '</caption><tr><th>ABI</th><th>latest</th><th>quarterly</th></tr>';
						foreach ($package as $package_line) {

							if ($Debug) {
								echo '<pre>';
								var_export($package_line);
								echo '</pre>';
							}

							# All values of active ABI are returned (e.g. FreeBSD:12:amd64
							# package_version will be empty if the port is not build for that ABI

							$package_version_latest = empty($package_line['package_version_latest']) ? '-' : $package_line['package_version_latest'];
							$package_version_quarterly = empty($package_line['package_version_quarterly']) ? '-' : $package_line['package_version_quarterly'];

							$HTML .= '<tr><td>' . $package_line['abi'] . '</td>';

							# If showing a - for the version, center align it
							$title = $this->packageToolTipText($package_line['last_checked_latest'], $package_line['repo_date_latest'], $package_line['processed_date_latest']);
							$HTML .= '<td tabindex="-1" class="version ' . ($package_version_latest == '-' ? 'noversion' : '') . '" data-title="' . $title . '">';
							$HTML .= $package_version_latest;
							$HTML .= '</td>';

							$title = $this->packageToolTipText($package_line['last_checked_quarterly'], $package_line['repo_date_quarterly'], $package_line['processed_date_quarterly']);
							$HTML .= '<td tabindex="-1" class="version ' . ($package_version_quarterly == '-' ? 'noversion' : '') . '" data-title="' . $title . '">';
							$HTML .= $package_version_quarterly;
							$HTML .= '</td>';
							$HTML .= '</tr>';
						}
						$HTML .= '</table>&nbsp;';

					}
					$HTML .= '</div>';
					$HTML .= '</dd>';
				}
			} else {
				$HTML .= '<dt id="packages"><hr><b>' . _('No package information for this port in our database') . '</b>' . freshports_AnchorLink('packages') . '</dt>';
				$HTML .= '<dd>' . _('Sometimes this happens. Not all ports have packages.');
				if ($MarkedAsNew) {
					$HTML .= ' ' . _('This is doubly so for new ports, like this one.');
				} else {
					$HTML .= ' ' . sprintf(_('Perhaps there is a build error. Check the fallout link: %s'), freshports_Fallout_Link($port->category, $port->port));
				}
				$HTML .= '</dd>';
			}
		}

		if ($this->ShowEverything || $this->ShowMasterSlave) {
			#
			# Display our master port
			#

			$MasterSlave = new MasterSlave($port->dbh);
			$NumRows = $MasterSlave->FetchByMaster($port->category . '/' . $port->port);

			if ($port->IsSlavePort() || $NumRows > 0) {
#				$HTML .= "\n</dl><hr>\n<dl>";
			}

			if ($port->IsSlavePort()) {
				$HTML .= '<dt><span class="masterport" id="masterport"><b>' . _('Master port') . '</b>: </span>';
				list($MyCategory, $MyPort) = explode('/', $port->master_port);
				$HTML .= '<span class="port">' . freshports_link_to_port($MyCategory, $MyPort, $this->Branch) . '</span>';
				$HTML .= freshports_AnchorLink('masterport') . "</dt>\n";
			}

			#
			# Display our slave ports
			#

			if ($NumRows > 0) {
				$HTML .= '<dt><span class="slaveports" id="slaveports">' . _('Slave ports:') . '</span>' . freshports_AnchorLink('slaveports') . '</dt><dd>' . "\n" . '<ol class="slaveports">';
				for ($i = 0; $i < $NumRows; $i++) {
					$MasterSlave->FetchNth($i);
					$HTML .= '<li>' . freshports_link_to_port($MasterSlave->slave_category_name, $MasterSlave->slave_port_name, $this->Branch) . '</li>';
				}
				$HTML .= "</ol></dd>\n";
			}
		}

		if ($this->ShowDepends || $this->ShowEverything) {
#			$HTML .= "</dl>\n<hr><dl>\n";
			$Dependencies = $this->DependencySections( $port );

			if ($Dependencies !== '') {
				$HTML .= '<dt class="h2" id="dependencies">' . _('Dependencies') . freshports_AnchorLink('dependencies') . '</dt>';
				$HTML .= '<dt class="notice">' . _('NOTE: FreshPorts displays only information on required and default dependencies.  Optional dependencies are not covered.') . '</dt>';

				# everything it needs, and everything those need - #109
				if (!$port->IsDeleted() && ($port->depends_build || $port->depends_run || $port->depends_lib || $port->fetch_depends || $port->patch_depends || $port->extract_depends || $port->build_run_depends)) {
					$HTML .= '<dt><a href="/dependencies.php?port=' . urlencode($port->category . '/' . $port->port) . '" rel="nofollow">' .
					         ($this->Branch == BRANCH_HEAD ? _('All dependencies, including the dependencies of these ports')
					                                       : _('All dependencies on head, including the dependencies of these ports')) . '</a></dt>';
				}

				$HTML .= $Dependencies;
			} else {
				$HTML .= '<dt class="h3" id="dependencies">' . _('This port has no dependencies.') . freshports_AnchorLink('dependencies') . '</dt>';
			}

			# XXX when adding new depends above, be sure to update the arrays in DependencySections() and ShowDependencies()

			$HTML .= $this->ShowDependencies( $port );
		}


		if ($this->ShowEverything || $this->ShowConfig) {
#			$HTML .= "\n<dl>";
			$HTML .= '<dt id="config"><hr>' . "\n" . '<b>' . _('Configuration Options') . '</b>:' . freshports_AnchorLink('config') . '</dt>' . "\n" . '<dd class="config">';
			if ($port->showconfig) {
				$HTML .= $port->showconfig;
			} else {
				$HTML .= '     ' . _('No options to configure');
			}
			$HTML .= "</dd>";

			$HTML .= '<dt id="options"><b>' . _('Options name') . '</b>:' . freshports_AnchorLink('options') . '</dt>' . "\n" . '<dd class="options">';
			if (!empty($port->options_name)) {
				$HTML .= $port->options_name;
			} else {
				$HTML .= _('N/A');
			}
			$HTML .= "</dd>";
		}

		if (($this->ShowEverything || $this->ShowUses) && $port->uses) {
#			$HTML .= '</dl><hr><dl>';
			$HTML .= '<dt id="uses"><b>USES:</b>' . freshports_AnchorLink('uses') . '</dt>' . "\n" . '<dd class="uses">';
			$HTML .= $port->uses;
			$HTML .= "</dd>\n";
#			$HTML .= "</dl>\n<hr>\n<dl>";
		}

		if (($this->ShowEverything || $this->ShowPKGMessage)) {
			if ($port->pkgmessage) {
				$HTML .= $this->_pkgmessage($port);
			} else {
				$HTML .= '<dt' . $this->SectionID('message') . '><b>pkg-message:</b>' . $this->SectionAnchorLink('message') . '</dt><dd>' . _('FreshPorts was unable to extract/find any pkg message') . '</dd>';
			}
		}

		if ($this->ShowEverything || $this->ShowMasterSites) {
			$HTML .= '<dt id="sites"><b>' . _('Master Sites:') . '</b>' . freshports_AnchorLink('sites') . '</dt>' . "\n";

			if (!empty($port->master_sites)) {

				$MasterSites = explode(' ', $port->master_sites);
				asort($MasterSites);

				$HTML .= '<dd><a href="#" id="mastersites-Extra-show" class="showLink" onclick="showHide(\'mastersites-Extra\');return false;">' . sprintf(_('Expand this list (%d items)'), count($MasterSites)) . '</a>';
				$HTML .= '<dd id="mastersites-Extra" class="more mastersites">';
				$HTML .= '<a href="#" id="mastersites-Extra-hide" class="hideLink" onclick="showHide(\'mastersites-Extra\');return false;">' . _('Collapse this list.') . '</a>';
				$HTML .= '<ol class="mastersites" id="mastersites">' . "\n";

				foreach ($MasterSites as $Site) {
					$HTML .= '<li>' . htmlify(_forDisplay($Site)) . "</li>\n";
			  	}

				$HTML .= '</ol>';
				$HTML .= '<a href="#" class="hideLink" onclick="showHide(\'mastersites-Extra\');return false;">' . _('Collapse this list.') . '</a>';
				$HTML .= '</dd>';
			} else {
			  $HTML .= '<dd><ol class="mastersites" id="mastersites"><li>' . _('There is no master site for this port.') . '</li></ol></dd>';
			}

		} # ShowMasterSites

		# You don't want to show this every time.
		# this condition matches the one at the top of the page.
		$HTML .= "</dl>\n";

		return $HTML;
	}

	function LinkToPort() {
		$HTML = '<a href="/' . $this->port->category . '/' . $this->port->port . '/';
		if ($this->Branch != BRANCH_HEAD) {
			$HTML .= '?branch=' . htmlentities($this->Branch);
		}
		$HTML .= '">' . $this->port->port;
		$HTML .= '</a>';

		return $HTML;
	}

	function ReplaceWatchListToken($OnWatchList, $HTML, $ElementID, $wlid = 0) {
		$Watch_HTML = '';

		if ($this->User && $this->User->id && ($this->ShowEverything || $this->ShowWatchListStatus)) {
			if ($OnWatchList) {
				$Watch_HTML .= freshports_Watch_Link_Remove($this->User->watch_list_add_remove, $OnWatchList, $ElementID, $wlid);
			} else {
				$Watch_HTML .= freshports_Watch_Link_Add   ($this->User->watch_list_add_remove, $OnWatchList, $ElementID, $wlid);
			}
		}

		$Watch_HTML .= ' ';

		$HTML = str_replace(port_display_WATCH_LIST_ADD_REMOVE, $Watch_HTML, $HTML);

		return $HTML;
	}

	#
	# Port pages no longer carry an ad, but a port page cached before the ad
	# code was removed still holds the ad placeholder, which would otherwise
	# be shown as literal text.  Strip it.  Once every cached port page has
	# been rebuilt, this, its caller in rewrite/missing-port.php and
	# port_display_AD can go.
	#
	function RemoveAdvertismentToken($HTML) {
		$HTML = str_replace('<dt>' . port_display_AD . '</dt>', '', $HTML);

		return $HTML;
	}

	#
	# What this port depends upon: a list for each type of dependency it has.
	# They are those for amd64.  A dependency which another architecture does
	# not have says so, and those which only another one has are at the end of
	# the list (#752).
	#
	function DependencySections( $port ) {
		# The ports framework appends BUILD_RUN_DEPENDS to both BUILD_DEPENDS
		# and RUN_DEPENDS.  Take it back out, so the build and run sections
		# show only what is build-only or run-only, and the shared entries
		# appear once, under build and run dependencies.
		#
		# type => title, id of the title, id of the list, dependencies
		$Lists = array(
			'B' => array( _('Build dependencies:'),         'requiredbuild',    'requiredtobuild',       freshports_depends_subtract($port->depends_build, $port->build_run_depends) ),
			'T' => array( _('Test dependencies:'),          'requiredtest',     'requiredtotest',        $port->test_depends ),
			'R' => array( _('Runtime dependencies:'),       'requiredrun',      'requiredtorun',         freshports_depends_subtract($port->depends_run,   $port->build_run_depends) ),
			'L' => array( _('Library dependencies:'),       'requiredlib',      'requiredlibraries',     $port->depends_lib ),
			'F' => array( _('Fetch dependencies:'),         'requiredfetch',    'requiredfetches',       $port->fetch_depends ),
			'P' => array( _('Patch dependencies:'),         'requiredpatch',    'requiredpatches',       $port->patch_depends ),
			'E' => array( _('Extract dependencies:'),       'requiredextract',  'requiredextracts',      $port->extract_depends ),
			'A' => array( _('Build and run dependencies:'), 'requiredbuildrun', 'requiredtobuildandrun', $port->build_run_depends ),
		);

		$PortDependencies = new PortDependencies( $this->db );
		$Notes = array( 'not' => array(), 'only' => array() );
		# most ports have no differences
		$Differences = $PortDependencies->FetchArchDifferences( $port->id );
		if ( $Differences ) {
			$Shown = array();
			foreach ( $Lists as $type => $List ) {
				$Shown[$type] = freshports_depends_origins( $List[3] );
			}
			$All      = $Shown;
			$All['B'] = freshports_depends_origins( $port->depends_build );
			$All['R'] = freshports_depends_origins( $port->depends_run );

			$Notes = PortDependencies::ArchNotes( $Shown, $All, $Differences );
		}

		$HTML = '';
		foreach ( $Lists as $type => list( $title, $id, $listid, $depends ) ) {
			$Only = $Notes['only'][$type] ?? array();
			if ( !$depends && !$Only ) continue;

			$HTML .= '<dt class="required" id="' . $id . '">' . $title . freshports_AnchorLink($id) . '</dt><dd>' . "\n" . '<ol class="required" id="' . $listid . '">';
			$HTML .= freshports_depends_links($this->db, $depends ?? '', $this->Branch, $Notes['not'][$type] ?? array());
			foreach ( $Only as $origin => $Arches ) {
				list( $category, $name ) = explode( '/', $origin );
				# TRANSLATORS: %s is one or more architectures, such as: aarch64, i386
				$HTML .= '<li>' . freshports_link_to_port_single( $category, $name, $this->Branch ) . ' (' . sprintf( _('only on %s'), htmlentities( implode( ', ', $Arches ) ) ) . ')</li>';
			}
			$HTML .= "\n</ol></dd>\n";
		}

		return $HTML;
	}

	#
	# The ports which require this port, for one type of dependency, only when
	# one of their options is changed from the default (#15).  $Ports comes
	# from PortDependencies::FetchOptions().  $title is the name of the type,
	# as used in HTML ids.
	#
	function ShowOptionDependencies( $Ports, $title ) {
		foreach ( $Ports as $origin => $Port ) {
			$options = array();
			foreach ( $Port['options'] as $name => $enabled ) {
				# this is the option to change: LDAP is to be enabled, DOCS disabled
				$options[] = sprintf( $enabled ? _('%s on') : _('%s off'), htmlentities( $name ) );
			}
			$Ports[$origin]['when'] = implode( ', ', $options );
		}

		return $this->ShowConditionalDependencies( $Ports, 'RequiredBy' . $title . 'Options', _('Only with non-default options:') );
	}

	#
	# The same, for the ports which require this port only on an architecture
	# other than amd64 (#752).  $Ports is one type from the 'only' part of
	# PortDependencies::FetchArchRequiredBy().
	#
	function ShowArchDependencies( $Ports, $title ) {
		foreach ( $Ports as $origin => $Port ) {
			$Ports[$origin]['when'] = htmlentities( implode( ', ', $Port['arches'] ) );
		}

		return $this->ShowConditionalDependencies( $Ports, 'RequiredBy' . $title . 'Arches', _('Only on some architectures, not including amd64:') );
	}

	#
	# A list of ports which require this port only sometimes.  Each of $Ports
	# has category, port, and when: HTML, shown after the port.  $id is the HTML
	# id for the list, and $heading goes above it.
	#
	function ShowConditionalDependencies( $Ports, $id, $heading ) {
		$count = count( $Ports );
		if ( $count == 0 ) return '';

		$HTML  = '<dd id="' . $id . '" class="depends">' . "\n";
		$HTML .= '<p>' . $heading . '</p>' . "\n";

		# a long list starts out hidden
		$hide = $count > DEPENDS_SUMMARY;
		if ( $hide ) {
			$HTML .= '<a href="#" id="' . $id . 'Extra-show" class="showLink" onclick="showHide(\'' . $id . 'Extra\');return false;">' .
			         sprintf(ngettext('Expand this list of %d port', 'Expand this list of %d ports', $count), $count) . '</a>';
			$HTML .= '<ol class="depends more" id="' . $id . 'Extra" style="padding-left: 20px;">' . "\n";
		} else {
			$HTML .= '<ol class="depends">' . "\n";
		}

		foreach ( $Ports as $Port ) {
			$HTML .= '<li>' . freshports_link_to_port_single( $Port['category'], $Port['port'], $this->Branch ) .
			         ' (' . $Port['when'] . ")</li>\n";
		}

		if ( $hide ) {
			$HTML .= '<li class="nostyle"><a href="#" id="' . $id . 'Extra-hide" class="hideLink" onclick="showHide(\'' . $id . 'Extra\');return false;">' . _('Collapse this list.') . '</a></li>';
		}

		return $HTML . "</ol></dd>\n";
	}

	function ShowDependencies( $port ) {
		$HTML = '';

		$PortDependencies = new PortDependencies( $this->db );
		$OptionDependencies = $PortDependencies->FetchOptions( $port->id );
		$ArchDependencies   = $PortDependencies->FetchArchRequiredBy( $port->id );
		# a port required only by way of options or arches never sets this in the loop
		$deletedPortFound = false;
		$Types = array( 'A' => 'BuildAndRun', 'B' => 'Build', 'E' => 'Extract', 'F' => 'Fetch', 'L' => 'Libraries', 'P' => 'Patch', 'R' => 'Run', 'T' => 'Test' );

		# $title is used both as display text and as an HTML id fragment, so it
		# cannot contain spaces.  Types whose name does not survive that get a
		# separate label here, used for display only.
		$Labels = array( 'BuildAndRun' => _('Build and run'), 'Build' => _('Build'), 'Extract' => _('Extract'), 'Fetch' => _('Fetch'),
		                 'Libraries' => _('Libraries'), 'Patch' => _('Patch'), 'Run' => _('Run'), 'Test' => _('Test') );

		foreach ( $Types as $type => $title ) {
			$label = isset( $Labels[$title] ) ? $Labels[$title] : $title;
			$div  = ''; # we use this empty bit when the first port in the list is a deleted port.  It tells us to open the list via <dl>
			$NumRows = $PortDependencies->FetchInitialise( $port->id, $type );
			$ConditionalHTML = $this->ShowArchDependencies( $ArchDependencies['only'][$type] ?? array(), $title ) .
			                   $this->ShowOptionDependencies( $OptionDependencies[$type] ?? array(), $title );
			if ( $NumRows > 0 || $ConditionalHTML !== '' ) {
				# everything "required for" XXX goes under this section.
				# Each one of Build, Extract, etc, gets this.
				# the id is on this <dt>, not on the list below, because that list is not output when its first port is deleted
				$HTML .= '<dd class="required"><dl><dt id="requiredfor' . $title . '">' . sprintf(_('for %s'), $label) . freshports_AnchorLink('requiredfor' . $title) . "</dt>\n";

			}

			if ( $NumRows > 0 ) {
				# Let's fetch the first port, and see if it's deleted.  If it is, we don't need this first loop
				$PortDependencies->FetchNth(0);
				if ($PortDependencies->status != 'D' ) {
					#
					# START OF LIST for this type of Required 
					#
					$div = '<dd>
					            <ol class="depends" style="margin-bottom: 0px">' . "\n";

					$firstDeletedPort = -1;     # we might be able to combine this with deletedPortFound
					$deletedPortFound = false;  # we found a deleted port
					$hidingStarted    = false;  # we can do this only once.
					$SetTheListNumber = '';
					for ( $i = 0; $i < $NumRows; $i++ ) {
						$PortDependencies->FetchNth($i);

						# if this is a deleted port
						if ($PortDependencies->status == 'D' ) {
							$firstDeletedPort = $i; # we set this so the next loop knows where to start
							# we found a deleted port
							$deletedPortFound = true;

							# we are done in this loop
							break;
						}

						# if we haven't already starting hiding things and we found a deleted port or we have too many thing to show and we're at the max items to show
						if ( !$hidingStarted && ( ( ( $NumRows > DEPENDS_SUMMARY )  && ( $i == DEPENDS_SUMMARY ) ) ) ) {
							$div .= '</ol>';
							$div .= '<a href="#" id="RequiredBy' . $title . 'Extra-show" class="showLink" onclick="showHide(\'RequiredBy' .
							        $title . 'Extra\');return false;">' . sprintf(_('Expand this list (%1$d items / %2$d hidden - sorry, this count includes any deleted ports)'), $NumRows, $NumRows - DEPENDS_SUMMARY) . '</a>';
							$div .= '<ol id="RequiredBy' . $title . 'Extra" class="depends more" start="' . ($i + 1) . '" style="margin-top: 0px">';
							$div .= '<li class="nostyle"><a href="#" id="RequiredBy' . $title . 'Extra-hide" class="hideLink" onclick="showHide(\'RequiredBy' . $title . 'Extra\');return false;" >' . _('Collapse this list.') . ' </a></li>';
							# yes, we have started hiding things.
							$hidingStarted = true;
							# we use this to skip a number, the one take up by the Collapse link above.
							$SetTheListNumber = ' value="' . (DEPENDS_SUMMARY + 1) . '"';
						}

						$div .= '<li' . $SetTheListNumber . '>'. freshports_link_to_port_single( $PortDependencies->category, $PortDependencies->port, $this->Branch);
						$NotOn = $ArchDependencies['not'][$type][$PortDependencies->category . '/' . $PortDependencies->port] ?? null;
						if ( $NotOn ) {
							$div .= freshports_not_on_arches( $NotOn['arches'] );
						}
						$div .= "</li>\n";

						$SetTheListNumber = '';

					} # for

					if ( $hidingStarted ) {
						$div .= '<li class="nostyle"><a href="#" class="hideLink" onclick="showHide(\'RequiredBy' . $title . 'Extra\');return false;" >' . _('Collapse this list.') . '</a></li>';
					}

					$div .= '</ol></dd>'; # we always close off this list here.

				} else {
					# the first port was deleted. Therefore, they are all deleted.
					$deletedPortFound = true;
					$firstDeletedPort = 0;
					$div = '';
				}

				# now deal with deleted ports, perhaps this loop and the one above can be conbined, after the two loops are reduced to 1 - active ports 2 - deleted ports

				if ($deletedPortFound) {


					$div .= '<dd id="RequiredBy' . $title . 'Deleted" class="depends">' . "\n";

					$div .= '<p>' . _('Deleted ports which required this port:') . '</p>';
					$div .= '<a href="#" id="RequiredBy' . $title . 'DeletedExtra-show" class="showLink" onclick="showHide(\'RequiredBy' . $title .
				                'DeletedExtra\');return false;">' . sprintf(ngettext('Expand this list of %d deleted port', 'Expand this list of %d deleted ports', $NumRows - $firstDeletedPort), $NumRows - $firstDeletedPort) . '</a>';

					$div .= '<ol class="depends more" id="RequiredBy' . $title . 'DeletedExtra" style="padding-left: 20px;">' . "\n";
 					for ( $i = $firstDeletedPort; $i < $NumRows; $i++ ) {
						$PortDependencies->FetchNth($i);

						$div .= '<li>' . freshports_link_to_port_single( $PortDependencies->category, $PortDependencies->port, $this->Branch, DELETED_PORT_LINK_COLOR);
						$div .= '<sup>*</sup>';
						$div .= "</li>\n";
					}

					$div .= '<li class="nostyle"><a href="#" id="RequiredBy' . $title . 'DeletedExtra-hide2" class="hideLink" onclick="showHide(\'RequiredBy' . $title . 'DeletedExtra\');return false;">' . _('Collapse this list of deleted ports.') . '</a></li>';
					$div .= '</ol></dd>';

				}

				$HTML .= $div;
			}

			if ( $NumRows > 0 || $ConditionalHTML !== '' ) {
				$HTML .= $ConditionalHTML;

				$HTML .= '</dl></dd>'; # required class, with text 'for Build' (for example)
			}
		}

		if ( $HTML === '' ) {
			$HTML .= '<dt class="h3" id="requiredby">' . _('There are no ports dependent upon this port') . freshports_AnchorLink('requiredby') . '</dt>' . $this->BranchDependenciesNote( $port );
		} else {
			$HTML = '<dt class="h3" id="requiredby">' . _('This port is required by:') . freshports_AnchorLink('requiredby') . '</dt>' . $this->BranchDependenciesNote( $port ) . $this->ImpactNote( $port ) . $HTML;
			if ($deletedPortFound) {
				# add some stuff to the front of what we have
				if ( $port->IsDeleted() ) {
					$HTML = '<dd>' . _('NOTE: dependencies for deleted ports are notoriously suspect') . '</dd>' . $HTML;
				}

				# and to the end...
				$HTML .= '<dd>* - ' . _('deleted ports are only shown under the <em>This port is required by</em> section.  It was harder to do for the <em>Required</em> section.  Perhaps later...') . '</dd>';
			}
		}

		return $HTML;
	}

	#
	# The lists under "This port is required by" have only the ports which need
	# it directly.  Give the number at every level too (#581).
	#
	# port_impact is updated daily, and has no ports on branches.  This page is
	# cached, so the numbers are those from when it was built.
	#
	function ImpactNote( $port ) {
		if ( $port->IsDeleted() ) return '';

		$PortImpact = new PortImpact( $this->db );
		$Impact     = $PortImpact->Fetch( $port->id );
		if ( !$Impact || !$Impact['direct'] ) return '';

		return '<dt class="notice">' .
		       # TRANSLATORS: %1$s and %2$s are numbers of ports.  %3$s is a link, with the text: port impact
		       sprintf( _('Ports which need this one, directly or through other ports: %1$s to run, %2$s to build.  See %3$s.'),
		                number_format( (int) $Impact['to_run'] ), number_format( (int) $Impact['to_build'] ),
		                '<a href="/port-impact.php">' . _('port impact') . '</a>' ) .
		       "</dt>\n";
	}

	#
	# A port is added to a branch only when a commit on that branch touches it.
	# So on a branch, most of the ports which require this one are not found:
	# in December 2026, lang/perl5.42 was needed to build 7,006 ports on head,
	# and only 357 were listed on 2026Q4.  Say so, and link to the page for
	# head.  See https://github.com/FreshPorts/git_proc_commit/issues/31
	#
	# A port with no commits on the branch is displayed from head, and then
	# $this->Branch is head.
	#
	function BranchDependenciesNote( $port ) {
		if ( $this->Branch == BRANCH_HEAD ) return '';

		$link = '<a href="' . htmlentities( '/' . $port->category . '/' . $port->port . '/' ) . '#requiredby">head</a>';

		return '<dt class="notice">' .
		       # TRANSLATORS: %1$s is the name of a branch, such as 2026Q4.  %2$s is a link, with the text: head
		       sprintf( _('On branch %1$s, only ports with a commit on that branch can be listed here.  For the full list, see this port on %2$s.'), htmlentities( $this->Branch ), $link ) .
		       "</dt>\n";
	}

	function ShowManPageLinks($ConfigurePlist, $NumRows) {
		$HTML = '';
		$div = "\n" . '<dt id="man" class="man"><b>' . _('Manual pages:') . '</b>' . freshports_AnchorLink('man') . '</dt>';
		$CountManPages = 0;

		if ( $NumRows > 0 ) {
			$ManPages = array();
			# iterate through pkg-plist, looking for man page references
			for ( $i = 0; $i < $NumRows; $i++ ) {
				$ConfigurePlist->FetchNth($i);
				# my thanks to https://regex101.com/r/sqYMyd/1
				# For share/man/man1/bcwipe.1.gz, $matches will contain:
				# Array
				# (
				#    [0] => shareman/man1/bcwipe.1.gz
				#    [1] => share/man/man
				#    [2] => 1
				#    [3] => bcwipe
				#    [4] => .1.gz
				# )

				if (preg_match('|^(share/man/man)(\d)/(\S+)(\.\d\.gz)$|', $ConfigurePlist->installed_file, $matches)) {
					# we have a man page
					$ManPages[] = '<li class="man"><a class="man" href="' . 
						'https://man.freebsd.org/cgi/man.cgi?query=' . urlencode($matches[3]) . '&amp;sektion=' . $matches[2] . '&amp;manpath=freebsd-ports">' .
						htmlspecialchars($matches[3]) . '(' . $matches[2] . ")</a></li>\n";
				}
			}

			$CountManPages = count($ManPages);
			if ($CountManPages > 0) {
				# now we know how many man pages we have
				# we can decide if we want to hide any

				$div .= '<dd class="man">';
				$div .= "\n" . '<ul class="man">' . "\n";
				for ( $i = 0; $i < $CountManPages; $i++) {
					if ($i == 9 && $CountManPages > 12) {
						# close the visible list, the rest go into a hidden list
						$div .= '</ul>';
						$div .= '<a href="#" id="ManPages-Extra-show" class="showLink" onclick="showHide(\'ManPages-Extra\');return false;">' . sprintf(_('Expand this list (%d items)'), $CountManPages) . '</a>';
						$div .= "\n" . '<ul id="ManPages-Extra" class="man more ManPages">' . "\n";
					}
					$div .= $ManPages[$i];
				}

				if ($CountManPages > 12) {
					$div .= '<li class="nostyle"><a href="#" class="hideLink" onclick="showHide(\'ManPages-Extra\');return false;">' . _('Collapse this list.') . '</a></li>';
				}

				$div .= '</ul>';
				$div .= '</dd>';

				$HTML .= $div;
			}
		}

		if ( $CountManPages == 0 ) {
			$HTML .= $div;
			$HTML .= "\n";
			$HTML .= '<dd>' . _('FreshPorts has no man page information for this port.') . '</dd>';
		}

		return $HTML;
	}

	function ShowConfigurePlist($ConfigurePlist, $NumRows) {
		$HTML = '';

		if ( $NumRows > 0 ) {
			// if this is our first output, put up our standard header
			if ( $HTML === '' ) {
				$div = "\n" . '<dt id="pkg-plist" class="pkg-plist"><b>pkg-plist:</b> ' . sprintf(_('as obtained via: %s'), '<code class="code">make generate-plist</code>') . freshports_AnchorLink('pkg-plist') . '</dt>';
				$div .= '<dd class="pkg-plist">';
				$div .= '<a href="#" id="configureplist-Extra-show" class="showLink" onclick="showHide(\'configureplist-Extra\');return false;">' . sprintf(_('Expand this list (%d items)'), $NumRows) . '</a>';
				$div .= '</dd>';
				$div .= '<dd id="configureplist-Extra" class="more pkg-plist">';
				$div .= '<a href="#" id="configureplist-Extra-hide" class="hideLink" onclick="showHide(\'configureplist-Extra\');return false;">' . _('Collapse this list.') . '</a>';
				$div .= "\n" . '<ol class="configure" id="configureplist">' . "\n";

				for ( $i = 0; $i < $NumRows; $i++ ) {
					$ConfigurePlist->FetchNth($i);

					$div .= '<li>' . htmlspecialchars($ConfigurePlist->installed_file) . "</li>\n";
				}

				$div .= '</ol>';
				$div .= '<a href="#" class="hideLink" onclick="showHide(\'configureplist-Extra\');return false;">' . _('Collapse this list.') . '</a>';
				$div .= '</dd>';

				$HTML .= $div;
			}
		}

		if ( $HTML === '' ) {
			$HTML .= "\n" . '<dt class="pkg-plist"><a id="pkg-plist"><b>pkg-plist:</b></a> ' . sprintf(_('as obtained via: %s'), '<code class="code">make generate-plist</code>') . freshports_AnchorLink('pkg-plist') . '</dt>';
			$HTML .= '<dd>' . _('There is no configure plist information for this port.') . '</dd>';
		}

		return $HTML;
	}

	function ShowPackageFlavors() {

		$HTML = '';
		$PackageFlavors = new PackageFlavors( $this->db );
		$NumRows = $PackageFlavors->FetchInitialise( $this->port->id );
		if ( $NumRows > 0 ) {
			$HTML = '<dt class="flavors"' . $this->SectionID('flavors') . '><b>' . _('Package flavors') . '</b> (<span class="file">&lt;' . _('flavor') . '&gt;: &lt;' . _('package') . '&gt;</span>)' . $this->SectionAnchorLink('flavors') . '</dt>';
			// if this is our first output, put up our standard header
			$HTML .= '<dd><ul>';
			for ( $i = 0; $i < $NumRows; $i++ ) {
				$PackageFlavors->FetchNth($i);

				$HTML .= '<li><span class="file">' . $PackageFlavors->flavor_name . ': ' . $PackageFlavors->name . "</span></li>\n";
			}
			$HTML .= '</ul></dd>';
		}

		if ( $NumRows == 0 ) {
			$HTML .= '<dt class="flavors"' . $this->SectionID('flavors') . '><b>' . _('Flavors:') . '</b>' . $this->SectionAnchorLink('flavors') . '</dt><dd>' . _('there is no flavor information for this port.') . '</dd>';
		}

		return $HTML;
	}

	function getShortDescription() {
		return $this->port->short_description;
	}
}
