<?php
	#
	# $Id: freshports.php,v 1.51 2013-05-12 14:47:12 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/constants.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../configuration/freshports.conf.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/i18n.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/fontsize.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/csrf.php');

	# PHP turns name[]=x in a cookie or query string into an array. No
	# FreshPorts cookie is an array, and branch is always a single value,
	# yet the code passes them straight to string functions, which throw a
	# TypeError: a visitor[] cookie broke every page for that browser, and
	# ?branch[]= broke the home page and the ports-* lists. Drop such
	# values here, so the page behaves as if they were not sent.
	foreach ($_COOKIE as $name => $value) {
		if (!is_string($value)) unset($_COOKIE[$name]);
	}
	foreach (array('_GET', '_POST', '_REQUEST') as $superglobal) {
		if (IsSet($GLOBALS[$superglobal]['branch']) && !is_string($GLOBALS[$superglobal]['branch'])) {
			unset($GLOBALS[$superglobal]['branch']);
		}
	}

	if (IsSet($ShowAnnouncements)) {
		require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/announcements.php');
	}

	require_once('/usr/local/share/phpmailer/PHPMailer.php');
	require_once('/usr/local/share/phpmailer/SMTP.php');

#
# special HTMLified mailto to foil spam harvesters
#
DEFINE('MAILTO',                'mailto');
DEFINE('COPYRIGHTYEARS',        '2000-' . date('Y'));
DEFINE('COPYRIGHTHOLDER',       'Dan Langille');
DEFINE('COPYRIGHTHOLDERURL',    'https://www.langille.org/');
DEFINE('URL2LINK_CUTOFF_LEVEL', 0);
DEFINE('FAQLINK',               'faq.php');
DEFINE('PORTSMONURL',           'http://portsmon.freebsd.org/portoverview.py');
DEFINE('NOBORDER',              'borderless');
DEFINE('BORDER',                'bordered');

DEFINE('UNMAINTAINTED_ADDRESS', 'ports@freebsd.org');

DEFINE('CLICKTOADD', 'Click to add this to your default watch list[s]');  # translated where used, with _(CLICKTOADD)
# so xgettext finds the string above
if (false) _('Click to add this to your default watch list[s]');

DEFINE('SPONSORS', 'Servers and bandwidth provided by <br><a href="https://www.nyi.net/" rel="noopener noreferrer" TARGET="_blank">New York Internet</a>, <a href="https://www.truenas.com/"  rel="noopener noreferrer" TARGET="_blank">iXsystems</a>, and <a href="https://netactuate.com/rootbsd" rel="noopener noreferrer" TARGET="_blank">RootBSD</a>');

DEFINE('FRESHPORTS_ENCODING', 'UTF-8');
DEFINE('FRESHPORTS_TIMEZONE', 'UTC');

if ($Debug) echo "'" . $_SERVER['DOCUMENT_ROOT'] . '/../classes/watchnotice.php<br>';

date_default_timezone_set(FRESHPORTS_TIMEZONE);

require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/watchnotice.php');

function freshports_MainTable() {
	# the layout class lets the stylesheet stack content above the sidebar on narrow screens - see issue #636
	return '<table class="layout fullwidth borderless">
';
}

function freshports_Search_Depends_All($CategoryPort) {
	return '<a href="/search.php?stype=depends_all&amp;method=match&amp;query=' . htmlentities($CategoryPort) . '">' .
	      freshports_Search_Icon(_('search for ports that depend on this port')) . '</a>';
}

function freshports_Search_For_Bugs($CategoryPort) {
  $SearchURL = "https://bugs.freebsd.org/bugzilla/buglist.cgi?component=Individual%20Port%28s%29&amp;product=Ports%20%26%20Packages&amp;query_format=advanced&amp;resolution=---" . 
    "&amp;short_desc=" . urlencode($CategoryPort) . "&amp;short_desc_type=allwordssubstr";

  return '<a href="' . $SearchURL . '"  rel="nofollow noopener noreferrer">' . freshports_Bugs_Find_Icon() . '</a>';
}

function freshports_Report_A_Bug($CategoryPort) {
  $SearchURL = "https://bugs.freebsd.org/bugzilla/enter_bug.cgi?component=Individual%20Port%28s%29&amp;product=Ports%20%26%20Packages&amp;short_desc=" . urlencode($CategoryPort);

  return '<a href="' . $SearchURL . '"  rel="noopener noreferrer nofollow">' . freshports_Bugs_Report_Icon() . '</a>';
}

function freshports_SanityTestFailure_Link($message_id) {
	return '<a href="/sanity_test_failures.php?message_id=' . $message_id . '">' . freshports_SanityTestFailure_Icon() . '</a>';
}

function freshports_cvsweb_Diff_Link($pathname, $previousRevision, $revision_name)
{
  $pathname = str_replace('/ports/head/', '/ports/', $pathname);
  $HTML  = '<a href="' . FRESHPORTS_FREEBSD_CVS_URL . $pathname . '.diff?r1=' . $previousRevision . ';r2=' . $revision_name . ' " rel="noopener noreferrer">';
  $HTML .= freshports_Diff_Icon() . '</a> ';

  return $HTML;
}

function freshports_Convert_Subversion_Path_To_Git($pathname, $branch = BRANCH_HEAD)
{
  # the pathnames in the FreshPorts database reflect the physical pathname on disk
  # yeah, repo changes means different paths. Hopefully, we can do that all
  # external to the database instead of in the database.
  if ($branch == BRANCH_HEAD) {
    return str_replace('/ports/head/',             '', $pathname);
  } else {
    return str_replace("/ports/branches/$branch/", '', $pathname);
  }
}

#
# Where a Subversion-era file lives in git, for a Subversion commit whose git commit we
# know (commit_log.commit_hash, #660).  Returns array(path within the git repo, git branch),
# or null when the path has no git branch we can link to.  The branch is null for the
# repo's default branch (Subversion head, git main), e.g.:
#
#   /ports/head/x11-wm/awesome/Makefile       => x11-wm/awesome/Makefile, null
#   /ports/branches/2020Q3/www/gitea/Makefile => www/gitea/Makefile,      2020Q3
#   /base/head/bin/ls/ls.c                    => bin/ls/ls.c,             null
#   /base/stable/12/bin/ls/ls.c               => bin/ls/ls.c,             stable/12
#   /base/releng/12.2/bin/ls/ls.c             => bin/ls/ls.c,             releng/12.2
#   /doc/head/en_US.ISO8859-1/books/Makefile  => en_US.ISO8859-1/books/Makefile, null
#
# Anything else (src projects/, vendor/, user/, svnadmin/; doc outside head/) is not on a
# git branch, or not at the same path, so the caller keeps its svnweb links.
#
function freshports_svn_path_to_git($pathname) {
  $ports = preg_quote(REPO_PATH_SVN[REPO_PORTS], '#');
  $src   = preg_quote(REPO_PATH_SVN[REPO_SRC],   '#');
  $doc   = preg_quote(REPO_PATH_SVN[REPO_DOC],   '#');

  if (preg_match("#^(?:$ports|$src|$doc)/head/(.+)$#", $pathname, $m)) {
    return array($m[1], null);
  }

  if (preg_match("#^$ports/branches/(\d{4}Q[1-4])/(.+)$#", $pathname, $m)
   || preg_match("#^$src/(stable/\d+|releng/\d+\.\d+)/(.+)$#", $pathname, $m)) {
    return array($m[2], $m[1]);
  }

  return null;
}

#
# A Subversion commit may change files on several branches (an MFC to stable/11 and
# stable/12 in one revision), but its commit_hash is the git commit on one of them,
# picked by the src/doc backfill (#660): head, else the newest stable/, else the newest
# releng/.  This compares two git branches from freshports_svn_path_to_git() in that
# order, for usort(): the branch to link comes first.
#
function freshports_svn_git_branch_compare($a, $b) {
  $kind = function($branch) {
    if ($branch === null)                    return 0;
    if (strpos($branch, 'stable/') === 0)    return 1;
    if (strpos($branch, 'releng/') === 0)    return 2;
    return 3;
  };

  $ka = $kind($a);
  $kb = $kind($b);
  if ($ka != $kb) {
    return $ka <=> $kb;
  }

  if ($ka == 1 || $ka == 2) {
    # newest first: stable/12 before stable/11, releng/12.2 before releng/12.1
    return version_compare(substr($b, 7), substr($a, 7));
  }

  # ports quarterly branches: newest first
  return strcmp((string)$b, (string)$a);
}

function freshports_cvsweb_Annotate_Link($pathname, $revision_name)
{
  $pathname = str_replace('/ports/head/', '/ports/', $pathname);
  $HTML  = ' <a href="' . FRESHPORTS_FREEBSD_CVS_URL . $pathname . '?annotate=' . $revision_name . ' " rel="noopener noreferrer">';
  $HTML .= freshports_Revision_Icon() . '</a>';

  return $HTML;
}

function freshports_cvsweb_Revision_Link($pathname, $revision_name)
{
  $pathname = str_replace('/ports/head/', '/ports/', $pathname);
  $HTML = '<a href="' . FRESHPORTS_FREEBSD_CVS_URL . $pathname . '#rev' . $revision_name . '" rel="noopener noreferrer">';

  return $HTML;
}

# cgit
function freshports_git_commit_Link_freebsd($revision, $hostname, $path) {
  return '<a href="https://' . htmlentities($hostname) . $path . '/commit/?id=' . htmlentities($revision) .  '">' . freshports_Git_Icon(sprintf(_('commit hash: %s'), $revision)) . '</a>';
}

# codeberg
function freshports_git_commit_Link_codeberg($revision, $hostname, $path) {
	$url = 'https://' . DEFAULT_CODEBERG . '/FreeBSD/';

	switch ($path) {
		case '/ports':
			$url .= 'freebsd-ports';
			break;

		case '/doc':
			$url .= 'freebsd-doc';
			break;

		case '/src':
			$url .= 'freebsd-src';
			break;

		default:
			$url .= UNKNOWN_PATH;
			break;
	}

	$url .= '/commit/' . htmlentities($revision);
  return '<a href="' . $url . '">' . freshports_Codeberg_Icon(sprintf(_('commit hash: %s'), $revision)) . '</a>';
}

# github
function freshports_git_commit_Link_github($revision, $hostname, $path) {
	$url = 'https://' . DEFAULT_GITHUB . '/FreeBSD/';

	switch ($path) {
		case '/ports':
			$url .= 'freebsd-ports';
			break;

		case '/doc':
			$url .= 'freebsd-doc';
			break;

		case '/src':
			$url .= 'freebsd-src';
			break;

		default:
			$url .= UNKNOWN_PATH;
			break;
	}

	$url .= '/commit/' . htmlentities($revision);
	return '<a href="' . $url. '">' . freshports_GitHub_Icon(sprintf(_('commit hash: %s'), $revision)) . '</a>';
}

# git lab
function freshports_git_commit_Link_gitlab($revision, $hostname, $path) {
	$url = 'https://' . DEFAULT_GITLAB . '/FreeBSD/';

	switch ($path) {
		case '/ports':
			$url .= 'freebsd-ports';
			break;

		case '/doc':
			$url .= 'freebsd-doc';
			break;

		case '/src':
			$url .= 'freebsd-src';
			break;

		default:
			$url .= UNKNOWN_PATH;
			break;
	}

	$url .= '/commit/' . htmlentities($revision);
	return '<a href="' . $url . '">' . freshports_GitLab_Icon('commit hash: ' . $revision) . '</a>';
}

# cgit
function freshports_git_Link_freebsd($hostname, $path, $pathname) {
  return '<a href="https://' . htmlentities($hostname) . $path . '/log/' . $pathname .  '">' . freshports_Git_Icon('commit log for: ' . $pathname) . '</a>';
}

# codeberg
function freshports_git_Link_codeberg($hostname, $path, $pathname) {
	$url = 'https://' . DEFAULT_CODEBERG . '/FreeBSD/';

	switch ($path) {
		case '/ports':
			$url .= 'freebsd-ports';
			break;

		case '/doc':
			$url .= 'freebsd-doc';
			break;

		case '/src':
			$url .= 'freebsd-src';
			break;

		default:
			$url .= UNKNOWN_PATH;
			break;
	}

	$url .= '/commits/branch/main/' . $pathname;
        return '<a href="' . $url . '">' . freshports_Codeberg_Icon('commit log for: ' . $pathname) . '</a>';
}

# github
function freshports_git_Link_github($hostname, $path, $pathname) {
	$url = 'https://' . DEFAULT_GITHUB . '/FreeBSD/';

	switch ($path) {
		case '/ports':
			$url .= 'freebsd-ports';
			break;

		case '/doc':
			$url .= 'freebsd-doc';
			break;

		case '/src':
			$url .= 'freebsd-src';
			break;

		default:
			$url .= UNKNOWN_PATH;
			break;
	}

	$url .= '/commits/main/' . $pathname;
	return '<a href="' . $url. '">' . freshports_GitHub_Icon('commit log for: ' . $pathname) . '</a>';
}

# git lab
function freshports_git_Link_gitlab($hostname, $path, $pathname) {
	$url = 'https://' . DEFAULT_GITLAB . '/FreeBSD/';

	switch ($path) {
		case '/ports':
			$url .= 'freebsd-ports';
			break;

		case '/doc':
			$url .= 'freebsd-doc';
			break;

		case '/src':
			$url .= 'freebsd-src';
			break;

		default:
			$url .= UNKNOWN_PATH;
			break;
	}

	$url .= '/-/commits/main/' . $pathname;
	return '<a href="' . $url . '">' . freshports_GitLab_Icon('commit log for: ' . $pathname) . '</a>';
}





function freshports_git_commit_Link_diff($revision, $hostname, $path) {
  return '<a href="https://' . htmlentities($hostname) . $path . '/commit/?id=' . htmlentities($revision) .  '">' . freshports_Diff_Icon() . '</a>';
}

function freshports_git_commit_Link_Hash($hash, $link_text, $hostname, $path) {
  return '<a href="https://' . htmlentities($hostname) . $path . '/commit/?id=' . htmlentities($hash) .  '" class="hash">' . $link_text . '</a>';
}

function freshports_Fallout_Link($category, $port) {
  # re https://github.com/FreshPorts/freshports/issues/181
  return '<a href="https://portsfallout.com/fallout?port=' . rawurlencode($category . '/' . $port . '$') . '" rel="noopener noreferrer">' . freshports_Fallout_Icon(FALLOUT_TITLE, FALLOUT_SMALLER_ICON_SIZE) . '</a>';
}

#
# svnweb's page for one Subversion revision: https://svnweb.freebsd.org/changeset/<repo>/<revision>.
# ports, doc and src each number their revisions separately, so <repo> must be the commit's own:
# repo.path_to_repo, one of REPO_PATH_SVN (/ports, /doc, or /base for src).  Before this took
# $path, every link said /changeset/ports/, so a src or doc commit linked to an unrelated ports
# revision with the same number.  An empty $path (no repo recorded) still gives /ports.
#
function freshports_svnweb_ChangeSet_URL($revision, $hostname, $path = null) {
  if (empty($path)) {
    $path = REPO_PATH_SVN[REPO_PORTS];
  }
  return 'https://' . htmlentities($hostname) . '/changeset' . htmlentities($path) . '/' . htmlentities($revision);
}

function freshports_svnweb_ChangeSet_Link($revision, $hostname, $path = null) {
  return '<a href="' . freshports_svnweb_ChangeSet_URL($revision, $hostname, $path) . '" rel="noopener noreferrer">' . freshports_Subversion_Icon(sprintf(_('Revision:%s'), $revision)) . '</a>';
}

function freshports_svnweb_ChangeSet_Link_Text($revision, $hostname, $path = null) {
  return '<a href="' . freshports_svnweb_ChangeSet_URL($revision, $hostname, $path) . '" rel="noopener noreferrer">' . $revision . '</a>';
}

#
# Commits made in Subversion, whose git commit we now know: commit_log.commit_hash (#660, #661).
# Their repo_hostname and path_to_repo are svnweb's (svnweb.freebsd.org; REPO_PATH_SVN).
# Links to git need cgit's host and the git repo's path (REPO_PATH_GIT), which for src is
# /src, not /base.  A path that is not in REPO_PATH_SVN is returned as it is.
# svn_revision and message_id are unchanged and still shown; only the link target changes.
#
function freshports_git_path_for_svn_path($path) {
  $repo = array_search($path, REPO_PATH_SVN, true);
  return $repo === false ? $path : REPO_PATH_GIT[$repo];
}

