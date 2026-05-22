<?php
include 'config.php';

$email = $_GET['email'] ?? '';
if (!$email) die('Email не указан.');

$stmt = $pdo->prepare("SELECT id, username, verification_token, email_verified FROM users WHERE email = ?");
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user) die('Пользователь не найден.');
if ($user['email_verified']) die('Email уже подтверждён.');

if (sendVerificationEmail($email, $user['verification_token'], $user['username'])) {
    echo "✅ Письмо отправлено повторно. Проверьте почту (в том числе папку «Спам»). <a href='login.php'>Вернуться на страницу входа</a>";
} else {
    echo "❌ Ошибка отправки. Попробуйте позже или обратитесь к администратору. <a href='login.php'>Назад</a>";
}
?>