<?php
// Sign out and clear the session.
require __DIR__ . '/../config.php';
$_SESSION = [];
session_destroy();
redirect('auth/login.php');
