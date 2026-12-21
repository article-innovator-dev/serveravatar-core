{{-- Drupal 11 (official Apache image) with a private MariaDB, installed on the first start. --}}
name: {{ project }}

services:
  drupal:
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

    command:
      - sh
      - -c
      - 'if [ -f /drupal-init/start.sh ]; then exec sh /drupal-init/start.sh; fi; exec docker-php-entrypoint apache2-foreground'

    environment:
      DRUPAL_URL: "{{ url }}"
      DRUPAL_ADMIN_EMAIL: "{{ input.admin_email }}"
      DRUPAL_ADMIN_PASSWORD: "{{ secret.ADMIN_PASSWORD }}"
      DRUPAL_DB_PASSWORD: "{{ secret.DB_PASSWORD }}"
      DRUPAL_HASH_SALT: "{{ secret.HASH_SALT }}"

    volumes:
      - {{ volume.code }}:/opt/drupal
      - {{ site_root }}/drupal-init:/drupal-init:ro

    depends_on:
      db:
        condition: service_healthy

  db:
    image: {{ image.db }}
    restart: unless-stopped
    mem_limit: {{ db_memory_limit }}
    logging:
      driver: json-file
      options:
        max-size: "10m"
        max-file: "3"

    environment:
      MYSQL_DATABASE: drupal
      MYSQL_USER: drupal
      MYSQL_PASSWORD: "{{ secret.DB_PASSWORD }}"
      MYSQL_ROOT_PASSWORD: "{{ secret.DB_ROOT_PASSWORD }}"

    volumes:
      - {{ volume.db }}:/var/lib/mysql

    healthcheck:
      test: ["CMD", "healthcheck.sh", "--connect", "--innodb_initialized"]
      interval: 5s
      timeout: 5s
      retries: 24

volumes:
  {{ volume.code }}:
    external: true
  {{ volume.db }}:
    external: true
