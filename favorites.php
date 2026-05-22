<?php
include 'config.php';
checkAuth();

$folders = getUserFolders($_SESSION['user_id']);

$selected_folder_id = $_GET['folder_id'] ?? '';
$folder_books = [];

if ($selected_folder_id) {
    // Добавляем LEFT JOIN user_books для получения статуса чтения
    $stmt = $pdo->prepare("
        SELECT
            ufb.google_books_id,
            uf.name as folder_name,
            COALESCE(b.title, 'Неизвестное название') as title,
            COALESCE(b.author, 'Автор неизвестен') as author,
            COALESCE(b.description, 'Описание отсутствует') as description,
            COALESCE(b.cover_url, 'images/default-book.jpg') as cover_url,
            COALESCE(b.published_date, '') as published_date,
            COALESCE(b.genre, 'Не указан') as genre,
            COALESCE(b.rating, 0) as rating,
            COALESCE(b.ratings_count, 0) as ratings_count,
            COALESCE(b.page_count, 0) as page_count,
            COALESCE(b.preview_link, '') as preview_link,
            ub.reading_status,
            ub.id as user_book_id
        FROM user_favorite_books ufb
        LEFT JOIN books b ON ufb.google_books_id = b.google_books_id
        JOIN user_folders uf ON ufb.folder_id = uf.id
        LEFT JOIN user_books ub ON ub.user_id = ufb.user_id AND ub.book_id = b.id
        WHERE ufb.user_id = ? AND ufb.folder_id = ?
        ORDER BY ufb.created_at DESC
    ");
    $stmt->execute([$_SESSION['user_id'], $selected_folder_id]);
    $folder_books = $stmt->fetchAll();

    // Сохраняем последнюю выбранную папку в сессии
    $_SESSION['last_selected_folder'] = $selected_folder_id;
} else {
    $selected_folder_id = $_SESSION['last_selected_folder'] ?? '';
    if ($selected_folder_id) {
        // Проверяем, существует ли папка, и загружаем книги
        $folder_exists = false;
        foreach ($folders as $folder) {
            if ($folder['id'] == $selected_folder_id) {
                $folder_exists = true;
                break;
            }
        }
        if ($folder_exists) {
            $stmt = $pdo->prepare("
                SELECT
                    ufb.google_books_id,
                    uf.name as folder_name,
                    COALESCE(b.title, 'Неизвестное название') as title,
                    COALESCE(b.author, 'Автор неизвестен') as author,
                    COALESCE(b.description, 'Описание отсутствует') as description,
                    COALESCE(b.cover_url, 'images/default-book.jpg') as cover_url,
                    COALESCE(b.published_date, '') as published_date,
                    COALESCE(b.genre, 'Не указан') as genre,
                    COALESCE(b.rating, 0) as rating,
                    COALESCE(b.ratings_count, 0) as ratings_count,
                    COALESCE(b.page_count, 0) as page_count,
                    COALESCE(b.preview_link, '') as preview_link,
                    ub.reading_status,
                    ub.id as user_book_id
                FROM user_favorite_books ufb
                LEFT JOIN books b ON ufb.google_books_id = b.google_books_id
                JOIN user_folders uf ON ufb.folder_id = uf.id
                LEFT JOIN user_books ub ON ub.user_id = ufb.user_id AND ub.book_id = b.id
                WHERE ufb.user_id = ? AND ufb.folder_id = ?
                ORDER BY ufb.created_at DESC
            ");
            $stmt->execute([$_SESSION['user_id'], $selected_folder_id]);
            $folder_books = $stmt->fetchAll();
        } else {
            $selected_folder_id = '';
            unset($_SESSION['last_selected_folder']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <title>Мои избранные книги - HomeBook</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=EB+Garamond:wght@400;500;600;700&family=Raleway:wght@300;400;500;600&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
    <script>var csrfToken = '<?php echo generateCsrfToken(); ?>';</script>
</head>

<body>
    <header id="header-container"></header>

    <main class="main-content">
        <div class="library-container">
            <h2>Мои избранные книги</h2>

            <div class="folders-nav">
                <h3>Мои папки:</h3>
                <div class="folders-buttons">
                    <?php foreach ($folders as $folder): ?>
                        <button onclick="selectFolder(<?php echo $folder['id']; ?>)"
                            class="folder-btn <?php echo $selected_folder_id == $folder['id'] ? 'active' : ''; ?>">
                            📁 <?php echo htmlspecialchars($folder['name']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if ($selected_folder_id && count($folder_books) > 0): ?>
                <div class="folder-info">
                    <h3>Книги в папке "<?php echo htmlspecialchars($folder_books[0]['folder_name']); ?>"</h3>
                    <div class="books-grid" style="grid-template-columns: 1fr;">
                        <?php foreach ($folder_books as $book):
                            $description = $book['description'] ?: 'Описание отсутствует';
                            $shortDescription = mb_strlen($description) > 700 ? mb_substr($description, 0, 700) . '...' : $description;
                            $needReadMore = mb_strlen($description) > 700;
                            ?>
                            <!-- Карточка в стиле рекомендаций (вид №2) -->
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
                                                <p><strong>Жанр:</strong> <?php echo htmlspecialchars(mapGenre($book['genre'])); ?>
                                                </p>
                                            <?php endif; ?>
                                            <?php if (!empty($book['published_date'])): ?>
                                                <p><strong>Дата издания:</strong>
                                                    <?php echo htmlspecialchars(formatPublishedDate($book['published_date'])); ?>
                                                </p>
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
                                        <!-- Статус чтения (добавлен) -->
                                        <select
                                            onchange="updateReadingStatusForFavorite('<?php echo htmlspecialchars($book['google_books_id']); ?>', this.value, <?php echo $book['user_book_id'] ?: 'null'; ?>)"
                                            class="reading-status-select" style="width: auto;">
                                            <option value="want_to_read" <?php echo ($book['reading_status'] ?? '') == 'want_to_read' ? 'selected' : ''; ?>>Хочу прочитать</option>
                                            <option value="reading" <?php echo ($book['reading_status'] ?? '') == 'reading' ? 'selected' : ''; ?>>Читаю</option>
                                            <option value="read" <?php echo ($book['reading_status'] ?? '') == 'read' ? 'selected' : ''; ?>>Прочитано</option>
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

                                        <!-- Кнопка удаления из избранного -->
                                        <button
                                            onclick="event.stopPropagation(); removeBook('favorite', '<?php echo htmlspecialchars($book['google_books_id']); ?>', <?php echo $selected_folder_id; ?>)"
                                            class="delete-book-btn" title="Удалить из избранного">
                                            🗑️
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php elseif ($selected_folder_id): ?>
                <div class="empty-folder">
                    <p>В этой папке пока нет книг</p>
                    <a href="index.php" class="btn-primary">Найти книги</a>
                </div>
            <?php else: ?>
                <div class="select-folder">
                    <p>Выберите папку для просмотра избранных книг</p>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script src="js/script.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            initBurgerMenu();
            initBookCardClickHandlers();
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });
    </script>
</body>

</html>