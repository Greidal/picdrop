<?php
// All configuration comes from environment variables (see example.env).

define('SMTP_HOST', getenv('SMTP_HOST') ?: 'smtp.ionos.de');
define('SMTP_USER', getenv('SMTP_USER') ?: '');
define('SMTP_PASS', getenv('SMTP_PASS') ?: '');
define('SMTP_PORT', (int) (getenv('SMTP_PORT') ?: 587));
// 'tls' (STARTTLS), 'ssl' (implicit TLS) or 'none' (e.g. a local test mail server).
define('SMTP_SECURE', (getenv('SMTP_SECURE') ?: 'tls') === 'none' ? '' : (getenv('SMTP_SECURE') ?: 'tls'));
define('SMTP_FROM_EMAIL', getenv('SMTP_FROM_EMAIL') ?: '');
define('SMTP_FROM_NAME', getenv('SMTP_FROM_NAME') ?: 'PicDrop Fotobox');

// Empty = open registration is disabled; only invited users can sign up.
define('REGISTRATION_CODE', getenv('REGISTRATION_CODE') ?: '');

// Public base URL, e.g. https://picdrop.example.com. Used for links in e-mails
// so they can't be manipulated via the Host header.
define('APP_URL', rtrim(getenv('APP_URL') ?: '', '/'));

define('PAGE_TITLE', getenv('PAGE_TITLE') ?: 'Kamerarsch');

// Release the image was built from (set by the release workflow); "dev" for other builds.
define('APP_VERSION', getenv('APP_VERSION') ?: 'dev');
// Daily look for a newer release on GitHub, shown to admins and mailed to them.
define('UPDATE_CHECK', !in_array(strtolower((string) getenv('UPDATE_CHECK')), ['false', '0', 'off', 'no'], true));
define('UPDATE_CHECK_URL', getenv('UPDATE_CHECK_URL') ?: 'https://api.github.com/repos/Greidal/picdrop/releases/latest');
// Empty = all admins with an address, "off" = no mails, otherwise a comma separated list.
define('UPDATE_NOTIFY_EMAIL', trim((string) getenv('UPDATE_NOTIFY_EMAIL')));

define('INVITE_TTL_DAYS', 14);
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCK_MINUTES', 15);
define('PASSWORD_MIN_LENGTH', 10);
define('VERIFY_TTL_DAYS', 7);
define('PASSWORD_RESET_TTL_MINUTES', 60);
// Max. account mails (verification, password reset) per address and hour.
define('ACCOUNT_MAILS_PER_HOUR', 3);

// Time zone of the event location. EXIF capture times and badge rules ("after 2 am") use it.
define('APP_TIMEZONE', getenv('TZ') ?: 'Europe/Berlin');
