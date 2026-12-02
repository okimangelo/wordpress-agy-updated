FROM php:8.4-apache

# Install required PHP extensions for WordPress 7.1.5 + AGY upgrades
RUN apt-get update && apt-get install -y --no-install-recommends \
        libzip-dev \
        libsqlite3-dev \
        unzip \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql pdo_sqlite zip opcache \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

# Enable .htaccess overrides for WordPress permalinks & REST API (/wp-json/agy/v1/*)
RUN { \
        echo '<Directory /var/www/html>'; \
        echo '    Options Indexes FollowSymLinks'; \
        echo '    AllowOverride All'; \
        echo '    Require all granted'; \
        echo '</Directory>'; \
    } > /etc/apache2/conf-available/wordpress-agy.conf \
    && a2enconf wordpress-agy

# Recommended PHP runtime tuning
RUN { \
        echo 'memory_limit = 256M'; \
        echo 'upload_max_filesize = 64M'; \
        echo 'post_max_size = 64M'; \
        echo 'max_execution_time = 120'; \
    } > /usr/local/etc/php/conf.d/wordpress-agy.ini

WORKDIR /var/www/html
