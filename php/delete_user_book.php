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

$book_id = (int) $_POST['book_id'];

// Проверка владения
$stmt = $pdo->prepare("SELECT * FROM books WHERE id = ?");
$stmt->execute([$book_id]);
$book = $stmt->fetch();
if (!$book || $book['submitted_by_user_id'] != $_SESSION['user_id']) {
    echo json_encode(['success' => false, 'message' => 'Доступ запрещён']);
    exit();
}

try {
    $pdo->beginTransaction();

    // Удаляем из user_favorite_books (если google_books_id не пуст)
    if (!empty($book['google_books_id'])) {
        $delFav = $pdo->prepare("DELETE FROM user_favorite_books WHERE google_books_id = ?");
        $delFav->execute([$book['google_books_id']]);
    }

    // Удаляем из user_books
    $delLib = $pdo->prepare("DELETE FROM user_books WHERE book_id = ?");
    $delLib->execute([$book_id]);

    // Удаляем главы (каскадно, но на всякий случай)
    $pdo->prepare("DELETE FROM book_chapters WHERE book_id = ?")->execute([$book_id]);

    // Удаляем саму книгу
    $delBook = $pdo->prepare("DELETE FROM books WHERE id = ?");
    $delBook->execute([$book_id]);

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Книга удалена']);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Ошибка: ' . $e->getMessage()]);
}
?>