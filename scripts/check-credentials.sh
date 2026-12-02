#!/bin/sh
#
# Copyright (c) 2026 Dan Langille
#
# Check the database credentials this web host keeps, by logging in with
# each one the same way the code which uses it does.  Run it after the
# database passwords have been changed, before the website or fp-listen
# finds a stale one for you.
#
# https://github.com/FreshPorts/freshports/issues/504
#
# What it checks, and where each comes from:
#
#   database.php    $dbuser, the website's login (PHP pg_connect, by
#                   including database.php itself)
#   fp-listen.ini   DBUSER, the fp-listen daemon (Python psycopg2, with
#                   the settings fp-listen.py builds)
#
# For each one it connects, runs SELECT current_user, and says OK or FAIL.
# Passwords are never printed.  The exit status is 0 only if every check
# passed.
#
# Run it as root:
#
#   sudo /usr/local/www/freshports/scripts/check-credentials.sh
#
# As root, each check runs as the user who reads that file in real life:
# www for database.php, freshports for fp-listen.ini, so a file those users
# cannot read fails here too.  Run as anyone else, both checks run as that
# user; useful for testing, but a file it cannot read is a FAIL.
#
# A failed database.php login is also logged to syslog by database.php,
# as it would be for a page; that is the line the website would write.
#
# The ingress host's credentials (config.pm, config_secrets.pm, config.sh,
# config.ini) are checked by check-credentials.pl in ingress-scripts.
#

DATABASE_PHP=/usr/local/etc/freshports/database.php
FP_LISTEN_INI=/usr/local/etc/freshports/fp-listen.ini
PHP=/usr/local/bin/php
PYTHON=/usr/local/bin/python3

# Run stdin as a PHP or Python program, as user $1 when we are root.
# su -m keeps our shell, because www's is nologin.
as_user() {
	_user=$1
	shift
	if [ "$(id -u)" -eq 0 ]; then
		/usr/bin/su -m "$_user" -c "$(printf '%s ' "$@")"
	else
		"$@"
	fi
}

check_database_php() {
	if [ "$(id -u)" -eq 0 ]; then _as=www; else _as=$(id -un); fi
	as_user www env -i PATH=/bin:/usr/bin:/usr/local/bin "$PHP" -- "$DATABASE_PHP" "$_as" <<'PHP'
<?php
# argv: the file to check, the user this runs as
$file = $argv[1];
$as   = $argv[2];

function report($ok, $who, $where, $error = '') {
	printf("%-4s  %-13s %-8s %s%s\n", $ok ? 'OK' : 'FAIL', 'database.php', '$dbuser',
		($who === '' ? '(not set)' : $who) . ($where === '' ? '' : " $where"),
		$ok ? '' : ' -- ' . trim(preg_replace('/\s+/', ' ', $error)));
}

if (!is_readable($file)) {
	report(false, '', '', "$as cannot read $file");
	exit(1);
}

# database.php hands the connection to the page statistics; nothing to do here
class StatisticsStub { function DBSet($db) {} }
$Statistics = new StatisticsStub();

$db = false;
$dbuser = $dbname = $dbhost = '';

# database.php ends with die() when the login fails, so the result is
# reported from here, which runs either way.
register_shutdown_function(function () {
	global $db, $dbuser, $dbname, $dbhost;

	# what database.php printed: its 503 message, if it failed
	ob_end_clean();

	$where = "$dbname on $dbhost";
	if (!$db) {
		$error = error_get_last()['message'] ?? 'no reason given';
		report(false, $dbuser, $where, preg_replace('/^pg_connect\(\): /', '', $error));
		exit(1);
	}

	$result = @pg_query($db, 'SELECT current_user');
	if (!$result) {
		report(false, $dbuser, $where, pg_last_error($db));
		exit(1);
	}
	$got = pg_fetch_result($result, 0, 0);
	if ($got !== $dbuser) {
		report(false, $dbuser, $where, "logged in as '$got', not '$dbuser'");
		exit(1);
	}
	report(true, $dbuser, $where);
	exit(0);
});

ob_start();
include $file;
PHP
}

check_fp_listen_ini() {
	if [ "$(id -u)" -eq 0 ]; then _as=freshports; else _as=$(id -un); fi
	as_user freshports env -i PATH=/bin:/usr/bin:/usr/local/bin "$PYTHON" -I - "$FP_LISTEN_INI" "$_as" <<'PY'
import configparser, os, re, sys

file, who_runs = sys.argv[1], sys.argv[2]

def report(ok, who, where, error=''):
    print('%-4s  %-13s %-8s %s%s' % ('OK' if ok else 'FAIL', 'fp-listen.ini', 'DBUSER',
          who or '(not set)', (' ' + where if where else '') + ('' if ok else ' -- ' + ' '.join(error.split()))))
    sys.exit(0 if ok else 1)

# as fp-listen.py has it
def ini_value(value):
    if len(value) >= 2 and value[0] == "'" and value[-1] == "'":
        value = value[1:-1].replace("\\'", "'").replace("\\\\", "\\")
    return value

if not os.access(file, os.R_OK):
    report(False, '', '', who_runs + ' cannot read ' + file)

config = configparser.ConfigParser()
config.read(file)
try:
    db = config['database']
    DB = {
        'host':     ini_value(db['HOST']),
        'dbname':   ini_value(db['DBNAME']),
        'user':     ini_value(db['DBUSER']),
        'password': ini_value(db['PASSWORD']),
        'sslmode':  'require',
    }
except KeyError as e:
    report(False, '', '', 'missing from [database]: ' + str(e))

where = DB['dbname'] + ' on ' + DB['host']
try:
    import psycopg2
    dbh = psycopg2.connect(**DB)
    curs = dbh.cursor()
    curs.execute('SELECT current_user')
    got = curs.fetchone()[0]
    dbh.close()
except Exception as e:
    report(False, DB['user'], where, type(e).__name__ + ': ' + str(e))

if got != DB['user']:
    report(False, DB['user'], where, "logged in as '%s', not '%s'" % (got, DB['user']))
report(True, DB['user'], where)
PY
}

echo "running as $(id -un)"
echo

checks=0
failures=0
for check in check_database_php check_fp_listen_ini; do
	checks=$((checks + 1))
	$check || failures=$((failures + 1))
done

echo
echo "$((checks - failures)) of $checks passed"
[ "$failures" -eq 0 ]
