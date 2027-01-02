# School portal

Vanilla PHP 8 (no framework), MVC. Five portals (student, parent, teacher, management, admin) and the public landing page.

## Run it

```bash
cp .env.example .env              # then fill in the email settings (the rest works as it is)
composer install                  # Dompdf, for the certificate PDF
docker compose up -d              # MySQL on port 3308 (+ phpMyAdmin on http://localhost:8086)
php database/migrate.php          # the migrations that haven't run yet
php -d upload_max_filesize=6M -d post_max_size=64M -S localhost:8080 -t public   # the site: http://localhost:8080
```

PHP's own upload limits are 2 MB a file and 8 MB a form unless raised (the `-d` settings above): photos may be up
to 5 MB each, and an achievement's gallery up to 12 photos sent together (`config/extracurricular.php`). On a real
server, set the same two values in its `php.ini`.

The first `docker compose up` loads `database/schema.sql` and `database/seed.sql`; `migrate.php` then runs
`database/migrations/`. Files named `NNN_seed_*.sql` add the sample school (every active test account's password:
`Password@123`).

## Check the rules

```bash
bash bin/check.sh                 # 0 errors before every hand-in
```

## Another school

Change the files in `config/white_label/` only: name, logo and contacts, the words (Grade, Class, Term…),
which modules are on, the date format.
