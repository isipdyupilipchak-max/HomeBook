<?php include 'config.php'; checkAuth(); ?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Книга отправлена</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <header id="header-container"></header>
    <main class="main-content">
        <div class="success-container">
            <?php
            $type = $_GET['type'] ?? '';
            if ($type === 'draft'): ?>
                <div class="success-icon">📝</div>
                <h2>Вы успешно заполнили черновик!</h2>
                <p>Вы можете отредактировать книгу и отправить её на публикацию в любое время.</p>
                <a href="profile.php" class="btn-primary" style="margin-top: 1rem;">Вернуться в профиль</a>
            <?php else: ?>
                <div class="success-icon">✅</div>
                <h2>Вы успешно заполнили форму!</h2>
                <p>Пожалуйста, дождитесь проверки книги модератором.</p>
                <a href="profile.php" class="btn-primary" style="margin-top: 1rem;">Вернуться в профиль</a>
            <?php endif; ?>
        </div>
    </main>
    <script src="js/script.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });
    </script>
</body>
</html>