#!/bin/sh
# Drupal behind the panel: Drupal's own installer runs once, then Apache serves the site.
set -e

site=/opt/drupal/web/sites/default

if [ ! -f "$site/settings.php" ]; then
    mkdir -p /opt/drupal/config/sync /opt/drupal/private "$site/files"
    cp /drupal-init/settings.php "$site/settings.php"
    chown -R www-data:www-data /opt/drupal/config /opt/drupal/private "$site"
fi

# The image has no php.ini, and PHP's own upload limit is 2 MB.
printf 'memory_limit=256M\nupload_max_filesize=64M\npost_max_size=64M\n' > /usr/local/etc/php/conf.d/site.ini

su -p www-data -s /bin/sh -c 'php /drupal-init/install.php'

exec docker-php-entrypoint apache2-foreground
