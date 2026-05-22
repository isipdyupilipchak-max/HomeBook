// Глобальные переменные
let favoriteModal = null;
let currentBookId = null;
let currentSearchQuery = '';
let currentStartIndex = 0;
let isLoading = false;
let hasMoreResults = false;
let recommendedPage = 0;
let recommendedLimit = 9;
let hasMoreRecommended = true;
let userFavorites = [];
let submittingComment = false;
let excludeIdsGlobal = { new: [], popular: [], recommended: [] }; // для исключения дублей

// Основная инициализация при загрузке документа
document.addEventListener('DOMContentLoaded', function () {
    initializeApp();
});

function initializeApp() {
    initBurgerMenu();
    initBookCardClickHandlers();
    initLazyLoading();
    loadUserFavorites();
    if (document.getElementById('newBooksSlider')) {
        initHomePage();
    }
    if (document.getElementById('commentForm')) {
        initCommentForm();
    }
    if (document.querySelector('.admin-container')) {
        initAdminModals();
    }
    if (document.querySelector('.rating-stars')) {
        initRatingStars();
    }
    initKeyboardNavigation();
    // Не перехватываем отправку форм глобально, чтобы подписка работала
}

// Загрузка списка избранных книг пользователя
async function loadUserFavorites() {
    try {
        const response = await fetch('php/get_favorites.php');
        const result = await response.json();
        if (result.success) {
            userFavorites = result.favorites;
            updateAllHeartIcons();
        } else {
            console.error('Ошибка загрузки избранного:', result.message);
        }
    } catch (error) {
        console.error('Ошибка загрузки избранного:', error);
    }
}

function improveCoverQuality(coverUrl) {
    if (!coverUrl || coverUrl === 'images/default-book.jpg' || coverUrl === '../images/default-book.jpg') {
        return coverUrl;
    }
    let improvedUrl = coverUrl.replace('&edge=curl', '').replace('&fife=w300-h450', '');
    if (improvedUrl.includes('googleusercontent.com')) {
        if (improvedUrl.includes('?')) {
            improvedUrl += '&fife=w400-h600';
        } else {
            improvedUrl += '?fife=w400-h600';
        }
    }
    improvedUrl = improvedUrl.replace('http://', 'https://');
    return improvedUrl;
}

function initBookCardClickHandlers() {
    document.addEventListener('click', function (e) {
        const card = e.target.closest('.book-card, .book-card-slider, .recommended-book-card');
        if (card && !e.target.closest('button') && !e.target.closest('select')) {
            const bookId = card.getAttribute('data-book-id');
            if (bookId) {
                viewBookDetails(bookId);
            }
        }
    });
}

function initBurgerMenu() {
    const burgerMenu = document.getElementById('burgerMenu');
    const mobileNav = document.getElementById('mobileNav');
    if (burgerMenu && mobileNav) {
        burgerMenu.addEventListener('click', function () {
            mobileNav.classList.toggle('active');
        });
        document.addEventListener('click', function (event) {
            if (!burgerMenu.contains(event.target) && !mobileNav.contains(event.target)) {
                mobileNav.classList.remove('active');
            }
        });
    }
}

function initHomePage() {
    // Последовательная загрузка с исключением дублей
    loadNewBooks()
        .then(() => loadPopularBooks())
        .then(() => loadRecommendedBooks())
        .catch(err => console.error('Ошибка загрузки главной:', err));
    const searchInput = document.getElementById('bookSearch');
    if (searchInput) {
        searchInput.addEventListener('keypress', function (e) {
            if (e.key === 'Enter') {
                searchBooks(true);
            }
        });
    }
}

function initCommentForm() {
    const commentForm = document.getElementById('commentForm');
    if (commentForm) {
        commentForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (submittingComment) return;
            submittingComment = true;
            const formData = new FormData(this);
            try {
                const response = await fetch('php/add_comment.php', {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                if (result.success) {
                    alert('✅ ' + result.message);
                    location.reload();
                } else {
                    alert('❌ ' + result.message);
                }
            } catch (error) {
                console.error('Ошибка:', error);
                alert('❌ Ошибка при отправке комментария');
            } finally {
                submittingComment = false;
            }
        });
    }
}

function initAdminModals() {
    window.addEventListener('click', function (event) {
        const modals = document.querySelectorAll('.modal');
        modals.forEach(modal => {
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        });
    });
}

function initLazyLoading() {
    const lazyImages = document.querySelectorAll('img[data-src]');
    const imageObserver = new IntersectionObserver((entries, observer) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                const img = entry.target;
                img.src = img.dataset.src;
                img.onload = () => img.classList.add('loaded');
                imageObserver.unobserve(img);
            }
        });
    });
    lazyImages.forEach(img => imageObserver.observe(img));
}

function initKeyboardNavigation() {
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAllModals();
        }
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            e.preventDefault();
            const searchInput = document.getElementById('bookSearch');
            if (searchInput) {
                searchInput.focus();
                searchInput.select();
            }
        }
    });
}

