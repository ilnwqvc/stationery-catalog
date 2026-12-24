<?php
declare(strict_types=1);

// база и сессии находятся вне папки, доступной через вебб
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (getenv('APP_HTTPS') === '1');
session_name('stationery_session');
session_set_cookie_params(['httponly' => true, 'secure' => $secure, 'samesite' => 'Lax', 'path' => '/']);
session_start();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');

function h($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function redirect(string $path): void {
    header('Location: ' . $path, true, 303);
    exit;
}
function csrf(): string {
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf']))) {
    http_response_code(403);
    exit('Форма устарела, обновите страницу');
}
function input(string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

set_exception_handler(function (Throwable $error): void {
    error_log((string) $error);
    http_response_code(500);
    exit('Не удалось выполнить запрос, попробуйте позже');
});
$dataDir = getenv('APP_DATA_DIR') ?: __DIR__ . '/data';
if (!is_dir($dataDir) && !mkdir($dataDir, 0700, true) && !is_dir($dataDir)) {
    throw new RuntimeException('Cannot create data directory');
}
$db = new PDO('sqlite:' . $dataDir . '/catalog.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);
$db->exec('PRAGMA foreign_keys = ON');
$db->exec('PRAGMA busy_timeout = 5000');
$db->exec('PRAGMA journal_mode = WAL');
$db->exec('CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL
)');
$db->exec('CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    name TEXT NOT NULL, manufacturer TEXT NOT NULL, category TEXT NOT NULL,
    color TEXT NOT NULL, material TEXT NOT NULL, packaging TEXT NOT NULL,
    price INTEGER NOT NULL CHECK(price >= 0),
    quantity INTEGER NOT NULL CHECK(quantity >= 0)
)');
$db->exec('CREATE INDEX IF NOT EXISTS products_user ON products(user_id)');
$db->exec('CREATE TABLE IF NOT EXISTS dictionary_values (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    field TEXT NOT NULL, value TEXT NOT NULL,
    UNIQUE(user_id, field, value)
)');
$db->exec('CREATE TABLE IF NOT EXISTS auth_attempts (
    bucket TEXT PRIMARY KEY, attempts INTEGER NOT NULL, expires INTEGER NOT NULL
)');
$db->exec('DELETE FROM auth_attempts WHERE expires < ' . time());
$db->sqliteCreateFunction('contains_text', static function ($value, $needle): int {
    return preg_match('~' . preg_quote((string) $needle, '~') . '~iu', (string) $value) === 1 ? 1 : 0;
}, 2);

$dictionaryFields = [
    'manufacturer' => 'Производитель', 'category' => 'Категория',
    'color' => 'Цвет', 'material' => 'Материал', 'packaging' => 'Упаковка'
];
function seedCatalog(PDO $db, int $userId): void {
    $defaults = [
        'manufacturer' => ['Erich Krause', 'Koh-I-Noor', 'Hatber', 'SvetoCopy', 'Brauberg', 'Milan', 'Attache'],
        'category' => ['Письменные', 'Бумажные', 'Офисные', 'Рисование'],
        'color' => ['Синий', 'Черный', 'Красный', 'Белый', 'Не указан'],
        'material' => ['Пластик', 'Металл', 'Бумага', 'Дерево', 'Резина', 'Не указан'],
        'packaging' => ['Без упаковки', 'Блистер', 'Коробка', 'Пакет', 'Набор']
    ];
    $insert = $db->prepare('INSERT INTO dictionary_values (user_id, field, value) VALUES (?, ?, ?)');
    foreach ($defaults as $field => $values) {
        foreach ($values as $value) $insert->execute([$userId, $field, $value]);
    }
    $insert = $db->prepare('INSERT INTO products
        (user_id, name, manufacturer, category, color, material, packaging, price, quantity)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $products = [
        ['Ручка шариковая', 'Erich Krause', 'Письменные', 'Синий', 'Пластик', 'Блистер', 120, 45],
        ['Карандаш HB', 'Koh-I-Noor', 'Письменные', 'Черный', 'Дерево', 'Коробка', 70, 60],
        ['Тетрадь 48 листов', 'Hatber', 'Бумажные', 'Синий', 'Бумага', 'Без упаковки', 85, 100],
        ['Бумага A4', 'SvetoCopy', 'Бумажные', 'Белый', 'Бумага', 'Пакет', 650, 25],
        ['Степлер №10', 'Brauberg', 'Офисные', 'Черный', 'Металл', 'Коробка', 310, 15],
        ['Ластик белый', 'Milan', 'Письменные', 'Белый', 'Резина', 'Блистер', 95, 40],
        ['Набор маркеров', 'Attache', 'Рисование', 'Красный', 'Пластик', 'Набор', 420, 18]
    ];
    foreach ($products as $product) $insert->execute(array_merge([$userId], $product));
}
$currentUser = null;
if (isset($_SESSION['user_id'])) {
    if (time() - ($_SESSION['last_active'] ?? 0) > 7200) {
        unset($_SESSION['user_id']);
    } else {
        $query = $db->prepare('SELECT id, username FROM users WHERE id = ?');
        $query->execute([$_SESSION['user_id']]);
        $currentUser = $query->fetch() ?: null;
        $_SESSION['last_active'] = time();
    }
}
