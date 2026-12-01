# Docker

`Dockerfile` (app root) and this folder come from `vendor/seba1rx/exhaust/stubs/docker/`:
Apache + PHP 8.4 with `public/` as document root, plus supervisord for the optional queue
worker and scheduler. `storage/` is handed to `www-data` with `chown`, never `chmod 777`.

- Secrets come from the container environment (`DB_*`, `APP_ENV=production`), never from an image layer: `.env` is in `.dockerignore`.
- TLS usually ends in a proxy: make Apache see `HTTPS=on` (`SetEnvIf X-Forwarded-Proto https HTTPS=on`) so sessionadmin adds `Secure` to the session cookie, and restore the client IP with `mod_remoteip` so `throttle` on `POST /login` counts per user, not per proxy.
- `RUN_MIGRATIONS=1` runs `php bin/engeen migrate` (additive) on start.
