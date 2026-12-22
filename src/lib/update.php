<?php
/*
 * Update check: asks GitHub for the latest release, remembers it for the dashboard and mails
 * the admins once per version. Run daily by lib/update_check.php (see docker/entrypoint.sh).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mail.php';

function isReleaseVersion(string $version): bool
{
    return preg_match('/^v?\d+\.\d+\.\d+$/', $version) === 1;
}

/** False for builds without a release version ("dev"), so they never report updates. */
function isNewerVersion(string $latest, string $current): bool
{
    if (!isReleaseVersion($latest) || !isReleaseVersion($current)) {
        return false;
    }
    return version_compare(ltrim($latest, 'v'), ltrim($current, 'v'), '>');
}

/** @return array{version: string, url: string}|null from a GitHub "latest release" response */
function parseRelease(string $json): ?array
{
    $data = json_decode($json, true);
    $version = is_array($data) ? ($data['tag_name'] ?? null) : null;
    $url = is_array($data) ? ($data['html_url'] ?? null) : null;
    // The URL is shown as a link, so only accept https.
    if (!is_string($version) || !isReleaseVersion($version) || !is_string($url) || !str_starts_with($url, 'https://')) {
        return null;
    }
    return ['version' => $version, 'url' => $url];
}

/** @return array{version: string, url: string}|null */
function fetchLatestRelease(string $apiUrl): ?array
{
    // The URL is set by the operator (UPDATE_CHECK_URL), never by users.
    /** @psalm-suppress TaintedSSRF, TaintedFile */
    $curl = curl_init($apiUrl);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FAILONERROR => true,
        CURLOPT_PROTOCOLS_STR => 'http,https',
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        // GitHub rejects requests without a User-Agent.
        CURLOPT_USERAGENT => 'PicDrop update check',
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
    ]);
    $body = curl_exec($curl);
    if (!is_string($body)) {
        error_log('PicDrop: update check failed: ' . curl_error($curl));
        return null;
    }
    return parseRelease($body);
}

/**
 * UPDATE_NOTIFY_EMAIL: empty = all admins with an address, "off" = no mails, otherwise only the
 * listed addresses (comma separated).
 *
 * @param callable(): list<string> $adminAddresses
 * @return list<string>
 */
function updateMailRecipients(string $setting, bool $mailConfigured, callable $adminAddresses): array
{
    if (!$mailConfigured || strtolower($setting) === 'off') {
        return [];
    }
    if ($setting === '') {
        return $adminAddresses();
    }
    return array_values(array_unique(array_filter(array_map('trim', explode(',', $setting)))));
}

function loadAppState(mysqli $conn, string $name): ?string
{
    $stmt = $conn->prepare("SELECT value FROM app_state WHERE name = ?");
    $stmt->bind_param("s", $name);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc()['value'] ?? null;
}

function saveAppState(mysqli $conn, string $name, string $value): void
{
    $stmt = $conn->prepare("INSERT INTO app_state (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
    $stmt->bind_param("ss", $name, $value);
    $stmt->execute();
}

/** @return array{version: string, url: string}|null a release newer than the running one */
function availableUpdate(mysqli $conn): ?array
{
    if (!UPDATE_CHECK) {
        return null;
    }
    $release = parseRelease(loadAppState($conn, 'latest_release') ?? '');
    return $release !== null && isNewerVersion($release['version'], APP_VERSION) ? $release : null;
}

/** False if the release could not be fetched, so the caller can retry sooner. */
function runUpdateCheck(mysqli $conn): bool
{
    $release = fetchLatestRelease(UPDATE_CHECK_URL);
    if ($release === null) {
        return false;
    }
    /**
     * Same keys as the GitHub response, so parseRelease() reads it back and validates it again.
     * Psalm treats the database as one bucket, so without the escape every read would be "tainted".
     *
     * @psalm-taint-escape input
     */
    $stored = (string) json_encode(['tag_name' => $release['version'], 'html_url' => $release['url']]);
    saveAppState($conn, 'latest_release', $stored);

    if (!isNewerVersion($release['version'], APP_VERSION) || loadAppState($conn, 'notified_version') === $release['version']) {
        return true;
    }
    $recipients = updateMailRecipients(UPDATE_NOTIFY_EMAIL, SMTP_USER !== '', static function () use ($conn): array {
        $result = $conn->query("SELECT email FROM users WHERE is_admin = 1 AND email IS NOT NULL AND email <> ''");
        return array_column($result->fetch_all(MYSQLI_ASSOC), 'email');
    });
    $sent = 0;
    foreach ($recipients as $email) {
        $sent += sendUpdateMail($email, APP_VERSION, $release['version'], $release['url']) ? 1 : 0;
    }
    if ($sent > 0) {
        saveAppState($conn, 'notified_version', $release['version']);
    }
    return true;
}