function scrollSlider(sliderType, direction) {
    const slider = document.getElementById(sliderType + 'Slider');
    if (!slider) return;
    const scrollAmount = slider.clientWidth * 0.8;
    slider.scrollBy({ left: direction * scrollAmount, behavior: 'smooth' });
}

// Функция загрузки новинок (сбор ID для исключения)
async function loadNewBooks() {
    try {
        const slider = document.getElementById('newBooksSlider');
        if (!slider) return;
        slider.innerHTML = '<div class="loading-slider">Загрузка новинок...</div>';
        const response = await fetch('php/get_books.php?type=new&limit=12');
        const result = await response.json();
        if (result.success && result.books && result.books.length > 0) {
            displaySliderBooks(result.books, 'newBooksSlider');
            // Сохраняем ID новинок для исключения из других блоков
            const booksContainer = document.getElementById('newBooksSlider');
            if (booksContainer) {
                const bookIds = Array.from(booksContainer.querySelectorAll('[data-book-id]')).map(el => el.getAttribute('data-book-id'));
                excludeIdsGlobal.new = bookIds;
            }
        } else {
            slider.innerHTML = '<div class="no-results">Новинки не найдены</div>';
        }
    } catch (error) {
        console.error('Ошибка загрузки новинок:', error);
        const slider = document.getElementById('newBooksSlider');
        if (slider) slider.innerHTML = '<div class="error-message">Не удалось загрузить новинки.</div>';
    }
}

// Загрузка популярных с исключением новинок
async function loadPopularBooks() {
    try {
        const slider = document.getElementById('popularBooksSlider');
        if (!slider) return;
        slider.innerHTML = '<div class="loading-slider">Загрузка популярных книг...</div>';
        let url = 'php/get_books.php?type=popular&limit=12';
        if (excludeIdsGlobal.new.length > 0) {
            url += '&exclude=' + excludeIdsGlobal.new.join(',');
        }
        const response = await fetch(url);
        const result = await response.json();
        if (result.success && result.books && result.books.length > 0) {
            displaySliderBooks(result.books, 'popularBooksSlider');
            // Сохраняем ID популярных для исключения из рекомендаций
            const booksContainer = document.getElementById('popularBooksSlider');
            if (booksContainer) {
                const bookIds = Array.from(booksContainer.querySelectorAll('[data-book-id]')).map(el => el.getAttribute('data-book-id'));
                excludeIdsGlobal.popular = bookIds;
            }
        } else {
            slider.innerHTML = '<div class="no-results">Популярные книги не найдены</div>';
        }
    } catch (error) {
        console.error('Ошибка загрузки популярных книг:', error);
        const slider = document.getElementById('popularBooksSlider');
        if (slider) slider.innerHTML = '<div class="error-message">Не удалось загрузить популярные книги.</div>';
    }
}

// Загрузка рекомендаций с исключением новинок и популярных
async function loadRecommendedBooks(loadMore = false) {
    try {
        const container = document.getElementById('recommendedBooks');
        const loadMoreBtn = document.getElementById('loadMoreRecommended');
        if (!container) return;
        if (!loadMore) {
            container.innerHTML = '<div class="loading">✨ Загрузка персональных рекомендаций...</div>';
            recommendedPage = 0;
            hasMoreRecommended = true;
        } else {
            loadMoreBtn.disabled = true;
            loadMoreBtn.innerHTML = 'Загрузка...';
        }
        let url = `php/get_recommendations.php?page=${recommendedPage}&limit=${recommendedLimit}`;
        const allExclude = [...excludeIdsGlobal.new, ...excludeIdsGlobal.popular];
        if (allExclude.length > 0) {
            url += '&exclude=' + allExclude.join(',');
        }
        const response = await fetch(url);
        const result = await response.json();
        if (result.success && result.books && result.books.length > 0) {
            if (loadMore) {
                appendRecommendedBooks(result.books);
            } else {
                displayRecommendedBooks(result.books);
            }
            recommendedPage++;
            hasMoreRecommended = result.hasMore || result.books.length >= recommendedLimit;
            if (loadMoreBtn) {
                if (hasMoreRecommended) {
                    loadMoreBtn.style.display = 'inline-block';
                    loadMoreBtn.disabled = false;
                    loadMoreBtn.innerHTML = 'Смотреть больше рекомендаций';
                } else {
                    loadMoreBtn.style.display = 'none';
                }
            }
        } else {
            // Проверяем, есть ли у пользователя книги в библиотеке
            const userBooksCount = await getUserBooksCount();
            if (!loadMore) {
                if (userBooksCount === 0) {
                    container.innerHTML = `<div class="no-recommendations"><p>Начните добавлять книги в библиотеку, чтобы получать персональные рекомендации!</p><button onclick="window.location.href='index.php'" class="btn-primary">Перейти к поиску книг</button></div>`;
                } else {
                    container.innerHTML = `<div class="no-recommendations"><p>Не удалось подобрать рекомендации. Попробуйте позже.</p><button onclick="location.reload()" class="btn-secondary">Обновить</button></div>`;
                }
            } else {
                const noMoreMessage = document.createElement('div');
                noMoreMessage.className = 'no-more-results';
                noMoreMessage.innerHTML = '<p>Больше рекомендаций нет</p>';
                container.appendChild(noMoreMessage);
            }
            if (loadMoreBtn) loadMoreBtn.style.display = 'none';
        }
    } catch (error) {
        console.error('Ошибка загрузки рекомендаций:', error);
        const container = document.getElementById('recommendedBooks');
        const loadMoreBtn = document.getElementById('loadMoreRecommended');
        if (loadMoreBtn) {
            loadMoreBtn.disabled = false;
            loadMoreBtn.innerHTML = 'Смотреть больше рекомендаций';
        }
        if (!loadMore && container) container.innerHTML = '<div class="error-message">Не удалось загрузить рекомендации.</div>';
    }
}

