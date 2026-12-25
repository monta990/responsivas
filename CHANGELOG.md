All notable changes to this project are documented in this file.

## [1.6.12] — 2026-12-25

### Fixed

- Store administrator-authored configuration as canonical plain text; escape only at rendering boundaries. Existing escaped settings are migrated once without incrementing the template-reset schema version. Versioned pre-1.6.12 JSON backups are normalized on import; unversioned backups are preserved unchanged when their text provenance is ambiguous.
- Render email subjects as plain text and resolve the sender through GLPI's native `Config::getEmailSender()` fallback.
- Prevent selected PDF types from failing silently: only an explicit no-assigned-assets outcome is skipped; missing templates, phone type, witnesses, representative or entity location now produce visible errors instead of a partial-success email.
- Authorize assets with per-record `can($id, READ)`, preserve GLPI recursive-entity behavior, and exclude asset templates from counts and generated documents.
- Preserve numbered-list values across blank lines and prevent underscore-only signature lines from being parsed as underline formatting.
- Allow configuration saves when no phone type is configured and align normalized PNG logo import/export/upload limits.

### Testing

- Add regression coverage for canonical text storage, mail subjects, signature formatting, list numbering, item-level permissions and legacy configuration migration.


Format based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

Versioning follows [Semantic Versioning](https://semver.org/).

## [1.6.11] — 2026-12-17

### Security

- **Centralized legacy CSRF handling** — Added a version-aware `CsrfToken` provider. Only GLPI 11 invokes `Session::getNewCSRFToken()`; GLPI 12 and 13 rely exclusively on the core framework's request-origin protection. Dedicated one-time tokens remain in place for the four User-tab POST forms on GLPI 11.
- **GLPI 13 CSP nonce compatibility** — Resolve the request nonce through `NonceContext` even when `CspState` is absent, while continuing to honor the enabled/disabled CSP state on GLPI 11 and 12.

### Testing

- **GLPI 13 development target** — Added a pinned GLPI `main` checkout to the security-analysis matrix, including real TCPDF PDF generation and a smoke test of the core `CsrfChecker`.
- **Behavioral regression coverage** — Added unit tests for GLPI 11/12/13 CSRF-token behavior and the CSP nonce behavior with and without `CspState`.

### Compatibility

- Marketplace metadata in `plugin.xml` continues to list GLPI 11 and GLPI 12 only. `setup.php` temporarily allows through GLPI 13.99 solely so this build can be installed on a disposable GLPI 13 validation instance; this is not an official compatibility declaration.
- PHP minimum and configuration schema remain unchanged.


### Fixed

- **GitHub release detection** — Query the published releases collection instead of relying on the mutable latest-release pointer; ignore drafts and prereleases, select the highest valid stable semantic version, and retain the six-hour cache plus administrator opt-out.
- **Missing translation** — Add the disabled automatic update-check message to Spanish (Mexico), French, German and Italian catalogs.

## [1.6.9] — 2026-12-08

### Security

- **Per-record target-user authorization** — PDF generation and email delivery now require `User::can($userId, READ)` on the loaded target user, preventing the user-scope bypass caused by the class-level `canView()` check.
- **GLPI Content Security Policy compatibility** — Added nonced Twig scripts, removed inline event handlers, registered a compatibility-aware `csp_nonce()` helper for Responsivas' custom Twig environment, and declared strict CSP compliance after adding source-contract tests.
- **Entity-scoped User-tab counts** — Computer, printer and phone badges now count only assets the current viewer can read in accessible entities, matching PDF asset filtering.

### Fixed

- Corrected PDF address escaping so apostrophes and literal number signs render together without splitting HTML entities.
- Temporary-directory creation failures now return the plugin's actionable flash message and redirect.
- Corrected misplaced PHPDoc blocks and added an administrator-controlled switch to disable GitHub release checks.
- Added regression coverage for target-user permissions, CSP contracts, entity-visible counts, address escaping and update-check opt-out.

## [1.6.8] — 2026-12-06

### Fixed

- **Neutral first-install configuration** — Removed the previous vendor name, assumed GLPI user IDs, organization-specific document identifiers/revision dates, fixed currency symbol and fixed replacement amount from defaults. New installs now start with editable, neutral operational wording. Existing saved settings and templates are preserved when `config_schema_version` is `1`; configurations without a stored schema version or with version `0` reset fields marked `reset`, including templates such as the document title, to their defaults. Back up custom templates before updating those legacy configurations.
- **Phone and asset document wording** — Replaced default clauses that embedded fixed liability, replacement and service-life terms with neutral delivery/return records and a clear administrator review requirement. Fallback PDF wording no longer assumes a 24-month service life.
- **Temporary PDF storage hardening** — Validate the POSIX temp root and every ancestor before use; each must be root-owned or PHP-process-owned, and group/world-writable ancestors also require the sticky bit. The service-owned installation directory must have mode `0700`, and PDFs are created exclusively and written through the original descriptor. On Windows, fail closed unless an administrator-provisioned private directory is supplied through `RESPONSIVAS_PRIVATE_TEMP_DIR` with `RESPONSIVAS_PRIVATE_TEMP_DIR_ACL_VERIFIED=1`; profile paths alone are not trusted.
- **Legacy PDF retirement** — On POSIX, expired 1.6.7 session tickets may remove only the exact recorded tempnam() file after validating its direct temp-root location, basename, owner, mode, inode and PDF signature. On Windows, legacy ticket records are retained for manual review because PHP cannot verify their historical NTFS ACL. The new one-hour sweep remains limited to the new managed directory and never bulk-deletes the legacy responsivas_* namespace.
- **Demo PDF price escaping** — Escape all Computer and Phone preview price substitutions, including imported currency values, before inserting them into TCPDF HTML.
- **Orphaned temporary PDF files** — Added a conservative one-hour cleanup pass for direct regular files with the strict randomized `responsivas_pdf_` filename in the new managed directory. Symlinks, directories, recent files and unrelated filenames are left untouched. Legacy 1.6.7 tempnam files are retired only through individually verified expired session tickets; no broad legacy-prefix sweep is performed.
- **Date test portability** — The CLI date test now verifies the localized output when PHP `intl` is available and the documented `N/A` fallback when it is not.
- **Phone purchase-record fallback** — The default phone clause now labels the purchase date, invoice and supplier separately instead of retaining a duration fragment.
- **Temporary PDF cleanup paths** — Stale-file enumeration now supports temporary directories containing glob metacharacters without widening the plugin-specific filename and file-type checks.
- **Configuration backup import** — The import submitter bypasses browser-side required-field validation, so a fresh installation can restore a backup before entering its company name; normal saves keep their required-field validation.
- **French generic example** — Updated the version/date footer example to remove the former specific revision and date.

### Changed

- **PHP CI matrix** — PHP 8.6 is a required blocking target; PHP 8.7 runs as an experimental, non-blocking target.
- **Release packaging** — Added a release-published workflow that builds the install ZIP with the production allow-list and uploads the ZIP plus SHA-256 checksum directly to the GitHub Release. The uploaded release asset is not a ZIP containing another ZIP.
- **Documentation** — Added a default-template/legal-review notice, updated version/test references and added deployment handoff notes.

### Compatibility and migration

- GLPI 11 and GLPI 12 compatibility declarations are unchanged.
- PHP minimums remain unchanged.
- Configuration schema version remains `1` intentionally. Existing user-defined documents, company information, currency, footer values, witness IDs and logo are preserved when the stored schema version is `1`. Configurations without a stored schema version or with version `0` follow the migration policy and reset fields marked `reset`; back up custom templates before updating those legacy configurations.

## [1.6.7] — 2026-11-11

### Fixed

- **Phone contract pagination** — Long editable clauses, the opening paragraph, and the witnesses paragraph now flow naturally across page boundaries. This behavior is opt-in for phone loan contracts; computer and printer responsibility documents retain their existing paragraph pagination. The configuration preview uses the same phone renderer as generated contracts.
- **Phone-loan signature placement** — The lender, borrower, and both witnesses are drawn as a compact two-column signature grid using the actual TCPDF text cursor and the footer-safe printable boundary. All four signatures remain together on the current page whenever they fit; a continuation page is used only when the available area is genuinely insufficient. QR codes remain available on every page of a multi-page phone contract.
- **Configuration form Enter key** — Added an explicit default Save submitter so pressing Enter in a configuration field saves settings instead of triggering the Import Configuration action without a selected file.
- **PDF font-size preservation** — Existing integer and fractional font sizes remain unchanged when saving settings, including values such as 8.2 pt; the Enter-key correction ensures the configuration save handler is actually reached.

---

## [1.6.6] — 2026-11-01

### Fixed

- **TCPDF 7 footer page-break regression** — Temporarily disable automatic page breaks while drawing the fixed footer and restore the original state afterward. This prevents the deferred HTML footer in GLPI 12 / TCPDF 7.0.7 from being moved to another page or creating an extra final page; TCPDF 6.x behavior remains unchanged.
- **QR link API compatibility** — Removed the unsupported seventh argument from `Link()`. The QR code remains clickable; the old argument was ignored by both TCPDF 6.11.3 and 7.0.7.

### Changed

- **PDF compression setting compatibility** — The compression switch appears only on GLPI 11, where TCPDF 6.x supports it. On GLPI 12 the switch is omitted because tc-lib-pdf controls compression internally and always compresses output.

---

## [1.6.5] — 2026-10-13

### Fixed

- **PDF metadata preservation with TCPDF 7 / GLPI 12** — Reapply the configured Creator, Author, Title, Subject, Keywords and PDF version after `SetProtection()`, because TCPDF 7 recreates its internal engine when PDF protection is enabled. This restores the configured document properties while retaining compatibility with TCPDF 6 on GLPI 11.
- **PDF signer and application metadata** — The PDF Subject value shown by Edge in the property field labelled “Firmante” contains the target user's friendly name for standard responsibility and manual forms. The Creator metadata is generated dynamically from the installed GLPI major version and `PLUGIN_RESPONSIVAS_VERSION` (for example, `GLPI 12 - Responsivas 1.6.5`) instead of a hard-coded value. This metadata identifies the intended signer but does not create a cryptographic PDF signature.
- **Phone contract address number sign in TCPDF 7 / GLPI 12** — Preserve literal `#` characters in entity addresses by safely escaping address text and isolating the number sign in an inline span before PDF rendering. This prevents extra trailing zeroes or a replacement `?` without changing any address characters or digits. Applies to generated phone loan contracts and configuration previews; compatible with TCPDF 6 / GLPI 11.

---

## [1.6.4] — 2026-10-09

### Changed

- **Decimal PDF font sizes** — Computer, Printer and Phone font-size settings now accept fractional points in 0.1 pt increments. Configuration save/import and all standard, manual-form, header and footer PDF rendering paths preserve decimals; existing integer values and defaults remain unchanged.

### Fixed

- **Localized manual PDF tab titles** — The Visual inspection and Return buttons use language-specific route slugs for English, Spanish (Mexico), French, German and Italian, so PDF tabs no longer display the generic English `inspection` / `return` path on localized GLPI sessions. The original English routes remain available for existing bookmarks and external links.

### Fixed

- **PDF metadata with TCPDF 7 / GLPI 12** — Reapplied Creator, Author, Title, Subject, Keywords and PDF version after `SetProtection()`. TCPDF 7 recreates its internal engine when protection is enabled, which otherwise discarded the configured document properties and left default `TCPDF` metadata. Ordering remains compatible with TCPDF 6 on GLPI 11.
- **Manual form layout** — Added a safe separation between Printer/Phone property tables and the delivery/return condition row to prevent overlap with the table border, while preserving the Computer layout.
- **Phone comments** — Added the Comments section to the Phone property table in both visual-inspection and return forms, matching the Computer and Printer forms.
- **Printer identification localization** — Added the missing `Printer identification` translation entry to the POT and Spanish (Mexico), French, German and Italian catalogs.
- **Signature labels from GLPI user titles** — Manual inspection and return forms now display each signer's configured GLPI User title below their name. If a title is not assigned or cannot be resolved, the labels fall back to the translated `Technician` and `User` strings.
- **Documentation** — Updated the English and Spanish sections of the README for version 1.6.4 and the manual-form comments/signature-label behavior.

---

## [1.6.3] — 2026-10-07

### Fixed

- **User history entries** — PDF download history now stores the translated message in the history value, instead of creating a blank history row.
- **Plural email attachment translation** — Corrected the gettext plural catalog entry for responsibility PDF attachment counts so localized messages are used correctly when an email contains multiple PDFs on GLPI 11 and GLPI 12.
- **GLPI 12 / TCPDF 7 PDF output compatibility** — Generate responsibility PDFs in memory with the portable `S` destination and write the temporary file with PHP, avoiding the `F` destination issue present in older TCPDF 7.x releases while preserving the existing GLPI 11 behavior.
- **PDF download requests moved to POST** — Responsibility PDF generation for Computers, Printers and Phones now uses POST requests protected by GLPI CSRF validation instead of GET. This keeps the existing download history entry as a deliberate state-changing action and prevents crawlers, prefetchers or ordinary GET visits from writing download history. The plugin remains compatible with GLPI 11.0.0 and later; no minimum GLPI version increase is required.
- **Entity-scoped authorization for manual forms** — Visual inspection and return forms now authorize the specific target GLPI user with the item's `READ` check, including GLPI entity scope, while retaining the existing global User right prerequisite. The same scoped check is enforced again inside the PDF builder as defense in depth.
- **PHP 8.2+ image cleanup compatibility** — Replaced the explicit `imagedestroy()` calls used after temporary GD image processing with normal variable cleanup via `unset()`. This avoids the deprecated `imagedestroy()` usage while preserving the existing image generation, validation, PNG handling and transparent-logo behavior on the minimum supported PHP 8.2 environment.
- **PDF footer HTML escaping** — Escaped administrator-configured footer text before applying Responsivas' supported bold, italic and underline markers, preventing arbitrary HTML from reaching TCPDF `writeHTMLCell()` while preserving the existing formatting behavior.
- **Legacy inspection-table cleanup retired** — Removed the temporary update-time cleanup that deleted the obsolete inspection-history table. Responsivas no longer creates or manages that historical table, so plugin updates no longer perform this destructive database operation.
- **GLPI cache API compatibility on install/update** — Replaced the obsolete `CacheManager::getInstance()` call with GLPI's supported `new CacheManager()->resetAllCaches()` API, preventing the cache-cleanup error observed on GLPI 11.0.11 while retaining native cache invalidation on GLPI 11 and 12.
- **GLPI 11 CSRF token reuse in the User tab** — Assigned a dedicated one-time CSRF token to each Computer, Printer, Phone and Email POST form so multiple different actions can be submitted from the same User tab without reusing a token already consumed by GLPI 11's CSRF listener; GLPI 12 behaviour remains compatible.
- **GLPI 11 repeated PDF generation** — PDF buttons keep native POST navigation so the browser preserves the server-provided PDF filename, while the source User tab is automatically refreshed after submission to obtain a fresh dedicated CSRF token for the next click. This allows repeated Computer, Printer or Phone generation without manually reloading the tab.
- **PDF filename regression after POST migration** — Restored the 1.6.2 browser filename behavior by completing the protected POST with a one-time, session-bound temporary PDF and a 303 redirect to a normal GET URL containing the generated filename. The PDF is served without logging side effects on the GET endpoint, so Save As/print workflows retain the original filename while the GLPI 11 CSRF fix remains in place.

---

## [1.6.2] — 2026-09-06

### Fixed

- **GLPI 12 / TCPDF 7 image loading** — Extended TCPDF's local file allowlist for the Responsivas plugin directory and configured plugin-files directory so bundled schematics and the configured institutional logo render correctly under GLPI 12 RC1. The allowlist extension is guarded so GLPI 11 with TCPDF 6.x keeps its native image-loading behavior unchanged.

---

## [1.6.1] — 2026-09-03

### Fixed

- **Legacy inspection table removed** — Removed the obsolete `glpi_plugin_responsivas_inspections` table from existing installations during plugin update. The current visual inspection and return forms are printable-only and do not persist inspection records, so the legacy table no longer serves any runtime purpose. New installations no longer create it.
- **Deprecated date/time warning eliminated** — Removed the obsolete table that caused GLPI's `migration:timestamps` warning for `date_creation` and `last_update`.
- **Configuration preview regression** — Restored the entity address and postal-code variables used by the phone preview demo and restored the correct Symfony export route generation (`config/export`).

---

## [1.6.0] — 2026-09-02

### Added

- **Manual visual inspection and return forms** — Added printable, single-page Letter formats for Computers, Printers and Phones, with independent enable/disable controls for inspection and return.
- **Editable visual inspection and return forms templates** — Each manual format has its own title, Instructions and four editable footer positions.
- **Configuration previews** — Added dedicated previews for the responsibility document, visual inspection format and return format; manual previews are shown only when the corresponding format is enabled and use representative data.

### Changed

- **Associated device table columns** — Split **Serial** and **Asset** into separate columns in the shared computer responsibility table, expanding the associated-device layout from five to six columns for better readability and to prevent unnecessary line wrapping.
- **Computer identification columns** — Moved the main computer **Asset** number and **Identification** (computer Name) into the sixth column of the computer property table, removing the redundant inline identification line and avoiding duplicated recipient information.

### Fixed

- **Institutional PNG logo** — Fixed the PNG upload path and MIME handling, including transparent PNG preservation; uploaded logos are safely re-encoded as PNG before storage.
- **PDF PNG transparency** — Fixed transparent PNG rendering in manual PDFs so printer and phone schematics no longer produce black areas.
- **TCPDF SVG errors** — Removed the last SVG rendering path from the manual PDF pipeline, preventing malformed-SVG errors for current manual resources.
- **Action button contrast** — Corrected text/icon contrast for red destructive buttons and the email-send action while preserving the existing Cancel button styling.
- **Logo/image hardening** — Added file-type, maximum size, image-dimension and pixel-count validation before GD image decoding to reduce memory-exhaustion risk.
- **Demo preview generation** — Removed an undefined entity reference from the standard responsibility PDF demo path.

---

## [1.5.0] — 2026-08-21

### Added

- **Configuration backup** — Added administrator-only JSON export/import for Responsivas configuration, including templates, document/email/footer settings and the current logo. Imports validate the file format, size, supported keys, numeric bounds, timezone and referenced GLPI objects before applying the configuration.
- **`{precio}` variable for computer responsibilities** — Computer responsibility templates now expose `{precio}` using the purchase price stored in GLPI's administrative and financial information. It uses the configured currency and the same two-decimal formatting used by phone responsibilities. The variable is available in the computer title, introduction, body, and useful-life paragraph templates, and is shown in the computer variable hints.

### Fixed

- **Cache cleanup on install/update** — Added automatic invalidation of GLPI translation/cache data and Responsivas compiled Twig templates after installation or update, preventing stale templates or language catalogs from being reused.
- **Computer useful-life paragraph spacing** — The optional useful-life paragraph inserted into computer responsibilities now ends with an explicit line break, so it no longer runs directly into the following legal paragraph. The same spacing is applied to the computer preview/demo.
- **Computer preview demo variables** — The default useful-life paragraph in the computer preview now resolves `{fecha_compra}`, `{factura}`, and `{proveedor}` through the normal template engine instead of leaving placeholders visible in the generated demo.

### Changed

- **Modern GLPI architecture** — Migrated runtime classes to PSR-4 under `src/`, replaced legacy `front/` runtime endpoints with GLPI/Symfony Controllers, centralized configuration, mail and update logic into services, and removed the legacy `inc/` and `front/` runtime directories while preserving existing configuration keys, PDF output, templates, permissions, and GLPI 11/12 compatibility.
- **GLPI 12 compatibility fixes** — Replaced removed `Toolbox::logError()` usage with `Toolbox::logInFile()`, corrected namespaced `RuntimeException` catches and `CommonDBTM`/`User` type hints in the PDF builder, and ensured preview watermark state is reset after real-asset generation errors.
- **User tab compatibility** — Restored Controller route URLs passed to the user tab for computer, printer, phone and email actions, and corrected `UserTab` method type hints to reference GLPI core `\CommonGLPI` and `\User` classes.
- **Entity location validation** — Responsibility previews and real PDF generation now stop with a translated warning when the active GLPI entity is missing City or State, instead of silently using incomplete or fallback location data. Country remains optional and is included when configured.
- **Preview location consistency** — Laptop and printer previews now use the active GLPI entity location (city, state and country), matching the phone preview and real document generation; hardcoded preview location fallback was removed.
- **Computer responsibility PDF layout** — Reorganized the computer asset table for clearer reading: core equipment data is presented first, the comments section spans the full table width, and associated monitors/peripherals are grouped under a dedicated **Associated devices** section with their own column headers.
- **Computer useful-life paragraphs** — Added two configurable optional paragraphs for computers: **Useful life paragraph (with invoice)** and **Useful life paragraph (without invoice)**, using the same invoice/supplier detection model as phones. The paragraphs support `{fecha_compra}`, `{factura}`, `{proveedor}` and `{clausula_vida_util}`.
- **Optional useful-life behavior** — Useful-life text is inserted only when the corresponding configured field contains text. If the applicable field is empty, no paragraph is generated. The paragraph is placed in the existing computer responsibility body rather than being created as a new numbered clause.
- **Existing template compatibility** — Existing computer templates that do not yet contain `{clausula_vida_util}` receive the optional paragraph at the intended position in the body, immediately before the vacation-period paragraph, without introducing a new clause number.
- **Computer preview/demo** — The computer preview now demonstrates the useful-life paragraph using demo invoice, supplier and purchase-date data. If a custom invoice paragraph is configured, the preview uses that text; otherwise it displays the built-in demo example.
- **Purchase date formatting** — `{fecha_compra}` now uses the same localized long-date format as `{fecha}` in computer and phone responsibilities, for example `18 de agosto de 2026`, instead of a numeric date format.
- **Translations** — Updated and synchronized the plugin translation catalogs (`.pot`, `.po` and compiled `.mo` files) for the new computer useful-life paragraph options, purchase-date formatting, and current runtime messages. Obsolete catalog entries were removed and the POT/PO project header was normalized to `Responsivas`.

---

## [1.4.9] — 2026-07-27

### Added

- **GitHub version status in General settings** — Added installed/latest version badges, a permanent button to open the GitHub releases page, and clear status messages for update available, up to date, or GitHub check unavailable. The release check remains cached for 6 hours.
- **Localization for version checker UI** — Added translations for all new version-status labels/messages and compiled `.mo` catalogs for every bundled locale.

### Security / Hardening

- Enforced per-object visibility and entity access checks for computers, printers, phones, monitors, and peripherals before including them in generated documents; the same builder is used by downloads and email attachments.
- Centralized safe template rendering: configurable template text is normalized, stripped of arbitrary HTML, escaped, and only the supported bold/italic/underline markup is reintroduced. Legacy formatting tags remain compatible.
- Hardened the GitHub release checker with HTTP status validation, response-size limits, stable-release/version validation, stale-cache fallback, atomic cache writes, and cache storage under the GLPI plugin files directory.
- Uploaded PNG and JPEG logos are now decoded and re-encoded before persistence instead of storing uploaded PNG bytes directly.
- Restricted the logo resource endpoint to configuration administrators and changed preview failures to log technical details instead of displaying exception messages.

### Fixed

- **Phone PDF — useful-life clause without invoice ignored text styles** — The configurable `pho_vida_util_sin` template was inserted directly into `{clausula_vida_util}` without passing through `responsivasApplyTemplate()`. As a result, formatting markers such as `**bold**`, `*italic*`, and `__underline__` were introduced only after the outer phone template had already processed its formatting and therefore appeared unstyled in the generated PDF. The no-invoice useful-life clause now uses the same template-processing path as the with-invoice clause, including variable replacement and inline formatting conversion.

---

## [1.4.8] — 2026-05-23

### Fixed

- **Logo upload — JPEG failure falls through to success** — When `imagecreatefromjpeg()` failed, execution continued past the error block into `chmod()`, "Logo updated successfully." message, and `$logo_uploaded = true`. Introduced `$imageWritten` flag so success path only runs when file was actually written.
- **Logo upload — redundant mime re-validation removed** — Non-JPEG branch re-checked MIME via `getimagesize()` after `finfo` already validated it, and used `return false` (skipping `Html::redirect`) on failure. Removed dead double-check; `move_uploaded_file` now runs directly since MIME is already confirmed valid.

---

## [1.4.7] — 2026-05-22

### Fixed

- **Accessibility — `\\\<label>` without associated control** — Labels for actual form fields (`timezone`, `watermark_text`, `watermark_opacity`, `company_name`, `currency`, `email_subject`, `email_body`, `email_footer`, font-size inputs in PC/Printer/Phone tabs, template editors, and footer fields) now carry matching `for` / `id` pairs. Section headings and labels adjacent to raw GLPI widgets or read-only display inputs (font display, logo preview, witness/representative dropdowns) converted to `\\\<div class="form-label">` since they have no controllable input target. Affects config page and user tab.

---

## [1.4.6] — 2026-05-20

### Changed

- **Twig templating — config form** — `inc/config.class.php` (1 598 lines of inline `echo` HTML) replaced with a standalone `Twig\Environment` rendering 6 tab templates under `templates/config/`. PHP file reduced to \\\~230 lines of POST handlers and data prep.
- **Twig templating — user tab** — `inc/user.class.php` `showTab()` and `emailButton()` (\\\~170 lines of inline HTML) replaced with `templates/user/tab.html.twig`. Private `button()` and `emailButton()` methods removed.
- **Twig templating — partials** — Five reusable HTML helpers (`responsivasFormatToolbar`, `responsivasRibbonSubHeader`, `responsivasTemplateEditor`, `responsivasVariableHints`, `responsivasFooterFields`) converted to Twig partials in `templates/partials/`. PHP wrappers now call `render()` instead of echoing HTML.
- **Twig bootstrap** — New `inc/twig.class.php` provides a singleton `PluginResponsivasTwig::env()` backed by `Twig\Loader\FilesystemLoader` rooted at `templates/`. Cache written to `GLPI_CACHE_DIR/responsivas_twig`. Uses Twig bundled in GLPI vendor — no extra dependency.
- **`front/config.form.php` simplified** — CSS/JS moved into `templates/config/page.html.twig`; entry-point file reduced to 6 lines.
- **Delete-logo modal fixed** — Modal moved inside the main `\\\<form>` so the submit button correctly triggers a POST (was outside the form in previous versions).
- **XSS surface reduced** — All dynamic values in converted templates are auto-escaped by Twig. Manual `htmlspecialchars()` calls removed from converted code paths.

---

## [1.4.5] — 2026-05-07

### Changed

- **Updated plugin web directory retrieval** — Replaced `Plugin::getWebDir('responsivas')` with `PLUGINS_WEB_DIR . '/responsivas'` for better GLPI 11/12 compatibility.
- **Replace deprecated `Html::cleanInputText()`** — Use `cleanerEscape()` for better GLPI 11/12 and PHP compatibility.
- **Replace deprecated `finfo_open()` and `finfo_close()`** — Use the `finfo` class (OOP style) for better GLPI 11/12 and PHP compatibility.
- **Replace deprecated `imagedestroy()`** — Use `unset()` for better GLPI 11/12 and PHP compatibility.
- **Replace removed `Html::displayRightError()`** — Throw `\Glpi\Exception\Http\AccessDeniedHttpException` instead; compatible with GLPI 11/12.

### Fixed

- **Preview upload logo** — Not showed in configuration page`on new logo upload.

## [1.4.4] — 2026-05-03

### Security - OWASP

- **A01 — `delete_logo` missing permission check** — added `Session::haveRight('config', UPDATE)` guard; unauthorized callers get GLPI's standard rights error instead of silently deleting the file.

- **A01 — PDF direct download bypasses per-user authorization** — `front/computer.php`, `front/phone.php`, and `front/printer.php` checked only the global `user.READ` right, not whether the caller can view the target user. Added `$user->getFromDB()` + `$user->canView()` check matching the existing pattern in `send_mail.php`.

- **A05 — Exception messages exposed to end users in `send_mail.php`** — raw `$e->getMessage()` (which can contain mail server hostnames, internal paths, or DB errors) was shown directly in the UI. Both catch blocks now show a generic translated message; the real exception is logged via `Toolbox::logError()` to the GLPI error log.

- **A09 — No audit trail on direct PDF downloads** — `front/computer.php`, `front/phone.php`, and `front/printer.php` now call `Log::history()` on successful PDF generation, recording the download in GLPI's standard item history for the target user.

---

## [1.4.3] — 2026-05-02

### Changed

- **(BREAKING CHANGE) Phone PDF used user profile mobile instead of assigned phone line** — `buildPhonePdf()` was sourcing `{linea}` from `$user->fields['mobile']` (the user's personal mobile number). Now queries GLPI's `Item_Line` / `Line` ORM to find the phone line actually linked to the phone asset (`caller_num`, falling back to `name`). If no line is linked the build fails with a clear error naming the phone.
- **Stale `.mo` binaries for es_MX, fr_FR, it_IT** — `.po` files had been updated after the last compile, so translated strings (including the PDF attachment string) were not applied at runtime. All four locale `.mo` files recompiled.

### Added

- **Validation: phone must have a linked line before PDF is generated** — a pre-validation loop now runs before any PDF object is created. If a phone asset has no `Item_Line` record it throws `RuntimeException` with the phone name, consistent with the existing price-validation pattern.
- **New error string** — `'Phone "%s" has no phone line linked.'` added to all 4 locales (`es_MX`, `fr_FR`, `de_DE`, `it_IT`) and `.mo` files recompiled.

---

## [1.4.2] — 2026-04-21

### Fixed

- **Missing schema fields caused undefined defaults on fresh install** — `pc_show_comodato_sigs`, `pri_show_comodato_sigs`, `watermark_text`, `watermark_opacity`, `pdf_compression`, and `pdf_protection` were saved and read by the plugin but never declared in `plugin_responsivas_getSchemaFields()`. Fresh installations would have no default values for these fields until the admin manually saved the config form. All six are now registered in the schema with `migrate=keep`.
- **`pri_font_size` and `pho_font_size` not clamped on save** — printer and phone font sizes were stored raw from POST (`(int)$_POST[...]`) with no bounds check. A value of `0` would crash TCPDF on the next PDF generation. Now clamped to `6–72 pt` matching the existing computer font size guard.
- **`lbl()` static cache frozen on early call** — the shared label cache used `static $cache = null` keyed to nothing. If called before GLPI loaded the user's locale (e.g. from a background job or early hook), all PDF labels (CLAUSES, LENDER, BORROWER, WITNESS, table headers) would freeze as English for the entire request. Cache now keyed on `$_SESSION['glpilanguage']`.
- **Hardcoded Spanish "Fuente usada" in Computer tab** — the font-name display field in the Computers settings tab used a hardcoded Spanish label. Now uses `__('Font used', 'responsivas')` matching the identical label already translated in the Printers and Phones tabs.
- **Hardcoded Spanish "Dimensiones:" on logo display** — the logo dimensions line in the General tab used the hardcoded Spanish word. Now uses the existing translatable string `__('Preview dimensions: ', 'responsivas')`.
- **`plugin_responsivas_check()` wrong function name for GLPI 11** — GLPI 11 calls `plugin_{name}_check_prerequisites()` to verify install requirements. The plugin defined `plugin_responsivas_check()` which GLPI silently ignores, meaning PHP version and TCPDF checks were never executed. Renamed to `plugin_responsivas_check_prerequisites()`.
- **Redundant `method_exists($mailer, 'getEmail')` guard in `send_mail.php`** — `$mailer->getEmail()` was already called unconditionally two lines earlier; if the method didn't exist, PHP would have thrown before reaching the guard. Removed the dead check and simplified the sender assignment to call `$email->from(...)` directly.
- **Dead `{condicion}` variable in phone demo PDF** — `buildDemoPdf()` defined `'{condicion}' => $demo_state` in `$pho_vars` but no template references `{condicion}` (templates use `{estado}`). Removed.
- **`user.class.php` missing `declare(strict_types=1)`** — all other PHP files in the plugin declare strict types; `user.class.php` was the only exception.

### Changed

- **`responsivasFooterFields()` now calls `responsivasFormatToolbar()`** — the three-button Bold/Italic/Underline toolbar HTML was duplicated inline inside `responsivasFooterFields()` despite the dedicated `responsivasFormatToolbar()` function existing. Footer fields now call the shared function.

### Locales

- All 4 `.mo` binaries recompiled (`es_MX`, `fr_FR`, `de_DE`, `it_IT`).
- Total: **250 strings** per locale. No new strings added.

---

## [1.4.1] — 2026-04-16

### Fixed

- **Extra blank line below employee number in signature block** — `$employee_line` was built with a trailing `\\\<br>` that leaked into the signature cell. The `\\\<br>` separator is now added conditionally only when the employee line is non-empty, in PC, printer, and phone documents.
- **Preview PDF title missing "Preview" prefix when user has real assets** — `buildPreview` was calling `buildComputerPdf` (title: `"Responsiva Computadora - Name"`) instead of overriding it. Title is now updated to `"Vista Previa - Responsiva Computadora - Name"` after building, consistent with the printer and phone previews.
- **Dead markdown processing in `responsivasRenderTemplate`** — `**bold**`, `*italic*`, and `__underline__` markers were processed a second time inside the template renderer, but `responsivasApplyTemplate` already converts them to `\\\<span>` tags before `renderTemplate` runs, making the regex unreachable. Removed the dead code.
- **Silent swallowing of unexpected errors in `buildPreview`** — the try/catch around real-asset PDF builds caught all `Throwable`, hiding DB failures and PHP errors. Now catches only `RuntimeException` (the expected errors from build methods) and lets other exceptions propagate.
- **Open redirect via unvalidated `HTTP_REFERER` in `responsivasErrorAndBack`** — referer is now validated against `$CFG_GLPI['url_base']`; if it does not start with the configured base URL, the redirect falls back to `root_doc`.
- **Dead `$creator` variable in three build methods** — `$creator = self::getCreator()` was assigned but never used in `buildComputerPdf`, `buildPrinterPdf`, and `buildPhonePdf`. Removed.

---

## [1.4.0] — 2026-04-16

### Added

- **Lender/borrower dual-signature block on computer and printer documents** — new toggle per document type (`Show lender/borrower signatures`) in the Computers and Printers configuration tabs. When enabled, the single borrower signature line is replaced with a two-column table showing `LENDER` (legal representative configured in General settings) and `BORROWER` (assigned user). Disabled by default; enabling requires the legal representative to be configured.

### Fixed

- **Signature blocks splitting across pages** — lender/borrower and witness signature tables now use TCPDF's `nobr="true"` attribute so they are never broken mid-page. Signatures that previously appeared split between the bottom of one page and the top of the next now stay together.
- **Paragraphs splitting mid-page** — body text paragraphs generated by the template renderer (`responsivasRenderTemplate`) now use `\\\<table nobr="true">` wrappers instead of bare `\\\<p>` tags. TCPDF respects `nobr` on tables, preventing short paragraphs from being cut at the page boundary.
- **Intro paragraph splitting** — the introduction paragraph in computer and printer documents was rendered as a plain `\\\<p>` tag and could be split across pages. Now uses a `nobr` table wrapper for consistent behavior.

---

## [1.3.3] — 2026-04-10

### Changed

- **English locale files removed** — `en_US.po`, `en_US.mo`, `en_GB.po`, and `en_GB.mo` removed from the locales directory. Since English is the base language (msgid strings), these files were redundant. GLPI's gettext fallback automatically uses the English msgid when no translation exists.
- **Hardcoded Spanish strings in config form replaced with translatable English** — all UI strings in `config.class.php` and `helpers.php` that were hardcoded in Spanish are now wrapped with `__('string', 'responsivas')` in English. This includes: section headers, footer field labels, font size labels, button tooltips (Bold, Italic, Underline), help texts, and JavaScript comments.

### Added

- **22 new translatable strings** for configuration form UI elements, fully translated in all non-English locales (`es_MX`, `fr_FR`, `de_DE`, `it_IT`).

### Fixed

- **Config form UI now respects user locale** — previously, some labels and tooltips in the configuration form were hardcoded in Spanish and would not translate even for users with English, French, German, or Italian locales. All strings are now properly translatable.

### Removed

- `locales/en_US.po` / `locales/en_US.mo`
- `locales/en_GB.po` / `locales/en_GB.mo`
- References to English locales from `plugin.xml` and `README.md` (both EN and ES sections)

### Locales

- **4 active locales**: `es_MX`, `fr_FR`, `de_DE`, `it_IT` (English is the base language, no `.po` files needed).
- Total: **233 strings** per locale.
- All locales fully translated (0 empty msgstr).

---

## [1.3.2] — 2026-04-06

### Fixed

- **Full i18n audit — all strings now translated in all locales** — comprehensive audit across all PHP files and all 6 locales. Fixed: (1) `_n()` plural form had Spanish hardcoded as second argument; (2) `hook.php` Event::log message was hardcoded Spanish with no `__()` call; (3) `fr_FR` and `de_DE` had singular PDF-count string untranslated (msgstr === msgid); (4) two orphan strings removed from POT (`Available variables`, `Send all responsibility documents to the user email`). Result: `es_MX`, `fr_FR`, `de_DE`, `it_IT` all at 0 empty translations (211 strings each).
- **Hardcoded Spanish labels in PDF documents** — all table headers (`Brand`, `Model`, `Serial`, `Processor`, `Speed`, `RAM`, `OS`, `Storage`, `Type`, `Condition`, `Comments`, `Device`, `Serial / Asset`), signature labels (`LENDER`, `BORROWER`, `WITNESS`, `CLAUSES`), fallback values (`Not specified`, `No comments`, `N/A`, `In use`), and the employee number prefix (`Employee No.:`) were hardcoded in Spanish inside `pdfbuilder.class.php`. All moved to the translation system via a shared `lbl()` method and `__()` calls. Any language now gets fully translated PDF content.

### Added

- **Italian locale (it_IT)** — new `it_IT.po` / `it_IT.mo` with PDF labels translated. Other UI strings are present as empty msgstr (standard practice; gettext falls back to English msgid). Registered in `plugin.xml`.

### Changed

- **Plugin display name localized** — the name `Responsivas` was hardcoded in the tab, configuration page title, and all locale files. Now fully translated: `Responsibility Documents` (en_US/en_GB), `Documents de responsabilité` (fr_FR), `Verantwortungsdokumente` (de_DE), `Documenti di responsabilità` (it_IT), `Responsivas` (es_MX unchanged). The plugin identifier key remains `responsivas`.
- **Version removed from .po/.pot headers** — `Project-Id-Version` now reads `Responsivas` without a version number, following gettext convention (the version belongs in the changelog, not in locale file headers).

### Locales

- Added Italian (`it_IT`) — fully translated (212/212 strings).
- Added 19 new strings for PDF table and signature labels.
- **All non-English locales now have 0 empty translations** (`es_MX`, `fr_FR`, `de_DE`, `it_IT` fully translated).
- Total: **211 strings** per locale × 6 locales. All non-English locales fully translated (0 empty).

---

## [1.3.1] — 2026-04-03

### Added

- **Selective document sending** — the "Send by email" modal now shows a checkbox for each asset type the user has assigned (Computers, Printers, Phones). Each checkbox displays the asset count and is checked by default. The user can uncheck any type to exclude it from the email. Attempting to confirm with no type selected shows an inline warning without closing the modal. Backwards-compatible: direct POST calls without type fields still send all available documents.

### Locales

- Added 3 new strings for the type-selection UI.
- Total: **193 strings** per locale.

---

## [1.3.0] — 2026-03-23

### Changed

- **English as base language** — the plugin now uses English as the fallback language for all translatable strings. Previously, Spanish (es_MX) was the base: any user without a supported locale would see Spanish. Now users with unsupported locales see English, which is the standard GLPI plugin convention.
- All 191 msgid strings in PHP source files changed from Spanish to English.
- **POT rebuilt** from scratch with English msgids.
- **es_MX** locale updated to full Spanish translations for all 191 strings (no functional change for Spanish users).
- **en_US / en_GB** locale files updated — msgstr left empty (gettext falls back to the English msgid automatically).
- **fr_FR / de_DE** translations remapped to the new English msgids; no content loss.
- **License updated to GPL v3+** — aligns with GLPI 11 which is distributed under GPL v3. All license references updated in `setup.php`, `plugin.xml`, `README.md`, and `LICENSE` file replaced with the full GPL v3 text.

### Fixed

- **PHP minimum version corrected to 8.2** — GLPI 11 requires PHP 8.2; the plugin incorrectly declared `minphpversion = 8.1`. Updated in `setup.php` and all locale error strings.
- **Syntax errors from apostrophes in string literals** — six PHP source strings containing unescaped apostrophes (`'`) inside single-quoted `__()` calls caused fatal parse errors. All occurrences replaced with apostrophe-free equivalents.

### Locales

- Base language: **English** (msgid = English text)
- Total: **191 strings** per locale

---

## [1.2.7] — 2026-03-22

### Fixed

- **Font size bounds** — `pc_font_size`, `pri_font_size` and `pho_font_size` are now clamped to `6–72 pt` on save. Previously a value of `0` could be stored and passed to TCPDF, causing a crash or blank PDF on the next generation.
- **Watermark text length** — enforced server-side 40-character limit with `mb_substr()`. The HTML `maxlength=40` attribute was the only guard before; a crafted POST could bypass it and overflow the watermark drawing area in TCPDF.
- **Timezone validation** — the timezone value is now validated against `DateTimeZone::listIdentifiers()` before being saved. An invalid value now falls back to `America/Hermosillo` instead of being stored and causing silent date errors on every document.
- **IDOR on send_mail.php** — added `$user->canView()` check after `getFromDB()`. GLPI evaluates entity-level permissions in `canView()`, preventing an authenticated technician from triggering a PDF send for a user in an entity they do not have access to.

---

## [1.2.6] — 2026-03-17

### Added

- **PDF preview with watermark** — each asset type tab (Computadoras, Impresoras, Teléfonos) has a "Vista previa" button at the bottom. Generates a full PDF using the current saved templates. If the logged-in admin has real assets of that type they are used; otherwise realistic demo data is substituted (Dell Latitude 5540 / HP LaserJet Pro M404n / Samsung Galaxy A54 5G). A diagonal "VISTA PREVIA" watermark appears on every page at 25% opacity. The demo uses real configured witnesses, representative, entity location, and a real GLPI state name; only asset-specific fields are demo values.
- **Compression and protection toggles** — two new switches in the "Opciones de la responsiva" card (General tab): **Comprimir PDF** and **Proteger PDF** (restrict copy/edit). Both active by default. Changes apply to all generated PDFs via the shared `makePdf()` factory.
- **Watermark customization** — two new fields below the compression/protection toggles: **Texto de marca de agua** (the diagonal text shown on previews, defaults to "VISTA PREVIA") and **Opacidad de marca de agua** (5–100%, defaults to 25%). Both values are stored in config and applied via `makePdf()` to all preview PDFs.
- **Editable useful-life clauses** — two new template editors at the bottom of the Teléfonos tab: **Cláusula de vida útil (con factura)** (used when the phone has an invoice and supplier; supports `{fecha_compra}`, `{factura}`, `{proveedor}`) and **Cláusula de vida útil (sin factura)** (used when no invoice data exists). Both pre-filled on install/update via `setup.php` with `migrate=keep`; never overwritten if customised.

### Changed

- **Shared PDF factory `makePdf()`** — all PDF creation (real and preview) now goes through a single private method. `SetTitle`, `SetSubject`, `SetKeywords`, `SetPDFVersion`, `SetProtection`, `SetCompression`, margins, fonts — all configured in one place.
- **Shared render methods** — `renderPcPage()`, `renderPriPage()`, `renderPhoPage()` hold the single source of HTML for each document type. Real builds and preview demo both call them; a layout change in any render method applies to both automatically.
- **Plugin title** — removed the word "plugin" from the configuration page heading. Now reads **"Configuración de Responsivas"** (es_MX), **"Responsivas Settings"** (en_US/en_GB), **"Configuration de Responsivas"** (fr_FR), **"Responsivas Einstellungen"** (de_DE).

### Locales

- Added 4 new strings: `Comprimir PDF`, `Comprimir el archivo PDF generado`, `Proteger PDF`, `Restringir copia y edición del PDF`.
- Updated title string across all 5 locales.
- Added 4 strings for watermark customization fields.
- Added 4 strings for editable useful-life clause editors.
- Total: **188 strings** per locale.

---

## [1.2.5] — 2026-03-13

### Added

- **Italic and underline formatting** — introduced `*cursiva*` (italic) and `__subrayado__` (underline) syntax alongside the existing `**negrita**`. Rendering applies in PDFs, PDF footer corner fields, and email body/footer. All three formats can be combined and nested (e.g. `*__**texto**__*`). Evaluation order is always `**` → `*` → `__` to avoid capture conflicts.
- **Format toolbar (B / I / U)** — toggle buttons appear above every editable text field in the configuration: email body/footer, all document template fields (title, intro, body, clauses), and all four PDF footer corner fields. Clicking a button wraps selected text with the appropriate markers, or inserts a placeholder. Clicking again on already-marked text removes the markers (toggle).
- **Clickable variable hints** — the hint panel now shows `**negrita**`, `*cursiva*`, `__subrayado__` inline and a "click to insert" instruction. All `{variable}` tags are clickable and insert at the cursor position in the last focused field.
- **Friendly sender name in outgoing mail** — `send_mail.php` reads `from_email_name` / `from_email` from `$CFG_GLPI` (falling back to `admin_email_name` / `admin_email`) and sets it via `new Symfony\Component\Mime\Address($fromEmail, $fromName)`, matching how GLPI native notifications work. Applies to both real and test sends.
- **en_GB locale** — added `en_GB.po` and `en_GB.mo` (170 strings). British English is now a fully supported locale alongside `es_MX`, `en_US`, `fr_FR`, `de_DE`. Registered in `plugin.xml`.

### Fixed

- **Dark theme: read-only font inputs** — replaced `disabled` with `readonly` + `bg-body text-body` Bootstrap classes so the active theme applies correctly.
- **Dark theme: hardcoded border colors** — replaced with `var(--tblr-border-color)` for theme-aware rendering.
- **Dark theme: helper text contrast** — `.form-text` now uses `var(--bs-secondary-color, var(--bs-body-color))` at 80% opacity.
- **Email formatting not applied** — all three format markers now render correctly through the shared `responsivasApplyTemplate()` helper.
- **Email subject `null` on real send** — fixed `TypeError` from Symfony Mailer.
- **Format button toggling backwards** — replaced with proper toggle detection that strips markers when already present.
- **PDF footer corner fields rendered as plain text** — replaced with `writeHTMLCell()` and a new private `fmtCell()` method.
- **PDF footer row Y-coordinate desync** — fixed by capturing `$y1 = $this->GetY()` once before writing both cells.
- **RFC 2822 sender address error** — fixed to use `new Symfony\Component\Mime\Address()`.
- **XSS in email HTML** — variable values now HTML-escaped before substitution.
- **i18n: four new strings missing from locales** — added to all five locale files and recompiled.

### Changed

- **Merged `send_test_mail.php` into `send_mail.php`** via hidden `mode=test` POST field.
- **Email rendering unified** through `responsivasApplyTemplate()` with inline CSS styles.
- **Format toolbar: `data-wrap` + event delegation** — single delegated listener replaces inline `onclick` handlers.

### Locales

- Added `en_GB` (170 strings). Total: **170 strings** per locale.

---

## [1.2.4] — 2026-03-08

### Fixed

- **Badge spacing in mobile dropdown** — tab name returns plain `Responsivas \\\<badge>` string.
- **`setup.php` default logo path** — corrected `pics/logo.png` → `logo.png`.
- **`pluginDir()` no longer throws** — falls back to `dirname(__DIR__)` instead of throwing.
- **CRLF line endings** — converted to LF in affected files.
- **Missing `responsivas` i18n domain** — all `__()` and `_n()` calls now include the plugin domain.

### Changed

- **`getCounts()` GLPI-compliant queries** — replaced `$DB->query()` with `$DB->request()`.
- **PDF button loading feedback** — spinner via `data-resp-pdf-btn` attribute and delegated JS listener.
- **Syntax errors fixed** in `user.class.php` and `helpers.php`.
- **Removed debug mode banner** from `config.class.php`.

### Added

- **Italic and underline formatting** in PDFs and email.
- **Format toolbar for email fields**.
- **Friendly sender name in outgoing mail**.
- **Clickable variable tags in configuration**.

### Locales

- Total: **167 strings** across es_MX, en_US, fr_FR, de_DE.

---

## [1.2.3] — 2026-03-07

### Added

- **Plugin icon for GLPI Marketplace** — `logo.png` (128×128 px) at plugin root.

### Changed

- `responsivas.xml` updated to version `1.2.3`.
- **README consolidated** — merged English and Spanish into single file.
- **File structure section added to README**.
- **`misc/` directory removed**.

---

## [1.2.2] — 2025-03-07

### Added

- **Template validation before PDF generation** — `validateTemplates()` called at start of every build method.
- **Schema-versioned configuration system** — `plugin_responsivas_getSchemaFields()` with `type`, `since`, `group`, `migrate` per field.

### Changed

- `plugin_responsivas_getDefaults()` is now a thin wrapper over the schema.
- Install and update delegate entirely to `migrateConfig()`.

### Locales

- Total: **166 strings** across es_MX, en_US, fr_FR, de_DE.

---

## [1.2.1] — 2025-03-07

### Fixed

- **CSRF token conflict after test email** — test button is now an independent `\\\<form>` with its own token.
- **Nested form bug** — main config form now properly closed before test email form.
- **`send_test_mail.php` syntax error** on line 72.
- **`config.class.php` syntax error** on line 944.

### Changed

- Test email result shown as GLPI flash message after redirect.

---

## [1.2.0] — 2025-03-06

### Fixed

- **Bold text not rendering in PDFs** — switched to `**text**` Markdown-style syntax processed at render time. All default templates updated.
- **Plugin uninstall did not clean the database** — `hook.php` now runs `$DB->delete('glpi_configs', ...)` on uninstall.
- **Install kept old incompatible templates** — schema migration now force-resets template fields on `template_version` mismatch.

### Added

- Bold support in email body and footer fields.

---

## [1.1.0] — 2025-03-04

### Added

- CSRF protection on all POST endpoints.
- Proper file validation on logo upload.

### Changed

- Config UI redesigned to match GLPI 11 visual standards (Bootstrap 5 tabs, cards, icons).
- Variable hints layout changed to vertical list with icons.

---

## [1.0.0] — 2025-02-20

### Added

- Initial release.
- PDF generation for computers, printers, and phones.
- Email delivery via GLPI native `GLPIMailer`.
- Fully customizable templates stored in `glpi_configs`.
- QR codes on PDFs linking to the asset in GLPI.
- Legal witness and representative configuration.
- Auto-generated useful life clause for phone contracts.
- Asset summary table with brand, model, serial, asset tag, condition, specs.
- Footer with left/right text and document reference code.
- Multi-language support: Spanish (Mexico), English, French, German.
- Logo upload for PDF header.
- Font size configuration per asset type.
- Employee number display toggle.
- QR code display toggle.

---
