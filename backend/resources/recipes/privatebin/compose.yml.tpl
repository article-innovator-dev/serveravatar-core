{{-- PrivateBin (official nginx + PHP-FPM image) with its settings file in the site folder. --}}
name: {{ project }}

services:
  privatebin:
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

    read_only: true

    tmpfs:
      - /run:mode=1777,exec
      - /tmp:mode=1777
      - /var/lib/nginx/tmp:mode=1777

    volumes:
      - {{ volume.data }}:/srv/data
      - {{ site_root }}/privatebin/conf.php:/srv/cfg/conf.php:ro

volumes:
  {{ volume.data }}:
    external: true
