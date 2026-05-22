<?php
include '../config.php';
checkAuth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Неверный метод запроса']);
    exit();
}

$token = $_POST['csrf_token'] ?? '';
if (!verifyCsrfToken($token)) {
    echo json_encode(['success' => false, 'message' => 'Недействительный CSRF токен']);
    exit();
}

$type = $_POST['type'] ?? '';

if ($type === 'library') {
    $user_book_id = $_POST['user_book_id'] ?? 0;
    if (!$user_book_id) {
        echo json_encode(['success' => false, 'message' => 'ID не указан']);
        exit();
    }
    $stmt = $pdo->prepare("DELETE FROM user_books WHERE id = ? AND user_id = ?");
    if ($stmt->execute([$user_book_id, $_SESSION['user_id']])) {
        echo json_encode(['success' => true, 'message' => 'Книга удалена из библиотеки']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Ошибка удаления']);
    }
} elseif ($type === 'favorite') {
    $google_books_id = $_POST['google_books_id'] ?? '';
    $folder_id = $_POST['folder_id'] ?? 0;
    if (!$google_books_id || !$folder_id) {
        echo json_encode(['success' => false, 'message' => 'Недостаточно данных']);
        exit();
    }
    $stmt = $pdo->prepare("DELETE FROM user_favorite_books WHERE user_id = ? AND google_books_id = ? AND folder_id = ?");
    if ($stmt->execute([$_SESSION['user_id'], $google_books_id, $folder_id])) {
        echo json_encode(['success' => true, 'message' => 'Книга удалена из избранного']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Ошибка удаления']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Неверный тип']);
}
?>