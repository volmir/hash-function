<?php

namespace Tests;

use InvalidArgumentException;
use Hash\SimpleHash;
use Throwable;

class Runner
{
    private const LEVELS = [
        1 => ['Смоук', 'Формат 32 hex и совпадение с эталонными векторами.'],
        2 => ['Детерминизм', 'Повторные вызовы должны давать одинаковый хеш одного входа.'],
        3 => ['Лавина', 'Изменение выходных битов при перевороте одного входного бита.'],
        4 => ['Коллизии', 'Число коллизий рядом с ожиданием по парадоксу дней рождения.'],
        5 => ['Распределение', 'Равномерность по полному диапазону 32 бит с помощью χ².'],
        6 => ['Сравнение', 'Результаты рядом с доступными промышленными хешами.'],
    ];

    private int $seed = 1;
    private array $measurements = [];
    private array $levelResults = [];
    private array $levelErrors = [];
    private const READINGS = [
        1 => 'Формат и эталоны должны совпасть, включая ведущие нули; это проверка работоспособности.',
        2 => 'Все сравнения должны совпасть; повтор, новый экземпляр и порядок не должны влиять на результат.',
        3 => 'Идеал: среднее 50%, каждый бит 0,50. Норма: среднее и все биты 0,45…0,55; иначе ПЛОХО. Последний символ здесь означает последний байт.',
        4 => 'Считаем повторные выходы и попарные коллизии на уникальных входах; ожидание n²/(2·2^bits). Норма: не больше 2·ожидание + 5. Малое ожидание ничего не доказывает.',
        5 => 'Меньше χ² — ближе к равномерности. Порог df + 6√(2df) + 18 — учебный ориентир, не точный p-value; превышение означает ПЛОХО.',
        6 => 'Все строки измерены на одинаковых данных. Слабые эталоны — наблюдение; код провала определяется результатами 32-битного диагностического префикса SimpleHash128.',
    ];

    // Разбираем опции и запускаем уровни по порядку, сохраняя итоговый код возврата.
    public function run(array $arguments): int
    {
        try {
            $options = $this->parseOptions($arguments);
        } catch (InvalidArgumentException $error) {
            fwrite(STDERR, 'Ошибка параметров: ' . $error->getMessage() . PHP_EOL
                . 'Запуск: php run.php [--level=1..6] [--seed=N]' . PHP_EOL);
            return 2;
        }

        $this->seed = $options['seed'];
        $this->measurements = [];
        $this->levelResults = [];
        $this->levelErrors = [];
        echo 'Seed: ' . $this->seed . PHP_EOL;
        $levels = $options['level'] === null ? array_keys(self::LEVELS) : [$options['level']];
        $passed = 0;
        $failed = 0;

        foreach ($levels as $level) {
            [$name, $purpose] = self::LEVELS[$level];
            echo PHP_EOL . 'Уровень ' . $level . ': ' . $name . PHP_EOL;
            echo 'Что проверяем: ' . $purpose . PHP_EOL;

            // Один seed даёт те же данные и при отдельном, и при общем запуске уровня.
            mt_srand($options['seed']);
            try {
                $success = match ($level) {
                    1 => $this->smoke(),
                    2 => $this->determinism(),
                    3 => $this->avalanche(),
                    4 => $this->collisions(),
                    5 => $this->distribution(),
                    6 => $this->comparison(),
                };
            } catch (Throwable $error) {
                $this->levelErrors[$level] = $error->getMessage();
                fwrite(STDERR, 'Ошибка уровня ' . $level . ': ' . $error->getMessage() . PHP_EOL);
                echo 'Результат: ПРОВАЛ — проверка завершилась исключением.' . PHP_EOL;
                $success = false;
            }

            echo 'Как читать: ' . self::READINGS[$level] . PHP_EOL;
            $this->levelResults[$level] = $success;
            if ($success) {
                $passed++;
            } else {
                $failed++;
            }
        }

        echo PHP_EOL . 'Итог: пройдено ' . $passed . ', провалено ' . $failed . '.' . PHP_EOL;

        if ($failed > 0) {
            return 1;
        }

        return 0;
    }

    // Возвращаем структурированный отчёт без разбора текста и без изменения критериев.
    public function getReport(): array
    {
        return [
            'seed' => $this->seed,
            'levels' => $this->levelResults,
            'errors' => $this->levelErrors,
            'measurements' => $this->measurements,
        ];
    }

