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
3. The preservation guarantee applies to installations already at configuration schema version `1`: `company_name`, customized templates, witness/reference IDs, currency, footers, toggles and logo are not overwritten. Configurations with a missing schema version or version `0` follow the legacy migration path and reset fields marked `reset`, including customized templates such as `pc_titulo`. Export a configuration backup and separately back up custom templates before updating those older installations; the schema version intentionally remains `1`.
4. Temporary PDF storage validates the POSIX temp root and every ancestor: each ancestor must be owned by root or the PHP process account, and group/world-writable ancestors also require the sticky bit. The managed directory must be service-owned with mode `0700`. On Windows, PDF generation requires an administrator-provisioned private directory plus `RESPONSIVAS_PRIVATE_TEMP_DIR` and `RESPONSIVAS_PRIVATE_TEMP_DIR_ACL_VERIFIED=1`; a profile or shared temp path alone is never accepted as proof of privacy.
5. Orphan cleanup removes only stale, correctly named regular PDFs in the new verified private directory; it skips symlinks, directories and unrelated files. Expired 1.6.7 session tickets can retire individually verified legacy tempnam() PDFs automatically only on POSIX. On Windows, the expired session record is retained because PHP cannot verify the historical NTFS ACL; an administrator must inspect the exact recorded path and ACL before removing it manually. The plugin never sweeps the old responsivas_* namespace.
6. PHP 8.6 is required in CI; PHP 8.7 runs experimentally without blocking CI.
7. Release publication workflow builds and uploads `responsivas-<version>.zip` and its SHA-256 checksum directly to the published GitHub Release.

## Files changed

- `setup.php`, `plugin.xml`: version 1.6.8.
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
unzip -t dist/responsivas-1.6.8.zip
```

## Environment limitations to record

The current build container has PHP 8.4.24 but does not include `intl`, `gd`, PHPUnit, Composer, `msgfmt` or a GLPI checkout. Therefore, local validation can cover the custom PHP CLI tests, install/update preservation tests, release contract checks, PHP syntax and ZIP packaging, but cannot execute full PHPUnit, real TCPDF rendering against GLPI 11/12, gettext recompilation or the multi-version PHP matrix. These must run in GitHub Actions or a provisioned GLPI test environment before publication.

## Safety notes

- No remote branch, tag, release or pull request was changed by this local build.
- Install the ZIP on cloned GLPI 11 and GLPI 12 test instances first.
- Review the sample templates with the organization's legal/compliance team before deploying binding forms.
