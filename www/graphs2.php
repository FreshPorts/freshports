<?php
	#
	# $Id: graphs2.php,v 1.2 2012-07-21 23:23:57 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');

	$Title = _('Statistics 2 - everyone loves a graph');
	freshports_Start($Title,
					$Title,
					'FreeBSD, index, applications, ports');
?>
	<script src="/javascript/jquery-3.6.0.min.js" defer></script>
	<script src="/javascript/jquery.flot.min.js" defer></script>
<?php
	# version the URL so browsers fetch graphs.js again when it changes
	$graphs_js_version = substr(hash_file('sha1', $_SERVER['DOCUMENT_ROOT'] . '/javascript/graphs.js'), 0, 8);
?>
	<script src="/javascript/graphs.js?v=<?php echo $graphs_js_version; ?>" defer></script>

	<?php echo freshports_MainTable(); ?>

	<tr><td class="content">

	<?php echo freshports_MainContentTable(); ?>

<tr>
	<?php echo freshports_PageBannerText(_('Statistics - everyone loves a graph')); ?>
</tr>

<tr><td>
<P>
<?php echo _('All of these graphs require javascript.  Please select the graph you would like to view from the dropdown.'); ?>
</P>
<P>
<?php printf(_('If you have suggestions for graphs, please submit them via the %s.'), '<a href="' . ISSUES . '">' . _('issues link') . '</a>'); ?>
</P>


<?php
?>

</td></tr>

<tr><td>

<table class="graphs fullwidth borderless">
<tr>
<td class="graph-sidebar">
<?php
	$sql = "select title, label from graphs where json=true order by title";
	$result = pg_query($db, $sql);
    if ($result) {
    	$numrows = pg_num_rows($result);
		if ($numrows) { 
			echo '<select id="graph-choice">';
			for ($i = 0; $i < $numrows; $i++) {
				$myrow = pg_fetch_array ($result, $i);
				echo '<option value="' . $myrow["label"] . '">' . $myrow["title"] . '</option>' . "\n";
			}
			echo '</select>';
		} else {
			echo _("Oh. This is rather embarrassing.  I have no idea how this could have happened. I do hope you will understand.  Please don't tell anyone.  But I don't have any data to show you.  For you see, nobody has bothered to populate the graphs table.");
		}
	}
?>
</td>
</tr>
<tr>
<td>
<div id="title"></div>
<div id="overview"></div>
<table>
<tr>
<td>
<div id="list"></div>
</td>
<td>
<div id="holder"></div>
</td>
</tr>
</table>
</td>
</tr>
</table>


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
