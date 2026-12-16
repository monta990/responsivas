# HANDOFF — Responsivas 1.6.11

## 1.6.11 changes

- Centralized the GLPI 11 legacy CSRF token in src/Service/CsrfToken.php. GLPI 12+ never calls the deprecated/removed token API; the four User-tab POST forms retain independent one-time tokens on GLPI 11.
- Added src/Service/CspNonce.php so GLPI 13 can use NonceContext without the removed CspState class. GLPI 11/12 still honor the core CSP enabled state.
- Added behavioral unit tests for CSRF token and CSP nonce resolution.
- Added a pinned GLPI 13 development target to the security workflow, including the real TCPDF PDF smoke test and an integration smoke test against GLPI's core CsrfChecker.
- GLPI 13 remains under evaluation. Published plugin metadata stays at GLPI 11.0–12.99 until full validation is complete.

## Release identity

- Plugin: Responsivas
- Version: 1.6.11
- Base: main at 1.6.10 (48f17977f10ea67b492d13460d6162c0b2f42353)
- Marketplace compatibility listed in the source-repository plugin.xml: GLPI 11.0+ and GLPI 12.0+ only
- The installable ZIP is runtime-only: source-repository `plugin.xml` and Marketplace screenshots `config.png` / `user.png` are intentionally excluded. Packaging still validates the source manifest before building the ZIP.
- setup.php permits GLPI through 13.99 solely for controlled testing on an isolated GLPI 13 development instance
- GLPI 13 CI snapshot: 150f628e973aaa952cad980fb100292ba8d2cc66
- PHP minimum unchanged: 8.2 (GLPI 11) / 8.3 (GLPI 12/13)
- Configuration schema: 1 (unchanged)

## Summary

This development PR isolates all use of GLPI 11's token API in a version-aware service, corrects the CSP nonce lookup for the GLPI 13 API, and adds runtime smoke coverage using pinned GLPI source trees. The work does not raise the plugin's advertised maximum version or claim GLPI 13 compatibility. The configuration schema and existing saved settings are unchanged.
## Previous release context

### 1.6.9

1.6.9 adds per-record target-user READ authorization to PDF/email generation and completes the GLPI CSP migration. The Configuration page's inline scripts use the request nonce. User-tab behavior is loaded as a page-owned JavaScript asset through GLPI's JavaScript hook, so the AJAX-loaded tab does not depend on a fragment-request nonce. The custom Twig environment registers a compatibility-aware `csp_nonce()` function backed by GLPI's `NonceContext` service. The plugin declares `csp_compliant => true` only after these changes and release-contract tests are included.

The General tab now includes an opt-out for automatic GitHub release checks. User-tab asset badges filter by the same item-level and entity visibility rules as PDF generation.

### 1.6.8

1. First-install defaults are now organization-neutral: no vendor/company default, fixed internal codes, revision dates, preselected GLPI users, or fixed currency.
2. Default computer, printer and phone text is a neutral operational record. It does not impose a fixed service life, replacement price or prewritten liability consequence. The README instructs administrators to have binding wording reviewed before use.
3. The preservation guarantee applies to installations already at configuration schema version `1`: `company_name`, customized templates, witness/reference IDs, currency, footers, toggles and logo are not overwritten. Configurations with a missing schema version or version `0` follow the legacy migration path and reset fields marked `reset`, including customized templates such as `pc_titulo`. Export a configuration backup and separately back up custom templates before updating those older installations; the schema version intentionally remains `1`.
4. Temporary PDF storage validates the POSIX temp root and every ancestor: each ancestor must be owned by root or the PHP process account, and group/world-writable ancestors also require the sticky bit. The managed directory must be service-owned with mode `0700`. On Windows, PDF generation requires an administrator-provisioned private directory plus `RESPONSIVAS_PRIVATE_TEMP_DIR` and `RESPONSIVAS_PRIVATE_TEMP_DIR_ACL_VERIFIED=1`; a profile or shared temp path alone is never accepted as proof of privacy.
5. Orphan cleanup removes only stale, correctly named regular PDFs in the new verified private directory; it skips symlinks, directories and unrelated files. Expired 1.6.7 session tickets can retire individually verified legacy tempnam() PDFs automatically only on POSIX. On Windows, the expired session record is retained because PHP cannot verify the historical NTFS ACL; an administrator must inspect the exact recorded path and ACL before removing it manually. The plugin never sweeps the old responsivas_* namespace.
6. PHP 8.6 is required in CI; PHP 8.7 runs experimentally without blocking CI.
7. Release publication workflow builds and uploads `responsivas-<version>.zip` and its SHA-256 checksum directly to the published GitHub Release.

