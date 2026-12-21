{{-- Kimai (Apache image) with a private MariaDB, from the official Docker documentation. --}}
name: {{ project }}

services:
  kimai:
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

    environment:
      APP_SECRET: "{{ secret.APP_SECRET }}"
      ADMINMAIL: "{{ input.admin_email }}"
      ADMINPASS: "{{ secret.ADMIN_PASSWORD }}"
      DATABASE_URL: "mysql://kimai:{{ secret.DB_PASSWORD }}@db:3306/kimai?charset=utf8mb4&serverVersion=11.8.9-MariaDB"
      TRUSTED_PROXIES: "172.16.0.0/12,192.168.0.0/16"
      MAILER_FROM: "{{ input.admin_email }}"
      MAILER_URL: "null://null"

    volumes:
      - {{ volume.data }}:/opt/kimai/var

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
      MYSQL_DATABASE: kimai
      MYSQL_USER: kimai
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
  {{ volume.data }}:
    external: true
  {{ volume.db }}:
    external: true