function displaySliderBooks(books, sliderId) {
    const slider = document.getElementById(sliderId);
    if (!slider) return;
    if (!books || books.length === 0) {
        slider.innerHTML = `<div class="no-results"><p>Книги не найдены</p><button onclick="window.location.reload()" class="btn-secondary">Обновить</button></div>`;
        return;
    }
    slider.innerHTML = books.map(book => {
        const bookInfo = book.volumeInfo || book;
        const bookId = book.id || book.google_books_id || Math.random().toString(36).substr(2, 9);
        const title = bookInfo.title || 'Без названия';
        const authors = bookInfo.authors ? bookInfo.authors.join(', ') : 'Автор неизвестен';
        const isFavorite = userFavorites.includes(bookId);
        const heartSymbol = isFavorite ? '❤️' : '🩶';
        let thumbnail = 'images/default-book.jpg';
        if (bookInfo.imageLinks) {
            thumbnail = bookInfo.imageLinks.thumbnail || bookInfo.imageLinks.smallThumbnail || 'images/default-book.jpg';
        }
        thumbnail = improveCoverQuality(thumbnail);
        return `
        <div class="book-card-slider" data-book-id="${bookId}">
            <div class="book-cover">
                <img src="${thumbnail}" alt="${title}" onerror="this.src='images/default-book.jpg'" loading="lazy" class="slider-book-cover">
                ${bookInfo.averageRating ? `<div class="book-rating-badge">⭐ ${bookInfo.averageRating.toFixed(1)}/5</div>` : ''}
            </div>
            <div class="book-details">
                <h3 class="book-title" title="${title}">${escapeHtml(title)}</h3>
                <p class="book-author">${escapeHtml(authors)}</p>
                <div class="slider-book-actions">
                    <button onclick="event.stopPropagation(); addToLibrary('${bookId}')" class="btn-add-library">В библиотеку</button>
                    <button onclick="event.stopPropagation(); showFavoriteModal('${bookId}')" class="heart-button">${heartSymbol}</button>
                </div>
            </div>
        </div>`;
    }).join('');
}

function displayRecommendedBooks(books) {
    const container = document.getElementById('recommendedBooks');
    if (!container) return;
    if (!books || books.length === 0) {
        container.innerHTML = '<div class="no-results">Рекомендации не найдены</div>';
        return;
    }
    container.innerHTML = books.map(book => createRecommendedBookHTML(book)).join('');
}

function appendRecommendedBooks(books) {
    const container = document.getElementById('recommendedBooks');
    if (!container) return;
    books.forEach(book => {
        container.insertAdjacentHTML('beforeend', createRecommendedBookHTML(book));
    });
}

function createRecommendedBookHTML(book) {
    const bookInfo = book.volumeInfo || book;
    const bookId = book.id || book.google_books_id || Math.random().toString(36).substr(2, 9);
    const title = bookInfo.title || 'Без названия';
    const authors = bookInfo.authors ? bookInfo.authors.join(', ') : (bookInfo.author || 'Автор неизвестен');
    const isFavorite = userFavorites.includes(bookId);
    const heartSymbol = isFavorite ? '❤️' : '🩶';
    let thumbnail = 'images/default-book.jpg';
    if (bookInfo.imageLinks) {
        thumbnail = bookInfo.imageLinks.thumbnail || bookInfo.imageLinks.smallThumbnail || bookInfo.imageLinks.medium || bookInfo.imageLinks.large || 'images/default-book.jpg';
    }
    thumbnail = improveCoverQuality(thumbnail);
    const description = bookInfo.description ? cleanDescription(bookInfo.description).substring(0, 120) + '...' : 'Описание отсутствует';
    return `
        <div class="recommended-book-card" data-book-id="${bookId}">
            <div class="recommended-book-top">
                <div class="recommended-book-cover">
                    <img src="${thumbnail}" alt="${title}" onerror="this.onerror=null; this.src='images/default-book.jpg';" loading="lazy">
                </div>
                <div class="recommended-book-info">
                    <h3 class="book-title">${escapeHtml(title)}</h3>
                    <p class="book-author"><strong>Автор:</strong> ${escapeHtml(authors)}</p>
                    ${bookInfo.averageRating ? `<p class="book-rating">⭐ ${bookInfo.averageRating.toFixed(1)}/5</p>` : ''}
                </div>
            </div>
            <div class="recommended-book-bottom">
                <div class="recommended-book-description"><p>${escapeHtml(description)}</p></div>
                <div class="recommended-book-actions">
                    <button onclick="addToLibrary('${bookId}')" class="btn-add-library">В библиотеку</button>
                    <button onclick="showFavoriteModal('${bookId}')" class="heart-button">${heartSymbol}</button>
                </div>
            </div>
        </div>`;
}

