<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/images/header-dark.png">
    <img src=".github/images/header-light.png" alt="ServerAvatar Core, the hosting panel you own. Below it, the panel's dashboard." width="100%">
  </picture>
</p>

<p align="center">
  <a href="#install"><b>Install</b></a>
  &nbsp;&nbsp;·&nbsp;&nbsp;
  <a href="#what-you-can-do"><b>Features</b></a>
  &nbsp;&nbsp;·&nbsp;&nbsp;
  <a href="#what-you-need"><b>Requirements</b></a>
  &nbsp;&nbsp;·&nbsp;&nbsp;
  <a href="#update"><b>Update</b></a>
  &nbsp;&nbsp;·&nbsp;&nbsp;
  <a href="https://serveravatar.com"><b>Website</b></a>
</p>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-AGPL--3.0-35B87A?labelColor=1b2421" alt="License: AGPL-3.0"></a>
</p>

ServerAvatar Core is a free, open-source hosting panel that runs on your own server. You open it in your
browser to host websites and apps, manage databases and backups, and look after the server. It's made for
agencies, and for anyone who hosts more than one website.

> **New here?** Try it on a spare server first. And always keep a copy of your backups somewhere other than
> the server itself.

## What you can do

<table>
<tr>
<td width="50%" valign="top">

**Host websites and apps**

Run PHP, Node.js and static sites. Bring your own code from GitHub, GitLab or Bitbucket, or install apps like WordPress, Nextcloud and n8n with one click.

</td>
<td width="50%" valign="top">

**Run Docker apps**

On a Docker server, deploy any image from Docker Hub or another registry, private ones too. Or paste your own Compose file, or choose from more than 90 ready-made apps.

</td>
</tr>
<tr>
<td width="50%" valign="top">

**Use your own domains**

Every site can have its own domains, with free HTTPS certificates from Let's Encrypt.

</td>
<td width="50%" valign="top">

**Manage databases**

Create MySQL, MariaDB, PostgreSQL and MongoDB databases, import and export them, and see which queries are slow.

</td>
</tr>
<tr>
<td width="50%" valign="top">

**Back up and restore**

Save sites and databases on a schedule to S3-compatible storage, Google Drive, FTP, SFTP or the server itself, and restore them when you need them.

</td>
<td width="50%" valign="top">

**Try changes safely**

Make a copy of a site, or test changes on a staging copy of a WordPress site before they go live.

</td>
</tr>
<tr>
<td width="50%" valign="top">

**Protect your server**

Each site can have its own Linux user. You also get a firewall, protection against password guessing, a firewall for each website, and rules for AI bots.

</td>
<td width="50%" valign="top">

**See what's going on**

Charts for CPU, memory and disk, logs, services, scheduled jobs, and a list of who did what in the panel.

</td>
</tr>
<tr>
<td width="50%" valign="top">

**Work as a team**

Add users and choose what each of them may do.

</td>
<td width="50%" valign="top">

**Use it in your language**

The panel speaks English, Spanish, German, French, Portuguese, Japanese, Russian and Hindi.

</td>
</tr>
</table>

What you see in your panel depends on the type of server you choose during the installation.

## What you need

- A **new, empty server** with root access. Don't use your own computer or a server that already hosts
  something: the installer changes the software and settings of the whole system.
- **Ubuntu 22.04, 24.04 or 26.04** on an Intel or AMD processor. ARM processors should work too, but we don't
  test on them, so try a spare server first.
- **Ports 80 and 443** open to the internet.

| | At least | Better |
|---|---|---|
| Websites and Node.js apps | 2 GB memory, 5 GB free disk space | 4 GB memory, plus space for your sites, databases and backups |
| Docker apps | 2 GB memory, 20 GB free disk space | 4 GB memory, plus space for your apps and their data |

The installer checks your server first. If something doesn't fit, it tells you and changes nothing.

Building the panel needs 4.5 GB of memory. If your server has less, the installer uses part of the disk as
extra memory (swap). On a server with 2 GB, that takes about 2.6 GB on top of the disk space above.

Not every program is available for every Ubuntu version. For example, there is no MongoDB for Ubuntu 26.04
yet. [Supported platforms](SUPPORTED_PLATFORMS.md) has the details, also about ARM processors and LXC servers.

## Install

Log in to your server and run:

```bash
curl -fsSL https://raw.githubusercontent.com/srvrsoorg/serveravatar-core/stable/install.sh \
  -o install.sh
sudo bash install.sh --stack=lemp
```

It takes about 10 to 15 minutes.

With `--stack` you choose the type of server. You can't change it later without reinstalling, so pick the one
that fits:

| Option | What you get |
|---|---|
| `--stack=lemp` | PHP, Node.js and static sites on Nginx. Not sure? Take this one. |
| `--stack=lamp` | The same on Apache, for sites that need `.htaccess` files. |
| `--stack=ols` | The same on OpenLiteSpeed. |
| `--stack=mern` | Node.js and static sites on Nginx, without PHP sites. |
| `--stack=docker` | Docker apps only. |

**Your own address for the panel.** Point a domain such as `panel.example.com` to your server, then add
`--domain=panel.example.com` to the command. Without it, the panel gets an address based on the server's IP.
That works too, but your browser may show a certificate warning.

**Only want to look?** Add `--dry-run`. The installer then checks your server and shows its plan, without
changing anything. `bash install.sh --help` lists all options.

**When it's done**, the installer shows the address of your panel. Open it right away and create your account.
The first account becomes the administrator. After that, nobody else can sign up by themselves.

**If it stops halfway**, read the message, fix the cause and run the same command again. It skips what is
already done.

## Update

In the panel, open **Admin → Panel Update**. Your websites stay online. The panel first makes a copy of its own
database. If something goes wrong, it goes back to the old version.

v8.0.0 is the first public version. If you have one of our earlier test versions, install the panel again on a
new server, even if its version number is higher. You can't upgrade from ServerAvatar v7 yet.

## Good to know

- **The panel needs the internet** to download programs, updates and certificates. It doesn't contact
  ServerAvatar Central, our separate service for managing several servers, unless you connect it.
- **On OpenLiteSpeed** some things work differently. `.htaccess` files are only used for WordPress sites, and
  the PHP versions come from LiteSpeed, so the choice can be a little different.

## Security

Found a security problem? Please don't post it publicly. [SECURITY.md](SECURITY.md) explains how to tell us.

## Contributing

Want to work on the code? [CONTRIBUTING.md](CONTRIBUTING.md) explains how to start. Before we can accept code
from outside, we need a signed agreement. We'll publish it here before we accept the first contribution.

## License

ServerAvatar Core is free software under the [GNU Affero General Public License, version 3](LICENSE)
(`AGPL-3.0-only`). You may use, change and share it. If you change it and let other people use your version
over a network, you must also offer them its source code.

The ServerAvatar name and logos are not part of the license, see [TRADEMARKS.md](TRADEMARKS.md).

Copyright (C) 2026 ServerAvatar Cloud Technologies Private Limited.
