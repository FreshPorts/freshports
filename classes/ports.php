<?php
	#
	# $Id: ports.php,v 1.5 2012-12-21 18:20:53 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#


// base class for Port
class Port {

	// set on new
	var $dbh;

	// from the ports table
	var $id;
	var $element_id;
	var $category_id;
	var $short_description;
	var $long_description;
	var $version;
	var $revision;
	var $epoch;
	var $maintainer;
	var $homepage;
	var $master_sites;
	var $extract_suffix;
	var $package_exists;
	var $depends_build;
	var $depends_run;
	var $depends_lib;
	var $last_commit_id;
	var $found_in_index;
	var $forbidden;
	var $broken;
	var $deprecated;
	var $ignore;
	var $date_added;
	var $categories;
	var $master_port;
	var $no_package;
	var $package_name;
	var $package_names;
	var $restricted;
	var $no_cdrom;
	var $expiration_date;
	var $is_interactive;
	var $only_for_archs;
	var $not_for_archs;
	var $status;
	var $showconfig;
	var $options_name;
	var $license;
	var $fetch_depends;
	var $extract_depends;
	var $patch_depends;
	var $test_depends;
	var $build_run_depends;
	var $pkgversion;
	var $uses;
	var $pkgmessage;
	var $distinfo;
	var $license_restricted;
	var $manual_package_build;
	var $license_perms;
	var $conflicts;
	var $conflicts_build;
	var $conflicts_install;
	var $conflicts_matches;
	var $generate_plist;

	// derived or from other tables
	var $category;
	var $port;
	var $needs_refresh;
	var $updated;		// timestamp of last update

	var $onwatchlist;	// count of how many watch lists is this port on for this user. 
				// not actually fetched directly by this class.
				// normally used only if you've specified it in your own SQL.

	var $vulnerable_current;
	var $vulnerable_past;

	var $pkg_plist_library_matches;	// items from generate_plist.installed_file which match: 'lib/[^/]*?\.so''
	                                // used for listing LIB_DEPENDS. This information was previously in ports.pkg_plist

	// not always present/set
	var $update_description;

	// so far used by ports-deleted.php and include/list-of-ports.php
	var $message_id;
	var $commit_hash_short;
	var $commit_hash;
	var $encoding_losses;

	// taken from commit_log based upon ports.last_commit_id
	var $last_commit_date;
	var $svn_revision;

	// for any vulnerabilities
	var $VuXML_List;

	// needed for fetch by category
	var $LocalResult;

	var $committer; 

	// needed for watch.php
	var $committer_name;
	var $committer_email;
	var $author_name;
	var $author_email;

	var $category_looking_at;
	var $repository;
	var $repo_hostname;
	var $git_hostname; # not yet populated
	var $path_to_repo;
	var $element_pathname;

	// version on current quarterly branch. see https://github.com/FreshPorts/freshports/issues/115
	var $quarterly_revision;

	// a newer version found upstream by portscout. set by LoadUpstream(). see https://github.com/FreshPorts/freshports/issues/626
	var $upstream_version;
	var $upstream_maintainer;
	var $upstream_discovered;

    var $use_rc_subr;

	var $Debug = 0;
	
	function __construct($dbh) {
		$this->dbh = $dbh;
		unset($this->VuXML_List);
	}