#
# The git commit to link a Subversion commit to, or null for none: when
# SVN_COMMITS_LINK_TO_GIT is false, Subversion commits link only to svnweb.
#
function freshports_svn_commit_git_hash($commit_hash) {
  return (SVN_COMMITS_LINK_TO_GIT && !empty($commit_hash)) ? $commit_hash : null;
}

#
# The links for one Subversion commit.  When we know its git commit: the Subversion
# icon and its svnweb link, as before, followed by the same four git links a git
# commit gets (cgit, Codeberg, GitHub, GitLab).  Otherwise just the svnweb link.
# $separator goes between the links.
#
function freshports_svn_commit_Links($svn_revision, $commit_hash, $hostname, $path, $separator = '') {
  $commit_hash = freshports_svn_commit_git_hash($commit_hash);
  if (empty($commit_hash)) {
    return freshports_svnweb_ChangeSet_Link($svn_revision, $hostname, $path);
  }

  $git_path = freshports_git_path_for_svn_path($path);

  return freshports_svnweb_ChangeSet_Link   ($svn_revision, $hostname, $path) . $separator .
         freshports_git_commit_Link_freebsd ($commit_hash, DEFAULT_GIT_REPO, $git_path) . $separator .
         freshports_git_commit_Link_codeberg($commit_hash, DEFAULT_GIT_REPO, $git_path) . $separator .
         freshports_git_commit_Link_github  ($commit_hash, DEFAULT_GIT_REPO, $git_path) . $separator .
         freshports_git_commit_Link_gitlab  ($commit_hash, DEFAULT_GIT_REPO, $git_path);
}

#
# A Subversion revision number shown as text beside its git links, e.g. r430140,
# so the revision stays visible once the link goes to git.
#
function freshports_svn_revision_Text($svn_revision) {
  return '<span title="' . htmlentities(sprintf(_('Revision:%s'), $svn_revision)) . '">r' . htmlentities($svn_revision) . '</span>';
}

function freshports_Search_Maintainer($Maintainer) {
	return '<a href="/search.php?stype=maintainer&amp;method=exact&amp;query=' . urlencode($Maintainer) . '">' .
	      freshports_Search_Icon(_('search for ports maintained by this maintainer')) . '</a>';
}

function freshports_Search_Committer($Committer) {
	return '<a href="/search.php?stype=committer&amp;method=exact&amp;query=' . urlencode($Committer) . '">' .
	      freshports_Search_Icon(_('search for other commits by this committer')) . '</a>';
}

function freshports_MainContentTable($Classes=BORDER) {
	return '<table class="maincontent fullwidth ' . $Classes . '">';
}

function  freshports_ErrorContentTable() {
	echo '<table class="fullwidth bordered centered">
';
}


function freshports_strip_port_suffix($PortName) {
	# a dependency might look like:
	# devel/py-setuptools@py27
	# devel/py-setuptools:configure
	#
	# but we can't link to that, so we remove the suffix

	$PortName = strtok($PortName ?? '', "@:");

	return $PortName;
}

function freshports_link_to_port($CategoryName, $PortName, $BranchName = BRANCH_HEAD) {

	# see also freshports_Port_URL

	$HTML = '';

	// create link to category, perhaps on a branch
	//
	$HTML .= '<a class="port" href="/' . $CategoryName . '/';
	if ($BranchName != BRANCH_HEAD) {
	  $HTML .= '?branch=' . htmlentities($BranchName);
	}
	$HTML .= '">' . $CategoryName . '</a>/';

	// create link to port, perhaps on a branch
	//
	$HTML .= '<a class="port" href="/' . $CategoryName . '/' . freshports_strip_port_suffix($PortName) . '/';
	if ($BranchName != BRANCH_HEAD) {
	  $HTML .= '?branch=' . htmlentities($BranchName);
	}

	$HTML .= '">' . $PortName . '</a>';

	return $HTML;
}

function freshports_Port_URL($dbh, $CategoryName, $PortName, $BranchName = BRANCH_HEAD) {

	# see also freshports_link_to_port

	$HTML = 'https://' . $_SERVER['HTTP_HOST'] . '/' . $CategoryName . '/' . $PortName . '/';
	if ($BranchName != BRANCH_HEAD) {
		$HTML .= '?branch=' . pg_escape_string($dbh, $BranchName);
	}

	return $HTML;
}

function freshports_link_to_port_single($CategoryName, $PortName, $BranchName = BRANCH_HEAD, $class = '' ) {

	// This differs from freshports_link_to_port in that you get a single link, not a 
	// link to both category and port

	$HTML = '';
	$HTML .= '<a class="port' . ($class ? ' ' . $class : '') . '" href="/' . $CategoryName . '/' . freshports_strip_port_suffix($PortName) . '/';
	if ($BranchName != BRANCH_HEAD) {
	  $HTML .= '?branch=' . htmlentities($BranchName);
	}

	$HTML .= '">' . $CategoryName . '/' . $PortName . '</a>';

	return $HTML;
}

function freshports_link_text_to_port_single($text, $CategoryName, $PortName, $BranchName = BRANCH_HEAD) {

	// This differs from freshports_link_to_port_single in the link text is not necessarily the port name.

	$HTML = '';
	$HTML .= '<span class="port">' . htmlentities($text) . ' : </span><a class="port" href="/' . $CategoryName . '/' . freshports_strip_port_suffix($PortName) . '/';
	if ($BranchName != BRANCH_HEAD) {
	  $HTML .= '?branch=' . htmlentities($BranchName);
	}

	$HTML .= '">' . $CategoryName . '/' . $PortName . '</a>';

	return $HTML;
}

#
# These are the pages which take NOINDEX and NOFOLLOW meta tags
#


function freshports_IndexFollow($URI) {
#	$NOINDEX["/index.php"]             = 1;
	$NOINDEX["/date.php"]              = 1;

	$NOINDEX['/ports-broken.php']      = 1;
	$NOINDEX['/ports-deleted.php']     = 1;
	$NOINDEX['/ports-forbidden.php']   = 1;
	$NOINDEX['/ports-deprecated.php']  = 1;
	$NOINDEX['/ports-ignore.php']      = 1;
	$NOINDEX['/ports-new.php']         = 1;
	$NOINDEX['/search.php']            = 1;
	$NOINDEX['/dependencies.php']      = 1;


	$NOFOLLOW["/date.php"]             = 1;
	$NOFOLLOW['/ports-deleted.php']    = 1;
	$NOFOLLOW['/graphs.php']           = 1;
	$NOFOLLOW['/ports-deleted.php']    = 1;
	$NOFOLLOW['/commit.php']           = 1;

	$NOFOLLOW['/new-user.php']         = 1;
	$NOFOLLOW['/login.php']            = 1;
	$NOFOLLOW['/search.php']           = 1;


	# well, OK, so it may not be a URI... but it's close

	$HTML = '';

	GLOBAL $g_NOFOLLOW;
	GLOBAL $g_NOINDEX;

	$l_NoFollow = 0;
	$l_NoIndex  = 0;

	if (IsSet($NOFOLLOW[$URI]) || $g_NOFOLLOW) $l_NoFollow = 1;
	if (IsSet($NOINDEX[$URI])  || $g_NOINDEX)  $l_NoIndex  = 1;

	if ($l_NoFollow || $l_NoIndex) {
		$HTML .= '	<meta name="robots" content="';
		if ($l_NoIndex) {
			$HTML .= 'noindex';
			if ($l_NoFollow) {
				$HTML .= ',';
			}
		}

		if ($l_NoFollow) {
			$HTML .= 'nofollow';
		}

		$HTML .= '">' . "\n";
	}

	return $HTML;
}

/*
 * an icon with a light and a dark mode version: /images/$name.svg and /images/$name-dark.svg
 *
 * The page picks the image with <picture>, rather than the SVG switching colour itself:
 * browsers do not all apply prefers-color-scheme inside an SVG shown with <img> the way
 * the page applies it, so the icon could stay in light mode on a dark page.
 */
function freshports_Themed_Icon($name, $Title, $width, $height = null, $class = 'icon') {
	$height = $height ?? $width;
	return '<picture><source srcset="/images/' . $name . '-dark.svg" media="(prefers-color-scheme: dark)">'
	     . '<img class="' . $class . '" src="/images/' . $name . '.svg" alt="' . $Title . '" title="' . $Title . '" width="' . $width . '" height="' . $height . '"></picture>';
}

function freshports_Fallout_Icon($Title = FALLOUT_TITLE, $size = DEFAULT_ICON_SIZE) {
	return freshports_Themed_Icon('fallout', 'pkg-fallout', $size, $size, 'icon fallout');
}

function freshports_Codeberg_Icon($Title = 'Codeberg', $size = DEFAULT_ICON_SIZE) {
	return '<img class="icon" src="/images/codeberg.svg" alt="' . $Title . '" title="' . $Title . '" width="' . $size . '" height="' . $size . '">';
}

function freshports_Subversion_Icon($Title = 'Subversion') {
	return '<img class="icon" src="/images/subversion.png" alt="' . $Title . '" title="' . $Title . '" width="32" height="32">';
}

function freshports_Subversion_Icon_Greyed($Title = 'Subversion') {
	return '<img class="icon" src="/images/subversion-greyed.png" alt="' . $Title . '" title="' . $Title . '" width="32" height="32">';
}

function freshports_Git_Icon($Title = 'git', $size = DEFAULT_ICON_SIZE) {
	return '<img class="icon" src="/images/git.png" alt="' . $Title . '" title="' . $Title . '" width="' . $size . '" height="' . $size . '">';
}

function freshports_GitHub_Icon($Title = 'git', $size = DEFAULT_ICON_SIZE) {
	return '<img class="icon" src="/images/github.svg" alt="' . $Title . '" title="' . $Title . '" width="' . $size . '" height="' . $size . '">';
}

function freshports_GitLab_Icon($Title = 'git', $size = DEFAULT_ICON_SIZE) {
	return '<img class="icon" src="/images/gitlab.svg" alt="' . $Title . '" title="' . $Title . '" width="' . $size . '" height="' . $size . '">';
}

function freshports_Homepage_Icon($Title = null, $size = DEFAULT_ICON_SIZE + 2) {
	$Title = $Title ?? _('Homepage');
	return '<img class="icon" src="/images/home.svg" alt="' . $Title . '" title="' . $Title . '" width="24" height="24">';
}

function freshports_SanityTestFailure_Icon($Title = null) {
	$Title = $Title ?? _('Sanity Test Failure');
	return '<img class="icon" src="/images/stf.gif" alt="' . $Title . '" title="' . $Title . '" width="13" height="13">';
}

function freshports_Ascending_Icon($Title = null) {
	$Title = $Title ?? _('Ascending Order');
	return '<img class="icon" src="/images/ascending.gif" alt="' . $Title . '" title="' . $Title . '" width="9" height="9">';
}

function freshports_Descending_Icon($Title = null) {
	$Title = $Title ?? _('Descending Order');
	return '<img class="icon" src="/images/descending.gif" alt="' . $Title . '" title="' . $Title . '" width="9" height="9">';
}

function freshports_Search_Icon($Title = null) {
	$Title = $Title ?? _('Search');
	return freshports_Themed_Icon('search', $Title, 17);
}

function freshports_Bugs_Find_Icon($Title = null) {
	$Title = $Title ?? _('Find issues related to this port');
	return freshports_Themed_Icon('bugs-find', $Title, 16);
}

function freshports_Bugs_Report_Icon($Title = null) {
	$Title = $Title ?? _('Report an issue related to this port');
	return freshports_Themed_Icon('bugs-report', $Title, 16);
}

function freshports_WatchListCount_Icon() {
	# a text character, not the old sum.gif, so it follows the text colour in light and dark mode - see issue #598
	return '<span class="watchlist-count" role="img" title="' . _('on this many watch lists') . '" aria-label="' . _('on this many watch lists') . '">&Sigma;</span>';
}

function freshports_WatchListCount_Icon_Link() {
	return '<a class="watchlist-count" href="/' . FAQLINK . '#watchlistcount">' . freshports_WatchListCount_Icon() . '</a>';
}

function freshports_Files_Icon() {
	return '<img class="icon" src="/images/logs.gif" alt="' . _('files touched by this commit') . '" title="' . _('files touched by this commit') . '" width="17" height="20">';
}

function freshports_Refresh_Icon() {
	return '<img class="icon" src="/images/refresh.gif" alt="' . _('Refresh') . '" title="' . _('Refresh - this port is being refreshed, or make failed to run error-free.') . '" width="15" height="18">';
}

function freshports_Refresh_Icon_Link() {
	return '<a href="/' . FAQLINK . '#refresh">' . freshports_Refresh_Icon() . '</a>';
}

function freshports_Deleted_Icon() {
	return '<img class="icon" src="/images/deleted.gif" alt="' . _('Deleted') . '" title="' . _('Deleted') . '" width="21" height="18">';
}

function freshports_Deleted_Icon_Link() {
	return '<a href="/' . FAQLINK . '#deleted">' . freshports_Deleted_Icon() . '</a>';
}

function freshports_HoverTextCleaner($Prefix, $HoverText) {
	if ($HoverText == '') {
		$HoverText = $Prefix;
	} else {
		# use the text provided, but remove any quotes,
		# which will mess up the HTML
		$HoverText = $Prefix . ': ' . htmlspecialchars($HoverText);
	}

	return $HoverText;
}

function freshports_Forbidden_Icon($HoverText = '') {
	$Alt       = _("Forbidden");
	$HoverText = freshports_HoverTextCleaner($Alt, $HoverText);

	return '<img class="icon" src="/images/forbidden.gif" alt="' . $Alt . '" title="' . $HoverText . '" width="20" height="20">';
}

function freshports_Forbidden_Icon_Link($HoverText = '') {
	return '<a href="/' . FAQLINK . '#forbidden">' . freshports_Forbidden_Icon($HoverText) . '</a>';
}

function freshports_Broken_Icon($HoverText = '') {
	$Alt       = _("Broken");
	$HoverText = freshports_HoverTextCleaner($Alt, $HoverText);

	return '<img class="icon" src="/images/broken.gif" alt="' . $Alt . '" title="' . $HoverText . '" width="17" height="16">';
}

function freshports_Broken_Icon_Link($HoverText = '') {
	return '<a href="/' . FAQLINK . '#broken">' . freshports_Broken_Icon($HoverText) . '</a>';
}

function freshports_Deprecated_Icon($HoverText = '') {
	$Alt       = _("Deprecated");
	$HoverText = freshports_HoverTextCleaner($Alt, $HoverText);

	return '<img class="icon" src="/images/deprecated.gif" alt="' . $Alt . '" title="' . $HoverText . '" width="18" height="18">';
}

function freshports_Deprecated_Icon_Link($HoverText = '') {
	return '<a href="/' . FAQLINK . '#deprecated">' . freshports_Deprecated_Icon($HoverText) . '</a>';
}

function freshports_Expired_Icon($HoverText = '') {
	$Alt       = _("Expired");
	$HoverText = freshports_HoverTextCleaner($Alt, $HoverText);

	return '<img class="icon" src="/images/expired.gif" alt="' . $Alt . '" title="' . $HoverText . '" width="16" height="16">';
}

function freshports_Expired_Icon_Link($HoverText = '') {
	return '<a href="/' . FAQLINK . '#expired">' . freshports_Expired_Icon($HoverText) . '</a>';
}

function freshports_Expiration_Icon($HoverText = '') {
	$Alt       = _("Expiration Date");
	$HoverText = freshports_HoverTextCleaner($Alt, $HoverText);

	return '<img class="icon" src="/images/expiration.gif" alt="' . $Alt . '" title="' . $HoverText . '" width="16" height="16">';
}

function freshports_Expiration_Icon_Link($HoverText = '') {
	return '<a href="/' . FAQLINK . '#expiration">' . freshports_Expiration_Icon($HoverText) . '</a>';
}

function freshports_Restricted_Icon($HoverText = '') {
	$Alt       = _("Restricted");
	$HoverText = freshports_HoverTextCleaner($Alt, $HoverText);

	return '<img class="icon" src="/images/restricted.jpg" alt="' . $Alt . '" title="' . $HoverText . '" width="16" height="16">';
}

