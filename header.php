<?php
session_start();
// Проверяем, авторизован ли пользователь и является ли он админом
$show_admin_link = isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1;
?>
<nav class="navbar">
    <div class="nav-container">
        <a href="index.php" class="nav-brand">
            <img src="images/logo.png" alt="HomeBook Logo" class="nav-logo">
            <h1 class="logo">HomeBook</h1>
        </a>
        <div class="nav-links">
            <a href="index.php">Главная</a>
            <a href="my_library.php">Библиотека</a>
            <a href="favorites.php">Избранное</a>
            <a href="profile.php">Профиль</a>
            <a href="logout.php">Выйти</a>
        </div>

        <div class="burger-menu" id="burgerMenu">
            <div class="burger-line"></div>
            <div class="burger-line"></div>
            <div class="burger-line"></div>
        </div>

        <div class="mobile-nav" id="mobileNav">
            <a href="index.php">Главная</a>
            <a href="my_library.php">Библиотека</a>
            <a href="favorites.php">Избранное</a>
            <a href="profile.php">Профиль</a>
            <a href="logout.php">Выйти</a>
        </div>
    </div>
</nav>