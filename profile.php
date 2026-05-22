<?php
include 'config.php';
checkAuth();

$user_id = $_SESSION['user_id'];
$csrf_token = generateCsrfToken();

// Обработка отписки от автора
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unsubscribe_author_id'])) {
    $author_id = (int) $_POST['unsubscribe_author_id'];
    $stmt = $pdo->prepare("DELETE FROM author_subscriptions WHERE user_id = ? AND author_id = ?");
    $stmt->execute([$user_id, $author_id]);
    header('Location: profile.php');
    exit();
}

// Обработка смены статуса книги (AJAX) - оставляем как было
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status'])) {
    header('Content-Type: application/json');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'CSRF ошибка']);
        exit();
    }
    $book_id = (int) $_POST['book_id'];
    $new_status = $_POST['new_status'];

    $stmt = $pdo->prepare("SELECT id, status, author_status, submitted_by_user_id FROM books WHERE id = ?");
    $stmt->execute([$book_id]);
    $book = $stmt->fetch();
    if (!$book || $book['submitted_by_user_id'] != $user_id) {
        echo json_encode(['success' => false, 'message' => 'Доступ запрещён']);
        exit();
    }

    $current_status = $book['status'];
    $current_author_status = $book['author_status'];

    if ($new_status === 'draft') {
        $upd = $pdo->prepare("UPDATE books SET author_status = 'draft', status = 'pending' WHERE id = ?");
        $upd->execute([$book_id]);
        echo json_encode(['success' => true, 'message' => 'Книга переведена в черновик']);
    } elseif ($new_status === 'pending') {
        if ($current_status === 'rejected' || $current_author_status === 'draft') {
            $upd = $pdo->prepare("UPDATE books SET status = 'pending', author_status = 'pending', rejection_reason = NULL WHERE id = ?");
            $upd->execute([$book_id]);
            echo json_encode(['success' => true, 'message' => 'Книга отправлена на проверку модератору']);
        } elseif ($current_status === 'pending' && $current_author_status === 'pending') {
            echo json_encode(['success' => false, 'message' => 'Книга уже ожидает проверки']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Невозможно отправить эту книгу на проверку']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Недопустимый статус']);
    }
    exit();
}

// Обработка обновления профиля (через модальное окно)
$ajax_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    header('Content-Type: application/json');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'CSRF ошибка']);
        exit();
    }
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $bio = trim($_POST['bio']);
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $errors = [];
    if (empty($first_name))
        $errors[] = 'Имя обязательно';
    if (empty($last_name))
        $errors[] = 'Фамилия обязательна';
    if (empty($username))
        $errors[] = 'Логин обязателен';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))
        $errors[] = 'Некорректный email';

    if (empty($errors)) {
        // Проверка уникальности логина (кроме текущего пользователя)
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $stmt->execute([$username, $user_id]);
        if ($stmt->fetch()) {
            $errors[] = 'Логин уже занят';
        }
        // Проверка уникальности email
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->execute([$email, $user_id]);
        if ($stmt->fetch()) {
            $errors[] = 'Email уже используется';
        }
    }

    if (empty($errors)) {
        $update_sql = "UPDATE users SET first_name = ?, last_name = ?, username = ?, email = ?, bio = ?";
        $params = [$first_name, $last_name, $username, $email, $bio];
        if (!empty($new_password)) {
            if (strlen($new_password) < 6) {
                $errors[] = 'Новый пароль должен быть не менее 6 символов';
            } elseif ($new_password !== $confirm_password) {
                $errors[] = 'Пароли не совпадают';
            } else {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $update_sql .= ", password = ?";
                $params[] = $hashed;
            }
        }
        if (empty($errors)) {
            $update_sql .= " WHERE id = ?";
            $params[] = $user_id;
            $stmt = $pdo->prepare($update_sql);
            if ($stmt->execute($params)) {
                // Обновляем сессию
                $_SESSION['username'] = $username;
                $_SESSION['email'] = $email;
                echo json_encode(['success' => true, 'message' => 'Профиль успешно обновлён']);
                exit();
            } else {
                $errors[] = 'Ошибка БД';
            }
        }
    }
    echo json_encode(['success' => false, 'message' => implode(', ', $errors)]);
    exit();
}