function freshports_Restricted_Icon_Link($HoverText = '') {
	return '<a href="/' . FAQLINK . '#restricted">' . freshports_Restricted_Icon($HoverText) . '</a>';
}

function freshports_Is_Interactive_Icon($HoverText = '') {
	$Alt       = _("Is Interactive");
	$HoverText = freshports_HoverTextCleaner($Alt, $HoverText);

	return '<img class="icon" src="/images/crt.gif" alt="' . $Alt . '" title="' . $HoverText . '" width="16" height="16">';
}

function freshports_Is_Interactive_Icon_Link($HoverText = '') {
	return '<a href="/' . FAQLINK . '#is_interactive">' . freshports_Is_Interactive_Icon($HoverText) . '</a>';
}

function freshports_No_CDROM_Icon($HoverText = '') {
	$Alt       = _("NO CDROM");
	$HoverText = freshports_HoverTextCleaner($Alt, $HoverText);

	return '<img class="icon" src="/images/no_cdrom.jpg" alt="' . $Alt . '" title="' . $HoverText . '" width="16" height="16">';
}

function freshports_No_CDROM_Icon_Link($HoverText = '') {
	return '<a href="/' . FAQLINK . '#no_cdrom">' . freshports_No_CDROM_Icon($HoverText) . '</a>';
}

function freshports_Ignore_Icon($HoverText = '') {
	$Alt       = _("Ignore");
	$HoverText = freshports_HoverTextCleaner($Alt, $HoverText);

	return '<img class="icon" src="/images/ignored.png" alt="' . $Alt . '" title="' . $HoverText . '" width="20" height="21">';
}

function freshports_Ignore_Icon_Link($HoverText = '') {
	return '<a href="/' . FAQLINK . '#ignore">' . freshports_Ignore_Icon($HoverText) . '</a>';
}

function freshports_New_Icon() {
	return '<img class="icon" src="/images/new.gif" alt="' . _('new!') . '" title="' . _('new!') . '" width="28" height="11">';
}

function freshports_Mail_Icon() {
	return '<img class="icon" src="/images/envelope10.gif" alt="' . _('Original commit') . '" title="' . _('Original commit message') . '" width="32" height="18">';
}

function freshports_Commit_Icon() {
	return '<img class="icon" src="/images/copy.gif" alt="' . _('Commit details') . '" title="' . _('FreshPorts commit message') . '" width="16" height="16">';
}

function freshports_CVS_Icon() {
	return '<img class="icon" src="/images/cvs.png" alt="CVS log" title="CVS log" width="19" height="17">';
}

#
# $Title replaces the default hover text.  watch.php passes one, because
# there the icon acts on the list being shown, not on the default lists.
#
function freshports_Watch_Icon($Title = null) {
	return freshports_Themed_Icon('watch-remove', $Title ?? _('Click to remove this from your default watch list[s]'), 16);
}

function freshports_Watch_Icon_Add($Title = null) {
	return freshports_Themed_Icon('watch-add', $Title ?? _(CLICKTOADD), 16);
}

function freshports_Watch_Icon_Empty() {
	return '<img class="icon" src="/images/watch-empty.gif" alt="" title="" width="16" height="1">';
}

#
# Shown for a commit whose commit_log.encoding_losses is true: some of its
# characters could not be stored and were removed.  For git commits these are
# control characters XML cannot hold (git-to-freshports-xml.py); for old CVS
# commits, characters lost converting the commit email.  See the FAQ entry.
#
function freshports_Encoding_Errors() {
	# TRANSLATORS: alt text and tooltip of the icon shown next to such a commit
	$Title = htmlspecialchars(_('Encoding Errors (some characters in this commit were removed)'));
	return '<img class="icon" src="/images/error.gif" alt="' . $Title . '" title="' . $Title . '" width="16" height="16">';
}

function freshports_Encoding_Errors_Link() {
	return '<a href="/' . FAQLINK . '#encodingerrors">' . freshports_Encoding_Errors() . '</a>';
}

function freshports_Repology_Icon() {
	return '<img class="icon" src="/images/repology.png" alt="' . _('View this port on Repology.') . '" title="' . _('View this port on Repology.') . '" width="16" height="16">';
}

function freshports_VuXML_Icon() {
	return '<img class="icon" src="/images/vuxml.gif" alt="' . _('This port version is marked as vulnerable.') . '" title="' . _('This port version is marked as vulnerable.') . '" width="13" height="16">';
}

function freshports_VuXML_Icon_Faded() {
	return '<img class="icon" src="/images/vuxml-faded.gif" alt="' . _('An older version of this port was marked as vulnerable.') . '" title="' . _('An older version of this port was marked as vulnerable.') . '" width="13" height="16">';
}

function freshports_Revision_Icon() {
	return '<img class="icon" src="/images/revision.jpg" alt="' . _('View revision') . '" title="' . _('view revision') . '" width="11" height="15">';
}

function freshports_Annotate_Icon() {
	return '<img class="icon" src="/images/annotate.png" alt="' . _('Annotate / Blame') . '" title="' . _('Annotate / Blame') . '" width="20" height="20">';
}

function freshports_Diff_Icon() {
	return '<img class="icon" src="/images/diff.png" alt="' . _('View diff') . '" title="' . _('view diff') . '" width="15" height="11">';
}


function freshports_VuXML_Link($PackageName, $HasCurrentVulns) {
	$HTML = '<a href="/vuxml.php?package=' . htmlspecialchars(urlencode($PackageName)) . '">';
	if ($HasCurrentVulns) {
		$HTML .= freshports_VuXML_Icon();
	} else {
		$HTML .= freshports_VuXML_Icon_Faded();
	}
	$HTML .= '</a>';

	return $HTML;
}

function freshports_Repology_Link($CategoryNamePortName) {
	$HTML = '<a href="https://repology.org/tools/project-by?repo=freebsd&amp;name_type=srcname&amp;target_page=project_versions&amp;name=' . $CategoryNamePortName . '" rel="noopener noreferrer">';
	$HTML .= freshports_Repology_Icon();
	$HTML .= '</a>';

	return $HTML;
}

#
# The watch-list icons.  With the user's "ask" setting, the icon is a link
# to the watch-list.php page which asks which lists to use; that page only
# shows a form, so a plain link is safe.  Otherwise one click adds the port
# to, or removes it from, the default lists, which changes the database, so
# the icon is the button of a small POST form carrying the user's CSRF
# token (include/csrf.php).  It used to be a link for that too, and then a
# link on any other site could change a logged-in user's watch lists.
#
function freshports_Watch_Link($Action, $WatchListAsk, $ElementID, $wlid, $Title, $Icon) {
	$ElementID = intval($ElementID);
	$wlid      = intval($wlid);

	if ($WatchListAsk == 'ask') {
		$HTML  = '<small><a href="/watch-list.php?' . $Action . '=' . $ElementID . '&amp;ask=1';
		if ($wlid) {
			$HTML .= '&amp;wlid=' . $wlid;
		}
		$HTML .= '" title="' . htmlspecialchars($Title) . '">' . $Icon . '</a></small>';

		return $HTML;
	}

	$HTML  = '<form class="watch-icon" action="/watch-list.php" method="post">';
	$HTML .= '<input type="hidden" name="' . $Action . '" value="' . $ElementID . '">';
	if ($wlid) {
		$HTML .= '<input type="hidden" name="wlid" value="' . $wlid . '">';
	}
	$HTML .= freshports_CsrfField();
	$HTML .= '<button type="submit" title="' . htmlspecialchars($Title) . '">' . $Icon . '</button>';
	$HTML .= '</form>';

	return $HTML;
}

#
# With a $wlid (only watch.php, which shows one list), the icon adds to or
# removes from that list alone (see watch-list.php), whether or not it is a
# default list, so the hover text says "this watch list" instead of naming
# the default lists or counting lists.
#
function freshports_Watch_Link_Add($WatchListAsk, $WatchListCount, $ElementID, $wlid = 0) {
	if ($wlid) {
		$Title = _('Click to add this to this watch list');
		return freshports_Watch_Link('add', $WatchListAsk, $ElementID, $wlid, $Title, freshports_Watch_Icon_Add($Title));
	}

	return freshports_Watch_Link('add', $WatchListAsk, $ElementID, $wlid, _(CLICKTOADD), freshports_Watch_Icon_Add());
}

function freshports_Watch_Link_Remove($WatchListAsk, $WatchListCount, $ElementID, $wlid = 0) {
	if ($wlid) {
		$Title = _('Click to remove this from this watch list');
		return freshports_Watch_Link('remove', $WatchListAsk, $ElementID, $wlid, $Title, freshports_Watch_Icon($Title));
	}

	return freshports_Watch_Link('remove', $WatchListAsk, $ElementID, $wlid,
		sprintf(ngettext('on %d watch list', 'on %d watch lists', $WatchListCount), $WatchListCount),
		freshports_Watch_Icon());
}

function freshports_Email_Link($message_id) {
	#
	# produce a link to the email
	#
	GLOBAL $freshports_mail_archive;

	#
	# if the message id is for freshports, then it's an old message which does not contain
	# a valid message id which can be found in the mailing list archive.
	#
	$HTML  = '<a href="' . htmlentities($freshports_mail_archive . $message_id) . '" rel="noopener noreferrer">';
	$HTML .= freshports_Mail_Icon();
	$HTML .= '</a>';

	return $HTML;
}

function freshports_Commit_Flagged_Icon($Title = null) {
	$Title = $Title ?? _('Commit Flagged');
	return '<img class="icon" src="/images/commit-flagged.gif" alt="' . $Title . '" title="' . $Title . '" width="16" height="16">';
}

function freshports_Commit_Flagged_Not_Icon($Title = null) {
	$Title = $Title ?? _('Commit Not Flagged');
	return '<img class="icon" src="/images/commit-flagged-not.gif" alt="' . $Title . '" title="' . $Title . '" width="16" height="16">';
}

function freshports_Commit_Flagged_Link($message_id) {
	$HTML  = '<a href="/commit-flag.php?message_id=' . $message_id . '&amp;action=remove">';
	$HTML .= freshports_Commit_Flagged_Icon();
	$HTML .= '</a>';

	return $HTML;
}

function freshports_Commit_Flagged_Not_Link($message_id) {
	$HTML  = '<a href="/commit-flag.php?message_id=' . $message_id . '&amp;action=add">';
	$HTML .= freshports_Commit_Flagged_Not_Icon();
	$HTML .= '</a>';

	return $HTML;
}

function freshports_CVS_Link($element_name, $revision) {
	#
	# produce a link to the FreeBSD CVS log
	#

	# make sure the element name starts with a /
	if (substr($element_name, 0, 1) != '/') {
		$element_name = '/' . $element_name;
	}
	$HTML  = '<a href="' . FRESHPORTS_FREEBSD_CVS_URL . $element_name . '?rev=' . $revision . '&amp;content-type=text/x-cvsweb-markup" rel="noopener noreferrer">';
	$HTML .= freshports_CVS_Icon();
	$HTML .= '</a>';

	return $HTML;
}

function freshports_Commit_Link($message_id, $LinkText = '') {
	#
	# produce a link to the commit.  by default, we provide the graphic link.
	#

	$HTML = '<a href="/commit.php?message_id=' . $message_id . '">';
	if ($LinkText == '') {
		$HTML .= freshports_Commit_Icon();
	} else {
		$HTML .= $LinkText;
	}
	$HTML .= '</a>';

	return $HTML;
}

function freshports_Commit_Link_Port_URL($MessageID, $Category, $Port) {

	$HTML = 'https://' . $_SERVER['HTTP_HOST'] . '/commit.php?category=' . $Category . '&port=' . $Port . '&files=yes&message_id=' . $MessageID;

	return $HTML;
}

function freshports_Commit_Link_Port($MessageID, $Category, $Port) {

	$HTML  = '<a href="/commit.php?category=' . $Category . '&amp;port=' . $Port . '&amp;files=yes&amp;message_id=' . $MessageID . '">';
	$HTML .= freshports_Files_Icon();
	$HTML .= '</a>';

	return $HTML;
}

function freshports_MorePortsToShow($message_id, $NumberOfPortsInThisCommit, $MaxNumberPortsToShow) {
	$Link  = freshports_Commit_Link($message_id, '<img class="icon" src="/images/play.gif" alt="' . _('View all ports for this commit') . '" title="' . _('View all ports for this commit') . '" width="13" height="13">');
	$HTML  = sprintf(_('(Only the first %1$d of %2$d items in this commit are shown above. %3$s)'), $MaxNumberPortsToShow, $NumberOfPortsInThisCommit, $Link);

	return $HTML;
}

function freshports_MoreCommitMsgToShow($message_id, $NumberOfLinesShown) {
	$Link  = freshports_Commit_Link($message_id, '<img class="icon" src="/images/play.gif" alt="' . _('View all of this commit message') . '" title="' . _('View all of this commit message') . '" width="13" height="13">');
	$HTML  = sprintf(_('(Only the first %1$d lines of the commit message are shown above %2$s)'), $NumberOfLinesShown, $Link);

	return $HTML;
}

function freshports_CookieClear() {
	SetCookie(USER_COOKIE_NAME, '', array(
		'expires'  => 1, // 0 makes it a session cookie, we actually want it to delete soon
		'path'     => '/',
		'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
		'httponly' => TRUE,
		'samesite' => 'Lax',
	));
}

function freshportsObscureHTML($email) {
	# why obscure?  The spammers catch up.
	return htmlentities($email);
}

#
# this is the link used when commiter_name is not present
# in the commit_log table - such commits are typically
# svn or cvs - with git, we have commiter_name & commiter_email
#
function freshports_CommitterEmailLink_Old($committer) {
	#
	# in an attempt to reduce spam, encode the mailto
	# so the spambots get rubbish, but it works OK in
	# the browser.
	#

	$new_addr = "";
	# Sometimes we see 'marck (doc committer)' or 'dumbbell (src committer)'
	$addr = strtok($committer, ' ') . "@FreeBSD.org";

	$new_addr = freshportsObscureHTML($addr);

	$HTML = '<a href="' . MAILTO . ':' . $new_addr . '" title="' . _('committed by this person') . '">' . htmlspecialchars($committer ?? '') . '</a>';

	return $HTML;
}

#
# this function not yet used
#
function freshports_CommitterEmailLinkExtra($committer, $extrabits) {
	#
	# in an attempt to reduce spam, encode the mailto
	# so the spambots get rubbish, but it works OK in
	# the browser.
	#

	$new_addr = "";
	# Sometimes we see 'marck (doc committer)' or 'dumbbell (src committer)'
	$addr = strtok($committer, ' ') . "@FreeBSD.org";

	$new_addr = freshportsObscureHTML($addr);

	$HTML = "<a href=\"" . MAILTO . ":$new_addr?$extrabits\">" . htmlspecialchars($committer ?? '') . "</a>";

	return $HTML;
}


function freshports_AuthorEmailLink($author_name, $author_email) {
	#
	# in an attempt to reduce spam, encode the mailto
	# so the spambots get rubbish, but it works OK in
	# the browser.
	#

	$new_addr = "";
	$addr = $author_email;

	$new_addr = freshportsObscureHTML($addr);

	$HTML = '<a href="' . MAILTO . ':' . $new_addr . '" title="' . _('authored by this person') . '">' . htmlspecialchars($author_name ?? '') . '</a>';

	return $HTML;
}

function freshports_CommitterEmailLink($committer_name, $committer_email) {
	#
	# in an attempt to reduce spam, encode the mailto
	# so the spambots get rubbish, but it works OK in
	# the browser.
	#

	$new_addr = "";
	$addr = $committer_email;

	$new_addr = freshportsObscureHTML($addr);

	$HTML = '<a href="' . MAILTO . ':' . $new_addr . '" title="' . _('committed by this person') . '">' . htmlspecialchars($committer_name ?? '') . '</a>';

	return $HTML;
}



// common things needs for all freshports php3 pages

