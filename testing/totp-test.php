<?php
	#
	# Copyright (c) 2026 Dan Langille
	#
	# Tests for the parts of include/totp.php which do not use the database:
	# base32, the RFC 6238 test vectors, the window either side of now,
	# recovery codes and the otpauth:// URI.
	#
	# Run from the command line:  php testing/totp-test.php
	# It prints one line per failure and exits 1 if anything failed.
	#

require_once(__DIR__ . '/../include/totp.php');

$Failures = 0;
$Tests    = 0;

function check(string $Name, $Got, $Expected) : void {
	GLOBAL $Failures, $Tests;

	$Tests++;
	if ($Got !== $Expected) {
		$Failures++;
		echo "FAIL: $Name: got " . var_export($Got, true) . ', expected ' . var_export($Expected, true) . "\n";
	}
}

# RFC 4648 section 10
foreach (array('' => '', 'f' => 'MY', 'fo' => 'MZXQ', 'foo' => 'MZXW6', 'foob' => 'MZXW6YQ',
               'fooba' => 'MZXW6YTB', 'foobar' => 'MZXW6YTBOI') as $Plain => $Encoded) {
	check("base32 encode '$Plain'", freshports_TotpBase32Encode($Plain), $Encoded);
	if ($Encoded !== '') {
		check("base32 decode '$Encoded'", freshports_TotpBase32Decode($Encoded), $Plain);
	}
}
check('base32 decode, lower case and padding', freshports_TotpBase32Decode('mzxw6ytboi======'), 'foobar');
check('base32 decode refuses 0, 1, 8, 9',      freshports_TotpBase32Decode('MZXW0'), false);
check('base32 decode refuses empty',           freshports_TotpBase32Decode(''), false);

# RFC 6238 appendix B, SHA-1 rows: the key is the ASCII string 12345678901234567890
$Secret = freshports_TotpBase32Encode('12345678901234567890');
check('RFC 6238 secret in base32', $Secret, 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ');
foreach (array(59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471',
               1234567890 => '89005924', 2000000000 => '69279037', 20000000000 => '65353130') as $Time => $Code) {
	check("RFC 6238 time $Time", freshports_TotpCode($Secret, freshports_TotpStep($Time), 8), $Code);
}
# the 6-digit code is the last 6 digits of the 8-digit one
check('6 digits at time 59', freshports_TotpCode($Secret, freshports_TotpStep(59)), '287082');

# the window: one step either side of now, and no further
$Time = 1111111111;
$Now  = freshports_TotpStep($Time);
foreach (array(-2 => null, -1 => $Now - 1, 0 => $Now, 1 => $Now + 1, 2 => null) as $Offset => $Expected) {
	$Code = freshports_TotpCode($Secret, $Now + $Offset);
	check("window offset $Offset", freshports_TotpMatchStep($Secret, $Code, $Time), $Expected);
}
$Code = freshports_TotpCode($Secret, $Now);
check('code with spaces',  freshports_TotpMatchStep($Secret, substr($Code, 0, 3) . ' ' . substr($Code, 3), $Time), $Now);
check('code with hyphen',  freshports_TotpMatchStep($Secret, substr($Code, 0, 3) . '-' . substr($Code, 3), $Time), $Now);
check('wrong code',        freshports_TotpMatchStep($Secret, $Code === '000000' ? '000001' : '000000', $Time), null);
check('too short',         freshports_TotpMatchStep($Secret, substr($Code, 0, 5), $Time), null);
check('letters',           freshports_TotpMatchStep($Secret, 'abcdef', $Time), null);
check('bad secret',        freshports_TotpCode('not base32!', $Now), '');

# new secrets: 160 bits, 32 characters, all different
$Secrets = array();
for ($i = 0; $i < 100; $i++) {
	$Secrets[] = freshports_TotpNewSecret();
}
check('secret length',         strlen($Secrets[0]), 32);
check('secret is base32',      preg_match('/^[A-Z2-7]{32}$/', $Secrets[0]), 1);
check('secret decodes to 20 bytes', strlen(freshports_TotpBase32Decode($Secrets[0])), 20);
check('100 secrets all differ', count(array_unique($Secrets)), 100);
check('secret display', freshports_TotpSecretForDisplay('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'), 'GEZD GNBV GY3T QOJQ GEZD GNBV GY3T QOJQ');

# recovery codes
$Recovery = freshports_TotpNewRecoveryCode();
check('recovery code format',          preg_match('/^[A-Z2-7]{4}(-[A-Z2-7]{4}){3}$/', $Recovery), 1);
check('recovery code recognised',      freshports_TotpLooksLikeRecoveryCode($Recovery), true);
check('recovery code, lower case, no hyphens', freshports_TotpLooksLikeRecoveryCode(strtolower(str_replace('-', '', $Recovery))), true);
check('recovery hash ignores case and hyphens',
      freshports_TotpRecoveryHash(strtolower(str_replace('-', ' ', $Recovery))), freshports_TotpRecoveryHash($Recovery));
check('recovery hash format',          preg_match('/^[0-9a-f]{64}$/', freshports_TotpRecoveryHash($Recovery)), 1);
check('a TOTP code is not a recovery code', freshports_TotpLooksLikeRecoveryCode('123456'), false);
check('a recovery code is not a TOTP code', freshports_TotpLooksLikeCode($Recovery), false);

# the URI
check('otpauth URI', freshports_TotpUri('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 'jane doe'),
      'otpauth://totp/FreshPorts:jane%20doe?secret=GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ&issuer=FreshPorts&algorithm=SHA1&digits=6&period=30');

echo "$Tests tests, $Failures failed\n";
exit($Failures ? 1 : 0);
