<?php
include 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkRateLimit('login', 5, 300);
    $username = $_POST['username'];
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        if (!$user['email_verified']) {
            $error = "Подтвердите email, перейдя по ссылке из письма. <a href='resend_verification.php?email=" . urlencode($user['email']) . "'>Отправить повторно</a>";
        } else {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['is_admin'] = $user['is_admin'] ?? 0;
            header('Location: index.php');
            exit();
        }
    } else {
        $error = "Неверное имя пользователя или пароль";
    }
}
?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <title>Вход - HomeBook</title>
    <link rel="stylesheet" href="css/style.css">
</head>

<body>
    <nav class="navbar">
        <div class="nav-container">
            <a href="index.php" class="nav-brand">
                <img src="images/logo.png" alt="HomeBook Logo" class="nav-logo">
                <h1 class="logo">HomeBook</h1>
            </a>
            <a href="index.php" class="nav-main-link">На главную</a>
        </div>
    </nav>

    <main class="auth-container">
        <div class="auth-form">
            <h2>Вход в систему</h2>
            <?php if (isset($_GET['need_verify']) && !isset($error)): ?>
                <div class="info-message" style="background-color: #e8f0fe; color: #0056b3; padding: 10px; border-radius: 6px; margin-bottom: 15px;">
                    ✅ Регистрация прошла успешно! На указанный email отправлено письмо с подтверждением. Перейдите по ссылке, чтобы войти.
                </div>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label>Логин или Email:</label>
                    <input type="text" name="username" required>
                </div>

                <div class="form-group">
                    <label>Пароль:</label>
                    <input type="password" name="password" required>
                </div>

                <button type="submit" class="btn-primary">Войти</button>
            </form>

            <p>Нет аккаунта? <a href="register.php">Зарегистрируйтесь</a></p>
        </div>
    </main>
</body>

</html>