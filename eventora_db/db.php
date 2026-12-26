<?php
if (defined('EVENTORA_DB_LOADED')) {
    return;
}
define('EVENTORA_DB_LOADED', true);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = "localhost";
$user = "root";
$password = "";
$dbname = "eventora_db";

$conn = mysqli_connect($host, $user, $password, $dbname);

if (!$conn) {
    http_response_code(500);
    die("Database connection failed. Create eventora_db and run the supplied SQL first.");
}

mysqli_set_charset($conn, "utf8mb4");

?>