function initRatingStars() {
    const stars = document.querySelectorAll('.rating-star');
    const ratingInput = document.getElementById('ratingValue');
    if (!stars.length || !ratingInput) return;
    stars.forEach(star => {
        star.addEventListener('click', function () {
            const value = this.dataset.value;
            ratingInput.value = value;
            updateStars(value);
        });
        star.addEventListener('mouseover', function () {
            const value = this.dataset.value;
            highlightStars(value);
        });
        star.addEventListener('mouseout', function () {
            const current = ratingInput.value;
            if (current) updateStars(current);
            else resetStars();
        });
    });
    function updateStars(value) {
        stars.forEach(s => { if (s.dataset.value <= value) s.classList.add('active'); else s.classList.remove('active'); });
    }
    function highlightStars(value) {
        stars.forEach(s => { if (s.dataset.value <= value) s.classList.add('hover'); else s.classList.remove('hover'); });
    }
    function resetStars() {
        stars.forEach(s => s.classList.remove('active', 'hover'));
    }
}

// Поиск
let searchTimeout;
function searchBooks(isNewSearch = false) {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => performSearch(isNewSearch), 500);
}
async function performSearch(isNewSearch) {
    if (isLoading) return;
    const queryInput = document.getElementById('bookSearch');
    if (!queryInput) return;
    const query = queryInput.value.trim();
    if (query.length < 2) {
        alert('Введите хотя бы 2 символа для поиска');
        return;
    }
    if (isNewSearch) {
        currentStartIndex = 0;
        currentSearchQuery = query;
    }
    isLoading = true;
    const resultsContainer = document.getElementById('searchResults');
    const loadMoreContainer = document.getElementById('loadMoreContainer');
    if (isNewSearch && resultsContainer) {
        resultsContainer.innerHTML = '<div class="loading">🔍 Ищем книги по запросу: ' + escapeHtml(query) + '...</div>';
    }

    try {
        const sortBy = document.getElementById('sortBy');
        const yearFrom = document.getElementById('yearFrom');
        const yearTo = document.getElementById('yearTo');
        const language = document.getElementById('language');
        const genre = document.getElementById('genre');

        // Параллельные запросы, но не падаем, если один из них не работает
        const apiPromise = fetchGoogleBooks(query, currentStartIndex, sortBy?.value).catch(err => {
            console.warn('Google Books API error:', err);
            return { items: [] };
        });
        const localPromise = fetchLocalBooks(query, {
            sort: sortBy?.value,
            year_from: yearFrom?.value,
            year_to: yearTo?.value,
            genre: genre?.value,
            lang: language?.value,
            start: currentStartIndex
        }).catch(err => {
            console.warn('Local search error:', err);
            return { books: [] };
        });

        const [apiResult, localResult] = await Promise.all([apiPromise, localPromise]);

        let apiBooks = apiResult.items || [];
        let localBooks = localResult.books || [];

        // Фильтрация по году и жанру для API (так как Google API может не учитывать фильтры)
        if ((yearFrom && yearFrom.value) || (yearTo && yearTo.value)) {
            apiBooks = apiBooks.filter(book => {
                const year = book.volumeInfo.publishedDate ? parseInt(book.volumeInfo.publishedDate.substring(0, 4)) : 0;
                if (yearFrom && yearFrom.value && year < parseInt(yearFrom.value)) return false;
                if (yearTo && yearTo.value && year > parseInt(yearTo.value)) return false;
                return true;
            });
        }
        if (genre && genre.value) {
            const genreLower = genre.value.toLowerCase();
            apiBooks = apiBooks.filter(book => {
                const categories = book.volumeInfo.categories || [];
                return categories.some(cat => cat.toLowerCase().includes(genreLower));
            });
        }
        if (language && language.value) {
            apiBooks = apiBooks.filter(book => (book.volumeInfo.language || '') === language.value);
        }

        let allBooks = [...localBooks, ...apiBooks];
        const seen = new Set();
        allBooks = allBooks.filter(book => {
            const id = book.id || book.google_books_id;
            if (seen.has(id)) return false;
            seen.add(id);
            return true;
        });

        if (allBooks.length === 0 && isNewSearch) {
            resultsContainer.innerHTML = `<div class="no-results"><p>По запросу "${escapeHtml(query)}" ничего не найдено.</p><p>Попробуйте:</p><ul><li>Проверить правильность написания</li><li>Использовать другие ключевые слова</li><li>Упростить запрос</li></ul></div>`;
            if (loadMoreContainer) loadMoreContainer.style.display = 'none';
        } else {
            if (isNewSearch) displaySearchResults(allBooks);
            else appendSearchResults(allBooks);

            hasMoreResults = (apiResult.totalItems || 0) > currentStartIndex + apiBooks.length;
            currentStartIndex += apiBooks.length + localBooks.length;
            if (hasMoreResults && loadMoreContainer) {
                loadMoreContainer.style.display = 'block';
            } else if (loadMoreContainer) {
                loadMoreContainer.style.display = 'none';
            }
        }
    } catch (error) {
        console.error('Ошибка поиска:', error);
        if (isNewSearch && resultsContainer) {
            resultsContainer.innerHTML = '<div class="error-message">❌ Ошибка при поиске. Проверьте подключение к интернету.</div>';
        }
    } finally {
        isLoading = false;
    }
}

