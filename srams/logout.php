<?php
require 'config/auth.php';
logout();
header("Location: login.php");
exit;
?>