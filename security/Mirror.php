<?php

namespace Security;

use GMP;
use Hash\SimpleHash;
use RuntimeException;

// Независимая запись формулы: модуль вместо битовой маски.
final class Mirror
{
    public const WIDTH = 192;
    public const INITIAL = 'c22ae652fc34e72cdb3bdf606486a929f5d10f871d50750f';
    public const MULTIPLIER = 'ae4e8234dbb032dd501a347207de3d91469435e2842ac221';
    public const ROUND_SHIFT = 91;
    public const FINAL_SHIFTS = [95, 77];
    public const FINAL_MULTIPLIERS = ['3480e6f70000f66adde56f0f8fe14ee000f63d532b72e3bb', '4e4cd245b2f6f30efa709fdcb8c41c423b1383b3f99a4911'];
    public const ROUNDS = 2;

    public function __construct()
    {
        $hash = new SimpleHash();
        $vectors = require __DIR__ . '/../tests/vectors.php';
        $checks = 0;
        foreach ($vectors as $vector) {
            $full = $this->get128bit($vector['input']);
            if ($full !== $vector['hash128'] || $hash->get128bit($vector['input']) !== $full) {
                throw new RuntimeException('Зеркало не совпало: ' . $vector['name']);
            }
            $checks++;
        }
        printf("Зеркало: %d векторов, %d/%d совпадений.\n", count($vectors), $checks, count($vectors));
    }

    public function shift(GMP $state, int $bits): GMP
    {
        return gmp_div_q($state, gmp_pow(2, $bits));
    }

    public function round(GMP $state, int $byte): GMP
    {
        $state = gmp_mod(gmp_mul(gmp_xor($state, $byte), gmp_init(self::MULTIPLIER, 16)), gmp_pow(2, self::WIDTH));
        return gmp_xor($state, $this->shift($state, self::ROUND_SHIFT));
    }

    public function avalanche(GMP $state): GMP
    {
        for ($round = 0; $round < self::ROUNDS; $round++) {
            foreach (self::FINAL_SHIFTS as $i => $shift) {
                $state = gmp_mod(gmp_mul(gmp_xor($state, $this->shift($state, $shift)),
                    gmp_init(self::FINAL_MULTIPLIERS[$i], 16)), gmp_pow(2, self::WIDTH));
            }
        }
        return $state;
    }

    public function compress(GMP $state): GMP
    {
        return gmp_mod(gmp_xor($state, $this->shift($state, 128)), gmp_pow(2, 128));
    }

    public function get128bit(string $str): string
    {
        $state = gmp_init(self::INITIAL, 16);
        foreach (str_split($str) as $byte) {
            $state = $this->round($state, ord($byte));
        }
        $state = $this->compress($this->avalanche(gmp_xor($state, strlen($str))));
        return str_pad(gmp_strval($state, 16), 32, '0', STR_PAD_LEFT);
    }
}