    // Строгая проверка аргументов не даёт незаметно запустить другой уровень из-за опечатки.
    private function parseOptions(array $arguments): array
    {
        $options = ['level' => null, 'seed' => 1];
        $seen = [];
        foreach ($arguments as $argument) {
            if (preg_match('/\A--(level|seed)=(.*)\z/s', $argument, $matches) !== 1) {
                throw new InvalidArgumentException('Неизвестный аргумент: ' . $argument);
            }

            $name = $matches[1];
            if (isset($seen[$name])) {
                throw new InvalidArgumentException('Опция --' . $name . ' указана повторно.');
            }

            $value = filter_var($matches[2], FILTER_VALIDATE_INT);
            if ($value === false) {
                throw new InvalidArgumentException('--' . $name . ' должно быть целым числом в диапазоне PHP int.');
            }
            $options[$name] = $value;
            $seen[$name] = true;
        }

        if ($options['level'] !== null && !isset(self::LEVELS[$options['level']])) {
            throw new InvalidArgumentException('--level должно быть от 1 до 6.');
        }

        return $options;
    }

    // Результаты невелики; повторно используем их в уровне 6 без повторения миллионных прогонов.
    private function measure(string $name, string $kind, callable $hash, int $bits): array
    {
        $key = $name . ':' . $kind;
        if (!isset($this->measurements[$key]) && in_array($name, ['SimpleHash128/32', 'SimpleHash128'], true)) {
            $full = (new SimpleHash())->get128bit(...);
            $all = match ($kind) {
                'avalanche' => Metrics::avalancheWidths($full, [32, 128], $this->seed),
                'collisions' => Metrics::collisionWidths($full, [32, 128], $this->seed),
                'distribution' => Metrics::distributionWidths($full, [32, 128], $this->seed),
            };
            foreach ($all as $width => $result) {
                $this->measurements[($width === 32 ? 'SimpleHash128/32' : 'SimpleHash128') . ':' . $kind] = $result;
            }
        }
        if (!isset($this->measurements[$key])) {
            $this->measurements[$key] = match ($kind) {
                'avalanche' => Metrics::avalanche($hash, $bits, $this->seed),
                'collisions' => Metrics::collisions($hash, $bits, $this->seed),
                'distribution' => Metrics::distribution($hash, $bits, $this->seed),
            };
        }
        return $this->measurements[$key];
    }

    // Единственная публичная функция и диагностический префикс, только для тестов.
    private function ourHashes(): array
    {
        $hash = new SimpleHash();
        return [
            'SimpleHash128/32' => ['hash' => static fn (string $input): string => substr($hash->get128bit($input), 0, 8), 'bits' => 32],
            'SimpleHash128' => ['hash' => [$hash, 'get128bit'], 'bits' => 128],
        ];
    }

