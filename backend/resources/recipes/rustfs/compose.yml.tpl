{{-- RustFS in one container. Port 9001 serves both the web console and the S3 API. --}}
name: {{ project }}

services:
  rustfs:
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
      RUSTFS_VOLUMES: /data
      RUSTFS_ADDRESS: "0.0.0.0:9000"
      RUSTFS_CONSOLE_ENABLE: "true"
      RUSTFS_CONSOLE_ADDRESS: "0.0.0.0:9001"
      RUSTFS_CONSOLE_CORS_ALLOWED_ORIGINS: "https://{{ domain }}"
      RUSTFS_ACCESS_KEY: admin
      RUSTFS_SECRET_KEY: "{{ secret.SECRET_KEY }}"
      RUSTFS_OBS_LOG_DIRECTORY: ""

    volumes:
      - {{ volume.data }}:/data

volumes:
  {{ volume.data }}:
    external: true
