FROM php:8.4-fpm

# nginx, MySQL-Erweiterung und gd (Statistikgrafiken des Admintools)
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    nginx \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd mysqli \
    && rm -rf /var/lib/apt/lists/*

# nginx-Site als Vorlage: der Entrypoint setzt die Serverschlüssel aus ADMIN_SERVERS ein
COPY nginx.conf /etc/nginx/admin.conf.tpl
COPY admin-php.conf /etc/nginx/admin-php.conf
COPY php-fastcgi.conf /etc/nginx/php-fastcgi.conf
COPY error.html /usr/share/nginx/errors/error.html
RUN ln -sf /dev/stdout /var/log/nginx/access.log \
    && ln -sf /dev/stderr /var/log/nginx/error.log

# php-fpm-Workers müssen die Container-Umgebung (ADMIN_*-Variablen) sehen
RUN printf '[www]\nclear_env = no\ncatch_workers_output = yes\ndecorate_workers_output = no\n' > /usr/local/etc/php-fpm.d/zz-env.conf

RUN ln -snf /usr/share/zoneinfo/Europe/Berlin /etc/localtime \
    && echo "Europe/Berlin" > /etc/timezone \
    && echo "date.timezone = Europe/Berlin" > /usr/local/etc/php/conf.d/timezone.ini

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["entrypoint.sh"]