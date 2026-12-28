<?php
require dirname(__DIR__) . '/bootstrap.php';
if (!$currentUser) redirect('./auth.php');
$userId = (int) $currentUser['id'];
$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input('action');
    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
        redirect('./auth.php');
    }
    // транзакция исключает удаление справочника одновременно с добавлением товар
    $db->exec('BEGIN IMMEDIATE');
    try {
        if ($action === 'add_product') {
            $name = input('name');
            $price = filter_var(input('price'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
            $quantity = filter_var(input('quantity'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
            if ($name === '' || strlen($name) > 600 || $price === false || $quantity === false) {
                throw new InvalidArgumentException('Проверьте название, цену и количество');
            }
            $values = [];
            foreach ($dictionaryFields as $fieldName => $label) {
                $value = input($fieldName);
                $check = $db->prepare('SELECT id FROM dictionary_values WHERE user_id = ? AND field = ? AND value = ?');
                $check->execute([$userId, $fieldName, $value]);
                if (!$check->fetchColumn()) throw new InvalidArgumentException('Выберите значения из справочников');
                $values[] = $value;
            }
            $query = $db->prepare('INSERT INTO products
                (user_id, name, manufacturer, category, color, material, packaging, price, quantity)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $query->execute(array_merge([$userId, $name], $values, [$price, $quantity]));
            $message = 'Товар добавлен';
        } elseif ($action === 'delete_product') {
            $query = $db->prepare('DELETE FROM products WHERE id = ? AND user_id = ?');
            $query->execute([(int) input('id'), $userId]);
            $message = $query->rowCount() ? 'Товар удален' : 'Товар не найден';
        } elseif ($action === 'add_dictionary') {
            $fieldName = input('field');
            $value = input('value');
            if (!isset($dictionaryFields[$fieldName]) || $value === '' || strlen($value) > 300) {
                throw new InvalidArgumentException('Укажите поле и непустое значение длиной до 150 символов');
            }
            $query = $db->prepare('INSERT OR IGNORE INTO dictionary_values (user_id, field, value) VALUES (?, ?, ?)');
            $query->execute([$userId, $fieldName, $value]);
            $message = $query->rowCount() ? 'Значение добавлено' : 'Такое значение уже есть';
        } elseif ($action === 'delete_dictionary') {
            $query = $db->prepare('SELECT field, value FROM dictionary_values WHERE id = ? AND user_id = ?');
            $query->execute([(int) input('id'), $userId]);
            $row = $query->fetch();
            if (!$row || !isset($dictionaryFields[$row['field']])) throw new InvalidArgumentException('Значение не найдено');
            $fieldName = $row['field'];
            $check = $db->prepare("SELECT COUNT(*) FROM products WHERE user_id = ? AND $fieldName = ?");
            $check->execute([$userId, $row['value']]);
            if ($check->fetchColumn()) throw new InvalidArgumentException('Нельзя удалить значение, пока оно используется в таблице');
            $query = $db->prepare('DELETE FROM dictionary_values WHERE id = ? AND user_id = ?');
            $query->execute([(int) input('id'), $userId]);
            $message = 'Значение удалено';
        } else {
            throw new InvalidArgumentException('Неизвестное действие');
        }
        $db->exec('COMMIT');
    } catch (InvalidArgumentException $e) {
        $db->exec('ROLLBACK');
        $message = $e->getMessage();
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    $_SESSION['message'] = $message;
    redirect('./');
}

$options = [];
$dictionaryRows = [];
foreach ($dictionaryFields as $fieldName => $fieldLabel) {
    $query = $db->prepare("SELECT d.id, d.value,
        EXISTS(SELECT 1 FROM products p WHERE p.user_id = d.user_id AND p.$fieldName = d.value) AS used
        FROM dictionary_values d WHERE d.user_id = ? AND d.field = ? ORDER BY d.value");
    $query->execute([$userId, $fieldName]);
    $dictionaryRows[$fieldName] = $query->fetchAll();
    $options[$fieldName] = array_column($dictionaryRows[$fieldName], 'value');
}
$field = is_string($_GET['field'] ?? null) ? $_GET['field'] : '';
$textFields = array_merge(['name'], array_keys($dictionaryFields));
$numberFields = ['price', 'quantity'];
$sql = 'SELECT * FROM products WHERE user_id = ?';
$params = [$userId];
if (in_array($field, $textFields, true)) {
    $text = is_string($_GET['text'] ?? null) ? $_GET['text'] : '';
    $sql .= " AND contains_text($field, ?)";
    $params[] = substr($text, 0, 600);
} elseif (in_array($field, $numberFields, true)) {
    $from = filter_var($_GET['from'] ?? '', FILTER_VALIDATE_INT);
    $to = filter_var($_GET['to'] ?? '', FILTER_VALIDATE_INT);
    if ($from === false || $to === false || $from > $to) {
        $message = 'Неверно указан интервал';
        $sql .= ' AND 0';
    } else {
        $sql .= " AND $field BETWEEN ? AND ?";
        $params[] = $from;
        $params[] = $to;
    }
}
$query = $db->prepare($sql . ' ORDER BY id');
$query->execute($params);
$products = $query->fetchAll();
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Каталог канцтоваров</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main>
    <div class="table-title"><h1>Каталог канцтоваров</h1>
        <form method="post"><?= csrf() ?><span><?= h($currentUser['username']) ?></span>
            <input type="hidden" name="action" value="logout"><button>Выйти</button></form></div>

    <?php if ($message !== ''): ?>
        <p class="message"><?= h($message) ?></p>
    <?php endif; ?>

    <section>
        <h2>Добавить товар</h2>
        <form method="post" class="add-form">
                <?= csrf() ?>
            <input type="hidden" name="action" value="add_product">
            <label>Название
                <input name="name" required>
            </label>
            <?php foreach ($dictionaryFields as $fieldName => $fieldLabel): ?>
                <label><?= h($fieldLabel) ?>
                    <select name="<?= $fieldName ?>" required>
                        <?php foreach ($options[$fieldName] as $value): ?>
                            <option value="<?= h($value) ?>"><?= h($value) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endforeach; ?>
            <label>Цена
                <input type="number" name="price" min="0" required>
            </label>
            <label>Количество
                <input type="number" name="quantity" min="0" required>
            </label>
            <button>Добавить</button>
        </form>
    </section>

    <section>
        <h2>Справочникии</h2>
        <div class="dictionary-grid">
            <?php foreach ($dictionaryFields as $fieldName => $fieldLabel): ?>
                <div class="dictionary-card">
                    <h3><?= h($fieldLabel) ?></h3>
                    <form method="post" class="dictionary-add">
                <?= csrf() ?>
                        <input type="hidden" name="action" value="add_dictionary">
                        <input type="hidden" name="field" value="<?= $fieldName ?>">
                        <input name="value" placeholder="Новое значение" required>
                        <button>Добавить</button>
                    </form>
                    <ul>
                        <?php foreach ($dictionaryRows[$fieldName] as $row): ?>
                            <li>
                                <span><?= h($row['value']) ?></span>
                                <form method="post" onsubmit="return confirm('Удалить значение из справочника?')">
                <?= csrf() ?>
                                    <input type="hidden" name="action" value="delete_dictionary">
                                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                    <button class="small danger" <?= $row['used'] > 0 ? 'disabled' : '' ?>>
                                        <?= $row['used'] > 0 ? 'Используется' : 'Удалить' ?>
                                    </button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section>
        <h2>Поиск по тексту</h2>
        <form method="get" class="search-form">
            <select name="field">
                <option value="name">Название</option>
                <?php foreach ($dictionaryFields as $fieldName => $fieldLabel): ?>
                    <option value="<?= $fieldName ?>"><?= h($fieldLabel) ?></option>
                <?php endforeach; ?>
            </select>
            <input name="text" placeholder="Часть строки">
            <button>Найти</button>
        </form>

        <h2>Поиск по интервалу</h2>
        <form method="get" class="search-form">
            <select name="field">
                <option value="price">Цена</option>
                <option value="quantity">Количество</option>
            </select>
            <input type="number" name="from" placeholder="От" required>
            <input type="number" name="to" placeholder="До" required>
            <button>Найти</button>
        </form>
    </section>

    <section>
        <div class="table-title">
            <h2>Товары</h2>
            <a href="./">Показать все</a>
        </div>

        <?php if (count($products) === 0): ?>
            <p>Записей не найдено.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <tr>
                        <th>№</th>
                        <th>Название</th>
                        <th>Производитель</th>
                        <th>Категория</th>
                        <th>Цвет</th>
                        <th>Материал</th>
                        <th>Упаковка</th>
                        <th>Цена</th>
                        <th>Количество</th>
                        <th>Действие</th>
                    </tr>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td><?= $product['id'] ?></td>
                            <td><?= h($product['name']) ?></td>
                            <td><?= h($product['manufacturer']) ?></td>
                            <td><?= h($product['category']) ?></td>
                            <td><?= h($product['color']) ?></td>
                            <td><?= h($product['material']) ?></td>
                            <td><?= h($product['packaging']) ?></td>
                            <td><?= $product['price'] ?></td>
                            <td><?= $product['quantity'] ?></td>
                            <td>
                                <form method="post" onsubmit="return confirm('Удалить этот товар?')">
                <?= csrf() ?>
                                    <input type="hidden" name="action" value="delete_product">
                                    <input type="hidden" name="id" value="<?= $product['id'] ?>">
                                    <button class="small danger">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
