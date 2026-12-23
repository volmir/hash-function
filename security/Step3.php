<?php

namespace Security;

use RuntimeException;

class Step3
{
    // Проверяем обратимые операции и фиксированный пример сжатия текущей формулы.
    public function run(): bool
    {
        echo "\nШаг 3. Обратимые операции и сжатие состояний\n";
        $mirror = new Mirror();
        $inverse = new Inverse($mirror);
        $products = [
            [0xFFFFFFFF, 0xFFFFFFFF, 1],
            [0xFFFFFFFF, 0x80000000, 0x80000000],
            [0x10000, 0x10000, 0],
            [0x80000000, 2, 0],
        ];
        foreach ($products as [$a, $b, $expected]) {
            if ($mirror->mul32($a, $b) !== $expected) {
                throw new RuntimeException(sprintf('Неверное произведение mod 2³² для %08x и %08x.', $a, $b));
            }
        }

        mt_srand(1);
        $count = 10000;
        for ($i = 0; $i < $count; $i++) {
            $state = mt_rand(0, Mirror::MASK32);
            $byte = mt_rand(0, 255);
            if ($inverse->round($mirror->round($state)) !== $state) {
                throw new RuntimeException(sprintf('Обратный раунд не восстановил %08x.', $state));
            }
            if ($inverse->absorbByte($mirror->absorbByte($state, $byte), $byte) !== $state) {
                throw new RuntimeException(sprintf('Обратное поглощение не восстановило %08x.', $state));
            }
            if ($inverse->avalanche($mirror->avalanche($state)) !== $state) {
                throw new RuntimeException(sprintf('Обратный avalanche не восстановил %08x.', $state));
            }
        }
        printf("Границы mul32: %d/%d. Раунд, поглощение и avalanche: по %d/%d (seed=1).\n",
            count($products), count($products), $count, $count);

        // rotl32(1, 7) = 128. Обе пары дают смешанное слово 128.
        $length = 12;
        $first = $mirror->final32(128, 0, $length);
        $second = $mirror->final32(0, 1, $length);
        if ($first !== $second || $first === $mirror->final32(0, 0, $length)) {
            throw new RuntimeException('Пример сжатия двух состояний дал неожиданный результат.');
        }
        printf("При длине %d пары (128, 0) и (0, 1) дают один результат %08x.\n", $length, $first);
        echo "Пример проверяет полное пространство финализатора. Достижимость этих пар из сообщений не требуется.\n";
        return true;
    }
}
