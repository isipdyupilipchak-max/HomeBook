<?php
include 'config.php';
checkAuth();

$book_id = (int) $_GET['id'];
$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM books WHERE id = ?");
$stmt->execute([$book_id]);
$book = $stmt->fetch();
if (!$book) {
    die('Книга не найдена');
}

$is_author = ($book['submitted_by_user_id'] == $user_id);
$is_admin = isAdmin();

if (!$is_author) {
    header("Location: book_detail.php?id=" . $book['google_books_id']);
    exit();
}

$csrf_token = generateCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_book'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'CSRF ошибка';
    } else {
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $age_rating = $_POST['age_rating'];
        $genres_str = $_POST['genres'] ?? '';
        $tags_str = $_POST['tags'] ?? '';
        $coauthors = trim($_POST['coauthors'] ?? '');
        $genres_arr = array_filter(explode(',', $genres_str));
        $tags_arr = array_filter(explode(',', $tags_str));

        if (empty($title) || mb_strlen($description) < 70) {
            $error = 'Название и аннотация (мин 70 символов) обязательны';
        } elseif (count($genres_arr) < 1 || count($genres_arr) > 3) {
            $error = 'Выберите от 1 до 3 жанров';
        } elseif (count($tags_arr) > 5) {
            $error = 'Максимум 5 тегов';
        } else {
            $cover_path = $book['cover_url'];
            if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === UPLOAD_ERR_OK) {
                $allowed = ['image/jpeg', 'image/png'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $_FILES['cover_image']['tmp_name']);
              
                if (in_array($mime, $allowed)) {
                    $ext = pathinfo($_FILES['cover_image']['name'], PATHINFO_EXTENSION);
                    $filename = 'cover_' . uniqid() . '.' . $ext;
                    $upload_dir = 'images/user_covers/';
                    if (!is_dir($upload_dir))
                        mkdir($upload_dir, 0777, true);
                    $dest = $upload_dir . $filename;
                    if (move_uploaded_file($_FILES['cover_image']['tmp_name'], $dest)) {
                        $cover_path = 'images/user_covers/' . $filename;
                    }
                }
            }

            $update = $pdo->prepare("UPDATE books SET title = ?, description = ?, age_rating = ?, genre = ?, tags = ?, cover_url = ? WHERE id = ?");
            $full_author = $book['author'];
            $update->execute([$title, $description, $age_rating, implode(', ', $genres_arr), implode(', ', $tags_arr), $cover_path, $book_id]);
            $success = "Данные книги обновлены";
            $book['title'] = $title;
            $book['description'] = $description;
            $book['age_rating'] = $age_rating;
            $book['genre'] = implode(', ', $genres_arr);
            $book['tags'] = implode(', ', $tags_arr);
            $book['cover_url'] = $cover_path;
        }
    }
}

$chapters = $pdo->prepare("SELECT * FROM book_chapters WHERE book_id = ? ORDER BY chapter_number");
$chapters->execute([$book_id]);
$chapters = $chapters->fetchAll();

$genres_list = ['Фэнтези', 'Научная фантастика', 'Детектив', 'Роман', 'Триллер', 'Ужасы', 'История', 'Биография', 'Поэзия', 'Драма', 'Комедия'];
$tags_list = ['магия', 'приключения', 'любовь', 'тайна', 'будущее', 'киберпанк', 'средневековье', 'детектив', 'классика', 'современная проза', 'young adult'];
$selected_genres = array_map('trim', explode(',', $book['genre'] ?? ''));
$selected_tags = array_map('trim', explode(',', $book['tags'] ?? ''));
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Редактирование книги – HomeBook</title>
    <link rel="stylesheet" href="css/style.css">
</head>