async function fetchGoogleBooks(query, startIndex, sort) {
    let searchQuery = query;
    const genreKeywords = ['фэнтези', 'фантастика', 'роман', 'детектив', 'триллер', 'биография', 'история', 'приключения', 'ужасы'];
    if (genreKeywords.some(k => query.toLowerCase().includes(k))) {
        searchQuery = `subject:${query}`;
    }
    let url = `https://www.googleapis.com/books/v1/volumes?q=${encodeURIComponent(searchQuery)}&startIndex=${startIndex}&maxResults=8`; // было 12
    if (sort === 'newest') url += '&orderBy=newest';
    const resp = await fetch(url);
    if (!resp.ok) throw new Error('API error');
    return await resp.json();
}

async function fetchLocalBooks(query, filters) {
    const params = new URLSearchParams();
    params.append('query', query);
    if (filters.sort) params.append('sort', filters.sort);
    if (filters.year_from) params.append('year_from', filters.year_from);
    if (filters.year_to) params.append('year_to', filters.year_to);
    if (filters.genre) params.append('genre', filters.genre);
    if (filters.lang) params.append('lang', filters.lang);
    if (filters.start) params.append('start', filters.start);
    try {
        const resp = await fetch(`php/search_local.php?${params.toString()}`);
        return await resp.json();
    } catch (e) {
        return { books: [] };
    }
}

function displaySearchResults(books) {
    const resultsContainer = document.getElementById('searchResults');
    if (!resultsContainer) return;
    if (books.length === 0) {
        resultsContainer.innerHTML = '<div class="no-results">По вашему запросу ничего не найдено.</div>';
        return;
    }
    resultsContainer.innerHTML = `
        <div class="results-header"><h3>Найдено книг: ${books.length}</h3></div>
        <div class="books-grid">${books.map(book => createBookCard(book)).join('')}</div>`;
}

function appendSearchResults(books) {
    const resultsContainer = document.getElementById('searchResults');
    if (!resultsContainer) return;
    const booksGrid = resultsContainer.querySelector('.books-grid');
    if (booksGrid && books.length > 0) {
        books.forEach(book => { booksGrid.innerHTML += createBookCard(book); });
    }
}

function createBookCard(book) {
    const bookInfo = book.volumeInfo;
    const bookId = book.id || book.google_books_id;
    const title =escapeHtml( bookInfo.title || 'Без названия');
    const authors = escapeHtml(bookInfo.authors ? bookInfo.authors.join(', ') : 'Автор неизвестен');
    const thumbnail = improveCoverQuality(bookInfo.imageLinks?.medium || bookInfo.imageLinks?.large || bookInfo.imageLinks?.thumbnail || 'images/default-book.jpg');
    const rating = bookInfo.averageRating || 0;
    const isFavorite = userFavorites.includes(bookId);
    const heartSymbol = isFavorite ? '❤️' : '🩶';
    return `
        <div class="book-card" data-book-id="${bookId}" onclick="handleCardClick(event, '${bookId}')">
            <div class="book-cover">
                ${rating ? `<div class="book-rating-badge">⭐ ${rating}/5</div>` : ''}
                <img src="${thumbnail}" alt="${title}" onerror="this.onerror=null; this.src='images/default-book.jpg';" loading="lazy">
            </div>
            <div class="book-details">
                <h3 class="book-title">${escapeHtml(title)}</h3>
                <p class="book-author">${escapeHtml(authors)}</p>
                <div class="book-main-actions">
                    <button onclick="event.stopPropagation(); addToLibrary('${bookId}')" class="btn-add-library">В библиотеку</button>
                    <button onclick="event.stopPropagation(); showFavoriteModal('${bookId}')" class="heart-button">${heartSymbol}</button>
                </div>
            </div>
        </div>`;
}

function loadMoreBooks() {
    if (!isLoading && hasMoreResults) searchBooks(false);
}

// Избранное
function showFavoriteModal(bookId) {
    currentBookId = bookId;
    if (!favoriteModal) createFavoriteModal();
    favoriteModal.style.display = 'block';
    loadBookFolders(bookId);
}

