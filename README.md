# Likexfollow · Israr Liaqat

The cleanup branch updates the existing PHP and MySQL application. Use the ZIP for a specific reviewed commit. Extract its inner folder so that `install.php`, `assets`, `includes`, `panel`, `user` and the root `.htaccess` sit directly inside the web directory. The installer defaults to `https://israrliaqat.com`.

## Before changing an existing site

1. Save a private database export and a matching file backup outside the web root. Verify that both can be restored. Keep the previous build available for rollback.
2. Pause order jobs and payments for the cutover. Set up staging with a copy of the database and disconnected external accounts. Never point test traffic at production providers.
3. Restrict access to old repository history and rotate any previously published database, mail, provider, merchant and OAuth credentials. Removing files from this branch leaves historical copies. See [GitHub's guidance](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/removing-sensitive-data-from-a-repository).
4. Review existing administrator roles in the private database. The owner needs an active account with `role=admin` and a working password hash. The migration maps legacy admin flags when adding a missing role column. Review existing staff permissions and email sign-in settings before switching traffic.
5. Use a clean directory. Overlaying new files on top of an older tree can leave removed scripts reachable. Restore trusted media and private configuration selectively. Keep customer receipts, exports, old scripts and logs out of public downloads.

## Install or upgrade in hPanel

Enable HTTPS, PHP 8.2 or later, PDO MySQL, cURL, fileinfo and mbstring. Enable sodium for encrypted AI credentials. PHP IMAP is required only for mailbox jobs. Allow the application to create its setup files under `includes` and write uploaded media. Restrict all other write access. The web server must honor the included access rules.

| Starting point | Setup |
| --- | --- |
| Existing Likexfollow site without this branch's installer lock | Restore your private `includes/config.php` and media into the new tree. Point the configuration at the correct database. Open `/install.php` and check that it says **Upgrade this panel**. |
| New site | Create an empty MySQL database and user in hPanel. Leave out `includes/config.php`. Open `/install.php` and enter the database credentials, site URL, administrator email and password. The database user needs table creation and alteration rights for migration. |
| Earlier installation already locked by this branch | Preserve `includes/config.php`, `includes/access.php`, `includes/ai-key.php` if present, and the media. Run `php /absolute/path/to/public_html/includes/migrate.php` once with PHP CLI, including through a one-time hPanel cron entry. Check the completion message and remove the one-time schedule. Do not reopen the installer. |

For a browser installation, open `includes/setup-key.php` in File Manager after first visiting setup. Enter only the value inside the quotes. Choose an administrator access code separate from the account password. Successful setup creates `includes/access.php` and locks the installer. Store the code in a password manager. Existing users keep their passwords.

Sign in at `/boss_login.php` with the administrator email, password and access code. Customers use `/login.php` or `/register.php`. On a domain change update `SITE_URL` in the private configuration to the HTTPS base address, including any subdirectory, without a trailing slash. Update the OAuth callback and any merchant or provider URLs registered with outside services.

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
