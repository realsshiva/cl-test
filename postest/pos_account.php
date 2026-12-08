<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();

if (posIsOwner()) {
	header('Location: /cl-test/postest/paccmgmt.php');
	exit;
}
if (posIsManager()) {
	header('Location: /cl-test/postest/records.php');
	exit;
}

header('Location: /cl-test/postest/counter.php');
exit;