function freshports_Start($ArticleTitle, $Description, $Keywords, $Phorum = 0, $ExtraScript = null) {

GLOBAL $ShowAnnouncements;

	header('X-Accel-Buffering: no');

	# every page with the sidebar shows who is logged in: keep it out of shared caches - re #714
	# a page which already chose its own policy, e.g. no-store from the search gate, keeps it
	if (!headers_sent() && !preg_grep('/^Cache-Control:/i', headers_list())) {
		header('Cache-Control: private, no-cache');
	}

	freshports_HTML_Start();
	freshports_Header($ArticleTitle, $Description, $Keywords, $Phorum);

	freshports_body($ExtraScript);

	echo freshports_Logo();
	freshports_navigation_bar_top();

	if (IsSet($ShowAnnouncements)) {
		$Announcement = freshports_AnnouncementsActive();
		if ($Announcement !== null) {
			echo DisplayAnnouncements($Announcement);
		}
	}

	if (ob_get_level() > 0) {
		ob_flush();
	}
	flush();
}

function freshports_Logo() {
GLOBAL $LocalTimeAdjustment;
GLOBAL $FreshPortsName;
GLOBAL $FreshPortsLogo;
GLOBAL $FreshPortsSlogan;
GLOBAL $FreshPortsLogoWidth;
GLOBAL $FreshPortsLogoHeight;

# see /usr/local/etc/freshports/database.php
GLOBAL $dbname;
GLOBAL $dbhost;

GLOBAL $User;

#echo "$LocalTimeAdjustment<br>";

	# a header rather than a table, so it can wrap on narrow screens - see issue #636
	$HTML = '
<header class="site-header">
	<div class="site-header-main"><span class="logo"><a href="';

	if ($_SERVER["PHP_SELF"] == "/index.php") {
		$HTML .= 'other-copyrights.php';
	} else {
		$HTML .= '/';
	}
	$HTML .= '"><img id="fp-logo" src="' . $FreshPortsLogo . '" alt="' . $FreshPortsName . ' -- ' . $FreshPortsSlogan . '" title="' . $FreshPortsName . ' -- ' . $FreshPortsSlogan . '" width="' . $FreshPortsLogoWidth . '" height="' . $FreshPortsLogoHeight . '"></a></span>';

	# the Amazon notes, on the right.  They come before the time zone and the branch
	# details, so those fill the space between the notes and the logo - see issue #702
	$HTML .= '<div class="header-notes">';
	$HTML .= '<span class="amazon">' . _('As an Amazon Associate I earn from qualifying purchases.') . '<br>' . sprintf(_('Want a good read? Try %s'), '<a target="_blank" rel="noopener noreferrer" href="https://www.amazon.com/gp/product/B07PVTBWX7/ref=as_li_tl?ie=UTF8&amp;camp=1789&amp;creative=9325&amp;creativeASIN=B07PVTBWX7&amp;linkCode=as2&amp;tag=thfrdi0c-20&amp;linkId=a5cb3ac309f59900d44401e24a169f05">FreeBSD Mastery: Jails (IT Mastery Book 15)</a>') . '<br>';
	$HTML .= sprintf(_('Want a good monitor light? See my <a href="%s">photos</a>'), 'https://dan.langille.org/2023/12/30/blatant-self-interest-monitor-light/') . '</span>';
	$HTML .= '</div>';

	# beside the logo: the time zone, the bug under it, then the branch details - see issue #702
	$HTML .= '<span class="timezone">' . _('All times are UTC') . '</span>';

    if (defined('SHOW_ANIMATED_BUG') && SHOW_ANIMATED_BUG)
    {
	  $HTML .= '<span class="header-badges"><img src="/images/notbug.gif" width="56" height="50" alt="notbug" title="notbug"></span>';
    }

    define('HEAD_FILE', $_SERVER['DOCUMENT_ROOT'] . '/../.git/HEAD');

	# This file will exist only on dev hosts with a checked out version of the code
    if (file_exists(HEAD_FILE)) {
		# taken from https://stackoverflow.com/questions/7447472/how-could-i-display-the-current-git-branch-name-at-the-top-of-the-page-of-my-de
		#
		$HTML .= '<span class="branch">' . sprintf(_('The git branch used by this host is %s'), '<span class="file">' . implode('/', array_slice(explode('/', file_get_contents(HEAD_FILE)), 2)) . '</span>') . '<br>';
		$HTML .= sprintf(_('The database is %s'), '<span class="file">' . $dbname . '</span>') . '<br>';
		$HTML .= sprintf(_('The db server is %s'), '<span class="file">' . $dbhost . '</span>') . '</span>';
    }


	$HTML .= '</div>';

if (date("M") == 'Nov' && date("j") <= 12) {
	$HTML .= '	<div class="site-header-aside sans nowrap hcentered"><a href="https://www.google.ca/search?q=remembrance+day" rel="noopener noreferrer"><img src="/images/poppy.gif" width="50" height="48" alt="Remember" title="Remember"><br>' . _('I remember') . '</a></div>';
} elseif (defined('UKRAINE') && UKRAINE) {
	$HTML .= '	<div class="site-header-aside sans nowrap hcentered"><img src="/images/ukraine.png" width="133" height="100" alt="Ukraine" title="Ukraine"></div>';
} else {
	$HTML .= '	<div class="site-header-aside">';
	$HTML .= '<div id="followus"><div class="header">' . _('Follow us') . '</div><a href="https://news.freshports.org/" rel="noopener noreferrer">' . _('Blog') . '</a><br><a href="https://twitter.com/freshports/" rel="noopener noreferrer">Twitter</a><br><a href="https://freshports.wordpress.com/" rel="noopener noreferrer">' . _('Status page') . '</a><br></div><a rel="me" href="https://bsd.network/@dvl">Mastodon</a>';

	$HTML .= '</div>';
	
}

# the search box and the language and text size pickers live in the header on every
# device, so they are always easy to find; a visitor who cannot read English, or who
# cannot read small text, should not have to hunt for them.
# menu-link and menu-button are only shown on narrow screens, where the sidebar is
# tucked away; menu-button stays pinned to the top-right corner so it can be used
# from anywhere on the page.  With JavaScript, menu-button opens and closes the
# sidebar as a drawer; without it, both links jump to it.
#
# set_focus_search is only set for logged in visitors; is_object() guards pages without getvalues.php
require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/searches.php');
$Searches = new Searches(null);
$HTML .= '<div class="header-tools">' . $Searches->GetFormHeader(is_object($User) && !empty($User->set_focus_search)) .
         freshports_i18n_language_picker() . freshports_fontsize_picker() . '</div>';

$HTML .= '
	<a class="menu-link" href="#sidebar">' . _('Menu') . '</a>
	<a class="menu-button" href="#sidebar" title="' . _('Open the menu') . '" data-close-label="' . htmlspecialchars(_('Close')) . '" data-close-title="' . htmlspecialchars(_('Close the menu')) . '">&#9776; ' . _('Menu') . '</a>
</header>
';

	return $HTML;
}

function freshports_detect_holidays($now) {
	$month = date("n", $now);

	// June is LGBTQ+ Pride Month
	if ($month == "06") return "pride";

	return '';
}

function freshports_HTML_Start() {
GLOBAL $Debug;

$holiday = freshports_detect_holidays(time());

echo HTML_DOCTYPE . '
<html lang="' . freshports_i18n_html_lang() . '"' . ($holiday ? ' class="holiday ' . $holiday . '"' : '') . '>
';
}

function freshports_HEAD_charset() {
	return '
	<meta http-equiv="Content-Type" content="text/html; charset=' . FRESHPORTS_ENCODING . '">
	<meta name="viewport" content="width=device-width, initial-scale=1">
';
}

function freshports_HEAD_main_items() {
	return '
	<link rel="SHORTCUT ICON" href="/favicon.ico">

	<link rel="alternate" type="application/rss+xml" title="FreshPorts - The Place For Ports" href="https://' . $_SERVER['HTTP_HOST'] . '/--/feeds/commits.php">
	<link rel="alternate" type="application/atom+xml" title="FreshPorts - The Place For Ports (Atom)" href="https://' . $_SERVER['HTTP_HOST'] . '/--/feeds/commits.php?format=atom">

	<link rel="search" type="application/opensearchdescription+xml" href="https://' . $_SERVER['HTTP_HOST'] . '/opensearch.php" title="FreshPorts">

	<link rel="apple-touch-icon" sizes="57x57" href="/images/apple-icon-57x57.png">
	<link rel="apple-touch-icon" sizes="60x60" href="/images/apple-icon-60x60.png">
	<link rel="apple-touch-icon" sizes="72x72" href="/images/apple-icon-72x72.png">
	<link rel="apple-touch-icon" sizes="76x76" href="/images/apple-icon-76x76.png">
	<link rel="apple-touch-icon" sizes="114x114" href="/images/apple-icon-114x114.png">
	<link rel="apple-touch-icon" sizes="120x120" href="/images/apple-icon-120x120.png">
	<link rel="apple-touch-icon" sizes="144x144" href="/images/apple-icon-144x144.png">
	<link rel="apple-touch-icon" sizes="152x152" href="/images/apple-icon-152x152.png">
	<link rel="apple-touch-icon" sizes="180x180" href="/images/apple-icon-180x180.png">
	<link rel="icon" type="image/png" sizes="192x192"  href="/images/android-icon-192x192.png">
	<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32x32.png">
	<link rel="icon" type="image/png" sizes="96x96" href="/images/favicon-96x96.png">
	<link rel="icon" type="image/png" sizes="16x16" href="/images/favicon-16x16.png">
	<link rel="manifest" href="/manifest.json">
	<meta name="msapplication-TileColor" content="#ffffff">
	<meta name="msapplication-TileImage" content="/images/ms-icon-144x144.png">
	<meta name="theme-color" content="#ffffff">
';
}



function freshports_HEAD_Title($ArticleTitle) {
	echo "
	<TITLE>FreshPorts";

	if ($ArticleTitle) {
		echo " -- $ArticleTitle";
	}

	echo "</TITLE>
	";
}


function freshports_Header($ArticleTitle, $Description, $Keywords, $Phorum=0) {

	GLOBAL $FreshPortsName;

	echo "<head>\n";
	if (defined('INCLUDE_GOOGLE_GTAG') && INCLUDE_GOOGLE_GTAG) {
                echo "<!-- Google tag (gtag.js) -->
<script async src=\"https://www.googletagmanager.com/gtag/js?id=G-XD83WKV7CC\"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());

  gtag('config', 'G-XD83WKV7CC');
</script>";
	}
	echo "
	<title>" . $FreshPortsName;

	if ($ArticleTitle) {
		echo " -- $ArticleTitle";

	}

	echo "</title>
";

	freshports_style($Phorum);
	
	echo freshports_HEAD_charset();

	# freshports.js is deferred, so it hides the pickers' Change buttons only after
	# the page loads.  This class lets the stylesheet hide them from the start.
	echo "
	<script>document.documentElement.classList.add('js');</script>
";

	echo "
	<meta name=\"description\" content=\"";

	if ($Description) {
		echo htmlspecialchars($Description);
	} else {
		echo htmlspecialchars($ArticleTitle);
	}

	echo "\">
	<meta name=\"keywords\"    content=\"" . htmlspecialchars($Keywords) . "\">
";

	echo freshports_HEAD_main_items();

	echo freshports_IndexFollow($_SERVER["PHP_SELF"]);

	echo "</head>\n";
}

function freshports_style($Phorum=0) {
	$version = substr(hash_file('sha1', $_SERVER['DOCUMENT_ROOT'] . '/css/freshports.css'), 0, 8);
	echo '	<link rel="stylesheet" href="/css/freshports.css?v=' . $version . '" type="text/css">' . "\n";

	# the visitor's choice of text size - see issue #690
	$fontsize = freshports_fontsize_css();
	if ($fontsize) {
		echo '	<style>' . $fontsize . '</style>' . "\n";
	}
}

function freshports_body($ExtraScript = null) {

GLOBAL $Debug;

echo "\n" . '<BODY>';

# most often used for page setup, hiding elements, etc
if (!empty($ExtraScript)) {
  echo $ExtraScript;
}
}

function freshports_Category_Name($CategoryID, $dbh) {
	$sql = 'select name from categories where id = $1';

//	echo $sql;

	$result = pg_query_params($dbh, $sql, array($CategoryID));
	if (!$result) {
		echo freshports_QueryFailed($dbh);
		exit;
	}

	$myrow = pg_fetch_array($result, 0);

//	echo $myrow["name"];

	return $myrow["name"];
}

function freshports_in_array($value, $array) {
  $Count = count($array);
  for ($i = 0; $i < $Count; $i++) {
     if ($array[$i] == $value) {
         return 1;
     }
  }

  return 0;
}

function freshports_PortIDFromPortCategory($category, $port, $dbh) {
	$sql = 'select pathname_id($1) as id';

	$result = pg_query_params($dbh, $sql, array('ports/' . $category. '/' . $port));
	if (pg_num_rows($result)) {
		$myrow = pg_fetch_array($result, 0);
		$PortID = $myrow["id"];
	}

	return $PortID;
}

function freshports_CategoryIDFromCategory($category, $dbh) {
   $sql = 'select categories.id from categories where categories.name = $1';

   $result = pg_query_params($dbh, $sql, array($category));
   if(pg_num_rows($result)) {
      $myrow = pg_fetch_array($result, 0);
      $CategoryID = $myrow["id"];
   }
   
   return $CategoryID;
}

function freshports_SideBarHTML($Self, $URL, $Label, $Title) {
   if ($Self == $URL || ($Self == '/index.php' && $URL == '/')) {
      $HTML = $Label;
   } else {
      $HTML = '<a href="' . $URL . '" title="' . $Title . '">' . $Label . '</a>';
   }

   return $HTML . '<br>';
}

function freshports_YNToCheckbox($Value) {
// this function takes a Y/N value and converts it to
// HTML suitable for a checkbox.
   $HTML = 'value="ON"';
   if ($Value == "Y") {
      $HTML .= " checked";
   }

   return $HTML;
}

function freshports_ONToYN($Value) {
   if ($Value == "ON") {
      $YN = "Y";
   } else {
      $YN = "N";
   }

   return $YN;
}


#
# What follows a dependency which amd64 has and these architectures do not.
#
function freshports_not_on_arches($Arches) {
	# TRANSLATORS: %s is one or more architectures, such as: aarch64, i386
	return ' (' . sprintf(_('not on %s'), htmlentities(implode(', ', $Arches))) . ')';
}

#
# Return the entries of $DependsList which do not appear in $Remove,
# keeping their order.  Both are whitespace-separated depends lists.
# Used to take BUILD_RUN_DEPENDS out of BUILD_DEPENDS and RUN_DEPENDS,
# which the ports framework appends it to.
#
function freshports_depends_subtract($DependsList, $Remove) {
	$depends = preg_split('!\s+!', trim($DependsList ?? ''), -1, PREG_SPLIT_NO_EMPTY);
	$remove  = preg_split('!\s+!', trim($Remove      ?? ''), -1, PREG_SPLIT_NO_EMPTY);

	return implode(' ', array_diff($depends, $remove));
}


