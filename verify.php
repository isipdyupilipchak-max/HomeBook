<?php
include 'config.php';

$token = $_GET['token'] ?? '';
$email = $_GET['email'] ?? '';

if (!$token || !$email) {
    die('Неверная ссылка подтверждения.');
}

$stmt = $pdo->prepare("SELECT id, email_verified FROM users WHERE email = ? AND verification_token = ?");
$stmt->execute([$email, $token]);
$user = $stmt->fetch();

if (!$user) {
    die('Неверный токен или email.');
}

if ($user['email_verified']) {
    die("Email уже был подтверждён. Вы можете <a href='login.php'>войти</a>.");
}

$update = $pdo->prepare("UPDATE users SET email_verified = 1, verification_token = NULL WHERE id = ?");
$update->execute([$user['id']]);

echo "<!DOCTYPE html>
<html lang='ru'>
<head>
    <meta charset='UTF-8'>
    <title>Подтверждение email</title>
    <link rel='stylesheet' href='css/style.css'>
</head>
<body>
    <main class='auth-container'>
        <div class='auth-form' style='text-align: center;'>
            <h2>✅ Email успешно подтверждён!</h2>
            <p>Теперь вы можете <a href='login.php'>войти</a> в свою учётную запись.</p>
        </div>
    </main>
</body>
</html>";
?>