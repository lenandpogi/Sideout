<?php
$server = "localhost\\SQLEXPRESS";
$settings = [
    "Database"               => "SideOut",
    "CharacterSet"           => "UTF-8",
    "ReturnDatesAsStrings"   => true,
    "TrustServerCertificate" => true,
];

$db = sqlsrv_connect($server, $settings);
if ($db === false) {
    error_log('Side Out: could not connect: ' . print_r(sqlsrv_errors(), true));
    http_response_code(500);
    die('The database is not reachable right now. Please make sure SQL Server is running.');
}

date_default_timezone_set('Asia/Manila');