// Обработка загрузки аватара (оставляем)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['avatar'])) {
    $allowed = ['image/jpeg', 'image/png'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $_FILES['avatar']['tmp_name']);

    if (in_array($mime, $allowed) && $_FILES['avatar']['size'] < 2 * 1024 * 1024) {
        $ext = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
        $filename = 'avatar_' . $user_id . '_' . uniqid() . '.' . $ext;
        $upload_dir = 'images/avatars/';
        if (!is_dir($upload_dir))
            mkdir($upload_dir, 0777, true);
        if (move_uploaded_file($_FILES['avatar']['tmp_name'], $upload_dir . $filename)) {
            $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
            $stmt->execute([$upload_dir . $filename, $user_id]);
            $_SESSION['avatar'] = $upload_dir . $filename;
        }
    }
    header('Location: profile.php');
    exit();
}

// Получение данных пользователя
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// ---- Статистика ----
// 1. Подписчики
$author_id = null;
$stmt = $pdo->prepare("SELECT id FROM authors WHERE user_id = ?");
$stmt->execute([$user_id]);
$author_row = $stmt->fetch();
if ($author_row) {
    $author_id = $author_row['id'];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM author_subscriptions WHERE author_id = ?");
    $stmt->execute([$author_id]);
    $subscribers_count = $stmt->fetchColumn();
    // Полный список подписчиков для подробного окна
    $stmt = $pdo->prepare("SELECT u.id, u.username, u.first_name, u.last_name, u.avatar 
                           FROM author_subscriptions s 
                           JOIN users u ON s.user_id = u.id 
                           WHERE s.author_id = ?");
    $stmt->execute([$author_id]);
    $subscribers_list = $stmt->fetchAll();
} else {
    $subscribers_count = 0;
    $subscribers_list = [];
}

// 2. Читательская активность (комментарии + добавления в избранное + добавления в библиотеку за последний год)
$one_year_ago = date('Y-m-d H:i:s', strtotime('-1 year'));
$stmt = $pdo->prepare("SELECT COUNT(*) FROM book_comments WHERE user_id = ? AND created_at >= ?");
$stmt->execute([$user_id, $one_year_ago]);
$comments_last_year = $stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM user_favorite_books WHERE user_id = ? AND created_at >= ?");
$stmt->execute([$user_id, $one_year_ago]);
$favorites_last_year = $stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM user_books WHERE user_id = ? AND created_at >= ?");
$stmt->execute([$user_id, $one_year_ago]);
$library_last_year = $stmt->fetchColumn();
$total_activity = $comments_last_year + $favorites_last_year + $library_last_year;
// Оценка по 5-балльной шкале (максимум 100 активностей = 5)
$activity_score = min(5, round($total_activity / 20, 1));

// Получение детальной активности по периодам для подробного окна
$periods = ['week' => '-1 week', 'month' => '-1 month', 'year' => '-1 year', 'all' => null];
$activity_details = [];
foreach ($periods as $key => $interval) {
    $date_condition = $interval ? "created_at >= '" . date('Y-m-d H:i:s', strtotime($interval)) . "'" : "1";
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM book_comments WHERE user_id = ? AND $date_condition");
    $stmt->execute([$user_id]);
    $c = $stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_favorite_books WHERE user_id = ? AND $date_condition");
    $stmt->execute([$user_id]);
    $f = $stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_books WHERE user_id = ? AND $date_condition");
    $stmt->execute([$user_id]);
    $l = $stmt->fetchColumn();
    $activity_details[$key] = ['comments' => $c, 'favorites' => $f, 'library' => $l, 'total' => $c + $f + $l];
}

// 3. Общий рейтинг (суммарные оценки всех книг пользователя как автора)
$stmt = $pdo->prepare("SELECT rating, ratings_count FROM books WHERE submitted_by_user_id = ? AND rating IS NOT NULL");
$stmt->execute([$user_id]);
$user_books_ratings = $stmt->fetchAll();
$total_rating_sum = 0;
$total_rating_count = 0;
foreach ($user_books_ratings as $rb) {
    $total_rating_sum += $rb['rating'] * $rb['ratings_count'];
    $total_rating_count += $rb['ratings_count'];
}
$overall_rating = $total_rating_count > 0 ? round($total_rating_sum / $total_rating_count, 1) : 0;
// Получаем список книг автора с их рейтингами для подробного окна
$stmt = $pdo->prepare("SELECT id, title, rating, ratings_count FROM books WHERE submitted_by_user_id = ? ORDER BY created_at DESC");
$stmt->execute([$user_id]);
$author_books_list = $stmt->fetchAll();

// Книги пользователя (для отображения в профиле)
$stmt = $pdo->prepare("SELECT * FROM books WHERE submitted_by_user_id = ? ORDER BY created_at DESC");
$stmt->execute([$user_id]);
$user_books = $stmt->fetchAll();

// Комментарии пользователя
$stmt = $pdo->prepare("SELECT bc.*, b.title as book_title, b.google_books_id as book_google_id FROM book_comments bc JOIN books b ON bc.google_books_id = b.google_books_id WHERE bc.user_id = ? ORDER BY bc.created_at DESC LIMIT 20");
$stmt->execute([$user_id]);
$user_comments = $stmt->fetchAll();

// Подписки пользователя (на других авторов)
$stmt = $pdo->prepare("
    SELECT a.id, a.name, a.user_id 
    FROM author_subscriptions s 
    JOIN authors a ON s.author_id = a.id 
    WHERE s.user_id = ?
");
$stmt->execute([$user_id]);
$subscriptions = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <title>Профиль – HomeBook</title>
    <link rel="stylesheet" href="css/style.css">
    <script>var csrfToken = '<?php echo $csrf_token; ?>';</script>
</head>

<body>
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
                <?php if (isAdmin()): ?>
                    <a href="admin.php">Админ. панель</a>
                <?php endif; ?>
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

    <main class="main-content">
        <div class="profile-container">
            <h1 class="profile-title">Личный кабинет</h1>

            <?php if (isset($_GET['msg']) && $_GET['msg'] == 'draft_saved'): ?>
                <div class="success-message">Книга сохранена в черновиках</div>
            <?php endif; ?>

            <div class="profile-grid">
                <div class="profile-left">
                    <div class="avatar-box" id="avatarBox">
                        <?php if (!empty($user['avatar']) && file_exists($user['avatar'])): ?>
                            <img src="<?php echo htmlspecialchars($user['avatar']); ?>" alt="Аватар">
                        <?php else: ?>
                            <span style="font-size: 2rem;">📷</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="profile-right">
                    <div class="user-info-card">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <h3><?php echo htmlspecialchars($user['first_name']); ?>
                                <?php echo htmlspecialchars($user['last_name']); ?></h3>
                            <button id="editProfileBtn" class="editProfileBtn">Редактировать</button>
                        </div>

                        <p><strong>Логин:</strong> <?php echo htmlspecialchars($user['username']); ?></p>
                        <p><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
                        <div class="registered-date">Дата регистрации:
                            <?php echo date('d.m.Y', strtotime($user['created_at'])); ?></div>
                        <!-- Блок статистики (3 карточки) -->
                        <div class="stats-cards">
                            <div class="stat-card-clickable" data-stat="subscribers">
                                <div class="stat-card-inner">
                                    <div class="stat-title">Подписчики</div>
                                    <div class="stat-number"><?php echo $subscribers_count; ?></div>
                                </div>
                            </div>
                            <div class="stat-card-clickable" data-stat="activity">
                                <div class="stat-card-inner">
                                    <div class="stat-title">Читательская активность</div>
                                    <div class="stat-number"><?php echo $activity_score; ?> / 5</div>
                                </div>
                            </div>
                            <div class="stat-card-clickable" data-stat="rating">
                                <div class="stat-card-inner">
                                    <div class="stat-title">Общий рейтинг</div>
                                    <div class="stat-number"><?php echo $overall_rating; ?> / 5</div>
                                </div>
                            </div>
                        </div>

                        <!-- Поле "О себе" (только для чтения) -->
                        <div class="bio-readonly">
                            <label>О себе:</label>
                            <div class="bio-text"><?php echo nl2br(htmlspecialchars($user['bio'] ?? '')); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Модальное окно редактирования профиля -->
            <div id="editProfileModal" class="modal">
                <div class="modal-content" style="max-width: 600px;">
                    <div class="modal-header">
                        <h3>Редактирование профиля</h3>
                        <button class="close-modal" onclick="closeEditProfileModal()">&times;</button>
                    </div>
                    <form id="editProfileForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <div class="form-group">
                            <label>Имя</label>
                            <input type="text" name="first_name"
                                value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Фамилия</label>
                            <input type="text" name="last_name"
                                value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Логин</label>
                            <input type="text" name="username"
                                value="<?php echo htmlspecialchars($user['username']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>"
                                required>
                        </div>
                        <div class="form-group">
                            <label>О себе</label>
                            <textarea name="bio" rows="4"><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>Новый пароль (оставьте пустым, если не меняете)</label>
                            <input type="password" name="new_password" autocomplete="new-password">
                        </div>
                        <div class="form-group">
                            <label>Подтверждение пароля</label>
                            <input type="password" name="confirm_password" autocomplete="new-password">
                        </div>
                        <div class="modal-actions">
                            <button type="submit" class="btn-primary">Сохранить</button>
                            <button type="button" class="btn-secondary"
                                onclick="closeEditProfileModal()">Отмена</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Модальное окно для статистики "Подписчики" -->
            <div id="subscribersModal" class="modal">
                <div class="modal-content" style="max-width: 500px;">
                    <div class="modal-header">
                        <h3>Мои подписчики</h3>
                        <button class="close-modal" onclick="closeSubscribersModal()">&times;</button>
                    </div>
                    <div class="subscribers-list">
                        <?php if (count($subscribers_list) > 0): ?>
                            <?php foreach ($subscribers_list as $sub): ?>
                                <div class="subscriber-item"
                                    onclick="window.location.href='author.php?user_id=<?php echo $sub['id']; ?>'">
                                    <div class="subscriber-avatar">
                                        <?php if (!empty($sub['avatar']) && file_exists($sub['avatar'])): ?>
                                            <img src="<?php echo htmlspecialchars($sub['avatar']); ?>" width="40" height="40"
                                                style="border-radius: 50%;">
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
                            <p>У вас пока нет подписчиков.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Модальное окно для статистики "Читательская активность" -->
            <div id="activityModal" class="modal">
                <div class="modal-content" style="max-width: 700px;">
                    <div class="modal-header">
                        <h3>Детальная активность</h3>
                        <button class="close-modal" onclick="closeActivityModal()">&times;</button>
                    </div>
                    <div class="activity-periods">
                        <table class="activity-table">
                            <thead>
                                <tr>
                                    <th>Период</th>
                                    <th>Комментарии</th>
                                    <th>Избранное</th>
                                    <th>Библиотека</th>
                                    <th>Итого</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>За неделю</td>
                                    <td><?php echo $activity_details['week']['comments']; ?></td>
                                    <td><?php echo $activity_details['week']['favorites']; ?></td>
                                    <td><?php echo $activity_details['week']['library']; ?></td>
                                    <td><strong><?php echo $activity_details['week']['total']; ?></strong></td>
                                </tr>
                                <tr>
                                    <td>За месяц</td>
                                    <td><?php echo $activity_details['month']['comments']; ?></td>
                                    <td><?php echo $activity_details['month']['favorites']; ?></td>
                                    <td><?php echo $activity_details['month']['library']; ?></td>
                                    <td><strong><?php echo $activity_details['month']['total']; ?></strong></td>
                                </tr>
                                <tr>
                                    <td>За год</td>
                                    <td><?php echo $activity_details['year']['comments']; ?></td>
                                    <td><?php echo $activity_details['year']['favorites']; ?></td>
                                    <td><?php echo $activity_details['year']['library']; ?></td>
                                    <td><strong><?php echo $activity_details['year']['total']; ?></strong></td>
                                </tr>
                                <tr>
                                    <td>Все время</td>
                                    <td><?php echo $activity_details['all']['comments']; ?></td>
                                    <td><?php echo $activity_details['all']['favorites']; ?></td>
                                    <td><?php echo $activity_details['all']['library']; ?></td>
                                    <td><strong><?php echo $activity_details['all']['total']; ?></strong></td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="activity-score-info">Оценка активности (5-балльная):
                            <strong><?php echo $activity_score; ?></strong> (рассчитана на основе действий за год)</div>
                    </div>
                </div>
            </div>

            <!-- Модальное окно для статистики "Общий рейтинг" -->
            <div id="ratingModal" class="modal">
                <div class="modal-content" style="max-width: 600px;">
                    <div class="modal-header">
                        <h3>Рейтинг моих книг</h3>
                        <button class="close-modal" onclick="closeRatingModal()">&times;</button>
                    </div>
                    <div class="books-rating-list">
                        <?php if (count($author_books_list) > 0): ?>
                            <?php foreach ($author_books_list as $abook): ?>
                                <div class="book-rating-item">
                                    <span class="book-title"><?php echo htmlspecialchars($abook['title']); ?></span>
                                    <span class="book-rating">⭐ <?php echo number_format($abook['rating'], 1); ?>/5
                                        (<?php echo $abook['ratings_count']; ?> оценок)</span>
                                </div>
                            <?php endforeach; ?>
                            <div class="total-rating-line">———————————</div>
                            <div class="total-rating">Общий рейтинг: <strong><?php echo $overall_rating; ?>/5</strong></div>
                        <?php else: ?>
                            <p>У вас пока нет опубликованных книг.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Нижняя часть (книги, комментарии, подписки) без изменений -->
            <div class="bottom-section">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <h2>Мои книги</h2>
                    <a href="add_book.php" class="btn-primary">+ Новая книга</a>
                </div>

                <?php if (count($user_books) > 0): ?>
                    <div class="books-grid">
                        <?php foreach ($user_books as $book):
                            $is_rejected = ($book['status'] === 'rejected');
                            $is_published = ($book['status'] === 'approved' && $book['author_status'] === 'published');
                            $is_pending = ($book['status'] === 'pending' && $book['author_status'] === 'pending');
                            $is_draft = ($book['author_status'] === 'draft');

                            if ($is_rejected) {
                                $display_status = 'Отклонена';
                            } elseif ($is_published) {
                                $display_status = 'Опубликована';
                            } elseif ($is_pending) {
                                $display_status = 'Ожидает проверки';
                            } elseif ($is_draft) {
                                $display_status = 'Черновик';
                            } else {
                                $display_status = 'Неизвестно';
                            }

                            $show_draft_button = ($is_published || $is_pending);
                            $show_publish_button = ($is_draft || $is_rejected);
                            ?>
                            <div class="book-card" data-book-id="<?php echo htmlspecialchars($book['google_books_id']); ?>"
                                onclick="handleCardClick(event, '<?php echo htmlspecialchars($book['google_books_id']); ?>')">
                                <div class="book-cover">
                                    <img src="<?php echo htmlspecialchars($book['cover_url']); ?>"
                                        onerror="this.src='images/default-book.jpg'" loading="lazy">
                                </div>
                                <div class="book-details">
                                    <h3 class="book-title"><?php echo htmlspecialchars($book['title']); ?></h3>
                                    <p class="book-author"><?php echo htmlspecialchars($book['author']); ?></p>

                                    <div class="book-status-text">Статус: <?php echo $display_status; ?></div>
                                    <?php if ($is_rejected && !empty($book['rejection_reason'])): ?>
                                        <button class="info-button"
                                            data-reason="<?php echo htmlspecialchars($book['rejection_reason']); ?>"
                                            title="Причина отказа">?</button>
                                    <?php endif; ?>

                                    <div class="profile-book-actions">
                                        <?php if ($show_draft_button): ?>
                                            <button class="btn-status-action btn-draft" data-book-id="<?php echo $book['id']; ?>"
                                                data-action="draft">В черновик</button>
                                        <?php elseif ($show_publish_button): ?>
                                            <button class="btn-status-action btn-publish" data-book-id="<?php echo $book['id']; ?>"
                                                data-action="pending">Опубликовать</button>
                                        <?php endif; ?>

                                        <div class="action-icons">
                                            <a href="book_edit.php?id=<?php echo $book['id']; ?>" class="edit-book-btn"
                                                title="Редактировать">✏️</a>
                                            <button class="delete-book-btn" data-book-id="<?php echo $book['id']; ?>"
                                                title="Удалить">🗑️</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p>Вы ещё не добавили ни одной книги.</p>
                <?php endif; ?>
                <div class="section-divider"></div>
                <h2 style="margin-top: 2rem;">Мои подписки</h2>
                <div class="subscriptions-list" id="subscriptionsList">
                    <?php if (count($subscriptions) > 0): ?>
                        <?php foreach ($subscriptions as $sub):
                            // Получаем данные пользователя-автора
                            $stmt_user = $pdo->prepare("SELECT id, first_name, last_name, username, avatar FROM users WHERE id = ?");
                            $stmt_user->execute([$sub['user_id']]);
                            $sub_user = $stmt_user->fetch();
                            $display_name = $sub_user ? trim($sub_user['first_name'] . ' ' . $sub_user['last_name']) : $sub['name'];
                            $avatar = ($sub_user && $sub_user['avatar'] && file_exists($sub_user['avatar'])) ? $sub_user['avatar'] : null;
                            ?>
                            <div class="subscription-item" data-author-id="<?php echo $sub['id']; ?>"
                                onclick="window.location.href='author.php?user_id=<?php echo $sub_user['id'] ?? $sub['user_id']; ?>'"
                                style="cursor: pointer;">
                                <div class="subscription-info">
                                    <div class="subscriber-avatar">
                                        <?php if ($avatar): ?>
                                            <img src="<?php echo htmlspecialchars($avatar); ?>" width="40" height="40"
                                                style="border-radius:50%;">
                                        <?php else: ?>
                                            <span>📷</span>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <h4><?php echo htmlspecialchars($display_name); ?></h4>
                                        <p style="margin:0; font-size:0.8rem; color:var(--color-gray);">
                                            @<?php echo htmlspecialchars($sub_user['username'] ?? ''); ?></p>
                                    </div>
                                </div>
                                <form method="post" style="display:inline;" onclick="event.stopPropagation();">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                    <input type="hidden" name="unsubscribe_author_id" value="<?php echo $sub['id']; ?>">
                                    <button type="submit" class="unsubscribe-btn">Отписаться</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>Вы не подписаны ни на одного автора.</p>
                    <?php endif; ?>
                </div>
                <div class="section-divider"></div>
                <h2 style="margin-top: 2rem;">Мои комментарии</h2>
                <?php if (count($user_comments) > 0): ?>
                    <div class="comments-list">
                        <?php foreach ($user_comments as $comment):
                            $full_comment = htmlspecialchars($comment['comment']);
                            $short_comment = mb_strlen($full_comment) > 200 ? mb_substr($full_comment, 0, 200) . '...' : $full_comment;
                            ?>
                            <div class="comment-item"
                                onclick="window.location.href='book_detail.php?id=<?php echo $comment['book_google_id']; ?>'"
                                style="cursor: pointer;">
                                <div class="comment-header">
                                    <span class="comment-author"><?php echo htmlspecialchars($comment['book_title']); ?></span>
                                    <div class="comment-rating">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <span
                                                class="star <?php echo $i <= (float) $comment['rating'] ? 'filled' : ''; ?>"><?php echo $i <= (float) $comment['rating'] ? '★' : '☆'; ?></span>
                                        <?php endfor; ?>
                                    </div>
                                    <span
                                        class="comment-date"><?php echo date('d.m.Y H:i', strtotime($comment['created_at'])); ?></span>
                                </div>
                                <div class="comment-text" data-full-comment="<?php echo $full_comment; ?>">
                                    <?php echo nl2br($short_comment); ?></div>
                                <?php if (mb_strlen($full_comment) > 200): ?>
                                    <button class="read-more-btn" onclick="event.stopPropagation(); toggleComment(this)">Читать
                                        далее...</button>
                                <?php endif; ?>
                                <div style="display: flex; justify-content: flex-end; margin-top: 0.5rem;">
                                    <button class="delete-comment-btn" data-comment-id="<?php echo $comment['id']; ?>"
                                        onclick="event.stopPropagation(); deleteComment(this)"
                                        style="background: none; border: none; cursor: pointer; color: #e74c3c; font-size: 1.2rem;">🗑️</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p>Нет комментариев.</p>
                <?php endif; ?>
            </div>
        </div>

        <div id="rejectReasonModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Причина отказа книги</h3>
                    <button class="close-modal" onclick="closeRejectReasonModal()">&times;</button>
                </div>
                <p id="rejectReasonText"></p>
            </div>
        </div>

        <div id="avatarModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Изменить фото</h3>
                    <button class="close-modal" onclick="closeAvatarModal()">&times;</button>
                </div>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <div class="form-group"><label>Выберите изображение (JPG/PNG, до 2 МБ)</label><input type="file"
                            name="avatar" accept="image/jpeg,image/png" required></div>
                    <button type="submit" class="btn-primary">Загрузить</button>
                </form>
            </div>
        </div>
    </main>

    <script src="js/script.js"></script>
    <script>
        // Функции для модальных окон статистики
        function closeSubscribersModal() { document.getElementById('subscribersModal').style.display = 'none'; }
        function closeActivityModal() { document.getElementById('activityModal').style.display = 'none'; }
        function closeRatingModal() { document.getElementById('ratingModal').style.display = 'none'; }
        function closeEditProfileModal() { document.getElementById('editProfileModal').style.display = 'none'; }
        function closeRejectReasonModal() { document.getElementById('rejectReasonModal').style.display = 'none'; }
        function closeAvatarModal() { document.getElementById('avatarModal').style.display = 'none'; }

        // Открытие модального окна статистики по клику на карточку
        document.querySelectorAll('.stat-card-clickable').forEach(card => {
            card.addEventListener('click', function () {
                const statType = this.dataset.stat;
                if (statType === 'subscribers') {
                    document.getElementById('subscribersModal').style.display = 'flex';
                } else if (statType === 'activity') {
                    document.getElementById('activityModal').style.display = 'flex';
                } else if (statType === 'rating') {
                    document.getElementById('ratingModal').style.display = 'flex';
                }
            });
        });

        // Редактирование профиля через AJAX
        document.getElementById('editProfileBtn').addEventListener('click', function () {
            document.getElementById('editProfileModal').style.display = 'flex';
        });

        document.getElementById('editProfileForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('update_profile', '1');
            const response = await fetch('profile.php', {
                method: 'POST',
                body: formData
            });
            const result = await response.json();
            if (result.success) {
                alert(result.message);
                location.reload();
            } else {
                alert('Ошибка: ' + result.message);
            }
        });

        // Обработка удаления комментария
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

        // Обработка смены статуса книги
        document.querySelectorAll('.btn-status-action').forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                const bookId = this.dataset.bookId;
                const action = this.dataset.action;
                fetch('profile.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `change_status=1&book_id=${bookId}&new_status=${action}&csrf_token=<?php echo $csrf_token; ?>`
                })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            alert(data.message);
                            location.reload();
                        } else {
                            alert('Ошибка: ' + data.message);
                        }
                    })
                    .catch(err => alert('Ошибка сети'));
            });
        });

        // Удаление книги
        document.querySelectorAll('.delete-book-btn').forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                if (confirm('Удалить книгу навсегда? Это действие необратимо.')) {
                    const bookId = this.dataset.bookId;
                    fetch('php/delete_user_book.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: `book_id=${bookId}&csrf_token=<?php echo $csrf_token; ?>`
                    })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                alert('Книга удалена');
                                location.reload();
                            } else {
                                alert('Ошибка: ' + data.message);
                            }
                        });
                }
            });
        });

        // Кнопка "?" для причины отказа
        document.querySelectorAll('.info-button').forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                const reason = this.dataset.reason;
                document.getElementById('rejectReasonText').innerText = reason || 'Причина не указана';
                document.getElementById('rejectReasonModal').style.display = 'block';
            });
        });

        // Аватар
        document.getElementById('avatarBox')?.addEventListener('click', function () { document.getElementById('avatarModal').style.display = 'flex'; });

        document.addEventListener('DOMContentLoaded', function () {
            initBurgerMenu();
            initBookCardClickHandlers();
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });
    </script>
</body>

</html>