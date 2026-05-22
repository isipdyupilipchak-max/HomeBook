<?php
include '../config.php';
checkAuth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Неверный метод']);
    exit();
}

$token = $_POST['csrf_token'] ?? '';
if (!verifyCsrfToken($token)) {
    echo json_encode(['success' => false, 'message' => 'CSRF ошибка']);
    exit();
}

$comment_id = (int) $_POST['comment_id'];
$user_id = $_SESSION['user_id'];
$is_admin = isAdmin();

// Проверяем, принадлежит ли комментарий пользователю или пользователь админ
$stmt = $pdo->prepare("SELECT user_id FROM book_comments WHERE id = ?");
$stmt->execute([$comment_id]);
$comment = $stmt->fetch();

if (!$comment) {
    echo json_encode(['success' => false, 'message' => 'Комментарий не найден']);
    exit();
}

if ($comment['user_id'] != $user_id && !$is_admin) {
    echo json_encode(['success' => false, 'message' => 'Доступ запрещён']);
    exit();
}

// Удаляем комментарий
$stmt = $pdo->prepare("DELETE FROM book_comments WHERE id = ?");
if ($stmt->execute([$comment_id])) {
    // Обновляем общий рейтинг книги
    $stmt = $pdo->prepare("SELECT google_books_id FROM book_comments WHERE id = ?");
    $stmt = $pdo->prepare("SELECT google_books_id FROM book_comments WHERE id = ?");
    $stmt->execute([$comment_id]);
    $book_id = $stmt->fetch()['google_books_id'];
    updateBookOverallRating($book_id);
    echo json_encode(['success' => true, 'message' => 'Комментарий удалён']);
} else {
    echo json_encode(['success' => false, 'message' => 'Ошибка удаления']);
}
?>