	function _PopulateValues($myrow) {
		$this->id                   = $myrow["id"];
		$this->element_id           = $myrow["element_id"];
		$this->category_id          = $myrow["category_id"];
		$this->short_description    = $myrow["short_description"];
		$this->long_description     = isset($myrow["long_description"]) ? $myrow["long_description"] : null;
		$this->version              = $myrow["version"];
		$this->revision             = $myrow["revision"];
		$this->epoch                = $myrow["epoch"] ?? null;
		$this->maintainer           = $myrow["maintainer"];
		$this->homepage             = $myrow["homepage"];
		$this->master_sites         = isset($myrow["master_sites"]) ? $myrow["master_sites"] : null;
		$this->extract_suffix       = $myrow["extract_suffix"];
		$this->package_exists       = $myrow["package_exists"];
		
		$this->depends_build        = $myrow["depends_build"]        ?? null;
		$this->depends_run          = $myrow["depends_run"]          ?? null;
		$this->depends_lib          = $myrow["depends_lib"]          ?? null;
		$this->last_commit_id       = $myrow["last_commit_id"]       ?? null;
		$this->found_in_index       = $myrow["found_in_index"]       ?? null;
		$this->forbidden            = $myrow["forbidden"];
		$this->broken               = $myrow["broken"]               ?? null;
		$this->deprecated           = $myrow["deprecated"]           ?? null;
		$this->ignore               = $myrow["ignore"]               ?? null;
		$this->date_added           = $myrow["date_added"]           ?? null;
		$this->categories           = $myrow["categories"]           ?? null;
		$this->master_port          = $myrow["master_port"]          ?? null;
		$this->no_package           = $myrow["no_package"]           ?? null;
		$this->package_name         = $myrow["package_name"];
		$this->package_names        = $myrow["package_names"]        ?? null;
		$this->restricted           = $myrow["restricted"]           ?? null;
		$this->no_cdrom             = $myrow["no_cdrom"]             ?? null;
		$this->expiration_date      = $myrow["expiration_date"]      ?? null;
		$this->is_interactive       = $myrow["is_interactive"]       ?? null;
		$this->only_for_archs       = $myrow["only_for_archs"]       ?? null;
		$this->not_for_archs        = $myrow["not_for_archs"]        ?? null;
		$this->status               = $myrow["status"];
		$this->showconfig           = $myrow["showconfig"]           ?? null;
		$this->options_name         = $myrow["options_name"]         ?? null;
		$this->license              = $myrow["license"]              ?? null;
		$this->fetch_depends        = $myrow["fetch_depends"]        ?? null;
		$this->extract_depends      = $myrow["extract_depends"]      ?? null;
		$this->patch_depends        = $myrow["patch_depends"]        ?? null;
		$this->test_depends         = $myrow["test_depends"]         ?? null;
		$this->build_run_depends    = $myrow["build_run_depends"]    ?? null;
		$this->pkgversion           = $myrow["pkgversion"]           ?? null;
		$this->uses                 = $myrow["uses"]                 ?? null;
		$this->pkgmessage           = $myrow["pkgmessage"]           ?? null;
		$this->distinfo             = $myrow["distinfo"]             ?? null;
		$this->license_restricted   = $myrow["license_restricted"]   ?? null;
		$this->manual_package_build = $myrow["manual_package_build"] ?? null;
		$this->license_perms        = $myrow["license_perms"]        ?? null;
		$this->conflicts            = $myrow["conflicts"]            ?? null;
		$this->conflicts_build      = $myrow["conflicts_build"]      ?? null;
		$this->conflicts_install    = $myrow["conflicts_install"]    ?? null;
		$this->generate_plist       = $myrow["generate_plist"]       ?? null;

		$this->port                 = $myrow["port"];
		$this->category             = $myrow["category"];
		$this->needs_refresh        = $myrow["needs_refresh"]        ?? null;
		$this->updated              = $myrow["updated"]              ?? null;

		$this->onwatchlist          = $myrow["onwatchlist"]          ?? null;
		$this->svn_revision         = $myrow["svn_revision"]         ?? null;

		$this->update_description   = $myrow["update_description"]   ?? null;
		$this->message_id           = $myrow["message_id"]           ?? null;
		$this->commit_hash_short    = $myrow["commit_hash_short"]    ?? null;
		$this->commit_hash          = $myrow["commit_hash"]          ?? null;
		$this->encoding_losses      = $myrow["encoding_losses"]      ?? null;
		$this->committer            = $myrow["committer"]            ?? null;
		$this->committer_name       = $myrow["committer_name"]       ?? null;
		$this->committer_email      = $myrow["committer_email"]      ?? null;
		$this->author_name          = $myrow["author_name"]          ?? null;
		$this->author_email         = $myrow["author_email"]         ?? null;

		$this->vulnerable_current   = $myrow["vulnerable_current"]   ?? null;
		$this->vulnerable_past      = $myrow["vulnerable_past"]      ?? null;

		if (IsSet($myrow["pkg_plist_library_matches"])) {
			$this->pkg_plist_library_matches = $myrow["pkg_plist_library_matches"];
		}

		// We might be looking at category lang.  japanese/gawk is listed in both japanese and lang.
		// So when looking at lang, we don't want to say, Also listed in lang...  
		//
		$this->category_looking_at  = isset($myrow["category_looking_at"]) ? $myrow["category_looking_at"] : null;

		$this->repository           = $myrow['repository']         ?? null;
		$this->repo_hostname        = $myrow['repo_hostname']      ?? null;
#		$this->git_hostname         = '';
		$this->path_to_repo         = $myrow['path_to_repo']       ?? null;
		$this->element_pathname     = $myrow['element_pathname']   ?? null;
        $this->quarterly_revision   = $myrow['quarterly_revision'] ?? null;
        $this->use_rc_subr          = $myrow['use_rc_subr']        ?? null;

        $this->last_commit_date     = isset($myrow['last_commit_date']) ? $myrow['last_commit_date'] : null;
	}

	function GetBranchPath($Branch) {
		if ($Branch === BRANCH_HEAD) {
			$path = FRESHPORTS_PORTS_TREE_HEAD_PREFIX;
		} else {
			$path = FRESHPORTS_PORTS_TREE_BRANCH_PREFIX . '/' . $Branch;
		}

		return $path;
	}
	function setDebug($Debug) {
		$this->Debug = $Debug;
	}

	function getDebug() {
		return $this->Debug;
	}

