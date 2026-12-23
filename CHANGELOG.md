# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.2.8 — 2026-12-23

### Changed

- Clarify the German inspector labels and use consistent British English spelling.

## 1.2.7 — 2026-12-19

### Added

- `LICENSE` with the unmodified GNU GPL v2 text. The package was always GPL-2.0-or-later but shipped no licence file; the README's Licence section links it and names the copyright holder.

## 1.2.6 — 2026-12-05

### Changed

- nr-llm has no upper limit at all (`^0.34 || ^0.35 || ^0.41.3 || >=0.51.1`; 1.2.5 stopped below 2.0). Composer installs every later nr-llm, a 2.x included, without a release of this extension; no code changed. Tested up to 0.55.2.
- CI and `runTests.sh -s ci` validate with `composer validate --strict --no-check-all`: the check for loose constraints is off because the open nr-llm constraint is intended, every other warning still fails.

## 1.2.5 — 2026-12-05

### Changed

- nr-llm has no upper limit below 2.0 any more (`^0.34 || ^0.35 || ^0.41.3 || >=0.51.1 <2.0`), so a new nr-llm release no longer waits for a release of this extension. The price: a later nr-llm that changes something the extension uses is installed without Composer objecting. Tested up to 0.55.2; no code changes were needed. The nr-llm classes this extension uses, the `tx_nrllm_skill` table and nr-llm's backend module, route and icon are unchanged from 0.51.1 to 0.55.2. PHPStan, the unit tests and the functional tests pass against nr-llm 0.55.2 on TYPO3 14.3.12; the unit and functional tests also against 0.52.1, 0.53.0 and 0.54.0.
- Test the nr_llm 0.55 line on PHP 8.4 and 8.5 in the functional CI matrix.

## 1.2.4 — 2026-11-20

### Changed

- Allow nr-llm 0.51.1 (with nr-vault 1.10) alongside the previously supported releases; no code changes were needed.
- Test the nr_llm 0.51 line on PHP 8.4 and 8.5 in the functional CI matrix.
- List every supported nr-llm line in the README and the installation guide.

## 1.2.3 — 2026-10-24

### Changed

- Refresh compatible Composer development tools and dependency audit coverage.
- Test the current nr_llm 0.41 line alongside the retained 0.34 and 0.35 lines.
- Add one local test entry point with explicit PHP-version validation and the existing quality checks.
- Pin current CI action releases and patched MariaDB images; require PHP 8.4 and 8.5 checks.
- Make the coding-standard CI check read-only; keep the explicit fixer available.

## [1.2.2] - 2026-10-23

### Changed

- Allow nr-llm 0.41.3 alongside the previously supported releases.

## [1.2.0] - 2026-09-23

### Added

- The Skills Inspector module is a native TYPO3 v14 module: automatic reload
  and bookmark buttons, a link to nr_llm's skill management, filters per
  review level with counts, colour-coded level, license and SkillSpector
  badges, findings with location, evidence and what to check, an empty state
  and a confirmation modal before hiding a skill.
- Post/redirect/get for "Check all skills" and hide/unhide, so a reload never
  repeats a scan or a state change; the scan form announces its progress to
  screen readers and ignores repeated clicks.
- Every module label in XLIFF, English and German, including plural forms
  (ICU); module labels use the v14 `skillspector.modules.inspector`
  translation domain. German translations for the TCA labels.
- Functional tests for the module: listing, level filter, scan, hide and the
  administrator lock.

### Changed

- PHP 8.4 idioms: readonly service classes, typed class constants,
  `#[\Override]` on the command, first-class callables and `new` without
  parentheses; the controller registers through `#[AsController]`.
- `symfony/process` and `symfony/yaml` constrained to `^7.4` as TYPO3 itself
  requires; development dependencies raised to PHPUnit 13.3,
  testing-framework 9.7, PHPStan 2.2, phpstan-typo3 3.1.
- The CI workflow runs PHP 8.5 as a required leg and the functional
  suite on PHP 8.4 and 8.5.
