<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# Everything a port depends upon: its own dependencies, their dependencies,
	# and so on.  The page for a port lists only its own.
	#
	# /dependencies.php?port=category/port
	#
	# See https://github.com/FreshPorts/freshports/issues/109
	# and https://github.com/FreshPorts/freshports/issues/74
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/ports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/port_dependencies.php');

	# The id of a port on head, or null.
	function dependencies_port_id($db, $Origin) {
		$sql = "-- " . __FILE__ . '::' . __FUNCTION__ . "
SELECT P.id
  FROM element_pathname EP
  JOIN ports            P ON P.element_id = EP.element_id
 WHERE EP.pathname = $1";

		$result = pg_query_params($db, $sql, array(FRESHPORTS_PORTS_TREE_HEAD_PREFIX . '/' . $Origin));
		if (!$result) {
			die(freshports_QueryFailed($db, $sql));
		}

		return pg_num_rows($result) == 1 ? (int) pg_fetch_result($result, 0, 0) : null;
	}

	function dependencies_link($Port) {
		return freshports_link_to_port_single(htmlspecialchars($Port['category']), htmlspecialchars($Port['port']));
	}

	function dependencies_list($Ports) {
		if (!$Ports) {
			return '<p>' . _('None.') . '</p>';
		}

		$HTML = '<ol class="all-dependencies">' . "\n";
		foreach ($Ports as $Port) {
			$HTML .= '<li>' . dependencies_link($Port) . ' <small>';
			if ($Port['via'] === null) {
				$HTML .= _('direct');
			} else {
				# TRANSLATORS: %s is a link to a port, which needs the port this follows
				$HTML .= sprintf(_('via %s'), dependencies_link($Port['via']));
			}
			$HTML .= "</small></li>\n";
		}

		return $HTML . "</ol>\n";
	}

	$Origin = $_GET['port'] ?? '';
	if (!is_string($Origin) || !preg_match('|^[A-Za-z0-9_.+-]+/[A-Za-z0-9_.+-]+$|D', $Origin)) {
		$Origin = '';
	}

	$PortID = null;
	if ($Origin !== '') {
		$PortID = dependencies_port_id($db, $Origin);

		if ($PortID === null) {
			# perhaps that was one of its secondary categories
			list($Category, $PortName) = explode('/', $Origin);
			$Ports   = new Port($db);
			$Primary = $Ports->PrimaryCategoryViaSecondary($Category, $PortName);
			if ($Primary !== null && $Primary !== $Category) {
				header('Location: /dependencies.php?port=' . urlencode($Primary . '/' . $PortName), true, 301);
				exit;
			}
		}
	}

	if ($PortID === null) {
		header('HTTP/1.1 404 NOT FOUND');
		$Title = _('Port not found');
	} else {
		# TRANSLATORS: %s is a port, such as dns/dnsmasq
		$Title = sprintf(_('All dependencies of %s'), $Origin);

		$PortDependencies = new PortDependencies($db);
		$Dependencies     = $PortDependencies->FetchRecursive($PortID);
	}

	freshports_Start(htmlspecialchars($Title),
					$Title,
					'FreeBSD, index, applications, ports, dependencies');
?>

<style>
.all-dependencies { columns: 26em; column-gap: 2em; }
.all-dependencies li { break-inside: avoid; margin-left: 1em; }
</style>

	<?php echo freshports_MainTable(); ?>

	<tr><td class="content">

	<?php echo freshports_MainContentTable(); ?>

<tr>
	<?php echo freshports_PageBannerTitle($Title); ?>
</tr>

<tr><td class="textcontent">
<?php
	if ($PortID === null) {
		echo '<p>' . _('There is no such port.') . "</p>\n";
	} else {
		$PortLink = '<a href="/' . htmlspecialchars($Origin) . '/">' . htmlspecialchars($Origin) . '</a>';
?>
<p><?php printf(_('These lists include the dependencies of %s, their dependencies, and so on.'), $PortLink); ?></p>
<ul>
<li><?php echo _('A port marked "direct" is a dependency of this port. For any other, one of the ports which need it is shown; there may be more.'); ?></li>
<li><?php echo _('Only required and default dependencies are included. Test dependencies are not.'); ?></li>
<li><?php echo _('This is for head, not for a quarterly branch.'); ?></li>
</ul>

<h2 id="installed"><?php printf(_('Installed with the package (%d)'), count($Dependencies['installed'])); echo freshports_AnchorLink('installed'); ?></h2>
<p><?php echo _('The runtime and library dependencies.'); ?></p>
<?php echo dependencies_list($Dependencies['installed']); ?>

<h2 id="source"><?php printf(_('Needed to build everything from source (%d)'), count($Dependencies['source'])); echo freshports_AnchorLink('source'); ?></h2>
<p><?php echo _('The ports above, and everything needed to fetch, extract, patch, and build this port and all of these ports, without using any packages.'); ?></p>
<?php echo dependencies_list($Dependencies['source']); ?>
<?php
	}
?>
</td></tr>

</table>
</td>

  <td class="sidebar">
	<?php
	echo freshports_SideBar();
	?>
  </td>

</tr>
</table>

<?php
echo freshports_ShowFooter();
?>

</body>
</html>
