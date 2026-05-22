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

$user_book_id = $_POST['user_book_id'] ?? '';
$field = $_POST['field'] ?? '';
$value = $_POST['value'] ?? '';

$stmt = $pdo->prepare("SELECT user_id FROM user_books WHERE id = ?");
$stmt->execute([$user_book_id]);
$user_book = $stmt->fetch();

if (!$user_book || $user_book['user_id'] != $_SESSION['user_id']) {
    echo json_encode(['success' => false, 'message' => 'Доступ запрещен']);
    exit();
}

$allowed_fields = ['reading_status'];
if (!in_array($field, $allowed_fields)) {
    echo json_encode(['success' => false, 'message' => 'Недопустимое поле']);
    exit();
}

$allowed_values = ['want_to_read', 'reading', 'read'];
if ($field === 'reading_status' && !in_array($value, $allowed_values)) {
    echo json_encode(['success' => false, 'message' => 'Недопустимое значение статуса']);
    exit();
}

$stmt = $pdo->prepare("UPDATE user_books SET $field = ? WHERE id = ?");
if ($stmt->execute([$value, $user_book_id])) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Ошибка обновления']);
}
?>