- The package has its own repository,
  [github.com/dirnbauer/typo3-skillspector](https://github.com/dirnbauer/typo3-skillspector)
  (history carried over from the webconsulting TYPO3 lab, where it was a
  Composer path repository), so the CI workflow runs for real;
  `composer.json` gained `homepage`, `support` and `keywords`, and the
  install instructions add the VCS repository.

### Fixed

- `.gitignore` rules are anchored: the unanchored `public/` also matched
  `Resources/Public/` on case-insensitive file systems, so new public assets
  were silently ignored.
- An undeclared license no longer shows "unknown" next to the "undeclared"
  badge.

### Removed

- `Resources/Private/Language/locallang_mod.xlf` (replaced by
  `Modules/inspector.xlf`).

## [1.1.0] - 2026-09-19

Behaviour-preserving restructuring. The stored report JSON, the persisted
`tx_skillspector_check_level` values, the backend module and the command output
are unchanged; the internals that produced them are typed instead of stringly.

### Added

- `Severity`, `LicenseStatus` and `ScanStatus` enums. A severity is now compared with `Severity::max()` — the single operation anything ever performed on one — instead of two private rank tables and `'none'` sentinels scattered over three classes.
- `ExtensionSettings`: the extension configuration read once, typed, with the defaults and the ten-second timeout floor in one place. It is a service built by a factory, so the scanner and the notifier take settings rather than an `ExtensionConfiguration` they each unwrap in a `try`/`catch` of their own.
- Unit tests for the severity ordering, for every settings default and clamp, and for `AdvisoryNotifier`, which had none: a clean run sends nothing, configured recipients are split/trimmed/validated, and the mail leaves its sender to TYPO3.

### Changed

- `SkillCheckReport` derives `level` and `severityCounts` once, in its constructor, and exposes them as properties. They were methods that re-walked the findings on every call — `scanAll()` alone called `level()` three times per skill.
- `SkillspectorScanner::scan()` decides the LLM question once (`$withLlm`) instead of spreading `--no-llm`, the environment and the timeout floor over a nested if/else, and the binary lookup moved into its own method.
- `SkillspectorReport::mapIssue()` looks issue text up through one `firstText()` helper over a declared field order, replacing two four-deep `?:` chains.
- `SkillspectorController::renderList()` builds its rows with `array_map` rather than mutating them through a reference, and the view model defaults every key uniformly instead of five ad-hoc `is_array()` ternaries.
- `SkillInspectionService` builds a `ParsedSkill` in a static mapper and dispatches its counters and messages with exhaustive `match` over `Severity`.
- `Services.yaml` excludes the `Domain` and `Support` trees wholesale instead of listing each directory's direct children.

### Removed

- `AdvisoryNotifier` no longer reads `$GLOBALS['TYPO3_CONF_VARS']['MAIL']` to build a `From:` header with a `no-reply@localhost` fallback. TYPO3's mailer already fills in the system address, and the subject already says who is writing.
- `typo3/cms-scheduler` moved from `require` to `suggest`, and the functional suite no longer loads it. Nothing in `Classes/` references the scheduler — `skillspector:check` is a plain Symfony command, and the scheduler is only one way to run it.
- `SkillCheckFinding::SEVERITY_*`, `LicenseAssessment::STATUS_*` and `SkillspectorReport::STATUS_*` class constants, superseded by the enums; the empty `extra.typo3/cms.Package.providesPackages` stanza.

### Verified

- The nr-llm 0.35 integration holds unchanged: `LlmConfigurationRepository::findDefault()`, `LlmConfiguration::getLlmModel()`, `Provider::getAdapterType()`, `getEndpointUrl()`, `getDecryptedApiKey()` and the twelve `AdapterType` values the credential mapping mirrors are all still present, and the `tx_nrllm_skill` columns this extension reads and extends are unchanged. The constraint is now `^0.34 || ^0.35`.

## [1.0.0] - 2026-09-13

First stable release. No behaviour of the checks themselves changed; this release is about making the extension releasable.

### Added

- Functional test suite: the advisory checks run through the DI container against `SKILL.md` fixtures — one clean, one shipping code without a license, one that pipes a remote script into a shell and must be flagged `danger` — plus a test that `scanAll()` persists one report per stored skill.
- `Documentation/` as a rendered TYPO3 manual — introduction, installation, configuration, usage and a developer reference covering the rule table and the subprocess.
- A CI workflow: lint, coding standards, PHPStan, unit tests on PHP 8.4 and 8.5, and functional tests against MariaDB 10.11. The extension had none.
- `CHANGELOG.md`, `.php-cs-fixer.dist.php` on `typo3/coding-standards`, and the `composer ci`, `ci:cgl`, `ci:phpstan`, `ci:tests:unit` and `ci:tests:functional` scripts.

### Changed

- Declared version is 1.0.0 (was 0.1.0-beta). The extension stays composer-only — there is no `ext_emconf.php` and none was added.
- Tests run through the TYPO3 testing framework; the functional suite defaults to SQLite so a local run needs no database server.
- PHPStan now analyses `Configuration/` and `Tests/` as well as `Classes/`, at level 8 with the TYPO3 and PHPUnit extensions and no baseline.
- README follows the shared structure and documents every extension setting, including that `skillspectorUseLlm` is the only one that sends skill content off the machine.

### Fixed

- Five PHPStan findings that the widened analysis surfaced: the process fixture read `$argv` without a guarantee that it exists, and three data providers declared untyped iterables.

### Verified

- The nr-llm 0.34 integration still holds: `LlmConfigurationRepository::findDefault()`, `Provider::getAdapterType()` and the `AdapterType` values the credential mapping mirrors are all unchanged.
