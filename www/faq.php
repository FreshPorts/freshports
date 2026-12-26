<?php
	#
	# $Id: faq.php,v 1.7 2012-07-21 23:23:57 dan Exp $
	#
	# Copyright (c) 1998-2026 Dan Langille
	#

	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/common.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/freshports.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/databaselogin.php');
	require_once($_SERVER['DOCUMENT_ROOT'] . '/../include/getvalues.php');

	$Title = _('Frequently Asked Questions');
	freshports_Start(sprintf(_('FAQ (%s)'), $Title),
					$Title,
					'FreeBSD, index, applications, ports');

	$ServerName = str_replace('freshports', 'FreshPorts', $_SERVER['HTTP_HOST']);

	GLOBAL $FreshPortsName;
	GLOBAL $FreshPortsSlogan;

?>
	<?php echo freshports_MainTable(); ?>

	<tr><td class="content">

	<?php echo freshports_MainContentTable(NOBORDER); ?>


<tr>
	<?php echo freshports_PageBannerTitle(_('FAQ')); ?>
</tr>
<tr><td class="textcontent">

<?php
?>

<P><?php echo _('This page contains the FAQ for FreshPorts. Hopefully the questions are arranged from general to specific. The more you know, the further down you must read to find something you didn\'t already know.'); ?></P>
</td></tr>
<tr id="what">
<?php echo freshports_PageBannerText(_('What is this website about?')); ?>

	<tr><td class="textcontent">
	<?php echo _('This website will help you keep up with the latest releases of your favorite software. When a new version of the software is available, FreshPorts will send you an email telling you about the change.'); ?>
	</td></tr>
<tr id="how">
<?php echo freshports_PageBannerText(_('How do I use this?')); ?>
</tr>

	<tr><td class="textcontent">
	<p>
	<?php echo _('Your primary FreshPorts tool is your <b>watch list</b>. This is the collection of ports which you have selected for FreshPorts to keep track of. You will be emailed when a change is found for one of your watched ports.'); ?>

	<p>
	<?php echo _('You can have more than one watch list. Most people would have one watch list for each machine they administer. I suggest giving the watch list the same name as the machine. Email notifications will contain headers with the list name. You can use that for any filtering you may want to do (e.g. procmail).'); ?>
	</td></tr>
<tr id="definitions">
<?php echo freshports_PageBannerText(_('Some definitions')); ?>
</tr>

	<tr><td class="textcontent">
	<p>
	<?php echo _('You should be familiar with the <a href="https://www.freebsd.org/doc/en_US.ISO8859-1/books/handbook/ports.html">Ports</a> section of <a href="https://www.freebsd.org/doc/en_US.ISO8859-1/books/handbook/index.html">The FreeBSD Handbook</a>. Pay careful attention to the difference between a port and a package.'); ?>

	<h2><?php echo _('Definitions for the hopelessly lazy'); ?></h2>

	<h3 id="port"><?php echo _('What is a port?'); ?></h3>
	<p>
	<?php echo _('If you install the port, the source will be downloaded, patched if necessary, compiled and installed. You will have a chance to set any optional configuration items particular to that port. If the port is dependent upon another port, that port will also be installed. After installing, ports are identical to packages.'); ?>

	<p>
	<?php echo _('It is because of these compile time options that I prefer ports over packages.'); ?>

	<h3 id="package"><?php echo _('What is a package?'); ?></h3>
	<p>
	<?php echo _('A package is a compiled port. It is a binary. When you install the package, you will download a binary and it will be installed.'); ?>

	<p>
	<?php echo _('Packages often lag behind ports. That is usually because it takes time to compile the packages, etc. If you want the latest version, and the package is not available, then you should install the port.'); ?>

	<p>
	<?php echo _('Not all ports can have packages, often because of license restrictions that prevent binary distribution.'); ?>

	<p>
	<?php echo _('The FreeBSD Project provides:'); ?>
	<ul>
	<li><?php
	// TRANSLATORS: %s is the name 'base', shown in italics.
	echo sprintf(_('official packages for FreeBSD (the operating system, sometimes known as %s) in its entirety'), '<em>base</em>'); ?></li>
	<li><?php echo _('packages for a huge number of ports.'); ?></li>
	</ul>

	<p>
	<?php
	// This paragraph can be removed once FreeBSD 14 reaches end of life (issue #609).
	// TRANSLATORS: %1$s is the old repository name 'FreeBSD', %2$s is the name 'pkgbase', %3$s and %4$s are the repository names 'FreeBSD-base' and 'FreeBSD-ports'.
	echo sprintf(_('First, a bit of history. In the past, the repo for the FreeBSD ports tree was traditionally named %1$s. To simplify the names, after %2$s arrived, the new repo was named %3$s and the existing repo was named %4$s.'), '<em>FreeBSD</em>', '<span class="file">pkgbase</span>', '<em>FreeBSD-base</em>', '<em>FreeBSD-ports</em>'); ?>

	<p>
	<?php
	// TRANSLATORS: %1$s is the name 'pkgbase', %2$s is the repository name 'FreeBSD-base', shown in italics.
	echo sprintf(_('If you use %1$s (the base OS, packaged), you should have an additional repo named %2$s.'), '<span class="file">pkgbase</span>', '<em>FreeBSD-base</em>'); ?>

	<p>
	<?php
	// TRANSLATORS: %s is the name 'pkgbase'.
	echo sprintf(_('FreshPorts covers packages of ports, but not %s.'), '<span class="file">pkgbase</span>'); ?>

	</td></tr>
<tr id="watch-modify">
<?php echo freshports_PageBannerText(_('How do I modify my watch list?')); ?>
</tr>

	<tr><td class="textcontent">
	<?php echo _('There are three easy ways to modify your watch list:'); ?>
	<ol>
	<li><?php
	// TRANSLATORS: %1$s is the 'add to watch list' icon, %2$s is the 'remove from watch list' icon.
	echo sprintf(_('Wherever you see a port, you can click on the Add (%1$s) / Remove (%2$s) link as necessary (i.e. one-click watch list maintenance).'), freshports_Watch_Icon_Add(), freshports_Watch_Icon()); ?></li>
	<li><?php echo _('The \'watch list categories\' link provides you with a list of categories. Select the category, and then the ports within that category.'); ?></li>
	<li><?php echo _('Use the \'upload\' link to upload your pkg_info data into your watch list staging area and then into your watch list.'); ?></li>
	</ol>

	<p>
	<?php echo _('One-click watch list maintenance operates only upon your default watch lists. You can set one or more watch lists as being default.'); ?>
	</td></tr>
