<?php
include '../config.php';
checkAuth();

header('Content-Type: application/json');

try {
    $user_id = $_SESSION['user_id'];

    // Получаем книги пользователя
    $stmt = $pdo->prepare("
        SELECT b.* 
        FROM user_books ub 
        JOIN books b ON ub.book_id = b.id 
        WHERE ub.user_id = ? 
        ORDER BY ub.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $user_books = $stmt->fetchAll();

    echo json_encode([
        'success' => true,
        'books' => $user_books
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка получения книг пользователя',
        'books' => []
    ]);
}
?>