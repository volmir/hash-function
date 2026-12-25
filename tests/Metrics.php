<?php

namespace Tests;

use RuntimeException;

// Измерители работают с выходами одинаковой ширины; для семейства используется один полный хеш.
class Metrics
{
    public const AVALANCHE_SAMPLES = 5000;
    public const DISTRIBUTION_SAMPLES = 100000;
    public const PROBABILITY_MIN = 0.45;
    public const PROBABILITY_MAX = 0.55;

    public static function avalanche(callable $hash, int $bits, int $seed, int $samples = self::AVALANCHE_SAMPLES): array
    {
        return self::avalancheWidths($hash, [$bits], $seed, $samples)[$bits];
    }

    public static function avalancheWidths(callable $hash, array $widths, int $seed, int $samples = self::AVALANCHE_SAMPLES): array
    {
        $fullBits = max($widths);
        $result = [];
        foreach (['any', 'last'] as $scenario) {
            mt_srand($seed);
            $changes = array_fill(0, $fullBits, 0);
            for ($sample = 0; $sample < $samples; $sample++) {
                $input = DataSets::randomBytes(mt_rand(1, 64));
                $position = mt_rand(0, strlen($input) - 1);
                if ($scenario === 'last') {
                    $position = strlen($input) - 1;
                }
                $changed = $input;
                $changed[$position] = chr(ord($changed[$position]) ^ (1 << mt_rand(0, 7)));
                $before = self::digest($hash, $input, $fullBits);
                $after = self::digest($hash, $changed, $fullBits);
                $difference = hex2bin($before) ^ hex2bin($after);
                for ($byte = 0; $byte < strlen($difference); $byte++) {
                    $value = ord($difference[$byte]);
                    for ($bit = 0; $bit < 8; $bit++) {
                        $changes[$byte * 8 + $bit] += ($value >> $bit) & 1;
                    }
                }
            }
            foreach ($widths as $bits) {
                $prefix = array_slice($changes, 0, $bits);
                $probabilities = array_map(static fn (int $n): float => $n / $samples, $prefix);
                $mean = array_sum($prefix) / ($samples * $bits);
                $min = min($probabilities);
                $max = max($probabilities);
                $result[$bits][$scenario] = [
                    'samples' => $samples, 'mean' => $mean, 'min' => $min, 'max' => $max,
                    'probabilities' => $probabilities,
                    'pass' => $samples >= self::AVALANCHE_SAMPLES
                        && $mean >= self::PROBABILITY_MIN && $mean <= self::PROBABILITY_MAX
                        && $min >= self::PROBABILITY_MIN && $max <= self::PROBABILITY_MAX,
                ];
            }
        }
        foreach ($widths as $bits) {
            $result[$bits]['pass'] = $result[$bits]['any']['pass'] && $result[$bits]['last']['pass'];
        }
        return $result;
    }

    public static function collisions(callable $hash, int $bits, int $seed, ?array $sets = null): array
    {
        return self::collisionWidths($hash, [$bits], $seed, $sets)[$bits];
    }

    // Один полный хеш и отдельные счётчики повторов/попарных совпадений для каждого префикса.
    public static function collisionWidths(callable $hash, array $widths, int $seed, ?array $sets = null): array
    {
        $fullBits = max($widths);
        $results = [];
        foreach ($widths as $bits) {
            $results[$bits] = ['sets' => [], 'pass' => true];
        }
        foreach ($sets ?? DataSets::COLLISION_SETS as $kind => $set) {
            $seen = $pairs = $repeats = [];
            foreach ($widths as $bits) {
                $seen[$bits] = [];
                $pairs[$bits] = $repeats[$bits] = 0;
            }
            $count = 0;
            foreach (DataSets::inputs($kind, $set['count'], $seed) as $input) {
                $value = self::digest($hash, $input, $fullBits);
                foreach ($widths as $bits) {
                    $prefix = substr($value, 0, intdiv($bits, 4));
                    $key = $bits === 32 ? (int) hexdec($prefix) : 'h' . hex2bin($prefix);
                    $previous = $seen[$bits][$key] ?? 0;
                    $pairs[$bits] += $previous;
                    $repeats[$bits] += (int) ($previous > 0);
                    $seen[$bits][$key] = $previous + 1;
                }
                $count++;
            }
            foreach ($widths as $bits) {
                // Сохраняем прежний учебный порог; точное ожидание пар приводим отдельно.
                $expected = $count * $count / 2 / (2 ** $bits);
                $expectedPairs = $count * ($count - 1) / 2 / (2 ** $bits);
                $limit = 2 * $expected + 5;
                $pass = $repeats[$bits] <= $limit && $pairs[$bits] <= $limit;
                $results[$bits]['sets'][$kind] = [
                    'name' => $set['name'], 'count' => $count, 'collisions' => $repeats[$bits],
                    'pairs' => $pairs[$bits], 'expectedPairs' => $expectedPairs,
                    'expected' => $expected, 'limit' => $limit, 'pass' => $pass,
                ];
                $results[$bits]['pass'] = $results[$bits]['pass'] && $pass;
            }
            unset($seen);
        }
        return $results;
    }

