<?php
session_start();

// ---------- НАСТРОЙКИ SMTP ДЛЯ PHPMailer ----------
define('SMTP_HOST',   'smtp.gmail.com');        // SMTP сервер (для Gmail)
define('SMTP_PORT',   587);                     // порт TLS
define('SMTP_USER',   'isip_d.yu.pilipchak@mpt.ru');  // ваш email
define('SMTP_PASS',   'bhejjjeqhwbncxhe');     // пароль приложения
define('SMTP_FROM',   'noreply@homebook.com');
define('SMTP_FROM_NAME', 'HomeBook');
// ---------------------------------------------------

$host = 'localhost';
$dbname = 'homebook';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Ошибка подключения: " . $e->getMessage());
}

// ---------- CSRF Protection ----------
function generateCsrfToken()
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
// ------------------------------------

function ensureBookExists($google_books_id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT id FROM books WHERE google_books_id = ?");
    $stmt->execute([$google_books_id]);
    $existing_book = $stmt->fetch();
    if (!$existing_book) {
        $book_data = fetchBookDataFromAPI($google_books_id);
        $stmt = $pdo->prepare("INSERT INTO books (google_books_id, title, author, description, cover_url, published_date, genre, rating,
         ratings_count, page_count, status, author_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', 'published')");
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
        return $pdo->lastInsertId();
    }
    return $existing_book['id'];
}

function fetchBookDataFromAPI($book_id)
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

function formatPublishedDate($dateString)
{
    if (empty($dateString))
        return 'Неизвестно';
    $formats = ['Y-m-d', 'Y-m', 'Y'];
    foreach ($formats as $format) {
        $date = DateTime::createFromFormat($format, $dateString);
        if ($date !== false) {
            if ($format === 'Y') {
                return $date->format('Y');
            }
            $months = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
            $monthNum = $date->format('n') - 1;
            $month = $months[$monthNum];
            return $date->format('j') . ' ' . $month . ' ' . $date->format('Y');
        }
    }
    return $dateString;
}

function getCachedBooks($cacheKey, $expiry = 1800)
{
    $cacheFile = __DIR__ . '/cache/' . md5($cacheKey) . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $expiry) {
        return json_decode(file_get_contents($cacheFile), true);
    }
    return null;
}

function setCachedBooks($cacheKey, $data)
{
    $cacheDir = __DIR__ . '/cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/' . md5($cacheKey) . '.json';
    file_put_contents($cacheFile, json_encode($data));
}

function getBooksFromAPI($query, $params = [])
{
    $cacheKey = $query . '_' . json_encode($params);
    $cached = getCachedBooks($cacheKey, 1800);
    if ($cached) {
        return $cached;
    }

    $url = "https://www.googleapis.com/books/v1/volumes?q=" . urlencode($query);
    if (isset($params['maxResults']))
        $url .= "&maxResults=" . $params['maxResults'];
    if (isset($params['orderBy']))
        $url .= "&orderBy=" . $params['orderBy'];
    if (isset($params['startIndex']))
        $url .= "&startIndex=" . $params['startIndex'];
    $url .= "&langRestrict=" . ($params['langRestrict'] ?? 'ru,en');

    try {
        $context = stream_context_create([
            'http' => ['timeout' => 8, 'user_agent' => 'HomeBook/1.0'],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]
        ]);
        $response = @file_get_contents($url, false, $context);
        if ($response === FALSE) {
            error_log("API request failed for: " . $url);
            return ['items' => []];
        }
        $data = json_decode($response, true);
        if (!isset($data['items']) || !is_array($data['items'])) {
            $data['items'] = [];
        }
        setCachedBooks($cacheKey, $data);
        return $data;
    } catch (Exception $e) {
        error_log("API Error: " . $e->getMessage());
        return ['items' => []];
    }
}

