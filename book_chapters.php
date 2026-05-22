<?php
include 'config.php';
checkAuth();

$book_id = (int) ($_GET['book_id'] ?? 0);
if (!$book_id) {
    die('Не указан ID книги');
}

// Получаем информацию о книге и проверяем, что она существует и одобрена
$stmt = $pdo->prepare("SELECT * FROM books WHERE id = ? AND status = 'approved' AND author_status = 'published'");
$stmt->execute([$book_id]);
$book = $stmt->fetch();
if (!$book) {
    die('Книга не найдена или не опубликована');
}
$chapters = getBookChapters($book_id);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($book['title']); ?> – главы</title>
    <link rel="stylesheet" href="css/style.css">

</head>
<body>
    <header id="header-container"></header>
    <main class="main-content">
        <div class="chapters-list">
            <h1><?php echo htmlspecialchars($book['title']); ?></h1>
            <p>Автор: <?php echo htmlspecialchars($book['author']); ?></p>
            <hr>
            <h2>Содержание</h2>
            <?php if (count($chapters) > 0): ?>
                <?php foreach ($chapters as $ch): ?>
                    <div class="chapter-card">
                        <div class="chapter-title">Глава <?php echo $ch['chapter_number']; ?>:
                            <?php echo htmlspecialchars($ch['title']); ?>
                        </div>
                        <div class="chapter-actions">
                            <a href="read_chapter.php?id=<?php echo $ch['id']; ?>" class="btn-primary" target="_blank">📖 Читать
                                онлайн</a>
                            <a href="<?php echo htmlspecialchars($ch['file_path']); ?>" download class="btn-secondary">⬇️
                                Скачать</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p>Главы не загружены.</p>
            <?php endif; ?>
            <p><a href="book_detail.php?id=<?php echo $book['google_books_id']; ?>" class="btn-secondary">← Назад к
                    книге</a></p>
        </div>
    </main>
    <script src="js/script.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });</script>
</body>
</html>