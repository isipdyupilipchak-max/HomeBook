<?php
include 'config.php';

$author_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$user_id = isset($_GET['user_id']) ? (int) $_GET['user_id'] : 0;

if ($user_id > 0) {
    // Просмотр профиля обычного пользователя (не автора)
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    if (!$user) {
        die('Пользователь не найден');
    }
    $is_user_profile = true;
    $author = [
        'id' => $user['id'],
        'name' => htmlspecialchars($user['first_name'] . ' ' . $user['last_name']),
        'bio' => $user['bio'] ?? '',
        'created_at' => $user['created_at'],
        'user_id' => $user['id']
    ];

    // Книги пользователя (только одобренные и опубликованные)
    $stmt = $pdo->prepare("SELECT * FROM books WHERE submitted_by_user_id = ? AND status = 'approved' AND author_status = 'published' ORDER BY created_at DESC");
    $stmt->execute([$user_id]);
    $books = $stmt->fetchAll();
    $books_count = count($books);

    // Комментарии пользователя
    $stmt_comments = $pdo->prepare("SELECT bc.*, b.title as book_title, b.google_books_id as book_google_id FROM book_comments bc JOIN books b ON bc.google_books_id = b.google_books_id WHERE bc.user_id = ? ORDER BY bc.created_at DESC");
    $stmt_comments->execute([$user_id]);
    $user_comments = $stmt_comments->fetchAll();
    $comments_count = count($user_comments);

    // Подписки: на кого подписан пользователь
    $stmt_sub = $pdo->prepare("SELECT COUNT(*) FROM author_subscriptions WHERE user_id = ?");
    $stmt_sub->execute([$user_id]);
    $subscriptions_count = $stmt_sub->fetchColumn();

    // Подписчики (кто подписан на этого пользователя как на автора)
    $stmt_author = $pdo->prepare("SELECT id FROM authors WHERE user_id = ?");
    $stmt_author->execute([$user_id]);
    $author_row = $stmt_author->fetch();
    if ($author_row) {
        $stmt_subs = $pdo->prepare("SELECT COUNT(*) FROM author_subscriptions WHERE author_id = ?");
        $stmt_subs->execute([$author_row['id']]);
        $subscribers_count = $stmt_subs->fetchColumn();

        // Список подписчиков (для модального окна)
        $stmt = $pdo->prepare("SELECT u.id, u.username, u.first_name, u.last_name, u.avatar FROM author_subscriptions s JOIN users u ON s.user_id = u.id WHERE s.author_id = ?");
        $stmt->execute([$author_row['id']]);
        $subscribers_list = $stmt->fetchAll();
    } else {
        $subscribers_count = 0;
        $subscribers_list = [];
    }

    // Список подписок пользователя (на кого подписан) – для модального окна
    $stmt = $pdo->prepare("SELECT a.id, a.name, a.user_id FROM author_subscriptions s JOIN authors a ON s.author_id = a.id WHERE s.user_id = ?");
    $stmt->execute([$user_id]);
    $subscriptions_list = $stmt->fetchAll();

    // Для пользователя нет кнопки подписки на самого себя
    $is_subscribed = false;

} else {
    // Просмотр профиля автора (запись в таблице authors)
    if (!$author_id) {
        header('Location: index.php');
        exit();
    }
    $stmt = $pdo->prepare("SELECT * FROM authors WHERE id = ?");
    $stmt->execute([$author_id]);
    $author = $stmt->fetch();
    if (!$author) {
        die('Автор не найден');
    }
    $is_user_profile = false;

    // Подтягиваем биографию из таблицы users, если есть связь
    if (!empty($author['user_id'])) {
        $stmt_u = $pdo->prepare("SELECT bio FROM users WHERE id = ?");
        $stmt_u->execute([$author['user_id']]);
        $user_bio = $stmt_u->fetchColumn();
        if ($user_bio !== false) {
            $author['bio'] = $user_bio;
        }
    }

    // Книги автора (только одобренные и опубликованные)
    $stmt = $pdo->prepare("SELECT * FROM books WHERE author_id = ? AND status = 'approved' AND author_status = 'published' ORDER BY created_at DESC");
    $stmt->execute([$author_id]);
    $books = $stmt->fetchAll();
    $books_count = count($books);

    // Комментарии автора (через привязанного пользователя)
    $author_user_id = $author['user_id'] ?? 0;
    $stmt_comments = $pdo->prepare("SELECT bc.*, b.title as book_title, b.google_books_id as book_google_id FROM book_comments bc JOIN books b ON bc.google_books_id = b.google_books_id WHERE bc.user_id = ? ORDER BY bc.created_at DESC");
    $stmt_comments->execute([$author_user_id]);
    $user_comments = $stmt_comments->fetchAll();
    $comments_count = count($user_comments);

    // Подписчики автора
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM author_subscriptions WHERE author_id = ?");
    $stmt->execute([$author_id]);
    $subscribers_count = $stmt->fetch()['cnt'];

    $stmt = $pdo->prepare("SELECT u.id, u.username, u.first_name, u.last_name, u.avatar FROM author_subscriptions s JOIN users u ON s.user_id = u.id WHERE s.author_id = ?");
    $stmt->execute([$author_id]);
    $subscribers_list = $stmt->fetchAll();

    // Подписки автора (на кого подписан)
    $stmt_sub = $pdo->prepare("SELECT COUNT(*) FROM author_subscriptions WHERE user_id = ?");
    $stmt_sub->execute([$author_user_id]);
    $subscriptions_count = $stmt_sub->fetchColumn();

    $stmt = $pdo->prepare("SELECT a.id, a.name, a.user_id FROM author_subscriptions s JOIN authors a ON s.author_id = a.id WHERE s.user_id = ?");
    $stmt->execute([$author_user_id]);
    $subscriptions_list = $stmt->fetchAll();

    // Проверка подписки текущего пользователя на этого автора
    $is_subscribed = false;
    if (isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("SELECT 1 FROM author_subscriptions WHERE user_id = ? AND author_id = ?");
        $stmt->execute([$_SESSION['user_id'], $author_id]);
        $is_subscribed = (bool) $stmt->fetch();
    }
}

