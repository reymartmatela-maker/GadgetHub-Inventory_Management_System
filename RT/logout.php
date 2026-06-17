<?php
require_once 'config/auth.php';
auth_start();
logout();
header('Location: login.php');
exit;
