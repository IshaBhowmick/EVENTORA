<?php
include_once(__DIR__ . '/../eventora_db/functions.php');

unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email'], $_SESSION['redirect_after_login'], $_SESSION['pending_booking_selection']);
session_regenerate_id(true);
set_flash('info', 'You have been logged out safely.');
redirect_to('login.php');
?>
