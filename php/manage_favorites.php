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

$action = $_POST['action'] ?? '';
$user_id = $_SESSION['user_id'];

try {
    switch ($action) {
        case 'get_folders':
            $folders = getUserFolders($user_id);
            echo json_encode(['success' => true, 'folders' => $folders]);
            break;

        case 'get_book_folders':
            $google_books_id = $_POST['google_books_id'] ?? '';
            if (empty($google_books_id)) {
                echo json_encode(['success' => false, 'message' => 'ID книги не указан']);
                break;
            }
            ensureBookExists($google_books_id);
            $folders = getUserFolders($user_id);
            $book_folders = getBookFavoriteFolders($user_id, $google_books_id);
            $book_folder_ids = array_column($book_folders, 'id');
            echo json_encode([
                'success' => true,
                'folders' => $folders,
                'book_folder_ids' => $book_folder_ids
            ]);
            break;

        case 'create_folder':
            $name = trim($_POST['name'] ?? '');
            if (empty($name)) {
                echo json_encode(['success' => false, 'message' => 'Название папки не может быть пустым']);
                break;
            }
            $stmt = $pdo->prepare("SELECT id FROM user_folders WHERE user_id = ? AND name = ?");
            $stmt->execute([$user_id, $name]);
            if ($stmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Папка с таким названием уже существует']);
                break;
            }
            if (createUserFolder($user_id, $name)) {
                echo json_encode(['success' => true, 'message' => 'Папка создана']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Ошибка при создании папки']);
            }
            break;

        case 'sync_folders':
            $google_books_id = $_POST['google_books_id'] ?? '';
            $folder_ids = $_POST['folder_ids'] ?? [];
            if (empty($google_books_id)) {
                echo json_encode(['success' => false, 'message' => 'ID книги не указан']);
                break;
            }
            ensureBookExists($google_books_id);
            if (is_string($folder_ids)) {
                $folder_ids = json_decode($folder_ids, true) ?: [];
            }
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("DELETE FROM user_favorite_books WHERE user_id = ? AND google_books_id = ?");
                $stmt->execute([$user_id, $google_books_id]);

                $success = true;
                foreach ($folder_ids as $folder_id) {
                    $check_stmt = $pdo->prepare("SELECT id FROM user_folders WHERE id = ? AND user_id = ?");
                    $check_stmt->execute([$folder_id, $user_id]);
                    if ($check_stmt->fetch()) {
                        $insert_stmt = $pdo->prepare("INSERT INTO user_favorite_books (user_id, google_books_id, folder_id) VALUES (?, ?, ?)");
                        if (!$insert_stmt->execute([$user_id, $google_books_id, $folder_id])) {
                            $success = false;
                        }
                    } else {
                        $success = false;
                    }
                }
                if ($success) {
                    $pdo->commit();
                    echo json_encode(['success' => true, 'message' => 'Избранное успешно обновлено']);
                } else {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'Ошибка при обновлении некоторых папок']);
                }
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Неизвестное действие']);
    }
} catch (Exception $e) {
    error_log("Ошибка управления избранным: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Ошибка сервера: ' . $e->getMessage()]);
}
?>