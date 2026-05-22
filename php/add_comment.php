<?php
include '../config.php';
checkAuth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Неверный метод запроса']);
    exit();
}

// CSRF проверка
$token = $_POST['csrf_token'] ?? '';
if (!verifyCsrfToken($token)) {
    echo json_encode(['success' => false, 'message' => 'Недействительный CSRF токен']);
    exit();
}

$google_books_id = trim($_POST['google_books_id'] ?? '');
$rating = trim($_POST['rating'] ?? '');
$comment = trim($_POST['comment'] ?? '');

if (!$google_books_id || !$rating) {
    echo json_encode(['success' => false, 'message' => 'Заполните обязательные поля']);
    exit();
}

if (!is_numeric($rating) || $rating < 1 || $rating > 5) {
    echo json_encode(['success' => false, 'message' => 'Оценка должна быть от 1 до 5']);
    exit();
}

if (mb_strlen($comment) < 3) {
    echo json_encode(['success' => false, 'message' => 'Комментарий слишком короткий']);
    exit();
}

$user_id = $_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("SELECT id FROM book_comments WHERE user_id = ? AND google_books_id = ?");
    $stmt->execute([$user_id, $google_books_id]);
    $existing_comment = $stmt->fetch();

    if ($existing_comment) {
        $stmt = $pdo->prepare("UPDATE book_comments SET rating = ?, comment = ? WHERE id = ?");
        $stmt->execute([$rating, $comment, $existing_comment['id']]);
        $message = 'Комментарий обновлен';
    } else {
        $stmt = $pdo->prepare("INSERT INTO book_comments (user_id, google_books_id, rating, comment) VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $google_books_id, $rating, $comment]);
        $message = 'Комментарий добавлен';
    }

    updateBookOverallRating($google_books_id);
    echo json_encode(['success' => true, 'message' => $message]);
} catch (Exception $e) {
    error_log("Ошибка добавления комментария: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Ошибка базы данных']);
}
?>