    // Эталонные hash() существуют только здесь; остальные уровни не зависят от их наличия.
    private function comparison(): bool
    {
        $hash = new SimpleHash();
        $algorithms = [
            'SimpleHash128/32' => static fn (string $input): string => substr($hash->get128bit($input), 0, 8),
        ];
        $available = array_fill_keys(hash_algos(), true);
        foreach (['crc32b', 'fnv1a32', 'murmur3a', 'xxh32', 'md5', 'sha256'] as $algorithm) {
            if (!isset($available[$algorithm])) {
                echo 'ПРОПУСК эталона ' . $algorithm . ': отсутствует в hash_algos().' . PHP_EOL;
                continue;
            }
            $algorithms[$algorithm] = static fn (string $input): string => substr(hash($algorithm, $input), 0, 8);
        }
        $avalancheRows = [];
        $collisionRows = [];
        $distributionRows = [];
        $summaryRows = [];
        $weak = [];
        $ownPass = false;
        foreach ($algorithms as $name => $function) {
            echo 'Измеряем ' . $name . ' (32 бит), seed=' . $this->seed . '…' . PHP_EOL;
            $avalanche = $this->measure($name, 'avalanche', $function, 32);
            $collisions = $this->measure($name, 'collisions', $function, 32);
            $distribution = $this->measure($name, 'distribution', $function, 32);
            $pass = $avalanche['pass'] && $collisions['pass'] && $distribution['pass'];
            if (!$pass) {
                $weak[] = $name;
            }
            if ($name === 'SimpleHash128/32') {
                $ownPass = $pass;
            }
            foreach (['any' => 'Любой байт', 'last' => 'Последний байт'] as $scenario => $label) {
                $a = $avalanche[$scenario];
                $avalancheRows[] = [$name, $label, sprintf('%.2f%%', 100 * $a['mean']),
                    sprintf('%.4f', $a['min']), sprintf('%.4f', $a['max']), $a['pass'] ? 'НОРМА' : 'ПЛОХО'];
            }
            foreach ($collisions['sets'] as $c) {
                $collisionRows[] = [$name, $c['name'], (string) $c['count'], (string) $c['collisions'], (string) $c['pairs'],
                    sprintf('%.5g', $c['expectedPairs']), sprintf('%.2f', $c['limit']), $c['pass'] ? 'НОРМА' : 'ПЛОХО'];
            }
            $distributionRows[] = [$name, sprintf('%.2f', $distribution['hexChi']),
                sprintf('%.2f', $distribution['positionChi']), sprintf('%.2f', $distribution['bitChi']),
                sprintf('%.2f', $distribution['worstBitChi']), sprintf('%.2f', $distribution['binChi']),
                $distribution['pass'] ? 'НОРМА' : 'ПЛОХО'];
            $summaryRows[] = [$name, $avalanche['pass'] ? 'НОРМА' : 'ПЛОХО',
                $collisions['pass'] ? 'НОРМА' : 'ПЛОХО', $distribution['pass'] ? 'НОРМА' : 'ПЛОХО',
                $pass ? 'НОРМА' : 'ПЛОХО'];
        }
        echo 'Результат: общие измерения уровней 3–5, ' . Metrics::AVALANCHE_SAMPLES
            . ' переворотов на сценарий, ' . Metrics::DISTRIBUTION_SAMPLES . ' входов распределения.' . PHP_EOL;
        echo PHP_EOL . 'Лавина: среднее и min/max вероятности изменения выходных битов.' . PHP_EOL;
        $this->printTable(['Алгоритм', 'Изменённый байт', 'Среднее', 'Min P', 'Max P', 'Оценка'],
            $avalancheRows, [2, 3, 4]);
        echo 'Норма: среднее 45…55%, все вероятности 0,45…0,55.' . PHP_EOL;

        echo PHP_EOL . 'Коллизии на уникальных входах: наблюдение рядом с ожиданием.' . PHP_EOL;
        $this->printTable(['Алгоритм', 'Набор', 'Входов', 'Повторы', 'Пары', 'Ожидание пар', 'Порог', 'Оценка'],
            $collisionRows, [2, 3, 4, 5, 6]);
        echo 'Ожидание E = n²/(2·2^32); порог = 2E+5. Малое ожидание ничего не доказывает.' . PHP_EOL;

        echo PHP_EOL . 'Распределение: χ² и учебные пороги в строке «Порог».' . PHP_EOL;
        array_unshift($distributionRows, ['Порог', sprintf('%.2f', Metrics::chiLimit(15)),
            sprintf('%.2f', Metrics::chiLimit(15)), sprintf('%.2f', Metrics::chiLimit(32)),
            sprintf('%.2f', Metrics::chiLimit(1)), sprintf('%.2f', Metrics::chiLimit(255)), '']);
        $this->printTable(['Алгоритм', 'Hex', 'Макс. поз.', 'Σ битов', 'Макс. бит', 'Бины', 'Оценка'],
            $distributionRows, [1, 2, 3, 4, 5]);
        echo 'Макс. поз. — худшая hex-позиция; макс. бит — худший выходной бит.' . PHP_EOL;

        echo PHP_EOL . 'Общая оценка по выбранным ориентирам.' . PHP_EOL;
        $this->printTable(['Алгоритм', 'Лавина', 'Коллизии', 'Распределение', 'Итог'], $summaryRows);
        echo 'Вывод: диагностический префикс SimpleHash128/32 ' . ($ownPass ? 'прошёл выбранные ориентиры.' : 'не прошёл выбранные ориентиры.')
            . ' Слабости по выбранным критериям: ' . ($weak === [] ? 'не обнаружены' : implode(', ', $weak))
            . '. Криптостойкость из этих результатов не следует.' . PHP_EOL;
        return $ownPass;
    }

