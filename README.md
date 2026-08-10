# plg_content_cwmlatest

Replaces `{cwmlatest}` tags in Joomla articles with the current release details, read **live from this site's own ARS tables**.

Runs on **christianwebministries.org** (the download server), not on Proclaim sites — the same deployment pattern as `plg_system_cwmarsmigrate`.

## Why

`proclaim-home.html` said **v10.2.2** while the update stream served **10.5.7** — a minor and five patches behind. Nobody forgot in the careless sense. The page simply had no relationship to the release, so keeping the two in step was an act of memory repeated forever, and memory is the part that fails.

The version already exists on this server: publishing a release is what writes it. A page that reads the same rows ARS publishes cannot fall behind them, and there is no release step to remember.

## Install

Extensions → Install → Upload Package File → `plg_content_cwmlatest.zip`, then enable **Content - CWM Latest Release**.

Two settings:

| Setting | Meaning |
|---|---|
| **Default ARS category** | Used when a tag does not name one. `1` is the Proclaim package. |
| **Fallback text** | Printed when a value cannot be resolved. Leave empty to print nothing. Whatever you set should read acceptably mid-sentence. |

## Verify before any page depends on it

Put this in an **unpublished** article and preview it:

```
{cwmlatest debug}
```

It prints exactly what the plugin resolved — version, date, download URL, and the environment titles behind the PHP and Joomla figures. Confirm those look right *before* switching the home page prose over.

This matters most for `php` and `joomla`: both are derived from ARS **environment titles** (`PHP 8.3`, `Joomla 5`, …), taking the lowest version found. If the environments on this server are titled differently, those two tags return the fallback and the rest still work.

## Tags

| Tag | Output |
|---|---|
| `{cwmlatest}` | `10.5.7` — the version; the bare tag is the common case |
| `{cwmlatest version}` | same as above, written out |
| `{cwmlatest date}` | `10 August 2026` |
| `{cwmlatest date format=Y-m-d}` | `2026-08-10` — any PHP date format |
| `{cwmlatest php}` | `8.3+` |
| `{cwmlatest joomla}` | `5+` |
| `{cwmlatest download}` | direct URL to the release file |
| `{cwmlatest size}` | `4.6 MB` |
| `{cwmlatest debug}` | everything resolved, for checking |

Any tag takes `category=N` to point at a different product:

```
Scripture Links {cwmlatest version category=5} · library {cwmlatest version category=6}
```

Known category ids on this server: **1** Proclaim package · **5** CWM Scripture package · **6** CWM Scripture Library.

## Rewriting the home page

The sentence that goes stale:

> The current stable release is **v10.2.2**, fully compatible with Joomla 5.1+ / 6.0 and PHP 8.3+

becomes:

> The current stable release is **v{cwmlatest}**, released {cwmlatest date}, compatible with Joomla {cwmlatest joomla} and PHP {cwmlatest php}

Written once. Correct after every release, including releases cut by someone else, from another machine, at 2am.

## Behaviour when something is wrong

Every failure path returns the fallback — never an exception, never a half-rendered sentence. A database briefly unreachable, a renumbered category, a product with no published stable release: the page still serves.

Releases are filtered to **published** and **stable**, so a beta or RC never becomes the number a visitor reads.

## Tests

```bash
php tests/run.php
```

22 assertions over the parts that do not need Joomla or a database — version selection, environment parsing, and the tag syntax. The database side has to be confirmed against the live site with `{cwmlatest debug}`.

The version comparison is worth knowing about: releases are sorted in **PHP with `version_compare`, never in SQL**. `ORDER BY version DESC` is a string sort, which ranks `9.2.8` above `10.5.7` — and the 9.x releases are still published here, so that is not a hypothetical.
