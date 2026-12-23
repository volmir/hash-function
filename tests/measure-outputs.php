<?php

declare(strict_types=1);

use Hash\SimpleHash;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\DataSets;

require __DIR__ . '/../autoload.php';

const STUDY_SEEDS = [701, 702, 703];
const STUDY_INPUTS = 500000;
const DISTRIBUTION_INPUTS = 100000;
const SAC_SAMPLES = 5000;

// Сопоставляем только результаты одинаковой ширины.
function studyAlgorithms(int $bits): array
{
    $hash = new SimpleHash();
    $bytes = intdiv($bits, 8);
    $algorithms = $bits === 32
        ? [
            'SimpleHash32' => static fn (string $input): string => hex2bin($hash->get32bit($input)),
            'SimpleHash128/32' => static fn (string $input): string => hex2bin(substr($hash->get128bit($input), 0, 8)),
        ]
        : ['SimpleHash128' => static fn (string $input): string => hex2bin($hash->get128bit($input))];

    $references = $bits === 32 ? ['crc32b', 'xxh32', 'md5', 'sha256'] : ['md5', 'sha256'];
    foreach ($references as $name) {
        if (!in_array($name, hash_algos(), true)) {
            fwrite(STDERR, "Эталон $name отсутствует, пропуск.\n");
            continue;
        }
        $algorithms[$name] = static fn (string $input): string => substr(hash($name, $input, true), 0, $bytes);
    }

    return $algorithms;
}

// Наблюдения из одного столбца храним в строке. Побитовое И считает совместные единицы.
function studyDistribution(string $rows, int $bits): array
{
    $bytes = intdiv($bits, 8);
    $count = intdiv(strlen($rows), $bytes);
    $planes = array_fill(0, $bits, '');
    $byteCounts = array_fill(0, $bytes, array_fill(0, 256, 0));
    for ($offset = 0; $offset < strlen($rows); $offset += $bytes) {
        for ($byte = 0; $byte < $bytes; $byte++) {
            $value = ord($rows[$offset + $byte]);
            $byteCounts[$byte][$value]++;
            for ($bit = 0; $bit < 8; $bit++) {
                $planes[$byte * 8 + $bit] .= chr(($value >> $bit) & 1);
            }
        }
    }

    $ones = array_map(static fn (string $p): int => substr_count($p, "\1"), $planes);
    $maxPhi = 0.0;
    $undefined = 0;
    for ($i = 0; $i < $bits; $i++) {
        for ($j = $i + 1; $j < $bits; $j++) {
            $a = $ones[$i];
            $b = $ones[$j];
            $denominator = sqrt((float) $a * $b * ($count - $a) * ($count - $b));
            if ($denominator === 0.0) {
                $undefined++;
                continue;
            }
            $both = substr_count($planes[$i] & $planes[$j], "\1");
            $maxPhi = max($maxPhi, abs(($both * $count - $a * $b) / $denominator));
        }
    }

    $chi = array_map(static function (array $counts) use ($count): float {
        $expected = $count / 256;
        return \Tests\Metrics::chiSquare($counts, $expected);
    }, $byteCounts);

    return [
        'samples' => $count,
        'ones_min' => min($ones) / $count,
        'ones_max' => max($ones) / $count,
        'phi_abs_max' => $undefined === $bits * ($bits - 1) / 2 ? null : $maxPhi,
        'phi_undefined_pairs' => $undefined,
        'byte_chi2' => $chi,
    ];
}

// Каждое следующее вхождение результата образует пару с каждым предыдущим.
function studyCounts(?callable $hash, int $bits, int $seed, int $inputCount): array
{
    $bytes = intdiv($bits, 8);
    $random = new Randomizer(new Mt19937(4194304 + $seed));
    $seen = [];
    $pairs = 0;
    $rows = '';
    foreach (DataSets::inputs('random', $inputCount, $seed) as $index => $input) {
        $digest = $hash === null ? $random->getBytes($bytes) : $hash($input);
        if (strlen($digest) !== $bytes) {
            throw new RuntimeException('Неожиданный размер хеша.');
        }
        $key = $bytes === 4 ? unpack('N', $digest)[1] : $digest;
        $previous = $seen[$key] ?? 0;
        $pairs += $previous;
        $seen[$key] = $previous + 1;
        if ($seed === STUDY_SEEDS[0] && $index < DISTRIBUTION_INPUTS) {
            $rows .= $digest;
        }
    }
    $repeats = $inputCount - count($seen);
    unset($seen);
    return [
        'seed' => $seed,
        'samples' => $inputCount,
        'repeats' => $repeats,
        'pairs' => $pairs,
        'distribution' => $rows === '' ? null : studyDistribution($rows, $bits),
    ];
}

