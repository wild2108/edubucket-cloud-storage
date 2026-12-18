#!/bin/bash
set -e
# Ensure exactly one MPM (prefork) at runtime, regardless of image layers
rm -f /etc/apache2/mods-enabled/mpm_*.load /etc/apache2/mods-enabled/mpm_*.conf
ln -s /etc/apache2/mods-available/mpm_prefork.load /etc/apache2/mods-enabled/mpm_prefork.load
ln -s /etc/apache2/mods-available/mpm_prefork.conf /etc/apache2/mods-enabled/mpm_prefork.conf
echo "ServerName localhost" > /etc/apache2/conf-enabled/servername.conf
echo "Enabled MPMs:"; ls /etc/apache2/mods-enabled | grep -i mpm
mkdir -p /var/www/storage/buckets
chown -R www-data:www-data /var/www/storage || true
exec apache2-foreground
