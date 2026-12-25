<?php

namespace Security;

use GMP;
use RuntimeException;

// Обращение только биективных арифметических операций, не публичного хеша.
final class Inverse
{
    private GMP $modulus;
    private GMP $multiplier;
    private array $finalMultipliers = [];

    public function __construct(private Mirror $mirror)
    {
        $this->modulus = gmp_pow(2, Mirror::WIDTH);
        $this->multiplier = $this->inverseOdd(Mirror::MULTIPLIER);
        foreach (Mirror::FINAL_MULTIPLIERS as $hex) {
            $this->finalMultipliers[] = $this->inverseOdd($hex);
        }
    }

    private function inverseOdd(string $hex): GMP
    {
        $inverse = gmp_invert(gmp_init($hex, 16), $this->modulus);
        if ($inverse === false) {
            throw new RuntimeException('Множитель не обратим.');
        }
        return $inverse;
    }

    private function undoXorShift(GMP $value, int $bits): GMP
    {
        $state = $value;
        for ($shift = $bits; $shift < Mirror::WIDTH; $shift += $bits) {
            $state = gmp_xor($state, $this->mirror->shift($value, $shift));
        }
        return $state;
    }

    public function round(GMP $state, int $byte): GMP
    {
        $state = $this->undoXorShift($state, Mirror::ROUND_SHIFT);
        return gmp_xor(gmp_mod(gmp_mul($state, $this->multiplier), $this->modulus), $byte);
    }

    public function avalanche(GMP $state): GMP
    {
        for ($round = 0; $round < Mirror::ROUNDS; $round++) {
            for ($step = count(Mirror::FINAL_SHIFTS) - 1; $step >= 0; $step--) {
                $state = gmp_mod(gmp_mul($state, $this->finalMultipliers[$step]), $this->modulus);
                $state = $this->undoXorShift($state, Mirror::FINAL_SHIFTS[$step]);
            }
        }
        return $state;
    }
}
