# SHADE central ledger — staged installation and acceptance checklist

The existing index.html remains a review/demo page. Do not enter actual donor data in its local-storage controls. The new donations.php is a separate, disabled-by-default central ledger. It never initiates a bank transfer or payment. Do not promote this to live collection until SHADE has approved the financial configuration and a qualified operator has completed the tests below.

## Hosting requirements
- PHP 8.1 or newer, PDO SQLite, writable private directory outside the website document root, HTTPS. Test the hosting PHP runtime rather than assuming availability.
- In the parent of the directory containing donations.php (normally public_html), create a private directory named shade-private with owner-only access. Create config.php there with restrictive permissions (0600 where supported). Never put the file, credentials, SQLite database or backups in public_html, GitHub, or the browser.
- Generate a strong administrator password and a PHP password_hash value privately on the server. Do not paste the password into this repository or chat.
- Private configuration shape (example only, not a deployed file):

```php
<?php
return [
    'enabled' => false,
    'admin_password_hash' => 'REPLACE_WITH_PRIVATE_PASSWORD_HASH',
    'public_reservations_enabled' => false,
    'building_target_rupees' => null,
];
```

- Keep enabled false until the runtime and directory isolation have been confirmed. Use a separate test domain and separate private test directory/database for acceptance testing. The implementation checks HTTPS and initializes the SQLite schema when enabled. If HTTPS is terminated by a proxy, confirm the server exposes a trusted HTTPS flag; do not bypass this check blindly.
- A scheduled database backup and restore procedure, protected admin access, administrator ownership, data retention and monitoring are required before live use. Do not migrate local demo entries into the live ledger.
- The administrator signs in at /donations.php?admin=1. The public aggregate endpoint is /donations.php?summary=1. Public reservations default to disabled. Public JSON contains aggregates only; individual bank references remain private.
- Equipment reservation holds are transactionally assigned in server receipt order and expire after 30 minutes. Building contributions are a separate ledger with no reservation or expiry; only confirmed receipts contribute to progress. The admin must match the amount and unique bank reference against the actual bank statement before verifying. Expired or excess receipts require manual reconciliation, not silently reallocating funds.
- Manual verification is not automated bank reconciliation. No online payment gateway or real payment QR is enabled. The bank-approved UPI/account information, reference matching workflow, reconciliation access, refund policy and administrator identity must be approved separately. Do not use the illustrative payment details in the review page.
- Historical equipment target is ₹84,89,000. Confirm the current supplier prices/selection and GST before accepting donations. Do not set a building target until SHADE approves it. The proposal is ₹2,500 per square foot; the total construction target is not known.

## Acceptance tests (not yet executed)
1. Without configuration, both the ledger page and JSON return 503, and the existing homepage remains available.
2. On isolated HTTPS test host, confirm the database/config cannot be retrieved via HTTP; confirm no secrets are committed.
3. Invalid password, repeated login attempts, logout, session expiry, missing CSRF, unauthenticated verify/record and duplicate bank references must fail.
4. Simultaneous equipment reservations against the last available balance: only one can succeed; expired holds release availability; pending payments do not increase verified progress.
5. Building pending submissions never reserve capacity; verify one and confirm its separate progress changes, not the equipment totals. Null building target remains visibly unknown.
6. Confirm summary values across independent devices and ensure no bank references are exposed. Test database backup and restore.
7. Review images, Malayalam/English labels, mobile and desktop layouts, accessibility, performance and all approved quotations before launch.
8. After acceptance and approval, integrate the main homepage with the central summary API, replace local demonstration controls with server-backed forms, protect the admin area and remove demo references. Implement approved bank reconciliation and payment workflow. Do not simply turn on public reservations before abuse prevention, financial approval and operational testing.

## Current status
Source-level staging only; no private configuration, live database, approved construction target, bank reconciliation connection or hosting execution tests have been verified. The existing website remains in review mode. WWW DNS troubleshooting was deferred by the owner.
