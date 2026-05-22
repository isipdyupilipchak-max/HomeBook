<?php
include 'config.php';
checkAuth();

// Получаем книги пользователя
$stmt = $pdo->prepare("
    SELECT b.*, ub.reading_status, ub.id as user_book_id 
    FROM user_books ub 
    JOIN books b ON ub.book_id = b.id 
    WHERE ub.user_id = ? 
    ORDER BY ub.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$user_books = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <title>Моя библиотека - HomeBook</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;600;700&family=Inter:wght@300;400;500;600&family=Playfair+Display:wght@400;600;700&family=Source+Sans+Pro:wght@300;400;600&family=Lora:wght@400;500;600&family=Open+Sans:wght@300;400;500&family=Crimson+Text:wght@400;600&family=Lato:wght@300;400;500&family=EB+Garamond:wght@400;500;600&family=Raleway:wght@300;400;500&family=Merriweather:wght@400;700&family=Montserrat:wght@300;400;500&family=Libre+Baskerville:wght@400;700&family=Work+Sans:wght@300;400;500&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
    <script>var csrfToken = '<?php echo generateCsrfToken(); ?>';</script>
</head>

<body>
    <header id="header-container"></header>
    <main class="main-content">
        <div class="library-container">
            <h2>Моя библиотека</h2>

            <?php if (count($user_books) > 0): ?>
                <div class="books-grid" style="grid-template-columns: 1fr;"> <!-- Одна колонка как в избранном -->
                    <?php foreach ($user_books as $book):
                        $description = $book['description'] ?: 'Описание отсутствует';
                        $shortDescription = mb_strlen($description) > 700 ? mb_substr($description, 0, 700) . '...' : $description;
                        $needReadMore = mb_strlen($description) > 700;
                        ?>
                        <!-- Карточка в стиле рекомендаций) -->
                        <div class="recommended-book-card"
                            data-book-id="<?php echo htmlspecialchars($book['google_books_id']); ?>"
                            onclick="handleCardClick(event, '<?php echo htmlspecialchars($book['google_books_id']); ?>')">
                            <div class="recommended-book-top">
                                <div class="recommended-book-cover2">
                                    <img src="<?php echo htmlspecialchars($book['cover_url']); ?>"
                                        alt="<?php echo htmlspecialchars($book['title']); ?>"
                                        onerror="this.src='images/default-book.jpg'" loading="lazy">
                                </div>
                                <div class="recommended-book-info">
                                    <h3 class="book-title"><?php echo htmlspecialchars($book['title']); ?></h3>
                                    <p class="book-author"><strong>Автор:</strong>
                                        <?php echo htmlspecialchars($book['author']); ?></p>
                                    <!-- Дополнительная информация: жанр, год, рейтинг -->
                                    <div class="book-meta" style="margin-top: 0.5rem; font-size: 0.9rem;">
                                        <?php if (!empty($book['genre'])): ?>
                                            <p><strong>Жанр:</strong> <?php echo htmlspecialchars(mapGenre($book['genre'])); ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($book['published_date'])): ?>
                                            <p><strong>Дата издания:</strong>
                                                <?php echo htmlspecialchars(formatPublishedDate($book['published_date'])); ?></p>
                                        <?php endif; ?>
                                        <?php if ($book['rating']): ?>
                                            <p><strong>⭐ Рейтинг:</strong> <?php echo htmlspecialchars($book['rating']); ?>/5
                                                (<?php echo htmlspecialchars($book['ratings_count']); ?> оценок)</p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="recommended-book-bottom">
                                <div class="recommended-book-description">
                                    <p data-full-description="<?php echo htmlspecialchars($description); ?>">
                                        <?php echo htmlspecialchars($shortDescription); ?>
                                    </p>
                                    <?php if ($needReadMore): ?>
                                        <button class="read-more-btn" onclick="toggleDescription(this)">Читать далее...</button>
                                    <?php endif; ?>
                                </div>
                                <div class="recommended-book-actions">
                                    <!-- Статус чтения -->
                                    <select onchange="updateReadingStatus(<?php echo $book['user_book_id']; ?>, this.value)"
                                        class="reading-status-select" style="width: auto;">
                                        <option value="want_to_read" <?php echo $book['reading_status'] == 'want_to_read' ? 'selected' : ''; ?>>Хочу прочитать</option>
                                        <option value="reading" <?php echo $book['reading_status'] == 'reading' ? 'selected' : ''; ?>>Читаю</option>
                                        <option value="read" <?php echo $book['reading_status'] == 'read' ? 'selected' : ''; ?>>
                                            Прочитано</option>
                                    </select>

                                    <button
                                        onclick="event.stopPropagation(); viewBookDetails('<?php echo htmlspecialchars($book['google_books_id']); ?>')"
                                        class="btn-secondary">
                                        Подробнее
                                    </button>

                                    <?php if ($book['preview_link']): ?>
                                        <a href="<?php echo htmlspecialchars($book['preview_link']); ?>" target="_blank"
                                            class="btn-primary" onclick="event.stopPropagation();">
                                            📖 Читать
                                        </a>
                                    <?php endif; ?>

                                    <!-- КНОПКА ИЗБРАННОГО -->
                                    <button
                                        onclick="event.stopPropagation(); showFavoriteModal('<?php echo htmlspecialchars($book['google_books_id']); ?>')"
                                        class="heart-button" title="Добавить в избранное">
                                        🩶
                                    </button>

                                    <!-- Кнопка удаления из библиотеки -->
                                    <button
                                        onclick="event.stopPropagation(); removeBook('library', <?php echo $book['user_book_id']; ?>)"
                                        class="delete-book-btn" title="Удалить из библиотеки">
                                        🗑️
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-library">
                    <p>Ваша библиотека пуста</p>
                    <a href="index.php" class="btn-primary">Найти книги</a>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script src="js/script.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });</script>
</body>

</html>