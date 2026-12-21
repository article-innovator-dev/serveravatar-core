{{-- GlitchTip 7: one process for the web, the tasks and the scheduler, with a private PostgreSQL. --}}
name: {{ project }}

services:
  glitchtip:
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
      - './manage.py init_database && ./manage.py shell --verbosity 0 -c "import os; from django.contrib.auth import get_user_model; u = get_user_model().objects; u.exists() or u.create_superuser(os.environ[\"ADMIN_EMAIL\"], os.environ[\"ADMIN_PASSWORD\"])" && export SKIP_INIT=true && unset ADMIN_PASSWORD && exec ./bin/start.sh'

    environment:
      DATABASE_URL: "postgres://glitchtip:{{ secret.DB_PASSWORD }}@db:5432/glitchtip"
      VALKEY_URL: ""
      SECRET_KEY: "{{ secret.SECRET_KEY }}"
      GLITCHTIP_DOMAIN: "{{ url }}"
      ENABLE_USER_REGISTRATION: "False"
      ADMIN_EMAIL: "{{ input.admin_email }}"
      ADMIN_PASSWORD: "{{ secret.ADMIN_PASSWORD }}"
      DEFAULT_FROM_EMAIL: "{{ input.admin_email }}"
      EMAIL_URL: "consolemail://"

    volumes:
      - {{ volume.uploads }}:/code/uploads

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

    command: ["postgres", "-c", "max_locks_per_transaction=512"]

    environment:
      POSTGRES_DB: glitchtip
      POSTGRES_USER: glitchtip
      POSTGRES_PASSWORD: "{{ secret.DB_PASSWORD }}"

    volumes:
      - {{ volume.db }}:/var/lib/postgresql/data

    healthcheck:
      test: ["CMD", "pg_isready", "-U", "glitchtip", "-d", "glitchtip"]
      interval: 5s
      timeout: 5s
      retries: 24

volumes:
  {{ volume.uploads }}:
    external: true
  {{ volume.db }}:
    external: true
