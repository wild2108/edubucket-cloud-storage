
FROM php:8.3-apache

# Pastikan hanya satu MPM Apache yang aktif
RUN rm -f /etc/apache2/mods-enabled/mpm_*.load \
          /etc/apache2/mods-enabled/mpm_*.conf \
    && a2enmod mpm_prefork rewrite \
    && docker-php-ext-install opcache

WORKDIR /var/www/html

COPY public/ /var/www/html/
COPY storage/ /var/www/storage/

RUN chown -R www-data:www-data /var/www/storage /var/www/html \
    && chmod -R 775 /var/www/storage

ENV APACHE_DOCUMENT_ROOT=/var/www/html

EXPOSE 80

COPY start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh

CMD ["/usr/local/bin/start.sh"]
