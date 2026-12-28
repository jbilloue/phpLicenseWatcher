# Docker

The image is built from the local source code (PHP 8.4 + Apache).

1. Copy your own `lmutil` binary into `docker/httpd/`.
2. Create `docker/.env` (never commit it):

   ```
   DB_PASSWORD=a-long-random-password
   DB_ROOT_PASSWORD=another-long-random-password
   ADMIN_USER=admin
   ADMIN_PASSWORD=a-third-long-random-password
   ```

3. For e-mail alerts, set the `$smtp_*` values in `docker/httpd/config.php`.
4. From the `docker` directory: `docker compose up --build -d`

The site listens on http://127.0.0.1:8080 only.  Put an HTTPS reverse proxy in
front of it for remote access: basic authentication must not travel over plain
HTTP.  Rebuild regularly with `docker compose build --pull` to get PHP and OS
security updates.

The database schema is created automatically on the first start.  When reusing a
volume from an older version, back it up first, and set the database passwords
inside MariaDB yourself: the variables above only apply to a new volume.
