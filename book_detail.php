<?php
include 'config.php';
checkAuth();

$book_id = $_GET['id'] ?? '';
if (empty($book_id)) {
    header('Location: index.php');
    exit();
}

$csrf_token = generateCsrfToken();
$is_user_book = (strpos($book_id, 'user_') === 0);
$book_data = null;
$local_book_id = null;

if ($is_user_book) {
    $stmt = $pdo->prepare("SELECT * FROM books WHERE google_books_id = ?");
    $stmt->execute([$book_id]);
    $userBook = $stmt->fetch();
    if ($userBook) {
        $local_book_id = $userBook['id'];
        $book_data = [
            'id' => $userBook['google_books_id'],
            'volumeInfo' => [
                'title' => $userBook['title'],
                'authors' => [$userBook['author']],
                'description' => $userBook['description'],
                'imageLinks' => ['thumbnail' => $userBook['cover_url']],
                'publishedDate' => $userBook['published_date'],
                'categories' => explode(', ', $userBook['genre'] ?? ''),
                'averageRating' => $userBook['rating'],
                'ratingsCount' => $userBook['ratings_count'],
                'pageCount' => $userBook['page_count']
            ],
            'is_user_submitted' => true
        ];
        $book_data['volumeInfo']['previewLink'] = null;
    }
} else {
    $cache_key = "book_detail_{$book_id}";
    $book_data = getCachedBooks($cache_key, 604800);
    if (!$book_data) {
        $book_url = "https://www.googleapis.com/books/v1/volumes/{$book_id}";
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $book_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_USERAGENT, 'HomeBook/1.0');
        $book_response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
       
        if ($http_code === 200 && $book_response) {
            $book_data = json_decode($book_response, true);
            setCachedBooks($cache_key, $book_data);
        } else {
            // Fallback: ищем книгу в локальной БД
            $stmt = $pdo->prepare("SELECT * FROM books WHERE google_books_id = ?");
            $stmt->execute([$book_id]);
            $localBook = $stmt->fetch();
            if ($localBook) {
                $book_data = [
                    'id' => $localBook['google_books_id'],
                    'volumeInfo' => [
                        'title' => $localBook['title'],
                        'authors' => [$localBook['author']],
                        'description' => $localBook['description'],
                        'imageLinks' => ['thumbnail' => $localBook['cover_url']],
                        'publishedDate' => $localBook['published_date'],
                        'categories' => explode(', ', $localBook['genre'] ?? ''),
                        'averageRating' => $localBook['rating'],
                        'ratingsCount' => $localBook['ratings_count'],
                        'pageCount' => $localBook['page_count']
                    ],
                    'is_user_submitted' => true
                ];
                $book_data['volumeInfo']['previewLink'] = $localBook['preview_link'] ?? '';
            } else {
                $book_data = null;
            }
        }
    }
}

if (!$book_data || !isset($book_data['volumeInfo'])) {
    die('<div class="error-message">Книга не найдена. <a href="index.php">Вернуться на главную</a></div>');
}

// ---- Получение рекомендаций на основе текущей книги ----
$similar_books = [];
$genres = [];
$author_name = '';

if (isset($book_data['volumeInfo'])) {
    $volumeInfo = $book_data['volumeInfo'];
    $genres = $volumeInfo['categories'] ?? [];
    $authors = $volumeInfo['authors'] ?? [];
    $author_name = $authors ? $authors[0] : '';
}

// Если есть хоть один жанр или автор – запрашиваем похожие
if (!empty($genres) || !empty($author_name)) {
    $similar_books = getSimilarBooks($genres, $author_name, $book_id, 9);
} else {
    // Если ничего нет – показываем популярные книги
    $popular = getPopularBooks();
    $similar_books = $popular['items'] ?? [];
    // Исключаем текущую книгу
    $similar_books = array_filter($similar_books, function($b) use ($book_id) {
        return ($b['id'] ?? '') !== $book_id;
    });
    $similar_books = array_slice($similar_books, 0, 9);
}