<tr id="watch-empty">
<?php echo freshports_PageBannerText(_('How do I empty my watch list?')); ?>
</tr>

	<tr><td class="textcontent">
	<?php echo _('Via <a href="/watch-list-maintenance.php">Watch List Maintenance</a>. Select the watch lists you wish to empty, and follow the instructions provided.'); ?>
	</td></tr>
<tr id="unsubscribe">
<?php echo freshports_PageBannerText(_('How do I delete my account?')); ?>
</tr>

	<tr><td class="textcontent">
	<?php echo sprintf(_('Visit %s and click on the <b>Delete my account</b> link. It\'s just below <b>update account</b>.'), '<a href="https://www.freshports.org/customize.php">https://www.freshports.org/customize.php</a>'); ?>
	</td></tr>
<tr id="port-what">
<?php echo freshports_PageBannerText(_('What is a port?')); ?>
</tr>

	<tr><td class="textcontent">
	<?php echo _('A port is a simple easy way to install an application. A port is a collection of files. These files contain the location of the source file, any patches which must be applied, instructions for building the application, and the installation procedure. Removing an installed port is also easy. For full details on how to use ports, please refer to the official port documents in the <a href="https://www.FreeBSD.org/handbook/">FreeBSD Handbook</a>.'); ?>
	</td></tr>
<tr id="ports-origin">
<?php echo freshports_PageBannerText(_('Where do ports come from?')); ?>
</tr>

	<tr><td class="textcontent"><?php echo _('Ports are created by other FreeBSD volunteers, just like you and just like the creators of FreshPorts. The FreshPorts team does not create ports; we just tell you about the latest changes. The FreeBSD Ports team creates, maintains, and upgrades the ports.'); ?>
	</td></tr>
<tr id="port-contact">
<?php echo freshports_PageBannerText(_('Who do I talk to about a port?')); ?>
</tr>

	<tr><td class="textcontent"><?php echo sprintf(_('The official mailing list is %s. More information about all FreeBSD mailing lists can be obtained from <a href="https://www.FreeBSD.org/handbook/eresources.html#eresources-mail">FreeBSD Mailing Lists</a>.'), 'freebsd-ports&#64;freebsd.org'); ?>
	</td></tr>
<tr id="port-get">
<?php echo freshports_PageBannerText(_('How do I get these ports?')); ?>
</tr>

	<tr><td class="textcontent"><?php echo _('For full information on how to obtain the ports which appear on this website, please see <a href="https://www.FreeBSD.org/ports/">FreeBSD Ports</a>. The easiest way to get a port is via <span class="cmd">git</span>. An abbreviated example is:'); ?>

	<blockquote>
	<code class="code">git clone https://git.FreeBSD.org/ports.git /usr/ports</code>
	</blockquote>
	</td></tr>
<tr id="fp-site-update">
<?php echo freshports_PageBannerText(_('How is the website updated?')); ?>
</tr>

	<tr><td class="textcontent">
	<?php
	// TRANSLATORS: %s is a link whose text is 'FreeBSD repository'.
	echo sprintf(_('The source code for the entire FreeBSD operating system and the Ports tree are stored in the official %s. The FreshPorts nodes then use <span class="cmd">git</span> to detect changes and load the new commits into its database.'), '<a href="https://' . DEFAULT_GIT_REPO . '">' . _('FreeBSD repository') . '</a>'); ?>

	<p>
	<?php echo _('In the past, FreshPorts would parse the emails sent out for each commit and then load the information into a database. In theory, it\'s fairly straight forward. In practice, there\'s much more to it than first meets the eye. The website was updated as soon as the message arrived.'); ?>
	</td></tr>
<tr id="rev-number-unknown">
<?php echo freshports_PageBannerText(_('What does unknown mean for a revision number?')); ?>
</tr>

	<tr><td class="textcontent"><?php echo _('It means the data has been converted from an earlier version of the FreshPorts database that did not record this information.'); ?>
	</td></tr>
<tr id="fp-site-link">
<?php echo freshports_PageBannerText(_('Can I link to your site?')); ?>
</tr>

	<tr><td class="textcontent"><?php echo _('Yes, thank you, you can. No need to ask us. Just go ahead and do it. We prefer the name FreshPorts (one word, mixed case). The following HTML is a good place to start:'); ?>

		<blockquote>
		<code class="code">&lt;a href="https://www.freshports.org/"&gt;FreshPorts&lt;/A&gt;</code>
		</blockquote>

		<P><?php echo _('Here is a banner which you are free to use to link to this site:'); ?></P>

		<P class="fp-banner">
		<img src="images/freshports-banner.gif" alt="<?php echo "$FreshPortsName -- $FreshPortsSlogan"; ?>" title="<?php echo "$FreshPortsName -- $FreshPortsSlogan"; ?>" width="468" height="60">
		</P>

		<?php echo _('Here is the HTML for that graphic.'); ?>

		<blockquote>
		<code class="code">&lt;img src="images/freshports-banner.gif" alt="<?php echo "$FreshPortsName -- $FreshPortsSlogan"; ?>" title="<?php echo "$FreshPortsName -- $FreshPortsSlogan"; ?>" width="468" height="60"&gt;</code>
		</blockquote>


		<P><?php echo _('Please save this graphic on your website.'); ?></P>
	</td></tr>
