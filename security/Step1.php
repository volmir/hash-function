<?php

namespace Security;

use Hash\SimpleHash;
use Tests\DataSets;

class Step1
{
    // Измеряем публичные методы на одинаковых входах после прогрева.
    public function run(): bool
    {
        echo "\nШаг 1. Производительность (медиана пяти замеров)\n";
        $hash = new SimpleHash();
        mt_srand(4242);

        foreach ([1, 8, 32, 128, 1024, 4096] as $length) {
            $inputs = [];
            for ($i = 0; $i < 128; $i++) {
                $inputs[] = DataSets::randomBytes($length);
            }
            $iterations = max(512, min(50000, intdiv(800000, $length)));
            foreach ([32 => $hash->get32bit(...), 128 => $hash->get128bit(...)] as $bits => $digest) {
                foreach ($inputs as $input) {
                    $digest($input);
                }

                $rates = [];
                for ($repeat = 0; $repeat < 5; $repeat++) {
                    $start = hrtime(true);
                    for ($i = 0; $i < $iterations; $i++) {
                        $digest($inputs[$i & 127]);
                    }
                    $rates[] = $iterations * 1e9 / (hrtime(true) - $start);
                }
                sort($rates, SORT_NUMERIC);
                $median = $rates[2];
                printf("%3d бит, %4d байт: %s хешей/с, %.2f МиБ/с.\n",
                    $bits, $length, number_format($median, 0, ',', ' '), $median * $length / (2 ** 20));
            }
        }
        echo "Замер включает форматирование hex. Скорость зависит от процессора и версии PHP.\n";
        return true;
    }
}
