<?php
	#
	# Copyright (c) 2016-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/system_status.php');

	function freshports_SystemStatusCSS() {
		# This page has its own CSS, not freshports.css, so it needs nothing else
		# from the site.  The states differ in wording and border, not only in
		# colour: blue, orange, and red stay distinct for colour-blind readers.
		return '<style>
:root {
  color-scheme: light dark;
  --page: #f3f4f6; --card: #fff; --text: #1a1a1a; --muted: #595959; --rule: #dcdfe4; --stripe: #f7f8fa; --link: #0b57d0; --brand: #8c0707;
  --info-bg: #e3f0fb; --info-text: #003a63; --info-edge: #0072b2;
  --warn-bg: #fff3d6; --warn-text: #5c3b00; --warn-edge: #e69f00;
  --bad-bg: #fde4de; --bad-text: #7a1500; --bad-edge: #c62f00;
}
@media (prefers-color-scheme: dark) {
  :root {
    --page: #151515; --card: #202224; --text: #dde3e3; --muted: #a8b0b0; --rule: #3a3d40; --stripe: #26292b; --link: #6cc4ff; --brand: #ff9a8f;
    --info-bg: #12303f; --info-text: #cfeaff; --info-edge: #56b4e9;
    --warn-bg: #3a2c0a; --warn-text: #ffe3a3; --warn-edge: #e69f00;
    --bad-bg: #431b12; --bad-text: #ffd5ca; --bad-edge: #ff6a3d;
  }
}
* { box-sizing: border-box; }
body { margin: 0; padding: 1.5rem 1rem; background: var(--page); color: var(--text); font: 1rem/1.5 system-ui, sans-serif; }
main { max-width: 56rem; margin: 0 auto; }
a { color: var(--link); }
h1 { margin: 0 0 1rem; font-size: 1.6rem; color: var(--brand); }
h2 { margin: 0 0 0.5rem; font-size: 1.15rem; }
section { margin: 0 0 1rem; padding: 1rem 1.25rem; background: var(--card); border: 1px solid var(--rule); border-radius: 8px; }
section p { margin: 0; padding: 0.35rem 0; overflow-wrap: anywhere; }
section ul { margin: 0; padding: 0 0 0.35rem 1.5rem; }
.item { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 1.5rem; border-bottom: 1px solid var(--rule); }
.item b { font-variant-numeric: tabular-nums; }
.note { color: var(--muted); font-size: 0.9rem; }
section .maintenance, section .no-logins, section .not-running, section .stale, section .in-progress { margin: 0.4rem 0; padding: 0.5rem 0.75rem; border-left: 6px solid; border-radius: 4px; font-weight: bold; }
section .maintenance { background: #b00000; color: #fff; border: 4px solid #600; font-size: 1.5rem; }
section .no-logins   { background: var(--warn-bg); color: var(--warn-text); border: 4px solid var(--warn-edge); font-size: 1.25rem; }
section .not-running { background: var(--bad-bg);  color: var(--bad-text);  border-color: var(--bad-edge); }
section .stale       { background: var(--warn-bg); color: var(--warn-text); border-color: var(--warn-edge); }
section .in-progress { background: var(--info-bg); color: var(--info-text); border-color: var(--info-edge); }
.scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
table.narrow { width: auto; min-width: 16rem; }
th, td { padding: 0.35rem 0.75rem; text-align: left; white-space: nowrap; border-bottom: 1px solid var(--rule); }
th { border-bottom-width: 2px; white-space: normal; vertical-align: bottom; }
th a { text-decoration: none; }
th a:hover, th a:focus, th[aria-sort] a { text-decoration: underline; }
tbody tr:nth-child(even) { background: var(--stripe); }
.number { text-align: right; }
</style>' . "\n";
	}

	function freshports_SystemStatusPackageImports($imports, $sort, $order) {
		# when each package repo was built, imported, and last looked at
		#
		# $sort and $order come from the URL, e.g. ?sort=repo_date&order=desc
		# anything not recognised gives the default: by ABI, ascending

		$columns = array(
			'abi_name'       => 'ABI',
			'package_set'    => _('package set'),
			'repo_date'      => _('repo build date'),
			'processed_date' => _('processed date'),
			'last_checked'   => _('last checked by FreshPorts'),
		);

		if (!is_string($sort) || !isset($columns[$sort])) {
			$sort = 'abi_name';
		}
		$descending = $order === 'desc';

		# The rows arrive ordered by ABI and package set, and usort() keeps that
		# order for rows with equal values.
		usort($imports, function ($a, $b) use ($sort, $descending) {
			# rows with no date go last, whichever the direction
			if (!isset($a[$sort]) || !isset($b[$sort])) {
				return isset($b[$sort]) <=> isset($a[$sort]);
			}

			# natural order puts FreeBSD:9 before FreeBSD:14; the dates are ISO 8601
			$result = strnatcmp($a[$sort], $b[$sort]);

			return $descending ? -$result : $result;
		});

		$HTML = '<section id="package-imports"><h2>' . _('The package imports') . "</h2>\n" . '<div class="scroll"><table><thead><tr>';
		foreach ($columns as $column => $title) {
			# the sorted column's link reverses the direction
			$sorted = $column === $sort;
			$HTML .= '<th scope="col"' . ($sorted ? ' aria-sort="' . ($descending ? 'descending' : 'ascending') . '"' : '') . '>' .
				'<a href="?sort=' . $column . '&amp;order=' . ($sorted && !$descending ? 'desc' : 'asc') . '#package-imports" rel="nofollow">' . $title . '</a>' .
				($sorted ? ' <span aria-hidden="true">' . ($descending ? '&#9660;' : '&#9650;') . '</span>' : '') . '</th>';
		}
		$HTML .= "</tr></thead>\n<tbody>\n";

		foreach ($imports as $import) {
			$HTML .= '<tr>';
			foreach (array_keys($columns) as $column) {
				# no dates: that repo has not been found
				$HTML .= '<td>' . htmlspecialchars($import[$column] ?? '-') . '</td>';
			}
			$HTML .= "</tr>\n";
		}

		$HTML .= "</tbody></table></div>\n";
		$HTML .= '<p class="note"><b>' . _('repo build date') . '</b> - ' . _('date repo was last built') . '<br>' .
			'<b>' . _('processed date') . '</b> - ' . _('when this information was imported into FreshPorts') . "</p></section>\n";

		return $HTML;
	}

	function freshports_SystemStatusPackageBuilds($stats) {
		# how often each package repo is built, and how much a typical build changes

		$columns = array(
			'builds'       => _('builds'),
			'days_between' => _('average days between builds'),
			'added'        => _('packages added'),
			'updated'      => _('packages updated'),
			'removed'      => _('packages removed'),
		);

		$HTML = '<section id="package-builds"><h2>' . _('Package builds in the past year') . "</h2>\n" . '<div class="scroll"><table><thead><tr>' .
			'<th scope="col">ABI</th><th scope="col">' . _('package set') . '</th>';
		foreach ($columns as $title) {
			$HTML .= '<th scope="col" class="number">' . $title . '</th>';
		}
		$HTML .= "</tr></thead>\n<tbody>\n";

		foreach ($stats as $stat) {
			$HTML .= '<tr><td>' . htmlspecialchars($stat['abi_name']) . '</td><td>' . htmlspecialchars($stat['package_set']) . '</td>';
			foreach (array_keys($columns) as $column) {
				# days_between is null when there was only one build
				$HTML .= '<td class="number">' . htmlspecialchars($stat[$column] ?? '-') . '</td>';
			}
			$HTML .= "</tr>\n";
		}

		$HTML .= "</tbody></table></div>\n";
		$HTML .= '<p class="note">' . _('Packages added, updated, and removed are for a typical build: half of the builds changed more, and half changed fewer.') . "</p></section>\n";

		return $HTML;
	}

	function freshports_SystemStatusLoginCounts($counts) {
		$HTML = '<section><h2>' . _('Last login count') . "</h2>\n" . '<table class="narrow"><thead><tr>' .
			'<th scope="col">' . _('Days') . '</th><th scope="col" class="number">' . _('Users') . "</th></tr></thead>\n<tbody>\n";

		foreach ($counts as $count) {
			$HTML .= '<tr><td>' . htmlspecialchars($count[0]) . '</td><td class="number">' . htmlspecialchars($count[1]) . "</td></tr>\n";
		}

		$HTML .= "</tbody></table>\n";
		$HTML .= '<p class="note">' . _('The users column indicates the number of logged-in users who last accessed the system on that day.') . "</p></section>\n";

		return $HTML;
	}

	function freshports_SystemStatusPage($dbh, $query_parts = array()) {
		# output the /--/status/ page.
		# $query_parts: the query string as key => value pairs; sorts the package imports
		# used by www/--/url-parser.php

		$status_file = '/var/db/freshports/cache/html/backend-status.html';

		$status = new SystemStatus($dbh);

		echo "<!DOCTYPE html>\n" . '<html lang="' . freshports_i18n_html_lang() . '">' . "\n<head>\n";
		echo '<title>FreshPorts -- ' . _('Status') . "</title>\n";
		echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
		echo '<meta name="robots" content="noindex">' . "\n";
		echo '<meta http-equiv="refresh" content="180"> <!-- Refresh every 3 minutes -->' . "\n";
		echo freshports_SystemStatusCSS();
		echo "</head>\n<body>\n<main>\n";
		echo '<h1>' . _('System status') . "</h1>\n<section>\n";

		if ($status->InMaintenanceMode()) {
			echo '<p class="maintenance">' . _('We are in maintenance mode.') . "</p>\n";
		} else {
			echo '<p>' . _('We are not in maintenance mode.') . "</p>\n";
		}

		if ($status->LoginsAreAllowed()) {
			echo '<p>' . _('Logins are enabled.') . "</p>\n";
		} else {
			echo '<p class="no-logins">' . _('Nobody is allowed to login right now.') . "</p>\n";
		}

		echo "</section>\n<section>\n";

		# highlight any service the backend reports as not running
		$backend = preg_replace('/<p>(?=[^<]*is not running)/', '<p class="not-running">', file_get_contents($status_file));

		# put the value of each plain "name: value" line on the right
		echo preg_replace('/<p>([^<:]+:)\s*([^<\s][^<]*?)\s*<\/p>/', '<p class="item"><span>$1</span> <b>$2</b></p>', $backend);

		$vuxml_to_process = $status->VuXMLToProcess();
		if (isset($vuxml_to_process)) {
			echo '<p>' . sprintf(_('vuxml entries selected for processing: %d'), $vuxml_to_process);
			if ($vuxml_to_process > 0) {
				echo ' ' . _('(this drops to 0 only when the run commits)');
			}
			echo '</p>' . "\n";
		}

		exec("/usr/sbin/service fp_listen status", $fp_listen_output, $fp_listen_result);
		echo '<p' . ($fp_listen_result == 0 ? '' : ' class="not-running"') . '>' . htmlspecialchars(implode(' ', $fp_listen_output)) . '</p>' . "\n";

		echo '<p class="note">' . _('The processed queue is cleared out daily.') . "</p>\n";

		$status_age = time() - filemtime($status_file);
		echo '<p class="' . ($status_age > 4 * 60 ? 'stale' : 'note') . '">' . sprintf(_('This status was last updated at %s'), gmdate('Y-m-d H:i:sO', filemtime($status_file))) . "</p>\n";
		echo '<p class="note">' . _('It should never be more than 4 minutes old.') . ' ' .
			_('This page automatically reloads every 3 minutes.') . ' ' .
			_('The contents are generated every 3 minutes by the backend server.') . "</p>\n";
		echo "</section>\n";

		$imports = $status->PackageImports();
		if ($imports) {
			echo freshports_SystemStatusPackageImports($imports, $query_parts['sort'] ?? '', $query_parts['order'] ?? '');
		}

		$stats = $status->PackageBuildStats();
		if ($stats) {
			echo freshports_SystemStatusPackageBuilds($stats);
		}

		$counts = $status->LoginCounts(10);
		if ($counts) {
			echo freshports_SystemStatusLoginCounts($counts);
		}

		echo "</main>\n</body>\n</html>\n";
	}
