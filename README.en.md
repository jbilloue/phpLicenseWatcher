## Overview
The phpLicenseWatcher software is designed to monitor and manage software license servers efficiently. It provides a comprehensive overview of the health of one or more license servers, ensuring that administrators can easily check which licenses are being used and identify the current users.
To help administrators analyze trends, the software offers charts of historical license usage, providing valuable insights into license utilization over time. This helps organizations reduce software licensing costs through better management and timely renewals.

## Key features

* Shows the health of one or more license servers
* Checks which licenses are being used and displays who is currently using them
* Gets a list of licenses, their expiration date and the number of days to expiration
* E-mails alerts of licenses that will expire within certain time period ie. within next 10 days.
* Provides charts of historical license usage

> [!WARNING]  
> Version 2.4.251216 introduces a breaking change to the folder structure and urls.  We have resisted making this change for years but the root folder was becoming too cluttered and security best practices encourage placing most php code files outside the web root.  As such we have made the following changes.
> * A sub folder named "web" now contains the web root.  Your server should be configured to serve this folder.  ie. /var/www/phplm/web instead of /var/www/phplm.
> * Additionally all admin interface file are in a "admin" folder to make it easier for those that prefer different permissions on this part of the system.
> * The license_util.php , license_cache.php, license_alert.php files have been moved into web/admin/ so your cron jobs will need to be updated.

> [!IMPORTANT]  
> We are soliciting feedback on what features or improvements would be of interest to users of this software.  We are particularily curious of any installation, or initial use challenges you may have faced as a primary goal is to make initial install as simple as possible.
> Please open an issue to provide feedback.

## Limitations

   Currently FlexLM and MathLM (Mathematica) servers are supported.  If you are interested in support for additional vendors please open a new issue.  Software vendor must provide a linux command line tool, or API that allows querying current license usage.

## Requirements

* Web server capable of running PHP
* MySQL compatible database
* FlexLM lmutil binary for the OS you are running the web server on.

The target platform of this fork is [Windows Server 2025 with WampServer](README.md).

## Web interface

The interface is in French, with a dark "console" layout.  The overview shows the
state of every server (a pictogram whose shape and colour depend on the state),
the latest collected usage of every listed feature and its expiration date.

**Everything is served by your own server**: no page loads anything from the
Internet, and the `Content-Security-Policy` header makes browsers refuse it.
jQuery and Chart.js are copied, with their licenses, in `web/assets/vendor/`;
update them by replacing those files.

Usage figures and expiration dates on the overview come from the last run of
`license_util.php`, not from a live query.  Expiration dates are stored in
`$cache_dir/expirations.json`: the account running the collection must be able
to write there, and the web server to read it.

## Installation on Windows Server 2025 with WampServer

See the step by step guide (in French) in [README.md](README.md).

