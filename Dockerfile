FROM php:8.6 AS builder
COPY --from=composer /usr/bin/composer /usr/bin/composer

RUN apt-get update && apt-get install -y libcurl4-openssl-dev unzip
RUN docker-php-ext-install curl

WORKDIR /app
COPY composer.json .
COPY composer.lock .
RUN composer install --no-dev

FROM php:8.6
RUN apt-get update && apt-get install -y libcurl4-openssl-dev
RUN docker-php-ext-install curl

COPY --from=builder /app/vendor /app/vendor
COPY . /app
WORKDIR /app
COPY config_env.php config.php

ENV XMLTV_PATH=/xmltv
ENTRYPOINT ["php", "grab.php"]
