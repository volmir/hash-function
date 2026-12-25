<?php

require __DIR__ . '/autoload.php';

if ($argc !== 2) {
    fwrite(STDERR, "Использование: php hash.php \"<строка>\"\n");
    exit(2);
}
try {
    $hash = new Hash\SimpleHash();
    echo $hash->get128bit($argv[1]) . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