function createFavoriteModal() {
    favoriteModal = document.createElement('div');
    favoriteModal.className = 'favorite-modal';
    favoriteModal.innerHTML = `
        <div class="favorite-modal-content">
            <div class="favorite-modal-header">
                <h3>📁 Добавить в избранное</h3>
                <button class="close-modal" onclick="closeFavoriteModal()">&times;</button>
            </div>
            <div class="folders-list" id="foldersList">
                <div class="loading">Загрузка папок...</div>
            </div>
            <div class="new-folder-form">
                <input type="text" class="new-folder-input" id="newFolderName" placeholder="Введите название новой папки...">
                <button onclick="createNewFolder()" class="btn-primary">Создать папку</button>
            </div>
            <div class="modal-actions">
                <button onclick="saveFavoriteChanges()" class="btn-primary">Сохранить изменения</button>
                <button onclick="closeFavoriteModal()" class="btn-secondary">Отмена</button>
            </div>
        </div>
    `;
    document.body.appendChild(favoriteModal);
}

function closeFavoriteModal() {
    if (favoriteModal) favoriteModal.style.display = 'none';
}

async function loadBookFolders(bookId) {
    try {
        const formData = new FormData();
        formData.append('action', 'get_book_folders');
        formData.append('google_books_id', bookId);
        formData.append('csrf_token', window.csrfToken || '');
        const response = await fetch('php/manage_favorites.php', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();
        if (result.success) {
            displayFoldersList(result.folders, result.book_folder_ids);
        } else {
            const foldersList = document.getElementById('foldersList');
            if (foldersList) foldersList.innerHTML = '<div class="error-message">Ошибка загрузки папок</div>';
        }
    } catch (error) {
        console.error('Ошибка загрузки папок:', error);
        const foldersList = document.getElementById('foldersList');
        if (foldersList) foldersList.innerHTML = '<div class="error-message">Ошибка загрузки</div>';
    }
}

function displayFoldersList(folders, bookFolderIds) {
    const foldersList = document.getElementById('foldersList');
    if (!foldersList) return;
    if (folders.length === 0) {
        foldersList.innerHTML = '<p>У вас пока нет папок. Создайте первую!</p>';
        return;
    }
    foldersList.innerHTML = folders.map(folder => `
        <div class="folder-item">
            <label class="folder-label">
                <input type="checkbox" class="folder-checkbox" value="${folder.id}" 
                    ${bookFolderIds.includes(parseInt(folder.id)) ? 'checked' : ''}>
                <span class="folder-name">📁 ${escapeHtml(folder.name)}</span>
            </label>
        </div>
    `).join('');
}

function saveFavoriteChanges() {
    if (!currentBookId) {
        alert('Ошибка: ID книги не определен');
        return;
    }
    const checkboxes = document.querySelectorAll('.folder-checkbox:checked');
    const selectedFolderIds = Array.from(checkboxes).map(checkbox => checkbox.value);
    fetch('php/manage_favorites.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=sync_folders&google_books_id=${encodeURIComponent(currentBookId)}&folder_ids=${encodeURIComponent(JSON.stringify(selectedFolderIds))}&csrf_token=${window.csrfToken || ''}`
    })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                alert('✅ Избранное успешно обновлено!');
                closeFavoriteModal();
                loadUserFavorites();
                updateAllHeartIcons();
            } else {
                alert('❌ Ошибка: ' + result.message);
            }
        })
        .catch(error => {
            console.error('Ошибка сохранения избранного:', error);
            alert('❌ Ошибка при сохранении изменений');
        });
}

async function createNewFolder() {
    const folderNameInput = document.getElementById('newFolderName');
    if (!folderNameInput) return;
    const folderName = folderNameInput.value.trim();
    if (!folderName) {
        alert('Введите название папки');
        return;
    }
    try {
        const formData = new FormData();
        formData.append('action', 'create_folder');
        formData.append('name', folderName);
        formData.append('csrf_token', window.csrfToken || '');
        const response = await fetch('php/manage_favorites.php', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();
        if (result.success) {
            folderNameInput.value = '';
            loadBookFolders(currentBookId);
            alert('✅ Папка создана!');
        } else {
            alert('❌ Ошибка: ' + result.message);
        }
    } catch (error) {
        console.error('Ошибка создания папки:', error);
        alert('❌ Ошибка при создании папки');
    }
}

function updateAllHeartIcons() {
    document.querySelectorAll('.heart-button').forEach(btn => {
        const card = btn.closest('[data-book-id]');
        if (card) {
            const bookId = card.getAttribute('data-book-id');
            const isFavorite = userFavorites.includes(bookId);
            btn.innerHTML = isFavorite ? '❤️' : '🩶';
        }
    });
}

// Библиотека и статусы
function addToLibrarySilent(googleBooksId) {
    const formData = new FormData();
    formData.append('google_books_id', googleBooksId);
    formData.append('csrf_token', window.csrfToken || '');
    return fetch('php/add_book.php', {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                return result.user_book_id;
            } else {
                throw new Error(result.message);
            }
        });
}

