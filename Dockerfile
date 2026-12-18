
FROM php:8.3-cli

WORKDIR /var/www/html

COPY public/ /var/www/html/
COPY storage/ /var/www/storage/

RUN mkdir -p /var/www/storage/buckets \
    && chown -R www-data:www-data /var/www/storage \
    && chmod -R 775 /var/www/storage

EXPOSE 8080

CMD ["sh", "-c", "php -S 0.0.0.0:${PORT:-8080} -t /var/www/html"]
