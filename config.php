<?php
// Database configuration
$servername = "localhost";
$username = "kalutar1_scdata";
$password = "xb-%;$WEoKHcq!oI";
$dbname = "kalutar1_info";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set character set to utf8mb4 for better Unicode support
if (!$conn->set_charset("utf8mb4")) {
    die("Error loading character set utf8mb4: " . $conn->error);
}
?>
<head>
  <link rel="icon" type="image/x-icon" href="/img/favicon/favicon.ico">
</head>

