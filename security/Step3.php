<?php

namespace Security;

use RuntimeException;
use Tests\DataSets;

class Step3
{
    public function run(): bool
    {
        echo "\nШаг 3. Обратимые операции и необратимое сжатие\n";
        $mirror = new Mirror();
        $inverse = new Inverse($mirror);
        $modulus = gmp_pow(2, Mirror::WIDTH);
        $max = gmp_sub($modulus, 1);
        if (gmp_cmp(gmp_mod(gmp_mul($max, $max), $modulus), 1) !== 0) {
            throw new RuntimeException('Ошибка арифметики mod 2^192.');
        }
        mt_srand(1);
        $count = 10000;
        for ($i = 0; $i < $count; $i++) {
            $state = gmp_init(bin2hex(DataSets::randomBytes(24)), 16);
            $byte = mt_rand(0, 255);
            if (gmp_cmp($inverse->round($mirror->round($state, $byte), $byte), $state) !== 0
                || gmp_cmp($inverse->avalanche($mirror->avalanche($state)), $state) !== 0) {
                throw new RuntimeException('Не восстановлено состояние обратимой операции.');
            }
        }
        printf("Раунд и avalanche: по %d/%d (seed=1).\n", $count, $count);
        if (gmp_cmp($mirror->compress(gmp_init(1)), 1) !== 0
            || gmp_cmp($mirror->compress(gmp_pow(2, 128)), 1) !== 0
            || gmp_cmp($mirror->compress(gmp_init(0)), 0) !== 0) {
            throw new RuntimeException('Ошибка примера сжатия.');
        }
        echo "Сжатие: C(1) = C(2^128) = 1. Два разных состояния, один выход.\n";
        echo "Это свойство полного пространства финализатора, а не утверждение о достижимости из сообщений.\n";
        return true;
    }
}