<body>
    <header id="header-container"></header>
    <main class="main-content">
        <div class="auth-container" style="min-height: auto; padding: 2rem 0;">
            <div class="auth-form" style="max-width: 800px;">
                <h2>✏️ Редактирование книги</h2>
                <?php if (isset($success)): ?>
                    <div class="success-message"><?php echo $success; ?></div>
                <?php endif; ?>
                <?php if (isset($error)): ?>
                    <div class="error-message"><?php echo $error; ?></div>
                <?php endif; ?>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <div class="form-group"><label>Название</label><input type="text" name="title"
                            value="<?php echo htmlspecialchars($book['title']); ?>" required></div>
                    <div class="form-group"><label>Соавторы</label><input type="text" name="coauthors"
                            value="<?php echo htmlspecialchars($book['author'] ? explode(';', $book['author'])[1] ?? '' : ''); ?>"
                            placeholder="Иван Петров, Мария Сидорова"></div>
                    <div class="form-group"><label>Аннотация (мин 70 символов)</label><textarea name="description"
                            rows="5" required><?php echo htmlspecialchars($book['description']); ?></textarea></div>
                    <div class="form-group multi-select-field" id="genresField">
                        <label>Жанры (до 3)</label>
                        <div class="multi-select-input" id="genresInput"><button type="button" class="plus-button"
                                id="genresPlusBtn">+</button></div>
                        <div class="multi-select-dropdown" id="genresDropdown">
                            <?php foreach ($genres_list as $g): ?>
                                <label class="multi-select-option"><input type="checkbox"
                                        value="<?php echo htmlspecialchars($g); ?>">
                                    <?php echo htmlspecialchars($g); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="genres" id="genresHidden"
                            value="<?php echo htmlspecialchars(implode(',', $selected_genres)); ?>">
                    </div>
                    <div class="form-group multi-select-field" id="tagsField">
                        <label>Теги (до 5)</label>
                        <div class="multi-select-input" id="tagsInput"><button type="button" class="plus-button"
                                id="tagsPlusBtn">+</button></div>
                        <div class="multi-select-dropdown" id="tagsDropdown">
                            <?php foreach ($tags_list as $t): ?>
                                <label class="multi-select-option"><input type="checkbox"
                                        value="<?php echo htmlspecialchars($t); ?>">
                                    <?php echo htmlspecialchars($t); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="tags" id="tagsHidden"
                            value="<?php echo htmlspecialchars(implode(',', $selected_tags)); ?>">
                    </div>
                    <div class="form-group"><label>Возрастной рейтинг</label><select name="age_rating">
                            <?php foreach (['0+', '6+', '12+', '16+', '18+'] as $ar): ?>
                                <option value="<?php echo $ar; ?>" <?php echo $book['age_rating'] == $ar ? 'selected' : ''; ?>>
                                    <?php echo $ar; ?>
                                </option>
                            <?php endforeach; ?>
                        </select></div>
                    <div class="form-group"><label>Обложка</label><input type="file" name="cover_image"
                            accept="image/jpeg,image/png"><br><small>Текущая:
                            <?php echo basename($book['cover_url']); ?>
                        </small></div>
                    <div class="form-group"><label>Главы</label>
                        <div class="chapters-list">
                            <?php foreach ($chapters as $ch): ?>
                                <div class="chapter-item"><span>
                                        <?php echo htmlspecialchars($ch['title']); ?>
                                    </span><a href="<?php echo $ch['file_path']; ?>" download>Скачать</a></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="modal-actions" style="justify-content: center;">
                        <button type="submit" name="update_book" class="btn-primary">Сохранить изменения</button>
                        <button type="button" class="btn-otmena" onclick="window.location.href='profile.php'">Отмена</button>
                    </div>
                </form>
            </div>
    </main>
    <script>
        function initEditMultiSelect(fieldId, inputId, dropdownId, hiddenId, max) {
            const container = document.getElementById(fieldId);
            const inputDiv = document.getElementById(inputId);
            const dropdown = document.getElementById(dropdownId);
            const plusBtn = document.getElementById(inputId.replace('Input', 'PlusBtn'));
            const hidden = document.getElementById(hiddenId);
            let selectedValues = hidden.value ? hidden.value.split(',') : [];
            function updateUI() {
                while (inputDiv.firstChild) if (inputDiv.firstChild === plusBtn) break; else inputDiv.removeChild(inputDiv.firstChild);
                selectedValues.forEach(val => {
                    const chip = document.createElement('span');
                    chip.className = 'selected-item';
                    chip.innerHTML = `${escapeHtml(val)} <button type="button" data-value="${escapeHtml(val)}">&times;</button>`;
                    chip.querySelector('button').addEventListener('click', (e) => { e.stopPropagation(); removeValue(val); });
                    inputDiv.insertBefore(chip, plusBtn);
                });
                const checkboxes = dropdown.querySelectorAll('input[type="checkbox"]');
                checkboxes.forEach(cb => { cb.checked = selectedValues.includes(cb.value); });
                hidden.value = selectedValues.join(',');
            }
            function addValue(val) { if (!selectedValues.includes(val) && selectedValues.length < max) { selectedValues.push(val); updateUI(); } else if (selectedValues.length >= max) alert(`Максимум ${max}`); }
            function removeValue(val) { selectedValues = selectedValues.filter(v => v !== val); updateUI(); }
            plusBtn.addEventListener('click', (e) => { e.stopPropagation(); dropdown.classList.toggle('show'); });
            document.addEventListener('click', (e) => { if (!container.contains(e.target)) dropdown.classList.remove('show'); });
            dropdown.addEventListener('change', (e) => { if (e.target.type === 'checkbox') { if (e.target.checked) addValue(e.target.value); else removeValue(e.target.value); } });
            updateUI();
        }
        function escapeHtml(str) { return str.replace(/[&<>]/g, function (m) { if (m === '&') return '&amp;'; if (m === '<') return '&lt;'; if (m === '>') return '&gt;'; return m; }); }
        initEditMultiSelect('genresField', 'genresInput', 'genresDropdown', 'genresHidden', 3);
        initEditMultiSelect('tagsField', 'tagsInput', 'tagsDropdown', 'tagsHidden', 5);
        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });
    </script>
</body>

</html>