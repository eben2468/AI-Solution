<?php
include 'config.php';
checkAuth();

// Logout
session_destroy();
header('Location: ' . BASE_URL . 'index.php');
exit();
?>