	function FetchByElementID($element_id, $UserID = 0) {
	
		# fetch a single port based on element_id.
		# e.g. net/samba
		#
		# It will not bring back any commit information.

		$this->element_id = $element_id;

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . "\nselect ports.id,
       ports.element_id,
       ports.category_id       as category_id, 
       ports.short_description as short_description, 
       ports.long_description, 
       ports.version           as version,
       ports.revision          as revision,
       ports.portepoch         as epoch,
       ports.maintainer, 
       ports.homepage, 
       ports.master_sites, 
       ports.extract_suffix, 
       ports.package_exists, 
       ports.depends_build, 
       ports.depends_run, 
       ports.depends_lib, 
       ports.last_commit_id, 
       ports.found_in_index, 
       ports.forbidden, 
       ports.broken, 
       ports.deprecated, 
       ports.ignore, 
       ports.master_port,
       ports.no_package,
       ports.package_name,
       ports.restricted,
       ports.no_cdrom,
       ports.expiration_date,
       ports.is_interactive,
       ports.only_for_archs,
       ports.not_for_archs,
       ports.status,
       ports.showconfig,
       ports.options_name,
       ports.license,
       ports.fetch_depends,
       ports.extract_depends,
       ports.patch_depends,
       ports.test_depends,
       ports.build_run_depends,
       ports.pkgversion,
       ports.uses,
       ports.pkgmessage,
       ports.distinfo,
       ports.license_restricted,
       ports.manual_package_build,
       ports.license_perms,
       ports.conflicts,
       ports.conflicts_build,
       ports.conflicts_install,
       to_char(ports.date_added - SystemTimeAdjust(), 'DD Mon YYYY HH24:MI:SS') as date_added, 
       ports.categories as categories,
       element.name     as port, 
       categories.name  as category,
       ports_vulnerable.current as vulnerable_current,
       ports_vulnerable.past    as vulnerable_past,
       pkg_plist(ports.id) AS pkg_plist_library_matches,
       commit_log.commit_date - SystemTimeAdjust() AS last_commit_date,
       commit_log.svn_revision,
       commit_log.commit_hash_short,
       commit_log.commit_hash,
       commit_log.message_id,
       R.name          AS repo_name,
       R.repository,
       R.repo_hostname,
       R.path_to_repo,
       element_pathname(ports.element_id) as element_pathname,
       PortVersionOnQuarterlyBranch(ports.id, categories.name || '/' || element.name) AS quarterly_revision, 
       use_rc_subr ";

		if ($UserID) {
			$sql .= ',
	        TEMP.onwatchlist';
		}
		else
		{
			$sql .= ',
			0 as onwatchlist';
		}

		$sql .= '
       from categories, element, ports_vulnerable right outer join ports 
                       on (ports_vulnerable.port_id = ports.id)
               left outer join commit_log on ports.last_commit_id = commit_log.id 
               LEFT OUTER JOIN repo R ON commit_log.repo_id = R.id ';

		if ($UserID) {
			$sql .= '
	      LEFT OUTER JOIN
	 (SELECT element_id as wle_element_id, COUNT(watch_list_id) as onwatchlist
	    FROM watch_list JOIN watch_list_element 
	        ON watch_list.id      = watch_list_element.watch_list_id
	       AND watch_list.user_id = $2
           AND watch_list.in_service
	  GROUP BY element_id) AS TEMP
	       ON TEMP.wle_element_id = ports.element_id';
	       		$params = array($this->element_id, $UserID);
		} else {
			$params = array($this->element_id);
		}
	

		$sql .= ' WHERE element.id        = $1
			        and ports.category_id = categories.id 
			        and ports.element_id  = element.id ';


		if ($this->Debug) {
			echo "<pre>$sql</pre><br>";
		}

		$result = pg_query_params($this->dbh, "set client_encoding = 'ISO-8859-15'", array()) or die(freshports_QueryFailed($this->dbh));
		$result = pg_query_params($this->dbh, $sql, $params);
		if ($result) {
			$numrows = pg_num_rows($result);
			if ($numrows == 1) {
				if ($this->Debug) {
					echo __FUNCTION__ . " succeeded<br>";
				}
				$myrow = pg_fetch_array ($result);
				$this->_PopulateValues($myrow);
			} else {
				die(__CLASS__ . ':' . __FUNCTION__ . " got $numrows rows at line " . __LINE__);
			}
		} else {
			echo freshports_QueryFailed($this->dbh, $sql);
		}
	}

	function FetchByID($id, $UserID = 0) {
		# fetch a single port based on id
		# used by missing-port.php

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . "select ports.id, 
		               ports.element_id,
		               element_pathname(ports.element_id)        as element_pathname,
		               ports.category_id       as category_id,
		               ports.short_description as short_description, 
		               ports.long_description, 
		               ports.version           as version,
		               ports.revision          as revision, 
		               ports.portepoch         as epoch, 
		               ports.maintainer,
		               ports.homepage, 
		               ports.master_sites, 
		               ports.extract_suffix, 
		               ports.package_exists,
		               ports.depends_build, 
		               ports.depends_run, 
		               ports.depends_lib, 
		               ports.last_commit_id, 
		               ports.found_in_index,
		               ports.forbidden, 
		               ports.broken, 
		               ports.deprecated, 
		               ports.ignore, 
		               to_char(ports.date_added - SystemTimeAdjust(), 'DD Mon YYYY HH24:MI:SS') as date_added,
		               ports.master_port,
		               ports.no_package,
		               ports.package_name,
		               ports.restricted,
		               ports.no_cdrom,
		               ports.expiration_date,
		               ports.is_interactive,
		               ports.only_for_archs,
		               ports.not_for_archs,
		               ports.status,
		               ports.showconfig,
		               ports.options_name,
		               ports.license,
		               ports.fetch_depends,
		               ports.extract_depends,
		               ports.patch_depends,
		               ports.test_depends,
		               ports.build_run_depends,
		               ports.pkgversion,
		               ports.uses,
		               ports.pkgmessage,
		               ports.distinfo,
		               ports.license_restricted,
		               ports.manual_package_build,
		               ports.license_perms,
		               ports.conflicts,
		               ports.conflicts_build,
		               ports.conflicts_install,
		               ports.categories as categories,
		               element.name     as port, 
		               categories.name  as category,
		               ports_vulnerable.current as vulnerable_current,
		               ports_vulnerable.past    as vulnerable_past,
		               pkg_plist(ports.id) AS pkg_plist_library_matches,
		               commit_log.commit_date - SystemTimeAdjust() AS last_commit_date,
		               commit_log.svn_revision,
		               commit_log.commit_hash_short,
		               commit_log.commit_hash,
		               commit_log.message_id,
		               R.repository,
		               R.repo_hostname,
		               R.path_to_repo,
		               element_pathname(ports.element_id) as element_pathname,
		               PortVersionOnQuarterlyBranch(ports.id, categories.name || '/' || element.name) AS quarterly_revision, 
                       use_rc_subr ";

		if ($UserID) {
			$sql .= ', 
CASE WHEN TEMP.onwatchlist IS NULL
THEN 0 ELSE 1
END as onwatchlist';
		}
		else
		{
		   $sql .= ',
		   0 as onwatchlist';
		}


		$sql .=' from categories, element, ports_vulnerable right outer join ports
                       on (ports_vulnerable.port_id = ports.id)
               left outer join commit_log on ports.last_commit_id = commit_log.id 
               LEFT OUTER JOIN repo R ON commit_log.repo_id = R.id ';

		#
		# if the watch list id is provided (i.e. they are logged in and have a watch list id...)
		#
		if ($UserID) {
			$sql .='
LEFT OUTER JOIN (
SELECT element_id as wle_element_id, COUNT(watch_list_id) as onwatchlist
    FROM watch_list JOIN watch_list_element
        ON watch_list.id      = watch_list_element.watch_list_id
       AND watch_list.user_id = $2
       AND watch_list.in_service
  GROUP BY element_id
) AS TEMP
ON TEMP.wle_element_id = ports.element_id';
			$params = array($id, $UserID);
		} else {
			$params = array($id);
		}

		$sql .= "\nWHERE ports.id        = $1
		          and ports.category_id = categories.id 
		          and ports.element_id  = element.id ";

		if ($this->Debug) {
			echo "<pre>$sql</pre>";
		}

		$result = pg_query_params($this->dbh, "set client_encoding = 'ISO-8859-15'", array()) or die(freshports_QueryFailed($this->dbh));
		$result = pg_query_params($this->dbh, $sql, $params);
		if ($result) {
			$numrows = pg_num_rows($result);
			if ($numrows == 1) {
				if ($this->Debug) {
					echo __FUNCTION__ . " succeeded<br>";
				}
				$myrow = pg_fetch_array ($result);
				$this->_PopulateValues($myrow);
				$result = $this->id;
			}
		} else {
			echo freshports_QueryFailed($this->dbh, $sql);
		}

		return $result;
	}

