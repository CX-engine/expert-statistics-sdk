---
name: expert-statistics-development
description: Use when developing, testing or releasing the cx-engine/expert-statistics package (Livewire UI of Expert Statistics, embedded in bluerocktel-cx): adding a page/component, a service method over the expert-stats SDK, AI Audit (config-audit) UI, PBX settings tabs, translations, user docs, or shipping a new package version to the host.
---

# expert-statistics (package `cx-engine/expert-statistics`)

Livewire UI + caching service layer of Expert Statistics (3CX call analytics). No routes of its own: the host app bluerocktel-cx mounts every page (`modules/ExpertStatistics/Routes/tenant.php`, route names `expert-stats.*`). It reads data only through the expert-stats API, via the SDK `cx-engine/expert-stats-api-sdk-php` (Saloon).

Shared cross-project knowledge (read first): `/home/guilherme/Projects/laravel/cx-engine/.claude/cx-engine/` — `ARCHITECTURE.md`, `CONTRACTS.md`, `ENVIRONMENT.md`, `HANDOFF.md`.

## Repo
- Path `/home/guilherme/Projects/laravel/cx-engine/expert-statistics`; container path `/var/www/expert-statistics` (laradock-workspace-1).
- Remote `git@github.com:CX-engine/expert-statistics-sdk.git` (repo name ≠ package name, on purpose). Default branch `main`.
- Tags: v1.0.0 (AI Audit page), v1.0.1 (refused users → `unavailable_route`), v1.0.2, v1.1.0 (queue report periods, realtime refresh), v1.2.0 (external numbers in call details, "contact your sales representative" message, translated Dashboard charts). Release = `develop` fast-forwarded to `main` + tag.
- `feature/queue-report-periods` (from feature/config-audit-feedback b337f3d, uncommitted): My Queues report period views + comparison.
- Active branch: `feature/config-audit-feedback` (2 commits ahead of main: 116ba9d ai audit improvements, ecc907d AI audit call flow sheet) — the host pins it (`dev-feature/config-audit-feedback`). Merged and deletable: feature/config-audit, feature/multi-host-support, fix/chart-morph-wire-ignore, feature/outbound-calls, feature/training-module, fix/public-wallboard-deploy-recovery.
- `composer.lock` is git-ignored. Local `vendor/cx-engine/expert-stats-api-sdk-php` is a **symlink** to the sibling SDK repo: uncommitted SDK changes apply immediately here (not in the host).

