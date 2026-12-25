<?php
require dirname(__DIR__) . '/bootstrap.php';
if ($currentUser) redirect('./');
$error = '';
$mode = ($_GET['mode'] ?? '') === 'register' ? 'register' : 'login';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = strtolower(input('username'));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    // ограничение попыток сохраняется в базе и не сбрасывается удалением cookie
    $buckets = ['ip:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 'name:' . $username];
    $limited = false;
    foreach ($buckets as $bucket) {
        $query = $db->prepare('SELECT attempts FROM auth_attempts WHERE bucket = ?');
        $query->execute([$bucket]);
        if ((int) $query->fetchColumn() >= 20) $limited = true;
    }
    if ($limited) {
        http_response_code(429);
        $error = 'Слишком много попыток, повторите через 15 минут';
    } else {
        $query = $db->prepare('INSERT INTO auth_attempts (bucket, attempts, expires) VALUES (?, 1, ?)
            ON CONFLICT(bucket) DO UPDATE SET attempts = attempts + 1');
        foreach ($buckets as $bucket) $query->execute([$bucket, time() + 900]);
        $validName = preg_match('/^[a-z0-9_]{3,32}$/D', $username) === 1;
        if ($mode === 'register') {
            if (!$validName || strlen($password) < 10 || strlen($password) > 72) {
                $error = 'Логин: 3–32 латинские буквы, цифры или _. Пароль: от 10 до 72 байт';
            } elseif ($password !== ($_POST['password_repeat'] ?? '')) {
                $error = 'Пароли не совпадают';
            } else {
                $db->beginTransaction();
                try {
                    $query = $db->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
                    $query->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
                    $userId = (int) $db->lastInsertId();
                    seedCatalog($db, $userId);
                    $db->commit();
                } catch (PDOException $e) {
                    $db->rollBack();
                    if ((int) ($e->errorInfo[1] ?? 0) !== 19) throw $e;
                    $error = 'Этот логин уже занят';
                }
            }
        } else {
            $query = $db->prepare('SELECT id, password_hash FROM users WHERE username = ?');
            $query->execute([$username]);
            $user = $query->fetch();
            // одинаковая проверка пароля даже для отсутствующего пользователя
            $hash = $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            if (strlen($password) <= 72 && password_verify($password, $hash) && $user) {
                $userId = (int) $user['id'];
            } else {
                $error = 'Неверный логин или пароль';
            }
        }
        if (isset($userId)) {
            $query = $db->prepare('DELETE FROM auth_attempts WHERE bucket = ?');
            $query->execute(['name:' . $username]);
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            $_SESSION['last_active'] = time();
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            redirect('./');
        }
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
    <!-- gitverse-ci-home-deploy -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $mode === 'register' ? 'Регистрация' : 'Вход' ?> | Каталог канцтоваров</title>
    <link rel="stylesheet" href="./style.css">
</head>
<body>
<main class="auth">
    <h1>Каталог канцтоваров!!</h1>
    <h2><?= $mode === 'register' ? 'Регистрация' : 'Вход' ?></h2>
    <?php if ($error): ?><p class="message"><?= h($error) ?></p><?php endif ?>
    <form method="post">
        <?= csrf() ?>
        <label>Логин <input name="username" autocomplete="username" pattern="[a-zA-Z0-9_]{3,32}" maxlength="32" required value="<?= h(input('username')) ?>"></label>
        <label>Пароль <input type="password" name="password" autocomplete="<?= $mode === 'register' ? 'new-password' : 'current-password' ?>" required></label>
        <?php if ($mode === 'register'): ?>
            <p>Логин: 3–32 латинские буквы, цифры или _. Пароль: минимум 10 символов</p>
            <label>Повтор пароля <input type="password" name="password_repeat" autocomplete="new-password" required></label>
        <?php endif ?>
        <button><?= $mode === 'register' ? 'Зарегистрироваться' : 'Войти' ?></button>
    </form>
    <p><a href="?mode=<?= $mode === 'register' ? 'login' : 'register' ?>"><?= $mode === 'register' ? 'Уже есть аккаунт? Войти' : 'Создать аккаунт' ?></a></p>
</main>
</body>
</html>
