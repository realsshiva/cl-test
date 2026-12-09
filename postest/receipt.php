<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin(true);
define('CL_RECEIPT_ACCESS', true);
require __DIR__ . '/receipt_body.php';
