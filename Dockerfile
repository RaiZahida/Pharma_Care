FROM php:8.5-apache

# Security updates for the base image, then the MySQL driver.
RUN apt-get update \
    && apt-get upgrade -y \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql \
    && a2enmod headers \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini "$PHP_INI_DIR/conf.d/pharmacy.ini"
COPY docker/ports.conf /etc/apache2/ports.conf
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

# Only the app itself. The database folder, tests and private settings stay out.
COPY index.php config.php notification_seen.php /var/www/html/
COPY assets/ /var/www/html/assets/
COPY auth/ /var/www/html/auth/
COPY sales/ /var/www/html/sales/
COPY stock/ /var/www/html/stock/
COPY reports/ /var/www/html/reports/
COPY includes/ /var/www/html/includes/
COPY lib/ /var/www/html/lib/
COPY scripts/ /var/www/html/scripts/

# Make our files readable by www-data, whatever their permissions were on the computer that built this.
RUN chmod -R a+rX /var/www/html /etc/apache2/ports.conf /etc/apache2/sites-available "$PHP_INI_DIR/conf.d"

# Run without root, so the app listens on 8080 instead of 80.
USER www-data
EXPOSE 8080

HEALTHCHECK --interval=15s --timeout=5s --start-period=10s --retries=5 \
    CMD curl -fsS -o /dev/null http://127.0.0.1:8080/auth/login.php || exit 1
