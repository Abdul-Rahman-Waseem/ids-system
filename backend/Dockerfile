# ---- stage 1: composer dependencies ----
FROM composer:2 AS deps
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress
COPY . .
RUN composer dump-autoload --no-dev --optimize

# ---- stage 2: runtime (Apache + PHP) ----
FROM php:8.3-apache
RUN a2enmod rewrite \
 && sed -ri 's#/var/www/html#/var/www/html/public#g' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's#<Directory /var/www/>#<Directory /var/www/html/public/>#' /etc/apache2/apache2.conf \
 && sed -ri 's#AllowOverride None#AllowOverride All#' /etc/apache2/apache2.conf \
 && mkdir /data && chown www-data:www-data /data
COPY --from=deps /app /var/www/html
ENV DB_PATH=/data/app.sqlite
EXPOSE 80
