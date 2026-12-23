FROM php:8.4-fpm

# Install system dependencies, MySQL extensions, nginx and cron
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    nginx \
    cron \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql mysqli

# Copy nginx configuration
COPY nginx.conf /etc/nginx/sites-available/default
COPY php-fastcgi.conf /etc/nginx/php-fastcgi.conf
COPY error.html /usr/share/nginx/errors/error.html
RUN nginx -t

# Copy cron configuration
COPY crontab /etc/cron.d/php-cron
RUN chmod 0644 /etc/cron.d/php-cron \
    && mkdir -p /var/log/de \
    && crontab /etc/cron.d/php-cron \
    && touch /var/log/cron_login.log

RUN ln -snf /usr/share/zoneinfo/Europe/Berlin /etc/localtime \
    && echo "Europe/Berlin" > /etc/timezone \
    && echo "date.timezone = Europe/Berlin" > /usr/local/etc/php/conf.d/timezone.ini

# Copy and set entrypoint script
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["entrypoint.sh"]