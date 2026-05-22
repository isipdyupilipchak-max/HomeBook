<?php
include '../config.php';
checkAuth();

header('Content-Type: application/json');

$user_id = $_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("SELECT DISTINCT google_books_id FROM user_favorite_books WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $favorites = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo json_encode([
        'success' => true,
        'favorites' => $favorites
    ]);
} catch (Exception $e) {
    error_log("Ошибка получения избранного: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка сервера',
        'favorites' => []
    ]);
}
?>