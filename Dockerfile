FROM php:8.2-apache
RUN docker-php-ext-install pdo_mysql && a2enmod rewrite \
 && sed -i 's#AllowOverride None#AllowOverride All#' /etc/apache2/apache2.conf
COPY . /var/www/html/
RUN mkdir -p /var/www/html/logs && chown -R www-data:www-data /var/www/html/logs
ENV BASE_URL=""
HEALTHCHECK --interval=30s --timeout=5s CMD curl -fsS http://localhost/health.php || exit 1
