<?php
session_start();
session_destroy();
header("Location: ../customer/Menu.php");
exit;
?>