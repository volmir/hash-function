# SimpleHash

An educational PHP hash function with a single 192-bit internal state and a single 128-bit output.

SimpleHash's cryptographic security has not been established. Password storage, digital signatures, and other security-sensitive applications require dedicated cryptographic algorithms.

[Русский](README.md) · [Mathematics and limitations](docs/security-review.md)

## Run

Docker and Docker Compose are required. The image includes 64-bit PHP 8.5 CLI and the GMP extension for exact integer arithmetic. PHP has a 512 MiB memory limit in the image.

```bash
docker compose build app
docker compose run --rm app php hash.php "Example text"
```

```text
fd194db4c6accdb44671c5ac3b61476a
```

PHP callers can load the class through `autoload.php`.

```php
require 'autoload.php';
$hash = new Hash\SimpleHash();
echo $hash->get128bit('Example text');
```

Inputs are byte strings, including binary data and UTF-8. Outputs are lowercase hexadecimal strings of exactly 32 digits, including leading zeroes.

## Algorithm

The state is a single non-negative GMP integer limited to 192 bits. Each input byte `b` is processed in two operations.

1. `S = ((S XOR b) × P) mod 2^192`.
2. `S = S XOR (S >> 91)`.

Next, XOR the byte length into the state. Each of the two final mixing passes applies a 95-bit right XOR-shift and an odd multiplication modulo `2^192`, followed by the same operations with a 77-bit shift and a second multiplier. The final compression is

```text
H128 = (S XOR (S >> 128)) mod 2^128
```

Write `S = U × 2^128 + L`, where `U` contains the upper 64 bits and `L` the lower 128 bits. The output is `H128 = L XOR U`. For a given output and each of the `2^64` values of `U`, exactly one `L = H128 XOR U` works. Each output therefore corresponds to exactly `2^64` states at the input to compression. This establishes loss of state information. Reachability from messages and the computational one-wayness of the full function are separate questions. [Algorithm constants](src/SimpleHash.php) · [Mathematical details](docs/security-review.md#сбалансированное-сжатие)

## Tests

```bash
docker compose run --rm app php tests/check-cli.php
docker compose run --rm app php tests/check-metrics.php
docker compose run --rm app php run.php --seed=1
docker compose run --rm app php security.php --step=3
```

Six levels cover format and vectors, determinism, avalanche, collisions, distribution, and comparison with library hashes. At levels 3–5, each measurement computes one full hash per input. The first 32 bits serve as a diagnostic projection, which level 6 uses for baseline comparisons.

Run the quick smoke test for the supplemental frequency tool separately.

```bash
docker compose run --rm app php tests/measure-outputs.php counts 128 --quick
```

## Results

The reference run in Docker with PHP 8.5.13 and GMP 6.3.0 passed all six levels. No full 128-bit collisions were observed within any of the five test sets, which contained 4,002,049 inputs in total. The library implementations of xxHash128, MD5, and SHA-256 were substantially faster in benchmarks on one machine. The comparison reflects implementation differences between PHP with GMP and C. SimpleHash is intended for education. [Detailed measurements and methodology](docs/security-review.md#результаты-проверок)

## Compatibility

Previously computed 32- and 128-bit hashes are incompatible with the current algorithm. Recompute them from the original inputs. The `get32bit()` method was removed. The sole public hashing method is `get128bit(string): string`. The CLI accepts only the input string.
