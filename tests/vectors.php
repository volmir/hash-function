<?php

// При любом изменении алгоритма векторы обновляются осознанно,
// а не «чтобы тест позеленел». Ожидаемые значения хранятся буквально.
// Единственный эталон — 128-битный выход.
return [
    [
        'name' => 'Пустая строка',
        'input' => '',
        'hash128' => '87ecc41c057119ca64b3b0781046de84',
    ],
    [
        'name' => 'Один байт',
        'input' => 'a',
        'hash128' => '1d2c4c37b2655c3791135a68ec59a31a',
    ],
    [
        'name' => 'Пример из README',
        'input' => 'Example text',
        'hash128' => 'fd194db4c6accdb44671c5ac3b61476a',
    ],
    [
        'name' => 'Короткая ASCII-строка',
        'input' => 'abc',
        'hash128' => 'a1db47810e931d96552e6a93fff59ed7',
    ],
    [
        'name' => 'Кириллица UTF-8',
        'input' => 'Привет',
        'hash128' => '9973b0419dce4994e225bec5e7e2f651',
    ],
    [
        'name' => 'Иероглифы и эмодзи UTF-8',
        'input' => '讲讲😁',
        'hash128' => '14aa6c3faff019875d43533ce1459188',
    ],
    [
        'name' => 'Нулевой байт',
        'input' => "\0",
        'hash128' => 'de05dd157345db52bee3d97ea276ef18',
    ],
    [
        'name' => 'Нулевой байт внутри строки',
        'input' => "a\0b",
        'hash128' => '8d19d651a8a42845ae77ca557db76ca9',
    ],
    [
        'name' => 'Нулевой байт в начале',
        'input' => "\0a",
        'hash128' => 'beaa95f8e3e9e8a1c7a2bb344d8e61f0',
    ],
    [
        'name' => 'Нулевой байт в конце',
        'input' => "a\0",
        'hash128' => 'eee821fa32b58db0ca93a85150bb3114',
    ],
    [
        'name' => '64 нулевых байта',
        'input' => str_repeat("\0", 64),
        'hash128' => '84913ebc072aba71076d19429edacafb',
    ],
    [
        'name' => 'Длинная строка, 4096 байт',
        'input' => str_repeat('a', 4096),
        'hash128' => '6dfca719224be44f9d2f62ec6c5a78cc',
    ],
    [
        'name' => 'Байты за пределами ASCII',
        'input' => "\x00\x7f\x80\xff",
        'hash128' => 'fd1ca8295448de38801e3efe367fb3fe',
    ],
    [
        'name' => 'Строка zero-115',
        'input' => 'zero-115',
        'hash128' => 'f1cfd0b75f35ddbc5c31c75ff8f783f7',
    ],
    [
        'name' => 'Строка zero-146',
        'input' => 'zero-146',
        'hash128' => '1584d0a4ff7a3b8aea7f2adec29be746',
    ],
    [
        'name' => 'Ведущие нули',
        'input' => 'zero-v2-34',
        'hash128' => '0092588535489a3201ec85c9087770f9',
    ],
];