## Installation on Linux
1. Retrieve required packages for your OS/distribution.  Any Linux distribution should work however we develop against Ubuntu.
   * Apache2
   * PHP 8.1 or higher (tested with 8.4).  8.2 or newer is strongly recommended since 8.1 is no longer supported by the PHP project.  Use a current patch release: for 8.4, at least 8.4.27.
   * [https://getcomposer.org](Composer) for PHP package management
   * MySQL-server, MySQL-client, PHP MySQL Extension
   * You need the Linux Standard Base (LSB) to run Linux-precompiled FlexLM binaries.

   For example, using Ubuntu 20.04:
   ```
   sudo apt install apache2 php mysql-server mysql-client php-mysql lsb composer
   ```
2. Clone repository locally using git
   ```
   git clone https://github.com/phpLicenseWatcher/phpLicenseWatcher.git /var/www/html/
   ```
3. Install the monitoring binaries for the vendors you wish to monitor.  Recommended location is /opt/lmtools/ . These should have come from the vendor with the software you are looking to monitor.  The FlexLM lmtuil from any of the vendors will work with others.

```
   mkdir /opt/lmtools/

   #copy the FlexLM (lmutil) and/or Mathematica (monitorlm) Linux binary files to this folder.
  
   #Make sure they have the execute permission set
   chmod +x /opt/lmtools/*
```

5. Create the database
   ```
   mysqladmin create licenses
   mysql -f licenses < phplicensewatcher.sql
   ```
6. Rename "sample-config.php" to "config.php" and set the proper values for your site, typically just the database username, and password.  Brief instructions are provided within the file as code comments.

7. Setup cron to run scheduled tasks
   ```
   0,10,20,30,40,50 * * * * php /var/www/html/web/admin/license_util.php >> /dev/null
   15 0 * * 1  php /var/www/html/web/admin/license_cache.php >> /dev/null
   0 6 * * 1 php /var/www/html/web/admin/license_alert.php >> /dev/null
   ```
8. Password protect the admin pages (required, see [Securing the admin pages](#securing-the-admin-pages)).
9. Install PHP packages using composer.
```
cd /var/www/html/code/
composer install --no-dev
```
9. Navigate to page `check_installation.php` under the admin table to check for possible installation issues.

## Securing the admin pages

Pages under `web/admin/` refuse every request (HTTP 403) unless the web server
has authenticated the user.  With Apache:

```
sudo htpasswd -c /etc/apache2/phplw.htpasswd admin
```

```
<Directory /var/www/html/web/admin>
    AuthType Basic
    AuthName "phpLicenseWatcher admin"
    AuthUserFile /etc/apache2/phplw.htpasswd
    Require valid-user
</Directory>
```

Use HTTPS.  `$admin_users` in `config.php` restricts which authenticated users
are admins.  The other pages show user and computer names: protect the whole
site too if they must not be visible to everyone.

## Upgrading from an earlier version

* PHP 8.1 or higher is required (8.4 recommended).
* Configure admin authentication (above).
* `license_util.php` and `license_cache.php` can only be run from the command
  line: replace any `wget`/`curl` cron job with `php /path/to/script.php`.
* Run `composer install --no-dev` in `code/` to upgrade PHPMailer.
* Add `$admin_users` and `$obfuscation_key` to `config.php` (see `sample-config.php`).
  Obfuscated names will look different from before.
* The web server's document root must be the `web/` folder only.

### What is "LM Default Usage Reporting"?
FlexLM documentation states that FlexLM should report license usage based on licenses checked out by users, only.
However, our internal FlexLM systems were also including reserved (but not in use) licenses in that count.

* When set `true`, PHP License Watcher will accept FlexLM's usage report as is.  This is the original behavior for PHP License Watcher (up to build 220503).
* When set `false`, PHP License Watcher will do its own count of licenses in use, based on identified users of the license, and record/report that value.
* This value is set on a per server basis.  It is found through server administration.
* For Mathematica, this value is set `true` and should not be changed.

### Crontab details

There are CLI scripts that need to be executed on a regular basis ie. license_util.php and license_cache.php.

* License_util.php is used to get current license usage. It should be run periodically throughout the day every 10 minutes.
* License_cache.php stores the total number of available licenses on particular day. This script is necessary because you may have temporary keys that may expire on a particular day and you want to capture that. It should be run once a day preferably soon after the midnight after which license server should invalidate all the expired keys.
* license_alert.php checks for expiring licenses and emails admins.  We run once a week.


## Example Screenshots

These screenshots show the previous interface.
![Alt text](https://github.com/phpLicenseWatcher/phpLicenseWatcher/raw/assets/screenshot1.png?raw=true "List of license servers")
![Alt text](https://github.com/phpLicenseWatcher/phpLicenseWatcher/raw/assets/screenshot2.png?raw=true "List of features and licenses in use")
![Alt text](https://github.com/phpLicenseWatcher/phpLicenseWatcher/raw/assets/screenshot3.png?raw=true "License usage statistics")
![Alt text](https://github.com/phpLicenseWatcher/phpLicenseWatcher/raw/assets/screenshot4.png?raw=true "License usage statistics")


## Warning

   There is no warranty on this package.  We wrote this system to help keep tabs on our FlexLM servers.  We are not FlexLM developers and base this system on using the publicly available commands such as lmstat, lmdiag.
   This may not work for you.  No specific platform is targeted, but development and testing is primarily done with Ubuntu Server 20.04 LTS.

   Please do not expose phpLicenseWatcher to the public Internet.  A code review has fixed the
   problems it found, but this is not a substitute for a penetration test.
