{{-- changedetection.io in one container, with a password from the start. --}}
name: {{ project }}

services:
  changedetection:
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
      - bash
      - -c
      - 'export SALTED_PASS="$$(python3 -c "import base64,hashlib,os; p=os.environ[\"SITE_PASSWORD\"].encode(); s=hashlib.sha256(b\"changedetection:\"+p).digest(); print(base64.b64encode(s+hashlib.pbkdf2_hmac(\"sha256\",p,s,100000)).decode())")" && unset SITE_PASSWORD && exec python ./changedetection.py -d /datastore'

    environment:
      SITE_PASSWORD: "{{ secret.SITE_PASSWORD }}"
      BASE_URL: "{{ url }}"
      USE_X_SETTINGS: "1"
      USE_X_SETTINGS_TRUSTED_PROXIES: "172.16.0.0/12,192.168.0.0/16"
      HIDE_REFERER: "true"

    volumes:
      - {{ volume.data }}:/datastore

volumes:
  {{ volume.data }}:
    external: true
