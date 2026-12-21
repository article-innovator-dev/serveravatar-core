{{-- n8n in one container, with its SQLite database in the data volume. --}}
name: {{ project }}

services:
  n8n:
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

    entrypoint: ["tini", "--", "/bin/sh", "-c"]

    command:
      - 'if [ -f /n8n-init/owner.js ]; then node /n8n-init/owner.js & fi; unset OWNER_EMAIL OWNER_PASSWORD; exec /docker-entrypoint.sh'

    environment:
      OWNER_EMAIL: "{{ input.admin_email }}"
      OWNER_PASSWORD: "{{ secret.OWNER_PASSWORD }}"
      N8N_HOST: "{{ domain }}"
      N8N_PORT: "5678"
      N8N_PROTOCOL: https
      N8N_EDITOR_BASE_URL: "{{ url }}"
      N8N_WEBHOOK_URL: "https://{{ domain }}/"
      N8N_PROXY_HOPS: "1"
      N8N_ENCRYPTION_KEY: "{{ secret.ENCRYPTION_KEY }}"
      N8N_ENFORCE_SETTINGS_FILE_PERMISSIONS: "true"
      N8N_DIAGNOSTICS_ENABLED: "false"

    volumes:
      - {{ volume.data }}:/home/node/.n8n
      - {{ site_root }}/n8n-init:/n8n-init:ro

volumes:
  {{ volume.data }}:
    external: true