function enrichBooksWithLocalRating($books)
{
    global $pdo;
    if (empty($books))
        return $books;
    $ids = [];
    foreach ($books as $book) {
        if (isset($book['id']))
            $ids[] = $book['id'];
    }
    if (empty($ids))
        return $books;
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT google_books_id, rating, ratings_count FROM books WHERE google_books_id IN ($placeholders)");
    $stmt->execute($ids);
    $ratings = [];
    while ($row = $stmt->fetch()) {
        $ratings[$row['google_books_id']] = $row;
    }
    foreach ($books as &$book) {
        $gid = $book['id'] ?? '';
        if ($gid && isset($ratings[$gid])) {
            if (!isset($book['volumeInfo']))
                $book['volumeInfo'] = [];
            $book['volumeInfo']['averageRating'] = (float) $ratings[$gid]['rating'];
            $book['volumeInfo']['ratingsCount'] = (int) $ratings[$gid]['ratings_count'];
        }
    }
    return $books;
}

function enrichBookWithLocalRating(&$book)
{
    global $pdo;
    if (!isset($book['id']))
        return;
    $stmt = $pdo->prepare("SELECT rating, ratings_count FROM books WHERE google_books_id = ?");
    $stmt->execute([$book['id']]);
    $local = $stmt->fetch();
    if ($local && $local['rating'] !== null) {
        if (!isset($book['volumeInfo']))
            $book['volumeInfo'] = [];
        $book['volumeInfo']['averageRating'] = (float) $local['rating'];
        $book['volumeInfo']['ratingsCount'] = (int) $local['ratings_count'];
    }
}

function translateText($text, $targetLang = 'ru') { return $text; }

$genre_mapping = [
    'Fiction' => 'Художественная литература',
    'Fantasy' => 'Фэнтези',
    'Science Fiction' => 'Научная фантастика',
    'Romance' => 'Роман',
    'Mystery' => 'Детектив',
    'Thriller' => 'Триллер',
    'Biography' => 'Биография',
    'History' => 'История',
    'fiction' => 'Художественная литература',
    'fantasy' => 'Фэнтези',
    'science fiction' => 'Научная фантастика',
    'romance' => 'Роман',
    'mystery' => 'Детектив',
    'thriller' => 'Триллер',
    'biography' => 'Биография',
    'history' => 'История',
    'Adventure' => 'Приключения',
    'Horror' => 'Ужасы',
    'Children' => 'Детская литература',
    'Young Adult' => 'Для молодежи',
    'Classic' => 'Классика',
    'Contemporary' => 'Современная литература',
    'Literary' => 'Художественная литература',
    'Nonfiction' => 'Нон-фикшн',
    'Business' => 'Бизнес',
    'Science' => 'Наука',
    'Technology' => 'Технологии',
    'Art' => 'Искусство',
    'Philosophy' => 'Философия',
    'Psychology' => 'Психология',
    'Religion' => 'Религия',
    'Self Help' => 'Саморазвитие',
    'Literary Collections' => 'Литературные сборники',
    'Russian & Soviet' => 'Русская и советская литература'
];

function mapGenre($genre)
{
    global $genre_mapping;
    if (is_array($genre)) {
        $mapped = [];
        foreach ($genre as $g) {
            $cleanGenre = trim($g);
            $mapped[] = $genre_mapping[$cleanGenre] ?? $cleanGenre;
        }
        return implode(', ', $mapped);
    }
    $cleanGenre = trim($genre);
    return $genre_mapping[$cleanGenre] ?? $cleanGenre;
}

function cleanDescription($description)
{
    if (!$description)
        return 'Описание отсутствует';
    $cleaned = strip_tags($description);
    $cleaned = html_entity_decode($cleaned, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $cleaned = preg_replace('/\s+/', ' ', $cleaned);
    $cleaned = preg_replace('/(\n\s*){2,}/', "\n\n", $cleaned);
    if (strlen($cleaned) > 2000)
        $cleaned = substr($cleaned, 0, 2000) . '...';
    return trim($cleaned);
}

function getYearFromDate($date)
{
    if (!$date)
        return 'Неизвестно';
    $year = substr($date, 0, 4);
    return is_numeric($year) ? $year : 'Неизвестно';
}

function checkAuth()
{
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../login.php');
        exit();
    }
    return true;
}

