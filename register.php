<?php
include 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // DDOS защита
    checkRateLimit('register', 5, 300); // 5 попыток за 5 минут

    $username = $_POST['username'];
    $email = $_POST['email'];
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    // Валидация
    if (empty($first_name) || empty($last_name)) {
        $error = "Имя и фамилия обязательны для заполнения";
    } elseif ($password !== $confirm_password) {
        $error = "Пароли не совпадают";
    } elseif (strlen($password) < 6) {
        $error = "Пароль должен содержать минимум 6 символов";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);

        if ($stmt->fetch()) {
            $error = "Пользователь с таким именем или email уже существует";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $token = bin2hex(random_bytes(32));
            
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password, first_name, last_name, verification_token) 
                                   VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt->execute([$username, $email, $hashed_password, $first_name, $last_name, $token])) {
                // Отправка письма с подтверждением
                if (sendVerificationEmail($email, $token, $username)) {
                    header('Location: login.php?need_verify=1');
                    exit();
                } else {
                    $error = "Не удалось отправить письмо для подтверждения. Пожалуйста, попробуйте позже или свяжитесь с поддержкой.";
                    // Опционально: удалить пользователя, чтобы не было неподтверждённых записей
                    $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$email]);
                }
            } else {
                $error = "Ошибка при регистрации";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Регистрация - HomeBook</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <nav class="navbar">
        <div class="nav-container">
            <a href="index.php" class="nav-brand">
                <img src="images/logo.png" alt="HomeBook Logo" class="nav-logo">
                <h1 class="logo">HomeBook</h1>
            </a>
            <a href="index.php">На главную</a>
        </div>
    </nav>
    <main class="auth-container">
        <div class="auth-form">
            <h2>Регистрация</h2>
            <?php if (isset($error)): ?>
                <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <form method="POST">
                <div class="form-group">
                    <label>Имя:</label>
                    <input type="text" name="first_name" required>
                </div>
                <div class="form-group">
                    <label>Фамилия:</label>
                    <input type="text" name="last_name" required>
                </div>
                <div class="form-group">
                    <label>Логин:</label>
                    <input type="text" name="username" required>
                </div>
                <div class="form-group">
                    <label>Email:</label>
                    <input type="email" name="email" required>
                </div>
                <div class="form-group">
                    <label>Пароль:</label>
                    <input type="password" name="password" required>
                </div>
                <div class="form-group">
                    <label>Подтвердите пароль:</label>
                    <input type="password" name="confirm_password" required>
                </div>
                <button type="submit" class="btn-primary">Зарегистрироваться</button>
            </form>
            <p>Уже есть аккаунт? <a href="login.php">Войдите</a></p>
        </div>
    </main>
</body>
</html>