	function ExistsOnBranch($Category, $Port, $Branch) {
		# true if Category/Port is on Branch.
		# used by rewrite/url-parser.php::Try_Displaying_Port(): a port page served from the
		# cache needs nothing more.  FetchByCategoryPortBranch() calls pkg_plist(),
		# PortVersionOnQuarterlyBranch() and element_pathname(), whose results are only used
		# to build the cached parts, so freshports_PortDisplayNew() calls it on a cache miss.
		# The joins are the same as there, so both find the same ports.

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . '
		SELECT ports.id
		  FROM ports
		  JOIN element          ON element.id                   = ports.element_id
		                       AND element.name                 = $1
		  JOIN categories       ON categories.id                = ports.category_id
		                       AND categories.name              = $2
		  JOIN element_pathname ON element_pathname.element_id  = ports.element_id
		                       AND element_pathname.pathname    = $3';

		$params = array($Port, $Category, $this->GetBranchPath($Branch) . '/' . $Category . '/' . $Port);

		if ($this->Debug) {
			echo "<pre>$sql</pre>";
		}

		$result = pg_query_params($this->dbh, $sql, $params);
		if (!$result) {
			syslog(LOG_ERR, __FILE__ . '::' . __FUNCTION__ . ' failed: ' . pg_last_error($this->dbh));
			return false;
		}

		return pg_num_rows($result) == 1;
	}