#
# The category/port each entry of $DependsList is for, without any flavor.
# e.g. 'py312-yaml>0:devel/py-yaml@py312 gmake:devel/gmake' gives devel/py-yaml
# and devel/gmake
#
function freshports_depends_origins($DependsList) {
	$origins = array();
	foreach (preg_split('!\s+!', trim($DependsList ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $depend) {
		# it can be a full path: /usr/ports/devel/gmake
		if (preg_match('!^[^:]*:(?:/[^:@]*/)?([^/:@]+/[^/:@]+)!', $depend, $matches)) {
			$origins[] = $matches[1];
		}
	}

	return $origins;
}

#
# $NotOn is for the dependencies which other architectures do not have: the
# arches, indexed by category/port.  See PortDependencies::ArchNotes().
#
function freshports_depends_links($dbh, $DependsList, $BranchName = BRANCH_HEAD, $NotOn = array()) {
	$Debug = 0;

	if ($Debug) {
		echo '$DependsList is <pre>';
		var_dump($DependsList);
		echo '</pre>';
	}

	// sometimes they have multiple spaces in the data...
	// The trim removes any leading/trailing spaces
	$temp = trim(preg_replace('!\s+!', ' ', $DependsList));

	if (empty($temp))
	{
		# sometimes we get trailing spaces.
		return '';
	}


	if ($Debug) {
		echo '$temp is <pre>';
		var_dump($temp);
		echo '</pre>';
	}

	// split each depends up into different bits
	$depends = explode(' ', $temp);
	if ($Debug) {
		echo '$depends is <pre>';
		var_dump($depends);
		echo '</pre>';
	}
	$Count = count($depends);
	$HTML  = '';
	foreach ($depends as $depend) {
		// split one depends into the library and the port name (/usr/ports/<category>/<port>)
		if ($Debug) echo "depends is '$depend'<br>";

		$DependsArray = explode(':', $depend);
		if ($Debug) {
			echo '$DependsArray is <pre>';
			var_dump($DependsArray);
			echo '</pre>';
		}

		// now extract the port and category from this port name
		// it might look like: /usr/local/bin/perl5.16.3:/usr/local/PORTS-head/lang/perl5.16
		//                 or: yasm:/usr/local/repos/PORTS-2016Q1/devel/yasm
		// try it this way
		$full_path = PATH_TO_PORTSDIR . PORTSDIR_PREFIX . $BranchName . '/';
		if ($Debug) echo "full_path=$full_path<br>";

		$CategoryPort = str_replace($full_path, '', $DependsArray[1]) ;

		if ($Debug) echo "CategoryPort='$CategoryPort'<br>";

		// if that has no effect, try it the old way:
		// we might have old stuff stored in the db.  Which makes me think: we should store it another way in the db.
		if ($CategoryPort == $DependsArray[1]) {
		   $CategoryPort = str_replace('/usr/ports/', '', $DependsArray[1]) ;
		}
		$CategoryPortArray = explode('/', $CategoryPort);

		$HTML .= '<li>' . freshports_link_text_to_port_single(basename($DependsArray[0]), $CategoryPortArray[0], $CategoryPortArray[1], $BranchName);

		$origin = freshports_depends_origins($depend)[0] ?? '';
		if (isset($NotOn[$origin])) {
			$HTML .= freshports_not_on_arches($NotOn[$origin]);
		}
		$HTML .= '</li>';
	}

	return $HTML;
}


function freshports_PortsMoved($port, $PortsMoved) {
	$HTML = '';

	if ($PortsMoved->port == '') {
		$HTML .= sprintf(_('port deleted on %s'), $PortsMoved->date);
	} else {
		if ($PortsMoved->from_port_id == $PortsMoved->to_port_id) {
			$HTML .= sprintf(_('resurrected on %s'), $PortsMoved->date);
		} else {
			$OtherPort  = '<a href="/' . $PortsMoved->category .                                 '/">' . $PortsMoved->category . '</a>';
			$OtherPort .= '/';
			$OtherPort .= '<a href="/' . $PortsMoved->category . '/'   . $PortsMoved->port     . '/">' . $PortsMoved->port     . '</a>';
			if ($PortsMoved->from_port_id == $port->id) {
				$HTML .= sprintf(_('port moved to %1$s on %2$s'), $OtherPort, $PortsMoved->date);
			} else {
				$HTML .= sprintf(_('port moved here from %1$s on %2$s'), $OtherPort, $PortsMoved->date);
			}
		}
	}

	$HTML .= '<br>';
	$HTML .= _('REASON:') . ' ' . $PortsMoved->reason . '<br>';

	return $HTML;
}

function freshports_PortsUpdating($port, $PortsUpdating) {
	$HTML  =                    _forDisplay($PortsUpdating->date);
	# these match the field names in /usr/ports/UPDATING, so they are not translated
	$HTML .= '<pre>Affects: ' . _forDisplay($PortsUpdating->affects) . '</pre>';
	$HTML .= '<pre>Author: '  . _forDisplay($PortsUpdating->author)  . '</pre>';
	$HTML .= '<pre>Reason: '  . _forDisplay($PortsUpdating->reason)  . '</pre>';

	return $HTML;
}

function freshports_navigation_bar_top() {
}

function freshports_PortSuggestions($Suggestions) {
	#
	# $Suggestions is the output of Port::SuggestionsFor()
	# Used by the 404 page and by search when nothing is found.
	# see https://github.com/FreshPorts/freshports/issues/614
	#
	$HTML = '';
	if (empty($Suggestions)) {
		return $HTML;
	}

	$HTML .= '<P>' . _('Perhaps you meant one of these:') . "</P>\n";
	# class aligned lines up the descriptions - see freshports.css
	$HTML .= '<ul class="aligned">' . "\n";
	foreach ($Suggestions as $Suggestion) {
		$CategoryPort = $Suggestion['category'] . '/' . $Suggestion['name'];
		$HTML .= '<li><span><a href="' . htmlspecialchars($Suggestion['link']) . '">' . htmlspecialchars($CategoryPort) . '</a></span>';
		$HTML .= '<span>' . htmlspecialchars($Suggestion['short_description'] ?? '') . "</span></li>\n";
	}
	$HTML .= "</ul>\n";

	return $HTML;
}

function freshports_copyright() {
	return '<small><a href="/legal.php" target="_top" title="' . _('This material is copyrighted') . '">' . _('Copyright') . '</a> &copy; ' . COPYRIGHTYEARS . ' <a href="' . COPYRIGHTHOLDERURL . '" rel="noopener noreferrer">' . COPYRIGHTHOLDER . '</a>. ' . _('All rights reserved.') . '</small>';
}

# Show which release a server runs, in the page source only.
# A package install has VERSION, written by the freshports-www port at install time.
# A git checkout (dev, dvl) has no VERSION; use git describe instead, e.g. 2.16.1-2-gbbee08fe.
# The tags match the package versions, so both forms read the same way.
function freshports_PackageVersionComment() {
	$Version = freshports_InstalledVersion(dirname(__DIR__));

	if ($Version === '') {
		return '';
	}

	# '--' is not allowed inside an HTML comment
	return "\n<!-- freshports-www " . str_replace('--', '- -', htmlspecialchars($Version)) . " -->\n"
	     . freshports_BranchComment('freshports-www', freshports_InstalledBranch(dirname(__DIR__)));
}

# Show which branch a git checkout is on, in the page source only, e.g.
#
#   <!-- branch freshports-www main -->
#   <!-- branch ingress-scripts 522-latest-commits-file -->
#
# freshports-versions.py, which builds the all-sites versions page, reads
# them, so anyone can see which branch dvl and dev are testing.  A package
# install, or a checkout with a detached HEAD, has no branch: '' is returned
# and nothing is shown.
function freshports_BranchComment($Name, $Branch) {
	if ($Branch === '') {
		return '';
	}

	# '--' is not allowed inside an HTML comment
	return '<!-- branch ' . str_replace('--', '- -', htmlspecialchars($Name . ' ' . $Branch)) . " -->\n";
}

# The branch the git checkout in $Root is on.  '' for a package install
# (it has VERSION) or a detached HEAD.
function freshports_InstalledBranch($Root) {
	if (is_readable($Root . '/VERSION') || !is_dir($Root . '/.git')) {
		return '';
	}

	# as in freshports_InstalledVersion(): the checkout belongs to someone else
	$Root   = escapeshellarg($Root);
	$Branch = trim((string) shell_exec("git -C $Root -c safe.directory=$Root symbolic-ref --short -q HEAD 2>/dev/null"));

	return preg_match('/^\S+$/', $Branch) ? $Branch : '';
}

# The release installed in $Root: the VERSION file a package install writes,
# or git describe for a git checkout.  '' if neither gives one.
function freshports_InstalledVersion($Root) {
	$Version = '';
	if (is_readable($Root . '/VERSION')) {
		$Version = trim(file_get_contents($Root . '/VERSION'));
	} elseif (is_dir($Root . '/.git')) {
		# php-fpm runs as www, but the checkout belongs to someone else,
		# so git needs safe.directory or it refuses with "dubious ownership"
		$Root = escapeshellarg($Root);
		$Version = trim((string) shell_exec("git -C $Root -c safe.directory=$Root describe --tags --always 2>/dev/null"));
	}

	return $Version;
}

# FreshSource, the sibling site, is installed on the same web server.
define('FRESHSOURCE_ROOT', '/usr/local/www/freshsource');

# The local package database; it changes whenever a package is installed,
# upgraded or removed.
define('FRESHPORTS_PKG_DB', '/var/db/pkg/local.sqlite');

# Show which release of freshsource-www and fp-listen this web server runs,
# in the page source only, one comment per line, e.g.
#
#   <!-- webserver freshsource-www 2.3.15.2_2 -->
#   <!-- webserver fp-listen 2.1.0 -->
#
# freshports-versions.py, which builds the all-sites versions page, reads
# them.  fp-listen is named without its py314- flavor prefix, so the name
# stays the same when the default Python version changes.  A program which
# is not installed is left out.
function freshports_WebserverVersionComments() {
	$Versions = array();

	$Version = freshports_InstalledVersion(FRESHSOURCE_ROOT);
	if ($Version !== '') {
		$Versions['freshsource-www'] = $Version;
	}

	# e.g. "2.1.0"; the glob finds it whatever the Python flavor
	$Version = trim((string) shell_exec("/usr/sbin/pkg query -g '%v' 'py*-freshports-fp-listen' 2>/dev/null"));
	if (preg_match('/^\S+$/', $Version)) {
		$Versions['fp-listen'] = $Version;
	}

	$HTML = '';
	foreach ($Versions as $Name => $Version) {
		# '--' is not allowed inside an HTML comment
		$HTML .= '<!-- webserver ' . str_replace('--', '- -', htmlspecialchars($Name . ' ' . $Version)) . " -->\n";
	}

	# fp-listen is always a package; FreshSource may be a git checkout
	$HTML .= freshports_BranchComment('freshsource-www', freshports_InstalledBranch(FRESHSOURCE_ROOT));

	return $HTML;
}

# The newest mtime of the files the web server versions come from, or 0.
function freshports_WebserverVersionsLastModified() {
	return max(freshports_VersionFilesLastModified(FRESHSOURCE_ROOT),
	           (int) @filemtime(FRESHPORTS_PKG_DB));
}

# Written by system_status.sh on the ingress host, one "name version" per line,
# and mounted read-only here.  It is rewritten only when a version changes.
# A git checkout (dvl, dev) adds its branch: "name version branch".
define('FRESHPORTS_INGRESS_VERSIONS', '/var/db/freshports/cache/html/ingress-versions.txt');

# Show which release of the ingress code and packages this site's ingress host
# runs, in the page source only, one comment per line, e.g.
#
#   <!-- ingress ingress-scripts 2.3.7 -->
#   <!-- ingress freshports-periodics 1.4 -->
#
# followed by a branch comment (see freshports_BranchComment()) for each
# git checkout.  Nothing is shown if the file is missing or unreadable.
function freshports_IngressVersionComments() {
	$Lines = @file(FRESHPORTS_INGRESS_VERSIONS, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	if ($Lines === false) {
		return '';
	}

	$HTML     = '';
	$Branches = '';
	foreach ($Lines as $Line) {
		if (!preg_match('/^([A-Za-z0-9._+-]+) (\S+)(?: (\S+))?$/', trim($Line), $Matches)) {
			continue;
		}

		# '--' is not allowed inside an HTML comment
		$HTML .= '<!-- ingress ' . str_replace('--', '- -', htmlspecialchars($Matches[1] . ' ' . $Matches[2])) . " -->\n";
		$Branches .= freshports_BranchComment($Matches[1], $Matches[3] ?? '');
	}
	$HTML .= $Branches;

	return $HTML;
}

# The mtime of the ingress versions file, or 0 if there is none.
function freshports_IngressVersionsLastModified() {
	$Time = @filemtime(FRESHPORTS_INGRESS_VERSIONS);

	return $Time === false ? 0 : $Time;
}

# Returns a Last-Modified time (unix) for a page that shows the version,
# for use with freshports_ConditionalGetUnix().
#
# This is the most recent modification time of these files:
#   - the page itself
#   - VERSION, written when the package is installed
#   - .git/index, .git/HEAD, .git/packed-refs and .git/refs/tags, which change
#     on a git pull, checkout, or new tag
#
# Files which do not exist are skipped.
function freshports_VersionLastModified() {
	return max((int) @filemtime($_SERVER['SCRIPT_FILENAME']),
	           freshports_VersionFilesLastModified(dirname(__DIR__)));
}

# The newest mtime of the files freshports_InstalledVersion($Root) reads,
# or 0 if none exists.
function freshports_VersionFilesLastModified($Root) {
	$Files = array($Root . '/VERSION', $Root . '/.git/index',
	               $Root . '/.git/HEAD', $Root . '/.git/packed-refs', $Root . '/.git/refs/tags');

	$Latest = 0;
	foreach ($Files as $File) {
		if (file_exists($File)) {
			$Latest = max($Latest, filemtime($File));
		}
	}

	return $Latest;
}

function FormatTime($Time, $Adjustment, $Format) {
#echo "$Time<br>";
#echo time() . "<br>";
	# day and month names follow the visitor's language - see freshports_i18n_date()
	return freshports_i18n_date(strtotime($Time) + $Adjustment, $Format);
}

function freshports_UpdatingOutput($NumRowsUpdating, $PortsUpdating, $port) {
	$HTML = '';

	if ($NumRowsUpdating > 0) {
		$HTML .= '<table class="ports-updating fullwidth bordered">' . "\n";
		$HTML .= "<tr>\n";
		$HTML .= freshports_PageBannerTextWithID(_('Notes from UPDATING'), 'updating');
		$HTML .= "<tr><td><dl>\n";
		$HTML .= '<dt>' . sprintf(_('These upgrade notes are taken from %s'), '<a href="/UPDATING">/usr/ports/UPDATING</a>') . '</dt>';
		$HTML .= "<dd><ul>\n";

		$Hiding = false;
		for ($i = 0; $i < $NumRowsUpdating; $i++) {
			$PortsUpdating->FetchNth($i);
			if ($i == 1) {
				$Hiding = true;
				# end the old list, start a new list
				$HTML .= "</ul></dd>\n";
				$HTML .= '<dt><a href="#" id="UPDATING-Extra-show" class="showLink" onclick="showHide(\'UPDATING-Extra\');return false;">' . sprintf(_('Expand this list (%d items)'), $NumRowsUpdating - 1) . '</a></dt>';
				$HTML .= '<dd id="UPDATING-Extra" class="more UPDATING">';

				# start the new list of all hidden items
				$HTML .= "<ul>\n";
			}

			$HTML .= '<li>' . freshports_PortsUpdating($port, $PortsUpdating) . "</li>\n";
		}
		if ($Hiding) {
			$HTML .= '<li class="nostyle"><a href="#" id="UPDATING-Extra-hide2" class="hideLink" onclick="showHide(\'UPDATING-Extra\');return false;">' . _('Collapse this list.') . '</a></li>';
		}

		$HTML .= "</ul></dd>";
		$HTML .= "</dl></td></tr>\n";
		$HTML .= "</table>\n";
	}

	return $HTML;
}

function freshports_PortCommitsHeader($port) {
	# print the header for the commits for a port

	GLOBAL $User;
	
	$HTML = '';

	$HTML .= '<table class="commit-list fullwidth bordered">' . "\n";
	$HTML .= "<tr>\n";

	$Columns = 3;

	$HTML .= freshports_PageBannerTextColSpan(_("Commit History - (may be incomplete: for full details, see links to repositories near top of page)"), $Columns);

	if ($port->IsSlavePort()) {
		$HTML .= '<tr><td colspan="' . $Columns . '">'; 
		list($MyCategory, $MyPort) = explode('/', $port->master_port);
		$HTML .= sprintf(_('This is a slave port.  You may also want to view the commits to the master port: %s'), freshports_link_to_port_single($MyCategory, $MyPort));
		$HTML .= '</td></tr>';
	}

	$HTML .= '<tr><th>' . _('Commit') . '</th><th>' . _('Credits') . '</th><th>' . _('Log message') . '</th>';

	$HTML .= "</tr>\n";

	return $HTML;
}

function freshports_PackageVersion($PortVersion, $PortRevision, $PortEpoch) {
	$PackageVersion = '';

	if (IsSet($PortVersion) && strlen($PortVersion) > 0) {
		$PackageVersion .= $PortVersion;
	        
		if (IsSet($PortRevision) && strlen($PortRevision) > 0 && $PortRevision != "0") {
    			$PackageVersion .= FRESHPORTS_VERSION_REVISION_JOINER . $PortRevision;
		}

		if (!empty($PortEpoch)) {
    			$PackageVersion .= FRESHPORTS_VERSION_EPOCH_JOINER . $PortEpoch;
		}
	}

	return $PackageVersion;
}

function freshports_CheckForOutdatedVulnClaim($commit, $port, $VuXMLList) {
	# This is a situation where the most recent commit listed
	# for a port may not accurately reflect the current state
	# of the port.  It is thought this would happen only for slave ports
	# where the master port has been updated.  Such a commit would not
	# appear under the slave port, thereby giving a false impression
	# that the slave port was still vulnerable.
	#

	$HTML = '';

	if (IsSet($VuXMLList[$commit->id])) {
		# yes, the most recent commit has been marked as vulnerable
		if ($port->IsSlavePort()) {
			# Yes, we have a slave port here
			# is the version for this commit, the same as the port?
			$CommitVersion = freshports_PackageVersion($commit->{'port_version'},  $commit->{'port_revision'},  $commit->{'port_epoch'});
			$PortVersion   = freshports_PackageVersion($port->{'version'},         $port->{'revision'},         $port->{'epoch'});

			if ($CommitVersion != $PortVersion) {
				$HTML .= '<p>' . sprintf(_('<b>NOTE</b>: This slave port may no longer be vulnerable to issues shown below because the <a href="%s">master port</a> has been updated.'), '/' . $port->master_port . '/') . "</p>\n";
			}
		}
	}

	return $HTML;
}

function freshports_PortCommits($port, $PageNumber = 1, $NumCommitsPerPage = 100) {
	# print all the commits for this port
	

	GLOBAL $User;

	$HTML = '';

	require_once('Pager/Pager.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit_log_ports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/user_tasks.php');

	$Commits = new Commit_Log_Ports($port->dbh);
	$Commits->Debug = 0;

	#	
	# get the count without excuting the whole query
	# we don't want to pull back all the data.
	#
	$NumCommits = $Commits->Count($port->id);
	$params = array(
			'mode'        => 'Sliding',
			'perPage'     => $NumCommitsPerPage,
			'delta'       => 5,
			'totalItems'  => $NumCommits,
			'urlVar'      => 'page',
			'currentPage' => $PageNumber,
			'spacesBeforeSeparator' => 1,
			'spacesAfterSeparator'  => 1,
			'append'                => false,
			'path'			=> '/' . $port->category . '/' . $port->port,
			'fileName'              => '?page=%d#history', 	# there are two places #history is set.  This is #1
			'altFirst'              => _('First Page'),
			'firstPageText'         => _('First Page'),
			'altLast'               => _('Last Page'),
			'lastPageText'          => _('Last Page'),
		);

	# use @ to suppress: Non-static method Pager::factory() should not be called statically
	$Pager = @Pager::factory($params);
	
	// Results from methods:
	if ($Commits->Debug) {
		echo '<pre>';
		echo 'getCurrentPageID()...: '; var_dump($Pager->getCurrentPageID());
		echo 'getNextPageID()......: '; var_dump($Pager->getNextPageID());
		echo 'getPreviousPageID()..: '; var_dump($Pager->getPreviousPageID());
		echo 'numItems()...........: '; var_dump($Pager->numItems());
		echo 'numPages()...........: '; var_dump($Pager->numPages());
		echo 'isFirstPage()........: '; var_dump($Pager->isFirstPage());
		echo 'isLastPage().........: '; var_dump($Pager->isLastPage());
		echo 'isLastPageComplete().: '; var_dump($Pager->isLastPageComplete());
		echo '$Pager->range........: '; var_dump($Pager->range);
		echo '</pre>';
	}

	$links = $Pager->GetLinks();

	# the <p> tags are added where this is used
	$NumCommitsHTML = sprintf(_('Number of commits found: %d'), $NumCommits);

	$Offset = 0;
	$PageLinks = $links['all'];
	$PageLinks = str_replace('&amp;page=1"', '"', $PageLinks);
	if ($PageLinks != '') {
		$offset = $Pager->getOffsetByPageId();
		$NumOnThisPage = $offset[1] - $offset[0] + 1;
		$Offset = $offset[0] - 1;
		$NumCommitsHTML .= ' ' . sprintf(_('(showing only %d on this page)'), $NumOnThisPage);
		unset($offset);
	}

	if ($PageLinks != '') {
		$PageLinksHTML = '<p class="pagination">' . $PageLinks . '</p>';
	} else {
		$PageLinksHTML = '';
	}

	# this is the 1st of 2 places where NumCommitsHTML is used.
	$HTML .= '<p id="history">' . $NumCommitsHTML . freshports_AnchorLink('history') . '</p>' . $PageLinksHTML;

	if ($Commits->Debug) echo "PageNumber='$PageNumber'<br>Offset='$Offset'<br>";
	
	$Commits->LimitSet($NumCommitsPerPage);
	$Commits->OffsetSet($Offset);
	$NumRows = $Commits->FetchInitialise($port->id);
	# if no commits on this branch, don't fetch
	if ($NumRows > 0) {
		$port->LoadVulnerabilities();

		$Commits->FetchNthCommit(0);

		$HTML .= freshports_CheckForOutdatedVulnClaim($Commits, $port, $port->VuXML_List);

		$HTML .= freshports_PortCommitsHeader($port);

		$LastVersion = '';
		for ($i = 0; $i < $NumRows; $i++) {
			$Commits->FetchNthCommit($i);
			$HTML .= freshports_PortCommitPrint($Commits, $port->category, $port->port, $port->VuXML_List);
		}
	}

	$HTML .= freshports_PortCommitsFooter($port);
	
	# this is the 2nd of 2 places where NumCommitsHTML is used.
	# no id=history here
	$HTML .= '<p>' . $NumCommitsHTML . '</p>' . $PageLinksHTML;

	return $HTML;
}

function freshports_PortCommitPrint($commit, $category, $port, $VuXMLList) {
	GLOBAL $DateFormatDefault;
	GLOBAL $TimeFormatDefault;
	GLOBAL $freshports_CommitMsgMaxNumOfLinesToShow;
	GLOBAL $User;


	# if the message_id does not contain freebsd.org, it's a git commit
	#
	$GitCommit = strpos($commit->message_id, 'freebsd.org') == false;
	$HTML = '';

	# print a single commit for a port
	$HTML .= "<tr><td class=\"commit-details\">";
	

	# output the VERSION and REVISION
	$PackageVersion = freshports_PackageVersion($commit->{'port_version'},  $commit->{'port_revision'},  $commit->{'port_epoch'});
	if (strlen($PackageVersion) > 0) {
		$HTML .= '<span class="element-details">' . $PackageVersion . '</span><br>';
	}

	# commit_date comes from the database as e.g. '04 Apr 2024 13:19:47'; English shows it as is
	if (FRESHPORTS_LOCALE == I18N_DEFAULT_LOCALE) {
		$HTML .= $commit->commit_date . '<br>';
	} else {
		$HTML .= freshports_i18n_date(strtotime($commit->commit_date), 'd M Y H:i:s') . '<br>';
	}
	if ($GitCommit) {
		$HTML .= freshports_git_commit_Link_freebsd ($commit->message_id, $commit->repo_hostname, $commit->path_to_repo);
		$HTML .= freshports_git_commit_Link_codeberg($commit->message_id, $commit->repo_hostname, $commit->path_to_repo);
		$HTML .= freshports_git_commit_Link_github  ($commit->message_id, $commit->repo_hostname, $commit->path_to_repo);
		$HTML .= freshports_git_commit_Link_gitlab  ($commit->message_id, $commit->repo_hostname, $commit->path_to_repo);
	} else {
		if (isset($commit->svn_revision)) {
			$HTML .= freshports_svn_commit_Links($commit->svn_revision, $commit->commit_hash ?? null, $commit->repo_hostname, $commit->path_to_repo);
	        }
	}

	if (!$GitCommit) {
		$HTML .= freshports_Email_Link($commit->message_id);
	}

	if ($commit->EncodingLosses()) {
		$HTML .= '&nbsp;'. freshports_Encoding_Errors_Link();
	}
	$HTML .= '&nbsp;';

	$HTML .= freshports_Commit_Link_Port($commit->message_id, $category, $port);

	if ($commit->stf_message != '') {
		$HTML .= '&nbsp;' . freshports_SanityTestFailure_Link($commit->message_id);
	}

	if (IsSet($VuXMLList[$commit->id])) {
		$HTML .= '&nbsp;<a href="/vuxml.php?vid=' . urlencode($VuXMLList[$commit->id]) . '">' . freshports_VuXML_Icon() . '</a>';
	}

	// indicate if this port needs refreshing from CVS
	if ($commit->{'needs_refresh'}) {
		$HTML .= " " . freshports_Refresh_Icon_Link() . "\n";
	}

	if (IsSet($commit->branch) && $commit->branch != BRANCH_HEAD) {
		$HTML .= '<br>' . urlencode($commit->branch);
	}

	$HTML .= "</td>\n";
	$HTML .= '    <td class="commit-details">';

	#
	# THIS CODE IS SIMILAR TO THAT IN classes/display_commit.php & classes/port-display.php
	#
	#
	# the commmiter may not be the author
	# committer name and author name came into the database with git.
	# For other commits, such as git or cvs, those fields will not be present.
	# committer will always be present.
	#
	$CommitterIsNotAuthor = !empty($commit->author_name) && !empty($commit->committer_name) && $commit->author_name != $commit->committer_name;

	# if no author name, it's an older commit, and we have only committer
	if (empty($commit->committer_name)) {
		$HTML .= freshports_CommitterEmailLink_Old($commit->committer);
        } else {
		$HTML .= freshports_AuthorEmailLink($commit->committer_name, $commit->committer_email);
		# display the committer id, just because
		$HTML .= '&nbsp;(' . $commit->committer . ')';
	}

	# after the committer, display a search-by-commiter link
	$HTML .= '&nbsp;' . freshports_Search_Committer($commit->committer);

	if ($CommitterIsNotAuthor) {
		$HTML .= '<br>' . _('Author:') . '&nbsp;' . freshports_AuthorEmailLink($commit->author_name, $commit->author_email);
	}

	$HTML .= "</td>\n";
	$HTML .= '    <td class="commit-details">';

	$HTML .= freshports_CommitDescriptionPrint($commit->description, $commit->encoding_losses, $freshports_CommitMsgMaxNumOfLinesToShow, freshports_MoreCommitMsgToShow($commit->message_id, $freshports_CommitMsgMaxNumOfLinesToShow));

	$HTML .= "</td>\n";

	$HTML .= "</tr>\n";

	return $HTML;
}

function freshports_PortCommitsFooter($port) {
	# print the footer for the commits for a port
	return "</table>\n";
}

function freshports_Head($string, $n, $FudgeFactor = 10) {
	#
	# We don't want to display very long commit messages or very long lists of
	# ports.  So we use this function to shorten things.
	#
	# return the first $n lines of $string, but only if the entire string
	# is within $FudgeFactor.  
	#

	#
	# ensure valid parameters
	#
	if (!is_int($n) || $n <= 0 || !is_int($FudgeFactor) || $FudgeFactor < 0) {
		return $string;
	}

	$pos = -1;
	for ($i = 0; $i < $n ; $i++) {
		$pos = strpos($string, "\n", $pos+1);
		if ($pos === false) {
			break;
		}
	}

	if ($pos === false) {
		# we got to the end of the string before we found
		# $n lines.
	} else {
		#
		# we know we have at least $n lines.
		# but if we wind up saving only a few lines, let's show them all.
		#
		$ShortVersion = $pos;

		for ($i = $n; $i < ($n + $FudgeFactor); $i++) {
			$pos = strpos($string, "\n", $pos+1);
			if ($pos === false) {
				break;
			}
		}

		if ($pos == false) {
			# hmmm, the string is shorter than our fudge factor
		} else {
			# ahh, the string is longer than our fudge factor allows
			$string = substr($string, 0, $ShortVersion);
		}
	}

	return $string;
}

function freshports_PortDescriptionPrint($description, $encoding_losses, $maxnumlines=0, $URL='') {
	return freshports_DescriptionPrint($description, $encoding_losses, $maxnumlines, $URL);
}

function freshports_CommitDescriptionPrint($description, $encoding_losses, $maxnumlines=0, $URL='') {
	return freshports_DescriptionPrint($description, $encoding_losses, $maxnumlines, $URL, true);
}

function freshports_DescriptionPrint($description, $encoding_losses, $maxnumlines = 0, $URL = '', $Process_PRs = false) {

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/htmlify.php');

	$shortened = freshports_Head($description, $maxnumlines);
	$HTML  = '<pre class="description">';

	$HTML .= htmlify(_forDisplay(freshports_wrap($shortened)), $Process_PRs);

	$HTML .= '</pre>';

	if (strlen($shortened) < strlen($description)) {
		$HTML .= $URL;
	}

	return $HTML;
}

function freshports_GetNextValue($sequence, $dbh) {
	$sql = 'select nextval($1)';

#	echo "\$sql = '$sql'<br>";

	$result = pg_query_params($dbh, $sql, array($sequence));
	if ($result && pg_num_rows($result)) {
		$row       = pg_fetch_array($result,0);
		$NextValue = $row[0];
	} else {
		freshports_QueryFailed($dbh, $sql);
	}

	return $NextValue;
}

if (!defined('WRAPCOMMITSATCOLUMN')) {
	  define('WRAPCOMMITSATCOLUMN', 80);
}

function freshports_wrap($text, $length = WRAPCOMMITSATCOLUMN) {
	#
	# split the text into lines based on \n
	#
	$lines = explode("\n", $text);

	#
	# for each line, wrap them at 72 chars...
	#
	for ($i = 0; $i < count($lines); $i++) {
		$lines[$i] = wordwrap($lines[$i], $length, "\n");
	}

	#
	# put the array back into a single text string with \n
	# as the glue.
	#
	return implode("\n", $lines);
}

function freshports_AnchorLink($ID) {
	# a visible link to an anchor on this page, so people can easily link to that section - see issue #675
	return ' <a class="anchor-link" href="#' . htmlentities($ID) . '" title="' . _('Link to this section') . '" aria-label="' . _('Link to this section') . '">#</a>';
}

function freshports_PageBannerText($Text) {
	return freshports_PageBannerTextColSpan($Text, 1);
}


# the banner for the page title: an <h1>, styled to look like the other banners
function freshports_PageBannerTitle($Text) {
	return '<td class="accent"><h1>' . htmlentities($Text) . '</h1></td>' . "\n";
}


function freshports_PageBannerTextWithID($Text, $ID) {
	return freshports_PageBannerTextColSpanWithID($Text, 1, $ID);
}


function freshports_PageBannerTextColSpan($Text, $ColSpan) {
	return freshports_PageBannerTextColSpanWithID($Text, $ColSpan, null);
}


function freshports_PageBannerTextColSpanWithID($Text, $ColSpan, $ID) {
	$HTML = '<td class="accent" colspan="' . $ColSpan . '"><span>';
	if (!empty($ID)) {
	  $HTML .= '<a id="' . htmlentities($ID) . '">';
	}
	if (!empty($Text)) {
		$HTML .= htmlentities($Text);
	}
	if (!empty($ID)) {
	  $HTML .= '</a>' . freshports_AnchorLink($ID);
        }
        $HTML .= '</span></td>' . "\n";

        return $HTML;
}


function freshports_UserSendToken($UserID, $dbh) {
	#
	# send the confirmation token to the user
	#

	GLOBAL $FreshPortsSlogan;

	$sql = 'select email, token 
	          from users, user_confirmations
	         where users.id = $1
	           and users.id = user_confirmations.user_id';

#	echo "\$sql = '$sql'<br>";

	$result = pg_query_params($dbh, $sql, array($UserID));
	if ($result && pg_num_rows($result)) {
		$row   = pg_fetch_array($result,0);
		$email = $row[0];
		$token = $row[1];
	} else {
		freshports_QueryFailed($dbh, $sql);
	}

	if (IsSet($token)) {
		OpenLog("FreshPorts", LOG_PID, LOG_SYSLOG);
		SysLog(LOG_NOTICE, "User Token Sent: UID=$UserID, email=$email");
		CloseLog();

		# sent in the language the visitor is using now - re #678
		// TRANSLATORS: keep the line breaks short, this is a plain text email
		$message =  sprintf(_("Someone, perhaps you, supplied your email address as their\n" .
		                      "%s login. If that wasn't you, and this message becomes\n" .
		                      "a nuisance, please forward this message to %s\n" .
		                      "and we will take care of it for you."), WEBSITE_NAME, PROBLEM_SOLVER_EMAIL_ADDRESS) . "\n".
                            " \n".
	                    sprintf(_("Your token is: %s"), $token) . "\n".
                            "\n".
                            _("Please point your browser at") . "\n" . "https://" . $_SERVER["HTTP_HOST"] . "/confirmation.php?token=$token\n" .
	                    "\n".
                            sprintf(_("The request came from %s"), $_SERVER["REMOTE_ADDR"]) . "\n".
		            "\n".
		            "-- \n".
		           WEBSITE_NAME . " - https://" . $_SERVER["HTTP_HOST"] . "/ -- $FreshPortsSlogan";

                try {
                  $mail = new PHPMailer\PHPMailer\PHPMailer;

                  // Settings
                  $mail->IsSMTP();
                  $mail->Host       = MAIL_SERVER;                   // SMTP server
                  $mail->Port       = 25;                            // set the SMTP port for the smtp server
                  $mail->SMTPDebug  = 0;                             // enables SMTP debug information (for testing)

                  // Content
                  $mail->ContentType = 'text/plain';
                  $mail->CharSet     = 'UTF-8';  # translations need more than Latin-1
                  $mail->Subject     = sprintf(_('%s - user registration'), WEBSITE_NAME);
                  $mail->Body        = $message;

                  $mail->setFrom   (PROBLEM_SOLVER_EMAIL_ADDRESS, WEBSITE_NAME);
                  $mail->addReplyTo(PROBLEM_SOLVER_EMAIL_ADDRESS, WEBSITE_NAME);

                  $mail->addAddress($email);

                  if ($mail->send()) {
                  } else {
                    syslog(LOG_ERR, "freshports_UserSendToken send() failed with: " . $mail->ErrorInfo);
                  }
                } catch (phpmailerException $e) {
                  syslog(LOG_ERR, "freshports_UserSendToken has this error with PHPMailer: " . $e->errorMessage());
                }
	} else {
		$result = 0;
	}

	return $result;
}

function freshports_ShowFooter($PhorumBottom = 0) {
	GLOBAL $Statistics;
	GLOBAL $ShowPoweredBy;

	$HTML = '<table class="footer fullwidth borderless">
<tr><td>';

	$HTML .= '
<HR>
<table class="borderless">
';

	if (IsSet($ShowPoweredBy)) {
		$HTML .= '
<tr>

<td>

<a href="https://www.freebsd.org/" rel="noopener noreferrer"><img src="/images/pbfbsd2.gif"
alt="powered by FreeBSD" width="171" height="64">/</a>

&nbsp;

<a href="https://www.php.net/" rel="noopener noreferrer"><img src="/images/php-med-trans-light.gif"
alt="powered by php" width="95" height="50"></a>
&nbsp;

<a href="https://www.postgresql.org/" rel="noopener noreferrer"><img src="/images/pg-power.jpg"
alt="powered by PostgreSQL" width="164" height="59"></a>


</td></tr>
<tr><td>

<a href="https://www.nginx.org/" rel="noopener noreferrer"><img src="/images/nginx.gif" 
alt="powered by nginx" width="121" height="32"></a>

<HR>

</tr>
';
	}

	$URIBase = $_SERVER['REQUEST_SCHEME'] . '://' . $_SERVER['HTTP_HOST'];
	$URI = trim(urlencode($URIBase . $_SERVER['REQUEST_URI']));

	# in the middle of the footer, for visitors connected over IPv6 - see issue #702
	$IPv6 = '';
	if (defined('SHOW_IPV6_LOGO') && SHOW_IPV6_LOGO && filter_var($_SERVER["REMOTE_ADDR"], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
		$IPv6 = '<a href="https://ipv6-test.com/validate.php?url=referer" rel="noopener noreferrer"><img src="/images/ipv6.svg" width="64" height="28" alt="IPv6" title="' . htmlspecialchars(_('You are connected over IPv6')) . '"></a>';
	}

	$HTML .= '
<tr><td>
<table class="fullwidth">
<tr>
<td class="sponsors">
<small>' . SPONSORS . '</small>
</td>
<td class="ipv6-badge">' . $IPv6 . '</td>
<td class="copyright">
<small>
' . sprintf(_('Valid %1$s, %2$s, and %3$s.'),
'<a href="https://validator.w3.org/check?uri=' . $URI . '" title="' . _('We like to keep our HTML valid') . '" target="_blank" rel="nofollow noopener noreferrer">HTML</a>',
'<a href="https://jigsaw.w3.org/css-validator/validator?uri=' .  $URI . '" title="' . _('We like to have valid CSS') . '" rel="nofollow noopener noreferrer">CSS</a>',
'<a href="https://validator.w3.org/feed/check.cgi?url=' . rawurlencode("{$URIBase}/--/feeds/commits.php") . '" title="' . _('Valid RSS is good too') . '" rel="noopener noreferrer">RSS</a>') . '
</small>
' . freshports_copyright() . '
</td></tr>
</table>
</td></tr>
</table>';

	$HTML .= '
</td></tr>
</table>
';

	# the version changes whenever the file does, so browsers do not keep running
	# a cached copy that no longer matches freshports.css - see issue #636
	$version = substr(hash_file('sha1', $_SERVER['DOCUMENT_ROOT'] . '/javascript/freshports.js'), 0, 8);
	$HTML .= '<script src="/javascript/freshports.js?v=' . $version . '" defer></script>';

	if ($Statistics) $Statistics->Save();

	return $HTML;
}

function freshports_SideBar() {

	GLOBAL $User;

	# id="sidebar" is the target of the narrow-screen menu link in freshports_Logo()
	$HTML = '
  <table class="bordered" id="sidebar">
        <tr>
         <th class="accent">' . _('Login') . '</th>
        </tr>
        <tr>

         <td>';

	# a cookie which matches no login leaves $User empty, so don't trust the cookie alone
	if (!empty($User->id)) {
		$HTML .= sprintf(_('Logged in as %s'), htmlentities($User->name)) . "<br>";

		if ($User->emailbouncecount > 0) {
			$HTML .= '<img src="/images/warning.gif" alt="" height="32" width="32"><img src="/images/warning.gif" alt="" height="32" width="32"><img src="/images/warning.gif" alt="" height="32" width="32"><br>';
			$HTML .= _('your email is <a href="/bouncing.php">bouncing</a>') . '<br>';
			$HTML .= '<img src="/images/warning.gif" alt="" height="32" width="32"><img src="/images/warning.gif" alt="" height="32" width="32"><img src="/images/warning.gif" alt="" height="32" width="32"><br>';
		}
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/customize.php', _("Your Account"), _("Your account"));

		if (preg_match("/.*@FreeBSD.org/i", $User->email ?? '')) {
			$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/committer-opt-in.php', _("Committer Opt-in"), _("Committers can receive reports of Sanity Test Failures"));
		}


		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/logout.php',             _("Logout"),                  _("Logout of the website")            );
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/my-flagged-commits.php', _("My Flagged Commits"),      _("List of commits you have flagged") );
	} else {
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/login.php',              _("User Login"),              _("Login to the website")             );
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/new-user.php',           _("Create account"),          _("Create an account")                );
	}

	$HTML .= '
   </td>
   </tr>
   </table>

' . '<div class="sidebar-sponsors">';

	$HTML .='

<p><small>' . SPONSORS  . '</small></p>
</div>';

	$HTML .= '	
<table class="bordered">
	<tr>
		<th class="accent">' . _('This site') . '</th>
	</tr>
	<tr>
	<td>
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/about.php",           _("What is FreshPorts?"), _("A bit of background on FreshPorts")               ) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/authors.php",         _("About the authors"),   _("Who wrote this stuff?")                           ) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], ISSUES,                 _("Issues"),              _("Report a website problem")                        ) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/faq.php",             _("FAQ"),                 _("Frequently Asked Questions")                      ) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/how-big-is-it.php",   _("How big is it?"),      _("How many pages are in this website?")             ) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/security-policy.php", _("Security Policy"),     _("Are you a security researcher? Please read this.")) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/privacy.php",         _("Privacy"),             _("Our privacy statement")                           ) . '
	<a href="https://news.freshports.org/" title="' . _('All the latest FreshPorts news') . '" rel="noopener noreferrer">' . _('Blog') . '</a><br>
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/contact.php",         _("Contact"),             _("Contact details")                                 ) . '
	</td>
	</tr>
