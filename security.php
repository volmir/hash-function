<?php

require __DIR__ . '/autoload.php';

if ($argc > 2 || ($argc === 2 && !preg_match('/\A--step=([1-3])\z/', $argv[1], $matches))) {
    fwrite(STDERR, "Использование: php security.php [--step=1..3] (одно число от 1 до 3)\n");
    exit(2);
}

$steps = $argc === 2 ? [(int) $matches[1]] : range(1, 3);
$success = true;
try {
    foreach ($steps as $step) {
        $class = 'Security\\Step' . $step;
        $instance = new $class();
        $result = $instance->run();
        $success = $result && $success;
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Ошибка проверки: " . $error->getMessage() . "\n");
    exit(1);
}
exit($success ? 0 : 1);
