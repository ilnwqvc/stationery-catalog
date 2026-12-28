<?php
declare(strict_types=1);

function h($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function input(string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}
function validUsername(string $username): bool {
    return preg_match('/^[a-z0-9_]{3,32}$/D', $username) === 1;
}
function containsText($value, $needle): int {
    return preg_match('~' . preg_quote((string) $needle, '~') . '~iu', (string) $value) === 1 ? 1 : 0;
}
