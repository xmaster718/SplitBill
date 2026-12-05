<?php
require __DIR__ . '/includes/bootstrap.php';
$_SESSION = [];
session_destroy();
session_start();
flash('success', 'До встречи! Вы вышли из аккаунта.');
redirect('login.php');
