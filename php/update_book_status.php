php
<?php
include '../config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $book_id = isset($_POST['book_id']) ? intval($_POST['book_id']) : 0;
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($book_id > 0) {
        try {
            if ($action === 'approve') {
                // Устанавливаем статус одобрения для модерации и статус публикации для автора
                $stmt = $pdo->prepare("UPDATE books SET status = 'approved', author_status = 'published' WHERE id = ?");
                $result = $stmt->execute([$book_id]);
                
                if ($result) {
                    echo json_encode(['success' => true, 'message' => 'Книга успешно опубликована']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Ошибка при обновлении БД']);
                }
            } elseif ($action === 'reject') {
                // При отклонении ставим соответствующие статусы
                $stmt = $pdo->prepare("UPDATE books SET status = 'rejected', author_status = 'rejected' WHERE id = ?");
                $result = $stmt->execute([$book_id]);
                
                if ($result) {
                    echo json_encode(['success' => true, 'message' => 'Книга отклонена']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Ошибка при обновлении БД']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Неизвестное действие']);
            }
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Ошибка базы данных: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Неверный ID книги']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Неверный метод запроса']);
}
?>