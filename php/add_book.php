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

$google_books_id = $_POST['google_books_id'] ?? null;
if (!$google_books_id) {
    echo json_encode(['success' => false, 'message' => 'ID книги не указан']);
    exit();
}

$user_id = $_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("SELECT id FROM books WHERE google_books_id = ?");
    $stmt->execute([$google_books_id]);
    $existing_book = $stmt->fetch();

    if (!$existing_book) {
        $book_data = getBookDataFromGoogleAPI($google_books_id);
        $stmt = $pdo->prepare("INSERT INTO books (google_books_id, title, author, description, cover_url, published_date, genre, rating, ratings_count, page_count) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $google_books_id,
            $book_data['title'],
            $book_data['author'],
            $book_data['description'],
            $book_data['cover_url'],
            $book_data['published_date'],
            $book_data['genre'],
            $book_data['rating'] ?? null,
            $book_data['ratings_count'] ?? 0,
            $book_data['page_count'] ?? 0
        ]);
        $book_id = $pdo->lastInsertId();
    } else {
        $book_id = $existing_book['id'];
    }

    $stmt = $pdo->prepare("SELECT id FROM user_books WHERE user_id = ? AND book_id = ?");
    $stmt->execute([$user_id, $book_id]);

    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Книга уже есть в вашей библиотеке']);
    } else {
        $stmt = $pdo->prepare("INSERT INTO user_books (user_id, book_id) VALUES (?, ?)");
        if ($stmt->execute([$user_id, $book_id])) {
            $user_book_id = $pdo->lastInsertId();
            echo json_encode([
                'success' => true,
                'message' => 'Книга добавлена в вашу библиотеку!',
                'user_book_id' => $user_book_id
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Ошибка при добавлении в библиотеку']);
        }
    }
} catch (Exception $e) {
    error_log("Ошибка добавления книги: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Ошибка: ' . $e->getMessage()]);
}

function getBookDataFromGoogleAPI($book_id)
{
    $url = "https://www.googleapis.com/books/v1/volumes/{$book_id}";
    $response = file_get_contents($url);
    if ($response === FALSE) {
        throw new Exception("Не удалось получить данные книги");
    }
    $data = json_decode($response, true);
    if (!isset($data['volumeInfo'])) {
        throw new Exception("Неверный формат данных книги");
    }
    $volumeInfo = $data['volumeInfo'];
    return [
        'title' => $volumeInfo['title'] ?? 'Неизвестно',
        'author' => isset($volumeInfo['authors']) ? implode(', ', $volumeInfo['authors']) : 'Автор неизвестен',
        'description' => $volumeInfo['description'] ?? 'Описание отсутствует',
        'cover_url' => $volumeInfo['imageLinks']['thumbnail'] ?? '../images/default-book.jpg',
        'published_date' => $volumeInfo['publishedDate'] ?? '',
        'genre' => isset($volumeInfo['categories']) ? implode(', ', $volumeInfo['categories']) : 'Не указан',
        'rating' => $volumeInfo['averageRating'] ?? null,
        'ratings_count' => $volumeInfo['ratingsCount'] ?? 0,
        'page_count' => $volumeInfo['pageCount'] ?? 0,
        'preview_link' => $volumeInfo['previewLink'] ?? null
    ];
}
?>