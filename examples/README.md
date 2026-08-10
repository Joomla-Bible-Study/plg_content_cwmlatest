# Ready-to-paste pages

Article bodies for christianwebministries.org. Every version, date, requirement
and download link in them is a `{cwmlatest}` tag, so once created these pages
never need editing for a release again.

Paste the **body** of each file (everything after the opening comment) into the
article editor in **Code / Source** view, not the WYSIWYG pane — the tags must
survive as literal text.

## scripture-links-page.html

| Field | Value |
|---|---|
| Title | CWM Scripture Links |
| Alias | `scripture-links` |
| URL | `/scripture-links.html` |
| Category | same category as Proclaim Home |
| Meta description | Turn Bible references in your Joomla articles into linked, looked-up passages — inline links, tooltips, full text or popups. Free, GPL, for Joomla 5 and 6. |
| Reads ARS category | 5 (CWM Scripture package) |

## scripture-library-page.html

| Field | Value |
|---|---|
| Title | CWM Scripture Library |
| Alias | `scripture-library` |
| URL | `/scripture-library.html` |
| Category | same category as Proclaim Home |
| Meta description | The shared Bible engine behind CWM's Joomla extensions: reference parsing, passage retrieval, caching and translation management. |
| Reads ARS category | 6 (CWM Scripture Library) |

The library page links to `/scripture-links.html` and `/proclaim-home.html`, so
create Scripture Links first if you want that link live immediately.

## After creating each one

1. View the page logged out and confirm no `{cwmlatest` text survives.
2. Check the version shown matches what `/downloads/proclaim.html` reports.

If a value comes out blank, put `{cwmlatest debug}` in an unpublished article —
it prints what the plugin resolved, including the environment titles behind the
PHP and Joomla figures.

## Menu placement

Both are product pages and belong beside Proclaim Home rather than under it —
the library is shared by Proclaim, Scripture Links and Living Word, so filing it
beneath any one of them misdescribes what it is.
