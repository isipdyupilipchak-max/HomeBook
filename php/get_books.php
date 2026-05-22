<?php
include '../config.php';
checkAuth();

header('Content-Type: application/json');

$type = $_GET['type'] ?? '';
$limit = intval($_GET['limit'] ?? 10);
$startIndex = intval($_GET['startIndex'] ?? 0);
$exclude = isset($_GET['exclude']) ? explode(',', $_GET['exclude']) : [];

try {
    switch ($type) {
        case 'new':
            $data = getMixedNewBooks($limit, $exclude);
            break;
        case 'popular':
            $data = getMixedPopularBooks($limit, $exclude);
            break;
        case 'recommended':
            $data = getRecommendedBooks($_SESSION['user_id'], $limit, $startIndex, $exclude);
            break;
        default:
            echo json_encode(['success' => false, 'message' => 'Неверный тип запроса']);
            exit();
    }

    $books = $data['items'] ?? [];
    $books = enrichBooksWithLocalRating($books);
    echo json_encode([
        'success' => true,
        'books' => $books,
        'total' => count($books),
        'hasMore' => $data['hasMore'] ?? false
    ]);

} catch (Exception $e) {
    error_log("Ошибка получения книг: " . $e->getMessage());
    $fallback_books = getFallbackBooksFromDB($limit, $exclude);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка сервера, но есть резервные данные',
        'books' => $fallback_books,
        'total' => count($fallback_books)
    ]);
}

function getFallbackBooksFromDB($limit, $exclude = []) {
    global $pdo;
    $sql = "SELECT * FROM books WHERE status = 'approved' AND author_status = 'published'";
    if (!empty($exclude)) {
        $placeholders = implode(',', array_fill(0, count($exclude), '?'));
        $sql .= " AND google_books_id NOT IN ($placeholders)";
    }
    $sql .= " ORDER BY created_at DESC LIMIT ?";
    $stmt = $pdo->prepare($sql);
    $params = $exclude;
    $params[] = $limit;
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $books = [];
    foreach ($rows as $row) {
        $books[] = [
            'id' => $row['google_books_id'],
            'volumeInfo' => [
                'title' => $row['title'],
                'authors' => [$row['author']],
                'description' => $row['description'],
                'imageLinks' => ['thumbnail' => $row['cover_url']],
                'publishedDate' => $row['published_date'] ?? '',
                'categories' => explode(', ', $row['genre'] ?? ''),
                'averageRating' => $row['rating'],
                'ratingsCount' => $row['ratings_count']
            ],
            'is_user_submitted' => (bool)$row['is_user_submitted']
        ];
    }
    return $books;
}