// Обработка подписки / отписки с CSRF
if (!$is_user_profile && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_subscribe']) && isset($_SESSION['user_id'])) {
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($csrf_token)) {
        $_SESSION['error'] = 'Ошибка безопасности. Попробуйте снова.';
        header("Location: author.php?id=$author_id");
        exit();
    }
    try {
        if ($is_subscribed) {
            $stmt = $pdo->prepare("DELETE FROM author_subscriptions WHERE user_id = ? AND author_id = ?");
            $stmt->execute([$_SESSION['user_id'], $author_id]);
            $_SESSION['success'] = 'Вы отписались от автора.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO author_subscriptions (user_id, author_id) VALUES (?, ?)");
            $stmt->execute([$_SESSION['user_id'], $author_id]);
            $_SESSION['success'] = 'Вы подписались на автора.';
        }
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Ошибка базы данных: ' . $e->getMessage();
    }
    header("Location: author.php?id=$author_id");
    exit();
}

// Получаем аватар пользователя (единым способом)
$avatar_user_id = $is_user_profile ? $user['id'] : ($author['user_id'] ?? 0);
$avatar = '';
if ($avatar_user_id) {
    $stmt_avatar = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
    $stmt_avatar->execute([$avatar_user_id]);
    $avatar_row = $stmt_avatar->fetch();
    $avatar = $avatar_row['avatar'] ?? '';
}
$csrf_token = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($author['name']); ?> – HomeBook</title>
    <link rel="stylesheet" href="css/style.css">
    <script>var csrfToken = '<?php echo $csrf_token; ?>';</script>
