# Likexfollow · Israr Liaqat

The cleanup branch updates the existing PHP and MySQL application. Use the ZIP for a specific reviewed commit. Extract its inner folder so that `install.php`, `assets`, `includes`, `panel`, `user` and the root `.htaccess` sit directly inside the web directory. On a fresh install, the wizard uses the HTTPS domain and folder you open. For Israr's site, start at `https://israrliaqat.com/install.php`.

## Before changing an existing site

1. Save a private database export and a matching file backup outside the web root. Verify that both can be restored. Keep the previous build available for rollback.
2. Pause order jobs and payments for the cutover. Set up staging with a copy of the database and disconnected external accounts. Never point test traffic at production providers.
3. Restrict access to old repository history and rotate any previously published database, mail, provider, merchant and OAuth credentials. Removing files from this branch leaves historical copies. See [GitHub's guidance](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/removing-sensitive-data-from-a-repository).
4. Review existing administrator roles in the private database. The owner needs an active account with `role=admin` and a working password hash. The migration maps legacy admin flags when adding a missing role column. Review existing staff permissions and email sign-in settings before switching traffic.
5. Use a clean directory. Overlaying new files on top of an older tree can leave removed scripts reachable. Restore trusted media and private configuration selectively. Keep customer receipts, exports, old scripts and logs out of public downloads.

## Install or upgrade in hPanel

Enable HTTPS, PHP 8.2 or later, PDO MySQL, cURL, fileinfo, mbstring, PHP sessions and OpenSSL with AES-256-GCM. Enable sodium for encrypted AI credentials. PHP IMAP is required only for mailbox jobs. Allow the application to create its setup files under `includes` and write uploaded media. Restrict all other write access. The web server must honor the included access rules.

### New installation

1. In File Manager, confirm that `public_html/install.php` and `public_html/.htaccess` exist. Move the contents out of the ZIP's outer folder if needed. Visit the intended address. A clean homepage also opens setup. Check the domain shown on **Access** before continuing.
2. Open `includes/setup-key.php` in hPanel File Manager. Paste the line or the code inside the quotes into **Installation code** and press **Continue**. Keep the code private. The installer creates it on first visit.
3. In hPanel, open **Websites**, manage the site, then open **Databases**. Use a new empty MySQL database and user with permission to create and alter tables and indexes. [Create a database](https://www.hostinger.com/support/1583542-how-to-create-a-new-mysql-database-in-hostinger/) or [find your connection details](https://www.hostinger.com/support/1583552-how-to-find-your-mysql-database-details-in-hostinger/). Enter the full prefixed database name, username and database password. Use `localhost` unless your host specifies another value. **Advanced options** can create a missing database only when the existing MySQL user already has that permission.
4. Press **Test connection**. This rejects a database containing unrelated tables or accounts. Use **Back** to correct details. The password is never filled back into the form. Temporary connection details are encrypted in the setup session.
5. Enter your admin email, a password of at least 12 characters and a different admin access code of at least 10 characters. Keep each under 71 bytes. Store both in a password manager. Press **Install panel** once. A successful install opens the confirmation page, creates `includes/access.php`, removes the temporary setup key and locks setup.
6. Use **Open administrator login**, then **Quick links → Setup & updates** for the launch checklist. It shows saved settings and catalog counts. Verify delivery with each external service.

All setup steps use regular browser forms. JavaScript is optional. If a code is rejected, copy the current file from the same deployment. If the setup session expires after 20 minutes, enable first-party cookies and re-enter the installation code. Use the same key and database to retry an interrupted table migration. Keep private files together and never remove the lock to force a reinstall.

### Existing site

- **Original Likexfollow without a lock.** Restore your trusted `includes/config.php` and media into the clean directory. Check that it points to the intended database. Open `install.php` and confirm **Upgrade this panel**. Verify the installation code as described above. Setup checks for an existing active administrator. Confirm your backup and paused jobs, then create a separate admin access code. The update keeps account passwords and balances.
- **Already locked.** Preserve `includes/config.php`, `includes/access.php`, `includes/ai-key.php` and `includes/integration-key.php` if present, and your media. After uploading the new files, open **Maintenance → Setup & updates** as an administrator. If the migration scripts have changed or no completed run was recorded, confirm the backup, enter your password and access code and apply the database update. This does not download releases. The same screen shows the last migration time in UTC.
- **If the updated dashboard cannot open**, run `php /absolute/path/to/public_html/includes/migrate.php` once using PHP CLI or a one-time hPanel cron entry. Confirm completion and remove the temporary schedule. Database structure changes can take effect individually. Resolve reported errors before retrying, or restore the matching backup.

Sign in at `/boss_login.php` with the administrator email, password and access code. Customers use `/login.php` or `/register.php`. On a domain change update `SITE_URL` in the private configuration to the HTTPS base address, including any subdirectory, without a trailing slash. Update the OAuth callback and any merchant or provider URLs registered with outside services.

## Connections and payment verification

The migration encrypts existing provider keys, SMTP passwords, Google client secrets, inbox passwords and vault entries. Keep `includes/integration-key.php` private with the matching database backup. It is created on demand. Run the migration once after upgrading. Re-enter each affected credential if you cannot restore the original key. Never add private files to Git. Rotate credentials previously visible in repository history before connecting live services.

- **Providers** use an HTTPS API v2 address on port 443 with a public IPv4 address and no embedded credentials. Check the balance, confirm currency and import the catalog. Changing an endpoint requires a new key. Disable a linked provider to preserve its service and order history.
- **Google** uses the exact callback shown under Google Config. Existing password accounts must confirm linking while signing in. The email second step remains in effect. See the [Google web application flow](https://developers.google.com/identity/protocols/oauth2/web-server).
- **NayaPay** needs PHP IMAP in the cron runtime and a dedicated mailbox. Set the exact sender and receiving mail server ID from a known genuine receipt. The receiver must remove forged Authentication-Results headers. The importer checks the first result for DKIM and DMARC aligned with the sender, then looks for one transaction ID and one PKR amount. Review unmatched messages manually. Previously imported unverified rows need manual review. Use manual confirmation if the mailbox cannot guarantee trustworthy results. Do a small end-to-end test with your own account before enabling this.
- **Manual transfers** can use any account you are eligible to receive money through. Verify settlement independently. Adding a name or logo does not establish merchant access.

### Signed settlement adapter

In **Payment methods**, enter a random shared signing secret of 32–128 printable characters and save. Only a trusted integration server should know it. Copy the webhook URL from the saved method. A merchant-specific adapter must first validate the merchant notification, receiving account, order binding and final settlement. Map the merchant checkout to the pending panel deposit when creating the checkout. Never use an unverified customer transaction ID alone. This interface expects the following normalized payload, not raw provider notifications.

```json
{"event_id":"settlement.87654","deposit_id":271,"txn_id":"TX-11489","amount_minor":11025,"currency":"PKR","status":"settled"}
```

POST the exact JSON bytes as `application/json` to `/payment_webhook.php?method=METHOD_ID`. Send the current Unix timestamp in seconds in `X-LF-Timestamp`. Set `X-LF-Signature` to the lowercase hex returned by PHP `hash_hmac('sha256', $methodId.'.'.$timestamp.'.'.$rawBody, $sharedSecret)`. The timestamp window is five minutes. The amount is in paisa. An identical event returns `duplicate` after the first credit. Re-sign the same bytes on retries. Reconcile 409 conflicts in Payment Logs. Changing the account number requires configuring the secret again. Keep private payment screenshots behind the supplied upload directory rules.

## Owner checklist

| Where to go | What to do |
| --- | --- |
| Site Content → Brand & appearance | Set the display name, owner name, headline, text, public contact details, logo, browser icon and portrait. The default image is the existing repository asset. Preview the colors, type and corner radius. Publish, then check the home and account pages. Undo restores the preceding saved appearance. Keep earlier image files for rollback. |
| Site Content → Menu Builder and Admin shortcuts | Order customer links and choose valid admin destinations. Check the drawer on a phone. Use Ctrl+K or the search button to find pages. |
| Publishing → Page metadata | Set the title and description for a listed page and verify the result on the public URL. The simplified editor, article manager and sitemap replace the former AI SEO suite. Automated SEO publishing and simulated ranking features are absent. |
| Main settings → Email (SMTP) | Enter your host, port, transport, account, password and sender. Register a test customer and confirm the emailed link before opening signups. New password registrations start unverified. They can use the workspace while verification is pending. Existing verified accounts retain their status. |
| Customer profile → Two-step sign-in | With SMTP configured, confirm enrollment or removal by email. Each login requires a new six-digit code, including an existing customer's Google login. A code lasts five minutes and allows five entries. Remember me is disabled for these accounts. Existing customers with this setting enabled need working mail at cutover. Administrator sign-in uses its separate access code. |
| Google Config | Create a web application client. Copy the exact callback shown on the page into [Google Cloud](https://developers.google.com/identity/protocols/oauth2/web-server). For the default domain use `https://israrliaqat.com/google_callback.php`. Save the matching client ID and secret, enable the switch, and test with a separate customer browser. Google buttons stay hidden until configured. |
| Users → Staff access | Set a non-administrator account to Staff and grant Read Tickets or Reply/Close. Support-only staff sign in on the customer site and use My tickets → Open support inbox. No admin code is needed for that limited workspace. Opening Users no longer sends bulk email or suspends accounts. Customer password resets use Forgot password. The old admin impersonation shortcut was removed. |
| SMM Panel → Providers and Services | Add an authorized provider, check its currency and map the correct remote IDs. Check the active flag, quantity limits, cost, selling rate, refill and cancellation options. Verify a low-value order on staging before enabling automated placement. |
| Payment Methods and Payment Logs | Configure receiving instructions and confirm actual receipt of funds independently before approval. Use PKR as the base for accounting. Check the display conversion rate. A transaction ID alone is insufficient evidence of payment. |
| Crypto / P2P | Configure an exchange, cost and selling rate before accepting orders. Fulfil externally and record the actual reference, or cancel and check the wallet credit. There is no automatic transfer to a blockchain. |
| Marketing Tools → Flash Deals | Select a service, digital download or plan. Set the discount, duration and stock. Automatic rotation requires both the opt-in setting and scheduled job. |
| Site Content → Rental panels | Set monthly PKR rates and enable bookings. Domain setup and tenant provisioning are manual. Activate only after setup. Use daily billing for opted-in renewals. |
| Publishing → AI Engine | Choose Groq, OpenAI or Gemini. Enter a supported chat model ID and a new provider key. A connection test may incur charges. Enable writing tools in main settings. Catalog search uses local services. Keep the private `includes/ai-key.php` with an encrypted backup of the database. New AI keys are encrypted, other legacy credential fields still require restricted database access. |

The customer dashboard and order history check for updates every 30 seconds. Open conversations check for new messages every 15 seconds. Order again opens a fresh order at the current price. The customer enters a target and confirms before a debit. It is available for eligible single orders. Filtered order and wallet CSV exports are limited to the newest 10,000 matching entries.

## Encrypted backups

Open **System controls → Encrypted backup** as the owner. Enable PHP Zip with AES-256 read and write support and a private temporary directory outside the website. Enter your admin password and access code, then choose a separate archive password. Keep the password apart from the downloaded ZIP. Each entry is read back and checked against a SHA-256 digest before download. Files are not sent to Google Drive.

Database exports contain the base tables of the configured database. Use a dedicated database. Custom views, triggers and procedures need a separate host backup. A full export also includes application files, media and private keys, excluding logs, symlinks, SQL dumps and backup directories. Pause writes and jobs for a consistent file and database pair. For large sites, use host backups if PHP time or temporary storage limits prevent completion.

Restore on a private staging host first. Extract with an AES-capable ZIP tool outside the web root. Verify the files against SHA256.json. Import database.sql into an empty database. Restore the matching application, keys and media, adjust private DB settings, disable external integrations and check login, wallet balances and order history before cutover. Never upload the archive or SQL file into public_html.

## Scheduled jobs

In hPanel use PHP CLI with the absolute script path under `public_html/includes/cron`. For example, set the minute schedule on `php /absolute/path/to/public_html/includes/cron/smm_order_placer.php`. Substitute your actual account path and use the same PHP version as the website. Run one schedule per job.

| Schedule | Script | Condition |
| --- | --- | --- |
| Every minute | `smm_order_placer.php`, `smm_status_sync.php` | Reconcile existing orders first. Enable each separately. |
| Every five minutes | `refill_sync.php` | Provider supports refill tracking |
| Every ten minutes | `rotate_flash.php` | Automatic sale rotation enabled |
| Hourly | `smm_service_sync.php` | Confirm currency and pricing before scheduling |
| Daily | `rental_billing.php` | Rentals enabled |
| Daily | `recalc_wallet.php` | Reports discrepancies without resetting balances |
| Optional | `check_email.php` | Configure and separately verify the mailbox, PHP IMAP and payment reconciliation rules first |

Do not schedule `runner.php` directly. Reconcile any submission marked for review with the provider before retrying. Link an accepted order by its provider reference. Check historical partial refunds against the actual ledger.

## Verification and rollback

For the included automated checks, create an empty disposable MySQL database named `lf_test_local`. Set `LF_TEST_DSN` to `mysql:host=localhost;dbname=lf_test_local`. Set `LF_TEST_USER` and `LF_TEST_PASS` in the local shell and run `php tests/commerce.php`. The suite refuses nonempty databases. Use a new empty test database for another run. The checks use synthetic accounts, mail fixtures, provider responses and AI transports.

Before launch, test on your own staging environment with a copy of the intended schema. Verify mobile menus, a theme change and undo, signup, email confirmation, two-step login, staff access, a support reply, order pricing, the resulting wallet entries, refunds and a restored backup. Confirm production SMTP, Google, provider balances, merchant settlement, IMAP, SSL, rewrites and scheduled jobs separately. Local checks do not establish live delivery, hosting capacity or a complete security audit.

To roll back, stop writes and jobs. Reconcile any payments or provider orders since the backup. Restore the matching database, private keys, configuration, application files and uploaded media together. Confirm balances and sign-in before resuming traffic.
