<?php

namespace Security;

use Hash\SimpleHash;
use Tests\DataSets;

class Step2
{
    // Считаем повторы и пары только на контрольных случайных наборах.
    public function run(): bool
    {
        echo "\nШаг 2. Коллизии префиксов на контрольной серии\n";
        $hash = new SimpleHash();
        $count = DataSets::COLLISION_SETS['random']['count'];
        $seeds = range(201, 220);
        $expected = $count * ($count - 1) / (2 * 2 ** 32);
        $pairCounts = [];

        foreach ($seeds as $seed) {
            $results = \Tests\Metrics::collisionWidths($hash->get128bit(...), [32, 128], $seed, [
                'random' => DataSets::COLLISION_SETS['random'],
            ]);
            foreach ($results as $bits => $result) {
                $row = $result['sets']['random'];
                printf("seed=%d, %d бит, входов %d, повторов %d, пар %d.\n",
                    $seed, $bits, $count, $row['collisions'], $row['pairs']);
            }
            $pairCounts[] = $results[32]['sets']['random']['pairs'];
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