function getUserFolders($user_id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM user_folders WHERE user_id = ? ORDER BY name");
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

function createUserFolder($user_id, $name)
{
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO user_folders (user_id, name) VALUES (?, ?)");
        return $stmt->execute([$user_id, $name]);
    } catch (PDOException $e) {
        return false;
    }
}

function isBookInFavorites($user_id, $google_books_id, $folder_id = null)
{
    global $pdo;
    if ($folder_id) {
        $stmt = $pdo->prepare("SELECT id FROM user_favorite_books WHERE user_id = ? AND google_books_id = ? AND folder_id = ?");
        $stmt->execute([$user_id, $google_books_id, $folder_id]);
    } else {
        $stmt = $pdo->prepare("SELECT id FROM user_favorite_books WHERE user_id = ? AND google_books_id = ?");
        $stmt->execute([$user_id, $google_books_id]);
    }
    return $stmt->fetch() ? true : false;
}

function addBookToFavorites($user_id, $google_books_id, $folder_id)
{
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO user_favorite_books (user_id, google_books_id, folder_id) VALUES (?, ?, ?)");
        return $stmt->execute([$user_id, $google_books_id, $folder_id]);
    } catch (PDOException $e) {
        return false;
    }
}

function removeBookFromFavorites($user_id, $google_books_id, $folder_id)
{
    global $pdo;
    $stmt = $pdo->prepare("DELETE FROM user_favorite_books WHERE user_id = ? AND google_books_id = ? AND folder_id = ?");
    return $stmt->execute([$user_id, $google_books_id, $folder_id]);
}

function getBookFavoriteFolders($user_id, $google_books_id)
{
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT uf.* FROM user_folders uf 
        JOIN user_favorite_books ufb ON uf.id = ufb.folder_id 
        WHERE ufb.user_id = ? AND ufb.google_books_id = ?
    ");
    $stmt->execute([$user_id, $google_books_id]);
    return $stmt->fetchAll();
}

function isAdmin()
{
    return isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1;
}

function isOriginalBook($bookInfo)
{
    $language = $bookInfo['language'] ?? '';
    $originalAuthors = [
        'Лев Толстой',
        'Фёдор Достоевский',
        'Александр Пушкин',
        'Антон Чехов',
        'Николай Гоголь',
        'Иван Тургенев',
        'Михаил Лермонтов',
        'Александр Грибоедов',
        'Джоан Роулинг',
        'Джон Толкин',
        'Джордж Оруэлл',
        'Эрнест Хемингуэй',
        'Марк Твен',
        'Чарльз Диккенс',
        'Уильям Шекспир'
    ];
    $originalTitles = [
        'Война и мир',
        'Анна Каренина',
        'Преступление и наказание',
        'Идиот',
        'Евгений Онегин',
        'Герой нашего времени',
        'Горе от ума',
        'Мёртвые души',
        'Гарри Поттер',
        'Властелин колец',
        '1984',
        'Старик и море',
        'Приключения Тома Сойера',
        'Оливер Твист',
        'Гамлет'
    ];
    $author = $bookInfo['authors'][0] ?? '';
    $title = $bookInfo['title'] ?? '';
    if ($language === 'ru') {
        foreach ($originalAuthors as $originalAuthor) {
            if (stripos($author, $originalAuthor) !== false)
                return true;
        }
        foreach ($originalTitles as $originalTitle) {
            if (stripos($title, $originalTitle) !== false)
                return true;
        }
    }
    if ($language === 'en') {
        $englishOriginalAuthors = [
            'J.K. Rowling',
            'J.R.R. Tolkien',
            'George Orwell',
            'Ernest Hemingway',
            'Mark Twain',
            'Charles Dickens',
            'William Shakespeare',
            'Jane Austen',
            'Stephen King',
            'Agatha Christie'
        ];
        foreach ($englishOriginalAuthors as $englishAuthor) {
            if (stripos($author, $englishAuthor) !== false)
                return true;
        }
    }
    return false;
}

