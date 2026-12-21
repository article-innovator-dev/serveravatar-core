{{-- Vikunja in one container, with SQLite. --}}
name: {{ project }}

services:
  vikunja:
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

    user: "0:0"

    environment:
      VIKUNJA_SERVICE_PUBLICURL: "{{ url }}"
      VIKUNJA_SERVICE_SECRET: "{{ secret.SERVICE_SECRET }}"
      VIKUNJA_SERVICE_ENABLEREGISTRATION: "true"
      VIKUNJA_FILES_BASEPATH: /app/vikunja/files

    volumes:
      - {{ volume.db }}:/db
      - {{ volume.files }}:/app/vikunja/files

volumes:
  {{ volume.db }}:
    external: true
  {{ volume.files }}:
    external: true