<tr id="symbols">
<?php echo freshports_PageBannerText(_('What do these symbols mean?')); ?>
</tr>

	<tr><td class="textcontent">
	<?php echo _('There are a few symbols you will see in this website.'); ?>

	<P id="home"><?php echo freshports_Homepage_Icon(); ?>
		<?php echo sprintf(_('Homepage: a link to the Project Page / home page for this port. A port can have more <a href="https://github.com/FreshPorts/freshports/issues/434">than one homepage</a>. While I personally think the <a href="https://docs.freebsd.org/en/books/porters-handbook/makefiles/#makefile-www">documentation</a> does not specifically allow for this, I think it arose when <a href="https://cgit.freebsd.org/ports/commit/?id=b7f05445c00f2625aa19b4154ebcbce5ed2daa52">WWW was moved</a> from %1$s to %2$s.'), '<span class="file">pkg-descr</span>', '<span class="file">Makefile</span>'); ?></P>

	<P id="fallout"><?php echo freshports_Fallout_Icon(); ?>
		<?php echo _('Fallout: a link to search the <a href="https://lists.freebsd.org/archives/freebsd-pkg-fallout/">freebsd-pkg-fallout archives</a>. If the resulting fallout list is empty: the port may have been skipped due to fallout of a related port.'); ?></P>

	<P id="repology"><?php echo freshports_Repology_Icon(); ?>
		<?php echo _('Repology: a link to search the Repology packaging hub for this port.'); ?></P>

	<P id="bugs-find"><?php echo freshports_Bugs_Find_Icon(); ?>
		<?php echo _('Find Bugs: a link to search for open Problem Reports (issues/bugs) for this port.'); ?>
		<?php echo sprintf(_('This search needs a Bugzilla account; see <a href="%s">Why does Find Bugs say an account is required?</a>'), '#bugzilla-account'); ?></P>

	<P id="bugs-add"><?php echo freshports_Bugs_Report_Icon(); ?>
		<?php echo _('New Bug: a link to open a new Problem Report (issue/bug) for this port.'); ?></P>

	<P id="new"><?php echo freshports_New_Icon(); ?>
		<?php echo _('New: This port has been recently added. A port is marked as new for 10 days.'); ?></P>

	<P id="forbidden"><?php echo freshports_Forbidden_Icon(); ?>
		<?php echo sprintf(_('Forbidden: The port is marked as forbidden. If you view the port details, you will see why. Most often, it is because of a security exploit. Packages for a forbidden port are not built by the package cluster. Therefore, %s will not work.'), '<code>pkg install</code>'); ?></P>

	<P id="broken"><?php echo freshports_Broken_Icon(); ?>
		<?php echo sprintf(_('Broken: The port is marked as broken. Perhaps it won\'t compile. Maybe it doesn\'t work under FreeBSD right now. If you view the port details, you will see the reason why. Packages for a broken port are not built by the package cluster. Therefore, %s will not work.'), '<code>pkg install</code>'); ?></P>

	<P id="deprecated"><?php echo freshports_Deprecated_Icon(); ?>
		<?php echo _('Deprecated: The port is marked as deprecated. Perhaps it has exceeded its lifetime or is obsolete.'); ?></P>

	<P id="expiration"><?php echo freshports_Expiration_Icon(); ?>
		<?php echo _('Expiration Date: The port has an expiration date. A port may be removed from the tree after this date. Often added in conjunction with Deprecated.'); ?></P>

	<P id="expired"><?php echo freshports_Expired_Icon(); ?>
		<?php echo _('Expired: The port has passed the expiration date. A port may be removed from the tree after this date. Often added in conjunction with Deprecated.'); ?></P>

	<P id="ignore"><?php echo freshports_Ignore_Icon(); ?>
		<?php echo sprintf(_('Ignore: The port is marked as ignore. It probably does not build. Packages for an ignored port are not built by the package cluster. Therefore, %s will not work.'), '<code>pkg install</code>'); ?></P>

	<P id="files"><?php echo freshports_Files_Icon(); ?>
		<?php echo _('Files: If you click on this graphic, you will be taken to the list of files touched by the commit in question.'); ?></P>

	<P id="refresh"><?php echo freshports_Refresh_Icon(); ?>
		<?php echo _('Refresh: The system is in the process of refreshing that port by inspecting the ports tree. You should rarely see this.'); ?></P>
		<p><?php echo _('If you do see one, chances are that the port contains an error that prevents make(1) from running. For example:'); ?>

