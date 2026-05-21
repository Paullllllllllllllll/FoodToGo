<?php
$conn = new mysqli("localhost", "root", "", "foodtogo");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>