function getNewBooks()
{
    $currentYear = date('Y');
    $cacheKey = "new_books_{$currentYear}";
    $cached = getCachedBooks($cacheKey, 3600);
    if ($cached)
        return $cached;
    $all_books = [];
    $years = [2024, 2025, 2026];
    foreach ($years as $year) {
        if ($year > $currentYear)
            continue;
        $query = "publishedDate:{$year}";
        $data = getBooksFromAPI($query, ['maxResults' => 15, 'orderBy' => 'newest', 'langRestrict' => 'ru']);
        if (isset($data['items'])) {
            foreach ($data['items'] as $book) {
                if (isset($book['volumeInfo']['publishedDate'])) {
                    $bookYear = intval(substr($book['volumeInfo']['publishedDate'], 0, 4));
                    if ($bookYear >= 2024 && $bookYear <= 2026)
                        $all_books[] = $book;
                } else {
                    $all_books[] = $book;
                }
            }
        }
        if (count($all_books) >= 20)
            break;
    }
    if (count($all_books) < 10) {
        $query = "subject:fiction";
        $data = getBooksFromAPI($query, ['maxResults' => 15, 'orderBy' => 'newest', 'langRestrict' => 'ru']);
        if (isset($data['items'])) {
            foreach ($data['items'] as $book) {
                if (isset($book['volumeInfo']['publishedDate'])) {
                    $bookYear = intval(substr($book['volumeInfo']['publishedDate'], 0, 4));
                    if ($bookYear >= 2024 && $bookYear <= 2026)
                        $all_books[] = $book;
                }
            }
            if (empty($all_books))
                $all_books = array_slice($data['items'], 0, 10);
        }
    }
    $unique = [];
    foreach ($all_books as $book) {
        $id = $book['id'] ?? '';
        if ($id && !isset($unique[$id]))
            $unique[$id] = $book;
    }
    $result = ['items' => array_slice(array_values($unique), 0, 10)];
    setCachedBooks($cacheKey, $result);
    return $result;
}

