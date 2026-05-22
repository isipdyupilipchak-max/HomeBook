<?php
include '../config.php';
checkAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../add_book.php');
    exit();
}

// CSRF
$token = $_POST['csrf_token'] ?? '';
if (!verifyCsrfToken($token)) {
    $_SESSION['error'] = 'Ошибка безопасности. Попробуйте снова.';
    header('Location: ../add_book.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$submit_action = $_POST['submit_action'] ?? 'publish';   // 'draft' или 'publish'

// Имя автора
$stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$author_name = trim($user['first_name'] . ' ' . $user['last_name']);

$title = trim($_POST['title'] ?? '');
$coauthors = trim($_POST['coauthors'] ?? '');
$description = trim($_POST['description'] ?? '');
$age_rating = $_POST['age_rating'] ?? '0+';
$genres_str = $_POST['genres'] ?? '';
$tags_str = $_POST['tags'] ?? '';
$chapter_titles = $_POST['chapter_titles'] ?? [];
$chapter_files = $_FILES['chapter_files'] ?? [];

$genres = array_filter(array_map('trim', explode(',', $genres_str)));
$tags = array_filter(array_map('trim', explode(',', $tags_str)));

// Валидация
$errors = [];
if (empty($title))
    $errors[] = 'Название книги обязательно';
if (mb_strlen($description) < 70)
    $errors[] = 'Аннотация должна быть не менее 70 символов';
if (count($genres) < 1 || count($genres) > 3)
    $errors[] = 'Выберите от 1 до 3 жанров';
if (count($tags) > 5)
    $errors[] = 'Максимум 5 тегов';
if (!isset($_FILES['cover_image']) || $_FILES['cover_image']['error'] !== UPLOAD_ERR_OK) {
    $errors[] = 'Загрузите обложку книги';
} else {
    $allowed_mime = ['image/jpeg', 'image/png'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $_FILES['cover_image']['tmp_name']);
    if (!in_array($mime, $allowed_mime)) {
        $errors[] = 'Обложка должна быть в формате JPG или PNG';
    } elseif ($_FILES['cover_image']['size'] > 20 * 1024 * 1024) {
        $errors[] = 'Обложка не должна превышать 20 МБ';
    }
}
$has_chapter_file = false;
foreach ($chapter_files['error'] as $err) {
    if ($err === UPLOAD_ERR_OK) {
        $has_chapter_file = true;
        break;
    }
}
if (!$has_chapter_file)
    $errors[] = 'Загрузите хотя бы один файл главы (DOCX или FB2)';

if (!empty($errors)) {
    $_SESSION['error'] = implode('<br>', $errors);
    header('Location: ../add_book.php');
    exit();
}

// Сохранение обложки
$cover_path = '../images/default-book.jpg';
$upload_dir = '../images/user_covers/';
if (!is_dir($upload_dir))
    mkdir($upload_dir, 0777, true);
$ext = pathinfo($_FILES['cover_image']['name'], PATHINFO_EXTENSION);
$cover_filename = 'cover_' . uniqid() . '.' . $ext;
$cover_dest = $upload_dir . $cover_filename;
if (!move_uploaded_file($_FILES['cover_image']['tmp_name'], $cover_dest)) {
    $_SESSION['error'] = 'Не удалось сохранить обложку.';
    header('Location: ../add_book.php');
    exit();
}
$cover_path = 'images/user_covers/' . $cover_filename;

// Автор
$stmt = $pdo->prepare("SELECT id FROM authors WHERE name = ?");
$stmt->execute([$author_name]);
$author = $stmt->fetch();
if (!$author) {
    $stmt = $pdo->prepare("INSERT INTO authors (name, bio, created_at, user_id) VALUES (?, '', NOW(), ?)");
    $stmt->execute([$author_name, $user_id]);
    $author_id = $pdo->lastInsertId();
} else {
    $author_id = $author['id'];
}

$full_author = $author_name . ($coauthors ? '; ' . $coauthors : '');
$genre_str_db = implode(', ', $genres);
$tags_str_db = implode(', ', $tags);
$google_id = 'user_' . uniqid();

// Определение статусов
if ($submit_action === 'draft') {
    $status = 'pending';          // книга создана, но может быть ещё доработана
    $author_status = 'draft';     // черновик
    $redirect_type = 'draft';
} else {
    $status = 'pending';
    $author_status = 'pending';   // ожидает модерации
    $redirect_type = 'submitted';
}

// Вставка книги
$stmt = $pdo->prepare("INSERT INTO books (
    google_books_id, title, author, description, cover_url, genre, age_rating, tags,
    submitted_by_user_id, is_user_submitted, status, author_status, owner_user_id, author_id, published_date
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?)");
$stmt->execute([
    $google_id,
    $title,
    $full_author,
    $description,
    $cover_path,
    $genre_str_db,
    $age_rating,
    $tags_str_db,
    $user_id,
    $status,
    $author_status,
    $user_id,
    $author_id,
    date('Y-m-d')
]);
$book_id = $pdo->lastInsertId();

// Сохранение глав
$chapters_dir = '../uploads/chapters/' . $book_id . '/';
if (!is_dir($chapters_dir))
    mkdir($chapters_dir, 0777, true);
foreach ($chapter_titles as $idx => $chap_title) {
    if ($chapter_files['error'][$idx] !== UPLOAD_ERR_OK)
        continue;
    $file = $chapter_files['tmp_name'][$idx];
    $original_name = $chapter_files['name'][$idx];
    $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['docx', 'fb2', 'pdf']))
        continue;
    $filename = 'chapter_' . ($idx + 1) . '.' . $ext;
    $dest = $chapters_dir . $filename;
    if (move_uploaded_file($file, $dest)) {
        $stmt2 = $pdo->prepare("INSERT INTO book_chapters (book_id, chapter_number, title, file_path) VALUES (?, ?, ?, ?)");
        $stmt2->execute([$book_id, $idx + 1, $chap_title, $dest]);
    }
}

// Переход на страницу успеха
header('Location: ../book_submitted.php?type=' . $redirect_type);
exit();