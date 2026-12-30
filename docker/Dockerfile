# Ubuntu 24.04 and its PHP packages, as on the production host.
FROM ubuntu:24.04
RUN apt-get update \
 && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
      ca-certificates unzip apache2 libapache2-mod-php8.3 php8.3-cli php8.3-curl php8.3-mbstring php8.3-xml \
 && a2enmod rewrite \
 && sed -i 's#/var/www/html#/var/www/portal/public#' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /var/www/portal/public>\n    AllowOverride All\n</Directory>\n' > /etc/apache2/conf-enabled/portal.conf \
 && echo 'openssl.cafile=/shared/ca.pem' > /etc/php/8.3/apache2/conf.d/99-portal.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/portal
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader
COPY . .
RUN cp .env.example .env \
 && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev \
 && php artisan key:generate \
 && mkdir -p /var/www/experimentData && chown -R www-data app/storage bootstrap/cache /var/www/experimentData
CMD ["apachectl", "-D", "FOREGROUND"]