</table>

';
	if (file_exists(VUXML_LATEST)) {
$HTML .= '<br>
<table class="bordered">
	<tr>
		<th class="accent">' . _('Latest Vulnerabilities') . '</th>
	</tr>
	<tr><td>
	' . file_get_contents(VUXML_LATEST) . "\n" . '
	</td></tr>
	<tr><td>
		<p><sup>*</sup> - ' . _('modified, not new') . '</p><p><a href="/vuxml.php?all">' . _('All vulnerabilities') . '</a></p>
		<p>' . _('Last processed:') . '<br>' . date('Y-m-d H:i:s T', filemtime(VUXML_LATEST)) . '</p>
	</td></tr>
</table>
<br>';
	} else {
		$HTML .= "<br>\n";
	}

	$HTML .= '

<table class="bordered">
	<tr>
		<th class="accent">' . _('Ports') . '</th>
	</tr>
	<tr>
	<td>

	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/",                         _("Home"),                 _("FreshPorts Home page")                ) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/categories.php",           _("Categories"),           _("List of all Port categories")         ) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/ports-deleted.php",        _("Deleted ports"),        _("All deleted ports")                   ) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/port-impact.php",          _("Port impact"),          _("The ports which the most other ports need")) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/sanity_test_failures.php", _("Sanity Test Failures"), _("Things that didn't go quite right...")) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/--/status/",               _("Status"),               _("System status")                       ) . '
	' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/backend/newsfeeds.php",    _("Newsfeeds"),            _("Newsfeeds for just about everything") ) . '
	
	</td>
	</tr>
