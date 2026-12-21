{{-- Nextcloud (Apache image) with its background jobs, a private MariaDB and Redis, from the official docker example. --}}
name: {{ project }}

services:
  nextcloud:
    image: {{ image.app }}
    restart: unless-stopped
    mem_limit: {{ memory_limit }}
{{#if cpu_limit}}
    cpus: {{ cpu_limit }}
{{/if}}
    logging:
      driver: json-file
      options:
        max-size: "10m"
        max-file: "3"

    ports:
      - "127.0.0.1:{{ app_port }}:{{ container_port }}"

    entrypoint:
      - /bin/sh
      - -c
      - |
        # After a reboot of the server this container is up a few seconds before the database is.
        php -r 'for ($$i = 0; $$i < 60 && ! @fsockopen("db", 3306); $$i++) sleep(1);'
        hook=/docker-entrypoint-hooks.d/before-starting/site-domain.sh
        printf '%s\n' '#!/bin/sh' 'exec php /var/www/html/occ config:system:set trusted_domains 1 --value="$$SITE_DOMAIN"' > "$$hook"
        chmod 0755 "$$hook"
        exec /entrypoint.sh apache2-foreground

    environment:
      MYSQL_HOST: db
      MYSQL_DATABASE: nextcloud
      MYSQL_USER: nextcloud
      MYSQL_PASSWORD: "{{ secret.DB_PASSWORD }}"
      REDIS_HOST: redis
      OVERWRITEPROTOCOL: https
      TRUSTED_PROXIES: "172.16.0.0/12 192.168.0.0/16"
      OVERWRITECLIURL: "{{ url }}"
      APACHE_DISABLE_REWRITE_IP: "1"
      SITE_DOMAIN: "{{ domain }}"
      NEXTCLOUD_TRUSTED_DOMAINS: "{{ domain }}"
      NEXTCLOUD_ADMIN_USER: admin
      NEXTCLOUD_ADMIN_PASSWORD: "{{ secret.ADMIN_PASSWORD }}"

    volumes:
      - {{ volume.html }}:/var/www/html

    depends_on:
      db:
        condition: service_healthy
      redis:
        condition: service_healthy

  cron:
    image: {{ image.app }}
    restart: unless-stopped
    mem_limit: 512m
    logging:
      driver: json-file
      options:
        max-size: "10m"
        max-file: "3"

    entrypoint: ["/cron.sh"]

    environment:
      MYSQL_HOST: db
      MYSQL_DATABASE: nextcloud
      MYSQL_USER: nextcloud
      MYSQL_PASSWORD: "{{ secret.DB_PASSWORD }}"
      REDIS_HOST: redis
      OVERWRITEPROTOCOL: https
      TRUSTED_PROXIES: "172.16.0.0/12 192.168.0.0/16"

    volumes:
      - {{ volume.html }}:/var/www/html

    depends_on:
      nextcloud:
        condition: service_started

  db:
    image: {{ image.db }}
    restart: unless-stopped
    mem_limit: {{ db_memory_limit }}
    logging:
      driver: json-file
      options:
        max-size: "10m"
        max-file: "3"

    command: ["--transaction-isolation=READ-COMMITTED"]

    environment:
      MYSQL_DATABASE: nextcloud
      MYSQL_USER: nextcloud
      MYSQL_PASSWORD: "{{ secret.DB_PASSWORD }}"
      MYSQL_ROOT_PASSWORD: "{{ secret.DB_ROOT_PASSWORD }}"

    volumes:
      - {{ volume.db }}:/var/lib/mysql

    healthcheck:
      test: ["CMD", "healthcheck.sh", "--connect", "--innodb_initialized"]
      interval: 5s
      timeout: 5s
      retries: 24

  redis:
    image: {{ image.cache }}
    restart: unless-stopped
    mem_limit: {{ db_memory_limit }}
    logging:
      driver: json-file
      options:
        max-size: "10m"
        max-file: "3"

    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 5s
      timeout: 5s
      retries: 12

volumes:
  {{ volume.html }}:
    external: true
  {{ volume.db }}:
    external: true
