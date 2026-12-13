<?php

$servername = "sql112.ezyro.com";
$username = "ezyro_43658137";
$password = "7e0e60708b5";
$database = "ezyro_43658137_healthcard";

// Create connection
$conn = mysqli_connect($servername, $username, $password, $database);

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// echo "Connected successfully"; // optional for testing

?>