// На коротких входах считаем каждую неупорядоченную пару один раз.
function studySac(?callable $hash, int $bits, int $length, int $sampleCount): array
{
    $bytes = intdiv($bits, 8);
    $inputBits = $length <= 2 ? range(0, $length * 8 - 1) : [];
    if ($length > 2) {
        foreach ([0, intdiv($length, 2), $length - 1] as $byte) {
            array_push($inputBits, ...range(8 * $byte, 8 * $byte + 7));
        }
    }
    $samples = $length <= 2 ? 1 << (8 * $length) : $sampleCount;
    $random = new Randomizer(new Mt19937(7340032 + $length));
    mt_srand(900 + $length);
    $inputs = [];
    $base = [];
    for ($i = 0; $i < $samples; $i++) {
        if ($length <= 2) {
            $input = $length === 1 ? chr($i) : pack('v', $i);
        } else {
            // Индекс находится вне меняемых позиций и исключает повтор входа между парами.
            $input = DataSets::randomBytes($length);
            $input[1] = chr($i >> 8);
            $input[2] = chr($i & 255);
        }
        $inputs[] = $input;
        $base[] = $hash === null ? $random->getBytes($bytes) : $hash($input);
    }

    $histogram = array_fill(0, $bits + 1, 0);
    $ranges = [];
    $differenceDistribution = null;
    $pairsPerBit = $length <= 2 ? intdiv($samples, 2) : $samples;
    $byteMasks = [];
    for ($value = 0; $value < 256; $value++) {
        $positions = [];
        for ($bit = 0; $bit < 8; $bit++) {
            if ($value & (1 << $bit)) {
                $positions[] = $bit;
            }
        }
        $byteMasks[$value] = $positions;
    }

    foreach ($inputBits as $inputBit) {
        $newCounts = array_fill(0, $bits, 0);
        $byte = intdiv($inputBit, 8);
        $position = $inputBit % 8;
        $mask = 1 << $position;
        $rows = '';
        foreach ($inputs as $i => $original) {
            if ($length <= 2) {
                if ($i & (1 << $inputBit)) {
                    continue;
                }
                $updated = $base[$i | (1 << $inputBit)];
            } else {
                $original[$byte] = chr(ord($original[$byte]) ^ $mask);
                $updated = $hash === null ? $random->getBytes($bytes) : $hash($original);
            }
            $difference = $base[$i] ^ $updated;
            $distance = 0;
            for ($out = 0; $out < $bytes; $out++) {
                $positions = $byteMasks[ord($difference[$out])];
                $distance += count($positions);
                foreach ($positions as $outBit) {
                    $newCounts[$out * 8 + $outBit]++;
                }
            }
            $histogram[$distance]++;
            if ($inputBit === 0) {
                $rows .= $difference;
            }
        }
        if ($inputBit === 0) {
            $differenceDistribution = studyDistribution($rows, $bits);
        }
        $ranges[$byte][] = [min($newCounts), max($newCounts)];
    }

    $summary = array_map(static function (array $positionRanges) use ($pairsPerBit): array {
        return [
            'min' => min(array_column($positionRanges, 0)) / $pairsPerBit,
            'max' => max(array_column($positionRanges, 1)) / $pairsPerBit,
        ];
    }, $ranges);
    $weighted = 0;
    foreach ($histogram as $distance => $count) {
        $weighted += $distance * $count;
    }

    return [
        'length' => $length,
        'distinct_sample_outputs' => count(array_unique($base, SORT_STRING)),
        'pairs_per_input_bit' => $pairsPerBit,
        'input_bits' => count($inputBits),
        'mean_hamming' => $weighted / array_sum($histogram),
        'hamming_histogram' => $histogram,
        'sac_by_input_byte' => $summary,
        'difference_distribution_first_bit' => $differenceDistribution,
    ];
}

// Прогрев и подготовка входов исключены из замера.
function studyBench(array $algorithms, int $iterations): array
{
    mt_srand(810);
    $results = [];
    foreach ([8, 32, 128] as $length) {
        $inputs = [];
        for ($i = 0; $i < 128; $i++) {
            $inputs[] = DataSets::randomBytes($length);
        }
        foreach ($algorithms as $digest) {
            foreach ($inputs as $input) {
                $digest($input);
            }
        }
        $repeats = [];
        $names = array_keys($algorithms);
        for ($trial = 0; $trial < 5; $trial++) {
            for ($offset = 0; $offset < count($names); $offset++) {
                $name = $names[($trial + $offset) % count($names)];
                $digest = $algorithms[$name];
                $start = hrtime(true);
                for ($i = 0; $i < $iterations; $i++) {
                    $digest($inputs[$i & 127]);
                }
                $repeats[$name][] = $iterations * 1e9 / (hrtime(true) - $start);
            }
        }
        foreach ($repeats as $name => $rates) {
            $sorted = $rates;
            sort($sorted, SORT_NUMERIC);
            $results[$name][$length] = [
                'hashes_per_second' => $sorted[2],
                'mib_per_second' => $length * $sorted[2] / (2 ** 20),
                'runs' => $rates,
            ];
        }
    }

    return $results;
}

$mode = $argv[1] ?? '';
$width = $argv[2] ?? '';
$quick = ($argv[3] ?? '') === '--quick';
if ($argc !== ($quick ? 4 : 3) || !in_array($mode, ['counts', 'sac', 'bench'], true)
    || !in_array($width, ['32', '128'], true)) {
    fwrite(STDERR, "Использование: php tests/measure-outputs.php counts|sac|bench 32|128 [--quick]\n");
    exit(2);
}

$bits = (int) $width;
$algorithms = studyAlgorithms($bits);
if ($mode === 'bench') {
    $data = studyBench($algorithms, $quick ? 1000 : 25000);
} else {
    $algorithms['uniform'] = null;
    $data = [];
    $seeds = $quick ? [STUDY_SEEDS[0]] : STUDY_SEEDS;
    $inputCount = $quick ? 10000 : STUDY_INPUTS;
    $lengths = $quick ? [1, 8] : [1, 2, 8, 32, 64];
    $sampleCount = $quick ? 500 : SAC_SAMPLES;
    foreach ($algorithms as $name => $hash) {
        $data[$name] = $mode === 'counts'
            ? array_map(static fn (int $seed): array => studyCounts($hash, $bits, $seed, $inputCount), $seeds)
            : array_map(static fn (int $length): array => studySac($hash, $bits, $length, $sampleCount), $lengths);
        fwrite(STDERR, "$mode/$bits $name: выполнено.\n");
    }
}
echo json_encode(['mode' => $mode, 'bits' => $bits, 'quick' => $quick, 'php' => PHP_VERSION, 'results' => $data],
    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