<blockquote><code class="code">
$ make -V PORTVERSION<br>
"Makefile", line 271: 1 open conditional<br>
make: fatal errors encountered -- cannot continue
</code></blockquote>

		<p>
		<?php echo _('In such circumstances, the port committer is notified (if they have opted in to the FreshPorts Sanity Check Report) and they should fix the problem as soon as possible. Once you see a more recent commit without a refresh icon, then the problem has been fixed. The refresh icons will go away after FreshPorts has dealt with the old commits. This may take a few hours.'); ?></p>

	<P id="deleted"><?php echo freshports_Deleted_Icon(); ?>
		<?php echo _('Deleted: This port has been removed from the ports tree.'); ?></P>

	<P id="mail"><?php echo freshports_Mail_Icon(); ?>
		<?php echo _('These icons are for older commits. At one time, FreshPorts parsed emails. This icon will appear alongside commits before the repo moved from <span class="cmd">subversion</span> to <span class="cmd">git</span>. They appear along side the commit message in the commit history. This link will take you to the original message in the FreeBSD mailing list archives. Note that it can take a few minutes for the message to appear in the archives. This link will not appear for commit messages before 3 March 2002 (which is the date FreshPorts started to store the message-id).'); ?></P>

	<P id="commit"><?php echo freshports_Commit_Icon(); ?>
		<?php echo _('FreshPorts commit message: This will take you to the FreshPorts commit message and allow you to see all other ports which were affected by this commit. This link will not appear for commit messages before 3 March 2002 (which is the date FreshPorts started to store the message-id).'); ?>
        <br>
        <br>
        <?php echo _('NOTE: This link has been made redundant by recent advances in the Files link. See next icon.'); ?>
        </P>

	<P id="watch"><?php echo freshports_Watch_Icon(); ?>
		<?php echo _('Item is on one of your default watch lists: This port is on one of your default watch lists. Click this icon to remove the port from your default watch lists. This icon appears only if you are logged in.'); ?></P>

	<P id="watch-add"><?php echo freshports_Watch_Icon_Add(); ?>
		<?php echo _('Add item to your default watch lists: This port is not on any of your default watch lists. Click this icon to add the port to your default watch lists. This icon appears only if you are logged in.'); ?></P>

	<P id="encodingerrors"><?php echo freshports_Encoding_Errors(); ?>
		<?php echo _('Encoding Errors (some characters in this commit were removed): Some characters in this commit could not be stored, so FreshPorts removed them. The commit message, a name or a file name shown here may differ slightly from the original. For git commits, these are control characters, such as Ctrl-Z from pasted terminal output. For older CVS commits, they were characters lost when the commit email was converted.'); ?></P>

	<P id="watchlistcount"><?php echo freshports_WatchListCount_Icon(); ?>
		<?php echo _('Watch List Count (WLC): This is the number of watch lists which are watching this port. This might give you an idea of the popularity of the port.'); ?></P>

	<P id="git"><?php echo freshports_Git_Icon(); ?>
		<?php echo _('Git Repository: This link will take you to the Git Repository entry for this version of the file.'); ?></P>

	<P id="svn"><?php echo freshports_Subversion_Icon(); ?>
		<?php echo _('SVN Repository: This link will take you to the Subversion Repository entry for this version of the file.'); ?></P>

	<P id="cvs"><?php echo freshports_CVS_Icon(); ?>
		<?php echo _('CVS Repository: Deprecated, and historical. Probably does not appear much any more. This link will take you to the CVS Repository entry for this version of the file. This is for much older commits.'); ?></P>

	<P id="vuxml"><?php echo freshports_VuXML_Icon(); ?>
		<?php echo _('<a href="https://www.vuxml.org/freebsd/">VuXML</a> vulnerability. Click icon for details.'); ?></P>

	<P id="vuxml-past"><?php echo freshports_VuXML_Icon_Faded(); ?>
		<?php echo _('A past <a href="https://www.vuxml.org/freebsd/">VuXML</a> vulnerability. Click icon for details. NOTE: A feature of security/vuxml is it names the packages which a given vuln affects. If the port changes its package name, past vulnerabilities won\'t show up in FreshPorts. That\'s because FreshPorts does not store historical package names.'); ?></P>

	<P id="restricted"><?php echo freshports_Restricted_Icon(); ?>
		<?php echo _('This port has some restrictions on it.'); ?></P>

	<P id="no_cdrom"><?php echo freshports_No_CDROM_Icon(); ?>
		<?php echo _('This port has some restrictions with respect to being included on a CD-ROM.'); ?></P>

	<P id="is_interactive"><?php echo freshports_Is_Interactive_Icon(); ?>
		<?php echo _('This port will require interaction during installation.'); ?></P>

	<P id="depends"><?php echo freshports_Search_Icon(); ?>
		<?php echo _('Dependency Search: Action depends on context. Click on this icon to search for ports depending on the current port, ports maintained by the current maintainer, or other commits by the current committer.'); ?></P>

	<P id="revision"><?php echo freshports_Revision_Icon(); ?>
		<?php echo _('Revision details. Click on the Files icon in the commit history and you\'ll see what files in this port were touched by this commit. Click on the Revision details to view the revision of the file associated with this commit.'); ?></P>

	<P id="annotate"><?php echo freshports_Annotate_Icon(); ?>
		<?php echo _('Annotate: If you click on this graphic, you will be taken to a view of the file in question, with a listing of the commits that last changed each line.'); ?></P>

	<P id="diff"><?php echo freshports_Diff_Icon(); ?>
		<?php echo _('Diff. Click on the Files icon in the commit history and you\'ll see what files in this port were touched by this commit. Click on the Diff icon to view the diff between this revision of the file and the previous revision.'); ?></P>

	<P id="sanity-failure"><?php echo freshports_SanityTestFailure_Icon(); ?>
		<?php echo _('Sanity Test Failures. The maintainers and committers are good. But sometimes a mistake slips through. This records the mistake to make it easier for others to correct it if it goes unnoticed. If you see this icon next to a commit, it failed a Sanity Test.'); ?></P>

	<P id="commit-flagged"><?php echo freshports_Commit_Flagged_Icon(); ?>
		<?php echo _('Flagged Commit. This commit is on your list of flagged commits. Why would you flag a commit? Perhaps you want to review that commit. Perhaps you want to MFC it later. Click on this icon to remove the commit from your flag list.'); ?></P>

	<P id="commit-unflagged"><?php echo freshports_Commit_Flagged_Not_Icon(); ?>
		<?php echo _('Click on this icon to add the commit to your flagged list.'); ?></P>

	<P id="ascending"><?php echo freshports_Ascending_Icon(); echo freshports_Descending_Icon(); ?>
		<?php echo _('Ascending / Descending: These icons appear on particular tables and allow changing the order rows are sorted by.'); ?></P>

	</td></tr>
<tr id="bookmarks-old">
<?php echo freshports_PageBannerText(_('Why don\'t my old bookmarks work?')); ?>
</tr>

	<tr><td class="textcontent">
	<P>
	<?php echo sprintf(_('Many things changed between FP1 and FP2. The most major change was in the underlying database schema. Not only did we move from <a href="https://www.mysql.org/">mySQL</a> to <a href="https://www.postgresql.org/">PostgreSQL</a>, we made major changes to the tables and the way in which the ports are stored in the database. As a result of these changes, many internal IDs and values are no longer valid. Therefore, URLs such as %s no longer work.'), '<code class="code">/port-description.php3?port=1234</code>'); ?>
	</P>
	<P>
	<?php echo _('If it is any consolation, the new URLs are transparent and permanent. They are of the form &lt;category&gt;/&lt;port&gt;.'); ?>
	</P>
	</td></tr>
<tr id="feeds">
<?php echo freshports_PageBannerText(_('Do you have any news feeds?')); ?>
</tr>

	<tr><td class="textcontent">
	<P>
	<?php echo _('Yes. Read <a href="/backend/newsfeeds.php">all about it</a>!'); ?>

	</td></tr>
<tr id="fp-site-mainpage">
<?php echo freshports_PageBannerText(_('Can the main page load any faster?')); ?>
</tr>

	<tr><td class="textcontent">
	<P>
<?php
// TRANSLATORS: %s is a link to the FreshPorts home page URL.
echo sprintf(_('%s is the main page of this website. It contains a lot of information. You can trim this information by using parameters.'), '<a href="https://' . $ServerName . '/">https://' . $ServerName . '/</a>'); ?>

<p>
<?php echo sprintf(_('Try this URL: %s'), '<a href="https://' . $ServerName . '/index.php?num=30&amp;days=0">https://' . $ServerName . '/index.php?num=30&amp;days=0</a>'); ?>

<ul>
<li>
<?php echo _('<b>num</b> - number of ports to show (regardless of commits so the last commit may not list fully). The valid values are 10..100.'); ?>

<li>
<?php echo _('<b>days</b> - number of summary days (in the right hand column) to display. The valid values are 0..9.'); ?>

<li>
<?php echo _('<b>dailysummary</b> - similar to days, but displays a summary of the days instead of a link to a page of commits for that day.'); ?>
</ul>

