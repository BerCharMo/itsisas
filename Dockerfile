FROM php:8.2-apache

RUN apt-get update && apt-get install -y \
        libpng-dev libjpeg-dev libfreetype6-dev \
        libzip-dev libicu-dev libxml2-dev zip unzip git curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd intl mysqli pdo pdo_mysql zip \
    && a2enmod rewrite \
    && printf 'upload_max_filesize=500M\npost_max_size=500M\nmemory_limit=512M\nauto_prepend_file=/opt/itflow-i18n/translate.php\n' > /usr/local/etc/php/conf.d/itflow.ini \
    && groupadd -g 1000 hostuser \
    && useradd -u 1000 -g 1000 -M -s /usr/sbin/nologin hostuser \
    && sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:8080>/' /etc/apache2/sites-enabled/000-default.conf \
    && echo 'ServerName localhost' > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername \
    && mkdir -p /tmp/apache-run /tmp/apache-logs \
    && chown -R 1000:1000 /tmp/apache-run /tmp/apache-logs \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

ENV APACHE_RUN_USER=hostuser \
    APACHE_RUN_GROUP=hostuser \
    APACHE_PID_FILE=/tmp/apache-run/apache2.pid \
    APACHE_RUN_DIR=/tmp/apache-run \
    APACHE_LOCK_DIR=/tmp/apache-run \
    APACHE_LOG_DIR=/tmp/apache-logs \
    ITFLOW_I18N=es

COPY i18n/ /opt/itflow-i18n/
COPY i18n/entrypoint.sh /usr/local/bin/itflow-entrypoint
RUN chmod +x /usr/local/bin/itflow-entrypoint

WORKDIR /var/www/html
EXPOSE 8080
ENTRYPOINT ["/usr/local/bin/itflow-entrypoint"]
CMD ["apache2-foreground"]
