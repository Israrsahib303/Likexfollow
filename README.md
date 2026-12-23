# Likexfollow • Israr Liaqat

## Upgrade on Hostinger

1. Back up the database and files privately. Pause cron. Start on a staging copy with external jobs disabled.
2. Enable HTTPS, PHP 8.2 or later, PDO MySQL, cURL, fileinfo and mbstring. Use a fresh directory. Extract the contents inside the GitHub ZIP's top folder, including .htaccess. Do not overlay the old demo or maintenance scripts.
3. Restore your private includes/config.php and your media from the backup. SITE_URL must include the new HTTPS domain and any installation subdirectory without a trailing slash. Use a copy of your database on staging. Keep customer receipts private. Never commit credentials, backups or payment proofs.
4. Open /install.php and confirm it says Upgrade this panel. In File Manager read includes/setup-key.php and enter only the code between quotes. Set a separate admin access code. Existing accounts keep their passwords. This installer adds schema and indexes and locks itself with includes/access.php. Preserve that private file on subsequent deployments.
5. For a new install instead, create an empty MySQL database and user in hPanel and omit config.php. The installer asks for your database details and first administrator credentials.
6. Use /boss_login.php for admin, /login.php for customers. Verify settings, branding, metadata, payments, SMTP and provider mapping before switching traffic. For Google sign-in register SITE_URL followed by /google_callback.php with Google and save credentials in admin. Do not point staging at production providers.
7. Configure CLI jobs in hPanel with the absolute path to each script under includes/cron. Run smm_order_placer.php and smm_status_sync.php every minute, refill_sync.php every five minutes, smm_service_sync.php hourly after confirming currency and prices, and rental_billing.php daily if rentals are used. Enable check_email.php only after configuring the mailbox and PHP IMAP. Do not schedule runner.php directly.
8. Reconcile pending orders with the provider before restarting jobs. Link an accepted order by reference when a response was lost. Resolve historical partial refunds from records. recalc_wallet.php reports discrepancies without resetting balances.

To roll back, stop writes and jobs, reconcile any external payments and orders made since backup, and restore the matching files and database together. Removing sensitive files from the current branch does not erase Git history. Rotate previously published credentials and restrict access to historical exports.

## Tests

Create an empty disposable MySQL database named lf_test_local. Set LF_TEST_DSN to mysql:host=localhost;dbname=lf_test_local and LF_TEST_USER and LF_TEST_PASS to that database's credentials. Run php tests/commerce.php from the repository root. It refuses nonempty databases and simulates provider responses. Use another empty test database for the next run. Live merchant, mail, Google and provider connections require separate verification.
