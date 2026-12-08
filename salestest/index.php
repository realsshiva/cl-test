<?php
require_once __DIR__ . '/../invtest/auth.php';
invtestRequireStaff();

header('Location: /cl-test/salestest/dashboard.php');
exit;
