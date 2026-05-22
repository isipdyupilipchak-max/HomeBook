<?php
include 'config.php';
checkAuth();

$csrf_token = generateCsrfToken();

// Получаем имя и фамилию пользователя из сессии
$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$full_name = trim($user['first_name'] . ' ' . $user['last_name']);

$genres = [
    'Фэнтези',
    'Научная фантастика',
    'Детектив',
    'Роман',
    'Триллер',
    'Ужасы',
    'История',
    'Биография',
    'Поэзия',
    'Драма',
    'Комедия'
];
$tags = [
    'магия',
    'приключения',
    'любовь',
    'тайна',
    'будущее',
    'киберпанк',
    'средневековье',
    'детектив',
    'классика',
    'современная проза',
    'young adult'
];
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Добавить книгу – HomeBook</title>
    <link rel="stylesheet" href="css/style.css">
    <script>var csrfToken = '<?php echo $csrf_token; ?>';</script>
</head>
<body>
    <header id="header-container"></header>
    <main class="main-content">
        <div class="auth-container" style="min-height: auto; padding: 2rem 0;">
            <div class="auth-form" style="max-width: 800px; width: 100%;">
                <h2>📖 Добавление новой книги</h2>
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="error-message"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
                <?php endif; ?>
                <p>Автор будет указан автоматически: <strong><?php echo htmlspecialchars($full_name); ?></strong></p>
                <form id="submitBookForm" enctype="multipart/form-data" method="POST" action="php/submit_book.php">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <!-- Скрытое поле для действия (draft или publish) -->
                    <input type="hidden" name="submit_action" id="submitActionInput" value="">

                    <!-- Название книги -->
                    <div class="form-group">
                        <label>Название книги *</label>
                        <input type="text" name="title" required placeholder="Введите название">
                    </div>

                    <!-- Соавторы -->
                    <div class="form-group">
                        <label>Соавторы (если есть, через запятую)</label>
                        <input type="text" name="coauthors" placeholder="Например: Иван Петров, Мария Сидорова">
                    </div>

                    <!-- Главы -->
                    <div class="form-group">
                        <label>Главы книги</label>
                        <div id="chaptersContainer" class="chapters-container">
                            <div class="chapter-item" data-chapter-index="0">
                                <div class="form-group" style="flex:2;">
                                    <label>Название главы</label>
                                    <input type="text" name="chapter_titles[]" placeholder="Глава 1" value="Глава 1">
                                </div>
                                <div class="form-group" style="flex:3;">
                                    <label>Файл (DOCX, FB2, до 70 МБ)</label>
                                 <input type="file" name="chapter_files[]" accept=".docx,.fb2,.pdf">
                                </div>
                                <div class="chapter-actions">
                                    <button type="button" class="btn-icon add-chapter" title="Добавить главу">➕</button>
                                    <button type="button" class="btn-icon remove-chapter" title="Удалить главу"
                                        style="color:#e74c3c;">🗑️</button>
                                </div>
                            </div>
                        </div>
                        <small>Загрузите файлы глав в формате DOCX или FB2. Размер каждого до 70 МБ.</small>
                    </div>

                    <!-- Аннотация -->
                    <div class="form-group">
                        <label>Аннотация (не менее 70 символов) *</label>
                        <textarea name="description" rows="5" required minlength="70" maxlength="1000"
                            id="descriptionText"></textarea>
                        <div class="counter"><span id="charCount">0</span>/1000</div>
                    </div>

                    <!-- Жанры (мультиселект) -->
                    <div class="form-group multi-select-field" id="genresField">
                        <label>Жанры (выберите до 3) *</label>
                        <div class="multi-select-input" id="genresInput">
                            <button type="button" class="plus-button" id="genresPlusBtn">+</button>
                        </div>
                        <div class="multi-select-dropdown" id="genresDropdown">
                            <?php foreach ($genres as $genre): ?>
                                <label class="multi-select-option">
                                    <input type="checkbox" value="<?php echo htmlspecialchars($genre); ?>">
                                    <?php echo htmlspecialchars($genre); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="counter">Выбрано: <span id="genresCount">0</span>/3</div>
                        <input type="hidden" name="genres" id="genresHidden">
                    </div>

                    <!-- Теги (мультиселект) -->
                    <div class="form-group multi-select-field" id="tagsField">
                        <label>Теги (выберите до 5)</label>
                        <div class="multi-select-input" id="tagsInput">
                            <button type="button" class="plus-button" id="tagsPlusBtn">+</button>
                        </div>
                        <div class="multi-select-dropdown" id="tagsDropdown">
                            <?php foreach ($tags as $tag): ?>
                                <label class="multi-select-option">
                                    <input type="checkbox" value="<?php echo htmlspecialchars($tag); ?>">
                                    <?php echo htmlspecialchars($tag); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="counter">Выбрано: <span id="tagsCount">0</span>/5</div>
                        <input type="hidden" name="tags" id="tagsHidden">
                    </div>

                    <!-- Возрастной рейтинг -->
                    <div class="form-group">
                        <label>Возрастной рейтинг *</label>
                        <select name="age_rating" required class="form-input">
                            <option value="0+">0+</option>
                            <option value="6+">6+</option>
                            <option value="12+">12+</option>
                            <option value="16+">16+</option>
                            <option value="18+">18+</option>
                        </select>
                        <small id="ageRatingHelp">0+: Произведение может содержать оправданные жанром эпизодические
                            ненатуралистические изображения или описания физического или психологического насилия при
                            условии сострадания к жертве насилия и победы добра над злом.</small>
                    </div>

                    <!-- Обложка -->
                    <div class="form-group">
                        <label>Обложка книги *</label>
                        <input type="file" name="cover_image" accept="image/jpeg,image/png" required>
                        <small>JPG или PNG, не менее 500×625 px, размер до 20 МБ.</small>
                    </div>

                    <div class="modal-actions" style="justify-content: center; margin-top: 2rem;">
                        <button type="button" onclick="submitBookForm('draft')" class="btn-save">В черновик</button>
                        <button type="button" onclick="submitBookForm('publish')" class="btn-primary btn-save-changes">Опубликовать</button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <script>
        // Установка действия и отправка формы
        function submitBookForm(action) {
            document.getElementById('submitActionInput').value = action;
            document.getElementById('submitBookForm').submit();
        }

        document.addEventListener('DOMContentLoaded', function () {
            initBurgerMenu();
            initAddBookForm();

            // Возрастной рейтинг
            const ageSelect = document.querySelector('select[name="age_rating"]');
            const ageHelp = document.getElementById('ageRatingHelp');
            const ageTexts = {
                '0+': '0+: Произведение может содержать оправданные жанром эпизодические ненатуралистические изображения или описания физического или психологического насилия при условии сострадания к жертве насилия и победы добра над злом.',
                '6+': '6+: Произведение может содержать оправданные жанром эпизодические ненатуралистические изображения или описания физического или психологического насилия без подробного описания, при условии сострадания к жертве.',
                '12+': '12+: Произведение может содержать оправданные жанром эпизодические ненатуралистические изображения или описания физического или психологического насилия, а также эпизодическое употребление алкоголя.',
                '16+': '16+: Произведение может содержать оправданные жанром изображения или описания физического или психологического насилия, употребление алкоголя и табака, нецензурную брань в ограниченных пределах.',
                '18+': '18+: Произведение может содержать натуралистическое описание болезней, катастроф, сцены употребления алкоголя и наркотиков, натуралистическое описание половых отношений, описание нетрадиционных взаимоотношений, нецензурную брань.'
            };
            ageSelect.addEventListener('change', function () {
                ageHelp.textContent = ageTexts[this.value] || ageTexts['0+'];
            });
            ageSelect.dispatchEvent(new Event('change'));

            // Функции для мультиселектов
            function initMultiSelect(fieldId, inputId, dropdownId, hiddenId, max, countSpanId) {
                const container = document.getElementById(fieldId);
                const inputDiv = document.getElementById(inputId);
                const dropdown = document.getElementById(dropdownId);
                const plusBtn = document.getElementById(inputId.replace('Input', 'PlusBtn'));
                const hidden = document.getElementById(hiddenId);
                const countSpan = document.getElementById(countSpanId);
                let selectedValues = [];

                function updateUI() {
                    while (inputDiv.firstChild) {
                        if (inputDiv.firstChild === plusBtn) break;
                        inputDiv.removeChild(inputDiv.firstChild);
                    }
                    selectedValues.forEach(val => {
                        const chip = document.createElement('span');
                        chip.className = 'selected-item';
                        chip.innerHTML = `${escapeHtml(val)} <button type="button" data-value="${escapeHtml(val)}">&times;</button>`;
                        chip.querySelector('button').addEventListener('click', (e) => {
                            e.stopPropagation();
                            removeValue(val);
                        });
                        inputDiv.insertBefore(chip, plusBtn);
                    });
                    const checkboxes = dropdown.querySelectorAll('input[type="checkbox"]');
                    checkboxes.forEach(cb => {
                        cb.checked = selectedValues.includes(cb.value);
                    });
                    hidden.value = selectedValues.join(',');
                    countSpan.textContent = selectedValues.length;
                }

                function addValue(val) {
                    if (!selectedValues.includes(val) && selectedValues.length < max) {
                        selectedValues.push(val);
                        updateUI();
                    } else if (selectedValues.length >= max) {
                        alert(`Можно выбрать не более ${max} вариантов`);
                    }
                }

                function removeValue(val) {
                    selectedValues = selectedValues.filter(v => v !== val);
                    updateUI();
                }

                plusBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    dropdown.classList.toggle('show');
                });
                document.addEventListener('click', function (e) {
                    if (!container.contains(e.target)) {
                        dropdown.classList.remove('show');
                    }
                });
                dropdown.addEventListener('change', (e) => {
                    if (e.target.type === 'checkbox') {
                        if (e.target.checked) {
                            addValue(e.target.value);
                        } else {
                            removeValue(e.target.value);
                        }
                    }
                });
                updateUI();
            }

            function escapeHtml(str) {
                return str.replace(/[&<>]/g, function (m) {
                    if (m === '&') return '&amp;';
                    if (m === '<') return '&lt;';
                    if (m === '>') return '&gt;';
                    return m;
                });
            }

            initMultiSelect('genresField', 'genresInput', 'genresDropdown', 'genresHidden', 3, 'genresCount');
            initMultiSelect('tagsField', 'tagsInput', 'tagsDropdown', 'tagsHidden', 5, 'tagsCount');
        });

        function initAddBookForm() {
            const container = document.getElementById('chaptersContainer');
            function updateChapterIndices() {
                const items = container.querySelectorAll('.chapter-item');
                items.forEach((item, idx) => {
                    item.setAttribute('data-chapter-index', idx);
                    const titleInput = item.querySelector('input[name="chapter_titles[]"]');
                    if (!titleInput.value.trim()) titleInput.value = `Глава ${idx + 1}`;
                });
            }
            container.addEventListener('click', function (e) {
                if (e.target.classList.contains('add-chapter')) {
                    const newItem = document.createElement('div');
                    newItem.className = 'chapter-item';
                    const currentCount = container.children.length;
                    newItem.innerHTML = `
                        <div class="form-group" style="flex:2;">
                            <label>Название главы</label>
                            <input type="text" name="chapter_titles[]" placeholder="Глава ${currentCount + 1}" value="Глава ${currentCount + 1}">
                        </div>
                        <div class="form-group" style="flex:3;">
                            <label>Файл (DOCX, FB2, до 70 МБ)</label>
                            <input type="file" name="chapter_files[]" accept=".docx,.fb2">
                        </div>
                        <div class="chapter-actions">
                            <button type="button" class="btn-icon add-chapter" title="Добавить главу">➕</button>
                            <button type="button" class="btn-icon remove-chapter" title="Удалить главу" style="color:#e74c3c;">🗑️</button>
                        </div>
                    `;
                    container.appendChild(newItem);
                    updateChapterIndices();
                }
                if (e.target.classList.contains('remove-chapter')) {
                    const item = e.target.closest('.chapter-item');
                    if (container.children.length > 1) {
                        item.remove();
                        updateChapterIndices();
                    } else {
                        alert('Должна быть хотя бы одна глава');
                    }
                }
            });
            const descTextarea = document.getElementById('descriptionText');
            const charSpan = document.getElementById('charCount');
            descTextarea.addEventListener('input', function () {
                let len = this.value.length;
                charSpan.textContent = len;
                if (len < 70) charSpan.style.color = '#e74c3c';
                else if (len > 1000) {
                    this.value = this.value.substring(0, 1000);
                    charSpan.textContent = 1000;
                } else charSpan.style.color = 'var(--color-gray)';
            });
            descTextarea.dispatchEvent(new Event('input'));

            const form = document.getElementById('submitBookForm');
            form.addEventListener('submit', function (e) {
                let errors = [];
                const title = form.querySelector('input[name="title"]').value.trim();
                if (title.length < 1) errors.push('Название книги обязательно');
                const description = descTextarea.value.trim();
                if (description.length < 70) errors.push('Аннотация должна быть не менее 70 символов');
                const cover = form.querySelector('input[name="cover_image"]').files[0];
                if (!cover) errors.push('Загрузите обложку');
                if (cover && cover.size > 20 * 1024 * 1024) errors.push('Обложка не более 20 МБ');
                const genresHidden = document.getElementById('genresHidden');
                if (!genresHidden.value || genresHidden.value.split(',').length === 0) errors.push('Выберите хотя бы один жанр');
                const chapterFiles = form.querySelectorAll('input[name="chapter_files[]"]');
                let hasFile = false;
                chapterFiles.forEach(input => { if (input.files.length > 0) hasFile = true; });
                if (!hasFile) errors.push('Загрузите хотя бы один файл главы');
                if (errors.length) {
                    e.preventDefault();
                    alert('Ошибки:\n' + errors.join('\n'));
                }
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });
    </script>
    <script src="js/script.js"></script>
</body>
</html>