</head>
<body>
    <header id="header-container"></header>
    <main class="main-content">
        <?php if (isset($_SESSION['error'])): ?>
            <div class="error-message"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        <?php if (isset($_SESSION['success'])): ?>
            <div class="success-message"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>

        <div class="author-header">
            <div class="author-avatar">
                <?php if ($avatar && file_exists($avatar)): ?>
                    <img src="<?php echo htmlspecialchars($avatar); ?>" alt="Аватар">
                <?php else: ?>
                    <span style="font-size: 3rem;">📷</span>
                <?php endif; ?>
            </div>
            <div>
                <h1><?php echo htmlspecialchars($author['name']); ?></h1>
                <div class="registered-date2">Дата регистрации: <?php echo date('d.m.Y', strtotime($author['created_at'])); ?></div>

                <!-- Статистика в стиле profile.php (4 карточки) -->
                <div class="stats-cards">
                    <div class="stat-card-clickable" style="min-width: 200px;">
                        <div class="stat-card-inner">
                            <div class="stat-title">Опубликовано книг</div>
                            <div class="stat-number"><?php echo $books_count; ?></div>
                        </div>
                    </div>
                    <div class="stat-card-clickable" style="min-width: 200px;">
                        <div class="stat-card-inner">
                            <div class="stat-title">Комментариев</div>
                            <div class="stat-number"><?php echo $comments_count; ?></div>
                        </div>
                    </div>
                    <div class="stat-card-clickable" data-stat="subscribers">
                        <div class="stat-card-inner">
                            <div class="stat-title">Подписчики</div>
                            <div class="stat-number"><?php echo $subscribers_count; ?></div>
                        </div>
                    </div>
                    <div class="stat-card-clickable" data-stat="subscriptions">
                        <div class="stat-card-inner">
                            <div class="stat-title">Подписки</div>
                            <div class="stat-number"><?php echo $subscriptions_count; ?></div>
                        </div>
                    </div>
                </div>

                <!-- Кнопка подписки (только для чужих профилей авторов) с CSRF -->
                <?php if (!$is_user_profile && isset($_SESSION['user_id']) && $_SESSION['user_id'] != ($author['user_id'] ?? 0)): ?>
                    <form method="post" style="display: inline-block; margin-top: 1rem;">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <button type="submit" name="toggle_subscribe" class="btn-subscribe">
                            <?php echo $is_subscribed ? 'Отписаться' : 'Подписаться'; ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="author-bio">
            <h3>О себе</h3>
            <p><?php echo nl2br(htmlspecialchars($author['bio'] ?: 'Автор пока не добавил информацию о себе.')); ?></p>
        </div>

        <hr style="margin: 2rem 0; border-color: var(--color-beige);">

        <h2><?php echo $is_user_profile ? 'Книги пользователя' : 'Книги автора'; ?></h2>
        <?php if ($books_count > 0): ?>
            <div class="books-grid" style="grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));">
                <?php foreach ($books as $book): ?>
                    <div class="book-card" data-book-id="<?php echo htmlspecialchars($book['google_books_id']); ?>"
                        onclick="handleCardClick(event, '<?php echo htmlspecialchars($book['google_books_id']); ?>')">
                        <div class="book-cover">
                            <img src="<?php echo htmlspecialchars($book['cover_url']); ?>"
                                alt="<?php echo htmlspecialchars($book['title']); ?>"
                                onerror="this.src='images/default-book.jpg'">
                        </div>
                        <div class="book-details">
                            <h3 class="book-title"><?php echo htmlspecialchars($book['title']); ?></h3>
                            <p class="book-author"><?php echo htmlspecialchars($book['author']); ?></p>
                            <div class="book-main-actions">
                                <button onclick="event.stopPropagation(); addToLibrary('<?php echo htmlspecialchars($book['google_books_id']); ?>')" class="btn-add-library">В библиотеку</button>
                                <button onclick="event.stopPropagation(); showFavoriteModal('<?php echo htmlspecialchars($book['google_books_id']); ?>')" class="heart-button">🩶</button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p>Пока нет опубликованных книг.</p>
        <?php endif; ?>

        <?php if ($comments_count > 0): ?>
            <hr style="margin: 2rem 0; border-color: var(--color-beige);">
            <h2>Комментарии пользователя</h2>
            <div class="comments-list">
                <?php foreach ($user_comments as $comment):
                    $full_comment = htmlspecialchars($comment['comment']);
                    $short_comment = mb_strlen($full_comment) > 200 ? mb_substr($full_comment, 0, 200) . '...' : $full_comment;
                ?>
                    <div class="comment-item" onclick="window.location.href='book_detail.php?id=<?php echo $comment['book_google_id']; ?>'" style="cursor: pointer;">
                        <div class="comment-header">
                            <span class="comment-author"><?php echo htmlspecialchars($comment['book_title']); ?></span>
                            <div class="comment-rating">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <span class="star <?php echo $i <= (float) $comment['rating'] ? 'filled' : ''; ?>"><?php echo $i <= (float) $comment['rating'] ? '★' : '☆'; ?></span>
                                <?php endfor; ?>
                            </div>
                            <span class="comment-date"><?php echo date('d.m.Y H:i', strtotime($comment['created_at'])); ?></span>
                        </div>
                        <div class="comment-text" data-full-comment="<?php echo $full_comment; ?>"><?php echo nl2br($short_comment); ?></div>
                        <?php if (mb_strlen($full_comment) > 200): ?>
                            <button class="read-more-btn" onclick="event.stopPropagation(); toggleComment(this)">Читать далее...</button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <!-- Модальное окно: список подписчиков -->
    <div id="subscribersModal" class="modal">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header">
                <h3>Подписчики</h3>
                <button class="close-modal" onclick="closeSubscribersModal()">&times;</button>
            </div>
            <div class="subscribers-list">
                <?php if (count($subscribers_list) > 0): ?>
                    <?php foreach ($subscribers_list as $sub): ?>
                        <div class="subscriber-item" onclick="window.location.href='author.php?user_id=<?php echo $sub['id']; ?>'">
                            <div class="subscriber-avatar">
                                <?php if (!empty($sub['avatar']) && file_exists($sub['avatar'])): ?>
                                    <img src="<?php echo htmlspecialchars($sub['avatar']); ?>" width="40" height="40" style="border-radius: 50%;">
                                <?php else: ?>
                                    <span>📷</span>
                                <?php endif; ?>
                            </div>
                            <div class="subscriber-info">
                                <strong><?php echo htmlspecialchars($sub['first_name'] . ' ' . $sub['last_name']); ?></strong>
                                <span>@<?php echo htmlspecialchars($sub['username']); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>Пока никто не подписался.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Модальное окно: список подписок -->
    <div id="subscriptionsModal" class="modal">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header">
                <h3>Подписки</h3>
                <button class="close-modal" onclick="closeSubscriptionsModal()">&times;</button>
            </div>
            <div class="subscribers-list">
                <?php if (count($subscriptions_list) > 0): ?>
                    <?php foreach ($subscriptions_list as $sub):
                        $sub_user = null;
                        if ($sub['user_id']) {
                            $stmt_sub = $pdo->prepare("SELECT first_name, last_name, username, avatar FROM users WHERE id = ?");
                            $stmt_sub->execute([$sub['user_id']]);
                            $sub_user = $stmt_sub->fetch();
                        }
                        $display_name = $sub_user ? trim($sub_user['first_name'] . ' ' . $sub_user['last_name']) : $sub['name'];
                        $sub_avatar = ($sub_user && $sub_user['avatar'] && file_exists($sub_user['avatar'])) ? $sub_user['avatar'] : null;
                    ?>
                        <div class="subscriber-item" onclick="window.location.href='author.php?user_id=<?php echo $sub['user_id']; ?>'">
                            <div class="subscriber-avatar">
                                <?php if ($sub_avatar): ?>
                                    <img src="<?php echo htmlspecialchars($sub_avatar); ?>" width="40" height="40" style="border-radius: 50%;">
                                <?php else: ?>
                                    <span>📷</span>
                                <?php endif; ?>
                            </div>
                            <div class="subscriber-info">
                                <strong><?php echo htmlspecialchars($display_name); ?></strong>
                                <span>@<?php echo htmlspecialchars($sub_user['username'] ?? ''); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>Нет активных подписок.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

  <script src="js/script.js"></script>
    <script>
        function closeSubscribersModal() { document.getElementById('subscribersModal').style.display = 'none'; }
        function closeSubscriptionsModal() { document.getElementById('subscriptionsModal').style.display = 'none'; }

        document.querySelectorAll('.stat-card-clickable[data-stat]').forEach(card => {
            card.addEventListener('click', function(e) {
                const stat = this.dataset.stat;
                if (stat === 'subscribers') {
                    document.getElementById('subscribersModal').style.display = 'flex';
                } else if (stat === 'subscriptions') {
                    document.getElementById('subscriptionsModal').style.display = 'flex';
                }
            });
        });

        window.addEventListener('click', function(event) {
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                if (event.target === modal) modal.style.display = 'none';
            });
        });

        initBurgerMenu();
        initBookCardClickHandlers();
        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => {
                document.getElementById('header-container').innerHTML = d;
                if (typeof initMobileMenu === 'function') initMobileMenu();
            });
        });
    </script>
</body>
</html>