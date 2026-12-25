FROM php:8.5-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libgmp-dev \
    && docker-php-ext-install gmp \
    && echo 'memory_limit = 512M' > "$PHP_INI_DIR/conf.d/memory-limit.ini" \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY . .

CMD ["php", "run.php"]
