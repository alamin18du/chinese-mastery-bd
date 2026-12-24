# The API as a container for Vercel. A VPS does not need this file: see docs/DEPLOYMENT.md.
FROM dunglas/frankenphp:1-php8.3-bookworm
RUN install-php-extensions pdo_mysql intl zip bcmath opcache @composer \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'upload_max_filesize=12M\npost_max_size=13M\nmemory_limit=512M\nexpose_php=Off\nopcache.validate_timestamps=0\n' > "$PHP_INI_DIR/conf.d/app.ini" \
 && test -s /etc/ssl/certs/ca-certificates.crt
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist \
 && composer require league/flysystem-aws-s3-v3:^3.0 --update-no-dev --no-scripts --no-interaction \
 && cp composer.json composer.lock /tmp/
COPY . .
# COPY brought back the original composer files, which do not list the S3 package.
RUN mv /tmp/composer.json /tmp/composer.lock . \
 && mkdir -p storage/app/private storage/app/public storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
 && composer dump-autoload --no-dev --optimize --no-interaction \
 && chown -R www-data:www-data storage bootstrap/cache /data /config \
 && chmod +x deploy/start.sh \
 && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp
USER www-data
EXPOSE 80
CMD ["/app/deploy/start.sh"]
