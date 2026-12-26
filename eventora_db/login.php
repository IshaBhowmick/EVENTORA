<?php
include_once(__DIR__ . '/functions.php');

if (admin_logged_in()) {
    redirect_to('dashboard.php');
}
redirect_to('../INDEX/login.php?type=admin');
?>
