{{-- Uptime Kuma 2 in one container, with its SQLite database in the data volume. --}}
name: {{ project }}

services:
  uptime-kuma:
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
      - 'if [ -f /kuma-init/admin.js ]; then node /kuma-init/admin.js & fi; unset ADMIN_PASSWORD; exec node server/server.js'

    environment:
      UPTIME_KUMA_DB_TYPE: sqlite
      ADMIN_PASSWORD: "{{ secret.ADMIN_PASSWORD }}"

    volumes:
      - {{ volume.data }}:/app/data
      - {{ site_root }}/kuma-init:/kuma-init:ro

volumes:
  {{ volume.data }}:
    external: true
