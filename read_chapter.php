<?php
include 'config.php';
checkAuth();

$chapter_id = (int) ($_GET['id'] ?? 0);
if (!$chapter_id)
    die('Не указан ID главы');

$stmt = $pdo->prepare("SELECT bc.*, b.title as book_title FROM book_chapters bc JOIN books b ON bc.book_id = b.id WHERE bc.id = ?");
$stmt->execute([$chapter_id]);
$chapter = $stmt->fetch();
if (!$chapter)
    die('Глава не найдена');

$file_path = $chapter['file_path'];
$ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
$content = '';

if ($ext === 'txt') {
    $content = file_get_contents($file_path);
    if ($content === false)
        $content = 'Не удалось прочитать файл';
} elseif ($ext === 'html' || $ext === 'htm') {
    $content = file_get_contents($file_path);
} elseif ($ext === 'fb2') {
    $xml = simplexml_load_file($file_path);
    if ($xml) {
        $ns = $xml->getNamespaces(true);
        $body = $xml->children($ns[''])->body;
        if ($body) {
            $content = '';
            foreach ($body->section as $section) {
                $content .= '<h3>' . (string) $section->title . '</h3>';
                foreach ($section->p as $p) {
                    $content .= '<p>' . (string) $p . '</p>';
                }
            }
        } else {
            $content = 'Не удалось распарсить FB2';
        }
    } else {
        $content = 'Ошибка чтения FB2 файла';
    }
} elseif ($ext === 'pdf') {
    // Для PDF – не выводим текст, а используем iframe
    $content = '<embed src="' . htmlspecialchars($file_path) . '" type="application/pdf" width="100%" height="800px" />';
} else {
    $content = '<p>Формат файла не поддерживается для онлайн-чтения. Пожалуйста, скачайте файл, чтобы прочитать главу.</p>';
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Чтение: <?php echo htmlspecialchars($chapter['title']); ?></title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <header id="header-container"></header>
    <main class="main-content">
        <div class="reading-container">
            <h1><?php echo htmlspecialchars($chapter['title']); ?></h1>
            <p>Книга: <?php echo htmlspecialchars($chapter['book_title']); ?></p>
            <hr>
            <div class="reading-content">
                <?php if ($ext === 'pdf'): ?>
                    <?php echo $content; ?>
                <?php elseif ($ext === 'html' || $ext === 'htm'): ?>
                    <?php echo $content; ?>
                <?php else: ?>
                    <?php echo nl2br(htmlspecialchars($content)); ?>
                <?php endif; ?>
            </div>
            <p><a href="book_chapters.php?book_id=<?php echo $chapter['book_id']; ?>" class="btn-secondary">← Ко всем главам</a></p>
            <p><a href="<?php echo htmlspecialchars($file_path); ?>" download class="btn-primary">⬇️ Скачать главу</a></p>
        </div>
    </main>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });
    </script>
</body>
</html>