</table>';


if (!empty($User->id)) {


$HTML .= '<br>
<table class="bordered">
	<tr>
		<th class="accent">' . _('Watch Lists') . '</th>
	</tr>
	<tr>
	<td>';

		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/pkg_upload.php',                   _("Upload"),                    _("Upload a file containing a list of ports you want to add to your watch list"));
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/watch-categories.php',             _("Categories"),                _("Search through categories for ports to add to your watch list")             );
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/watch-list-maintenance.php',       _("Maintain"),                  _("Maintain your watch list[s]")                                               );
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/watch.php',                        _("Ports"),                     _("Your list of watched ports")                                                );
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/--/feeds/watch-list.php',         _("Personal Newsfeeds"),        _("A list of news feeds for your watched lists")                               );
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/report-subscriptions.php',         _("Report Subscriptions"),      _("Maintain your list of subscriptions")                                       );
		$HTML .= freshports_SideBarHTML($_SERVER["PHP_SELF"], '/report-package-notifications.php', _("ABI Package Subscriptions"), _("Maintain your ABI package subscriptions")                                   );

$HTML .= '		
	</td>
	</tr>
</table>';
	}


	$HTML .= '<br>

<table class="bordered">
	<tr>
		<th class="accent">' . _('Statistics') . '</th>
	</tr>
	<tr>
	<td>

' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/graphs.php",  _("Graphs"),                  _("Everyone loves statistics!")) . '
' . freshports_SideBarHTML($_SERVER["PHP_SELF"], "/graphs2.php", _("NEW Graphs (Javascript)"), _("Everyone loves statistics!"));

	if (file_exists(HTML_DIRECTORY . '/stats.html')) {
		$HTML .= file_get_contents(HTML_DIRECTORY . '/stats.html') . "\n";
	}

	$HTML .= '
	</td>
	</tr>
</table>


';

	return $HTML;

}

function freshports_LinkToDate($Date, $Text = '', $BranchName = BRANCH_HEAD) {
	$URL = '<a href="/date.php?date=' . date("Y/m/d", $Date);
	if ($BranchName != BRANCH_HEAD) {
		$URL .= '&amp;branch=' . htmlspecialchars($BranchName);
	}
	$URL .= '">';
	if ($Text != '') {
		$URL .= $Text;
	} else {
		$URL .= freshports_i18n_date($Date, "j F");
	}

	$URL .= '</a>';

	return $URL;
}

function freshports_ErrorMessage($Title, $ErrorMessage) {
	$HTML = '
<table class="fullwidth bordered vcentered">
<tr><td class="vtop">
<table class="fullwidth">
<tr>
	' . freshports_PageBannerText($Title) . '
</tr>
<tr>
<td>
  <table class="fullwidth borderless cellpadding0">
  <tr class="vtop">
   <td><img src="/images/warning.gif" alt="Warning"></td>
   <td class="fullwidth">
  <p>' .  "WARNING: $ErrorMessage" . '</p>
 </td>
 </tr>
 </table>
</td>
</tr>
</table>
</td>
</tr>
</table>
<br>';

	return $HTML;
}

function DisplayAnnouncements($Announcement) {
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/announcements.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/htmlify.php');

	$HTML = '';
	$HTML .= '<table class="announcements fullwidth borderless cellpadding4">' . "\n";

	$NumRows = $Announcement->NumRows();

	for ($i = 0; $i < $NumRows; $i++) {
		$Announcement->FetchNth($i);
		$HTML .= '<tr>' . "\n";
		$HTML .= '<td>' . $Announcement->TextGet() . '</td>';
      $HTML .= '</tr>' . "\n";
	}
	$HTML .= '</table>' . "\n";

	return $HTML;
}

#
# The active announcements, fetched once per request: the page shows them, and
# freshports_ConditionalGetUnix() puts them in the ETag.
# Returns null when there are none.
#
function freshports_AnnouncementsActive() {
	GLOBAL $db;

	static $Fetched      = false;
	static $Announcement = null;

	if (!$Fetched) {
		require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/announcements.php');

		$Fetched = true;
		$Active  = new Announcement($db);
		if ($Active->FetchAllActive() > 0) {
			$Announcement = $Active;
		}
	}

	return $Announcement;
}

#
# A short hash of the active announcements, for the ETag; '' when there are none.
# An announcement which starts, ends, is edited or is deleted gives a new hash.
#
function freshports_AnnouncementsHash() {
	$Announcement = freshports_AnnouncementsActive();
	if ($Announcement === null) {
		return '';
	}

	$Key     = '';
	$NumRows = $Announcement->NumRows();
	for ($i = 0; $i < $NumRows; $i++) {
		$Announcement->FetchNth($i);
		$Key .= $Announcement->IDGet() . ':' . $Announcement->TextGet() . "\n";
	}

	return substr(md5($Key), 0, 8);
}

function PeopleWatchingThisPortAlsoWatch($dbh, $element_id) {
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/watch_list_also_watched.php');

	$HTML = '';

	$AlsoWatched = new WatchListAlsoWatched($dbh);
	$numrows = $AlsoWatched->WatchersAlsoWatch($element_id);
	if ($numrows) {
		$HTML .= '<dt><b>' . _('People watching this port, also watch:') . '</b> ';
		for ($i = 0; $i < $numrows; $i++) {
			$AlsoWatched->FetchNth($i);
			$HTML .= $AlsoWatched->URL;
			if (($i + 1) < $numrows) {
				$HTML .= ', ';
			}
		}
		$HTML .= '</dt>';
	}

	return $HTML;

}


function freshports_RedirectPermanent($URL) {
	#
	# My thanks to nne van Kesteren who posted this solution
	# at https://annevankesteren.nl/archives/2005/01/permanent-redirect
	#

	header("HTTP/1.1 301 Moved Permanently");
	header("Location: $URL");
}


define('LAST_MODIFIED_FORMAT', 'D, d M Y H:i:s T'); // eg Sun, 10 Jul 2005 22:49:33 GMT


