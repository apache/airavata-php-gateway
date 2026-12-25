# Fake Airavata (Thrift over TLS), Keycloak (HTTP) and the test runner.
FROM php:8.3-cli
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install sockets \
 && COMPOSER_ALLOW_SUPERUSER=1 composer require --working-dir=/opt --no-interaction apache/thrift:0.25.0
WORKDIR /var/www/portal
COPY app/libraries/Airavata app/libraries/Airavata
COPY app/tests app/tests
CMD ["app/tests/fakes/start.sh"]
