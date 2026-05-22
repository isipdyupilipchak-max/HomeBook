<?php
include 'config.php';
checkAuth();
if (!isAdmin()) {
    header('Location: index.php');
    exit();
}

$csrf_token = generateCsrfToken();

// ------------------ Модерация (обработка POST) ------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['moderation_action'], $_POST['moderation_id'], $_POST['csrf_token'])) {
    if (!verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'CSRF ошибка';
    } else {
        $moderation_id = (int) $_POST['moderation_id'];
        $moderation_action = $_POST['moderation_action'];

        // Ищем книгу, ожидающую проверки
        $stmt = $pdo->prepare("SELECT * FROM books WHERE id = ? AND is_user_submitted = 1 AND status = 'pending' AND author_status IN ('pending', 'draft')");
        $stmt->execute([$moderation_id]);
        $pending_book = $stmt->fetch();

        if ($pending_book) {
            if ($moderation_action === 'approve') {
                // Одобрить: меняем статусы
                $update = $pdo->prepare("UPDATE books SET status = 'approved', author_status = 'published', rejection_reason = NULL WHERE id = ?");
                $update->execute([$moderation_id]);
                if ($update->rowCount() > 0) {
                    // Добавляем книгу в библиотеку автора, если её там ещё нет
                    if ($pending_book['submitted_by_user_id']) {
                        $check = $pdo->prepare("SELECT id FROM user_books WHERE user_id = ? AND book_id = ?");
                        $check->execute([$pending_book['submitted_by_user_id'], $moderation_id]);
                        if (!$check->fetch()) {
                            $ins = $pdo->prepare("INSERT INTO user_books (user_id, book_id) VALUES (?, ?)");
                            $ins->execute([$pending_book['submitted_by_user_id'], $moderation_id]);
                        }
                    }
                    $_SESSION['success'] = "Книга одобрена и опубликована";
                } else {
                    $_SESSION['error'] = "Не удалось обновить статус книги (возможно, она уже обработана)";
                }
            } elseif ($moderation_action === 'reject') {
                $reason = trim($_POST['reject_reason'] ?? '');
                if ($reason === '') {
                    $_SESSION['error'] = "Для отклонения необходимо указать причину.";
                    header("Location: admin.php?tab=moderation");
                    exit();
                }
                $update = $pdo->prepare("UPDATE books SET status = 'rejected', author_status = 'pending', rejection_reason = ? WHERE id = ?");
                $update->execute([$reason, $moderation_id]);
                $_SESSION['success'] = "Книга отклонена. Причина сохранена.";
            }
        } else {
            $_SESSION['error'] = "Книга не найдена или уже обработана";
        }
    }
    header("Location: admin.php?tab=moderation");
    exit();
}

// ------------------ Остальная логика (таблицы) ------------------
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$table = $_GET['table'] ?? $_GET['tab'] ?? '';

$allowed_tables = ['books', 'users', 'user_books', 'book_comments', 'user_folders', 'user_favorite_books'];

if ($table === 'moderation') {
    // ничего не делаем
} else {
    if (!in_array($table, $allowed_tables)) {
        $table = 'books';
    }
}

// CRUD операции (только для обычных таблиц)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $table !== 'moderation') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Недействительный CSRF токен';
    } else {
        switch ($_POST['action']) {
            case 'add':
                handleAdd($table, $_POST);
                break;
            case 'edit':
                handleEdit($table, $_POST);
                break;
            case 'delete':
                handleDelete($table, $_POST['id']);
                break;
        }
    }
    header('Location: admin.php?table=' . urlencode($table));
    exit();
}

// Функции CRUD (без изменений)
function handleAdd($table, $data)
{
    global $pdo;
    try {
        $columns = [];
        $values = [];
        $placeholders = [];
        foreach ($data as $key => $value) {
            if ($key !== 'action' && $key !== 'table' && $key !== 'csrf_token') {
                $columns[] = $key;
                $values[] = $value;
                $placeholders[] = '?';
            }
        }
        $sql = "INSERT INTO $table (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($values);
        $_SESSION['success'] = "Запись успешно добавлена";
    } catch (Exception $e) {
        $_SESSION['error'] = "Ошибка при добавлении: " . $e->getMessage();
    }
}

function handleEdit($table, $data)
{
    global $pdo;
    try {
        $updates = [];
        $values = [];
        $id = null;
        foreach ($data as $key => $value) {
            if ($key === 'id') {
                $id = $value;
            } elseif ($key !== 'action' && $key !== 'table' && $key !== 'csrf_token') {
                $updates[] = "$key = ?";
                $values[] = $value;
            }
        }
        if ($id) {
            $values[] = $id;
            $sql = "UPDATE $table SET " . implode(', ', $updates) . " WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($values);
            $_SESSION['success'] = "Запись успешно обновлена";
        }
    } catch (Exception $e) {
        $_SESSION['error'] = "Ошибка при обновлении: " . $e->getMessage();
    }
}

function handleDelete($table, $id)
{
    global $pdo;
    try {
        $sql = "DELETE FROM $table WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id]);
        $_SESSION['success'] = "Запись успешно удалена";
    } catch (Exception $e) {
        $_SESSION['error'] = "Ошибка при удалении: " . $e->getMessage();
    }
}

