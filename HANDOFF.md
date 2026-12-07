# HANDOFF — Responsivas 1.6.8

## Release identity

- Plugin: Responsivas
- Version: 1.6.8
- Base: user-provided `responsivas-main.zip` corresponding to source version 1.6.7
- GLPI compatibility declared: 11.0+ and 12.0+
- PHP minimum unchanged: 8.2 (GLPI 11) / 8.3 (GLPI 12)
- Configuration schema: 1 (intentionally unchanged)

## Summary

1. First-install defaults are now organization-neutral: no vendor/company default, fixed internal codes, revision dates, preselected GLPI users, or fixed currency.
2. Default computer, printer and phone text is a neutral operational record. It does not impose a fixed service life, replacement price or prewritten liability consequence. The README instructs administrators to have binding wording reviewed before use.
3. Existing installations retain their saved configuration. `company_name`, customized templates, witness/reference IDs, currency, footers, toggles and logo are not overwritten; no schema bump was made.
4. Temporary PDF storage fails closed unless the per-installation directory is a real directory owned by the PHP process with POSIX mode `0700`. On Windows, the manager uses the configured temp root when it is inside the service account's profile; otherwise it falls back to `LOCALAPPDATA` or `USERPROFILE\\AppData\\Local` so storage inherits account-scoped NTFS ACLs. PDFs are created exclusively, written through the original open descriptor, verified as owned regular files with mode `0600` on POSIX, and revalidated before serving or deleting.
5. Orphan cleanup removes only stale, correctly named regular PDFs in the verified private directory; it skips symlinks, directories and unrelated files.
6. PHP 8.6 is required in CI; PHP 8.7 runs experimentally without blocking CI.
6. Release publication workflow builds and uploads `responsivas-<version>.zip` and its SHA-256 checksum directly to the published GitHub Release.

## Files changed

- `setup.php`, `plugin.xml`: version 1.6.8.
- `hook.php`: neutral first-install schema defaults, keep policy preserved.
- `src/Pdf/PdfBuilder.php`: neutral currency/service-life fallbacks and demo output.
- `src/Service/ConfigService.php`, `templates/config/tab_general.html.twig`: empty currency default.
- `src/Service/PdfTempFileManager.php`: private temporary-directory enforcement, exclusive descriptor-based file creation/writes, ownership validation and stale-file cleanup.
- `src/Controller/PdfController.php`: descriptor-based PDF writes and managed-path validation before serving or deleting temporary PDFs.
- `tests/run.php`, `tests/bootstrap.php`, `tests/test-upgrade-preservation.php`: regression coverage.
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
unzip -t dist/responsivas-1.6.8.zip
```

## Environment limitations to record

The current build container has PHP 8.4.24 but does not include `intl`, `gd`, PHPUnit, Composer, `msgfmt` or a GLPI checkout. Therefore, local validation can cover the custom PHP CLI tests, install/update preservation tests, release contract checks, PHP syntax and ZIP packaging, but cannot execute full PHPUnit, real TCPDF rendering against GLPI 11/12, gettext recompilation or the multi-version PHP matrix. These must run in GitHub Actions or a provisioned GLPI test environment before publication.

## Safety notes

- No remote branch, tag, release or pull request was changed by this local build.
- Install the ZIP on cloned GLPI 11 and GLPI 12 test instances first.
- Review the sample templates with the organization's legal/compliance team before deploying binding forms.
