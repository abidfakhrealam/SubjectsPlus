# Institutional-dependency inventory

Scanner: `php tools/institution-audit.php` (exit 1 on findings; run by `tests/unit/InstitutionAuditTest`).
It looks for institution names, codes, domains and non-placeholder e-mail addresses in the core
(institution packs in `plugins/`, bundled third-party code and history are excluded).
Baseline: hundreds of matches (University of Miami chrome and links, JGU identifiers). 4.8.0: **0**.

| Item | Purpose | Classification | Where it is now |
|---|---|---|---|
| UM header/footer types `um`, `um-new`, `chc`, `med`, `jekyll-site-*` | UM site chrome around guides | Institution theme | `plugins/university-of-miami/templates/` |
| UM CSS (`um.css`, `um-med.css`, `um-print.css`), print icons | UM look | Institution theme | pack `assets/` |
| `RichterLibrary\SearchBox`, `um-searchbox.html` | UM catalogue/website search | Institution integration | pack `lib/`, namespace `SubjectsPlus\Institution\Miami` |
| `RichterLibrary\CatalogMigrator` | LibGuides import: UM proxy + Primo rewriting | Reusable mechanism + UM rules | Core: `Import\LinkRewriter` (no-op default); UM rules in the pack |
| `getHeadshotUM()`, UM logo hash | "logo = no photo" rule | Institution rule | `staff.headshot` filter in the pack |
| `$institution_code == "um"` profile URLs | UM pretty URLs | Institution rule | `staff.profile_url` filter in the pack |
| OAI publisher "University of Miami Libraries" | metadata | Bug (hard-coded) | Core uses the configured name |
| Staff map UM coordinates | default map centre | Bug (hard-coded) | Neutral default |
| Primo scopes (UM branches), "uSearch" labels | catalogue box defaults | Configuration | Neutral defaults in config-default.php |
| `ArticlesPlus.html` (UM Primo form) | unused static view | Institution template | pack `templates/ArticlesPlus-um.html` |
| Hot-linked miami.edu images in SP-Lux CSS | decoration | Privacy defect | Removed |
| JGU file/function/class/flag/JS names | development history of the 4.7.2-jgu builds | Naming | Neutral names + compatibility layer (`lib/SubjectsPlus/compat.php`) |
| "Global Library · Research Services", "JGU Modern" | public labels | Institution branding | Institution Settings (library name); theme names neutral |
| INR default currency | money custom fields | Regional default | `$sp_default_currency` |
| Hindi translation (`assets/locale/hi`) | example public translation | Reusable | Kept (language packs are generic) |
| RemoteXs / MyLOFT / OpenAthens / EZproxy access providers | off-campus access types | Reusable | Kept (provider-neutral list) |
| `jgu_schema_migration` table name | migration history | Compatibility | Kept on purpose |
