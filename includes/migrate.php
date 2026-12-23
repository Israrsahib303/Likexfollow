<?php
// Apply updates on a locked installation without reopening browser setup.
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
if (!is_file(__DIR__.'/access.php') || !is_file(__DIR__.'/config.php')) {
    fwrite(STDERR,"Complete the initial setup through install.php first.\n");exit(1);
}
require_once __DIR__.'/db.php';
require_once __DIR__.'/upgrade.php';
try {
    lfUpgrade($db);
    echo "Database update complete. Installer remains locked.\n";
} catch (Throwable $e) {
    fwrite(STDERR,"Update failed. Check the database connection and permissions before retrying.\n");
    exit(1);
}
