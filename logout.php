<?php
require_once 'config/database.php';

if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'siswa') {
    $pdo->prepare("UPDATE siswa SET is_login = 0 WHERE id = ?")->execute([$_SESSION['user_id']]);
}

session_unset();
session_destroy();
header('Location: index.php');
exit;
