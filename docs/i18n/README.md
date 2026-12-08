# Documentation i18n — policy & locale order

**Standard language: English.** Every canonical document in this repository
(`README.md`, `docs/*.md`, release notes, changelog entries) is authored in
English. English is the source of truth: when a translated document and its
English original disagree, **the English version wins** and the translation
must be updated.

## Locale order

Translations target the world's major languages, processed strictly in this
order — **Bahasa Indonesia is locale #1** (the primary user market for
LombokClarion deployments):

| # | Locale | Directory | Status |
|---|--------|-----------|--------|
| 1 | `id` — Bahasa Indonesia | `docs/i18n/id/` | **started** (`README.md`) |
| 2 | `es` — Español | `docs/i18n/es/` | planned |
| 3 | `zh-CN` — 简体中文 | `docs/i18n/zh-CN/` | planned |
| 4 | `fr` — Français | `docs/i18n/fr/` | planned |
| 5 | `ar` — العربية (RTL) | `docs/i18n/ar/` | planned |
| 6 | `pt-BR` — Português (Brasil) | `docs/i18n/pt-BR/` | planned |
| 7 | `ru` — Русский | `docs/i18n/ru/` | planned |
| 8 | `ja` — 日本語 | `docs/i18n/ja/` | planned |
| 9 | `de` — Deutsch | `docs/i18n/de/` | planned |
| 10 | `hi` — हिन्दी | `docs/i18n/hi/` | planned |

## Rules for translated documents

1. **Structure mirrors the source**: `docs/i18n/<locale>/<SameFileName>.md`.
   No renamed or reorganised sections — a reader must be able to switch
   languages mid-document and land on the same heading.
2. **Banner on top** of every translated file:

   ```
   > 🌐 Terjemahan Bahasa Indonesia dari [../../README.md](../../README.md).
   > Dokumen kanonik adalah versi Inggris; bila keduanya berbeda, versi Inggris yang berlaku.
   > Mengikuti versi EN per: <date or changelog section the translation tracks>
   ```

3. **What stays in English**: all code blocks, CLI signatures and flags,
   class/method/function identifiers, file paths, composer package names,
   env-var names, SQL, badge/link URLs. What gets translated: prose,
   headings, table prose cells, list explanations.
4. **Technical terms** are translated once, then kept consistent (e.g. id:
   "penampung DI (DI container)", "penyedia (provider)" — pick one rendering
   per term per document and stay with it).
5. **Freshness**: when the English source changes in a way that affects a
   translated section, update the translation in the SAME change or file a
   follow-up issue labelled `i18n`. The banner line "Mengikuti versi EN per…"
   states what the translation tracks.

## Scope and roadmap

Priority order of documents to translate (driven by the DX audit: what a
first-day developer in each locale actually reads):

1. `README.md` (done for `id`)
2. `docs/DEPLOYMENT.md` — local setup + Laragon (next for `id`)
3. `docs/CLI-REFERENCE.md`
4. `docs/HOW-TO.md` (troubleshooting)
5. `docs/ARCHITECTURE-MAP.md`, `docs/PROJECT-SUMMARY.md`

CLI/runtime MESSAGES (as opposed to documents) are a separate program — the
console message catalogue for locales (audit finding D14) uses the
`validation` package's 24-locale pattern and is tracked separately; document
i18n and CLI message i18n do not block each other.
