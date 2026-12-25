<?php

namespace Hash;

use GMP;
use RuntimeException;

// Учебная функция: одно 192-битное состояние, один 128-битный хеш.
class SimpleHash
{
    public const STATE_BITS = 192;
    public const AVALANCHE_ROUNDS = 2;

    private const INITIAL = 'c22ae652fc34e72cdb3bdf606486a929f5d10f871d50750f';
    private const MULTIPLIER = 'ae4e8234dbb032dd501a347207de3d91469435e2842ac221';
    private const FINAL_MULTIPLIERS = ['3480e6f70000f66adde56f0f8fe14ee000f63d532b72e3bb', '4e4cd245b2f6f30efa709fdcb8c41c423b1383b3f99a4911'];
    private const ROUND_SHIFT = 91;
    private const FINAL_SHIFTS = [95, 77];

    // Параметры GMP неизменяемы при вычислении: функции gmp_* возвращают новые значения.
    private static ?array $parameters = null;

    public function __construct()
    {
        if (!extension_loaded('gmp')) {
            throw new RuntimeException('SimpleHash требует PHP с расширением GMP.');
        }
        if (self::$parameters === null) {
            self::$parameters = [
                'initial' => gmp_init(self::INITIAL, 16),
                'multiplier' => gmp_init(self::MULTIPLIER, 16),
                'mask' => gmp_init(str_repeat('f', 48), 16),
                'outputMask' => gmp_init(str_repeat('f', 32), 16),
                'roundPower' => gmp_pow(2, self::ROUND_SHIFT),
                'finalPowers' => array_map(static fn (int $bits): GMP => gmp_pow(2, $bits), self::FINAL_SHIFTS),
                'finalMultipliers' => array_map(static fn (string $hex): GMP => gmp_init($hex, 16), self::FINAL_MULTIPLIERS),
                'foldPower' => gmp_pow(2, 128),
            ];
        }
    }

    public function get128bit(string $str): string
    {
        $p = self::$parameters;
        $state = $p['initial'];
        $length = strlen($str);

        // Один обратимый при известном байте раунд над целым 192-битным словом.
        for ($i = 0; $i < $length; $i++) {
            $state = gmp_and(gmp_mul(gmp_xor($state, ord($str[$i])), $p['multiplier']), $p['mask']);
            $state = gmp_xor($state, gmp_div_q($state, $p['roundPower']));
        }

        $state = gmp_xor($state, $length);
        for ($round = 0; $round < self::AVALANCHE_ROUNDS; $round++) {
            foreach ($p['finalPowers'] as $step => $power) {
                $state = gmp_xor($state, gmp_div_q($state, $power));
                $state = gmp_and(gmp_mul($state, $p['finalMultipliers'][$step]), $p['mask']);
            }
        }

        // XOR с верхними 64 битами и проекция на младшие 128: ровно 2^64 состояний на выход.
        $state = gmp_and(gmp_xor($state, gmp_div_q($state, $p['foldPower'])), $p['outputMask']);
        return str_pad(gmp_strval($state, 16), 32, '0', STR_PAD_LEFT);
    }
}