	function LoadUpstream() {
		# true if portscout has found a newer version of this port upstream, and
		# sets the upstream_* properties.  See https://github.com/FreshPorts/freshports/issues/626
		#
		# port_upstream is filled daily from portscout, by the ingress script
		# portscout_upstream.pl.  port_version is ports.version as it was then.
		# Once a commit changes the version, the row no longer applies, so it is
		# not shown, without waiting for the next load to remove it.
		#
		# discovered is UTC, the day only.
		#
		# Only columns whose change makes the ingress clear this port's cached
		# pages may be shown: port_version, newver, maintainer, discovered.
		# newurl and checked change without clearing anything.

		$this->upstream_version    = null;
		$this->upstream_maintainer = null;
		$this->upstream_discovered = null;

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . '
		SELECT PU.newver,
		       PU.maintainer,
		       to_char(PU.discovered AT TIME ZONE \'UTC\', \'YYYY-MM-DD\') AS discovered
		  FROM port_upstream PU
		  JOIN ports P ON P.id      = PU.port_id
		              AND P.version = PU.port_version
		 WHERE PU.port_id = $1';

		if ($this->Debug) {
			echo "<pre>$sql</pre>";
		}

		$result = pg_query_params($this->dbh, $sql, array($this->id));
		if (!$result) {
			syslog(LOG_ERR, __FILE__ . '::' . __FUNCTION__ . ' failed: ' . pg_last_error($this->dbh));
			return false;
		}

		if (pg_num_rows($result) != 1) {
			return false;
		}

		$myrow = pg_fetch_array($result);

		$this->upstream_version    = $myrow['newver'];
		$this->upstream_maintainer = $myrow['maintainer'];
		$this->upstream_discovered = $myrow['discovered'];

		return true;
	}

	function FetchByCategoryPortBranch($Category, $Port, $Branch, $UserID = 0) {
		# fetch a single port based on Category/Name on a Branch.
		# used by rewrite/url-parser.php::Try_Displaying_Port()
		# returns true if found, false otherwise

		# b for boolean
		$bResult = false;

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . "select ports.id, 
		               ports.element_id,
		               element_pathname(ports.element_id)        as element_pathname,
		               ports.category_id       as category_id,
		               ports.short_description as short_description, 
		               ports.long_description, 
		               ports.version           as version,
		               ports.revision          as revision, 
		               ports.portepoch         as epoch, 
		               ports.maintainer,
		               ports.homepage, 
		               ports.master_sites, 
		               ports.extract_suffix, 
		               ports.package_exists,
		               ports.depends_build, 
		               ports.depends_run, 
		               ports.depends_lib, 
		               ports.last_commit_id, 
		               ports.found_in_index,
		               ports.forbidden, 
		               ports.broken, 
		               ports.deprecated, 
		               ports.ignore, 
		               to_char(ports.date_added - SystemTimeAdjust(), 'DD Mon YYYY HH24:MI:SS') as date_added,
		               ports.master_port,
		               ports.no_package,
		               ports.package_name,
		               ports.restricted,
		               ports.no_cdrom,
		               ports.expiration_date,
		               ports.is_interactive,
		               ports.only_for_archs,
		               ports.not_for_archs,
		               ports.status,
		               ports.showconfig,
		               ports.options_name,
		               ports.license,
		               ports.fetch_depends,
		               ports.extract_depends,
		               ports.patch_depends,
		               ports.test_depends,
		               ports.build_run_depends,
		               ports.pkgversion,
		               ports.uses,
		               ports.pkgmessage,
		               ports.distinfo,
		               ports.license_restricted,
		               ports.manual_package_build,
		               ports.license_perms,
		               ports.conflicts,
		               ports.conflicts_build,
		               ports.conflicts_install,
		               ports.categories as categories,
		               element.name     as port, 
		               categories.name  as category,
		               ports_vulnerable.current as vulnerable_current,
		               ports_vulnerable.past    as vulnerable_past,
		               pkg_plist(ports.id) AS pkg_plist_library_matches,
		               commit_log.commit_date - SystemTimeAdjust() AS last_commit_date,
		               commit_log.svn_revision,
		               commit_log.commit_hash_short,
		               commit_log.commit_hash,
		               commit_log.message_id,
		               R.repository,
		               R.repo_hostname,
		               R.path_to_repo,
		               element_pathname(ports.element_id) as element_pathname,
		               PortVersionOnQuarterlyBranch(ports.id, categories.name || '/' || element.name) AS quarterly_revision, 
                       use_rc_subr ";

		if ($UserID) {
			$sql .= ', 
CASE WHEN TEMP.onwatchlist IS NULL
THEN 0 ELSE 1
END as onwatchlist';
		}
		else
		{
		   $sql .= ',
		   0 as onwatchlist';
		}


		$params[] = $Port;
		$sql .=' from ports join element    on element.name = $' . count($params) . ' and ports.element_id = element.id ' . "\n";
		
		$params[] = $Category;
		$sql .= '
		                    join categories on categories.id = ports.category_id and categories.name = $' . count($params) . "\n";
		
		# this identifies the branch we are on
		# For now, just head.
		$params[] = $this->GetBranchPath($Branch) . '/' . $Category  . '/' . $Port;
		$sql .= '
		                    join element_pathname on ports.element_id = element_pathname.element_id and element_pathname.pathname = $' . count($params) . "\n";
		                    
		$sql .= ' left outer join ports_vulnerable on (ports_vulnerable.port_id = ports.id)
               left outer join commit_log on ports.last_commit_id = commit_log.id 
               LEFT OUTER JOIN repo R ON commit_log.repo_id = R.id ';

		#
		# if the watch list id is provided (i.e. they are logged in and have a watch list id...)
		#
		if ($UserID) {
			$params[] = $UserID;
			$sql .='
LEFT OUTER JOIN (
SELECT element_id as wle_element_id, COUNT(watch_list_id) as onwatchlist
    FROM watch_list JOIN watch_list_element
        ON watch_list.id      = watch_list_element.watch_list_id
       AND watch_list.user_id = $' . count($params) . '
       AND watch_list.in_service
  GROUP BY element_id
) AS TEMP
ON TEMP.wle_element_id = ports.element_id';
		}

#		$sql .= "\nWHERE ports.id        = $1
#		          and ports.category_id = categories.id 
#		          and ports.element_id  = element.id ";
#
		if ($this->Debug) {
			echo "<pre>$sql</pre>";
		}

		$result = pg_query_params($this->dbh, "set client_encoding = 'ISO-8859-15'", array()) or die(freshports_QueryFailed($this->dbh));
		$result = pg_query_params($this->dbh, $sql, $params);
		if ($result) {
			$numrows = pg_num_rows($result);
			if ($numrows == 1) {
				if ($this->Debug) {
					echo __FUNCTION__ . " succeeded<br>";
				}
				$myrow = pg_fetch_array ($result);
				$this->_PopulateValues($myrow);
				$bResult = true;
			}
		} else {
			echo freshports_QueryFailed($this->dbh, $sql);
		}

		return $bResult;
	}

	function FetchByCategoryInitialise($CategoryName, $UserID = 0, $PageSize = 0, $PageNo = 0, $Branch = BRANCH_HEAD, $Sort = CATEGORY_SORT_NAME) {
		# fetch all ports based on category
		# e.g. id for net
		#
		# $Sort is one of the CATEGORY_SORT_* constants; anything else sorts by name.

#		die("into " . __FUNCTION__ . 'with branch = ' . $Branch);

		$params = array();

		# create a pathname to compare against
		$param_pathname = '/ports/';

		if ($Branch != BRANCH_HEAD) {
			$param_pathname .= 'branches/';
		}

		$param_pathname .= $Branch . '/%';

		$params[] = $CategoryName;
		$params[] = $param_pathname;

		#
		# Sort and page on a narrow key first (port name, port id), then fetch
		# the wide columns, and call the functions, only for the rows on this page.
		# Sorting the full rows (long_description etc.) spills to disk on deeper
		# pages, and the functions would otherwise be evaluated for every OFFSET row.
		# ports.id breaks ties between ports with the same name, so paging is stable.
		#
		# sort_date is the date being sorted on (NULL when sorting by name). It is
		# carried out of page_ports so the final ORDER BY matches the paging order.
		# Newest first; ports without a date go last.
		#
		switch ($Sort) {
			case CATEGORY_SORT_CREATED:
				$sort_date = 'ports.date_added';
				$sort_join = '';
				break;

			case CATEGORY_SORT_UPDATED:
				$sort_date = 'CL.commit_date';
				$sort_join = '
         LEFT JOIN commit_log CL ON CL.id                = ports.last_commit_id';
				break;

			default:
				$sort_date = 'NULL::timestamptz';
				$sort_join = '';
				break;
		}

		$sql_page_ports = "
WITH page_ports AS (
  SELECT ports.id, element.name AS port, $sort_date AS sort_date
    FROM ports_categories
         JOIN categories       ON categories.id          = ports_categories.category_id
                              AND categories.name        = $1
         JOIN ports            ON ports.id               = ports_categories.port_id
         JOIN element          ON element.id             = ports.element_id
                              AND element.status         = 'A'
         JOIN element_pathname EP ON EP.element_id       = ports.element_id
                              AND EP.pathname         like $2$sort_join
   ORDER BY sort_date DESC NULLS LAST, element.name, ports.id";

		if ($PageSize) {
			$params[] = $PageSize;
			$sql_page_ports .= '
   LIMIT $' . count($params);
			if ($PageNo) {
				$params[] = ($PageNo - 1 ) * $PageSize;
				$sql_page_ports .= ' OFFSET $' . count($params);
			}
		}

		$sql_page_ports .= "
)";

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . $sql_page_ports;
		if ($UserID) {
			$sql .= "
SELECT PE.*,

CASE WHEN watchlistcount IS NULL
THEN 0 ELSE 1
END as onwatchlist

FROM
 (";
		}

		$sql .= "
SELECT ports.id,
        ports.element_id        as element_id,
        element_pathname(ports.element_id)        as element_pathname,
        ports.category_id       as category_id,
        ports.short_description as short_description,
        ports.long_description,
        ports.version           as version,
        ports.revision          as revision,
        ports.portepoch         as epoch,
        ports.maintainer,
        ports.homepage,
        ports.master_sites,
        ports.extract_suffix,
        ports.package_exists,
        ports.depends_build,
        ports.depends_run,
        ports.depends_lib,
        ports.last_commit_id,
        ports.found_in_index,
        ports.forbidden,
        ports.broken,
        ports.deprecated,
        ports.ignore,
        to_char(ports.date_added - SystemTimeAdjust(), 'DD Mon YYYY HH24:MI:SS') as date_added,
        ports.master_port,
        ports.no_package,
        ports.package_name,
        ports.restricted,
        ports.no_cdrom,
        ports.expiration_date,
        ports.is_interactive,
        ports.only_for_archs,
        ports.not_for_archs,
        ports.status,
        ports.showconfig, 
        ports.options_name,
        ports.license,
        ports.fetch_depends,
        ports.extract_depends,
        ports.patch_depends,
        ports.test_depends,
        ports.build_run_depends,
        ports.pkgversion,
        ports.uses,
        ports.pkgmessage,
        ports.distinfo,
        ports.license_restricted,
        ports.manual_package_build,
        ports.license_perms,
        ports.conflicts,
        ports.conflicts_build,
        ports.conflicts_install,
        ports.categories      as categories,
        categories.name       as category_looking_at,
        PRIMARY_CATEGORY.name as category,
        ports_vulnerable.current as vulnerable_current,
        ports_vulnerable.past    as vulnerable_past,
        NULL AS pkg_plist_library_matches, -- pkg_plist() is costly, and a category listing does not show it
        NULL AS needs_refresh,
        NULL AS updated,
        NULL AS last_commit_date,
        NULL AS svn_revision,
        NULL AS update_description,
        NULL AS message_id,
        NULL AS commit_hash_short,
        NULL AS commit_hash,
        NULL AS message_id,
        NULL AS encoding_losses,
        NULL AS committer,
        NULL AS committer_name,
        NULL AS committer_email,
        NULL AS author_name,
        NULL AS author_email,
        NULL AS path_to_repo,
        NULL AS repository,
        NULL AS repo_hostname,
        NULL AS onwatchlist,
        PortVersionOnQuarterlyBranch(ports.id, categories.name || '/' || page_ports.port) AS quarterly_revision, 
        use_rc_subr,
        page_ports.port,
        page_ports.sort_date

   FROM page_ports
        JOIN ports                          ON ports.id                 = page_ports.id
        JOIN categories                     ON categories.name          = $1
        JOIN categories PRIMARY_CATEGORY    ON PRIMARY_CATEGORY.id      = ports.category_id
        LEFT OUTER JOIN ports_vulnerable    ON ports_vulnerable.port_id = ports.id";

		if ($UserID) {
			$params[] = $UserID;
			$sql .= ") AS PE
LEFT OUTER JOIN
 (SELECT element_id           as wle_element_id,
         COUNT(watch_list_id) as watchlistcount
    FROM watch_list JOIN watch_list_element
      ON watch_list.id      = watch_list_element.watch_list_id
     AND watch_list.user_id = $" . count($params) . "
     AND watch_list.in_service
 GROUP BY wle_element_id) AS TEMP
  ON TEMP.wle_element_id = PE.element_id";
		}

		$sql .= "
 ORDER BY sort_date DESC NULLS LAST, port, id";

		if ($this->Debug) echo "<pre>$sql</pre>";

		$this->LocalResult = pg_query_params($this->dbh, "set client_encoding = 'ISO-8859-15'", array()) or die(freshports_QueryFailed($this->dbh));
		$this->LocalResult = pg_query_params($this->dbh, $sql, $params);
		if ($this->LocalResult) {
			$numrows = pg_num_rows($this->LocalResult);
			if ($numrows == 1) {
				if ($this->Debug) {
					echo __FUNCTION__ . " succeeded<br>";
				}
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
		# call FetchByCategoryInitialise first.
		# then call this function N times, where N is the number
		# returned by FetchByCategoryInitialise
		#

		$myrow = pg_fetch_array($this->LocalResult, $N);
		$this->_PopulateValues($myrow);
	}

	function IsOnWatchList($WatchListID) {
		#
		# return non-zero if this port is on the supplied watch list ID.
		# zero otherwise.
		#
		# I suspect this function is unused : dvl 2023-03-31
		$result = 0;

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n". 
		                      ' select element_id
					  from watch_list_element
					 where watch_list_id = $1
					   and element_id    = $2';

		$result = pg_query_params($this->dbh, $sql, array($WatchListID, $this->element_id));
		if ($result) {
			$numrows = pg_num_rows($result);
			if ($numrows == 1) {
				if ($this->Debug) {
					echo __FUNCTION__ . " succeeded<br>";
				}
				$result = 1;
			}
		} else {
			echo freshports_QueryFailed($this->dbh, $sql);
		}

		return $result;
	}

	function Fetch($Category, $Port, $UserID = 0) {
		#
		# introduced for virtual categories.
		# given a category port combination, let's get the port id
		# and then fetch
		# NOTE: 2023-03-31 The system doesn't allow you to fetch category/port where category is virtual
		# used for badges, in www/--/url-parser.php
		#

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . 'select GetPortID($1, $2) as port_id';
		$result = pg_query_params($this->dbh, $sql, array($Category, $Port));
		if ($result) {
			$numrows = pg_num_rows($result);
			if ($numrows == 1) {
				$myrow = pg_fetch_row($result);
				$PortID = $myrow[0];

				if (IsSet($PortID)) {
					$result = $this->FetchByID($PortID, $UserID);
				} else {
					return $PortID;
				}
			} else {
				echo 'that port was not found:' . $Category . '/' . $Port;
			}
		} else {
			echo freshports_QueryFailed($this->dbh, $sql);
		}

		return $result;
	}

	function PrimaryCategoryViaSecondary($Category, $Port) {
		#
		# Given a category/port combination where $Category is one of the
		# port's secondary categories (e.g. wayland/wl-clipboard), return the
		# port's primary category (e.g. x11). Return null if there is no such
		# port, or more than one.
		#
		# see https://github.com/FreshPorts/freshports/issues/618
		#
		$PrimaryCategory = null;

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . "
   SELECT PA.category
     FROM ports_active PA
     JOIN ports_categories PC ON PC.port_id     = PA.id
     JOIN categories       SC ON SC.id          = PC.category_id
     JOIN element_pathname EP ON EP.element_id  = PA.element_id
    WHERE PA.name     = $1
      AND SC.name     = $2
      AND EP.pathname LIKE '" . FRESHPORTS_PORTS_TREE_HEAD_PREFIX . "/%'";

		if ($this->Debug) echo '<pre>' . $sql . '</pre>';

		$result = pg_query_params($this->dbh, $sql, array($Port, $Category));
		if ($result) {
			if (pg_num_rows($result) == 1) {
				$myrow = pg_fetch_row($result);
				$PrimaryCategory = $myrow[0];
			}
		} else {
			echo freshports_QueryFailed($this->dbh, $sql);
		}

		return $PrimaryCategory;
	}

	function WatchListCount() {
		#
		# return the number of watch lists upon which this port appears
		#

		$result = 0;

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . 'select watch_list_count($1)';

		if ($this->Debug) echo $sql . '<br>';

		$result = pg_query_params($this->dbh, $sql, array($this->element_id));
		if ($result) {
			$numrows = pg_num_rows($result);
			if ($numrows >= 1) {
				$myrow = pg_fetch_row($result);
				$result = $myrow[0];
			}
		} else {
			echo freshports_QueryFailed($this->dbh, $sql);
		}

		return $result;
	}

	function SuggestionsFor($Port, $Branch = BRANCH_HEAD) {
		#
		# Given a port name which was not found at the requested category/port,
		# return ports the user might have meant, as an array of rows with
		# category, name, short_description, and link (the URL of that port on $Branch).
		# Exact matches on port name or package name are tried first, in any category.
		# Only if there are none do we try fuzzy matching.
		#
		# This is called before the 404 header is sent, so errors go to syslog,
		# not to the page.
		#
		# see https://github.com/FreshPorts/freshports/issues/614
		#
		$Suggestions = array();

		if (!PORT_SUGGESTIONS_ON_404) {
			return $Suggestions;
		}

		# only bother with things which look like port names
		if (!preg_match('/^[A-Za-z0-9._+-]{2,100}$/', $Port)) {
			return $Suggestions;
		}

		# This avoids ports_active, which scans every port on every branch
		# before filtering; here the element_name and ports_package_name
		# indexes find the candidates first.
		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . "
   SELECT C.name AS category, E.name, P.short_description
     FROM ports P
     JOIN element          E  ON E.id          = P.element_id
     JOIN element_pathname EP ON EP.element_id = E.id
     JOIN categories       C  ON C.id          = P.category_id
    WHERE E.status = 'A'
      AND EP.pathname LIKE '" . FRESHPORTS_PORTS_TREE_HEAD_PREFIX . "/%'
      AND E.id IN (SELECT id FROM element WHERE name = \$1::text
                   UNION
                   SELECT element_id FROM ports WHERE package_name = \$1::text)
 ORDER BY C.name, E.name
    LIMIT 20";

		if ($this->Debug) echo '<pre>' . $sql . '</pre>';

		$result = pg_query_params($this->dbh, $sql, array($Port));
		if (!$result) {
			syslog(LOG_ERR, __FILE__ . '::' . __FUNCTION__ . ' pg_query_params failed: ' . pg_last_error($this->dbh));
			return $Suggestions;
		}

		if (pg_num_rows($result) == 0) {
			# Nothing exact. Try names which are close (e.g. anvl for anvil), or
			# which contain, or are contained by, what was requested (e.g.
			# fusefs-squashfuse for squashfuse). Short names get a tighter distance,
			# else 'vim' would match half the tree.
			$MaxDistance = max(1, min(3, intdiv(strlen($Port), 3)));

			# The candidates are every active port on head. Rather than scan ports
			# and element_pathname, walk down the tree: head, its categories, their ports.
			$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . "
     WITH head_ports AS (
   SELECT E.id, E.name
     FROM element_pathname R
     JOIN element CE ON CE.parent_id = R.element_id
     JOIN element E  ON E.parent_id  = CE.id
    WHERE R.pathname = '" . FRESHPORTS_PORTS_TREE_HEAD_PREFIX . "'
      AND E.status   = 'A')
   SELECT C.name AS category, H.name, P.short_description
     FROM head_ports H
     JOIN ports      P ON P.element_id = H.id
     JOIN categories C ON C.id         = P.category_id
    WHERE levenshtein_less_equal(lower(H.name), lower(\$1::text), \$2::int) <= \$2::int
       OR (length(H.name)    >= 4 AND strpos(lower(\$1::text), lower(H.name)) > 0)
       OR (length(\$1::text) >= 4 AND strpos(lower(H.name), lower(\$1::text)) > 0)
 ORDER BY levenshtein(lower(H.name), lower(\$1::text)), C.name, H.name
    LIMIT 10";

			if ($this->Debug) echo '<pre>' . $sql . '</pre>';

			$result = pg_query_params($this->dbh, $sql, array($Port, $MaxDistance));
			if (!$result) {
				syslog(LOG_ERR, __FILE__ . '::' . __FUNCTION__ . ' pg_query_params failed: ' . pg_last_error($this->dbh));
				return $Suggestions;
			}
		}

		$BranchArgs = '';
		if ($Branch != BRANCH_HEAD) {
			$BranchArgs = '?branch=' . urlencode($Branch);
		}

		$Suggestions = pg_fetch_all($result) ?: array();
		foreach ($Suggestions as &$Suggestion) {
			$Suggestion['link'] = '/' . $Suggestion['category'] . '/' . $Suggestion['name'] . '/' . $BranchArgs;
		}
		unset($Suggestion);

		return $Suggestions;
	}

	function PackageExists() {
		return $this->package_exists == 't';
	}

	function EncodingLosses() {
		return $this->encoding_losses == 't';
	}

	function IsSlavePort() {
		return $this->master_port != '';
	}

	function LoadVulnerabilities() {
		require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/commit_log_ports_vuxml.php');

		$this->VuXML_List = array();

		$VuXML = new Commit_Log_Ports_VuXML($this->dbh);
		$this->VuXML_List = $VuXML->VuXML_List_Get($this->id);

		return count($this->VuXML_List);
	}

	function IsVulnerable() {
		return $this->vulnerable_current > 0;
	}

	function WasVulnerable() {
		return $this->vulnerable_past > 0;
	}
	
	function IsDeleted() {
		return $this->status == "D";
	}

	function PackageIsAvailable() {
		$available = true;
		if (IsSet($this->license_restricted) && strpos($this->license_restricted, DELETE_PACKAGE) !== false) {
			# false === not found
			# non false = found
			$available = false;
		}

		# if either of these are non-black, there is no package
		if (!empty($this->no_package) || !empty($this->manual_package_build)) {
			$available = false;
		}

		return $available;
	}

	function PackageNotAvailableReason() {
		$available = '';
		if (IsSet($this->license_restricted) && strpos($this->license_restricted, DELETE_PACKAGE) !== false) {
			# false === not found
			# non false = found
			$available = '_LICENSE_RESTRICTED = ' . $this->license_restricted;
		}

		# if either of these are non-black, there is no package
		if (!empty($this->no_package) || !empty($this->manual_package_build)) {
			$available = 'NO_PACKAGE = ' . $this->no_package;
		}

		if (!empty($this->manual_package_build)) {
			$available = 'MANUAL_PACKAGE_BUILD = ' . $this->manual_package_build;
		}

		return $available;
	}

	function ConflictMatches() {
		#
		# Which ports each CONFLICTS, CONFLICTS_BUILD and CONFLICTS_INSTALL
		# entry of this port matches, for linking to them.  The database
		# works it out on each call, against live ports on head, matching
		# each entry against package names, as pkg does.  See
		# PortConflictMatches() in database-schema and
		# https://github.com/FreshPorts/freshports/issues/103
		#
		# Sets $this->conflicts_matches to
		#   [conflicts_type][entry] => list of ['category' => ..., 'port' => ...]
		# where conflicts_type is conflicts, conflicts_build or conflicts_install
		# and entry is exactly as written in the Makefile.  An entry which
		# matches nothing (often: the port it names was deleted) is absent.
		# On a query error it stays null, logs why, and the page shows the
		# entries without links.
		#
		$this->conflicts_matches = null;

		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "\n" . 'SELECT conflicts_type, item, category, port FROM PortConflictMatches($1)';

		if ($this->Debug) {
			echo "<pre>$sql</pre>";
		}

		$result = pg_query_params($this->dbh, $sql, array($this->id));
		if (!$result) {
			syslog(LOG_ERR, __FILE__ . '::' . __FUNCTION__ . ' failed for port id ' . $this->id . ': ' . pg_last_error($this->dbh));
			return;
		}

		$matches = array();
		while ($myrow = pg_fetch_assoc($result)) {
			$matches[$myrow['conflicts_type']][$myrow['item']][] = array('category' => $myrow['category'], 'port' => $myrow['port']);
		}
		$this->conflicts_matches = $matches;
	}


	function UsesPython() {
		# often, we need to know about python to change py311 to ${xPYTHON_PKGNAMEPREFIX}
		$USES_PYTHON = !empty($this->uses) && in_array(USES_PYTHON, preg_split('/\s+|:/', $this->uses));

		return $USES_PYTHON;
	}

	function UsesPHP() {
		$USES_PHP = !empty($this->uses) && in_array(USES_PHP, preg_split('/\s+|:/', $this->uses));

		return $USES_PHP;
	}

	function UsesKmod() {
		# a kernel module: building it from the port needs the kernel source - see #365
		return !empty($this->uses) && in_array(USES_KMOD, preg_split('/\s+|:/', $this->uses));
	}
}
