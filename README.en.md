# SimpleHash

[Full documentation in Russian](README.md)

SimpleHash is an educational and research project in PHP. It explores how a
hash function mixes bytes and how to measure determinism, avalanche, collisions,
and output distribution.

**Use it for experiments only.** Neither variant is suitable for production
security tasks such as password storage, digital signatures, or authentication.

## Hash a string

The implementation requires 64-bit PHP. The project provides PHP 8.3 CLI
through Docker Compose. From the repository root, try the same input with
both output sizes. The comments show the [expected values](tests/vectors.php).

```sh
docker compose run --rm app php hash.php "Example text"
# 6681c9e050e6fec0a47743dda44aba10

docker compose run --rm app php hash.php "Example text" 32
# 82d8d2aa
```

The CLI defaults to 128 bits. The optional second argument accepts `32` or
`128`. For inputs containing a zero byte, use the PHP API directly because
command-line arguments cannot contain that byte.

Both methods of [`Hash\SimpleHash`](src/SimpleHash.php) read strings as raw
bytes and accept empty strings. For text, the encoding determines which
bytes are hashed.

| Method | Return value |
| --- | --- |
| `get32bit(string): string` | 8 lowercase hex digits |
| `get128bit(string): string` | 32 lowercase hex digits |

Both preserve leading zeros. For example, the 32-bit hash of `zero-6` is `0b4fa7ae`.
32-bit hash values are incompatible with previous versions. Recompute them
from the original data. The 128-bit algorithm is unchanged.

## How it works

Each byte is XORed into a 32-bit state. The algorithm multiplies the result
by an odd constant modulo 2³², rotates it left by 13 bits, then XORs it with
a copy shifted right by 15 bits. The finalizer uses two rounds of XOR shifts
and multiplication. Both variants use the low 32 bits of the byte count.

- **32 bits.** Process each byte in two states with different starting values.
  Add the second state rotated left by 7 to the first modulo 2³². XOR the
  sum with the byte count, apply `avalanche`, and return it in hexadecimal.
- **128 bits.** Process every byte in four states with different starting
  values. Save the states, then mix them using rotations, modular addition,
  and XOR. Each update uses the latest values of the other states.
  XOR each mixed state with the byte count, apply
  `avalanche`, and XOR the result with the corresponding saved state.
  Concatenate the four hexadecimal results in order.

The byte round and `avalanche` are bijective on a 32-bit word. An odd
multiplier has an inverse modulo 2³², a rotation can be undone by rotating
in the opposite direction, and a right-shift XOR determines bits from high
to low.

For a fixed length and second state, the 32-bit compression adds a fixed
value modulo 2³². Adding that value, XORing the length and applying
`avalanche` are permutations of the first word. Each output therefore
corresponds to one first state for each of the 2³² second states. This
proves that the compression is balanced on the full state space and that
the output cannot identify the original pair uniquely. The states
reachable from actual inputs need not be uniformly distributed.

## Measured results

The study used 60 seeds and nine input types, with one million distinct inputs
per dataset and seed. Over 20 held-out random datasets the 32-bit method
produced a mean of **114.10 colliding pairs** and a maximum of **130**.
The uniform model gives `E(C) = n × (n − 1) / (2 × 2^32)`, about **116.42**
for one million inputs. The two-sided Poisson approximation gives `p ≈ 0.343`
for the sum of pairs.

Three further samples of 500,000 unique inputs produced **28, 29 and 39**
colliding pairs for the 32-bit method, with **29.10** expected per sample
(`p ≈ 0.378` for the sum). The 128-bit method produced zero pairs, as
expected at that sample size.

At seed 1, all six test levels passed. The 32-bit output changed an average
of **50.05%** of its bits in both standard avalanche scenarios. In the
additional checks on 2-, 8-, 32- and 64-byte inputs, per-bit flip
probabilities ranged from **0.4786 to 0.5262** for 32 bits and from
**0.4738 to 0.5254** for 128 bits. The maximum absolute pairwise output-bit
correlations on 100,000 inputs were **0.0092** and **0.0129**, respectively.

On 32-byte inputs, the median public API rates were **79,143 hashes/s** for
32 bits and **38,931 hashes/s** for 128 bits. These are medians of five runs
in Docker with PHP 8.3.38 CLI on an Intel Core i5-8350U. Results depend on
the machine, input length and PHP version.

## Run the checks

```sh
docker compose run --rm app php run.php --seed=1
docker compose run --rm app php tests/check-cli.php
docker compose run --rm app php tests/check-metrics.php
docker compose run --rm app php security.php --step=1
docker compose run --rm app php security.php --step=2
docker compose run --rm app php security.php --step=3
docker compose run --rm app php tests/measure-outputs.php counts 32 --quick
```

The three `security.php` steps measure performance, reproduce the held-out
collision counts and verify arithmetic and compression, respectively.
The optional output study also supports `sac` and `bench`, and accepts
either `32` or `128`. Omit `--quick` to reproduce the full measurements.

## Limits

Cryptographic strength and computational one-wayness have not been
established. The balance proof covers the full input space of the 32-bit
finalizer. The measured correlations describe output bits on a particular
sample. The independence of the internal states, effective state width,
and resistance to preimages, second preimages, structural collisions and
length extension remain unestablished. [Scope of the checks](docs/security-review.md)

## License

[MIT License](LICENSE)