## Files changed

- `setup.php`, `plugin.xml`: version 1.6.10 and strict CSP compliance declaration.
- `src/Service/MailService.php`, `src/Controller/PdfController.php`, `src/Pdf/PdfBuilder.php`: per-record target-user READ authorization.
- `src/Twig.php`, `setup.php`, `public/js/user-tab.js`, `templates/user/tab.html.twig`, `templates/config/page.html.twig`, `templates/partials/variable_hints.html.twig`: page-level User-tab JavaScript registration, CSP nonce and event-listener migration.
- `src/UserTab.php`: entity-scoped visible-asset counts.
- `src/Service/UpdateChecker.php`, `src/Service/ConfigService.php`, `hook.php`, `templates/config/tab_general.html.twig`: administrator opt-out for GitHub release checks.
- `hook.php`: neutral first-install schema defaults, keep policy preserved.
- `src/Pdf/PdfBuilder.php`: neutral currency/service-life fallbacks and demo output.
- `src/Service/ConfigService.php`, `templates/config/tab_general.html.twig`: empty currency default.
- `src/Service/PdfTempFileManager.php`: protected POSIX ancestor checks, provisioned Windows ACL gate, exclusive descriptor-based writes, verified legacy-ticket retirement and bounded stale-file cleanup.
- `src/Controller/PdfController.php`: descriptor-based PDF writes, managed-path validation, and bounded cleanup of verified expired 1.6.7 tickets.
- `tests/run.php`, `tests/bootstrap.php`, `tests/fixtures/glpi-stubs.php`, `tests/validate-release.php`, `tests/test-upgrade-preservation.php`: POSIX root-chain, legacy-ticket and real PDF GET route regression coverage.
- `.github/workflows/cli-tests.yml`: PHP 8.6 required, PHP 8.7 experimental.
- `.github/workflows/release.yml`: direct release asset packaging and checksum.
- README, TESTING, translations, CHANGELOG and this handoff.

## Validation commands

```bash
php tests/run.php
php tests/test-upgrade-preservation.php
php tests/validate-release.php
php tests/test-pdf-rendering.php <GLPI checkout> <plugin path>
phpunit --configuration phpunit.xml
for po in locales/*.po; do msgfmt --check --check-format -o /tmp/$(basename "$po" .po).mo "$po"; done
bash scripts/package.sh dist
unzip -t dist/responsivas-1.6.11.zip
```

## Environment limitations to record

The current build container has PHP 8.4.24 but does not include `intl`, `gd`, PHPUnit, Composer, `msgfmt` or a GLPI checkout. Therefore, local validation can cover the custom PHP CLI tests, install/update preservation tests, release contract checks, PHP syntax and ZIP packaging, but cannot execute full PHPUnit, real TCPDF rendering against GLPI 11/12/13 and the core CSRF smoke test, gettext recompilation or the multi-version PHP matrix. These must run in GitHub Actions or a provisioned GLPI test environment before publication.

## Safety notes

- This handoff describes the proposed 1.6.11 PR; the GitHub branch/PR state is tracked separately.
- Install the build on cloned GLPI 11 and GLPI 12 instances. The 13.99 setup limit exists only for an isolated GLPI 13 test instance; do not deploy this build to production GLPI 13 until workflows and manual browser tests pass.
- Review the sample templates with the organization's legal/compliance team before deploying binding forms.
