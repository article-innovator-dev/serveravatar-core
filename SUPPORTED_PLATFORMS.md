# Supported platforms

The panel runs on **Ubuntu 22.04, 24.04 and 26.04**. The installer checks this first. On any other system it
stops and changes nothing.

It runs on Intel and AMD processors (x86_64) and on ARM (aarch64). We only test on Intel and AMD, so try a
spare server first if yours has an ARM processor.

## What differs per Ubuntu version

The panel itself works the same on all three. Some programs differ, because their makers don't publish every
version for every Ubuntu.

| | Ubuntu 22.04 | Ubuntu 24.04 | Ubuntu 26.04 |
|---|---|---|---|
| PHP with Nginx or Apache | 7.4 and newer | 7.4 and newer | 7.4 and newer |
| PHP with OpenLiteSpeed | 7.4 and newer | 8.1 and newer | 8.2 and newer |
| MySQL | 8.0 | 8.0 | 8.4 |
| MariaDB | 10.6 | 10.11 | 11.8 |
| PostgreSQL | 14 | 16 | 18 |
| MongoDB | 8.0 | 8.0 | not available yet |

Last checked on 21 December 2026.

**Not sure which one to take?** Take Ubuntu 24.04. Everything in this table is available for it.

## MongoDB on Ubuntu 26.04

MongoDB doesn't publish its database for Ubuntu 26.04 yet, and not the program that connects to one either. So
the panel can't install MongoDB there, and can't manage a MongoDB on another server. Use MySQL, MariaDB or
PostgreSQL instead, or choose Ubuntu 24.04.

## Apps that need a newer database

- **Mautic** needs MySQL 8.4 or MariaDB 10.11. It can't be installed on Ubuntu 22.04. On Ubuntu 24.04, choose
  MariaDB.
- **Moodle** needs MySQL 8.4, MariaDB 10.11 or PostgreSQL 14. On Ubuntu 22.04, choose PostgreSQL. On Ubuntu
  24.04, choose MariaDB or PostgreSQL.

The panel checks this when you create the app, and tells you what is missing.

This doesn't apply to servers with `--stack=docker`: there, every app brings its own database.

## LXC and OpenVZ servers

These servers share the memory settings of their host, so the installer can't add extra memory from the disk
(swap). They need 4.5 GB of memory of their own. To use Docker on LXC, "nesting" must be turned on for the
server.

## For developers: checking this again

The table comes from the package lists of Ubuntu and of each maker. Replace `<codename>` with `jammy` (22.04),
`noble` (24.04) or `resolute` (26.04):

```bash
# MongoDB
curl -s https://repo.mongodb.org/apt/ubuntu/dists/<codename>/mongodb-org/8.0/multiverse/binary-amd64/Packages.gz \
  | gunzip | grep '^Package:' | sort -u

# PHP for OpenLiteSpeed
curl -s http://rpms.litespeedtech.com/debian/dists/<codename>/main/binary-amd64/Packages.gz \
  | gunzip | grep -oE '^Package: lsphp[0-9]+$' | sort -u

# PHP for Nginx and Apache
curl -s https://packages.sury.org/php/dists/<codename>/main/binary-amd64/Packages.gz \
  | gunzip | grep -oE '^Package: php[0-9]\.[0-9]-fpm' | sort -u
```

The panel keeps its own list of systems without MongoDB. If MongoDB arrives for Ubuntu 26.04 before the next
release of the panel, set `SERVER_MONGO_UNSUPPORTED=` (empty) in `backend/.env` and run
`php artisan config:cache`.
