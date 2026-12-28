<?php
require dirname(__DIR__) . '/functions.php';
$checks = [
    'HTML escaping' => h('<script>"&') === '&lt;script&gt;&quot;&amp;',
    'Cyrillic is preserved' => h('Ручка') === 'Ручка',
    'Valid username' => validUsername('user_123'),
    'Short username rejected' => !validUsername('ab'),
    'Long username rejected' => !validUsername(str_repeat('a', 33)),
    'Username with spaces rejected' => !validUsername('a b'),
    'Username with SQL rejected' => !validUsername("' OR 1=1 --"),
    'Username boundary' => validUsername(str_repeat('a', 32)),
    'Cyrillic substring case' => containsText('Ручка синяя', 'РУЧКА') === 1,
    'Absent substring' => containsText('Ручка', 'тетрадь') === 0,
    'Literal regexp characters' => containsText('Набор [A+B]', '[a+b]') === 1,
    'Regexp is not executed' => containsText('Ручка', '.*') === 0,
    'Empty substring' => containsText('Ручка', '') === 1,
];
$_POST = ['name' => '  Товар  ', 'array' => ['x']];
$checks['Input is trimmed'] = input('name') === 'Товар';
$checks['Missing input'] = input('missing') === '';
$checks['Array input rejected'] = input('array') === '';
$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS' : 'FAIL') . ': ' . $name . PHP_EOL;
    if (!$passed) ++$failed;
}
echo count($checks) . ' unit checks, ' . $failed . ' failures' . PHP_EOL;
exit($failed ? 1 : 0);