// Если после всех усилий книг меньше 9 – добираем популярными (без exclude)
if (count($similar_books) < 9) {
    $popular = getPopularBooks();
    $extra = $popular['items'] ?? [];
    foreach ($extra as $book) {
        $bid = $book['id'] ?? '';
        if ($bid && $bid !== $book_id && !in_array($bid, array_column($similar_books, 'id'))) {
            $similar_books[] = $book;
            if (count($similar_books) >= 9) break;
        }
    }
}
$in_library = false;
$reading_status = 'want_to_read';
$user_book_id = null;
$stmt = $pdo->prepare("
    SELECT ub.id, ub.reading_status 
    FROM user_books ub 
    JOIN books b ON ub.book_id = b.id 
    WHERE ub.user_id = ? AND b.google_books_id = ?
");
$stmt->execute([$_SESSION['user_id'], $book_id]);
$user_book = $stmt->fetch();
if ($user_book) {
    $in_library = true;
    $reading_status = $user_book['reading_status'];
    $user_book_id = $user_book['id'];
}

$stmt = $pdo->prepare("
    SELECT bc.*, u.username, u.id as user_id 
    FROM book_comments bc 
    JOIN users u ON bc.user_id = u.id 
    WHERE bc.google_books_id = ? 
    ORDER BY bc.created_at DESC
");
$stmt->execute([$book_id]);
$comments = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT rating, ratings_count FROM books WHERE google_books_id = ?");
$stmt->execute([$book_id]);
$book_rating_data = $stmt->fetch();
$overall_rating = $book_rating_data ? (float) $book_rating_data['rating'] : null;
$overall_count = $book_rating_data ? (int) $book_rating_data['ratings_count'] : 0;

$bookInfo = $book_data['volumeInfo'];
$title = $bookInfo['title'] ?? 'Без названия';
$authors = $bookInfo['authors'] ?? [];
$description = $bookInfo['description'] ?? 'Описание отсутствует';
$thumbnail = $bookInfo['imageLinks']['thumbnail'] ?? 'images/default-book.jpg';
$categories = $bookInfo['categories'] ?? [];
$publishedDate = $bookInfo['publishedDate'] ?? '';
$pageCount = $bookInfo['pageCount'] ?? 0;
$previewLink = $bookInfo['previewLink'] ?? '';
$isOriginal = isOriginalBook($bookInfo);
?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <title>Детали книги - HomeBook</title>
    <link rel="stylesheet" href="css/style.css">
    <script>var csrfToken = '<?php echo $csrf_token; ?>';</script>
</head>

<body>
    <header id="header-container"></header>
    <main class="main-content">
        <div class="book-detail-container">
            <div class="book-detail-header">
                <div class="book-cover-large">
                    <img src="<?php echo htmlspecialchars($thumbnail); ?>" alt="<?php echo htmlspecialchars($title); ?>"
                        onerror="this.src='images/default-book.jpg'">
                </div>

                <div class="book-info">
                    <h1><?php echo htmlspecialchars($title); ?></h1>
                    <?php if ($isOriginal): ?>
                        <div class="original-badge-large">🏆 Оригинал</div>
                    <?php endif; ?>
                    <div class="book-authors">
                        <strong>Автор:</strong>
                        <?php
                        $author_name_display = $authors ? implode(', ', $authors) : 'Автор неизвестен';
                        $stmt_author = $pdo->prepare("SELECT id FROM authors WHERE name = ?");
                        $stmt_author->execute([$author_name_display]);
                        $author_row = $stmt_author->fetch();
                        if ($author_row): ?>
                            <a href="author.php?id=<?php echo $author_row['id']; ?>" style="color: var(--color-red-brown); font-weight: bold;"><?php echo htmlspecialchars($author_name_display); ?></a>
                        <?php else: ?>
                            <?php echo htmlspecialchars($author_name_display); ?>
                        <?php endif; ?>
                    </div>
                    <?php if ($categories): ?>
                        <div class="book-genres"><strong>Жанр:</strong> <?php echo htmlspecialchars(implode(', ', array_map('mapGenre', $categories))); ?></div>
                    <?php endif; ?>
                    <?php if ($publishedDate): ?>
                        <div class="book-published"><strong>Дата издания:</strong> <?php echo htmlspecialchars(formatPublishedDate($publishedDate)); ?></div>
                    <?php endif; ?>
                    <?php if ($pageCount): ?>
                        <div class="book-pages"><strong>Количество страниц:</strong> <?php echo htmlspecialchars($pageCount); ?></div>
                    <?php endif; ?>
                    <?php if ($overall_rating !== null && $overall_count > 0): ?>
                        <div class="book-rating-large">
                            <strong>Рейтинг:</strong>
                            <div class="stars">
                                <?php
                                $fullStars = floor($overall_rating);
                                $hasHalfStar = ($overall_rating - $fullStars) >= 0.5;
                                for ($i = 1; $i <= 5; $i++):
                                    if ($i <= $fullStars): ?>
                                        <span class="star filled">★</span>
                                    <?php elseif ($i == $fullStars + 1 && $hasHalfStar): ?>
                                        <span class="star half">½</span>
                                    <?php else: ?>
                                        <span class="star">☆</span>
                                    <?php endif;
                                endfor; ?>
                                <span class="rating-text"><?php echo number_format($overall_rating, 2); ?>/5 (<?php echo $overall_count; ?> оценок)</span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="book-actions-large">
                        <?php if ($in_library): ?>
                            <div class="status-info">
                                <strong>Статус:</strong>
                                <select id="readingStatus" class="reading-status-select" onchange="updateReadingStatus(<?php echo $user_book_id; ?>, this.value)">
                                    <option value="want_to_read" <?php echo $reading_status == 'want_to_read' ? 'selected' : ''; ?>>Хочу прочитать</option>
                                    <option value="reading" <?php echo $reading_status == 'reading' ? 'selected' : ''; ?>>Читаю</option>
                                    <option value="read" <?php echo $reading_status == 'read' ? 'selected' : ''; ?>>Прочитано</option>
                                </select>
                            </div>
                        <?php else: ?>
                            <button onclick="addToLibrary('<?php echo htmlspecialchars($book_id); ?>')" class="btn-add-library">В библиотеку</button>
                        <?php endif; ?>
                        <button onclick="showFavoriteModal('<?php echo htmlspecialchars($book_id); ?>')" class="heart-button-clean" title="Добавить в избранное">❤️</button>
                        <?php if ($is_user_book && $local_book_id): ?>
                            <a href="book_chapters.php?book_id=<?php echo $local_book_id; ?>" class="btn-read-book">📖 Читать отрывок</a>
                        <?php elseif ($previewLink): ?>
                            <a href="<?php echo htmlspecialchars($previewLink); ?>" target="_blank" class="btn-read-book">📖 Читать отрывок</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="book-description-full">
                <h3>Описание</h3>
                <p><?php echo nl2br(htmlspecialchars(cleanDescription($description))); ?></p>
            </div>

            <div class="comments-section compact-comments">
                <h3>Комментарии и оценки</h3>
                <div class="comment-form compact-form">
                    <h4>Оставить отзыв</h4>
                    <form id="commentForm">
                        <input type="hidden" name="google_books_id" value="<?php echo htmlspecialchars($book_id); ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <div class="form-group compact-group">
                            <label>Оценка:</label>
                            <div class="rating-stars" id="ratingStars">
                                <span class="rating-star" data-value="1">★</span>
                                <span class="rating-star" data-value="2">★</span>
                                <span class="rating-star" data-value="3">★</span>
                                <span class="rating-star" data-value="4">★</span>
                                <span class="rating-star" data-value="5">★</span>
                            </div>
                            <input type="hidden" name="rating" id="ratingValue" required>
                        </div>
                        <div class="form-group compact-group">
                            <label>Комментарий:</label>
                            <textarea name="comment" class="compact-textarea" placeholder="Ваш отзыв о книге... (мин. 3 символа)" required></textarea>
                        </div>
                        <button type="submit" class="btn-primary compact-btn">Отправить отзыв</button>
                    </form>
                </div>
                <div class="comments-list compact-list">
                    <?php if (count($comments) > 0): ?>
                        <?php foreach ($comments as $comment):
                            $fullComment = htmlspecialchars($comment['comment']);
                            $shortComment = mb_strlen($fullComment) > 200 ? mb_substr($fullComment, 0, 200) . '...' : $fullComment;
                            $isOwner = ($comment['user_id'] == $_SESSION['user_id']);
                            $isAdmin = isAdmin();
                        ?>
                            <div class="comment-item compact-item" onclick="window.location.href='author.php?user_id=<?php echo $comment['user_id']; ?>'" style="cursor: pointer;">
                                <div class="comment-header compact-header">
                                    <span class="comment-author"><?php echo htmlspecialchars($comment['username']); ?></span>
                                    <div class="comment-rating compact-rating">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <span class="star <?php echo $i <= (float) $comment['rating'] ? 'filled' : ''; ?>"><?php echo $i <= (float) $comment['rating'] ? '★' : '☆'; ?></span>
                                        <?php endfor; ?>
                                    </div>
                                    <span class="comment-date compact-date"><?php echo date('d.m.Y H:i', strtotime($comment['created_at'])); ?></span>
                                </div>
                                <div class="comment-text compact-text" data-full-comment="<?php echo $fullComment; ?>"><?php echo nl2br($shortComment); ?></div>
                                <?php if (mb_strlen($fullComment) > 200): ?>
                                    <button class="read-more-btn" onclick="event.stopPropagation(); toggleComment(this)">Читать далее...</button>
                                <?php endif; ?>
                                <?php if ($isOwner || $isAdmin): ?>
                                    <div style="display: flex; justify-content: flex-end; margin-top: 0.5rem;">
                                        <button class="delete-comment-btn" data-comment-id="<?php echo $comment['id']; ?>" onclick="event.stopPropagation(); deleteComment(this)" style="background: none; border: none; cursor: pointer; color: #e74c3c; font-size: 1.2rem;">🗑️</button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="no-comments compact-no-comments">Пока нет комментариев. Будьте первым!</div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (count($similar_books) > 0): ?>
                <div class="similar-books">
                    <h3>💫 Похожие книги</h3>
                    <div class="books-grid" style="grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));">
                        <?php 
                        // Получаем список избранных книг текущего пользователя для отображения сердечек
                        $favorites = [];
                        if (isset($_SESSION['user_id'])) {
                            $stmtFav = $pdo->prepare("SELECT google_books_id FROM user_favorite_books WHERE user_id = ?");
                            $stmtFav->execute([$_SESSION['user_id']]);
                            $favorites = $stmtFav->fetchAll(PDO::FETCH_COLUMN);
                        }
                        ?>
                        <?php foreach ($similar_books as $recBook):
                            $recInfo = $recBook['volumeInfo'] ?? $recBook;
                            $recId = $recBook['id'] ?? '';
                            $recTitle = $recInfo['title'] ?? 'Без названия';
                            $recAuthors = isset($recInfo['authors']) ? implode(', ', $recInfo['authors']) : ($recInfo['author'] ?? 'Автор неизвестен');
                            $recThumbnail = $recInfo['imageLinks']['thumbnail'] ?? 'images/default-book.jpg';
                            $recDescription = cleanDescription($recInfo['description'] ?? 'Описание отсутствует');
                            $shortDesc = mb_substr($recDescription, 0, 120) . '...';
                            $isFavorite = in_array($recId, $favorites);
                            $heartSymbol = $isFavorite ? '❤️' : '🩶';
                        ?>
                            <div class="recommended-book-card" data-book-id="<?php echo htmlspecialchars($recId); ?>"
                                 onclick="handleCardClick(event, '<?php echo htmlspecialchars($recId); ?>')">
                                <div class="recommended-book-top">
                                    <div class="recommended-book-cover">
                                        <img src="<?php echo htmlspecialchars($recThumbnail); ?>"
                                             alt="<?php echo htmlspecialchars($recTitle); ?>"
                                             onerror="this.src='images/default-book.jpg'" loading="lazy">
                                    </div>
                                    <div class="recommended-book-info">
                                        <h3 class="book-title"><?php echo htmlspecialchars($recTitle); ?></h3>
                                        <p class="book-author"><strong>Автор:</strong> <?php echo htmlspecialchars($recAuthors); ?></p>
                                    </div>
                                </div>
                                <div class="recommended-book-bottom">
                                    <div class="recommended-book-description">
                                        <p><?php echo htmlspecialchars($shortDesc); ?></p>
                                    </div>
                                    <div class="recommended-book-actions">
                                        <button onclick="event.stopPropagation(); addToLibrary('<?php echo htmlspecialchars($recId); ?>')" class="btn-add-library">В библиотеку</button>
                                        <button onclick="event.stopPropagation(); showFavoriteModal('<?php echo htmlspecialchars($recId); ?>')" class="heart-button"><?php echo $heartSymbol; ?></button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script src="js/script.js"></script>
    <script>
        function deleteComment(btn) {
            if (!confirm('Удалить комментарий?')) return;
            const commentId = btn.getAttribute('data-comment-id');
            fetch('php/delete_comment.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `comment_id=${commentId}&csrf_token=<?php echo $csrf_token; ?>`
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('Комментарий удалён');
                    location.reload();
                } else {
                    alert('Ошибка: ' + data.message);
                }
            });
        }
        document.addEventListener('DOMContentLoaded', function () {
            initBurgerMenu();
            if (document.getElementById('commentForm')) initCommentForm();
            initBookCardClickHandlers();
            if (document.querySelector('.rating-stars')) initRatingStars();
        });
        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });
    </script>
</body>

</html>