function getPopularBooks()
{
    $cacheKey = "popular_books_v4";
    $cached = getCachedBooks($cacheKey, 3600);
    if ($cached)
        return $cached;
    $popularQueries = ['subject:fiction', 'bestseller+2024', 'recommended+books', 'award+winning+books'];
    $all_books = [];
    foreach ($popularQueries as $query) {
        $data = getBooksFromAPI($query, ['maxResults' => 10, 'langRestrict' => 'ru']);
        if (isset($data['items'])) {
            usort($data['items'], function ($a, $b) {
                $ratingA = $a['volumeInfo']['averageRating'] ?? 0;
                $ratingB = $b['volumeInfo']['averageRating'] ?? 0;
                $countA = $a['volumeInfo']['ratingsCount'] ?? 0;
                $countB = $b['volumeInfo']['ratingsCount'] ?? 0;
                if ($ratingA != $ratingB)
                    return $ratingB <=> $ratingA;
                return $countB <=> $countA;
            });
            $all_books = array_merge($all_books, $data['items']);
        }
        if (count($all_books) >= 15)
            break;
    }
    $unique = [];
    foreach ($all_books as $book) {
        $id = $book['id'] ?? '';
        if ($id && !isset($unique[$id]))
            $unique[$id] = $book;
    }
    $sorted = array_values($unique);
    usort($sorted, function ($a, $b) {
        $ratingA = $a['volumeInfo']['averageRating'] ?? 0;
        $ratingB = $b['volumeInfo']['averageRating'] ?? 0;
        $countA = $a['volumeInfo']['ratingsCount'] ?? 0;
        $countB = $b['volumeInfo']['ratingsCount'] ?? 0;
        $scoreA = $ratingA * (1 + log10($countA + 1));
        $scoreB = $ratingB * (1 + log10($countB + 1));
        return $scoreB <=> $scoreA;
    });
    $result = ['items' => array_slice($sorted, 0, 10)];
    setCachedBooks($cacheKey, $result);
    return $result;
}
function getRecommendedBooks($user_id, $limit = 9, $startIndex = 0, $exclude = [])
{
    global $pdo;
    $cacheKey = "recommended_v5_{$user_id}_{$limit}_{$startIndex}_" . md5(implode(',', $exclude));
    $cached = getCachedBooks($cacheKey, 1800);
    if ($cached && count($cached['items']) >= $limit) {
        return $cached;
    }
    
    $recommendedBooks = [];
    $topGenres = [];
    $topAuthor = null;
    $hasUserBooks = false;
    
    // Получаем книги пользователя (до 30)
    $stmt = $pdo->prepare("
        SELECT b.genre, b.author 
        FROM user_books ub 
        JOIN books b ON ub.book_id = b.id 
        WHERE ub.user_id = ? 
        AND (b.genre IS NOT NULL AND b.genre != '')
        ORDER BY ub.created_at DESC 
        LIMIT 30
    ");
    $stmt->execute([$user_id]);
    $userBooks = $stmt->fetchAll();
    
    if (count($userBooks) > 0) {
        $hasUserBooks = true;
        $genresFreq = [];
        $authorsFreq = [];
        foreach ($userBooks as $book) {
            if (!empty($book['genre'])) {
                $bookGenres = explode(',', $book['genre']);
                foreach ($bookGenres as $g) {
                    $clean = trim($g);
                    if (strlen($clean) > 2) {
                        $genresFreq[$clean] = ($genresFreq[$clean] ?? 0) + 1;
                    }
                }
            }
            if (!empty($book['author'])) {
                $bookAuthors = explode(',', $book['author']);
                foreach ($bookAuthors as $a) {
                    $clean = trim($a);
                    if (strlen($clean) > 2) {
                        $authorsFreq[$clean] = ($authorsFreq[$clean] ?? 0) + 1;
                    }
                }
            }
        }
        arsort($genresFreq);
        arsort($authorsFreq);
        $topGenres = array_slice(array_keys($genresFreq), 0, 3);
        $topAuthor = !empty($authorsFreq) ? array_keys($authorsFreq)[0] : null;
    }
    
    // Базовый SQL
    $sql = "SELECT * FROM books WHERE status = 'approved' AND author_status = 'published'";
    $params = [];
    
    if (!empty($topGenres)) {
        $conditions = [];
        foreach ($topGenres as $g) {
            $conditions[] = "genre LIKE ?";
            $params[] = "%$g%";
        }
        $sql .= " AND (" . implode(" OR ", $conditions) . ")";
    } elseif (!empty($topAuthor)) {
        $sql .= " AND author LIKE ?";
        $params[] = "%$topAuthor%";
    }
    
    // Исключаем книги, которые уже показаны в других блоках
    if (!empty($exclude)) {
        $placeholders = implode(',', array_fill(0, count($exclude), '?'));
        $sql .= " AND google_books_id NOT IN ($placeholders)";
        $params = array_merge($params, $exclude);
    }
    
    $sql .= " ORDER BY rating DESC, created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $startIndex;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $localBooks = $stmt->fetchAll();
    
    foreach ($localBooks as $lb) {
        $recommendedBooks[] = [
            'id' => $lb['google_books_id'],
            'volumeInfo' => [
                'title' => $lb['title'],
                'authors' => [$lb['author']],
                'description' => $lb['description'],
                'imageLinks' => ['thumbnail' => $lb['cover_url']],
                'publishedDate' => $lb['published_date'],
                'categories' => explode(', ', $lb['genre'] ?? ''),
                'averageRating' => $lb['rating'],
                'ratingsCount' => $lb['ratings_count']
            ],
            'is_user_submitted' => true
        ];
    }
    
    // Если не хватило – добираем популярными из БД без учёта жанров
    if (count($recommendedBooks) < $limit) {
        $need = $limit - count($recommendedBooks);
        $excludeIds = array_merge($exclude, array_column($recommendedBooks, 'id'));
        $fallbackSql = "SELECT * FROM books WHERE status = 'approved' AND author_status = 'published'";
        if (!empty($excludeIds)) {
            $placeholders = implode(',', array_fill(0, count($excludeIds), '?'));
            $fallbackSql .= " AND google_books_id NOT IN ($placeholders)";
            $stmt = $pdo->prepare($fallbackSql . " ORDER BY rating DESC, ratings_count DESC LIMIT ?");
            $stmt->execute(array_merge($excludeIds, [$need]));
        } else {
            $stmt = $pdo->prepare($fallbackSql . " ORDER BY rating DESC, ratings_count DESC LIMIT ?");
            $stmt->execute([$need]);
        }
        $fallbackBooks = $stmt->fetchAll();
        foreach ($fallbackBooks as $fb) {
            $recommendedBooks[] = [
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
    }
    
    // Последний резерв: если вообще нет книг, берём случайные
    if (count($recommendedBooks) == 0) {
        $stmt = $pdo->prepare("SELECT * FROM books WHERE status = 'approved' AND author_status = 'published' ORDER BY RAND() LIMIT ?");
        $stmt->execute([$limit]);
        $randomBooks = $stmt->fetchAll();
        foreach ($randomBooks as $rb) {
            $recommendedBooks[] = [
                'id' => $rb['google_books_id'],
                'volumeInfo' => [
                    'title' => $rb['title'],
                    'authors' => [$rb['author']],
                    'description' => $rb['description'],
                    'imageLinks' => ['thumbnail' => $rb['cover_url']],
                    'publishedDate' => $rb['published_date'],
                    'categories' => explode(', ', $rb['genre'] ?? ''),
                    'averageRating' => $rb['rating'],
                    'ratingsCount' => $rb['ratings_count']
                ],
                'is_user_submitted' => true
            ];
        }
    }
    
    $recommendedBooks = array_slice($recommendedBooks, 0, $limit);
    $hasMore = count($localBooks) >= $limit; // упрощённо
    $recommendedBooks = enrichBooksWithLocalRating($recommendedBooks);
    $result = ['items' => $recommendedBooks, 'hasMore' => $hasMore];
    setCachedBooks($cacheKey, $result);
    return $result;
}
function makeApiRequest($url, $timeout = 10)
{
    $context = stream_context_create([
        'http' => ['timeout' => $timeout, 'user_agent' => 'HomeBook/1.0']
    ]);
    $response = @file_get_contents($url, false, $context);
    if ($response === FALSE) {
        $error = error_get_last();
        throw new Exception("API request failed: " . ($error['message'] ?? 'Unknown error'));
    }
    return $response;
}

function improveCoverQuality($coverUrl)
{
    if (!$coverUrl || $coverUrl === 'images/default-book.jpg')
        return $coverUrl;
    $improvedUrl = str_replace(['&edge=curl', '&fife=w300-h450'], '', $coverUrl);
    if (strpos($improvedUrl, 'googleusercontent.com') !== false) {
        if (strpos($improvedUrl, '?') === false)
            $improvedUrl .= '?fife=w400-h600';
        else
            $improvedUrl .= '&fife=w400-h600';
    }
    return str_replace('http://', 'https://', $improvedUrl);
}

function updateBookOverallRating($google_books_id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT AVG(rating) as avg_rating, COUNT(*) as cnt FROM book_comments WHERE google_books_id = ?");
    $stmt->execute([$google_books_id]);
    $local = $stmt->fetch();
    $local_avg = $local['avg_rating'] ? (float) $local['avg_rating'] : null;
    $local_cnt = (int) $local['cnt'];

    $stmt = $pdo->prepare("SELECT rating, ratings_count FROM books WHERE google_books_id = ?");
    $stmt->execute([$google_books_id]);
    $book = $stmt->fetch();
    $google_rating = $book && $book['rating'] ? (float) $book['rating'] : null;
    $google_count = $book ? (int) $book['ratings_count'] : 0;

    $total_rating = null;
    $total_count = 0;
    if ($google_rating !== null && $google_count > 0) {
        $total_rating = $google_rating * $google_count;
        $total_count = $google_count;
    }
    if ($local_avg !== null && $local_cnt > 0) {
        if ($total_rating === null) {
            $total_rating = $local_avg * $local_cnt;
            $total_count = $local_cnt;
        } else {
            $total_rating += $local_avg * $local_cnt;
            $total_count += $local_cnt;
        }
    }
    $overall_rating = $total_count > 0 ? $total_rating / $total_count : null;

    if ($book) {
        $stmt = $pdo->prepare("UPDATE books SET rating = ?, ratings_count = ? WHERE google_books_id = ?");
        $stmt->execute([$overall_rating, $total_count, $google_books_id]);
    }
}

function getBookChapters($book_id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM book_chapters WHERE book_id = ? ORDER BY chapter_number");
    $stmt->execute([$book_id]);
    return $stmt->fetchAll();
}

function getSimilarBooks($genres, $author, $excludeId, $limit = 9)
{
    global $pdo;
    
    $cacheKey = 'similar_v2_' . md5(implode(',', $genres) . '|' . $author . '|' . $excludeId . '|' . $limit);
    $cached = getCachedBooks($cacheKey, 86400);
    if ($cached && count($cached['items']) >= $limit) {
        return array_slice($cached['items'], 0, $limit);
    }
    
    $collected = [];
    $queries = [];
    $genresToUse = array_slice($genres, 0, 3);
    foreach ($genresToUse as $g) {
        $cleanGenre = trim(preg_replace('/[^\p{L}\s]/u', '', $g));
        if (strlen($cleanGenre) > 2) {
            $queries[] = 'subject:' . urlencode($cleanGenre);
        }
    }
    if (!empty($author) && strlen($author) > 2) {
        $cleanAuthor = trim(preg_replace('/[^\p{L}\s]/u', '', $author));
        if (strlen($cleanAuthor) > 2) {
            $queries[] = 'inauthor:' . urlencode($cleanAuthor);
        }
    }
    if (empty($queries)) {
        $queries[] = 'subject:fiction';
    }
    
    $needed = $limit;
    foreach ($queries as $query) {
        if (count($collected) >= $needed) break;
        $data = getBooksFromAPI($query, ['maxResults' => 12, 'langRestrict' => 'ru']);
        if (!empty($data['items'])) {
            foreach ($data['items'] as $book) {
                $bookId = $book['id'] ?? '';
                if ($bookId && $bookId !== $excludeId && !isset($collected[$bookId])) {
                    $collected[$bookId] = $book;
                }
                if (count($collected) >= $needed) break;
            }
        }
    }
    
    if (count($collected) < $needed) {
        $sql = "SELECT * FROM books WHERE status = 'approved' AND author_status = 'published' AND google_books_id != ?";
        $params = [$excludeId];
        $conditions = [];
        if (!empty($genresToUse)) {
            foreach ($genresToUse as $g) {
                $conditions[] = "genre LIKE ?";
                $params[] = "%$g%";
            }
            $sql .= " AND (" . implode(" OR ", $conditions) . ")";
        } elseif (!empty($author)) {
            $sql .= " AND author LIKE ?";
            $params[] = "%$author%";
        }
        $sql .= " ORDER BY rating DESC, created_at DESC LIMIT ?";
        $params[] = $needed - count($collected);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $localBooks = $stmt->fetchAll();
        foreach ($localBooks as $lb) {
            $bookId = $lb['google_books_id'];
            if (!isset($collected[$bookId])) {
                $collected[$bookId] = [
                    'id' => $bookId,
                    'volumeInfo' => [
                        'title' => $lb['title'],
                        'authors' => [$lb['author']],
                        'description' => $lb['description'],
                        'imageLinks' => ['thumbnail' => $lb['cover_url']],
                        'publishedDate' => $lb['published_date'],
                        'categories' => explode(', ', $lb['genre'] ?? ''),
                        'averageRating' => $lb['rating'],
                        'ratingsCount' => $lb['ratings_count']
                    ],
                    'is_user_submitted' => true
                ];
            }
            if (count($collected) >= $needed) break;
        }
    }
    
    if (count($collected) < $needed) {
        $popular = getPopularBooks();
        $popularBooks = $popular['items'] ?? [];
        foreach ($popularBooks as $book) {
            $bookId = $book['id'] ?? '';
            if ($bookId && $bookId !== $excludeId && !isset($collected[$bookId])) {
                $collected[$bookId] = $book;
                if (count($collected) >= $needed) break;
            }
        }
    }
    
    $result = array_slice(array_values($collected), 0, $limit);
    $result = enrichBooksWithLocalRating($result);
    setCachedBooks($cacheKey, ['items' => $result]);
    return $result;
}

function checkRateLimit($endpoint, $maxRequests = 10, $timeWindow = 60) {
    global $pdo;
    $ip = $_SERVER['REMOTE_ADDR'];
    $timeLimit = date('Y-m-d H:i:s', time() - $timeWindow);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM request_log 
                           WHERE ip = ? AND endpoint = ? AND timestamp > ?");
    $stmt->execute([$ip, $endpoint, $timeLimit]);
    $count = $stmt->fetchColumn();
    $stmt = $pdo->prepare("INSERT INTO request_log (ip, endpoint) VALUES (?, ?)");
    $stmt->execute([$ip, $endpoint]);
    if ($count >= $maxRequests) {
        http_response_code(429);
        die(json_encode(['success' => false, 'message' => 'Слишком много запросов. Подождите немного.']));
    }
    return true;
}

// ========== ИСПРАВЛЕННАЯ ФУНКЦИЯ ОТПРАВКИ ПИСЕМ (PHPMailer) ==========
function sendVerificationEmail($email, $token, $username) {
    // Исправленные пути: добавляем подпапку /src/
    require_once __DIR__ . '/PHPMailer/src/Exception.php';
    require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/PHPMailer/src/SMTP.php';

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        // Настройки сервера
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;

        // Отправитель и получатель
        $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
        $mail->addAddress($email, $username);

        // Контент письма (HTML)
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $subject = "=?UTF-8?B?" . base64_encode("Подтверждение регистрации на HomeBook") . "?=";
        $mail->Subject = $subject;

        // Определяем базовый URL сайта с учётом подпапки
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
        $host = $_SERVER['HTTP_HOST'];
        $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
        // Если скрипт находится в корне, dirname вернёт '/', убираем лишние слэши
        $basePath = ($scriptDir == '/' || $scriptDir == '\\') ? '' : $scriptDir;
        $baseUrl = $protocol . "://" . $host . $basePath;
        // Формируем полную ссылку на verify.php
        $verifyLink = rtrim($baseUrl, '/') . "/verify.php?token=" . urlencode($token) . "&email=" . urlencode($email);

        $htmlMessage = "
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Подтверждение регистрации</title>
        </head>
        <body style='font-family: Arial, sans-serif; background-color: #f8f4ea; padding: 20px;'>
            <div style='max-width: 600px; margin: 0 auto; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.1);'>
                <div style='background-color: #8b5a2b; padding: 20px; text-align: center;'>
                    <h1 style='color: white; margin: 0;'>HomeBook</h1>
                </div>
                <div style='padding: 30px 25px;'>
                    <h2 style='color: #4a2e1b;'>Здравствуйте, $username!</h2>
                    <p style='font-size: 16px; line-height: 1.5; color: #333;'>Спасибо за регистрацию на нашем сайте. Для завершения создания аккаунта, пожалуйста, подтвердите свой email, перейдя по ссылке ниже:</p>
                    <p style='text-align: center; margin: 30px 0;'>
                        <a href='$verifyLink' style='background-color: #8b5a2b; color: white; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold;'>Подтвердить email</a>
                    </p>
                    <p style='font-size: 14px; color: #666;'>Если вы не регистрировались на HomeBook, просто проигнорируйте это письмо.</p>
                    <hr style='border: none; border-top: 1px solid #eee; margin: 20px 0;'>
                    <p style='font-size: 12px; color: #999;'>Это письмо сгенерировано автоматически. Пожалуйста, не отвечайте на него.</p>
                </div>
            </div>
        </body>
        </html>
        ";
        $mail->Body    = $htmlMessage;
        $mail->AltBody = "Здравствуйте, $username!\n\nСпасибо за регистрацию на HomeBook. Для подтверждения email перейдите по ссылке:\n$verifyLink\n\nЕсли вы не регистрировались, проигнорируйте это письмо.";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Ошибка отправки письма: " . $mail->ErrorInfo);
        return false;
    }
}
?>