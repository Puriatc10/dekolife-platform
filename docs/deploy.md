# Deploy Notes — Uploads

**Scope:** the one deployment concern product-gallery uploads add. The full topology,
release and rollback procedure lives in `architecture/deployment-topology.md`; the database
and file backup procedure lives in `operations/backup-and-restore.md`.

## Persistent uploads path

Uploaded product images live on the application's `public` disk:

```
storage/app/public/products/<product-id>/<random>.<ext>        full (max 2000 px edge)
storage/app/public/products/<product-id>/<random>-medium.<ext> medium (max 800 px edge)
storage/app/public/products/<product-id>/<random>-thumb.<ext>  thumbnail (max 320 px edge)
```

Only re-encoded JPEG/PNG/WebP renditions are stored: GD decodes the upload, checks it against
the size/pixel limits and writes fresh pixel data under a random name. Original filenames,
EXIF/GPS metadata and any appended payload never reach disk.

They are served through the existing `public/storage` symlink (`php artisan storage:link` →
`/storage/...`).

## Docker (local / compose)

`compose.yaml` mounts the named volume `uploads-data` at
`/var/www/html/storage/app/public` in both `app` and `nginx` (read-only in nginx), so:

- uploads survive `docker compose up`, rebuilds and container recreation;
- nginx resolves `/storage/...` through the symlink inside the same volume;
- back the volume up as one path, not from inside a container's writable layer:

```bash
docker run --rm -v dekolife_uploads-data:/data -v "$PWD:/backup" alpine \
    tar czf /backup/uploads-$(date -u +%Y%m%d).tar.gz -C /data .
```

## Production

`shared/storage/app/public` must be included in the file backup alongside the database
(see `operations/backup-and-restore.md` §1): the database rows point at paths, so a
DB-only restore leaves broken galleries. `storage:link` is part of release setup.

## No code execution from uploads

Two independent guards:

- `docker/nginx/default.conf` matches `location ^~ /storage/` **before** the `\.php$`
  FastCGI block and returns 404 for any `php`/`phtml`/`phar` suffix — nothing under
  `/storage/` can reach PHP-FPM. Production nginx must keep an equivalent block
  (`architecture/deployment-topology.md` §4.2).
- The Docker entrypoint deletes any PHP-bearing file under `storage/app/public` and strips
  the executable bit (`chmod -R a-x+X`); the image also ships `storage/app/public/.htaccess`
  denying Apache access as defence in depth.

## Maintenance

Abandoned upload files (no `cat_product_media` row) are removed by:

```bash
php artisan catalog:prune-orphan-media --hours=24   # scheduled daily; safe dry-run with --dry-run
```
