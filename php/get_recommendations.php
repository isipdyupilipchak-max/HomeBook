<?php
include '../config.php';
checkAuth();

header('Content-Type: application/json');

$page = intval($_GET['page'] ?? 0);
$limit = intval($_GET['limit'] ?? 9);
$offset = $page * $limit;
$exclude = isset($_GET['exclude']) ? explode(',', $_GET['exclude']) : [];

try {
    $user_id = $_SESSION['user_id'];
    $data = getRecommendedBooks($user_id, $limit, $offset, $exclude);
    $books = $data['items'] ?? [];

    $books = enrichBooksWithLocalRating($books);

    // Если книг всё равно нет, возвращаем популярные
    if (empty($books)) {
        $popular = getPopularBooks();
        $books = $popular['items'] ?? [];
        $books = array_slice($books, 0, $limit);
        $books = enrichBooksWithLocalRating($books);
    }

    echo json_encode([
        'success' => true,
        'books' => $books,
        'hasMore' => $data['hasMore'] ?? (count($books) >= $limit),
        'page' => $page
    ]);

} catch (Exception $e) {
    error_log("Ошибка получения рекомендаций: " . $e->getMessage());
    
    // Fallback: возвращаем популярные книги из БД
    try {
        $stmt = $pdo->prepare("SELECT * FROM books WHERE status = 'approved' AND author_status = 'published' ORDER BY rating DESC, ratings_count DESC LIMIT ?");
        $stmt->execute([$limit]);
        $fallbackBooks = $stmt->fetchAll();
        $books = [];
        foreach ($fallbackBooks as $fb) {
            $books[] = [
                'id' => $fb['google_books_id'],
                'volumeInfo' => [
                    'title' => $fb['title'],
                    'authors' => [$fb['author']],
                    'description' => $fb['description'],
                    'imageLinks' => ['thumbnail' => $fb['cover_url']],
                    'publishedDate' => $fb['published_date'],
                    'categories' => explode(', ', $fb['genre'] ?? ''),
                    'averageRating' => $fb['rating'],
                    'ratingsCount' => $fb['ratings_count']
                ],
                'is_user_submitted' => true
            ];
        }
        echo json_encode([
            'success' => true,
            'books' => $books,
            'hasMore' => count($books) >= $limit,
            'page' => $page,
            'fallback' => true
        ]);
    } catch (Exception $e2) {
        echo json_encode([
            'success' => false,
            'message' => 'Ошибка получения рекомендаций',
            'books' => [],
            'hasMore' => false
        ]);
    }
}
?>