#
# Conditional GET - re #714
#
# Sends Last-Modified, ETag and Cache-Control for content last changed at
# $UnixTime, and answers 304 Not Modified, then exits, when the client's copy
# is current.  An empty $UnixTime means the current time.
#
# Use this only where $UnixTime covers the page's content, e.g. the time of a
# cache entry which is emptied when the data changes.  Every page also has the
# sidebar and the shared header and footer, so the ETag adds:
#   - freshports_VersionLastModified(), which changes on a deploy
#   - the language and the user, so a login, logout or language change gets a new page
#   - the text size chosen with the fontsize cookie, which sets the CSS in the <head>
#   - $Extra, for anything else decided on each request rather than read from the
#     cache, e.g. whether the port is on the user's watch list - re #716
#   - the announcements shown at the top of the page, when $Announcements is true:
#     their hash goes in the ETag, and the time an announcement last started or
#     ended moves Last-Modified forward.  Pages which show no announcements, such
#     as the news feeds, pass false.
#
# If-None-Match is checked first; If-Modified-Since only when it is absent (RFC 9110).
# A date cannot carry $Extra, so If-Modified-Since alone never gets a 304 when $Extra is set.
# Nor can it carry an edit to an announcement, or its deletion; only the ETag sees those.
#
function freshports_ConditionalGetUnix($UnixTime, $Extra = '', $Announcements = true) {
	GLOBAL $User;
	GLOBAL $ShowAnnouncements;
	GLOBAL $db;

	if (headers_sent()) {
		return;
	}

	# The text size is written into every page, so a visitor who changes it must
	# get a new page, not a 304 for the copy in the old size.  The default size
	# adds nothing, so tags for visitors who never chose one stay as they were.
	# Going through $Extra also stops If-Modified-Since alone from giving a 304.
	$FontSize = freshports_fontsize_choose();
	if ($FontSize != FONTSIZE_DEFAULT) {
		$Extra .= ($Extra === '' ? '' : '|') . 'fontsize:' . $FontSize;
	}

	$UnixTime     = empty($UnixTime) ? time() : intval($UnixTime);
	$AnnouncementsHash = '';
	if ($Announcements && IsSet($ShowAnnouncements)) {
		require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/announcements.php');

		$LastChange        = new Announcement($db);
		$UnixTime          = max($UnixTime, $LastChange->LastChange());
		$AnnouncementsHash = freshports_AnnouncementsHash();
	}
	$LastModified = gmdate(LAST_MODIFIED_FORMAT, $UnixTime);
	$Locale       = defined('FRESHPORTS_LOCALE') ? FRESHPORTS_LOCALE : '';
	$VisitorKey   = $Locale . '|' . intval($User->id ?? 0);
	if ($Extra !== '') {
		$VisitorKey .= '|' . $Extra;
	}
	if ($AnnouncementsHash !== '') {
		$VisitorKey .= '|announcements:' . $AnnouncementsHash;
	}
	$Visitor      = substr(md5($VisitorKey), 0, 8);
	$ETag         = '"' . freshports_VersionLastModified() . '-' . $UnixTime . '-' . $Visitor . '"';

	header('Last-Modified: ' . $LastModified);
	header('ETag: '          . $ETag);
	# the sidebar shows who is logged in: no shared caches, and check with us before reuse
	header('Cache-Control: private, no-cache');

	if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'))) {
		return;
	}

	$NotModified = false;
	if (IsSet($_SERVER['HTTP_IF_NONE_MATCH'])) {
		# a list of tags, or *; nginx sends our tag as W/"..." when it gzips the page
		foreach (explode(',', $_SERVER['HTTP_IF_NONE_MATCH']) as $Tag) {
			$Tag = trim($Tag);
			if (substr($Tag, 0, 2) == 'W/') {
				$Tag = substr($Tag, 2);
			}
			if ($Tag == '*' || $Tag === $ETag) {
				$NotModified = true;
				break;
			}
		}
	} elseif (IsSet($_SERVER['HTTP_IF_MODIFIED_SINCE']) && $Extra === '') {
		$Since       = strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']);
		$NotModified = $Since !== false && $Since >= $UnixTime;
	}

	if ($NotModified) {
		http_response_code(304);
		exit;
	}
}

#
# obtained from https://ca3.php.net/manual/en/function.is-int.php 
# on 2 August 2005. Posted by phpContrib (A T) esurfers d o t c o m
# on 06-Nov-2003 03:42

function freshports_IsInt($x) {
   return ( is_numeric ($x ) ?  intval(0+$x ) ==  $x  :  false ); 
}

function freshports_GetPortID($dbh, $category, $port, $branch) {
	$Debug = 0;
	$sql = 'select id AS port_id from ports where element_id = pathname_id($1)';
	$pathname = '/ports';

	if ($branch != BRANCH_HEAD) {
	  $pathname .= '/branches';
	}

	$pathname .= "/$branch/$category/$port";

	if ($Debug) echo $sql . '<br>';
	$result = pg_query_params($dbh, $sql, array($pathname));
	if (!$result) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($this->dbh) . ' - ' . $sql);
		die('something terrible has happened!');
	}

	if (pg_num_rows($result)) {
	  $myrow = pg_fetch_array($result, 0);
	  $port_id = $myrow['port_id'];
	} else {
	  $port_id = null;
	}

	return $port_id;
}

function freshports_GetElementID($dbh, $category, $port) {
	$sql = 'select Element_ID($1, $2)';

	$result = pg_query_params($dbh, $sql, array($category, $port));
	if (!$result) {
		echo freshports_QueryFailed($dbh);
		exit;
	}

	$myrow = pg_fetch_array($result, 0);

	return $myrow['element_id'];
}

function freshports_OnWatchList($dbh, $UserID, $ElementID) {
	$sql = 'select OnWatchList($1, $2)';

	$result = pg_query_params($dbh, $sql, array($UserID, $ElementID));
	if (!$result) {
		echo freshports_QueryFailed($dbh);
		exit;
	}

	$myrow = pg_fetch_array($result, 0);

	return $myrow['onwatchlist'];
}

function freshports_MessageIdToRepoName($message_id)
{
  $repo = array(
            '/\@svn.freebsd.org$/i'     => FREEBSD_REPO_SVN,
            '/\@repoman.freebsd.org$/i' => FREEBSD_REPO_CVS,
            '/\@repo.freebsd.org$/i'    => FREEBSD_REPO_SVN);

  # given a message id, figure out what repo it came from
  $RepoName = '';
  foreach($repo as $message_id_format => $reponame)
  {
    if (preg_match($message_id_format, $message_id))
    {
      $RepoName = $reponame;
    }
  }
  
  if (Empty($RepoName)) {
    $RepoName = FREEBSD_REPO_SVN;
  }

  return $RepoName;
}

function freshports_pathname_to_repo_name($WhichRepo, $pathname)
{
  # strip the repo name from the pathname
  # e.g. ports/sysutils to sysutils
  $RepoNames = array(
    FREEBSD_REPO_SVN => 'ports'
  );
  
  $AdjustPathname = array(
    FREEBSD_REPO_SVN => array('match' => '|^/?ports/|', 'replace' => '')
  );
  

  $repo_file_name = '';
  switch($WhichRepo)
  {
    case FREEBSD_REPO_SVN:
      # given ports/www/p5-App-Nopaste/Makefile, we want something like: https://svn.freebsd.org/ports/head/www/p5-App-Nopaste/Makefile
      $RepoName = $RepoNames[$WhichRepo];
      $match    = $AdjustPathname[$WhichRepo]['match'];
      $replace  = $AdjustPathname[$WhichRepo]['replace'];
      $repo_file_name = $RepoName . '/head/' . preg_replace($match, $replace, $pathname);
      break;

    default:
      $repo_file_name = $pathname;
      break;
  }

  return $repo_file_name;
}

function _forDisplay($string, $flags = NULL, $encoding = FRESHPORTS_ENCODING) {
  # can't put this in the header.  See https://php.net/manual/en/functions.arguments.php
  if ($flags === NULL) {
    $flags = ENT_IGNORE | ENT_QUOTES | ENT_HTML5;
  }
  # does special magic for outputing stuff to a webpage.
  # e.g. htmlspecialchars($port->long_description, ENT_COMPAT | ENT_HTML401, 'ISO-8859-15')
	    
  $encoded = htmlspecialchars($string ?? '', $flags, $encoding);

  # if htmlspecialchars() fails, you get an empty string.
  # Report that, but only if the original was not empty.
  if (empty($encoded) && !empty($string)) {
     syslog(LOG_ERR, "htmlspecialchars in _forDisplay() with \$encoding='$encoding' failed for '$string'");
     $encoded = $string;
  }

  return $encoded;
}

define('EVERYTHING', 'FreshPorts has everything you want to know about <a href="https://www.freebsd.org/" rel="noopener noreferrer">FreeBSD</a> software, ports, packages,
applications, whatever term you want to use.');

openlog('FreshPorts', LOG_PID, LOG_LOCAL3);
#syslog(LOG_NOTICE, $_SERVER['SCRIPT_URL']);

function NormalizeBranch($Branch = BRANCH_HEAD) {
  # this function converts 'quarterly' to something like 2019Q2
  # from https://secure.php.net/manual/en/function.date.php
  # n Numeric representation of a month, without leading zeros 1 through 12

  if ($Branch == BRANCH_QUARTERLY) {
    $Branch = date('Y') . 'Q' . (floor((date('n') - 1) / 3) + 1);
  }

  if ($Branch != BRANCH_HEAD && !preg_match("/^\d{4}Q[1-4]$/", $Branch)) {
     # if not head or YYYYQN, then default to branch
     $Branch = BRANCH_HEAD;
  }
  return $Branch;
}

function BranchSuffix($Branch = BRANCH_HEAD) {
  if ($Branch == BRANCH_HEAD) {
    $BranchSuffix = '';
  } else {
    $BranchSuffix = '?branch=' . htmlspecialchars($Branch);
  }

  return $BranchSuffix;
}

function freshports_QueryFailed($dbh, $sql = '') {
	# A query failed. The error and the SQL go to syslog, with the caller's
	# file and line; the visitor sees only a short message. Pages used to
	# print both, which showed table and column names to anyone, and a
	# URL such as /sysutils/?page=99999999999999999999 could trigger it.
	$caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0] ?? array();
	$where  = basename($caller['file'] ?? '?') . ':' . ($caller['line'] ?? '?');
	syslog(LOG_ERR, "query failed at $where: " . trim(pg_last_error($dbh)) . ' : ' . preg_replace('/\s+/', ' ', $sql));

	return '<p>' . _('Sorry, a database query failed. The error has been logged.') . '</p>';
}

function getLoginDetails($dbh, $UserID, $Password) {

  # password_hash is '!' for an invalidated hash: the user must reset their password.
  # The CASE keeps crypt() away from anything which is not a crypt hash.
  $sql = 'select *, password_hash not like \'$2_$' . PW_HASH_COST . '$%\' as insecure_hash ' .
    'from users where lower(name) = lower($1) ' .
    'and case when password_hash like \'$%\' then password_hash = crypt($2, password_hash) else false end';
  if (IsSet($Debug) && $Debug || 0) {
    echo '<pre>' . htmlentities($sql) . '<pre>';
  }

  $result = pg_query_params($dbh, $sql, array($UserID, $Password))  or die(freshports_QueryFailed($dbh));

  return $result;
}

function checkAcceptedMaxLoad($PageName) {
  switch($PageName) {
    case '/search.php':
      $MaxLoad = defined('MAX_LOAD_SEARCH') ? MAX_LOAD_SEARCH : 0.5 ;
      break;

    case '/commit.php':
      $MaxLoad = defined('MAX_LOAD_COMMIT') ? MAX_LOAD_COMMIT : 0.4;
      break;

    default:
      $MaxLoad = 0;
      break;
  }

  return $MaxLoad;
}

function checkLoadBeforeProceeding() {
  GLOBAL $User;
  
  if ($User->id) {
    return;
  }

  $MaxLoad = checkAcceptedMaxLoad($_SERVER['PHP_SELF']);

  if ($MaxLoad) {
    $load = sys_getloadavg();
    if ($load[0] > $MaxLoad) {
      # one message, twice invoked.
      $msg = 'Server too busy. Please try again later.  You should never see this message if you are logged in.';
      header('HTTP/1.1 503 ' . $msg);
      die($msg);
    }
  }
}

function FirstDateOfCurrentQuarter() {
	$month = date("n");
	$yearQuarter = intval(($month - 1) / 3) * 3 + 1;

	return date("Y-m-d", strtotime(date("Y") . '-' . $yearQuarter . '-01'));
}

function freshports_UserSetCookie($Cookie, $Expires = null) {
	# set the cookie to the supplied expiry date
	# initially set during login
	# then reset/extended each time the cookie is used.

	if (Is_Null($Expires)) {
		$Expires = time() + USER_COOKIE_EXPIRES;
	}

	SetCookie(USER_COOKIE_NAME, $Cookie, array(
		'expires'  => $Expires,
		'path'     => '/',
		'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
		'httponly' => TRUE,
		// it's probably common for users to navigate from other sites like portscout
		// we want them to still be logged in if that's the case
		'samesite' => 'Lax',
	));

}

#
# Log the user in: store a new login cookie for them and send it.
# www/login.php calls this once the password is right, and www/login-totp.php
# once the TOTP code is right too (#749).
#
function freshports_UserLoginComplete($db, int $UserID) : void {
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/user.php');

	$user   = new User($db);
	$Cookie = $user->createUserToken();

	$expires    = time() + USER_COOKIE_EXPIRES;
	$dt         = new DateTime("@$expires"); // convert UNIX timestamp to PHP DateTime
	$expires_dt = $dt->format('Y-m-d H:i:s');  // output = 2012-08-15 00:00:00
	$sql = 'SELECT * FROM user_set_cookie($1, $2, $3)';
	# if we were doing this in a user object, we could retry when there was a cookie collision and we get a unique index error
	pg_query_params($db, $sql, array($UserID, $Cookie, $expires_dt)) or die(freshports_QueryFailed($db));

	freshports_UserSetCookie($Cookie, $expires);
}

#
# Log the user out everywhere but here.  Each login has its own row in
# user_cookie (user_set_cookie()), and logging out deletes only that row, so
# a login on another laptop, or a cookie someone copied, stays valid until
# it is deleted.  Delete every row of the user's except $KeepCookie, the
# cookie this browser sent.  Also end every login which has passed the
# password check and still waits for its code (user_login_pending).
#
# Called when the password is changed (www/customize.php) and when the first
# second factor is added (www/totp-setup.php, www/passkey-setup.php): a
# session made before then never passed a second factor.  A password reset
# deletes every row, this one included: reset_password_token() does that in
# the database.
#
# Returns the number of rows deleted.  Rows of cookies a browser has
# already thrown away count too, so this is not a count of devices.
#
function freshports_UserLogoutOthers($db, int $UserID, string $KeepCookie) : int {
	if ($KeepCookie === '') {
		# no cookie, so no "here": delete nothing rather than everything
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': no login cookie, so other sessions were not logged out, for user id ' . $UserID);
		return 0;
	}

	$result = pg_query_params($db, 'DELETE FROM user_cookie WHERE user_id = $1 AND cookie <> $2', array($UserID, $KeepCookie));
	if (!$result) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
		return 0;
	}

	$Deleted = pg_affected_rows($result);

	# a login started with the old password must not be finished now
	if (!pg_query_params($db, 'DELETE FROM user_login_pending WHERE user_id = $1', array($UserID))) {
		syslog(LOG_ERR, __FILE__ . '::' . __LINE__ . ': ' . pg_last_error($db));
	}

	syslog(LOG_NOTICE, 'logged out other sessions: ' . $Deleted . ' deleted, for user id ' . $UserID . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));

	return $Deleted;
}

//
// From https://github.com/FreshPorts/freshports/issues/568
// Written by https://github.com/rnelson
//
function pkg_prefix_sort($arr) {
    $splits = array();
    $result = array();

    foreach ($arr as $item) {
        $halves = explode('-', $item, 2);
        if (count($halves) < 2) {
          # if there is nothing to split, return the data unsorted.
          return $arr;
        }

        $runtimeBits = preg_split('/(?<=\D)(?=\d)|(?<=\d)(?=\D)/', $halves[0], PREG_SPLIT_DELIM_CAPTURE);
        if (count($runtimeBits) < 2) {
          # this is something odd, like rubygem-passenger
          # just get out of here.
          return $arr;
        }
        
        $splits[] = array('prefix' => $runtimeBits[0], 'runtime' => $runtimeBits[1], 'separator' => '-', 'lib' => $halves[1]);
    }
    
    asort($splits);
    
    foreach ($splits as $idx => $split) {
    	$result[] = $splits[$idx]['prefix'] . $splits[$idx]['runtime'] . $splits[$idx]['separator'] . $splits[$idx]['lib'];
    }

    return $result;
}
