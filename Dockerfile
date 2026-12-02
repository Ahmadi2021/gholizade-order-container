FROM php:8.2-fpm

RUN apt-get update && apt-get install -y \
    nginx  libpng-dev supervisor  libssl-dev zip unzip curl git libzip-dev \
    && docker-php-ext-install ftp gd pdo pdo_mysql zip bcmath sockets

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY . /var/www

COPY default.conf /etc/nginx/sites-enabled/default.conf

COPY supervisord.conf /etc/supervisor/conf.d/supervisord.conf

RUN composer install --no-interaction --optimize-autoloader

EXPOSE 9000

CMD ["/usr/bin/supervisord"]