    public static function distribution(callable $hash, int $bits, int $seed, int $samples = self::DISTRIBUTION_SAMPLES): array
    {
        return self::distributionWidths($hash, [$bits], $seed, $samples)[$bits];
    }

    // Собираем полные частоты один раз; характеристики префиксов выводим из них.
    public static function distributionWidths(callable $hash, array $widths, int $seed, int $samples = self::DISTRIBUTION_SAMPLES): array
    {
        $fullBits = max($widths);
        $positions = array_fill(0, intdiv($fullBits, 4), array_fill(0, 16, 0));
        $ones = array_fill(0, $fullBits, 0);
        $laneBins = array_fill(0, intdiv($fullBits, 32), array_fill(0, 256, 0));
        foreach (DataSets::inputs('random', $samples, $seed) as $input) {
            $binary = hex2bin(self::digest($hash, $input, $fullBits));
            for ($byte = 0; $byte < strlen($binary); $byte++) {
                $value = ord($binary[$byte]);
                $positions[$byte * 2][$value >> 4]++;
                $positions[$byte * 2 + 1][$value & 15]++;
                for ($bit = 0; $bit < 8; $bit++) {
                    $ones[$byte * 8 + $bit] += ($value >> $bit) & 1;
                }
                if ($byte % 4 === 0) {
                    $laneBins[intdiv($byte, 4)][$value]++;
                }
            }
        }
        $result = [];
        foreach ($widths as $bits) {
            $lanes = intdiv($bits, 32);
            $p = array_slice($positions, 0, intdiv($bits, 4));
            $o = array_slice($ones, 0, $bits);
            $l = array_slice($laneBins, 0, $lanes);
            $digits = array_fill(0, 16, 0);
            $bins = array_fill(0, 256, 0);
            foreach ($p as $row) {
                foreach ($row as $i => $count) $digits[$i] += $count;
            }
            foreach ($l as $row) {
                foreach ($row as $i => $count) $bins[$i] += $count;
            }
            $hexChi = self::chiSquare($digits, $samples * intdiv($bits, 4) / 16);
            $positionChi = array_map(static fn (array $counts): float => self::chiSquare($counts, $samples / 16), $p);
            $bitChi = array_map(static fn (int $n): float => self::chiSquare([$n, $samples - $n], $samples / 2), $o);
            $binChi = self::chiSquare($bins, $samples * $lanes / 256);
            $laneChi = array_map(static fn (array $counts): float => self::chiSquare($counts, $samples / 256), $l);
            $probabilities = array_map(static fn (int $n): float => $n / $samples, $o);
            $pass = $hexChi <= self::chiLimit(15) && max($positionChi) <= self::chiLimit(15)
                && array_sum($bitChi) <= self::chiLimit($bits) && max($bitChi) <= self::chiLimit(1)
                && $binChi <= self::chiLimit(255) && max($laneChi) <= self::chiLimit(255);
            $result[$bits] = [
                'samples' => $samples, 'digits' => $digits, 'probabilities' => $probabilities,
                'hexChi' => $hexChi, 'positionChi' => max($positionChi),
                'bitChi' => array_sum($bitChi), 'worstBitChi' => max($bitChi),
                'binChi' => $binChi, 'laneChi' => max($laneChi), 'bins' => $bins, 'pass' => $pass,
            ];
        }
        return $result;
    }

    public static function chiSquare(array $counts, float $expected): float
    {
        $sum = 0.0;
        foreach ($counts as $count) $sum += ($count - $expected) ** 2 / $expected;
        return $sum;
    }

    public static function chiLimit(int $degrees): float
    {
        return $degrees + 6 * sqrt(2 * $degrees) + 18;
    }

    private static function digest(callable $hash, string $input, int $bits): string
    {
        $value = $hash($input);
        if (!is_string($value) || preg_match('/\A[0-9a-f]{' . intdiv($bits, 4) . '}\z/', $value) !== 1) {
            throw new RuntimeException('Хеш должен возвращать ' . intdiv($bits, 4) . ' hex-цифр нижнего регистра.');
        }
        return $value;
    }
}