async function addToLibrary(googleBooksId) {
    try {
        await addToLibrarySilent(googleBooksId);
        alert('✅ Книга добавлена в вашу библиотеку!');
    } catch (error) {
        alert('❌ ' + error.message);
    }
}

function updateReadingStatus(userBookId, status) {
    if (!userBookId) return;
    const formData = new FormData();
    formData.append('user_book_id', userBookId);
    formData.append('field', 'reading_status');
    formData.append('value', status);
    formData.append('csrf_token', window.csrfToken || '');
    fetch('php/update_book.php', {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(result => {
            if (!result.success) console.error('Ошибка обновления:', result.message);
        })
        .catch(error => console.error('Ошибка:', error));
}

function updateReadingStatusForFavorite(googleBooksId, status, userBookId) {
    if (userBookId) {
        updateReadingStatus(userBookId, status);
    } else {
        addToLibrarySilent(googleBooksId)
            .then(newUserBookId => {
                updateReadingStatus(newUserBookId, status);
                alert('Книга добавлена в библиотеку, статус установлен');
                location.reload();
            })
            .catch(error => {
                alert('Ошибка при добавлении книги в библиотеку: ' + error.message);
            });
    }
}

function removeBook(type, identifier, folderId = null) {
    if (!confirm('Вы уверены, что хотите удалить книгу?')) return;
    let formData = new FormData();
    formData.append('type', type);
    if (type === 'library') {
        formData.append('user_book_id', identifier);
    } else if (type === 'favorite') {
        formData.append('google_books_id', identifier);
        formData.append('folder_id', folderId);
    }
    formData.append('csrf_token', window.csrfToken || '');
    fetch('php/remove_book.php', {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                alert('✅ ' + result.message);
                location.reload();
            } else {
                alert('❌ ' + result.message);
            }
        })
        .catch(error => {
            console.error('Ошибка:', error);
            alert('❌ Ошибка при удалении');
        });
}

function viewBookDetails(bookId) {
    window.location.href = `book_detail.php?id=${bookId}`;
}

function handleCardClick(event, bookId) {
    if (event.target.closest('.book-main-actions') ||
        event.target.closest('.slider-book-actions') ||
        event.target.closest('.recommended-book-actions') ||
        event.target.tagName === 'BUTTON' ||
        event.target.tagName === 'SELECT') {
        return;
    }
    viewBookDetails(bookId);
}

function selectFolder(folderId) {
    sessionStorage.setItem('lastSelectedFolder', folderId);
    window.location.href = `favorites.php?folder_id=${folderId}`;
}

function loadMoreRecommended() {
    if (hasMoreRecommended) loadRecommendedBooks(true);
}

function cleanDescription(description) {
    if (!description) return 'Описание отсутствует';
    return description.replace(/<[^>]*>/g, '').replace(/<wbr>/g, '').trim();
}

function closeAllModals() {
    if (favoriteModal) closeFavoriteModal();
    const modals = document.querySelectorAll('.modal');
    modals.forEach(modal => modal.style.display = 'none');
}

function showAddModal() {
    const modal = document.getElementById('addModal');
    if (modal) modal.style.display = 'block';
}

function closeAddModal() {
    const modal = document.getElementById('addModal');
    if (modal) modal.style.display = 'none';
}

function showEditModal(id) {
    const tableInput = document.querySelector('input[name="table"]');
    const currentTable = tableInput ? tableInput.value : 'books';
    fetch(`php/get_record.php?table=${currentTable}&id=${id}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const fieldsContainer = document.getElementById('editFields');
                const editId = document.getElementById('edit_id');
                const modal = document.getElementById('editModal');
                if (fieldsContainer && editId && modal) {
                    fieldsContainer.innerHTML = '';
                    Object.keys(data.record).forEach(key => {
                        if (key !== 'id' && key !== 'created_at') {
                            const formGroup = document.createElement('div');
                            formGroup.className = 'form-group';
                            const label = document.createElement('label');
                            label.textContent = key + ':';
                            label.htmlFor = `edit_${key}`;
                            let input;
                            if (typeof data.record[key] === 'string' && data.record[key].length > 100) {
                                input = document.createElement('textarea');
                                input.rows = 4;
                            } else {
                                input = document.createElement('input');
                                input.type = 'text';
                            }
                            input.id = `edit_${key}`;
                            input.name = key;
                            input.value = data.record[key] || '';
                            input.className = 'form-control';
                            formGroup.appendChild(label);
                            formGroup.appendChild(input);
                            fieldsContainer.appendChild(formGroup);
                        }
                    });
                    editId.value = id;
                    modal.style.display = 'block';
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при загрузке данных');
        });
}

function closeEditModal() {
    const modal = document.getElementById('editModal');
    if (modal) modal.style.display = 'none';
}

function showDeleteModal(id) {
    const deleteId = document.getElementById('delete_id');
    const modal = document.getElementById('deleteModal');
    if (deleteId && modal) {
        deleteId.value = id;
        modal.style.display = 'block';
    }
}

function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    if (modal) modal.style.display = 'none';
}

window.showRejectionReason = function (reason) {
    const modal = document.getElementById('rejectReasonModal');
    if (modal) {
        document.getElementById('rejectReasonText').innerText = reason || 'Причина не указана';
        modal.style.display = 'block';
    }
};
window.closeRejectReasonModal = function () {
    const modal = document.getElementById('rejectReasonModal');
    if (modal) modal.style.display = 'none';
};

function toggleDescription(btn) {
    const descDiv = btn.closest('.recommended-book-description');
    if (!descDiv) return;
    const p = descDiv.querySelector('p[data-full-description]');
    if (!p) return;
    const fullText = p.dataset.fullDescription;
    if (p.classList.contains('expanded')) {
        p.textContent = fullText.length > 700 ? fullText.substring(0, 700) + '...' : fullText;
        btn.textContent = 'Читать далее...';
        p.classList.remove('expanded');
    } else {
        p.textContent = fullText;
        btn.textContent = 'Свернуть';
        p.classList.add('expanded');
    }
}

function toggleComment(btn) {
    const commentDiv = btn.closest('.comment-item').querySelector('.comment-text');
    if (!commentDiv) return;
    const fullText = commentDiv.dataset.fullComment;
    if (!fullText) return;
    if (commentDiv.classList.contains('expanded')) {
        commentDiv.textContent = fullText.length > 200 ? fullText.substring(0, 200) + '...' : fullText;
        btn.textContent = 'Читать далее...';
        commentDiv.classList.remove('expanded');
    } else {
        commentDiv.textContent = fullText;
        btn.textContent = 'Свернуть';
        commentDiv.classList.add('expanded');
    }
}

function setSearchQuery(query) {
    clearAllFilters(); // сбросить фильтры
    const searchInput = document.getElementById('bookSearch');
    if (searchInput) {
        searchInput.value = query;
        searchBooks(true);
    }
}

function toggleFilters() {
    const panel = document.getElementById('filtersPanel');
    const toggleBtn = document.getElementById('filterToggle');
    if (panel && toggleBtn) {
        if (panel.style.display === 'none') {
            panel.style.display = 'block';
            toggleBtn.textContent = 'Скрыть фильтры';
        } else {
            panel.style.display = 'none';
            toggleBtn.textContent = 'Показать фильтры';
        }
    }
}

function clearAllFilters() {
    const sortBy = document.getElementById('sortBy');
    const yearFrom = document.getElementById('yearFrom');
    const yearTo = document.getElementById('yearTo');
    const language = document.getElementById('language');
    const genre = document.getElementById('genre');
    if (sortBy) sortBy.value = 'relevance';
    if (yearFrom) yearFrom.value = '';
    if (yearTo) yearTo.value = '';
    if (language) language.value = '';
    if (genre) genre.value = '';
    if (currentSearchQuery) searchBooks(true);
}

function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/[&<>]/g, function(m) {
        if (m === '&') return '&amp;';
        if (m === '<') return '&lt;';
        if (m === '>') return '&gt;';
        return m;
    });
}


//  ДЛЯ ПОЛУЧЕНИЯ КОЛИЧЕСТВА КНИГ ПОЛЬЗОВАТЕЛЯ
async function getUserBooksCount() {
    try {
        const response = await fetch('php/get_user_books.php');
        const data = await response.json();
        if (data.success && data.books) {
            return data.books.length;
        }
        return 0;
    } catch (e) {
        return 0;
    }
}

// Экспорт в глобальную область
window.scrollSlider = scrollSlider;
window.searchBooks = searchBooks;
window.setSearchQuery = setSearchQuery;
window.toggleFilters = toggleFilters;
window.clearAllFilters = clearAllFilters;
window.loadMoreBooks = loadMoreBooks;
window.showFavoriteModal = showFavoriteModal;
window.closeFavoriteModal = closeFavoriteModal;
window.createNewFolder = createNewFolder;
window.saveFavoriteChanges = saveFavoriteChanges;
window.addToLibrary = addToLibrary;
window.addToLibrarySilent = addToLibrarySilent;
window.updateReadingStatus = updateReadingStatus;
window.updateReadingStatusForFavorite = updateReadingStatusForFavorite;
window.viewBookDetails = viewBookDetails;
window.handleCardClick = handleCardClick;
window.selectFolder = selectFolder;
window.loadMoreRecommended = loadMoreRecommended;
window.showAddModal = showAddModal;
window.closeAddModal = closeAddModal;
window.showEditModal = showEditModal;
window.closeEditModal = closeEditModal;
window.showDeleteModal = showDeleteModal;
window.closeDeleteModal = closeDeleteModal;
window.toggleDescription = toggleDescription;
window.toggleComment = toggleComment;
window.getUserBooksCount = getUserBooksCount;
window.removeBook = removeBook;