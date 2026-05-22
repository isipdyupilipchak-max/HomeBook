<?php
include '../config.php';
checkAuth();

// DDOS защита
checkRateLimit('search_local', 30, 60);

header('Content-Type: application/json');

$query = trim($_GET['query'] ?? '');
$sort = $_GET['sort'] ?? 'relevance';
$year_from = $_GET['year_from'] ?? '';
$year_to = $_GET['year_to'] ?? '';
$genre = $_GET['genre'] ?? '';
$lang = $_GET['lang'] ?? '';
$start = intval($_GET['start'] ?? 0);
$limit = 8; // <-- изменено с 12 на 8

if (mb_strlen($query) < 2) {
    echo json_encode(['books' => []]);
    exit();
}

try {
    $sql = "SELECT * FROM books WHERE status = 'approved' AND author_status = 'published' ";
    $params = [];

    // Поиск по названию, автору, описанию
    $sql .= " AND (title LIKE ? OR author LIKE ? OR description LIKE ?) ";
    $like = "%{$query}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;

    // Год издания (первые 4 символа)
    if ($year_from) {
        $sql .= " AND SUBSTRING(published_date,1,4) >= ? ";
        $params[] = $year_from;
    }
    if ($year_to) {
        $sql .= " AND SUBSTRING(published_date,1,4) <= ? ";
        $params[] = $year_to;
    }

    // Жанр
    if ($genre) {
        $sql .= " AND genre LIKE ? ";
        $params[] = "%{$genre}%";
    }

    // Сортировка
    if ($sort === 'newest') {
        $sql .= " ORDER BY created_at DESC ";
    } else {
        $sql .= " ORDER BY rating DESC, created_at DESC ";
    }

    $sql .= " LIMIT {$limit} OFFSET {$start}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $books = [];
    foreach ($rows as $row) {
        $books[] = [
            'google_books_id' => $row['google_books_id'],
            'id' => $row['google_books_id'],
            'volumeInfo' => [
                'title' => $row['title'],
                'authors' => [$row['author']],
                'description' => $row['description'],
                'imageLinks' => ['thumbnail' => $row['cover_url']],
                'publishedDate' => $row['published_date'] ?? '',
                'categories' => explode(', ', $row['genre'] ?? ''),
                'averageRating' => $row['rating'],
                'ratingsCount' => $row['ratings_count'],
                'pageCount' => $row['page_count'] ?? 0
            ],
            'is_user_submitted' => true
        ];
    }

    echo json_encode(['books' => $books]);
} catch (Exception $e) {
    echo json_encode(['books' => [], 'error' => $e->getMessage()]);
}
?>