function getMixedNewBooks($limit, $exclude = []) {
    global $pdo;
    $currentYear = date('Y');
    $cacheKey = "mixed_new_books_{$currentYear}_{$limit}_" . md5(implode(',', $exclude));
    $cached = getCachedBooks($cacheKey, 3600);
    if ($cached && count($cached['items']) > 0) {
        return $cached;
    }

    $apiBooks = [];
    $years = [2024, 2025, 2026];
    foreach ($years as $year) {
        if ($year > $currentYear) continue;
        $query = "publishedDate:{$year}";
        $data = getBooksFromAPI($query, ['maxResults' => 15, 'orderBy' => 'newest', 'langRestrict' => 'ru']);
        if (isset($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $book) {
                if (!in_array($book['id'], $exclude)) {
                    $apiBooks[] = $book;
                }
            }
        }
        if (count($apiBooks) >= $limit) break;
    }

    if (count($apiBooks) < 3) {
        $sql = "SELECT * FROM books WHERE status = 'approved' AND author_status = 'published'";
        if (!empty($exclude)) {
            $placeholders = implode(',', array_fill(0, count($exclude), '?'));
            $sql .= " AND google_books_id NOT IN ($placeholders)";
        }
        $sql .= " ORDER BY created_at DESC LIMIT 10";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($exclude);
        $localBooks = $stmt->fetchAll();
        foreach ($localBooks as $lb) {
            $apiBooks[] = [
                'id' => $lb['google_books_id'],
                'volumeInfo' => [
                    'title' => $lb['title'],
                    'authors' => [$lb['author']],
                    'description' => $lb['description'],
                    'imageLinks' => ['thumbnail' => $lb['cover_url']],
                    'publishedDate' => $lb['published_date'] ?? '',
                    'categories' => explode(', ', $lb['genre'] ?? ''),
                    'averageRating' => $lb['rating'],
                    'ratingsCount' => $lb['ratings_count']
                ],
                'is_user_submitted' => (bool)$lb['is_user_submitted']
            ];
        }
    }

    $stmt = $pdo->prepare("SELECT * FROM books WHERE is_user_submitted = 1 AND status = 'approved' 
    AND author_status = 'published' ORDER BY created_at DESC LIMIT 3");
    $stmt->execute();
    $userBooks = $stmt->fetchAll();
    $userFormatted = [];
    foreach ($userBooks as $book) {
        if (!in_array($book['google_books_id'], $exclude)) {
            $userFormatted[] = [
                'id' => $book['google_books_id'],
                'volumeInfo' => [
                    'title' => $book['title'],
                    'authors' => [$book['author']],
                    'description' => $book['description'],
                    'imageLinks' => ['thumbnail' => $book['cover_url']],
                    'publishedDate' => $book['published_date'] ?? '',
                    'categories' => explode(', ', $book['genre'] ?? ''),
                    'averageRating' => $book['rating'],
                    'ratingsCount' => $book['ratings_count']
                ],
                'is_user_submitted' => true
            ];
        }
    }

    $allBooks = array_merge($apiBooks, $userFormatted);
    $unique = [];
    foreach ($allBooks as $book) {
        $id = $book['id'];
        if (!isset($unique[$id])) {
            $unique[$id] = $book;
        }
    }
    $allBooks = array_values($unique);
    shuffle($allBooks);
    $result = ['items' => array_slice($allBooks, 0, $limit)];
    setCachedBooks($cacheKey, $result);
    return $result;
}

function getMixedPopularBooks($limit, $exclude = []) {
    global $pdo;
    $cacheKey = "mixed_popular_books_{$limit}_" . md5(implode(',', $exclude));
    $cached = getCachedBooks($cacheKey, 3600);
    if ($cached && count($cached['items']) > 0) {
        return $cached;
    }

    $apiPopular = getPopularBooks();
    $apiBooks = $apiPopular['items'] ?? [];

    // Фильтрация по exclude
    $apiBooks = array_filter($apiBooks, function($book) use ($exclude) {
        return !in_array($book['id'], $exclude);
    });

    if (count($apiBooks) < 3) {
        $sql = "SELECT * FROM books WHERE status = 'approved' AND author_status = 'published' ORDER BY rating DESC, ratings_count DESC LIMIT 10";
        if (!empty($exclude)) {
            $placeholders = implode(',', array_fill(0, count($exclude), '?'));
            $sql = "SELECT * FROM books WHERE status = 'approved' AND author_status = 'published' AND google_books_id NOT IN ($placeholders) ORDER BY rating DESC, ratings_count DESC LIMIT 10";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($exclude);
        } else {
            $stmt = $pdo->prepare($sql);
            $stmt->execute();
        }
        $localPopular = $stmt->fetchAll();
        foreach ($localPopular as $book) {
            if (!in_array($book['google_books_id'], $exclude)) {
                $apiBooks[] = [
                    'id' => $book['google_books_id'],
                    'volumeInfo' => [
                        'title' => $book['title'],
                        'authors' => [$book['author']],
                        'description' => $book['description'],
                        'imageLinks' => ['thumbnail' => $book['cover_url']],
                        'publishedDate' => $book['published_date'] ?? '',
                        'categories' => explode(', ', $book['genre'] ?? ''),
                        'averageRating' => $book['rating'],
                        'ratingsCount' => $book['ratings_count']
                    ],
                    'is_user_submitted' => (bool)$book['is_user_submitted']
                ];
            }
        }
    }

    $stmt = $pdo->prepare("SELECT * FROM books WHERE is_user_submitted = 1 AND status = 'approved' AND author_status = 'published' AND rating IS NOT NULL ORDER BY rating DESC, ratings_count DESC LIMIT 5");
    $stmt->execute();
    $localPopular = $stmt->fetchAll();
    $localFormatted = [];
    foreach ($localPopular as $book) {
        if (!in_array($book['google_books_id'], $exclude)) {
            $localFormatted[] = [
                'id' => $book['google_books_id'],
                'volumeInfo' => [
                    'title' => $book['title'],
                    'authors' => [$book['author']],
                    'description' => $book['description'],
                    'imageLinks' => ['thumbnail' => $book['cover_url']],
                    'publishedDate' => $book['published_date'] ?? '',
                    'categories' => explode(', ', $book['genre'] ?? ''),
                    'averageRating' => $book['rating'],
                    'ratingsCount' => $book['ratings_count']
                ],
                'is_user_submitted' => true
            ];
        }
    }

    $allBooks = array_merge($apiBooks, $localFormatted);
    $unique = [];
    foreach ($allBooks as $book) {
        $id = $book['id'];
        if (!isset($unique[$id])) {
            $unique[$id] = $book;
        }
    }
    $allBooks = array_values($unique);
    usort($allBooks, function($a, $b) {
        $ratingA = $a['volumeInfo']['averageRating'] ?? 0;
        $ratingB = $b['volumeInfo']['averageRating'] ?? 0;
        return $ratingB <=> $ratingA;
    });
    $result = ['items' => array_slice($allBooks, 0, $limit)];
    setCachedBooks($cacheKey, $result);
    return $result;
}
?>