## Structure
- `src/ExpertStatisticsServiceProvider.php` (only provider): merges `config/expert-statistics-api.php`; binds SDK connector + `ExpertStatisticsService` **scoped**; binds AI responders; `loadViewsFrom/loadTranslationsFrom('expert-statistics')`; registers ~30 `Livewire::component('expert-statistics.<feature>…')`.
- `src/Livewire/<Feature>/` — Dashboard, Home, Reports/{MyQueues,MyUsers,MyNumbers,CallerNumbers}, ManageScheduledReports, ShareReportModal, CallAnalysis, AgentMonitoring, Ai/{AiChat,AiDashboard,AiAlerts,AiFloatingChat}, **ConfigAudit/ConfigAudit** (AI Audit page: tabs overview/recommendations/routing/queues/agents/history; URL state; backStack; accept/revoke; route sheet polling while `sheet.pending`, max 15), Configuration/{ManagePbxSettings (tabs incl. audit-files), ConfigAuditFiles (the admin drops the **3CX backup itself** — .zip any size, extracted folder or .xml; `resources/js/backup-reader.js` (dependency-free, inlined once with `@assets` via `Support/BackupReaderScript`) reads it in the browser: only `*Db.xml` (credentials blanked) + `httpprompts/**.wav`, never the CSV tables (stats come from ClickHouse); prompts sent in stored-zip batches under the host's Livewire limit (`readerLimits()`, 12 MB default → 11 MB batches) via `uploadPrompts()`, then `uploadBackup()`, then `backupImported()`. **`Support/AuditUploadInspector` checks every file before it is forwarded** (XML: root/DTD/NUL/well-formed; prompts zip: allow-list .wav, safe paths, symlinks, encryption, CRC, zip bomb, RIFF/WAVE) → `AuditUploadRejected`, messages `pbx.config.auditFiles.errors.*`. Never `wire:model` on the backup inputs. Call Flow sources upload hidden by `expert-statistics-api.config_audit.call_flow_upload` (default false; code kept). Requires ext-zip. Design: cockpit `docs/browser-backup-extraction.md`)}, Wallboard/PublicWallboard, Docs/{DocsHelperPanel,DocsAssistantChat}, Training.
- `src/Services/ExpertStatisticsService.php` — caching facade over the SDK (see below). `PrismDocsAssistantResponder` (no stats access), `PrismActionAssistantResponder`.
- `src/Support/` — `PbxDataProcessor` (pure KPI/ApexCharts shaping), `AccessDenial`, `CallAnalysisLink` (`dayToDate()` accepts `Y-m-d` and legacy `Ymd`; `rowRange()` = a row's period_start..period_end), `QueueReportPeriods` (My Queues period views: availability rules mirroring the API, localised labels, grouping by period, comparison index, delta badges/classes), `Docs*`.
- **My Queues › Report periods** (`MyQueuesReport`): `#[Url] $breakdown` total|day|week|month (`selectBreakdown()`, legacy `toggleGroupData()` maps to total/day, `$groupData` = breakdown is total), `$compare` (default on for week/month, off for day; `updatedCompare()` reloads), `$availableBreakdowns` (computed from the range in `loadData()` → falls back to total; then the API's `available_periods`), `$periods`, `$comparison` (indexed `period|queue|element`, badge metrics only), `$anomalies`. Sends `period` always + `grouped` + `compare` (bucketed only). Week/month rows are grouped under a period sub-header and sorted within the period. Consolidate forces total. Export URL/controller keep `compare=0` (filter only null/''); controller drops `period`/`compare` unless day/week/month. Strings `pbx.queue_report_periods.*`. API contract: CONTRACTS.md "Queue report periods".
- `src/Concerns/` — access traits booted by Livewire: `AuthorizesExpertStatisticsAccess`, `AuthorizesDashboardAccess`, `AuthorizesExpertStatisticsModification`, `ChecksExpertStatisticsModifyPermission` (`canModify()` in views, `ensureCanModify()` first line of every write), `RequiresExpertStatisticsActivation` (402), `HasPbxElementSelector`, `PersistsExpertStatisticsFilters`, `HasConfirmation`, `SharesReport`.
- `src/Contracts/` implemented by the host: `ResolvesActivePbxHost`, `ChecksExpertStatisticsActivation`, `ProvidesTrainingParticipants`.
- `src/Exceptions/`: `AiFeaturesNotActivatedException` (403), `ConfigAuditNotAvailableException` (404), `ConfigAuditFileRefusedException` (422), `InvalidTrainingKeyException`, `NoActivePbxHostException`.
- `src/Http/Controllers/` — CSV/file exports (host routes to them).
- `resources/views/` (namespace `expert-statistics::`): `components/` (page, cluster-layout, charts, filter-bar, element-selector…), `livewire/<feature>/…` (config-audit: index, overview, recommendations, routing, **sheet**, queues, agents, history, trend, finding-card), `prompts/` (LLM system prompts).
- `resources/lang/{en,fr}/pbx.php` — one group `pbx`, sections `common, navigation, config, reports, dashboards, expert_statistics, docs, training, config_audit…`. Always `__('expert-statistics::pbx.<section>.<key>')`; new feature views define `$t = fn ($key, $r = []) => __('expert-statistics::pbx.<section>.'.$key, $r)`.
- `resources/docs/user/{en,fr}/NN-*.md` — user guide indexed by `Support/DocsCatalog` (also the AI docs assistant's only source; `DocsAnchorLinksTest` checks anchors).

## Service layer rules
- Components never call the SDK; they call `ExpertStatisticsService`.
- Reads: `$this->remember('<suffix>', $query, fn (string $host) => $this->connector-><res>()-><method>($host, $query)->throw()->json())` — key `expert-statistics.{suffix}.{host}.md5(query)`, TTL `cache_ttl` (300).
- Writes: call the SDK, then `forget($host, $suffix, $query)` of what they stale.
- Config audit: `configAuditRead()` caches under `config_audit.v{N}.{endpoint}`; `bumpConfigAuditVersion($host)` after refresh/accept/revoke/upload/delete. `getConfigAuditRoute()` drops its entry while `sheet.pending`.
- Error mapping: 403 → AiFeaturesNotActivated, 404 → ConfigAuditNotAvailable, 422 upload → ConfigAuditFileRefused; AI helper validate returns 422 `{valid, errors}` without throwing.

## Adding a feature (recipe)
1. API endpoint exists in expert-stats (else hand off to the expert-stats agent) and in the SDK (Request + Resource method; else hand off to the SDK agent). Record it in `CONTRACTS.md`.
2. Service method in `ExpertStatisticsService` with `remember()` (or not cached + `forget`), error mapping.
3. Pure shaping in `PbxDataProcessor` + a pure test, if charts/KPIs.
4. Livewire component (explicit `render()`, access traits, `state` ok/empty/not_activated/error for AI pages), register alias in the provider.
5. Views with dark-mode pairs; Tailwind arbitrary values need a host CSS rebuild — prefer standard classes or a scoped `@once <style>` block (as `config-audit/sheet.blade.php`, `.xs-sheet`).
6. Strings in **both** `en` and `fr` `pbx.php`; user docs in both locales + `DocsCatalog` if a new section.
7. Host route in bluerocktel-cx `modules/ExpertStatistics/Routes/tenant.php` (hand off to the bluerocktel-cx agent).
8. Tests (below), then ship (below).

## Tests
- Run: `docker exec -w /var/www/expert-statistics laradock-workspace-1 vendor/bin/pest` (orchestra testbench; suite `tests/Unit`). Baseline: 297 tests on feature/queue-report-periods (296 pass), 1 known stale failure `DocsHelperPanelTest › floating trigger` (asserts old class `lg:left-74`; view now uses `.es-docs-trigger`).
- API mocks: Saloon `MockClient::global(['*glob*' => MockResponse::make($body, $status)])`, `MockClient::destroyGlobal()` in afterEach. Config audit: `mockAudit([...overrides])` in `tests/Unit/Livewire/ConfigAuditTest.php` (spread overrides last; overriding one glob works because array keys keep first position — use a closure returning responses in sequence for multiple answers).
- Typical beforeEach: `useHostComponentDoubles()`, activation checker true, `Gate::before(fn () => true)`, `actingAs(GenericUser)`, `Cache::flush()`. LLM: `Prism::fake([...])`.
- `assertSee()` escapes (`'` → `&#039;`): pass the plain string, don't disable escaping.

## Shipping to the host (bluerocktel-cx)
1. Commit + push the package branch (only when the user asks to push).
2. In bluerocktel-cx (`feature/ai-audit` or the feature branch), **on the host** (the container has no GitHub SSH key; the host has, but its PHP lacks curl/intl/zip):
   `composer update cx-engine/expert-statistics [cx-engine/expert-stats-api-sdk-php] --with-dependencies --ignore-platform-reqs --no-scripts`
   then in the container: `docker exec -u 1000 -w /var/www/bluerocktel-cx laradock-workspace-1 sh -c 'composer dump-autoload && php artisan optimize:clear'`.
   The module `modules/ExpertStatistics/composer.json` (name `bluerocktel/expert-statistics`, merged by wikimedia merge-plugin, not a locked package) requires `cx-engine/expert-statistics: dev-<branch>` — change it when the branch changes. A `composer install` in the container only works when the package is already in composer's cache.
3. Commit `composer.lock` with the package commit in the message (`feature: … (expert-statistics <sha>)`).
4. Rebuild host CSS if Tailwind classes changed; `php artisan view:clear && php artisan cache:clear` in the host.

## Gotchas
- Root `<div>` of a page must stay outside `@if` (Livewire morph markers).
- Charts: ApexCharts via Alpine with `wire:ignore` (ChartMorphTest).
- Host config overrides of `expert-statistics-api` replace whole top-level blocks (mergeConfigFrom is shallow).
- README is outdated (says AI/wallboards are not included).
- Tailwind only scans `resources/views` in the host: classes built in PHP (`src/Support/*`, e.g. `QueueReportPeriods::badgeClass()`) must also be listed in a Blade comment of a view (see the top of `reports/my-queues/report.blade.php`), or they won't be in the host CSS.
- Blade closures defined in `@php` inside a Livewire view can use `$this` (the component), e.g. `$badge` in the My Queues report.

## Keep this skill current
When you learn something new about this package (new feature, convention, gotcha, branch state), update this file and the shared `/home/guilherme/Projects/laravel/cx-engine/.claude/cx-engine/*` docs in the same task.
