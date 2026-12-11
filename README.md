# SHADE Charity Cell — Crownstun CSR

Refined review website for csr.crownstun.com and www.csr.crownstun.com. Standalone CSR website; deploy the repository root to its own public_html directory. The homepage is index.html.

Approved visual refinement: consistent cards and image frames, compiled CSS, local WebP images, original SHADE logos, original design, responsive layout and Malayalam interface improvements. Five equipment photos still use external references with local fallback graphics. Exact ECG and X-ray models and current quoted prices require supplier confirmation. See image-sources.json.

REVIEW ONLY: proposed equipment collection INR 8,489,000 from historical quotations; actual donor records are not connected. Equipment reservations and verification are browser-local simulations. Building fund has a separate ledger, no reservations, INR 2,500 per square foot, and no confirmed collection target. GCC options excluded. Do not enable actual payments or use demonstration receipts until a central database, server-side reservations, bank reconciliation, approval and security tests are complete. Public review is noindex; do not submit for indexing.

Deployment: deploy main to the independent CSR website public_html in Hostinger. Enable SSL, verify the root page and static assets, English/Malayalam, mobile layouts and demo funding logic. Keep live payments disabled until backend and security checks are complete.

Central ledger staging: `donations.php` contains a server-backed reservation and bank-confirmation prototype, disabled unless a private hosting configuration explicitly enables it. See [LEDGER-DEPLOYMENT.md](LEDGER-DEPLOYMENT.md) for prerequisites and acceptance tests. No live donor records, payment credentials or approved building target are configured. The original homepage remains a review demo and must not be used to collect real money.