    // Показываем частоты и критерии отдельно, чтобы числа легко сравнивались по столбцам.
    private function distribution(): bool
    {
        $pass = true;
        echo 'Результат: ' . Metrics::DISTRIBUTION_SAMPLES . ' уникальных случайных входов;'
            . ' 256 бинов покрывают 0x00000000…0xFFFFFFFF каждой 32-битной части.' . PHP_EOL;
        foreach ($this->ourHashes() as $name => $algorithm) {
            $row = $this->measure($name, 'distribution', $algorithm['hash'], $algorithm['bits']);
            echo PHP_EOL . $name . PHP_EOL . 'Hex-цифры (идеал 6,25%):' . PHP_EOL;
            $digitRows = [];
            $total = array_sum($row['digits']);
            for ($offset = 0; $offset < 4; $offset++) {
                $cells = [];
                for ($digit = $offset; $digit < 16; $digit += 4) {
                    $cells[] = sprintf('%x', $digit);
                    $cells[] = sprintf('%.3f%%', 100 * $row['digits'][$digit] / $total);
                }
                $digitRows[] = $cells;
            }
            $this->printTable(['Hex', 'Частота', 'Hex', 'Частота', 'Hex', 'Частота', 'Hex', 'Частота'],
                $digitRows, [1, 3, 5, 7]);

            echo 'P(1) по битам (идеал 0,50): строка — байт, столбец — смещение бита.' . PHP_EOL;
            echo 'Байты слева направо, внутри байта от младшего бита к старшему; нумерация с нуля.' . PHP_EOL;
            $bitRows = [];
            foreach (array_chunk($row['probabilities'], 8) as $byte => $chunk) {
                $cells = [($byte * 8) . '…' . ($byte * 8 + 7)];
                foreach ($chunk as $probability) {
                    $cells[] = sprintf('%.4f', $probability);
                }
                $bitRows[] = $cells;
            }
            $this->printTable(['Биты', '+0', '+1', '+2', '+3', '+4', '+5', '+6', '+7'],
                $bitRows, [1, 2, 3, 4, 5, 6, 7, 8]);

            echo 'Критерии равномерности (df — степени свободы):' . PHP_EOL;
            $criteria = [
                ['Hex-цифры', 'hexChi', 15],
                ['Худшая hex-позиция', 'positionChi', 15],
                ['Сумма по битам', 'bitChi', $algorithm['bits']],
                ['Худший бит', 'worstBitChi', 1],
                ['Бины (общая гистограмма)', 'binChi', 255],
                ['Худшая 32-битная часть', 'laneChi', 255],
            ];
            $criteriaRows = [];
            foreach ($criteria as [$label, $key, $degrees]) {
                $limit = Metrics::chiLimit($degrees);
                $criteriaRows[] = [$label, (string) $degrees, sprintf('%.2f', $row[$key]),
                    sprintf('%.2f', $limit), $row[$key] <= $limit ? 'НОРМА' : 'ПЛОХО'];
            }
            $this->printTable(['Проверка', 'df', 'χ²', 'Порог', 'Оценка'], $criteriaRows, [1, 2, 3]);
            echo 'Интерпретация: ' . ($row['pass'] ? 'НОРМА — явной неравномерности на этом наборе не обнаружено.'
                : 'ПЛОХО — хотя бы одна статистика превысила учебный порог.') . PHP_EOL;
            $pass = $pass && $row['pass'];
        }
        return $pass;
    }

    // Выравниваем текст по символам UTF-8, чтобы кириллица не сдвигала рамки в терминале.
    private function printTable(array $headers, array $rows, array $rightAligned = []): void
    {
        $widths = array_fill(0, count($headers), 0);
        foreach ([$headers, ...$rows] as $cells) {
            foreach ($cells as $column => $cell) {
                $widths[$column] = max($widths[$column], preg_match_all('/./u', $cell));
            }
        }
        $border = '+';
        foreach ($widths as $width) {
            $border .= str_repeat('-', $width + 2) . '+';
        }
        echo $border . PHP_EOL;
        foreach ([$headers, ...$rows] as $index => $cells) {
            $line = '|';
            foreach ($cells as $column => $cell) {
                $padding = str_repeat(' ', $widths[$column] - preg_match_all('/./u', $cell));
                $right = $index > 0 && in_array($column, $rightAligned, true);
                $line .= ' ' . ($right ? $padding . $cell : $cell . $padding) . ' |';
            }
            echo $line . PHP_EOL;
            if ($index === 0) {
                echo $border . PHP_EOL;
            }
        }
        echo $border . PHP_EOL;
    }

    private function collisions(): bool
    {
        $pass = true;
        echo 'Результат: случайные строки = 8 случайных байтов + 4 байта уникального индекса.' . PHP_EOL;
        foreach ($this->ourHashes() as $name => $algorithm) {
            $result = $this->measure($name, 'collisions', $algorithm['hash'], $algorithm['bits']);
            foreach ($result['sets'] as $row) {
                printf("%s, %s: n=%d, повторов %d, пар %d, ожидание пар %.6g, порог %.2f — %s\n",
                    $name, $row['name'], $row['count'], $row['collisions'], $row['pairs'], $row['expectedPairs'], $row['limit'],
                    $row['pass'] ? 'НОРМА' : 'ПЛОХО');
            }
            $pass = $pass && $result['pass'];
        }
        echo 'Повторы ограничены 2048 длинами: миллион длин потребовал бы около 500 млрд байт обработки.' . PHP_EOL;
        return $pass;
    }

