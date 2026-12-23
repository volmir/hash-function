<?php

namespace Security;

use Hash\SimpleHash;
use Tests\DataSets;

class Step2
{
    // Считаем повторы и пары только на контрольных случайных наборах.
    public function run(): bool
    {
        echo "\nШаг 2. Коллизии get32bit() на контрольной серии\n";
        $hash = new SimpleHash();
        $count = DataSets::COLLISION_SETS['random']['count'];
        $seeds = range(201, 220);
        $expected = $count * ($count - 1) / (2 * 2 ** 32);
        $pairCounts = [];

        foreach ($seeds as $seed) {
            $seen = [];
            $pairs = 0;
            foreach (DataSets::inputs('random', $count, $seed) as $input) {
                $key = (int) hexdec($hash->get32bit($input));
                $previous = $seen[$key] ?? 0;
                $pairs += $previous;
                $seen[$key] = $previous + 1;
            }
            $repeats = $count - count($seen);
            $pairCounts[] = $pairs;
            printf("seed=%d, входов %d, повторов %d, пар %d.\n", $seed, $count, $repeats, $pairs);
        }

        $total = array_sum($pairCounts);
        $p = $this->poissonP($total, count($seeds) * $expected);
        printf("Пар на выборку: среднее %.2f, минимум %d, максимум %d, ожидание %.2f.\n",
            $total / count($seeds), min($pairCounts), max($pairCounts), $expected);
        printf("Двусторонний p для суммы пар в приближении Пуассона: %.3f.\n", $p);

        return true;
    }

    // Находим вероятность наблюдённого счётчика в логарифмах и суммируем меньший хвост.
    private function poissonP(int $observed, float $expected): float
    {
        $logFactorial = 0.0;
        for ($i = 2; $i <= $observed; $i++) {
            $logFactorial += log($i);
        }
        $probability = exp($observed * log($expected) - $expected - $logFactorial);
        $tail = $probability;

        if ($observed <= $expected) {
            for ($i = $observed; $i > 0; $i--) {
                $probability *= $i / $expected;
                $tail += $probability;
            }
        } else {
            for ($i = $observed + 1; $probability > $tail * 1e-15; $i++) {
                $probability *= $expected / $i;
                $tail += $probability;
            }
        }

        return min(1.0, 2 * $tail);
    }
}
