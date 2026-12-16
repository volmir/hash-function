# SimpleHash

[Full documentation in Russian](README.md)

SimpleHash is an educational PHP project for exploring how a hash function
mixes bytes. Its experiments measure determinism, the effect of flipping one
input bit, collisions, and output distribution.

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
# 0152259d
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

Both preserve leading zeros, as in `0152259d` above.

## How it works

Each byte is XORed into a 32-bit state. The algorithm multiplies the result
by an odd constant modulo 2³², rotates it left by 13 bits, then XORs it with
a copy shifted right by 15 bits. The finalizer uses two rounds of XOR shifts
and multiplication. Both variants use the low 32 bits of the byte count.

- **32 bits.** XOR the state with the byte count to get `y`. Return
  `avalanche(y) ^ y` in hexadecimal.
- **128 bits.** Process every byte in four states with different starting
  values. Save the states, then mix them using rotations, modular addition,
  and XOR. Each update uses the latest values of the other states.
  XOR each mixed state with the byte count, apply
  `avalanche`, and XOR the result with the corresponding saved state.
  Concatenate the four hexadecimal results in order.

## Known limitations

The [documented run](README.md#результаты-измерений) with `seed=1` recorded
238 collisions for the 32-bit variant on one million distinct random inputs.
This exceeds the project's limit of 237.83. In a full run, level 6 reuses
the 32-bit collision count from level 4, so the same result caused both
levels to fail.

The [security review](docs/security-review.md) demonstrates a 32-bit collision.
It did not search for collisions in the full 128-bit output. Neither output
length nor statistical tests establish cryptographic strength.

## License

[MIT License](LICENSE)
