<?php
declare(strict_types=1);
$base = $argv[1] ?? '';
if (!preg_match('~^http://127\.0\.0\.1:\d+$~', $base) || !getenv('APP_DATA_DIR')) {
    exit("Tests require a temporary local server and APP_DATA_DIR\n");
}
final class Client {
    public string $cookie = '';
    public string $csrf = '';
    public int $status = 0;
    public function __construct(private string $base) {}
    public function request(string $path, ?array $form = null): string {
        for ($redirects = 0; $redirects < 6; ++$redirects) {
            $context = stream_context_create(['http' => [
                'method' => $form === null ? 'GET' : 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\nCookie: {$this->cookie}\r\nConnection: close\r\n",
                'content' => $form === null ? '' : http_build_query($form),
                'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10,
            ]]);
            $body = file_get_contents($this->base . $path, false, $context);
            if ($body === false) throw new RuntimeException('HTTP request failed');
            preg_match('~HTTP/\S+ (\d+)~', $http_response_header[0], $match);
            $this->status = (int) $match[1];
            $location = null;
            foreach ($http_response_header as $header) {
                if (preg_match('~^Set-Cookie: (stationery_session=[^;]*)~i', $header, $match)) $this->cookie = $match[1];
                if (stripos($header, 'Location: ') === 0) $location = trim(substr($header, 10));
            }
            if ($this->status >= 500) throw new RuntimeException('Server returned ' . $this->status);
            if ($location !== null && in_array($this->status, [302, 303], true)) {
                $path = '/' . ltrim(preg_replace('~^\./~', '', $location), '/');
                $form = null;
                continue;
            }
            if (preg_match('~name="csrf" value="([^"]+)"~', $body, $match)) $this->csrf = $match[1];
            return $body;
        }
        throw new RuntimeException('Too many redirects');
    }
    public function post(array $data, string $path = '/'): string {
        return $this->request($path, $data + ['csrf' => $this->csrf]);
    }
}
$count = 0;
function check(bool $passed, string $name): void {
    global $count;
    if (!$passed) throw new RuntimeException('FAIL: ' . $name);
    ++$count;
    echo 'PASS: ' . $name . PHP_EOL;
}
try {
    $a = new Client($base);
    $b = new Client($base);
    $guest = $a->request('/');
    check(str_contains($guest, 'Создать аккаунт') && !str_contains($guest, 'Ручка шариковая'), 'Anonymous catalog blocked');
    $password = 'TestPassword123!';
    $html = $a->post(['username'=>'alice', 'password'=>'short', 'password_repeat'=>'short'], '/auth.php?mode=register');
    check(!str_contains($html, 'Выйти'), 'Short password rejected');
    $html = $a->post(['username'=>'alice', 'password'=>$password, 'password_repeat'=>$password], '/auth.php?mode=register');
    check(str_contains($html, 'Ручка шариковая') && str_contains($html, 'Выйти'), 'Registration and sample catalog');
    $db = new PDO('sqlite:' . getenv('APP_DATA_DIR') . '/catalog.sqlite');
    $alice = (int) $db->query("SELECT id FROM users WHERE username='alice'")->fetchColumn();
    $hash = $db->query("SELECT password_hash FROM users WHERE id=$alice")->fetchColumn();
    check($hash !== $password && password_verify($password, $hash), 'Password stored as hash');
    $b->request('/auth.php');
    $html = $b->post(['username'=>'alice', 'password'=>$password, 'password_repeat'=>$password], '/auth.php?mode=register');
    check(str_contains($html, 'Этот логин уже занят'), 'Duplicate account rejected');
    $b->post(['username'=>'bob', 'password'=>$password, 'password_repeat'=>$password], '/auth.php?mode=register');
    $product = ['action'=>'add_product','name'=>'CI special товар <script>alert(1)</script>',
        'manufacturer'=>'Erich Krause','category'=>'Письменные','color'=>'Синий',
        'material'=>'Пластик','packaging'=>'Блистер','price'=>'123','quantity'=>'2'];
    $before = (int) $db->query('SELECT COUNT(*) FROM products')->fetchColumn();
    $a->post($product + ['csrf'=>'invalid']);
    check($a->status === 403 && (int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn() === $before, 'CSRF blocks write');
    $html = $a->post($product);
    check((int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn() === $before + 1, 'Product inserted');
    check(str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>alert(1)</script>'), 'Product HTML escaped');
    $id = (int)$db->query("SELECT MAX(id) FROM products WHERE user_id=$alice")->fetchColumn();
    $html = $b->request('/');
    check(!str_contains($html, 'CI special'), 'Other account cannot view product');
    $b->post(['action'=>'delete_product', 'id'=>$id]);
    check((bool)$db->query("SELECT id FROM products WHERE id=$id")->fetchColumn(), 'Other account cannot delete product');
    $html = $a->request('/?field=name&text=' . rawurlencode('РУЧКА'));
    check(str_contains($html, 'Ручка шариковая') && !str_contains($html, 'CI special'), 'Cyrillic substring search');
    $html = $a->request('/?field=price&from=123&to=123');
    check(str_contains($html, 'CI special') && !str_contains($html, 'Ручка шариковая'), 'Inclusive price interval');
    $html = $a->request('/?field=quantity&from=2&to=2');
    check(str_contains($html, 'CI special'), 'Quantity interval');
    $a->post(array_replace($product, ['price'=>'-1']));
    check((int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn() === $before + 1, 'Negative price rejected');
    $a->post(array_replace($product, ['manufacturer'=>'unknown']));
    check((int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn() === $before + 1, 'Unknown dictionary rejected');
    $dictionary = (int)$db->query("SELECT id FROM dictionary_values WHERE user_id=$alice AND field='manufacturer' AND value='Erich Krause'")->fetchColumn();
    $a->post(['action'=>'delete_dictionary','id'=>$dictionary]);
    check((bool)$db->query("SELECT id FROM dictionary_values WHERE id=$dictionary")->fetchColumn(), 'Used dictionary protected');
    $a->post(['action'=>'add_dictionary','field'=>'color','value'=>'CI color']);
    $dictionary = (int)$db->query("SELECT id FROM dictionary_values WHERE user_id=$alice AND field='color' AND value='CI color'")->fetchColumn();
    check($dictionary > 0, 'Dictionary inserted');
    $b->post(['action'=>'delete_dictionary','id'=>$dictionary]);
    check((bool)$db->query("SELECT id FROM dictionary_values WHERE id=$dictionary")->fetchColumn(), 'Other account cannot delete dictionary');
    $a->post(['action'=>'delete_dictionary','id'=>$dictionary]);
    check(!$db->query("SELECT id FROM dictionary_values WHERE id=$dictionary")->fetchColumn(), 'Unused dictionary deleted');
    $a->post(['action'=>'delete_product','id'=>$id]);
    check(!$db->query("SELECT id FROM products WHERE id=$id")->fetchColumn(), 'Own product deleted');
    $html = $a->post(['action'=>'logout']);
    check(str_contains($html, 'Создать аккаунт'), 'Logout');
    $html = $a->post(['username'=>'alice','password'=>'wrong'], '/auth.php');
    check(str_contains($html, 'Неверный логин или пароль'), 'Wrong password rejected');
    $html = $a->post(['username'=>'alice','password'=>$password], '/auth.php');
    check(str_contains($html, 'Выйти') && !str_contains($html, 'CI special'), 'Login and saved deletion');
    $a->post(['action'=>'logout']);
    $db->exec("INSERT OR REPLACE INTO auth_attempts VALUES ('name:blocked',20," . (time()+900) . ')');
    $a->post(['username'=>'blocked','password'=>'wrong'], '/auth.php');
    check($a->status === 429, 'Login rate limit');
    echo "$count integration checks passed\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
