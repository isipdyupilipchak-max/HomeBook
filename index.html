<?php include 'config.php'; ?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HomeBook - Ваша цифровая библиотека</title>
    <!-- Подключение Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;600;700&family=Inter:wght@300;400;500;600&family=Playfair+Display:wght@400;600;700&family=Source+Sans+Pro:wght@300;400;600&family=Lora:wght@400;500;600&family=Open+Sans:wght@300;400;500&family=Crimson+Text:wght@400;600&family=Lato:wght@300;400;500&family=EB+Garamond:wght@400;500;600&family=Raleway:wght@300;400;500&family=Merriweather:wght@400;700&family=Montserrat:wght@300;400;500&family=Libre+Baskerville:wght@400;700&family=Work+Sans:wght@300;400;500&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
    <script>var csrfToken = '<?php echo generateCsrfToken(); ?>';</script>
</head>

<body>
    <header id="header-container"></header>
    <main class="main-content">
        <?php if (isset($_SESSION['user_id'])): ?>
            <!-- Поиск и фильтры -->
            <div class="search-section">
                <h2 style="margin-bottom: 20px;">Найдите свою следующую книгу</h2>

                <div class="search-main">
                    <div class="search-form-container">
                        <div class="search-form">
                            <input type="text" id="bookSearch" placeholder="Введите название книги, автора или ISBN...">
                            <button onclick="searchBooks(true)" class="btn-primary">Найти книги</button>
                            <button onclick="toggleFilters()" class="btn-secondary" id="filterToggle">
                                Показать фильтры
                            </button>
                        </div>
                    </div>

                    <!-- Фильтры -->
                    <div class="filters-panel" id="filtersPanel" style="display: none;">
                        <div class="filters-header">
                            <h3>Фильтры поиска</h3>
                            <button onclick="clearAllFilters()" class="btn-clear">Очистить все</button>
                        </div>

                        <div class="filters-grid">
                            <!-- Сортировка -->
                            <div class="filter-group">
                                <label>Сортировка:</label>
                                <select id="sortBy">
                                    <option value="relevance">По релевантности</option>
                                    <option value="newest">Сначала новые</option>
                                </select>
                            </div>

                            <!-- Год издания -->
                            <div class="filter-group">
                                <label>Год издания:</label>
                                <div class="year-range">
                                    <input type="number" id="yearFrom" placeholder="От" min="1900" max="2025">
                                    <span>-</span>
                                    <input type="number" id="yearTo" placeholder="До" min="1900" max="2025">
                                </div>
                            </div>

                            <!-- Язык -->
                            <div class="filter-group">
                                <label>Язык:</label>
                                <select id="language">
                                    <option value="">Все языки</option>
                                    <option value="ru">Русский</option>
                                    <option value="en">Английский</option>
                                </select>
                            </div>

                            <!-- Жанры -->
                            <div class="filter-group">
                                <label>Жанр:</label>
                                <select id="genre">
                                    <option value="">Все жанры</option>
                                    <option value="fiction">Художественная литература</option>
                                    <option value="fantasy">Фэнтези</option>
                                    <option value="science fiction">Научная фантастика</option>
                                    <option value="romance">Роман</option>
                                    <option value="mystery">Детектив</option>
                                    <option value="thriller">Триллер</option>
                                    <option value="biography">Биография</option>
                                    <option value="history">История</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Результаты поиска -->
                <div id="searchResults" class="search-results">
                    <div class="default-message">
                        <p>Введите запрос для поиска книг или используйте популярные запросы:</p>
                        <div class="popular-searches">
                            <button class="popular-tag" onclick="setSearchQuery('Гарри Поттер')">Гарри Поттер</button>
                            <button class="popular-tag" onclick="setSearchQuery('Война и мир')">Война и мир</button>
                            <button class="popular-tag" onclick="setSearchQuery('Стивен Кинг')">Стивен Кинг</button>
                            <button class="popular-tag" onclick="setSearchQuery('фэнтези')">Фэнтези</button>
                        </div>
                    </div>
                </div>

                <!-- Кнопка "Смотреть больше" -->
                <div id="loadMoreContainer" style="display: none; text-align: center; margin-top: 2rem;">
                    <button id="loadMoreButton" onclick="loadMoreBooks()" class="btn-primary">
                        Смотреть больше книг
                    </button>
                </div>
            </div>

            <!-- Новые блоки для главной страницы -->
            <div class="home-sections">
                <!-- Блок новинок -->
                <section class="books-section new-books">
                    <h2>Новинки 2024-2025</h2>
                    <div class="books-slider">
                        <button class="slider-btn left" onclick="scrollSlider('newBooks', -1)"><</button>
                        <div class="books-slider-track" id="newBooksSlider">
                            <div class="loading-slider">Загрузка новинок...</div>
                        </div>
                        <button class="slider-btn right" onclick="scrollSlider('newBooks', 1)">></button>
                    </div>
                </section>

                <!-- Блок популярных книг -->
                <section class="books-section popular-books">
                    <h2>Популярные книги</h2>
                    <div class="books-slider">
                        <button class="slider-btn left" onclick="scrollSlider('popularBooks', -1)"><</button>
                        <div class="books-slider-track" id="popularBooksSlider">
                            <div class="loading-slider">Загрузка популярных книг...</div>
                        </div>
                        <button class="slider-btn right" onclick="scrollSlider('popularBooks', 1)">></button>
                    </div>
                </section>

                <!-- Блок рекомендаций -->
                <section class="books-section recommended-books">
                    <h2>Рекомендации для вас</h2>
                    <div class="books-grid" id="recommendedBooks">
                        <div class="loading">Загрузка рекомендаций...</div>
                    </div>
                    <div class="load-more-container" style="text-align: center; margin-top: 2rem;">
                        <button id="loadMoreRecommended" onclick="loadMoreRecommended()" class="btn-primary"
                            style="display: none;">
                            Смотреть больше рекомендаций
                        </button>
                        <div id="recommendedEndMessage" style="display: none; padding: 1rem; color: var(--color-gray);">
                            Вы просмотрели все доступные рекомендации
                        </div>
                    </div>
                </section>
            </div>

        <?php else: ?>
            <!-- Приветствие для неавторизованных -->
            <div class="hero-section">
                <h1> </h1>
                <p>Собирайте, организуйте и отслеживайте свои книги</p>
                <div class="cta-buttons">
                    <a href="register.php" class="btn-primary">Начать сейчас</a>
                    <a href="login.php" class="btn-secondary">Войти</a>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script src="js/script.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            fetch('header.php').then(r => r.text()).then(d => { document.getElementById('header-container').innerHTML = d; if (typeof initMobileMenu === 'function') initMobileMenu(); });
        });</script>
</body>

</html>