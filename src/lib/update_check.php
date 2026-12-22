<?php
// CLI entry point: `php src/lib/update_check.php`. Run daily by docker/entrypoint.sh.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/update.php';

if (!UPDATE_CHECK || !isReleaseVersion(APP_VERSION)) {
    exit;
}

try {
    exit(runUpdateCheck(picdropConnect()) ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, "[update-check] {$e->getMessage()}\n");
    exit(1);
}