    private function avalanche(): bool
    {
        $pass = true;
        echo 'Результат: ' . Metrics::AVALANCHE_SAMPLES . ' выборок на сценарий, раундов финализатора '
            . SimpleHash::AVALANCHE_ROUNDS . '.' . PHP_EOL;
        foreach ($this->ourHashes() as $name => $algorithm) {
            $result = $this->measure($name, 'avalanche', $algorithm['hash'], $algorithm['bits']);
            foreach (['any' => 'любой байт', 'last' => 'последний байт'] as $scenario => $label) {
                $row = $result[$scenario];
                printf("%s, %s: среднее %.2f%%, min/max P(изменения) %.4f…%.4f — %s\n",
                    $name, $label, 100 * $row['mean'], $row['min'], $row['max'], $row['pass'] ? 'НОРМА' : 'ПЛОХО');
            }
            $pass = $pass && $result['pass'];
        }
        return $pass;
    }

    // Сравниваем повторы, новые экземпляры и два порядка с исходными результатами и векторами.
    private function determinism(): bool
    {
        $vectors = require __DIR__ . '/vectors.php';
        $inputs = array_column($vectors, 'input');
        for ($i = 0; $i < 128; $i++) {
            $inputs[] = DataSets::randomBytes(mt_rand(1, 64));
        }
        $hash = new SimpleHash();
        $expected = [];
        $checks = 0;
        $failed = 0;
        $check = static function (string $actual, string $wanted, string $context) use (&$checks, &$failed): void {
            $checks++;
            if ($actual !== $wanted) {
                $failed++;
                if ($failed <= 5) {
                    fwrite(STDERR, $context . ': ожидалось ' . $wanted . ', получено ' . $actual . PHP_EOL);
                }
            }
        };
        foreach ($inputs as $index => $input) {
            $expected[$index] = $hash->get128bit($input);
            if (isset($vectors[$index])) {
                $check($expected[$index], $vectors[$index]['hash128'], 'Вектор ' . $index);
            }
            for ($repeat = 0; $repeat < 5; $repeat++) {
                $check($hash->get128bit($input), $expected[$index], 'Повтор ' . $index);
                $check((new SimpleHash())->get128bit($input), $expected[$index], 'Новый экземпляр ' . $index);
            }
        }
        foreach ([array_reverse(array_keys($inputs)), array_keys($inputs)] as $order) {
            foreach ($order as $index) {
                $check($hash->get128bit($inputs[$index]), $expected[$index], 'Порядок ' . $index);
            }
        }
        echo 'Результат: входов ' . count($inputs) . ', совпало ' . ($checks - $failed) . '/' . $checks
            . ', ошибок ' . $failed . '.' . PHP_EOL;
        return $failed === 0;
    }

    // Проверяем единственный публичный метод на пустом, текстовом, бинарном и длинном входах из векторов.
    private function smoke(): bool
    {
        if (PHP_VERSION_ID < 80500 || PHP_INT_SIZE < 8 || !extension_loaded('gmp')) {
            echo 'Результат: ПРОВАЛ — для арифметики алгоритма нужен 64-битный PHP 8.5+ с GMP.' . PHP_EOL;
            return false;
        }

        $hash = new SimpleHash();
        $vectors = require __DIR__ . '/vectors.php';
        $checks = 0;
        $formats = 0;
        $matches = 0;

        foreach ($vectors as $vector) {
            $checks++;
            try {
                $actual = $hash->get128bit($vector['input']);
            } catch (Throwable $error) {
                fwrite(STDERR, $vector['name'] . ': ' . $error->getMessage() . PHP_EOL);
                continue;
            }

            if (preg_match('/\A[0-9a-f]{32}\z/', $actual) === 1) {
                $formats++;
            } else {
                fwrite(STDERR, $vector['name'] . ': неверный формат: ' . $actual . PHP_EOL);
            }
            if ($actual === $vector['hash128']) {
                $matches++;
            } else {
                fwrite(STDERR, $vector['name'] . ': ожидалось ' . $vector['hash128']
                    . ', получено ' . $actual . PHP_EOL);
            }
        }

        $success = $checks > 0 && $formats === $checks && $matches === $checks;
        echo 'Результат: ' . ($success ? 'ПРОЙДЕН' : 'ПРОВАЛ') . '; входов ' . count($vectors)
            . ', формат ' . $formats . '/' . $checks . ', эталоны ' . $matches . '/' . $checks . '.' . PHP_EOL;

        return $success;
    }
}