// Получение данных для текущей таблицы
$data = [];
$columns = [];
if ($table !== 'moderation') {
    try {
        $stmt = $pdo->prepare("SELECT * FROM $table");
        $stmt->execute();
        $data = $stmt->fetchAll();
        if (count($data) > 0) {
            $columns = array_keys($data[0]);
        } else {
            $stmt = $pdo->prepare("DESCRIBE $table");
            $stmt->execute();
            $structure = $stmt->fetchAll();
            $columns = array_column($structure, 'Field');
        }
    } catch (Exception $e) {
        $_SESSION['error'] = "Ошибка загрузки данных: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <title>Админ панель - HomeBook</title>
    <link rel="stylesheet" href="css/style.css">
    <script>var csrfToken = '<?php echo $csrf_token; ?>';</script>
</head>

<body>
    <header id="header-container"></header>
    <main class="main-content">
        <div class="admin-container">
            <div class="admin-header">
                <h2>Управление базой данных</h2>
            </div>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="success-message">
                    <?php echo $_SESSION['success'];
                    unset($_SESSION['success']); ?>
                </div>
            <?php endif; ?>
            <?php if (isset($_SESSION['error'])): ?>
                <div class="error-message">
                    <?php echo $_SESSION['error'];
                    unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>

            <div class="tabs">
                <?php foreach ($allowed_tables as $tab): ?>
                    <div class="tab <?php echo $table === $tab ? 'active' : ''; ?>"
                        onclick="location.href='admin.php?table=<?php echo $tab; ?>'">
                        <?php echo $tab; ?>
                    </div>
                <?php endforeach; ?>
                <div class="tab <?php echo ($table === 'moderation') ? 'active' : ''; ?>"
                    onclick="location.href='admin.php?tab=moderation'">
                    Модерация книг
                </div>
            </div>

            <?php if ($table === 'moderation'): ?>
                <div class="table-container">
                    <h3>Книги, ожидающие проверки</h3>
                    <?php
                    $stmt = $pdo->prepare("SELECT b.*, u.username as submitter FROM books b LEFT JOIN users u ON b.submitted_by_user_id = u.id 
                    WHERE b.is_user_submitted = 1 AND b.status = 'pending' AND b.author_status = 'pending' ORDER BY b.created_at ASC");
                    $stmt->execute();
                    $pending_books = $stmt->fetchAll();
                    if (count($pending_books) > 0): ?>
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Название</th>
                                    <th>Автор</th>
                                    <th>Отправитель</th>
                                    <th>Обложка</th>
                                    <th>Действия</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pending_books as $book): ?>
                                    <tr>
                                        <td>
                                            <?php echo $book['id']; ?>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($book['title']); ?>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($book['author']); ?>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($book['submitter']); ?>
                                        </td>
                                        <td><img src="<?php echo htmlspecialchars($book['cover_url']); ?>" width="50"></td>
                                        <td>
                                            <!-- Форма для одобрения -->
                                            <form method="post" style="display:inline-block;">
                                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                                <input type="hidden" name="moderation_id" value="<?php echo $book['id']; ?>">
                                                <button type="submit" name="moderation_action" value="approve" class="btn-approve">✅
                                                    Одобрить</button>
                                                <button type="button" class="btn-delete"
                                                    onclick="openRejectModal(<?php echo $book['id']; ?>)">❌ Отклонить</button>
                                            </form>
                                            <a href="book_edit.php?id=<?php echo $book['id']; ?>&view=1"
                                                class="btn-secondary">Просмотр</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-table">Нет книг, ожидающих модерации</div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <button class="btn-add" onclick="showAddModal()">+ Добавить запись</button>
                <div class="table-container">
                    <?php if (count($data) > 0): ?>
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <?php foreach ($columns as $column): ?>
                                        <th>
                                            <?php echo htmlspecialchars($column); ?>
                                        </th>
                                    <?php endforeach; ?>
                                    <th>Действия</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($data as $row): ?>
                                    <tr>
                                        <?php foreach ($columns as $column): ?>
                                            <td>
                                                <?php
                                                $value = $row[$column] ?? '';
                                                if (is_string($value) && strlen($value) > 100) {
                                                    echo htmlspecialchars(substr($value, 0, 100) . '...');
                                                } else {
                                                    echo htmlspecialchars($value);
                                                }
                                                ?>
                                            </td>
                                        <?php endforeach; ?>
                                        <td class="actions-cell">
                                            <button class="btn-edit" onclick="showEditModal(<?php echo $row['id']; ?>)">
                                                Изменить
                                            </button>
                                            <button class="btn-delete" onclick="showDeleteModal(<?php echo $row['id']; ?>)">
                                                Удалить
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-table">В таблице "
                            <?php echo $table; ?>" нет данных
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Модальное окно для причины отказа -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Отклонить книгу</h3>
                <button class="close-modal" onclick="closeRejectModal()">&times;</button>
            </div>
            <form id="rejectForm" method="post">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="moderation_id" id="reject_book_id" value="">
                <input type="hidden" name="moderation_action" value="reject">
                <div class="form-group">
                    <label>Причина отказа:</label>
                    <textarea name="reject_reason" rows="4" required placeholder="Укажите причину..."></textarea>
                    <small>Эта причина будет видна автору книги.</small>
                </div>
                <div class="modal-actions">
                    <button type="submit" class="btn-primary">Отклонить</button>
                    <button type="button" class="btn-secondary" onclick="closeRejectModal()">Отмена</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Модальные окна для CRUD (без изменений) -->
    <div id="addModal" class="modal">...</div>
    <div id="editModal" class="modal">...</div>
    <div id="deleteModal" class="modal">...</div>

    <!-- <script src="js/script.js"></script> -->
    <script>
        function openRejectModal(bookId) {
            document.getElementById('reject_book_id').value = bookId;
            document.getElementById('rejectModal').style.display = 'block';
        }
        function closeRejectModal() {
            document.getElementById('rejectModal').style.display = 'none';
        }
        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
            initBurgerMenu();
        });
    </script>
</body>

</html>