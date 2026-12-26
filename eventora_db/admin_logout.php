<?php
include_once(__DIR__ . '/functions.php');

unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email']);
session_regenerate_id(true);
set_flash('info', 'Admin signed out successfully.');
redirect_to('../INDEX/login.php?type=admin');
?>
