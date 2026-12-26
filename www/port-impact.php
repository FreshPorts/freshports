<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# The ports which most other ports need, at every level, or which are on
	# the most watch lists.
	#
	# /port-impact.php?sort=to_run|to_build|direct|watch_lists
	# /port-impact.php?format=text   every port, as tab-separated text
	#
	# See https://github.com/FreshPorts/freshports/issues/581
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../classes/port_impact.php');

	DEFINE('PORT_IMPACT_ROWS', 200);

	$Sort = $_GET['sort'] ?? '';
	if (!is_string($Sort) || !array_key_exists($Sort, PortImpact::SORTS)) {
		$Sort = PortImpact::DEFAULT_SORT;
	}

	$PortImpact = new PortImpact($db);

	if (($_GET['format'] ?? '') === 'text') {
		header('Content-Type: text/plain; charset=utf-8');
		header('X-Robots-Tag: noindex');

		echo "port\tmaintainer\tdirect\tto_run\tto_build\twatch_lists\n";
		foreach ($PortImpact->FetchTop($Sort) as $Port) {
			echo $Port['category'] . '/' . $Port['port'] . "\t" . $Port['maintainer'] . "\t" . $Port['direct'] . "\t" .
			     $Port['to_run'] . "\t" . $Port['to_build'] . "\t" . $Port['watch_lists'] . "\n";
		}
		exit;
	}

	$Columns = array(
		'direct'      => _('Direct'),
		'to_run'      => _('To run'),
		'to_build'    => _('To build'),
		'watch_lists' => _('Watch lists'),
	);

	$Title = _('Port impact');
	freshports_Start($Title,
					_('The FreeBSD ports which the most other ports need'),
					'FreeBSD, ports, dependencies, impact');

	$Ports = $PortImpact->FetchTop($Sort, PORT_IMPACT_ROWS);
?>

<style>
.port-impact-scroll { overflow-x: auto; max-width: 100%; }
.port-impact td.number, .port-impact th.number { text-align: right; white-space: nowrap; }
</style>

	<?php echo freshports_MainTable(); ?>

	<tr><td class="content">

	<?php echo freshports_MainContentTable(); ?>

<tr>
	<?php echo freshports_PageBannerTitle($Title); ?>
</tr>

<tr><td class="textcontent">
<p><?php echo _('How far a change to a port can reach: the number of other ports which need it, and the number of watch lists it is on.'); ?></p>
<ul>
<li><?php printf(_('%s: ports which have it as a dependency of their own.'), '<b>' . $Columns['direct'] . '</b>'); ?></li>
<li><?php printf(_('%s: ports whose package needs it installed, whether directly or through other ports.'), '<b>' . $Columns['to_run'] . '</b>'); ?></li>
<li><?php printf(_('%s: ports which need it when everything is built from source, whether directly or through other ports. This includes the ports which need it to run.'), '<b>' . $Columns['to_build'] . '</b>'); ?></li>
<li><?php printf(_('%s: some ports matter to many people, although few ports need them.'), '<b>' . $Columns['watch_lists'] . '</b>'); ?></li>
</ul>
<p><?php echo _('Only required and default dependencies are included. Test dependencies are not. This is for head, not for a quarterly branch, and is updated daily.'); ?></p>
<?php
	if (!$Ports) {
		echo '<p>' . _('There are no numbers yet.') . "</p>\n";
	} else {
		echo '<p>' . sprintf(ngettext('The top %1$s port is shown. %2$s has every port.', 'The top %1$s ports are shown. %2$s has every port.', count($Ports)),
		                     number_format(count($Ports)),
		                     '<a href="/port-impact.php?format=text&amp;sort=' . $Sort . '" rel="nofollow">' . _('The plain text version') . '</a>') . "</p>\n";
?>
<div class="port-impact-scroll">
<table class="bordered cellpadding5 port-impact">
<tr><th class="number">#</th><th><?php echo _('Port'); ?></th><?php
		foreach ($Columns as $Column => $Label) {
			echo '<th class="number"' . ($Column == $Sort ? ' aria-sort="descending">' . $Label . ' &#9660;'
			                                              : '><a href="/port-impact.php?sort=' . $Column . '" rel="nofollow">' . $Label . '</a>') . '</th>';
		}
?><th><?php echo _('Maintainer'); ?></th></tr>
<?php
		foreach ($Ports as $i => $Port) {
			echo '<tr><td class="number">' . ($i + 1) . '</td><td>' .
			     freshports_link_to_port_single(htmlspecialchars($Port['category']), htmlspecialchars($Port['port'])) . '</td>';
			foreach ($Columns as $Column => $Label) {
				echo '<td class="number">' . number_format((int) $Port[$Column]) . '</td>';
			}
			echo '<td>' . freshportsObscureHTML($Port['maintainer']) . ' ' . freshports_Search_Maintainer($Port['maintainer']) . "</td></tr>\n";
		}
?>
</table>
</div>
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