<?php echo _('Here are a few examples:'); ?>
<blockquote>
<table class="bordered">
<tr>
<td><b><?php echo _('Description'); ?></b></td>
<td><b><?php echo _('URL'); ?></b></td>
</tr>
<tr>
<td><?php echo _('The last ten ports'); ?></td>
<td><a href="https://<?php echo $ServerName ?>/index.php?num=10">https://<?php echo $ServerName ?>/index.php?<b>num=10</b></a></td>
</tr>
<tr>
<td><?php echo _('Same as above, but show only two days of previous commits'); ?></td>
<td><a href="https://<?php echo $ServerName ?>/index.php?num=10&amp;days=2">https://<?php echo $ServerName ?>/index.php?num=10&amp;<b>days=2</b></a></td>
</tr>
<tr>
<td><?php echo _('Same as above, but show summaries instead of a link to another page'); ?></td>
<td><a href="https://<?php echo $ServerName ?>/index.php?num=10&amp;dailysummary=2">https://<?php echo $ServerName ?>/index.php?num=10&amp;<b>dailysummary=2</b></a></td>
</tr>
</table>
</blockquote>
<P>
<?php echo _('<b>NOTE:</b> Effective 13 November 2003, these parameters are no longer available.'); ?>
</P>
</td></tr>
<tr id="commits-day">
<?php echo freshports_PageBannerText(_('How can I view the commits for a particular day?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
	<?php echo sprintf(_('Yes, you can. %s displays all the commits for today (relative to the current server time).'), '<a href="https://' . $ServerName . '/date.php">https://' . $ServerName . '/date.php</a>'); ?>

	<p>
	<?php echo sprintf(_('You can also pass a parameter and view the commits for a given day. For example, %s will show all the commits for 19 November 2002'), '<a href="https://' . $ServerName . '/date.php?date=2002/11/19">https://' . $ServerName . '/date.php?date=2002/11/19</a>'); ?>

	<p>
	<?php echo _('The date should be of the format YYYY/MM/DD but I\'m sure different formats will work. If the code has trouble figuring out what date you mean, it will guess and let you know it adjusted the date.'); ?>
	</td></tr>
<tr id="watch-issue-add">
<?php echo freshports_PageBannerText(_('Why can\'t I add a port to my watch list?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
	<?php
	// TRANSLATORS: %1$s is the 'add to watch list' icon, %2$s is the 'on your watch list' icon.
	echo sprintf(_('You have clicked on the %1$s icon and it doesn\'t change to a %2$s. Yes, I\'ve had that happen too. What you need to do is check your <a href="/watch-list-maintenance.php">watch list settings</a>. You have probably selected "default watch list[s]" when you don\'t have any default watch list[s] set. To mark a watch list as a default, select it in the list, then click on the Set Default button.'), freshports_Watch_Icon_Add(), freshports_Watch_Icon()); ?>

	<p>
	<?php
	// TRANSLATORS: %1$s is the 'on your watch list' icon, %2$s is the 'add to watch list' icon.
	echo sprintf(_('NOTE: The %1$s will only appear beside a port that is on one of your default watch lists. If the port is on one of your non-default watch list, the %2$s icon will appear instead. If you do not see what you expect, try setting the default watch lists in your <a href="/watch-list-maintenance.php">watch list settings</a>.'), freshports_Watch_Icon(), freshports_Watch_Icon_Add()); ?>
	</td></tr>
<tr id="watch-issue-appearance">
<?php echo freshports_PageBannerText(_('Why doesn\'t this port appear on my watch list?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
   <?php echo _('Please refer to the above question.'); ?>
   </td></tr>
<tr id="portmoves">
<?php echo freshports_PageBannerText(_('What are Port Moves?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
	<?php echo sprintf(_('Some ports (for example <a href="/net/">net</a>/<a href="/net/gift/">gift</a>) will have a section titled "Port Moves". FreshPorts obtains information about ports from the commits to the %s.'), '<a href="https://' . DEFAULT_GIT_REPO . '">' . _('repository') . '</a>'); ?>

	<p> <?php echo _('With <span class="cmd">subversion</span>, there could be a manual change to the repository, not creating a commit email. Such moves were often referred to as a <i>repo-copy</i>, and might have moved a port from one category to another. Such a change was done to ensure the port history is retained.'); ?>

	<p><?php echo _('With <span class="cmd">git</span>, <i>repo-copies</i> do not occur; the changes are accomplished via commits.'); ?>

	<p>
	<?php echo _('Such moves/commits are documented in <a href="/MOVED">/usr/ports/MOVED</a>. FreshPorts parses this file and records these changes in its database.'); ?>

	<p>
	<?php echo _('This new feature was added on 31 December 2003.'); ?>

	</td></tr>
<tr id="updating">
<?php echo freshports_PageBannerText(_('What is /usr/ports/UPDATING?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
<?php echo sprintf(_('%1$s is similar to %2$s, but for ports, not for the source tree.'), '<code class="code">/usr/ports/UPDATING</code>', '<code class="code">/usr/src/UPDATING</code>'); ?>

<p>
<?php echo _('FreshPorts parses this file and attempts to relate the entries to any ports it can find. Such relations are not always possible. We do the best we can. The <a href="/net/openldap22-client/">net/openldap22-client</a> port is a good example of what to expect.'); ?>

	</td></tr>
<tr id="master-slave">
<?php echo freshports_PageBannerText(_('What are Master/Slave ports?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
	<?php echo sprintf(_('Some ports are so similar to another port that it makes sense to maintain just one port and specify the differences in the other port. This is slightly similar to the way %1$s is related to %2$s.'), '<code class="code">/etc/defaults/rc.conf</code>', '<code class="code">/etc/rc.conf</code>'); ?>

	<p>
	<?php echo _('A good example is <a href="/www/">www</a>/<a href="/www/mod_php4">mod_php4</a>. You can see that the <b>master port</b> for that is <a href="/lang/">lang</a>/<a href="/lang/php4/">php4</a>. Conversely, <a href="/lang/">lang</a>/<a href="/lang/php4/">php4</a> lists several <b>slave ports</b>.'); ?>

	<p>
	<?php echo _('The ability to add this feature is because of this patch:'); ?>

<blockquote><pre class="code">
--- bsd.port.mk	10 Jun 2004 07:30:19 -0000	1.491
+++ bsd.port.mk	22 Jun 2004 13:48:33 -0000
@@ -913,6 +913,16 @@
 
 MASTERDIR?=	${.CURDIR}
 
+# Try to determine if we are a slave port.  These variables are used by
+# FreshPorts and portsmon, but not yet by the ports framework itself.
+.if ${MASTERDIR} != ${.CURDIR}
+IS_SLAVE_PORT?=	yes
+MASTERPORT?=	${MASTERDIR:C/[^\/]+\/\.\.\///:C/[^\/]+\/\.\.\///:C/^.*\/([^\/]+\/[^\/]+)$/\\1/}
+.else
+IS_SLAVE_PORT?=	no
+MASTERPORT?=
+.endif
+
 # If they exist, include Makefile.inc, then architecture/operating
 # system specific Makefiles, then local Makefile.local.
 
</pre></blockquote>

	<p>
	<?php echo _('The FreeBSD tree has no defined method for handling master/slave ports. It is because of this that FreshPorts never attempted to refresh slave ports when a master port was updated. Now that we have a mostly-reliable method, all slave ports are refreshed when the master port is updated.'); ?>

	<p>
	<?php echo _('This method works for all but 40 ports which are involved in a master/slave relationship. It is hoped that those 40 are fixed soon. It is also hoped that the above patch is committed to the tree.'); ?>

	</td></tr>
<tr id="toadd">
<?php echo freshports_PageBannerText(_('What is this "to add the package" stuff?')); ?>
</tr>

	<tr><td class="textcontent">
	<P>
	<?php echo _('Included within the port description is the instruction for adding the package. This information can be important when the package name does not match the port name. A good example is <a href="/x11/">x11</a>/<a href="/x11/XFree86-4-clients/">XFree86-4-clients</a>. The command to add this package is:'); ?>

<blockquote><code class="code">
pkg install XFree86-clients
</code></blockquote>

	<p>
	<?php echo _('This normally isn\'t a problem, but for the 1900 or so ports which are different, this information is very useful.'); ?>

	<p>
	<?php echo sprintf(_('If the %1$s information does not appear, you\'ll be told why there is no package. This is controlled by the %2$s variable in the port\'s Makefile.'), '<code class="code">pkg install</code>', '<code class="code">NO_PACKAGE</code>'); ?>

	<p>
	<?php echo sprintf(_('Broken, ignored, and forbidden ports are not built by the package cluster. Therefore, there is no package for %s to use.'), '<code>pkg install</code>'); ?>
	</td></tr>
<tr id="fp-search-get">
<?php echo freshports_PageBannerText(_('Why does the search page use GET and not POST?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
<?php echo sprintf(_('If you visit the <a href="/search.php">search</a> page, and you run a search, you\'ll find that the URL becomes very long. For example, %s.'), '<a href="/search.php?query=bacula&amp;search=go&amp;num=10&amp;stype=name&amp;method=match&amp;deleted=excludedeleted&amp;start=1&amp;casesensitivity=caseinsensitive">' . _('this really long link') . '</a>'); ?>
<p>
<?php echo _('Long URLs occur like that because the search form uses a GET. A long URL would not occur if it was using a POST. The long URLs are useful because they allow you to bookmark your favorite search. That is why a GET is used instead of a POST.'); ?>

<p>
<?php echo _('It also makes it easier to <a href="https://validator.w3.org/">validate the HTML</a> if you can provide a URL that exercises all the options that require testing.'); ?>
	</td></tr>
<tr id="searchfields">
<?php echo freshports_PageBannerText(_('What are all those fields I can search on?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
	<?php echo _('For those familiar with the FreeBSD ports structure, the following fields indicate their origin:'); ?>
   </P>

<table class="borderless">
<tr><td><b><?php echo _('Field'); ?></b></td><td><b><?php echo _('Origin'); ?></b></td></tr>
<tr><td><?php echo _('Port Name'); ?></td><td><code class="code">PORTNAME</code></td></tr>
<tr><td><?php echo _('Package Name'); ?></td><td><code class="code">PKGNAME</code></td></tr>
<tr><td><?php echo _('Latest Link'); ?></td><td><code class="code">PKGNAME</code></td></tr>
<tr><td><?php echo _('Maintainer'); ?></td><td><code class="code">MAINTAINER</code></td></tr>
<tr><td><?php echo _('Short Description'); ?></td><td><code class="code">COMMENT</code></td></tr>
<tr><td><?php echo _('Long Description'); ?></td><td><code class="code">pkg-descr<sup>1</sup></code></td></tr>
<tr><td><?php echo _('Depends Build'); ?></td><td><code class="code">BUILD_DEPENDS</code></td></tr>
<tr><td><?php echo _('Depends Lib'); ?></td><td><code class="code">LIB_DEPENDS</code></td></tr>
<tr><td><?php echo _('Depends Run'); ?></td><td><code class="code">RUN_DEPENDS</code></td></tr>
<tr><td><?php echo _('Message ID'); ?></td><td><?php echo _('The message id in the original commit email'); ?></td></tr>
<tr><td>ONLY_FOR_ARCHS</td><td><?php echo sprintf(_('output from %s'), '`make -V ONLY_FOR_ARCHS`'); ?></td></tr>
<tr><td>NOT_FOR_ARCHS</td><td><?php echo sprintf(_('output from %s'), '`make -V NOT_FOR_ARCHS`'); ?></td></tr>
</table>

	<?php echo sprintf(_('For all of the above origins, you can obtain the value using %s. For example:'), '<a href="https://www.freebsd.org/cgi/man.cgi?query=make&amp;apropos=0&amp;sektion=0&amp;manpath=FreeBSD+5.3-RELEASE+and+Ports&amp;format=html"><code class="code">make</code></a>'); ?>

<blockquote><code class="code">
$ cd /usr/ports/sysutils/bacula/<br>
$ make -V PORTNAME<br>
bacula<br>
$
</code></blockquote>

<sup>1</sup> <?php echo sprintf(_('This value is obtained from a file in the port directory. For example %s.'), '<code class="code">/usr/ports/sysutils/bacula/pkg-descr</code>'); ?>
	</td></tr>
<tr id="people-watch">
<?php echo freshports_PageBannerText(_('Where did this "People watching this port, also watch" feature come from?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
<?php echo _('Like many FreshPorts features, this idea came from someone else. Florent Thoumie mentioned something about extending the ports system to include recommendations from maintainers/committers. Such a feature would allow a committer/maintainer to suggest, for example, that if you install Firefox, that you also install linuxflashplugin.'); ?>

<p>
<?php echo _('It was from this concept that I came up with "People watching this port...". This information is obtained by:'); ?>
<ol>
<li><?php echo _('FreshPorts takes the port you are looking at'); ?>
<li><?php echo _('It finds all the watch lists that this port appears on'); ?>
<li><?php echo _('It finds the top 5 most popular ports on those lists'); ?>
<li><?php echo _('FreshPorts shows you the results'); ?>
</ol>

<p>
<?php echo _('All of this takes about 55ms.'); ?>
	</td></tr>
<tr id="master-updated">
<?php echo freshports_PageBannerText(_('What do you mean, the master port has been updated?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
<?php echo _('For some slave ports, you may see a message like this, just above the <b>Commit History</b>:'); ?>

<blockquote>
<?php echo _('NOTE: This slave port may no longer be vulnerable to issues shown below because the master port has been updated.'); ?>
</blockquote>

<p>
<?php echo _('Slave ports can be updated with a commit against the master port. A commit against the master port will affect any slave ports. If a <a href="https://www.vuxml.org/freebsd/">VuXML</a> vulnerability has been recorded against a slave port, any fix would be applied to the master port. However, the commit to the master port would not appear under the slave port, thereby giving a false impression that the slave port was still vulnerable.'); ?>

<p>
<?php echo _('The above notice serves as a reminder that the slave port may no longer be vulnerable.'); ?>
	</td></tr>
<tr id="determine-master">
<?php echo freshports_PageBannerText(_('How does FreshPorts determine the master sites?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
<?php echo _('Each port displays the master sites from which its distfiles can be downloaded. This information is obtained from "make master-sites-all". However, this is not the only list of master sites that a port knows about. Edwin Groothuis explains it in this <a href="https://docs.freebsd.org/cgi/mid.cgi?20041219204057.GE63708">email</a>.'); ?>

<p>
<?php echo _('In short, FreshPorts displays the list of master sites that should contain all the distfiles. That is why we use that value, and not one of the other options.'); ?>
	</td></tr>
<tr id="mailto-clear">
<?php echo freshports_PageBannerText(_('Why don\'t you obscure email addresses?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
<?php echo _('FreshPorts used to obscure email addresses, but we don\'t any more. We realised that every email address on FreshPorts is already somewhere else first. For example:'); ?>

<ul>
<li><?php echo _('www/ports pages'); ?>
<li>portsmon
<li><?php echo _('fenner\'s output'); ?>
<li>GNATS
<li><?php echo _('cvsweb (now deprecated)'); ?>
<li><?php echo _('<span class="cmd">subversion</span> (still online, but replaced by <span class="cmd">git</span>)'); ?>
<li><span class="cmd">git</span>
</ul>

<p>
<?php echo _('In short, it doesn\'t make sense to obscure that which is freely available elsewhere.'); ?>
</p>

<p>
<?php echo _('Similarly, we do not entertain requests to remove information from our website. We only report upon what exists elsewhere.'); ?>
	</td></tr>


<tr id="portversion-differ">
<?php echo freshports_PageBannerText(_('Why does the PORTVERSION at the top of page differ from that of the first commit?')); ?>
</tr>

   <tr><td class="textcontent">
   <P>
   <?php echo _('This question refers to a port page.'); ?>

<p>
<?php echo _('This situation usually occurs with MASTER/SLAVE ports. The Master port is updated with a new REVISION. No commit is done against the Slave port. FreshPorts knows to refresh the Slave port when its Master port is updated. This refresh updates the PORTVERSION at the top of the page. This update reflects the REVISION you would get if you were to install the Slave port now that the Master has been upgraded.'); ?>
	</td></tr>

<tr id="updates">
<?php echo freshports_PageBannerText(_('What do New versions and Revisions count on a port page?')); ?>
</tr>

   <tr><td class="textcontent">
   <p>
   <?php echo _('They tell you how often the port changes. For example:'); ?>

<blockquote><code class="code">
New versions: 22 in the past two years, about one every 33 days<br>
Revisions: 9 in the past two years, about one every 81 days
</code></blockquote>

<ul>
<li><?php echo sprintf(_('New versions: commits to the port which changed %s. This is usually a new release of the software. For example, going from 1.99.1 to 1.100.1.'), '<code>PORTVERSION</code>'); ?></li>
<li><?php echo sprintf(_('Revisions: commits to the port which changed %1$s or %2$s, but not the version. The software is the same release, but the package needs to be rebuilt. For example, going from 1.99.1 to 1.99.1_1.'), '<code>PORTREVISION</code>', '<code>PORTEPOCH</code>'); ?></li>
</ul>

<p>
<?php echo _('A commit is never counted in both. These are not counted at all:'); ?>

<ul>
<li><?php echo _('Commits which change neither, such as fixing a typo or changing the maintainer.'); ?></li>
<li><?php echo sprintf(_('Rebuilds of the package because a dependency changed, when nobody committed to the port itself. When a committer increases %s because of a dependency, that is counted as a revision.'), '<code>PORTREVISION</code>'); ?></li>
<li><?php echo sprintf(_('For a <a href="%s">slave port</a>, changes made only to its master port.'), '#master-slave'); ?></li>
</ul>

<p>
<?php echo _('The number of days is an average. Changes often come in bursts, so do not expect them to be evenly spaced. For a port added in the past two years, the average starts from the day it was added.'); ?>

<p>
<?php echo _('The lines do not appear for deleted ports or on quarterly branches. For a port added in the past two years, a line appears only once there is something to count.'); ?>
	</td></tr>
<tr id="anchors">
<?php echo freshports_PageBannerText(_('What HTML anchors exist?')); ?>
</tr>

   <tr><td class="textcontent">
   <p><?php echo _('Anchors in port pages include:'); ?> </p>

<ul>
	<li>description</li>
	<li>man</li>
	<li>add</li>
	<li>flavors</li>
	<li>distinfo</li>
	<li>packages</li>
	<li>masterport</li>
	<li>slaveports</li>
	<li>pkg-plist</li>
	<li>dependencies</li>
	<li>requiredbuild</li>
	<li>requiredtest</li>
	<li>requiredrun</li>
	<li>requiredlib</li>
	<li>requiredfetch</li>
	<li>requiredpatch</li>
	<li>requiredextract</li>
	<li>requiredby</li>
	<li>requiredforBuildAndRun</li>
	<li>requiredforBuild</li>
	<li>requiredforExtract</li>
	<li>requiredforFetch</li>
	<li>requiredforLibraries</li>
	<li>requiredforPatch</li>
	<li>requiredforRun</li>
	<li>requiredforTest</li>
	<li>conflicts</li>
	<li>config</li>
	<li>options</li>
	<li>uses</li>
	<li>sites</li>
	<li>message</li>
	<li>updating</li>
	<li>history</li>
</ul>

<p>
	<?php echo _('Anchors make it easier to link to sections within pages.'); ?>
</p>
<p>
	<?php echo sprintf(_('For example, this link – note the %s at its tail – takes you to the commit history for security/acme.sh:'), '<code class="code">#history</code>'); ?>
</p>

<blockquote><a href="/security/acme.sh/#history">security/acme.sh/#history</a></blockquote>

<p>
	<?php echo sprintf(_('Each of these sections has a %s link beside its heading. Click it, or copy it, to get a link to that section.'), '<code class="code">#</code>'); ?>
</p>
<p>
	<?php echo _('Enjoy. We can add more anchors upon request.'); ?>
</p>

<tr id="packages">
<?php echo freshports_PageBannerText(_('Can I get alerts for new packages?')); ?>
</tr>

   <tr><td class="textcontent">
   <p><?php echo _('Yes, yes, you can.'); ?></p>

   <p><?php echo _('Not only can FreshPorts email you when one of your watched ports is updated, it can also email you when the package is ready to install.'); ?></p>

   <p><?php echo _('FreshPorts polls the available FreeBSD repo builds on an hourly basis. It uses that information to display the packages available under various ABI (e.g. FreeBSD:14:amd64). NOTE: we do not display packages for the quarterly branch on the latest CURRENT of FreeBSD. Packages are not built for that ABI/package set combination. FreshPorts knows which major version is CURRENT from the list of supported FreeBSD releases.'); ?>

   <p><?php echo _('To get new package notifications, follow these steps:'); ?>

   <ol>
   <li><?php echo _('Click on <a href="/report-subscriptions.php">Report Subscriptions</a>, under <i>Watch Lists</i> in the right hand column'); ?></li>
   <li><?php echo _('Check the <i>New Package Notification</i> box'); ?></li>
   <li><?php echo _('click on Update'); ?></li>
   <li><?php echo _('Again under <i>Watch Lists</i>, this time, click on <a href="/report-package-notifications.php">ABI Package Subscriptions</a> to select the ABI for which you want to receive notifications'); ?></li>
   <li><?php echo _('On this page, select one or more items from each of the first three boxes:'); ?>
     <ol>
     <li><?php echo _('watch lists (first box)'); ?></li>
     <li><?php echo _('ABI (second box)'); ?></li>
     <li><?php echo _('one or both of quarterly and latest (third box)'); ?></li>
     </ol>
     <?php echo _('and click on <i>Add</i>'); ?>
   </li>
   </ol>

  <p> <?php echo _('When the next updates arrive, you\'ll get an email.'); ?>
   </td></tr>

<tr id="abi">
<?php echo freshports_PageBannerText(_('Why is a particular ABI not listed at FreshPorts?')); ?>
</tr>

   <tr><td class="textcontent">
   <p><?php echo sprintf(_('FreshPorts covers the ABIs published at %s.'), '<a href="https://pkg.freebsd.org/index.html">https://pkg.freebsd.org/index.html</a>'); ?></p>

   <p><?php echo _('In general, the FreeBSD Project does not build quarterly branches for whatever branch is CURRENT.'); ?></p>

   <p><?php echo _('Some ABIs on that page are marked <i>(only pkgbase is updated)</i>. Only the base system is built for them, not the ports tree, so there are no packages for FreshPorts to show. Those ABIs are skipped.'); ?></p>

   <p><?php echo sprintf(_('At the time of writing (%s), the code to extract those ABIs and the current ABI list was:'), '2026-10-11'); ?></p>
   <pre>
#!/bin/sh

# ABI marked "(only pkgbase is updated)" have no ports packages (no latest/quarterly),
# so exclude them - e.g. FreeBSD:15:riscv64

fetch -qo - https://pkg.freebsd.org/index.html | \
  grep FreeBSD: | grep -v 'only pkgbase is updated' | sed -e 's@.*\(FreeBSD:[^ &lt;]*\).*@\1@' | sort
</pre>
   <pre>
FreeBSD:13:aarch64
FreeBSD:13:amd64
FreeBSD:14:aarch64
FreeBSD:14:amd64
FreeBSD:14:armv6
FreeBSD:14:armv7
FreeBSD:14:i386
FreeBSD:15:aarch64
FreeBSD:15:amd64
FreeBSD:15:armv7
FreeBSD:16:aarch64
FreeBSD:16:amd64
FreeBSD:16:armv7
</pre>
   </td></tr>

<tr id="bugzilla-account">
<?php echo freshports_PageBannerText(_('Why does Find Bugs say an account is required?')); ?>
</tr>

   <tr><td class="textcontent">
   <p><?php echo sprintf(_('The Find Bugs icon %1$s on a port page links to a search in the <a href="%2$s">FreeBSD Bugzilla</a>. FreshPorts does not run Bugzilla.'), freshports_Bugs_Find_Icon(), 'https://bugs.freebsd.org/bugzilla/'); ?></p>

   <p><?php echo sprintf(_('At the time of writing (%1$s), Bugzilla allows that search only for people who are logged in. Anyone else gets this response from Bugzilla:'), '2026-12-15'); ?></p>

   <blockquote><code class="code">Error 403 This search operator requires an account.</code></blockquote>

   <p><?php echo _('That is a Bugzilla account, not a FreshPorts account. You do not need a FreshPorts account to use any of the links on a port page.'); ?></p>

   <p><?php echo sprintf(_('To see the results, log in to <a href="%s">Bugzilla</a> (it has a link for creating an account), then click the Find Bugs icon again.'), 'https://bugs.freebsd.org/bugzilla/'); ?></p>

   <p><?php echo sprintf(_('The New Bug icon %s also takes you to Bugzilla. Reporting a bug has always needed a Bugzilla account.'), freshports_Bugs_Report_Icon()); ?></p>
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
