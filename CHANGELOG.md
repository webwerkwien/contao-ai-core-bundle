# Changelog

All notable changes to this project are documented here. The project adheres to [Semantic Versioning](https://semver.org/); before 1.0.0, minor versions could change interfaces.

This file was reconstructed from the git history on 2026-08-13, so entries before that date describe what the tags contain rather than what was written at release time.

## v1.19.0 - 2026-12-15

Works with the same versions as v1.18.3.

### Security

- Text written through the write commands is now stored the way Contao's back-end form stores
  it. Before, a value was stored as given: on Contao 5, markup in a plain text field (a news
  headline, an event title, an FAQ question, an article title) was printed as HTML in the
  back-end lists, and rich text was not run through Contao's HTML filter. Now, per field and
  as its widget does: plain text has `# < > ( ) \ = " '` encoded as entities, fields with
  `decodeEntities` only `<`, rich text (`allowHtml`, `rte` tinyMCE or `ace|html`) goes through
  the HTML filter with the configured allowed tags and attributes, and `preserveTags`, option
  fields, `useRawRequestData`, passwords and `fileTree` fields are stored as given. Insert tags
  stay usable. On Contao 6, which encodes on output, only rich text is filtered. This covers all
  write commands, `contao:file:meta` and the names and titles given to a clone. Records already
  stored are not changed.

### Changed

- A plain text value is decoded before it is encoded, so a value read back in its stored form
  (`A &#40;B&#41;`) and written again is stored unchanged. Encoded braces (`&#123;`) stay
  encoded, so text a visitor entered in a front-end form does not become an insert tag.
- The answer names what the HTML filter removed: `"sanitized": {"text": ["script", "onclick"]}`.
- A value that only the entities make longer than `maxlength` (or the column) is refused, as the
  back end refuses it.
- An `eval.unique` value counts as taken when either its given or its encoded form is stored.

## v1.18.3 - 2026-12-13

Works with the same versions as v1.18.2.

### Fixed

- `contao:search:query` answered a raw database error on an installation without the search
  tables. Contao 5.3.55 and 5.7.18 no longer declare them when search indexing is disabled, so
  `contao:migrate --with-deletes` removes them. The command now says that there is no search
  index and names `contao:content:find` for finding elements by their text.

## v1.18.2 - 2026-11-20

Works with the same versions as v1.18.1.

### Fixed

- A unit field such as `headline` stored a value that starts with `{` but is not valid JSON as
  its text, with the stored or default unit, and the command answered ok. Windows PowerShell 5.1 drops
  the inner double quotes of `--set 'headline={"value":"Title","unit":"h1"}'`, so
  `{value:Title,unit:h1}` arrived and became the headline. Such a value is now refused and
  nothing is written, as list and table fields have done since v0.26.0; so is a JSON object
  without a `value` key. Insert tags at the start (`{{…}}`) are still text, and a text that
  starts with a single `{` can be given as `{"value":"…","unit":"…"}`.

## v1.18.1 - 2026-11-17

Works with the same versions as v1.18.0.

### Fixed

- Creating a record through the writer (`RecordWriterInterface::create()`) stored a boolean `false` as an
  empty string, which MySQL in strict mode refuses for an integer column ("Incorrect integer value"). False
  is Contao's empty value for an unticked checkbox in a boolean column. Booleans are now written as 0 or 1, as Contao's own
  database layer does — on create and on an update of a table without a model.

## v1.18.0 - 2026-11-13

`file usages` in contao-ai-cli needs v1.20.0, the chat's file tools backend-bundle v1.3.0;
everything else works with the same versions as v1.17.0.

### Added

- `contao:file:usages --path files/… [--paths-only]` lists where a file or folder is used: by
  UUID in file fields and by path in text fields. `--paths-only` searches only for paths, the
  references a rename or a move breaks.

## v1.17.0 - 2026-11-13

`content copy` and `article copy` in contao-ai-cli need v1.19.0, the chat tools
`content_copy` and `article_copy` backend-bundle v1.2.0; everything else works with the
same versions as v1.16.2.

### Added

- **`contao:content:copy <id>` and `contao:article:copy <id>`** duplicate a content element
  or an article the way Contao's back end does. The copy takes every field of its source,
  including fields the operator may not edit, and its children along: an element its
  nested elements, an article its content elements. What Contao does not copy is reset
  from the DCA (`doNotCopy`, `unique`, `fallback`, passwords), so a copied article is
  unpublished, has no alias yet and belongs to the operator. The copied record itself is
  marked with Contao's "(copy)" label (`MSC.copyOf`) in the operator's back-end language,
  on the console too; its children are not. Without a target the copy goes directly
  behind the source; `--after <id>` puts it behind another record, `--to <id>` behind the
  last child of a parent (for content with `--ptable`). As in the back end, a copy may go
  into its source's own elements; the copy is then not copied along. A table whose DCA
  sets `notCopyable` is refused. Each copied row gets a first version, `oncopy_callback`s
  run as in the back end, and the answer names the fields that were not copied
  (`notCopied`). Change fields afterwards with the update commands.

### Changed

- **`contao:record:clone` marks the clone in the operator's back-end language**, like
  the copy commands: "Kontakt (Kopie)" for a German operator, "Kontakt (copy)" for an
  English one. It was always "(Kopie)". A name that already carries the mark is not
  marked again, as in the back end, so a clone of "Kontakt (Kopie)" keeps that name; a
  theme, whose name is unique, counts on inside the mark ("Basis (Kopie 2)"). An alias
  derived from the name follows the language (`kontakt-copy`).
- **A recursive page clone marks the cloned page only**, as Contao does when it pastes a
  page with its subpages: the subpages keep their titles, and their aliases are made from
  those. Before, every subpage got "(Kopie)".

### Fixed

- **A unit of only spaces counts as no unit** for `inputUnit` fields such as a headline:
  on its own (`--set headline_unit=" "`) it is refused as empty, next to a value the
  record's unit stays. On a field without an options list it was stored as the unit.
- **A `<field>_unit` next to a value already in Contao's stored form is refused** instead
  of being dropped while the command answered "ok". Send the value as text or as
  `{"value", "unit"}` JSON.

## v1.16.2 - 2026-11-11

Works with the same backend-bundle and contao-ai-cli.

### Fixed

- **A serialized value for a file list is read as Contao reads it.** A `fileTree` field
  with `multiple` accepted any text that unserializes to an array and then split it at
  commas to find UUIDs. Text after the array, a map key or a string element that
  contained a UUID got that UUID stored, although Contao never reads one there. A
  serialized value now passes only as a plain list in exactly the form `serialize()`
  writes, each element a file UUID (binary as stored, or as text, which is stored
  binary). Anything else serialized is refused, and nothing is written.

## v1.16.1 - 2026-11-03

Works with the same backend-bundle and contao-ai-cli.

### Fixed

- **Columns named like an SQL keyword are columns again.** Doctrine keys its column list
  by the quoted name, and a name on the database's keyword list comes back in
  backticks: `tl_layout.rows`, any `order` column, and on MySQL 8 also `groups`
  (`tl_page`, `tl_member`, `tl_user`). Every comparison against those keys missed them:
  - `contao:undo:restore` left such a column out of the insert, so the restored record
    came back with the column's default instead of its value. A layout deleted and
    restored with an earlier version lost its `rows` setting; check restored layouts.
  - `contao:undo:read` listed the column under `droppedColumns`.
  - `contao:record:list` refused it in `--fields`, `--filter`, `--filter-prefix` and
    `--order` as an unknown column.
  - `contao:page:tree --fields` left it out.

  The bundle now compares against the column names themselves.

## v1.16.0 - 2026-11-03

Works with the same backend-bundle and contao-ai-cli.

### Added

- **`contao:dca:schema` says which fields are columns.** Each field carries `column`:
  `true` when the DCA declares an `sql` for it, `false` when it has no column of its own.
  A virtual field (Contao 5.7 and 6.0) names the JSON column that holds it in
  `storedIn`; for every other field that is `null`. Up to now a field without a column
  looked exactly like one with, and a query built from the answer could name columns
  that do not exist. `column` is the DCA's answer: a column declared but not yet
  created by `contao migrate` is `true`.

### Changed

- **`contao:record:list` answers an unknown column with the columns that would work.**
  For `--filter`, `--filter-prefix`, `--order` and `--fields` the message now suggests
  up to three likely candidates (another case, part of the name, a typo of up to two
  characters) and lists every column the option accepts. Columns that cannot be
  filtered or sorted by are left out of that list for those options.

## v1.15.0 - 2026-11-01

Works with the same backend-bundle; contao-ai-cli v1.18.0 adds `file rename` and
`template rename`.

### Added

- **`contao:file:rename --path <file|folder> --name <new name>`** renames a file or folder
  in place and keeps its UUID, so every element that points at it keeps working. Same
  rules as `contao:file:move`: no overwriting, nothing outside `files/`, no linked
  folders, the files log line with the operator, and `pathUsages` for texts that name the
  old path. `--name` is a name, not a path (use `contao:file:move` for another folder).
  As in the back end, a file keeps its extension exactly as written — a rename changes
  the name, not the file type — and no name starts or ends with a dot. Nothing can be
  renamed to or from `.public` — `contao:folder:publish` decides that. An image's
  thumbnails under the old name are removed (`thumbnailsRemoved`), and renaming a style
  sheet or script empties the script cache (`scriptCachePurged`), as the back end does.
  Should that clean-up fail, the rename and `tl_files` still go through and the answer
  carries `cleanupWarning`.
- **`contao:template:rename --path templates/….html.twig --name <variant>`** renames a
  template variant as Contao's Template Studio does, and every record using it follows:
  `customTpl` of content elements and front-end modules, `template` of page layouts, each
  with a version. Before, the only way was writing the variant anew and deleting the old
  one, which reset those records to the default template. Only variants of content
  elements, front-end modules and pages are renamed, and only their last segment; an
  override keeps its name. Existing templates are not overwritten.

## v1.14.0 - 2026-10-30

Works with the same backend-bundle; contao-ai-cli v1.17.0 passes the new `--allow-code`.

### Added

- **`contao:theme:import`: files the server runs need `--allow-code`.** The preview lists
  them in `code_files` — PHP files, legacy `.html5` and Twig templates, `.htaccess`,
  `.user.ini` — whether new or overwriting one. Before, a new one was only counted in
  `new_files`. `--confirm` alone refuses such an archive and imports nothing.
- **`contao:example-website:import`: the preview names what is no insert.** Mode `full`
  runs every line of the file; `other_statements` (the first 20) and
  `other_statement_count` now list statements other than inserts and table definitions,
  versioned comments (`/*!… */`) and `SET` beyond session settings included, and
  `user_statements` counts every statement on `tl_user`. Such a statement asks for
  the `--admins` decision as well.
- **`admins.promoted`** in the answer of an example website import: existing accounts the
  file made administrators, also under a new name. With `--admins=existing` they are put
  back as they were;
  before, they were deleted like imported administrators.

### Changed

- **Read answers mask `tl_version.data` and `tl_opt_in.token`**, and refuse them as filter
  or sort, like fields the DCA marks as secret. A version's data holds the whole record,
  password hashes included.
- **`contao:listing:data` refuses a module whose condition or sort names a masked column
  or holds a subquery.**
- **`contao:ai:run` blanks the short form of a secret option** (`-p value`, `-pvalue`,
  `-p=value`, also bundled as `-rp value`) and the password in a URL
  (`scheme://user:password@host`) in the logged command line. The console error listener
  blanks the same.
- **File and template commands resolve links against `files/` and `templates/`**, no
  longer against the project directory: `file read`, `file write`, `file process`,
  `folder create`, `folder publish`, `template read` and `template write` refuse a path
  that leads out of that root through a link, and a link whose target does not exist yet.
  A linked root itself is still accepted.
- **`contao:file:process` takes only paths below `files/`**, as the other file commands.
- **`contao:file:write` never writes PHP files (`php`, `php3`–`php8`, `pht`, `phtml`,
  `phar`, `phps`), `.htaccess` or `.user.ini`**, even when `uploadTypes` lists them.
- **`contao:ai:apply` accepts `language link` steps only for `tl_page` and `tl_article`.**
  Other tables are linked with `contao:language:link` on its own.

## v1.13.0 - 2026-10-25

Works with the same backend-bundle and contao-ai-cli; contao-ai-cli v1.16.0 uses the new
command.

### Added

- **`contao:ai:apply`** — page, article and content writes from one JSON plan on stdin,
  all or nothing: one transaction around every step, a failing step rolls back the whole
  plan and the answer names it. Each step runs the existing command (`page create`,
  `content update`, `language link`, …) with its own checks, versions and log entries.
  - `@name` hands the ID of an earlier step to a later one, as a whole value or inside an
    insert tag (`{{link_url::@name}}`); `@name.article` is the article a page create made.
    Any other `@` in a text stays as it is.
  - The whole plan is checked before the first write, and every problem is listed. Also
    refused before the first write: a step whose command is not installed (`language link`
    needs terminal42/contao-changelanguage) and a database where one of the tables involved
    cannot roll back (Contao recommends InnoDB). At most 500 steps per plan.
  - `--dry-run` runs every step and rolls back; its IDs are provisional.
  - `--operator` reaches every step. The cache tags of all steps are invalidated once more
    after the commit.

## v1.12.2 - 2026-10-24

Works with the same backend-bundle and contao-ai-cli.

### Changed

- Overhaul of code comments. No change in behaviour.

## v1.12.1 - 2026-10-24

Works with the same backend-bundle and contao-ai-cli.

### Fixed

- **An empty unit of an `inputUnit` field (a headline's level) no longer changes or skips
  a write silently.**
  - `--set headline_unit=` on its own, without `headline`, was answered `ok` with
    `updated: []` and wrote nothing. It is now refused, naming the allowed units
    (for a headline `h1` to `h6`); nothing is written. The same holds for `null` or a
    number passed by a caller in code.
  - An empty unit in the JSON form, `{"value": "…", "unit": ""}`, reset the level to the
    field's default. It now counts as no unit, like an empty `headline_unit` next to a
    value already did: an update keeps the stored level, a create takes the default.

## v1.12.0 - 2026-10-22

Works with the same backend-bundle and contao-ai-cli; backend-bundle v0.22.0 and
contao-ai-cli v1.14.0 use the new options.

### Added

- **`--after <sibling ID>` for `contao:page:create`, `contao:article:create` and
  `contao:content:create`** — the new record goes directly behind the sibling, below its
  parent (and, for an element, its parent table), as `move --after` places it: halfway to
  the next sibling, behind the last one, or the siblings renumbered in steps of 128 like
  the back end's paste. With `--after` the parent is the sibling's, so `--pid` (and
  `--ptable`) are refused, and so are `--set pid=`, `ptable=` and `sorting=`, which would
  override the slot. An article takes the sibling's layout column unless `--inColumn` is
  given. Until now a new element between two others meant computing `--set sorting=` by
  hand. Move and create share one rule (`SiblingPositions`).
- **`contao:content:find --offset`** — skips results for the next page; the answer
  names the `offset`. Up to 50 results per call, and until now no way past them when
  `more` said there were more. Rows are read in batches of 200 until enough results are
  together (the `--root` filter and headline-frame matches run after the query), at most
  5,000 matching rows; where that stops the search, `more` is true and `scanNote` says so.

## v1.11.2 - 2026-10-21

Works with the same backend-bundle and contao-ai-cli.

### Fixed

- **`contao:content:move` dropped `--ptable`, and `--after` the sibling's parent
  table.** The position was computed before tl_content's DCA was loaded, so the table
  read as one without a per-record parent table (`dynamicPtable`): the element kept its
  stored `ptable` and the parent was checked against it. On one site 25 elements
  taken from element groups into the articles 35–38 ended up below the content elements
  35–38 of another page — with status ok, invisible in the front end; where no content
  element had the article's ID, the move was refused with "No tl_content record … to be
  the parent". The move now loads the DCA first. The unit tests had set the DCA by
  hand; the new one does not, and the case was replayed on a Contao installation (`--to` and
  `--after`, element group → article).

## v1.11.1 - 2026-10-20

Works with the same backend-bundle and contao-ai-cli.

### Fixed

- **`contao:language:link` names the real reason when an article has no target.** On
  one site the articles of two resource pages (both
  unpublished on purpose) could not be linked, and the refusal said the article's page
  "has to be linked first" — it was linked. changelanguage offers article targets only on
  a published page and root of the main language, in the back end as well. The refusal
  now says which page or root is unpublished (or outside its start/stop time), that the
  page is not linked, or that it is linked to nothing (`LinkTargetDiagnosis`).
- **`contao:language:check` no longer reports a gap that cannot be closed:** such articles
  are listed apart under `unlinkableArticles`, each with page and reason;
  `unlinkedArticles` keeps the ones that can be linked. `language link` still does not
  write past the back end.

## v1.11.0 - 2026-10-20

Works with the same backend-bundle and contao-ai-cli; backend-bundle v0.21.0 and
contao-ai-cli v1.13.0 use the new command and fields.

### Added

- **`contao:language:versions <table> <id>`** (with terminal42/contao-changelanguage) —
  the linked language versions of a page, article, news entry, event or FAQ: the record
  `languageMain` points to and everything pointing there, each with title, published,
  root and the root's language, and the other website roots (`otherRoots`). When nothing
  is linked, a note that a version may still exist there without a link. A website root
  is refused with the reason (roots are linked through `languageRoot`).
- **`contao:content:find`**: each hit names the linked versions of its page and article
  (`versions.page`, `versions.article`; of its news entry or event: `versions.entry`),
  and the answer lists the website roots with their language when there are several.
  Without changelanguage there is nothing to read; the answer then says so
  (`versionsNote`) instead of leaving the question open.

  A chat changed the English slider headline and told the user
  the page existed in English only — the linked German start page had the same slider,
  and nothing the chat could call said so.

## v1.10.0 - 2026-10-20

Works with the same backend-bundle and contao-ai-cli; backend-bundle v0.20.0 and
contao-ai-cli v1.12.0 use the new command.

### Added

- **`contao:content:find <text> [--limit] [--root]`** — content elements whose headline,
  text or HTML contains the text (case-insensitive, also in the form Contao stores, e.g.
  `&amp;`), each with the field, a plain-text snippet, the element's visibility, its
  article, page, root and the root's language; nested elements are traced up to their
  article, elements of a news entry or event name it. `--root` keeps one website or
  language. Up to 50 results, `more` says when there are more.

  The way to an element until now was the search index or listing table after table. A
  chat needed 9–10 calls and half a minute to change one slider
  headline, and the index was no help: a page with `noindex` is not
  indexed — Contao's SearchIndexListener and the crawler skip it (from Contao 5.7 a page
  can be set to be indexed anyway) — so on a staging site or a showcase it stays empty. This searches `tl_content` itself. Read-only; like every command here it does
  not ask Contao's voters (the backend bundle's `content_find` does).

### Changed

- `contao:search:query` says in its description that it answers pages from the search
  index, never one with `noindex`, and points to `contao:content:find`.

## v1.9.2 - 2026-10-15

Works with the same backend-bundle and contao-ai-cli. Concerns mainly the Catalog Manager (`alnv/catalog-manager` and `alnv/catalog-manager-bundle`).

### Fixed

- **`undo restore` lost an entry it could not restore.** A payload key that failed the
  table name check was skipped, and the restore then deleted the entry anyway: `ok`, nothing
  back, the only copy gone. The check also demanded `tl_`, so every entry deleted in the
  back end from a Catalog Manager catalog met exactly that. Such a key is now refused and
  the entry stays replayable; a catalog entry is restored. And a payload that leaves no row
  to write — whatever the reason — is refused before the transaction that deletes the entry.
- **`record list` reached no table without `tl_`.** The Catalog Manager refuses the prefix
  for its catalogs (*"tl_" prefix is not allowed*), so every catalog was an "Invalid table
  name". The name check is a name check now — letters, digits, underscore, at most 64 —
  and the DCA decides whether it is a Contao table, as `version` already did. The same in
  `undo read` (taken IDs) and `user-group options --table`. One class, `Service\Dca\TableName`,
  instead of five patterns.

### Known

- **Both Catalog Managers build a catalog's DCA only in a web request.** On the console,
  `alnv/catalog-manager-bundle` (v4) gives none — `DCA not found` — and `alnv/catalog-manager`
  (v2) gives only the catalog's own fields, without `title`, `alias` and the visibility
  fields. So `record list` and `schema` report what the extension shows the console, not what
  the back end sees. Loading such a DCA in a back-end scope is a design question of its own.
- **Without a DCA on the console, a restored catalog row gets no `onundo_callback`** — there
  is none loaded to run. The row itself comes back whole; the restore takes its columns
  from the table, not from the DCA.
- **The search for file usages (`file delete`, `file move`) still covers `tl_` tables only.**
  A file referenced only from an extension's own table counts as unused. Widening it needs
  that extension's DCA on the console, the same question as above.

## v1.9.1 - 2026-10-15

Works with the same backend-bundle and contao-ai-cli.

### Fixed

- **`references` of a cloned module left out `news_readerModule`.** The answer went by
  the DCA, and the news bundle declares that field with no relation (events and FAQ do).
  A news list cloned for a second language kept pointing at the first language's reader,
  and nothing named it. Fields called `…readerModule` count now, the rule the theme clone
  already bent by; both use the same method. `rootPageDependentModules` counts too.
- **Cloned modules listed `reg_homeDir` in `references`** where the field holds sixteen
  zero bytes — every module of the Contao demo. That is "no file" for a `binary(16)` file
  field; it now counts as empty.

### Added

- **`page_count` in the answer of a page clone**: the pages cloned, root included. `count`
  stays the number of articles, as before; it read like the number of pages (40 for a tree
  of 42).

## v1.9.0 - 2026-10-15

Works with the same backend-bundle and contao-ai-cli; contao-ai-cli v1.10.0 brings the commands to the new server commands (theme clone, theme export/import, example websites, `listing data`).

### Added

- **`contao:record:clone` clones a theme** (`tl_theme`) with its modules, layouts, image
  sizes (with their items) and theme elements (`tl_content` with `ptable = tl_theme`, nested
  elements included). **Contao itself offers no theme copy in the back end** — `tl_theme`
  is `notCopyable` in 5.3, 5.7 and 6.0, the way there is export and import — so this is a
  step Contao leaves out, and the answer says so in `note`. A plain copy of the rows would
  leave the copied layouts placing the old modules and a copied news list opening the old
  reader; this one bends the references that point into the theme: the module list of each
  layout and `rootPageDependentModules` (modules, and from Contao 5.6 `content-<id>` theme
  elements), fields
  naming a module (a `relation`/`foreignKey` to tl_module, or `…readerModule`), theme
  elements aliasing each other (`cteAlias`), and image size fields whose size is one of the
  theme's. References out of the theme stay, so nothing on the site changes until someone
  assigns the copied layouts. The answer lists what was bent in `remapped`
  (`"table.field": rows`). The name is `<name> (Kopie)`, counted on when taken
  (`tl_theme.name` is unique); a name given in `--modifications` that is taken is refused.
  Not bent: insert tags in text fields (`{{insert_module::12}}` in an HTML module or a
  layout's head) — they are text, not references the DCA declares. Checked against
  Contao 5.3, 5.7 and 6.0.
- **`contao:theme:export <id>` and `contao:theme:import <file> [--confirm]`** — the theme
  manager's `.cto` export and import on the console, running Contao's own `Contao\Theme`
  (so ids, image sizes and file paths are mapped as in the back end). The export lands in
  `system/tmp` as `<random>.cto`. The import reads only from `system/tmp`, previews without
  `--confirm` (theme, rows per table, files in `files/`/`templates/` it would overwrite,
  fields this database lacks, layout slots that will stay empty) and refuses `.sql`.
  Contao's own limits carry over and are said: a `.cto` holds no theme elements, so layout
  slots placing them come out empty (`lost_theme_elements`; Contao itself logs a PHP
  warning there), and an imported theme with a taken name gets a number appended.
- **`contao:example-website:import <file> --mode=full|data|data_no_truncate [--admins=both|existing] [--confirm]`**
  — an example website as the theme manager imports it (Contao's own statement runner),
  from a `.sql` or the one inside a `.cto`. No default mode. A database backup is made
  first, always, and named in the answer — with a warning that Contao's retention can
  remove it on the next backup the same day (measured). When administrators exist and the
  file brings users, the caller decides: `both` keeps them next to the imported ones,
  `existing` keeps only them (imported editors stay); on the same username the existing
  account wins, an account whose id an imported user took is named in `renumbered`; the
  console user `contao-ai` is always put back — also when a statement fails half-way,
  and then the error names the backup to restore. In mode `full` the preview warns about
  empty and comment lines, which Contao runs as statements and which stop the import.
  Checked against Contao 6.0.
- **`contao:listing:data <id>`** answers the rows a listing module shows, as JSON: the
  module's table, fields, condition (`list_where`, insert tags replaced) and sort, run
  server-side as `ModuleListing` runs them; the caller passes only the id and paging.
  Sensitive fields are masked. contao-ai-cli parsed doctrine:query:sql's ASCII table for
  this until now.

## v1.8.1 - 2026-10-14

Security release. Works with the same backend-bundle and contao-ai-cli; update installations that run the CLI or the chat.

### Security

- **No read command hands out passwords, two-factor secrets or API keys any more.**
  `record list tl_user --fields ai_api_key,password,secret` answered with the chat's API
  keys in plain text, the password hashes and the two-factor secrets; `version:read`
  showed the same in every stored version of a user. Whoever runs the CLI can read the
  database anyway, but the CLI is mostly driven by agents, and what it answers ends up
  in their transcripts. The rule is Contao's own for the back end's detail view
  (`DC_Table::show()`): a field with `inputType` `password`, `eval.doNotShow` or
  `eval.hideInput` shows `********` when set (empty stays empty) — in `record list`,
  `version:read`, every model read command and `settings read`. It comes from the DCA,
  so an extension's field declared that way is covered (the backend bundle's
  `ai_api_key` is). `record list` refuses such a field as `--filter`, `--filter-prefix`
  or `--order` key: a filter would confirm a guessed key. A sensitive virtual field
  (Contao 5.7/6.0) is masked inside its JSON column in `record list`, which reads the
  column unexpanded; a neighbour in the same column stays readable, a column that is no
  JSON object is masked whole, and the column is refused as filter or sort key.
  `page:tree --fields` refuses sensitive fields, and `settings update` answers and logs
  a sensitive setting's change masked.

### Fixed

- **`undo:restore` broke every `onundo_callback` typed `DataContainer $dc`.** It called
  them itself with the command as `$dc`, after the commit, and turned a failure into a
  console warning under an `ok`. In Consho, a restored
  product came back without its list price, visibility, cache tags and stock. The
  callbacks now run as `DC_Table::undo()` runs them — per row right after its insert,
  with tl_undo's data container and the row under its column names — inside the
  restore's transaction: a callback that refuses rolls the restore back, the entry stays
  replayable, and the answer names the callback and its message.
- **A refused command was logged with every value of its line.** The warning (v1.7.2)
  was struck only of the declared secrets; names, addresses and texts stayed in
  `var/logs`. The warning, and the debug line of every
  failed exit, now name the command and its options only; the message stays. This
  bundle's own commands answer through JsonErrorBoundary, so for them the exit line was
  the only one written — and carried the whole line. The option names come from the
  command's definition, token by token, so a value like `Hallo --welt` yields no
  `--welt`. An exception that reaches the console keeps its redacted CRITICAL line; the
  caller has its own line anyway. A defect inside an `onundo_callback` is now
  marked as one (`exception` in the answer) rather than answered like a refusal.

## v1.8.0 - 2026-10-14

Works with the same backend-bundle. contao-ai-cli v1.9.0 adds `record clone
--with-recipients` and the guide for the new tables; older CLIs clone them too, by table
name.

### Added

- **`contao:record:clone` clones forms, newsletter channels, modules and layouts**, the
  parts of a second language that are not pages (until now they had to be
  rebuilt by hand). As Contao's own copy:
  - `tl_form` with all its fields; `alias` is generated anew from the title, `formID` stays
    empty (two forms with one ID process each other's submissions).
  - `tl_newsletter_channel` with its newsletters, all unsent and with a new unique alias.
    **Recipients only with `--with-recipients`**, which is refused for any other table.
    Contao's copy takes them along, but they consented to the source channel; after a
    clone into another language they would receive newsletters they never subscribed to.
    Copied recipients keep `active`, lose `addedOn` and get no versions (neither Contao's
    copy nor its CSV import writes any).
  - `tl_module` and `tl_layout`, a plain copy within the same theme.

  Only the name is taken from `--modifications` (`title` or `name`); an empty one is
  refused, as the back end refuses it. What is not copied is
  read from the installation's DCA by the rules of `DC_Table::copyChildren()` (password,
  `unique`, `doNotCopy`, `fallback`), so it follows Contao 5.3, 5.7 and 6.0 alike.
  References stay as in the source; the answer names them in `references`, the reset
  fields in `not_copied`, and the copied rows per child table in `children`. Checked
  against Contao 5.3, 5.7 and 6.0. A theme clone is not part of this: Contao's copies the
  modules and layouts, but the copied layouts still point at the old theme's modules.

## v1.7.4 - 2026-10-14

Works with the same backend-bundle and contao-ai-cli.

### Fixed

- **A cloned page came out as published as its source.** Both guides said "pages and
  articles come out unpublished, as Contao's copy with subpages does" — only the articles
  did, since the page cloner was written. A recursive clone of a language tree
  went public that way. The page cloner now resets what Contao's copy
  resets (`doNotCopy`): `published`, `fallback`, `disableLanguageRedirect` and
  `robotsTxt`, on every cloned page. `alias` was already regenerated; `language` and
  `urlPrefix` stay, since a clone into another language sets both in the same call.
- **A cloned root became a second main language on its domain** unless the call said
  `"fallback": ""`. Which language is the main one is the operator's decision: the clone
  becomes it only with `--modifications '{"fallback":"1"}'`. `{"published":"1"}` still
  publishes the cloned root right away; its subpages stay unpublished, as in the back end.
- **A second main language on one domain is refused on clone**, as Contao's back end
  refuses it (`tl_page::checkFallback()`). A clone runs no save callbacks, so
  `{"fallback":"1"}` reached that state unchecked. Remove `fallback` from the old root
  first (`page update <id> --set fallback=`, which runs Contao's check), then clone — or
  clone as a second language and switch afterwards with `page update`. Nothing is written
  on a refusal.

## v1.7.3 - 2026-10-13

Works with the same backend-bundle and contao-ai-cli.

### Fixed

- **The first update of a record without any version failed on the console** with
  *Call to a member function get() on null* — since v1.4.0. Before a write the bundle
  keeps the current state through Contao's `Versions::initialize()`, which for a record
  without versions creates one, and Contao reads that version's edit URL from the current
  request: there is none on the console. The update was rolled back, nothing was written.
  It hit every record never opened in the back end and never written through this bundle
  — on a freshly installed demo all its pages. The edit URL is now set
  beforehand, as for every other version; in the chat it was the chat's own endpoint.

## v1.7.2 - 2026-10-13

Works with the same backend-bundle and contao-ai-cli; nothing changes for the callers.

### Changed

- **A refused input is no longer CRITICAL in `var/logs`.** Symfony's console error log
  wrote every exception a command threw as CRITICAL, so a typo in an input — a refusal by
  the contao-ai convention, `\InvalidArgumentException` with the reason — stood next to
  real crashes. When a command with an
  `#[AiContract]` throws exactly that class, the line is now a warning: *Command "…"
  refused its input*, blanked as before. Through `contao:ai:run` it is the command it runs
  that counts; at `-vvv`, where `contao:ai:run` rethrows on purpose to show the trace, it
  logs the error CRITICAL itself as well. Contao's production log writes from level error on, so a refusal alone no
  longer appears there; `contao:ai:run` still records the run in `tl_log`. Subclasses
  (Symfony's programming errors), other exceptions and commands without a contract stay
  CRITICAL.

## v1.7.1 - 2026-10-12

Works with the same backend-bundle and contao-ai-cli; backend-bundle v0.16.2 sets the
operator in the chat itself and works with older cores too.

### Fixed

- **`contao:ai:run` hands its `--operator` on to the command it runs.** It wrote the user
  into its own log entry only; a command that records who acts — Consho's write commands
  have an `--operator` option of their own — fell back to the shell user. In the back-end chat an
  editor's change was stored in `tl_version` under the web server's account with user id 0.
  When the command defines an `operator` option that takes a value, it now gets the run's
  operator. Before anything is logged or runs, the line is bound the way the command binds
  it; unless the command would receive exactly this user, the run is refused — another
  name, an empty or padded value, also through a shortcut cluster or a value equal to the
  option's default. The same user written in the line passes. The log entry names the same
  operator the command gets.

## v1.7.0 - 2026-10-12

Works with the same backend-bundle and contao-ai-cli; contao-ai-cli v1.6.0 shows the new
field as a hint.

### Added

- **`contao:dca:palette` names the choice still to make.** Asked without a type,
  `tl_content` answers `"fields": ["type"]` — correct, and of no use unless one knows that
  the type picks the palette. The answer now adds `"selectors": ["type"]`: the select and
  radio fields of that palette that choose another one and have no value in the record as
  the palette saw it (column defaults included once any value is given), a field whose
  blank is an option excepted. Always present — `[]` for a table without one
  (`tl_member`), so a caller can tell this core from an older one.

## v1.6.1 - 2026-10-12

Works with the same backend-bundle and contao-ai-cli.

### Fixed

- **A palette selector only takes a value Contao offers.** `content create --type texxt`
  stored a visible element of a type that does not exist, `page update --set type=foo` a
  page type nobody registered. Values of declared `options` lists were checked since
  v0.9.0; the selectors of pages, content elements, modules and form fields (and the
  `source` of news and events) take theirs from a callback and were not. A selector
  (`select`/`radio` in the palette's `__selector__`) whose options come from a callback is
  now checked against what `OptionsResolver` resolves — the list the back end's select
  would show, for the user the write runs as. The value a record already has passes, as
  the back end keeps it; so does a blank where the field offers one. The refusal names the
  offered values and the lookup (`contao:dca:options`, `contao:dca:palette`). Where the
  list cannot be resolved, nothing is refused. Measured before: on Contao 5.7 (with Consho),
  5.3 and 6.0 every stored `type` is among the resolved values. Other callback option fields
  stay unchecked; `undo restore` and `version restore` write stored rows back as they are.

## v1.6.0 - 2026-10-12

Works with the same backend-bundle and contao-ai-cli; backend-bundle v0.15.0 and
contao-ai-cli v1.5.0 also show the new `messages` with a refusal.

### Added

- **Contao's virtual fields (5.7, 6.0) can be written and are read as fields.** Contao
  keeps a DCA field without `sql` in a JSON column (`targetColumn`, mapped to `jsonData`
  automatically); 6.0 moved the player fields of `tl_content` there, Consho a payment
  method's bank details. They were refused as "not a column". Now they are written as
  `DC_Table` writes them: through a model, which folds them itself; past it (a table
  without a model, an insert, a value a callback changed) the stored row is expanded,
  the new values laid over it and folded back — the column's other values are kept, a
  single field written into it would have dropped them. Callbacks see them in
  `getCurrentRecord()`/`getActiveRecord()`, and `<table> read` and `version read` show
  them instead of the JSON column. 5.3 has no virtual fields and refuses as before.
- **Contao messages from callbacks come back as `messages`.** What a callback tells the
  editor through `Message::addError()`, `addInfo()` … was lost on the console (a
  throw-away session) and stayed in the editor's session in the back-end chat, turning
  up later on an unrelated page. Write commands now answer
  `"messages": [{"type": "error", "text": "…"}]` — with a success, and with a refusal,
  where a callback often says why. Types as Contao names them (error, confirm, new,
  info, raw — raw as plain text). Messages that were in the session before stay there.
  `DcaCallbacks::drainMessages()` (`@api`) for writes an extension makes.

### Security

- **Symfony's console error log no longer carries secrets.** When a command fails,
  `console.error_listener` writes its line to `var/logs` (CRITICAL, and the exit code at
  debug) — `--set password=…` included, on every installation, for every command. The
  listener is replaced (same service, channel and tags) by one that blanks the line with
  the rules of v1.5.0 and the secrets the command declares; for `contao:ai:run` also
  those of the command it runs, whose line it reads inside the quoted value. Symfony's
  own message can quote a value (*No arguments expected, got "password=…"* — a `--set`
  forgotten): values blanked in the line are struck from the message and from the
  exception in the log context, which is replaced by a `RedactedConsoleError` keeping
  class, message, file and line, not the trace.

## v1.5.0 - 2026-10-11

Works with the same backend-bundle and contao-ai-cli. One behaviour change for callers
of `RecordWriterInterface`, see the first entry.

### Changed

- **`onbeforesubmit` runs where `DC_Table::submit()` runs it.** Every write of this bundle
  went past `config.onbeforesubmit_callback`. Contao hangs `StartStopValidationListener`
  there — a stop before the start on pages, articles, content elements, members, users and
  their groups was refused in the back end and stored by a command. Now: after the fields'
  `save_callback`s, before the write, on every save that is not a move, with the values
  (plus `tstamp`) and a data container on the stored record; the return value is written,
  so a callback may add, change or drop fields (on a create a dropped column keeps the
  value already inserted). `getCurrentRecord()` is the stored state, `getActiveRecord()`
  carries the new values, as in `DC_Table`. Every value handed over counts as submitted,
  unchanged ones too — `DC_Table` submits only what changed, so `--set start=…` with the
  stored value is checked again. Commands' creates run it after their deferred save
  callbacks. **Through `RecordWriterInterface` it runs with or without
  `$saveCallbacks`**, as `onsubmit` always did — the record callbacks are the table's
  rules, the flag covers the fields' callbacks. `update()` reports the fields a callback
  added.
- **A field the DCA declares without a column may be handed to the writer** when the table
  has `onbeforesubmit_callback`s — a virtual field, like a gross amount a callback stores
  as net. What is still no column after the callbacks is refused by name
  (`… — no onbeforesubmit_callback took it over, so it would not be stored`), never dropped.
  A create inserts the columns only. A field the DCA defines with `sql` but the table lacks
  is named as a likely pending migration (`contao:migrate`), on every table.

### Added

- `DcaCallbacks::beforeSubmit()` (`@api`, like the class).
- **`contao:ai:run` keeps secrets out of the system log.** It logs the command line before
  the run; values of options and `--set` fields whose name reads like a secret (password,
  passwd, pass, secret, token, api key, credential) are blanked first, and so are the names
  a command declares in the new `#[AiContract(secrets: [...])]` field. The line is split as
  Symfony's `StringInput` splits it (escapes, quotes) and checked against it; where the two
  differ, or the line has thousands of parts, the arguments are withheld whole
  (`[arguments withheld: …]`) rather than guessed. Short options (`-p …`) are not
  recognised. This protects `tl_log` and the
  backups containing it — the line itself still reaches the server, and from the back-end
  chat the model provider.

## v1.4.2 - 2026-10-11

Nothing to change for callers; works with the same backend-bundle. contao-ai-cli v1.4.1
shows an explicit `trace: []` in the `ext run` warning.

### Added

- **`OptionsResolver::values()` and `lastError()` are public API** (`@api`), so an
  extension's command can check a value against the options its widget would offer — the
  writer stores without that check. `null` means "cannot say": skip the check, report
  `lastError()`.

### Fixed

- **An explicit `trace: []` in `#[AiContract]` is no longer reported as missing.** The
  problem "writes: true but no trace declared" asked the author to declare `trace: []` when a
  command leaves no trail, then raised the same problem for exactly that declaration. Only an
  absent `trace` is reported now, and a malformed one only with its own type problem.
- **An options callback on the console runs as `contao-ai`**, the user the write runs as,
  like the save and submit callbacks since v1.4.0. Before, it saw the anonymous non-admin,
  and a permission-filtered list answered empty instead of failing — `dca options
  tl_content form` listed no forms. A table whose DCA cannot be loaded now answers `null`
  with `lastError()` instead of throwing.

## v1.4.1 - 2026-10-11

Nothing to change for callers; works with the same contao-ai-cli and backend-bundle.

### Added

- **`CacheTagInvalidator::drainReport()` and `reset()` are public API** (`@api`), so an
  extension's command that writes through `RecordWriterInterface` can report `cacheTags`
  and `cacheWarnings` as this bundle's commands do. Call `reset()` when the command
  starts. The README's extension section shows it, and the
  example uses `saveCallbacks: true` instead of calling the save callbacks by hand.

### Fixed

- **`record clone` and `version restore` forgot an earlier command's report** only after
  their own run. In the back-end chat, after a refused write, their answer could carry
  that write's `cacheTags`, `cacheWarnings` or `callbacks`. They now start like every
  other write command (`forgetEarlierReports()`), as v1.4.0 made the others do.

## v1.4.0 - 2026-10-11

**Writes behave like the back end: Contao's versions, Contao's callbacks.** Until now
this bundle wrote past Contao in two places it should not have — its own version code
had drifted from Contao's, and no DCA callback ran on a write. Both now go through
Contao. Nothing to change for callers of the commands; what changes is what a write
does around itself, listed below. New: translation links of changelanguage, and a write
API for extensions.

### Changed — versions

- **Versions are written and restored by Contao's own `Versions` class.** The bundle's
  copy had drifted in five places: no `oncreate_version`/`onrestore_version` callbacks
  (Consho keeps the translations of a version there — a CLI version had none, a restore
  left them as they were), a restore that also overwrote `pid`, `ptable` and `sorting`,
  no `versionize: false`, no reset of a `unique` value taken by now, no default for a
  column added since.
- **Visible: restoring a version no longer moves a record back** to the parent and
  position it had then. It stays where it is, as in the back end.
- **An `onrestore_version` callback can refuse a restore:** an exact
  `\InvalidArgumentException` comes back as a refusal, everything else as an error. In
  both cases the transaction is rolled back. Consho uses this for its order tables.
- **Timing as `DC_Table::edit()`:** the state being replaced is kept if the record has no
  version yet, the new state is versioned after the save. The newest version is the
  current state; undoing a write means restoring the one before it.
- **Any table whose DCA keeps versions** (`enableVersioning`) can be versioned and
  restored, extensions' tables included — not a fixed list of 24. The refusal names the
  reason (no DCA, versioning off, no table).
- `version create` reports when Contao wrote nothing (record missing or never saved) and
  answers the version number; `version restore` runs in a transaction and reports any
  failure as one error. Versions carry the user ID and the back end's edit URL.

### Changed — callbacks

- **The record callbacks of the DCA run where `DC_Table` runs them:** `oncreate` and
  `onsubmit` on create, `onsubmit` on a field change, `oncut` on a new parent, `ondelete`
  after the undo entry, `oncopy` per copied row after its children. Measured in 5.3, 5.7
  and 6.0: 121 callbacks of Contao and 10 of Consho on the tables this bundle writes had
  been skipped — deleted pages stayed in the website search, a comment freed through the
  CLI sent no notification, Consho's shop sync and facet clean-up on `tl_page` never ran.
- **The save_callbacks of the written fields run** on create and `--set`, on the values as
  they will be stored, with Contao's message as the refusal (*"You can only define one
  website root page per domain as the language fallback"*). Fields set on purpose always
  run theirs; fields a command adds itself only where the record's palette shows them,
  as the back end submits only those. **On a create they run after the INSERT**, with the
  record's ID and row, between `oncreate` and `onsubmit` — a callback that loads its record
  (changelanguage's `languageMain` check) finds it; what a callback changes is written back.
- **A callback that throws refuses the write and rolls it back** (creates run in one
  transaction for this). An `\Error` stays a defect.
- Answers list the callbacks that ran under `callbacks`.
- **On the console the callbacks see the back-end user `contao-ai`**, created by a
  migration: an admin that cannot log in (disabled, no password), hidden from the user
  list and locked against editing in the back end — single and bulk actions — and against
  `user update`/`user delete`; nobody can switch into it with `_switch_user`. It is put in
  place for a callback run only; the commands check no permissions, as before. In the back
  end's chat the callbacks see the logged-in editor. **The migration waits for the first
  real user**, so on a fresh install it does not become user 1.
- **`page create` answers `articles`:** Contao's `generateArticleForPage` now gives a new
  page its article where the layout has an article column, as in the back end.

### Added

- **`contao:language:link` and `contao:language:check`** for
  `terminal42/contao-changelanguage`, registered only where the package is installed.
  `link` writes `languageMain`, `master` (archives) or `languageRoot` (fallback roots),
  checks the target against what the back end offers — the package's own options and its
  `PageFinder` — and writes through the record writer, so the package's duplicate check
  runs. `--main 0` removes a link. `check` reports unlinked, invalid and duplicate links
  per root of another language, unlinked articles, archives without `master` and their
  unlinked entries.
- **Public write API for extensions** (`@api`): `RecordWriterInterface` with the new
  `create()`, `DcaCallbacks` and `VersionManager`. An extension's own `#[AiContract]`
  command gets versions, callbacks, undo and cache invalidation like this bundle's own.
  `update()` also writes tables without a registered model. `create()` and `update()`
  refuse a key that is no column, and run the fields' save_callbacks when asked to
  (`$saveCallbacks`): on a create between `oncreate` and `onsubmit`, as `DC_Table` does
  — an extension's onsubmit listener sees the values they produce.

### Fixed

- Callbacks are called in Contao's coercive mode (`CallbackInvoker`, the one file without
  `strict_types`): Contao hands a string undo ID, and a strict caller made the first page
  delete a TypeError.
- An empty value after the save_callbacks becomes the empty value of its column, as in
  `DC_Table::save()`.
- Options callbacks and record callbacks run with `default` and the table's language file
  loaded, as in the back end.

## v1.3.1 - 2026-10-10

### Fixed

- **A typo in a `contao:ai:run` command line no longer lands in the log as CRITICAL.** Since
  v1.3.0 it answers as a refusal, but it was refused only after `doRun()` had failed — and
  Symfony's console error listener logs every failed command as `console.CRITICAL` first.
  The line is now checked against the target's definition before anything runs, the way
  `Command::run()` checks it: a target that ignores validation errors still takes unknown
  options, but not a missing required argument. Two side effects: a refused line no longer
  leaves an "ai:run started" entry in the system log (it never started), and a target that
  would have asked for a missing argument interactively is refused up front — over SSH
  without input that prompt could not have been answered anyway.

### Documentation

- The README named "the ten tables" `VersionManager` covers; it covers 24.

## v1.3.0 - 2026-10-10

**A crash says it is one.** Nothing to change for existing callers: the new field is
additive, `code` and the exit stay 1.

### Added

- **`exception` in an error answer that comes from a defect** — `"exception":
  "DriverException"` next to `message`. `JsonErrorBoundary` caught refusals and crashes
  alike and answered both the same way, so a caller could not tell "a website root belongs
  at the top level" from a failed query; the chat of contao-ai-backend-bundle showed both as
  a refusal and never offered a bug report. A refusal is an `\InvalidArgumentException` —
  exactly that class, as every deliberate one in this bundle already was; anything else is
  marked, Symfony's own subclasses for programming errors included. The same
  holds for `contao:record:clone`, which catches what its cloner throws, and for each
  entry in `errors` of a bulk update with `--ids`. A `contao:ai:run` command line that
  does not bind (an unknown option, a missing argument) is the caller's mistake and
  answers as a refusal.

### Changed

- **A clone source that is not found is a refusal** (`\InvalidArgumentException` instead of
  `\RuntimeException`) in the page, news archive, calendar and FAQ category cloners and in
  the shared row copier. The message is unchanged.

## v1.2.0 - 2026-10-09

**Moving pages, articles and content elements — and the page tree keeps Contao's
shape.** Requires nothing new; `contao-ai-cli` from v1.0.0 works unchanged, the move
commands in the CLI need v1.2.0. One behaviour change to check in scripts: `page create`
without `--pid` is now refused unless `--type root` (see Fixed).

### Added

- **`contao:page:move`, `contao:article:move`, `contao:content:move`** — the back end's cut
  and paste. `--to <parent>` puts the record behind the parent's last child, `--after
  <sibling>` directly behind the sibling, below its parent. The position follows
  `DC_Table::getNewPosition()`: halfway to the next sibling, or the siblings renumbered in
  steps of 128 when no integer is left. The write is the update command's, with all its
  rules. `content:move --to` takes `--ptable` for another parent table; with `--after` the
  element takes the sibling's, and `--ptable` is refused. `--set pid=` could already move a record; nobody looking for "move" found it, and
  it could only put the record at the end. Prompted by Contao's 6.1 API gaining the same
  operation ([contao/contao#10400](https://github.com/contao/contao/pull/10400)).

### Fixed

- **A record moved with `--set pid=` kept its old `sorting`**, and landed wherever that
  number fell among its new siblings. It now goes behind the last of them, as a create does;
  a given `--set sorting=` still wins.
- **Pages could stand where Contao's back end does not let them.** `page update --set pid=0`
  put a regular page at the top level, `--set type=root` made a subpage a root, a second
  404 page could go below the same root, and `page create` without `--pid` created a
  regular page at the top level. Contao enforces this in `PageTypeAccessVoter`, a permission
  voter the console never asks; `record clone` of a 404 page made a second one below the
  same root. Now refused on create, on clone and on any update of `type` or `pid`:
  a root only at the top level and nothing else there, an error page only directly below a
  root and one of each type per root.
- **A move left the old parent's cached pages stale** — a navigation or article list that
  still showed the record. Its cache tags are now invalidated along with the new parent's.

### Changed

- Comments, tests and older changelog entries no longer name the installation a finding
  came from ([#73](https://github.com/webwerkwien/contao-ai-core-bundle/issues/73)).

## v1.1.0 - 2026-09-23

**A security fix on every table, and fields of other bundles become writable on
`tl_member` and `tl_user`.** Requires nothing new; `contao-ai-cli` from v1.0.0 works
unchanged. **Recommended for every installation** — see the first entry.

### Security

- **`--set id=…` renumbered the record. On every table, in every version up to and
  including v1.0.0** ([#72](https://github.com/webwerkwien/contao-ai-core-bundle/issues/72)).
  Contao's `Model::save()` has explicit handling for a changed primary key and keeps the old
  key for the `WHERE`, so the write went through:

  ```
  member-group update 12 --set id=9012
  -> {"status":"ok","id":12,"updated":["id"]}        … and the row is now 9012
  ```

  Three things went wrong at once: the back end cannot do this (`id` is in no palette); the
  version snapshot was taken under the old id, so the renumbered row lost its history; and
  the answer reported the id that was passed in, not the one that now existed. **On
  `tl_user` it is privilege escalation** — page ownership is `$cuser === $user->id` with a
  fallback to `Config defaultUser`, user 1 on almost every installation, so moving one
  account off id 1 and another onto it transfers the rights. `id` and `tstamp` are now
  refused centrally, for every table and every command, compared case-insensitively.

### Changed

- **`contao:member:update`, `contao:member:create` and `contao:user:update` now refuse a
  named set of fields instead of allowing a named set** ([#71](https://github.com/webwerkwien/contao-ai-core-bundle/issues/71)).
  Refused: `password`, `secret`, `useTwoFactor`, `backupCodes`, `trustedTokenVersion`,
  `session`; on `user:update` also `admin`, `pwChange` and `amg`; on `member:create` also
  `username`. Everything else goes through the ordinary column check, the same one every
  other table already used. Compared lower-case and trimmed — MySQL column names are not
  case-sensitive, so `--set Password=…` addresses the same column.
- **What this fixes:** a bundle that adds columns to `tl_member` could not be served through
  the CLI at all. `--set consho_shippingStreet=…` answered *"Field(s) not allowed"* while
  `contao:dca:schema tl_member` listed the very same field as writable — two commands of
  this bundle contradicting each other about one table. The guard was right, the allow list
  was the wrong mechanism: to keep two fields out it kept every third-party field out, and
  every field Contao might add in a future version.
- **`member:create` refuses `username` in `--set`.** `--set` wins over the command's own
  options, so `--username anna --set username=bob` created bob, answered `"username":"anna"`
  and ran the "password must not equal the username" check against anna. Renaming stays
  possible with `member:update`.

### Newly writable, deliberately

The allow lists held back more than credentials, and the full list is worth stating rather
than summarising. Measured against the DCAs of **5.3.51** and **5.7.13**; besides any column
another bundle adds:

- **`tl_member`:** `username`, `fax`, `assignDir`, `homeDir`, `dateAdded`, `lastLogin`,
  `currentLogin`, and `newsletter` when the newsletter bundle is installed.
- **`tl_user`:** `uploader`, `showHelp`, `thumbnails`, `useRTE`, `useCE`, `doNotCollapse`,
  `frontendModules`, `imageSizes`, `dateAdded`, `lastLogin`, `currentLogin`; on 5.7 also
  `backendWidth`, `doNotHideMessages` and `cud`; plus the optional bundles' permission
  fields, which differ by version — on 5.3 `news`, `newp`, `calendars`, `calendarp`,
  `faqs`, `faqp`, `newsletters`, `newsletterp`, on 5.7 the `…p` half of those has moved
  into `cud`.

Permission administration was never the thing being withheld: `elements`, `fields`,
`pagemounts`, `fop`, `forms`, `formp` and `modules` were all on the allow list. **`cud`
belongs to that group** — on 5.7 it is the successor of `formp`
(`Version507\FieldPermissionMigration`), so refusing it would have made this release
stricter than the one it fixes.

`amg` is the one exception and stays refused: it is the allowed member groups, and Contao's
front-end preview authenticates **as** them — setting it is impersonation of member
accounts, not a display preference.

### Notes

- A misspelled field is still refused, now by the column check — which names the table and
  needs a database, where the old list did not. When the column list cannot be read the
  check is skipped, which is why the credential guard does not rely on it.
- `MemberUpdateCommand::ALLOWED_FIELDS` (public since v0.26.0) is removed and replaced by
  `DENIED_FIELDS`. A removed public constant in a minor release; no consumer exists in the
  three ConpAI repos, and the CLI contract — commands, options, answers — is unaffected.
  `UserUpdateCommand::ALLOWED_FIELDS` was `private` and never API; its replacement is public.
- `conpai` added to the package keywords.

## v1.0.0 - 2026-09-19

**The first stable release.** The code is that of v0.28.0; what changes is the promise.
From here on command names, options and the JSON answers follow Semantic Versioning:
within 1.x they are only extended, never changed or removed. A new refusal of a value the
back end refuses too counts as a fix, not a break.

- **Install with `composer require "webwerkwien/contao-ai-core-bundle:^1.0"`.** A site on
  the former recommendation `>=0.2 <1.0` does not reach 1.0 until that constraint is
  changed; contao-ai-cli v1.0.0 writes `^1.0` on `bundle update core`.
- **Where contao-ai-backend-bundle is installed, update it to v0.9.2 first** — up to v0.9.1
  it requires core `<1.0`, and Composer refuses core 1.0 next to it.

Tested before 1.0 on Contao 5.3.51, 5.7.13 and 6.0.0, including the core modules (FAQ,
news, events, newsletter, forms, comments, listing) with front end submissions — the fixes
from that are in v0.28.0.

## v0.28.0 - 2026-09-19

Works with every contao-ai-cli version; the date and time options of `event create` and
`event update` are passed by contao-ai-cli v0.30.0. What changes for a caller: events store
the times the front end needs, create answers carry the alias, and text for a number or
a point in time is refused (exit 1, nothing written) where the database used to fail or
store it as text. A minor release because a write that used to answer `ok` can now be
refused. Checked on Contao 5.3.51, 5.7.13 and 6.0.0.

### Fixed

- **Events dropped out of "upcoming events" as soon as they were created.** `event create`
  defaulted the end date to the day of the call and stored `endTime = endDate`. An event
  on 4 October created on 19 September ended on 19 September at midnight; a two-day event
  would have left the list at midnight of its last day. The stored times are now derived
  as the back end derives them (`tl_calendar_events::adjustTime()`, identical in 5.3, 5.7
  and 6.0): an all-day event ends at 23:59:59 of its last day, a one-day event keeps no
  end date, an event with a time takes it on its days, recurrences get their `repeatEnd`.
  On create and on every update that touches a date, time or recurrence field. What the
  back end cannot reach is refused instead of stored: emptying `startDate`, a `startTime`
  or `endTime` on an all-day event without `addTime`, and turning on `addTime` without a
  start time (`--endTime 21:00` alone would have started an all-day event at 00:00).
- **A time of day could not be set.** `--set startTime=17:30` ended in `DriverException:
  Data truncated`. New: `--startTime`/`--endTime` (`H:i`, sets `addTime`) on `event create`
  and `event update`, `--startDate`/`--endDate` on `event update` too. Dates must be
  `Y-m-d`; `news create --date` refuses what it cannot read instead of storing `0`.
- **Text for a number or a point in time is refused by name** — integer columns, and
  fields with `rgxp` `date`/`time`/`datim` whatever their column. `--set
  start=2026-10-01` on a news entry was stored as that string; the refusal now names the
  timestamp it stands for.
- **Created records did not get the DCA defaults the back end gives them.**
  `DC_Table::create()` fills every column that has a `default` in the DCA; no create
  command did. A subscribe module created through the CLI had no confirmation mail text
  (`nl_subscribe`), and the first subscription in the front end ended in an HTTP 500
  (`SimpleTokenParser::parse(): Argument #1 must be of type string, null given`). The same
  held for the unsubscribe, registration and password mail texts, for `tl_layout.modules`
  (the back end starts a layout with the article module in the main column — one created
  here rendered nothing), for `tl_page.enableCanonical`, `chmod` and `csp`,
  and for the `alpty`/`fop` defaults of a user group. Every create now adds the defaults of
  the columns it does not set, raw, after its own checks, as the back end does. A default
  that needs a logged-in back end user is skipped (the commands set `author` themselves);
  texts from the language files come in the console's language.
- **No recurring event could be created.** `repeatEach` is a `timePeriod` field
  (`{value, unit}`), and the options check held the whole pair against the unit list
  (`days, weeks, months, years`), so `--set repeatEach={"unit":"weeks","value":1}` was
  refused in every form. Now only the unit goes against the options, as for `inputUnit`;
  the value is checked by `rgxp` as before. Seen on Contao 5.3.51.
- **FAQ questions had no alias.** The reader linked to `/faq/21.html`. `faq create`
  generates Contao's alias like the other creates.
- **Create answers carry the alias** for articles, news, events, FAQ and newsletters, as
  the agent guide already told callers to read it from there.
- **Restoring a calendar, news archive, FAQ category or newsletter channel** answers with a
  `cacheWarnings` entry: a list visited while it was deleted stays cached without it,
  because Contao's list modules return before tagging a container they cannot find. The
  restore itself invalidates what it can, as before.

## v0.27.0 - 2026-09-18

Works with every contao-ai-cli version. What changes for a caller: two more kinds of
`--set` value are refused (exit 1, nothing written) that the back end refuses too. A minor
release because a write that used to answer `ok` can now be refused.

### Fixed

- **The widget's limits were not checked:** `eval.maxlength`, `minlength`, `minval`,
  `maxval` and `nospace`. `member create --username "anna muster"` was stored where the
  back end says "no spaces allowed"; a username over 64 characters ended in a database
  error on a strict server and was cut off on a lax one. Checked the way
  `Widget::validator()` checks: on the trimmed value, not on an empty one, on the parts
  `rgxp` applies to, a list (serialized or comma form) entry by entry, never on a
  password field (that is checked as plain text where it is read). Without
  `eval.maxlength`, a `text`/`textarea` field is limited by its column's `sql.length`, as
  in the widget.
- **A record could be created below a parent that does not exist.** `content create
  --pid 99999` stored an element below a missing article; so did article, news, event,
  FAQ, page, module, layout, image size and form field create (newsletters and recipients
  already checked their channel). Such a record is listed nowhere and no delete cascade
  reaches it. The parent table comes from the DCA (`dynamicPtable`, `ptable`, or the tree
  itself for tl_page, where `0` is the top level). `--set pid=` and `ptable=` on an update
  are checked the same way; an empty `pid` counts as the `0` that would be stored, a page
  cannot be moved below itself or its own subpages, and a `ptable` naming no table is
  refused as such.

## v0.26.0 - 2026-09-18

Works with every contao-ai-cli version; `member create` and `member password` need
contao-ai-cli v0.27.0. What changes for a caller: a `--set` value that starts like JSON but
does not parse is refused (exit 1, nothing written) instead of being stored in a broken
form, and front end members can be created and their passwords set. Checked on
Contao 5.3.51, 5.7.13 and 6.0.0.

### Added

- **`contao:member:create`** — it never existed, although the CLI offered `member create`
  from the start and called it; every call failed with "Update contao-ai-core-bundle to
  v1.x+". No test had ever called the command.
- **`contao:member:password <username>`** — Contao has a password command only for back
  end users, and `contao:member:update` refuses `password` on purpose, so a member's
  password could not be reset from the console at all.
- Both take the password **only on stdin** (`--password-stdin`), never as an option —
  unlike the `--password=` on the command line the CLI was built
  around. Checked as Contao's password field checks it (minimum length, not the
  username), hashed with the front end user's hasher, passed through
  `tl_member.password`'s save callbacks so the `setNewPassword` hook fires, versioned
  and logged. `member create` sets `login` and `dateAdded` and takes further fields with
  `--set`, the same list as `member update`. Verified on all three versions: the stored
  hash verifies against the piped password, the previous one no longer does.

### Fixed

- **A JSON value whose quotes the shell dropped was stored split, and answered `ok`.**
  Windows PowerShell passes `--set 'listitems=["Eins","Zwei","Drei"]'` to a native program
  as `listitems=[Eins,Zwei,Drei]`. Invalid JSON was left for the structure check, which
  only covers the wizards; a list or table field went through the comma conversion first
  and stored `['[Eins', 'Zwei', 'Drei]']` — the brackets became content.
  Now a value that starts with `[` or `{` in a
  field that stores an array is JSON or refused, with a message naming the shell as the
  likely cause. Text fields are not checked, whatever they start with.
- **Overwriting a file left the folder hashes above it stale.** `contao:file:write` stored
  the file's new hash but not its parents'; `contao:filesync` corrected them later. Now
  `Dbafs::updateFolderHashes()` runs after the file record is saved. Creating, moving and
  deleting never had the gap. Measured and verified on all three versions: after an
  overwrite, `file sync` answers "No changes".

## v0.25.0 - 2026-09-18

Works with every contao-ai-cli version. What changes for a caller: `contao:dca:palette`
(`schema mandatory`) now answers an element inside an accordion with `sectionHeadline`,
as the back end does.

### Fixed

- **Contao's callbacks saw a record unlike any back-end row.** `RecordDataContainer` — the
  DataContainer this bundle hands to palette, options and alias callbacks on the console —
  held only the given values, and answered `getCurrentRecord()` with that record whatever
  ID and table were asked for. Contao's `AccordionListener` logged
  `Undefined array key "ptable"`, once per
  `contao:dca:palette tl_content --set type=…`. And an element was its own parent: inside
  an accordion (`--set ptable=tl_content --set pid=<accordion>`) the palette lacked
  `sectionHeadline`, which the back end shows. Now the given values lie over every
  column's default, and another row is read from the database as Contao's
  `preloadCurrentRecords()` does. Reproduced and verified on Contao 5.7.13: seven
  element types and a root page without a warning, the accordion child with
  `sectionHeadline`, create and alias paths unchanged.

### Changed

- **The agent guide is `AGENTS.md`, not `CLAUDE.md`**, so every coding agent finds it,
  not only Claude Code. `CLAUDE.md` only imports it (`@AGENTS.md`). New first convention:
  nothing in this repository may depend on one coding agent. Documentation only.
- **Developer files stay out of the installed package.** `AGENTS.md`, `CLAUDE.md`,
  `REVIEW.md` and `phpstan.neon.dist` are `export-ignore` now, as `tests/` already was:
  `vendor/` gets the code, `README.md`, `LICENSE` and `CHANGELOG.md`.

## v0.24.0 - 2026-09-17

### Added

- **`contao:layout:module --module content-<id>`** puts a theme's content element into a
  layout column, the way Contao 5.7 does (Themes → Content elements). The element must belong
  to the layout's theme. Until now the command took only module IDs, and such an
  element had to be written into `modules` by hand.

### Changed

- **A `fileTree` value that is not a file UUID is refused.** A multiple field takes a JSON
  list of UUIDs — the form reads answer it with — as well as the comma form, and an empty
  list `[]` clears it. Until now
  `layout update --set 'external=["<uuid>"]'` stored the JSON text and answered ok, and the
  layout linked no stylesheet; a comma list silently dropped a part that was not a UUID.

### Fixed

- **`contao:settings:update` logged its Contao line as `FE` / `N/A`**, and so did the
  *"Undone …"* line of `contao:undo:restore` and the downscale line of an upload. They now
  carry the operator and the command, like `folder:publish` since v0.22.0. A test scans
  `src/` for lines on Contao's channels without that context.

## v0.23.0 - 2026-09-17

### Added

- **`contao:file:move --path <file|folder> --to <folder>`** — move as cut and paste in the
  back end: no overwriting, no folder into itself, `Files::rename()`, then the DBAFS sync,
  which recognises the move and keeps the UUIDs; a moved folder gets its symlinks
  regenerated, and the log has *File or folder "…" has been moved to "…"* with the operator.
  The answer says whether the UUIDs were kept (`uuidsKept`) and lists texts that name the
  old path (`pathUsages`) — those break, UUID references do not. Until now a file could only
  be deleted and written anew, which gave it a new UUID and left every image element
  pointing at nothing. Verified on Contao 5.3.51, 5.7.13 and 6.0.0.

## v0.22.0 - 2026-09-17

Each change below was compared with Contao's back end before it was made.

### Changed

- **A cloned content element keeps its visibility**, as in a back-end copy. Until now
  `record:clone` forced every element to `invisible`; a cloned site stayed empty after its
  page and article were published. Contao's "copy with subpages" leaves the article
  unpublished and each element as it was (`tl_content.invisible` has no `doNotCopy`) —
  checked in the back end. Applies to page, news archive and calendar clones.
- **Only a root page stores a language.** `contao:page:create` wrote its `--language`
  default into every page and `record:clone` carried it along, so the English subpages of a
  cloned site read `de`. A page created in the back end stores none; Contao takes it from
  the root at runtime. Now `language` is written for `root` only, and a cloned subpage
  stores none.

### Fixed

- **`contao:folder:publish` logged two lines as `FE` / `N/A`.** *"Regenerated the
  symlinks"* and *"Folder … has been published"* went through Contao's channels without a
  context, which the console cannot fill. Both now carry `CLI` and the operator, like the
  command's own line; the symlinks are generated with the same `contao.command.symlinks`
  call as `Automator::generateSymlinks()`.
- The docblock of `convertInputUnitFields()` claimed the value-first key order matched the
  back end; records saved there often hold unit first. Contao reads both.

## v0.21.1 - 2026-09-17

### Fixed

- **A list option declared `eval.isAssociative` was read by its labels.** Contao then
  stores the index — `tl_page.useSSL` declares `array('http://', 'https://')` and holds
  0/1 — but `--set useSSL=1` was refused with *"allowed: http://, https://"*, and
  `contao:dca:schema` and `contao:dca:options` listed the labels as values. All three now
  answer `0`, `1`, as Contao's widget reads the field.

## v0.21.0 - 2026-09-17

### Added

- **`contao:template:delete --path templates/….html.twig`** — delete a Twig template as
  Contao's Template Studio does: the file, compiled templates and hierarchy, and for a
  content-element or front-end-module variant every `customTpl` naming it back to the
  default (`migratedUsages`, one version per record). Until now removing a template needed
  a shell. If resetting a record fails after the file is gone, the error names
  the IDs not reset and the attempt is logged.
- **`contao:cache:clear`** — Symfony's `cache:clear`, then *"Purged the internal cache"* in
  `tl_log` as the back end logs it (cron action, `source = CLI`, operator). A plain
  `cache:clear` left no trace (#62).

## v0.20.0 - 2026-09-17

Each case below was reproduced and compared with Contao's back end before it was fixed.

### Fixed

- **A template written with `contao:template:write` was not usable until `cache clear`.**
  In production Contao caches the template hierarchy and Twig does not auto-reload: a new
  variant was refused as `customTpl`, an edited override kept rendering the old version.
  The command now refreshes both, as the Template Studio does after saving, and answers
  `templateCacheRefreshed: true`. When something could not be refreshed from the console it
  answers `false` with `cacheWarning` saying what: on Contao 5.3 the template list lives in
  `cache.system`, whose APCu layer the web server may keep; Twig before 3.15 cannot drop
  compiled templates.

### Added

- **`routeConflicts` in the answer of page create and update:** pages on the same domain
  whose URL may collide, `[{id, title, alias, path}]` — the hint Contao's back end shows
  under the alias field. A hint, not a refusal: the back end saves a second `index` under
  the same root too (checked in the back end). Until now the bundle saved it silently. A
  bulk `page update --ids` reports them per record: `routeConflicts: {"<id>": [...]}`. The
  check never fails a write.
- `Service\Template\TemplateCacheRefresher`, `PageUrlGuard::routeConflicts()`.

Verified on Contao 5.7.13; the Contao APIs used exist in 5.3 and 6.0 (`removeCache()`
needs Twig 3.15). **The two Contao 5.3 cases of `cacheWarning` (APCu in `cache.system`, Twig
before 3.15) are checked against the 5.3.51 sources and by unit tests only** — there is no
running 5.3 installation to test against yet.

## v0.19.0 - 2026-09-16

Fixes to `contao:file:delete`, each reproduced on Contao 6.0.0 before it was fixed.

### Fixed

- **A path with `//` or `./` bypassed the usage check.** `files/a//b.png` reached the file, but
  the `tl_files` lookup was by that literal string: no record, so no UUID search, a used file
  deleted without `--force`, and its record left behind while the answer said `records: 1`.
  The path is now canonicalised before anything is looked up.
- **A symbolic link inside files/ emptied its target.** `files/rv/link` (→ `real`) deleted the
  content of `real/`, kept the link and answered that nothing had changed. A link is now
  removed as a link; a path running through a linked folder is refused.
- **A folder name matched longer names** in text fields: `files/media` counted
  `files/media2/a.jpg` as a use. Paths now match as whole paths, case-sensitively.
- **`records`** counted a record that did not exist; it is now the number of `tl_files` rows
  actually removed.
- **Two `tl_log` entries per deletion**; now one, the bundle's own with the operator.

Also fixed before release:

- A dot entry directly below files/ (`files/.htaccess`, `files/.hidden`) was deleted, and then
  the answer was an `InvalidArgumentException` from the DBAFS manager, which refuses to sync
  such a path. A filesync does record dot *folders*, so their records are now removed with
  `Dbafs::deleteResource()` instead.
- A path at the end of a sentence (`… files/docs/agb.pdf.`) did not count as a use; text that
  is not valid UTF-8 hid every path in it.
- A failure after something was deleted — the DBAFS sync, or a partial deletion — answers with
  an error that says what went, and is logged like a deletion.
- Deleting a public folder that is a link also removes its symlink in the web dir.

### Changed

- **The database is updated through `contao.filesystem.dbafs_manager->sync()`**, as the
  back end of 5.7 and 6.0 does, instead of `Dbafs::deleteResource()` — and also when the
  resource could not be deleted completely, so whatever did go leaves `tl_files`. The script
  cache is purged for css/js, as `DC_Folder::purgeCache()` does.
- **The usage search runs one query per table and field for all resources** instead of one per
  resource, so large folders no longer multiply the full-table scans.
- **New in the answer:** `type: link`, and `skippedTables` when a table's DCA could not be
  loaded — a clean result then says what it did not cover.

Verified on Contao 5.7.13 and 6.0.0.

## v0.18.0 - 2026-09-16

### Added

- **`contao:file:delete --path files/… [--force]`** — delete a file or folder with its `tl_files`
  records, as the back end does (`DC_Folder::delete()`: the resource and a folder's web-dir
  symlink, then `Dbafs::deleteResource()`, then the log). Until now there was no way to delete a
  file through the bundle.
- **Refused while the file is still used**, which Contao does not check: `fileTree` fields of
  every table with a DCA, and insert tags or paths in text fields. The answer lists the `usages`;
  `--force` deletes anyway and still lists them. There is no undo for files (`undoable: false`).
- `Service\Files\FileUsageFinder`.

Verified on Contao 5.7.13 and 6.0.0.

## v0.17.0 - 2026-09-16

Each issue below was checked live on Contao 5.7.13 and 6.0.0 before it was fixed. Page
writes do not fail on Contao 6 (`Input::post()` without a request): create, alias,
conflict check, clone, palette and options all work on 6.0.0.

### Changed

- **Generated aliases are Contao's.** A create without an alias — pages, articles, news,
  events, newsletters — gets the alias the field's own `save_callback` makes: from the
  title, with the language and `validAliasCharacters` of the page the record belongs to.
  `Über uns` on a German root is now `ueber-uns`; until v0.16.0 the bundle made
  `über-uns`, and on a root set to `0-9a-z` aliases the installation forbids. A clone of
  the same page already got Contao's alias. **This changes what callers receive for new
  records.** A callback that cannot run leaves the old slug and says so in `aliasWarning`.
- **Resizing an upload no longer goes through `FileUpload::resizeUploadedImage()`.** The
  bundle computes the size and calls `File::resizeTo()`. The old path needed a session for
  `Message::addInfo()` and only got through because the language file was not loaded,
  leaving PHP warnings in the log.

### Fixed

- **An upload with only one image limit set became an empty file.** `imageWidth=100`,
  `imageHeight=0`: a 600×20 PNG was stored with 0 bytes and `resized: true`. Contao's own
  method scales to 0×0 in that case — in the back end too. A limit below 1 counts as unset
  now; the same image becomes 100×3.
- **`--set headline_unit=h1` without `headline` wrote nothing and answered `ok`.** The unit
  now applies to the stored value, which is kept.
- **Units from associative option lists were refused.** An `inputUnit` field declaring
  `['h1' => 'Heading 1']` refused `h1`; the unit is compared with the keys, as Contao and
  the options check do.
- **A page list written as JSON was stored as strings.** `--set 'pagemounts=[1,2]'` stored
  `"1"`, `"2"`, the comma form integers — a read written back changed the stored form.

### Documentation

- v0.15.0 said a root can be cloned into another language "in one step". That holds for the
  root; the pages below keep Contao's copy titles (`… (Kopie)`) and are renamed afterwards.
- The `UploadPolicy` docblock gave Contao's order of checks; the bundle checks the extension
  together with the size, before the image is read.
- A comment named `tl_layout.rows` as a DCA field without a column. The column exists; what
  failed was `rows` being a reserved word in MySQL 8.

## v0.16.0 - 2026-09-16

All verified live on Contao 5.7.13.

### Changed

- **Structured fields are read as arrays and written as JSON.** Every model read and
  `record list` now answer fields Contao stores as a serialized array — wizards, image
  sizes, `inputUnit` fields, multi-value fields without `eval.csv`, file metadata — as JSON
  arrays or objects. Before, only `content read` unpacked `headline`; `layout read`
  answered `width` as `a:2:{s:5:"value";…}`. Writing accepts the same shape as JSON, so
  what was read can be written back unchanged. **This changes what callers receive** —
  hence before 1.0.

### Added

- **`contao:dca:options <table> <field> [--set field=value]`** — the values a field
  offers, from its own options callback. Page types come from the `PageRegistry` too
  (`consho_product` was missing from the CLI's built-in list), templates per element type.
- **`contao:dca:palette <table> --set type=root [--set enableCsp=1]`** — the fields of the
  palette that record gets, from Contao's `getPalette()`, and its mandatory fields. For a
  root page `title` and `language` instead of the 13 mandatory fields of all page types.
- **`contao:layout:module --layout --module --col [--remove]`** — add or remove a module in
  a layout, checking that the module belongs to the layout's theme and, for a classic
  layout, that the column exists (as Contao's `ModuleWizard` derives them).
- `Service\Dca\RecordDataContainer`, `OptionsResolver`, `StructuredFields`.

### Fixed

- **`customTpl` accepted templates that do not exist.** `--set
  customTpl=content_element/text/gibtesnicht` was stored and the element silently rendered
  its default. Checked against the templates Contao offers for the record's type now.
- **`version restore` could restore another record's data.** A database hands out the ID
  of a deleted record again, and its versions stay under that ID. The
  first version of a created record is now marked (`description = created`); `version
  restore` refuses older versions, `version list` flags them `before_creation`, and a
  create answers `earlierVersions`. Verified with a real case: a new image size got an ID
  under which lay version 1 of an image size deleted earlier.
- **`version restore` refused 12 of the 22 tables the bundle writes versions for** —
  modules, forms, form fields, themes, image sizes, archives, calendars, member and user
  groups, newsletters. The allow-list still held its original ten tables.
  `VersionAllowListTest` keeps it in step with the code now.
- **Option lists with numeric keys answered labels instead of values.** `[6 =>
  'Hero']` was read as a list and returned `Hero`. A list is recognised by
  `array_is_list()` now.

## v0.15.1 - 2026-09-16

No change in behaviour for a caller.

### Changed

- **The page cloner saves a generated alias through the model layer again.** Contao's
  `generateAlias()` detaches the `PageModel` it looks up, so the cloned instance could
  not be saved a second time. v0.15.0 wrote the alias through the Doctrine connection.
  That worked, but it was the one write in this bundle that went around the model layer
  — the shortcut the project's rules warn against.
  The alias is now saved through a fresh instance from `PageModel::findByPk()`, which the
  registry no longer holds once detached.

  Verified on Contao 5.7.13: a root cloned as Italian and its subpages got Contao's
  aliases (`startseite-kopie` and so on); each cloned record has exactly one version, and
  that snapshot contains the alias.

## v0.15.0 - 2026-09-16

Verified live on Contao 5.7.13.

### Fixed

- **Page writes produced URLs Contao's back end refuses.** `page update <id> --set
  urlPrefix=en` answered `ok` although another root on the same domain had `en` — two
  roots at one `/en`. `page update <id> --set alias=packages` answered `ok` although
  another page had it — two pages at `/en/packages`, one of them unreachable. Contao refuses both in
  `PageUrlListener`, a save callback this bundle does not run. Domain and prefix pick the
  root, and with it the language, the 404 page, the sitemap and robots.txt.

  New service `PageUrlGuard`, used by page create, page update and the page cloner. Each
  writes in a transaction and checks afterwards; a refusal rolls back the write, its
  version and its log entry. Root uniqueness is Contao's own query from
  `validateUrlPrefix()`. URL uniqueness calls Contao's `generateAlias()` instead of
  rebuilding it, because Contao compares whole URLs through the router. The root check
  runs when `dns`, `urlPrefix`, `urlSuffix` or `type` change, as Contao checks on saving
  the prefix; changing a root's URL fields re-checks every page below it.

- **Cloned page aliases were invented.** The cloner appended `-kopie-<random>` to a slug of
  the already suffixed title, which turned `index` into `startseite-kopie-kopie-9224`.
  Aliases now come from Contao's `generateAlias()`, as in a back-end copy (`tl_page.alias`
  carries `doNotCopy`): `startseite-kopie`.

- **A cloned root kept `sorting = 0`.** It now goes behind its last sibling. The rule moved
  to `Service\Sorting`, shared by the create commands and the cloner.

### Changed

- **A root can be cloned into another language in one step.** For a root, the cloner
  accepts `language`, `urlPrefix`, `urlSuffix`, `fallback` and `dns` as modifications. They
  were ignored before, so the clone always landed on its source's domain and prefix. A root
  cloned without its own domain or prefix is refused now.

## v0.14.0 - 2026-09-16

All verified live on Contao 5.7.13.

### Fixed

- **No image size could be set on an element.** `content create --type image --set
  size=a:3:{…"6"}` was refused with *expected: natural*: the rule was held against the
  serialized triple. A bare `6` is refused as unstructured since v0.12.0 — so there was no
  form that passed. `refuseInvalidValues()` now applies `eval.rgxp` to the parts Contao's
  widget validates: `imageSize` width and height (`[2]` is a size ID or mode),
  `timePeriod` its value, `inputUnit` its value (as since v0.11.0). The refusal names the
  part: `size=breit`.

- **Multi-entry text fields with an `rgxp` could not be written in any form** — since
  v0.2.28. `--set playerSize=640,360` failed on the comma list, the serialized form on the
  array. Affected in stock 5.7.13: `tl_content.playerSize`, `tl_content.mooClasses`,
  `tl_module.contextLength` and `tl_form_field.size`, which is mandatory — so textarea and
  select form fields could not be created. Every entry is now checked on its own.

- **Pages, articles, content elements and FAQs were created with `sorting = 0`.** Four
  content elements in one article all had 0; their order on the page was the database's
  tie-break. Form fields and image size items computed a value, each with a private copy.
  The rule now lives once in `AbstractWriteCommand::nextSorting()`: `MAX(sorting)` of the
  siblings plus 128, Contao's step; siblings share the `pid`, for tl_content also the
  `ptable`. A `--set sorting=` of the caller still wins. `SortingOnCreateTest` checks all
  six create commands of sorted tables.

## v0.13.0 - 2026-09-16

All verified live on Contao 5.7.13.

### Fixed

- **`contao:folder:create` created folders without a UUID.** It built `new FilesModel()`
  by hand and never set one; for a folder directly under files/ it wrote `''` as pid,
  which a `binary(16)` column stores as zeros. A file written into such a folder by
  `contao:file:write` — which uses `Dbafs::addResource()` correctly — found a parent
  without a UUID and was linked to nothing. `contao:filesync` answered "No changes".
  File pickers, `fileTree` fields and image elements break at such a folder.

  New folders now go through `Dbafs::addResource()`. An existing record without a UUID
  is **repaired in place**: UUID assigned, pid corrected (NULL directly under files/),
  direct children re-attached, child folders repaired the same way. Deleting and
  re-adding would make `addResource()` duplicate every child, and a child's UUID may be
  referenced already. The answer lists the changed paths in `repaired`.

- **`contao:file:write` checked none of the installation's upload rules.** Any
  extension was written, the size limit was a hard-coded 10 MB instead of `maxFileSize`,
  image dimensions were not applied and SVGs were not sanitised. New trait
  `UploadPolicy` applies the rules of `Contao\FileUpload::uploadTo()` in its order:
  `maxFileSize`, `imageWidth`/`imageHeight` (refused when
  `contao.image.reject_large_uploads`, else resized after the write — `"resized": true`),
  `FileUpload::sanitizeSvg()`, `uploadTypes`. PHP's `upload_max_filesize` is not applied:
  it governs HTTP uploads, not a file that came over SCP.

- **Binary UUID columns without a `fileTree` widget came out as raw bytes** — which JSON
  turned into `null`. `record list tl_files --fields uuid,pid` showed a present reference
  as a missing one. Every `binary(16)` column is now returned as a UUID string, in both
  SQL declaration forms.

### Added

- **`contao:folder:publish --path files/… [--unpublish]`**, the back end's five steps
  from the `protected` field of tl_files: `Folder::isUnprotected()`; refuse when the
  folder is public only through a parent (the back end disables the checkbox for the
  same reason, contao/contao#712); `unprotect()` / `protect()`;
  `Automator::generateSymlinks()`; the log line *Folder "…" has been published* /
  *protected* on the files channel. There was no way to publish a folder before:
  `--public` was removed from folder create on 2026-04-19 because it wrote to a column
  that does not exist.

### Changed

- **`contao:file:process --allowed-types` narrows `uploadTypes` and may not widen it.**
  It used to replace the system list, so `--allowed-types php` passed. A type the
  installation does not allow is refused by name.

A minor version because writes that used to succeed — `file write` of a `.php`, a file
between 10 MB and `maxFileSize` excepted — are refused now, and because of the new
command.

## v0.12.0 - 2026-09-16

### Fixed

- **Most create commands wrote `inputUnit` fields as a bare string.** `module
  create --type html --set headline=Vorher` answered `{"status":"ok"}` and stored
  `Vorher` in `tl_module.headline` — a column Contao reads as `{value, unit}`. Only
  `content create` and `layout create` called `convertInputUnitFields()`; every
  other create command wrote the raw value. The same shape `convertFields()` was
  introduced for in v0.2.18: a conversion each command has to remember is one some
  command forgets.

  The conversion now runs first in `convertFields()`, for every write. The default
  unit comes from the field's **SQL default**, where Contao keeps it and what the
  back end writes on create (`tl_module.headline`: `h2`); without one, the first
  option (`tl_layout.width`: `px`, as before). Both SQL forms are read — the string
  and the `['default' => …]` array. A value that already is a pair is left alone,
  so the commands that convert earlier are unaffected.

### Changed

- **A value that is not a serialized array is refused for a field whose widget
  stores one.** `layout update 25 --set modules=66` answered `{"status":"ok"}`,
  stored the string `66`, and the layout lost its module list — a page on it
  rendered nothing, with no error anywhere. The back end cannot produce that: a
  `moduleWizard` only ever submits an array.

  New check `refuseUnstructuredValues()`, for the 14 input types that store a
  serialized array: `moduleWizard`, `sectionWizard`, `rowWizard`, `tableWizard`,
  `optionWizard`, `metaWizard`, `listWizard`, `keyValueWizard`, `imageSize`,
  `timePeriod`, `rootPageDependentSelect`, and as a net under their own
  conversion `inputUnit`, `cud` and `chmod` (counted in the DCA files of a stock
  5.7.13 with all optional bundles). It runs after the conversions, so a short form
  that becomes an array (`options="red|green"`) still passes. `eval.multiple` is
  not covered: with `eval.csv` such a field stores a comma-separated string.

  A minor version because a write that used to answer `ok` now fails.

  Both verified live on Contao 5.7.13: `modules=66` refused with the layout intact, module headlines
  stored as pairs with `h2` by default, an explicit unit kept on update.

## v0.11.0 - 2026-09-16

### Fixed

- **`inputUnit` fields could not be written — no headline on any content element.**
  `content create --type headline --set headline=…` and `content update <id> --set
  headline=…` exited 1 with *"Not an allowed value for tl_content: headline=a:2:{…}
  (allowed: h1, h2, h3, h4, h5, h6)"*, with or without a unit. `layout update <id>
  --set width=90 --set width_unit=vw` exited 1 with *"Rejected by the DCA rule for
  tl_layout: width=a:2:{…} (expected: digit)"*. Both examples are in the CLI's own
  documentation.

  The cause was an order, not a rule. `convertFields()` runs every `refuse*` check
  on the caller's raw input, on purpose — but `ContentCreateCommand` and
  `AbstractModelUpdateCommand` turned `inputUnit` fields into their serialized
  `{value, unit}` pair **before** it. `refuseInvalidValues()` then held the whole
  pair against `eval.rgxp`, and `refuseInvalidOptions()` held it against `options`,
  which for an `inputUnit` field list the **units**.

  The checks now split the pair the way Contao's `InputUnit` widget does: the value
  against `rgxp`, the unit against `options`. A refusal names the half at fault
  (`width=abc`, `headline unit=h9`) instead of the serialized string.

  Regressions: the `rgxp` half since v0.2.28 (2026-09-01), the `options` half since
  v0.9.0 (2026-09-11). No test combined an `inputUnit` field with either check —
  `InputUnitValidationTest` does now, and reproduced both messages before the fix.
  Verified live on Contao 5.7.13.

### Changed

- **A unit the caller names and the DCA does not list is refused, not replaced.**
  Until v0.10.0, `--set headline_unit=h9` (or `{"unit":"h9",…}`) was silently
  swapped for the default and answered `{"status":"ok"}` — the caller asked for one
  thing and got another without a word. It now exits 1 with *"Not an allowed unit
  for tl_content: headline_unit=h9 (allowed: h1, …, h6). Nothing was written."*

  A stored or default unit that is not listed still falls back to the default, as
  before: data Contao or an older extension left must not make a record unwritable.

  A minor version because a write that used to succeed now fails.

## v0.10.0 - 2026-09-13

### Fixed

- **Writes now invalidate the HTTP cache the way the back end does.** No write
  through this bundle invalidated anything before: `Model::save()` does not, and
  only `DC_Table` calls `invalidateCacheTags()`. Cached pages kept their old
  state until they expired — `/sitemap.xml`, cached with `s-maxage=2592000`, for
  up to thirty days. `cache:clear` was the only way out, and nothing told a
  caller it was needed.

  Covered: `--set` updates, `publish`, deletes, all 22 `*-create` commands,
  `record clone` (the new root), `version restore` and `undo restore`.

  The tags are those of `DataContainer::invalidateCacheTags()`, identical in
  Contao 5.3, 5.7 and 6.0: the record, its parent (or the table), and whatever
  the `oninvalidate_cache_tags_callback`s add. **Those callbacks run** — they are
  the only source of `contao.sitemap.<root>`, in Contao's own tables and in
  extensions. They are the one kind of callback this bundle runs; `save_callback`
  and the rest still do not. A callback that fails on the console is reported and
  does not stop the others.

  A delete collects its tags before the rows go, as `DC_Table::delete()` does,
  because the sitemap callbacks look the record up.

  For a `dynamicPtable` table — tl_content — the parent tag comes from the
  record's own `ptable` column, which is where `DC_Table::findPtable()` takes it
  from in the back end. Without it, a new
  content element would be tagged `contao.db.tl_content` instead of
  `contao.db.tl_article.<pid>`, and the page showing it would never be refreshed.

  Verified live on Contao 5.7.13 that an invalidation from the console
  reaches the Symfony HTTP cache (`fos_http_cache` with `use_kernel_dispatcher`).
  On Contao 5.3, which has no `contao.cache.tag_manager`,
  `fos_http_cache.cache_manager` is used — what 5.3's `DataContainer` calls.

- **`undo restore` invalidates the records it brings back.** Deliberately better
  than the back end: `DC_Table::undo()` calls `invalidateCacheTags()` on itself,
  whose table is `tl_undo` at that point, so the restored records' tags and
  callbacks never run there (5.3, 5.7, 6.0). Every restored row is invalidated,
  after the commit and after the `onundo_callback`s.

### Changed

- **Successful write answers carry `cacheTags`** — the tags that were
  invalidated — and **`cacheWarnings` only when something failed**, naming the
  callback and the reason. Additive; no existing key changed.

### Not covered

- File writes (`tl_files`) and anything written around the bundle. `cache clear`
  remains the way for those.

## v0.9.0 - 2026-09-11

### Changed

- **A value outside a field's declared `options` list is now refused.**
  `--set sitemap=map_alwys` used to reach the database; it now answers
  `{"status":"error"}` and exit 1 without writing, and the message names the
  allowed values.

  Fifth rule beside `refuseUnknownFields`, `refuseInvalidValues` (rgxp),
  `refuseInvalidBooleans` and `refuseTakenUniqueValues` — the same shape as all
  of them: a rule that lives in the DCA and is lost when a write goes around
  `DC_Table`.

  **Only `options` is enforced.** Measured on 2026-09-11 against a stock 5.7.13
  with all five optional bundles — 279 of 1183 fields declare an options source:

  | source | fields | enforced | why |
  |---|---|---|---|
  | `options` | 94 | **yes** | the list is in the DCA, complete and closed |
  | `foreignKey` | 79 | no | see below |
  | `options_callback` | 106 | no | needs a live `DataContainer` this path has not, and may answer differently per record |

  ⚠️ **`foreignKey` is excluded on purpose, and the measurement is the reason.**
  Of 55 scalar, checkable foreign-key fields on that installation, 54 were clean
  and one was not: `tl_news.jumpTo` points at page 13 in all 27 rows that set
  it, and page 13 does not exist. The field is declared `mandatory`. Contao
  allowed the page to be deleted and cleans up nothing — a dangling reference is
  a state **Contao itself produces**. Refusing it on write while the framework
  creates it on delete would make this CLI stricter than Contao at a place where
  Contao has decided otherwise. `optionsTarget` (v0.8.1) lets a caller run that
  check where it wants one.

  Multi-value fields are checked part by part: `--set tags=red,purple` names
  `purple`, not the whole string. A value that already arrives serialized is
  checked member by member, the same way `convertMultipleFields()` recognises
  it. An empty value passes — it clears the field rather than choosing, exactly
  as `DC_Table::save()` treats it.

  Minor rather than patch: input that used to be written is now refused. All 658
  existing tests stayed green, which says no command in this bundle ever set a
  value outside its own option list.

- **`optionValues()` moved into a `ReadsDcaOptions` trait**, shared by
  `DcaSchemaCommand` and `AbstractWriteCommand`. The read side answers *which
  values exist*, the write side *whether this value is one of them*; with no
  common base class the alternative was a second copy, and the two must not be
  able to disagree.

## v0.8.1 - 2026-09-11

### Added

- **`contao:dca:schema` now names the table a `foreignKey` points at.** A new
  `optionsTarget` field sits beside `optionsSource`:

  ```json
  "consho_shop": {
    "optionsSource": "foreignKey",
    "optionsTarget": { "table": "tl_consho_shop", "labelField": "title" }
  }
  ```

  `optionsSource` said *that* the values come from another table and left the
  caller unable to find out *which*. The answer stopped one step short of
  useful: a caller knew it may not invent a value and still could not learn
  which values exist.

  Both halves are reported because both are needed — the table to query, the
  field for the label a human would recognise. Split rather than raw, so a
  caller does not parse a string this command has already parsed.

  `optionsTarget` is `null` for everything else, **including a `foreignKey`
  whose label is computed.** Contao's own `tl_comments.member` declares
  `CONCAT(firstname," ",lastname)` — there is no column to name, and reporting
  `labelField: "CONCAT(firstname"` would be worse than saying nothing.
  `optionsSource` still answers `foreignKey`, so the caller learns the values
  are elsewhere either way. Counted on a stock 5.7.13 with all five optional
  bundles: exactly one of 21 distinct declarations is of that kind.

  **Why this was built:** `--set` validates `rgxp`, `unique`, `mandatory` and
  booleans, but not options. `--set consho_shop=999` writes a number with no
  shop behind it and reports success — the back end prevents that with a select
  list, the database does not. Of 1183 fields on that installation, **279
  declare an options source**: 106 `options_callback`, 94 static, 79
  `foreignKey`. Until a rule exists, `optionsTarget` is what lets a caller check
  for itself.

  ⚠️ **A caller that reads the schema for this purpose should know what the
  measurement turned up:** of 55 scalar, checkable `foreignKey` fields on that
  installation, 54 were clean and one was not — `tl_news.jumpTo` points at page
  13 in all 27 rows that set it, and page 13 does not exist. The field is
  declared `mandatory`. Contao allowed the page to be deleted and does not clean
  up after it, so a dangling foreign key is a state Contao itself produces.

## v0.8.0 - 2026-09-05

### Added

- **Contao 6 support.** `contao/core-bundle` now reads `^5.3 || ^6.0`, and the
  six other version-bound constraints move with it — the optional bundles
  (calendar, comments, faq, news, newsletter) and `symfony/console`, which gains
  `^8.0` because Contao 6.0.0 pulls Symfony 8.1.

  Seven lines in this package, ten in `contao-ai-backend-bundle`. `twig/twig`
  and `contao/manager-plugin` are deliberately unchanged: Contao 6.0.0 installs
  Twig 3.28 and manager-plugin 2.13.6, both already covered. That was read from
  the installed `composer.lock`, not assumed.

  **This constraint is the actual commitment**, and it was opened last on
  purpose. It rests on a Contao 6.0.0 installation built beside the 5.7
  reference and on three behaviour questions answered against both:

  | question | answer |
  |---|---|
  | input encoding | no observable difference — this package applies none, on either version |
  | the model layer that now throws | better for integers, worse for booleans — closed in v0.7.0 |
  | the `xx128` DBAFS hash | confirmed, same column width, our own bug fixed in v0.6.2 |

  Both directions of the widened constraint were resolved before release, in a
  throwaway project against a pinned core version:

  ```
  contao/core-bundle 5.7.13 → symfony/console v7.4.18, twig/twig v3.28.0  ✅
  contao/core-bundle 6.0.0  → symfony/console v8.1.6,  twig/twig v3.28.0  ✅
  ```

  Widening a constraint can break the *old* version as easily as it enables the
  new one, and nothing in the Contao 6 work so far had tested that direction.

### Changed

- Package description and README now name both versions.

## v0.7.0 - 2026-09-05

### Changed

- **A boolean column now takes `1`, `0` or an empty value — anything else is
  refused.** `--set published=vielleicht` used to reach the database; from here
  it answers `{"status":"error"}` and exit 1 without writing.

  This closes a failure that exists **only on Contao 6**. Measured on 2026-09-05
  with `contao:page:update --set`:

  | input | Contao 5.7.13 | Contao 6.0.0 | now |
  |---|---|---|---|
  | `published=vielleicht` | exit 1, `DriverException` | **exit 0, `published=true`** | exit 1 on both |
  | `published=true` | exit 1, `DriverException` | **exit 0, `published=true`** | exit 1 on both |
  | `published=1` / `=0` / `=` | correct | correct | unchanged |

  Contao 6 casts a value into the column's declared type rather than letting the
  database refuse it. For integers that is an improvement — the error arrives
  earlier and names the field. For booleans there is no error left, because
  `(bool) 'vielleicht'` is `true`: a typo publishes the page and the command
  reports success.

  **This is not a defect in Contao.** In the back end the value comes from a
  checkbox widget that cannot produce `vielleicht`. This write path goes around
  `DC_Table` and therefore around the widget — the same shape as `unique`,
  `eval.rgxp` and the empty-value mapping, and it gets the same answer: enforce
  what the DCA says.

  `true`, `yes` and `on` are refused too, deliberately. Accepting them would
  invent a vocabulary Contao does not have, and they were never a working input:
  `published=true` is an error on Contao 5.7.13 as well. The column is
  recognised by `sql.type === 'boolean'`, which is how Contao recognises it
  itself in `Widget::getEmptyValueByFieldType()` — 115 such columns in the stock
  DCA of 5.7 and 6.0 alike.

  Minor rather than patch: a caller that passed `published=true` on Contao 6 got
  exit 0 before and gets exit 1 now. The old outcome was wrong, but it was
  visible, so the version says so.

  `BooleanValueRefusalTest` covers both directions — the accepted values and the
  refused ones, including `nein`, which would have unpublished nothing while
  reporting success.

## v0.6.2 - 2026-09-05

### Fixed

- **`contao:file:write` wrote a wrong `tl_files.hash` on Contao 6.** Overwriting
  an existing file set the hash with `md5($content)`. That is only correct up to
  Contao 5.7: `Contao\File::getHash()` is `md5_file()` there and
  `hash_file('xxh128', …)` from Contao 6.0 on. The command now takes the hash
  from `Contao\File` itself, so the installed Contao version decides the
  algorithm — which is what Contao's own file editor does
  (`DC_Folder::source()`: `$objMeta->hash = $objFile->hash`).

  Measured on 2026-09-05 against 5.7.13 and 6.0.0, same content in both:

  | | create | overwrite | `contao:filesync` afterwards |
  |---|---|---|---|
  | 5.7.13 before | md5 ✅ | md5 ✅ | *No changes* |
  | 6.0.0 before | xxh128 ✅ | **md5 ❌** | reports a change, repairs it |
  | both after | correct | correct | *No changes* |

  The create path was already correct by accident, because it goes through
  `Dbafs::addResource()`. No data was lost — the next `contao:filesync` fixed
  the value — but until then Contao considered the file modified, and anything
  comparing `tl_files.hash` compared a value from the wrong algorithm.

  The column width is unchanged: xxh128 is also 32 hex characters. No migration.

  `DbafsHashIsNotComputedLocallyTest` guards the source against a
  reintroduction. It is a source check, not a proof of correctness — that came
  from the live runs above, and the test says so.

## v0.6.1 - 2026-09-05

### Changed

- **`#[TaggedIterator]` replaced by `#[AutowireIterator]`** in
  `RecordCloneCommand`. Symfony 8 removed the former; the latter has existed
  since Symfony 6.4 and does the same thing, so this is a rename, not a switch.

  Contao 6.0.0 pulls **Symfony 8.1.6**, where the container failed to
  compile. Verified afterwards on both — the
  container builds under Symfony 7.4 and 8.1 with identical code.

  No behaviour changes. Constraints are untouched: this package still declares
  `contao/core-bundle: ^5.3` and makes no promise about Contao 6.

## v0.6.0 - 2026-09-05

### Added

- **`composer ci` — a gate that means something.** PHPStan level 6 followed by
  PHPUnit, both green, no extra flags. Until now this package had no static
  analysis at all while the sibling backend bundle had both; the asymmetry had
  grown, it was not designed.

  🔴 **The first run is worth recording.** With PHPStan 1.12 on PHP 8.4 it ended
  with `[ERROR] Found 4 errors` — for a 210-file package that reads like a
  well-kept result. It was not a result:

  ```
  Child process error (exit code 255)
  PHP Fatal error: Type of PHPStan\BetterReflection\…::IS_READONLY must be …
  ```

  PHPStan 1.x is not PHP 8.4 compatible in its worker processes, and below
  roughly a hundred files it never forks — which is why the backend bundle ran
  green on the same version. Hence `phpstan/phpstan: ^2.1` here and there.

  🎯 The lesson is not the version. **An abort still prints a count, and a
  plausible count is more dangerous than an implausible one.** `2 of 56` invited
  a second look; `4 of 210` did not.

- `contao/manager-plugin` and `contao/newsletter-bundle` added to `require-dev`.
  Both were referenced by code that static analysis could therefore not resolve.

### Fixed

- **`contao:file:read` never initialised the Contao framework.** It received a
  `ContaoFramework` through the constructor, never read it, and then used
  `FilesModel` — which resolves through `$GLOBALS['TL_MODELS']`, empty until
  `initialize()` runs.

  🎯 Structurally identical to `news:repair-headlines`, which shipped with 603
  green tests and a clean dry run and died on its first real invocation. The
  sibling base class `AbstractModelReadCommand` calls `initialize()`;
  `AbstractReadCommand`, which this command extends, does not. Whether it broke
  in practice depended entirely on whether the console had already booted the
  framework — a dependency nobody wanted to keep once it was known.

  Verified on a running installation: `contao:file:read` answers
  `{"status":"ok",…,"size":26}`.

- **`PageCloner`'s array shape had fallen behind the code.** `subpages_skipped`
  is initialised and read three times, but was missing from the `@param`
  annotation — added in v0.4.0, the docblock stayed.

- **`TemplateReadCommand` declared `strict_types` twice.** Both `php -l` and the
  autoloader accept it; only static analysis noticed.

- Two redundant `??` operators removed where the offset is guaranteed, and an
  unreachable `match` arm in `TemplateWriteCommand` given an explicit `default`
  that throws — the exhaustiveness rests on a validation a hundred lines above,
  and a `LogicException` says so better than an `UnhandledMatchError` would.

### Note on the `ignoreErrors` entries

Every entry in `phpstan.neon.dist` carries its reason, and several of them exist
because **a declared type is a promise the runtime does not keep**:

- `is_string($key)` while iterating an `array<string, …>` is not redundant. PHP
  silently casts a numeric string key to `int`, so a field named `"5"` arrives
  as an integer.
- The null check in `NeedsContaoContainerTrait` is what lets 26 tests skip
  themselves instead of dying on a method call on `null`. `System::getContainer()`
  declares `ContainerInterface` and returns null when nothing is booted.

Removing either guard would be the dangerous repair, not the tidy one.

## v0.5.1 - 2026-09-04

### Fixed

- **A list in the report rendered as numbered rows.** The argument keys came out
  as `argument_schluessel.0`, `argument_schluessel.1` — numbering that says
  nothing and spreads one fact over a column of single-item rows. A map earns its
  sub-keys (`versionen.core` is informative); a list does not.

  🔴 The tests did not show it: every assertion in `ErrorReportBuilderTest` looked at `summary()`, the
  array — which was correct all along. The defect existed only in the rendering,
  and nothing was reading the rendering. Two tests now do.

  *(This entry was written after the tag; the fix itself is in the v0.5.1 commit.)*

## v0.5.0 - 2026-09-04

### Added

- **`ErrorReportBuilder` — failures a user can actually pass on.** Failures were
  already being collected; what was missing was getting them out. Everything
  lands in `var/logs/prod-*.log`, reachable only by someone with SSH, and
  `tl_log` does not help: `ContaoTableHandler` formats with
  `LineFormatter('%message%')`, so the context is dropped there. A user whose
  back end says "Serverfehler" could hand the maintainer nothing.

  The builder turns a `Throwable` into an `ErrorReport` with two halves. The
  **summary** — versions, exception class, our own file and line, tool name,
  argument *keys* — is an allow-list and carries nothing worth protecting. The
  **message** is the only sensitive part and is kept separate, so a caller
  decides deliberately whether to disclose it.

  The summary is assembled from named fields rather than filtered afterwards.
  Masking asks "does this look like a secret?", which is a guess that goes stale
  with every new provider prefix; an allow-list asks "is this on the list?",
  which cannot. `CredentialMasker` still runs over the message, as the second
  line of defence rather than the first.

  Nothing is sent and nothing is stored — the report is a return value.

- **Stack traces keep our frames and collapse foreign runs.** As a side effect
  this also drops the argument values PHP renders into `getTraceAsString()`.

  🔴 The first implementation asked whether a path contained `contao-ai-` and
  called that ours. In a development checkout the whole project *is* a directory
  of that name with `vendor/` inside it, so every framework frame matched — the
  first test run put ten PHPUnit frames into a report as our own code. It now
  looks only at the part after the last `/vendor/`.

### Changed

- **`CredentialMasker` moved here from contao-ai-backend-bundle**
  (`Webwerkwien\ContaoAiCoreBundle\Service\CredentialMasker`). `ErrorReportBuilder`
  needs the same masking, and the CLI needs reports without being able to depend
  on the backend bundle. Copying the pattern list would have restored exactly the
  duplication this class was created to remove on 2026-09-02 — a third copy is no
  better than the second. Its ten tests moved with it.

  ⚠️ Breaking for anyone importing the old namespace. contao-ai-backend-bundle
  v0.7.0 is adjusted; nothing else is known to use it.

## v0.4.1 - 2026-09-02

### Changed

- **German keywords for the Contao extension index.** Metadata only; no code
  changed.

  Measured through the search API behind `extensions.contao.org`: the package is
  listed and discoverable, but was findable only through English terms.
  `agent`, `automation`, `console` and `crud` matched — `KI`, `Redakteur`, `ssh`
  and even `contao-ai`, the product's own name, returned nothing. Other
  extensions in that index are found through their German descriptions; this one
  was not, which is the expensive half for a German-speaking audience.

  Added: `console`, `ssh`, `contao-ai`, `ki`, `ki-agent`, `redakteur`,
  `automatisierung`, `kommandozeile`.

## v0.4.0 - 2026-09-02

Security hardening of the write path and the cloners; the version jumps to 0.4.0 to stay in step with
contao-ai-backend-bundle, which is released alongside it.

### Fixed

- **Seven commands wrote past the record writer.** `contao:user:delete`,
  `contao:member:delete`, `contao:page:publish`, `contao:comment:publish`,
  `contao:user:update`, `contao:member:update` and `contao:files:meta` called
  `save()` or `delete()` on the model directly. Each lost exactly what the writer
  brings: the `tl_version` snapshot, the `tl_undo` entry, the cascade, the DCA
  conversion. `contao:user:update --set groups=1,2` wrote the literal string into
  a serialized column and answered `ok`.

  All seven for one structural reason: they look their record up by username or
  path rather than by id, so they could never extend `AbstractModelUpdateCommand`
  and inherit the path. The shortcut was the only thing available, not
  carelessness — which is why the fix is a shared route rather than seven
  patches.

- **`contao:undo:restore` ran without a transaction.** A restore that failed
  halfway left some rows back in their tables and the `tl_undo` entry either
  consumed or not, depending on where it stopped. Inserts and the entry deletion
  now commit together; the DCA callbacks run after the commit, which is a
  deliberate deviation from Contao's own `DC_Table::undo()` and is documented at
  the call site.

- **`contao:news:repair-headlines` wrote raw SQL**, so a one-off migration over
  every news headline produced no version history at all. It goes through the
  writer now and reports `versioned` in its answer.

- **Cloning a news archive or a calendar left every content element behind.**
  `PageCloner` pulled the `tl_content` subtree along and the other cloners did
  not — so the clone counted only the news, answered `ok`, and the command
  description promising *"including all cascading children"* was wrong for two of
  the three.

  The evidence was in this bundle's own prose: `RecordCascadeCollector` states
  that `tl_content` hangs under articles, news and events. Deleting a news item
  therefore took its content with it; cloning one did not bring it along. One
  half of the pair knew and the other did not.

- **Cloned aliases were generated but never checked for uniqueness.**
  `Contao\Model::save()` does not run the DCA `save_callback`, so Contao's own
  check never ran, and `tl_news`, `tl_calendar_events` and `tl_faq` all declare
  `'unique' => true, 'doNotCopy' => true`. Cloning a news item called *Sommerfest*
  produced a second row with the alias `sommerfest`, and which of the two an
  alias lookup reaches was a matter of row order.

  `tl_page` and `tl_article` are deliberately excluded: their aliases carry no
  `eval.unique` and Contao scopes them by root and domain, so suffixing there
  would rename a page for a clash that is not one.

- **`contao:record:clone` counted subpages it had not cloned.** The cap was
  applied after the counter, so an aborted subpage still raised the total. The
  answer now carries `subpages_skipped` and `capped`, so a caller can see that
  something was dropped instead of receiving `ok` with pages silently missing.

- **Three commands that overwrite file contents declared no `#[AiContract]`.**
  `contao:file:process`, `contao:file:write` and `contao:template:write` replace
  bytes on disk with no version history behind them, and said nothing about it.
  All three now declare `irreversible`, and `contao:file:process` writes a
  `tl_log` entry as well.

- **`contao:news:repair-headlines` never initialised the framework.** Introduced
  by the fix above: the command had only ever taken a `Connection`, and raw SQL
  needs no framework — the writer resolves its model class from
  `$GLOBALS['TL_MODELS']`. The real run died with *"There is no class for table
  tl_news registered"* while the test suite stayed green, because `--dry-run`
  writes nothing and never reaches the writer.

  A rehearsal that skips the one step
  that fails is not a rehearsal, so `WritePathTest` now pins the pairing: a
  command that takes the writer takes `framework->initialize()` with it.

## v0.2.38 - 2026-09-02

### Added

- **`#[AiContract]` can be declared on a method, not only on a class.** A console command
  is one class and declares there; a tool class in contao-ai-backend-bundle is not —
  `ArticleTool` carries create, update, delete and read behind four methods, and a read
  and a cascading delete cannot share one contract.

  `ContractReader::read($class, $method)` looks at the method first and falls back to the
  class, so both shapes work from one entry point. Existing class-level declarations are
  unaffected; the attribute target was widened, not moved.

  Stacking the contracts at class level, next to an `#[AsTool]` that names its method
  by argument, looks applied — and every method would answer with the contract
  belonging to `create`, a read claiming to write.

## v0.2.37 - 2026-09-01

### Fixed

- **`irreversible: null` was reported as a mistake.** It is the constructor's own default
  and the attribute's docblock says *"null means none is claimed"* — yet the validator
  answered *irreversible must be a non-empty string, got null*. A complaint about a
  correct statement, whose only workaround was to leave the field out and say the same
  thing less clearly.

  `traceWhen`, `irreversible` and `repeatable` accept an explicit null now and are simply
  absent from the result. Silence and "explicitly nothing" have to reach a reader the same
  way, or `repeatable: null` shows up looking like a claim.

## v0.2.36 - 2026-09-01

### Changed

- **A declared `#[AiContract]` now makes a command reachable, whatever its prefix.**
  `contao:ai:run` still refuses everything else; the default stays closed and nothing is
  granted that shell access did not already grant.

  An installation with a few extensions easily has 22 command namespaces. `cookiebar:` is a **published
  Contao extension** using its own product name, and Symfony's own docs recommend `app:`
  for application commands. **A prefix of one's own is the convention, and `contao:` would
  be the one wrong choice** — it claims someone else's property. So the previous advice,
  shipped an hour earlier, told plugin authors to break that convention.

  The fault in one line: *the prefix says who wrote the command; the guard read
  it as whether the command may run.* Two different questions of one source, and a
  correctly named extension command fell out — not because it was dangerous, but because
  the name does not carry the information being demanded of it.

  A declaration answers the question the prefix cannot: the **author** says the command is
  meant to be driven from here, and says what it does while doing so. The alternative — a
  deny-list of framework namespaces — is the "everyone must remember" shape this project
  has already failed at twice.

  The contract is resolved only when the namespace check fails, so the common path costs
  nothing: resolving one means building the command service.

## v0.2.35 - 2026-09-01

### Fixed

- **The manifest hid the commands it could not reach.** `contao:ai:commands` filtered out
  everything outside the `contao:` namespace, so `ext list` answered *available: 0* on an
  installation with **87** commands it cannot start — through the very command built to
  report what it cannot reach.

  They are listed now, each carrying `reachable: true|false`, and the count of reachable
  ones travels with the listing. Set aside, never hidden — the same rule the three
  infrastructure entries already followed.

- **Describing is not running.** `--name=…` refused anything outside `contao:` and bought
  no safety by it: whoever calls this has shell access either way. What it bought was a
  dead end, because the listing then named commands that could not be looked at. The
  definition comes back for any command, with `reachable` and the refusal text attached
  when it applies. `contao:ai:run` is unchanged and still refuses — the boundary is on
  running, not on naming, which is what `AiRunGuard`'s own docblock always said.

### Changed

- **A contract now states its own boundary.** The presented answer carries a `covers`
  field: *this console command only*. One booking extension has five
  write paths and exactly one console command among them — the status transitions hang on
  a DCA `button_callback`, the booking form is a front-end controller, the voucher expiry
  is a cron job, and none of those can carry a contract. A reader collecting every
  contract on an installation would otherwise hold a picture that looks complete and is
  not.

## v0.2.34 - 2026-09-01

### Added

- **An extension can declare what its own console command does.** `contao:ai:commands
  --name=…` already answers name, description, arguments and options — Symfony knows
  those. What it cannot know is what the command *does*, and an agent reaching for it had
  to guess. The optional `#[AiContract]` attribute closes that gap: what it writes, which
  tables, what trail it leaves and when, whether it is repeatable, what it answers with,
  and whether it has an effect outside the database that cannot be taken back.

  **It costs the declaring extension no dependency.** PHP resolves an attribute class only
  on `newInstance()`; this bundle reads the raw arguments and never instantiates, so the
  attribute works whether or not this package is in the extension's `require`. Verified on
  PHP 8.4 before the design was settled, and pinned by a test — it is an assumption about
  the platform, not about our code.

- **The answer separates what was checked from what was claimed.** A declaration nobody
  verifies is an assertion, and a test run only observes the happy path, so the three are
  kept apart rather than flattened:

  | `checked` | held against this installation — the named tables have a DCA here, or they do not |
  | `checked_with_statement` | observable on the happy path, plus a statement about the rest. `traceWhen` describes the failure path without having to trigger one |
  | `declared` | `irreversible` and `repeatable` can never be verified from outside; the output says so |

- **The retention period is read, never declared.** `trace: ['tl_log']` and
  `trace: ['tl_version']` sound interchangeable and are 7 days against 90. The period
  belongs to the installation, so `TraceRetention` reads `logPeriod` / `undoPeriod` /
  `versionPeriod` rather than letting a command claim its own.

- **Malformed entries are reported, not dropped.** A field with the wrong type comes back
  under `problems` and is left out; the rest of the contract still stands. A contract that
  silently loses a field looks complete and is not.

### Fixed

- **`contao:ai:commands --name=…` read the wrapper instead of the command.** Symfony wraps
  every container-registered command in a `LazyCommand`, so the attribute lookup found
  nothing and the manifest answered `contract: null` for a command that had declared a full
  one. Measured on a running installation — `find()` demonstrably returns `LazyCommand` with the
  real class behind it — rather than assumed.

### Note on the version number

This is a new public extension point and would ordinarily argue for `0.3.0`.
`contao-ai-backend-bundle` requires `^0.2`, so a `0.3.0` would be unreachable for every
installation that has it. The minor stays where it is until both can move together.

## v0.2.33 - 2026-09-01

### Fixed

- **"DCA not found" now says when the cause is a bundle that is not installed.**
  Without `contao/news-bundle`, `record:list tl_news` answered *DCA not found or empty for
  table: tl_news*. True — the bundle is simply not installed,
  so nothing was broken and a reader following the message had nothing to find.

  The same shape as a CLI defect fixed the same morning: an answer that is
  accurate and still sends the reader in the wrong direction. `contao:dca:schema`
  and `contao:record:list` now name the package for the tables of Contao's
  optional bundles — news, calendar, faq, comments, newsletter.

  It stays silent when the bundle *is* installed: "the DCA did not load with the
  bundle present" is a different problem, and answering it with "install the
  package" would rebuild the original fault one step along. It stays silent for
  core tables too — a missing DCA for `tl_page` is a real fault and must not be
  dressed up as a missing extension. The detection is the same `class_exists`
  check the bundle already uses to decide which command services to register, so
  the two answer from the same evidence.

## v0.2.32 - 2026-09-01

### Fixed

- **`contao:ai:commands --name=x` answered `[]` where it meant `{}`.** PHP's empty array encodes as a JSON array, so a command without arguments — `contao:record:clone` — returned `"arguments": []` while every other command returned an object. A caller had to handle both shapes for the same field.

## v0.2.31 - 2026-09-01

### Added

- **`contao:ai:commands` and `contao:ai:run` — reaching commands the CLI does not wrap.** An extension registers its own `contao:*` console command with Symfony and is then invisible to the CLI: it exists on the server, and nothing in the tool, or in an agent reading `--help`, can learn that it does.

  Symfony can already describe every command (`list --format=json`, with arguments, options and help). What it cannot do is stay small — the full listing on a stock Contao 5.7 is **650 KB**. So the filtering happens where the data is: `contao:ai:commands` answers with name and description per command (~12 KB), and `--name=x` returns the full definition of one.

  It deliberately does not say which commands the CLI wraps. That knowledge belongs to the CLI, changes with it, and a second copy here would drift.

- **`contao:ai:run` runs one, and records that it did.**

  The log entry is written **before** the target starts, not after. Every write this bundle performs leaves `tl_version`, `tl_log` and `tl_undo` behind; a foreign command has none of that guaranteed. So the one thing that can be promised is the smaller one — that the *invocation* is on record — and a log written afterwards would record only the runs that went well, which is the opposite of what an audit trail is for. Proven the same day: a passthrough that failed on a missing argument still left its entry.

  🎯 **`AiRunGuard` keeps it inside `contao:`, and the case that matters is `doctrine:query:sql`.** Without the restriction this is a remote console, and the first thing it hands back is raw SQL — putting every DCA rule, version and log entry the last two days established back on the honour system, through the very tool built to end that.

  ⚠️ Not a security boundary, and it should not be described as one: whoever calls this has shell access and can run anything. It bounds what *this tool* does on its own.

  Runs in-process through `Application::doRun()`, so the log entry and the run cannot end up on different sides of a dropped connection.

## v0.2.30 - 2026-09-01

### Added

- **`contao:page:tree` — the page tree, built on the server.** The CLI used to select every page and nest the rows itself, which could not move to `contao:record:list`: its 100-row cap is passed by any real site.

  🎯 **The cap was never the real problem.** Paginating around it would work and still put **80 KB** of JSON in front of the caller, for a question that is almost never "all pages" but "what hangs under this node".

  Contao answers it the same way: the back end tree renders one level and keeps the expanded state per node, and `Database::getChildRecords()` descends level by level where a whole subtree is genuinely needed. Both are server-side.

  So depth is the control, not the row count. `--depth` defaults to 2 — the top nodes and their children — and `--root` descends into one branch. One query per level, not one per node: a 283-page tree is five queries.

  `truncated` reports whether pages exist below the cut. Without it a depth-limited tree and a complete one look identical, and a caller would have no way to know it is standing at an edge rather than a leaf.

- **`contao:record:list --filter-prefix field=value`** — the one shape equality cannot express: everything below a folder. `tl_files` needed it, and it was the last listing that could not move off hand-written SQL for want of it.

  The value is escaped before the `%` is appended, so a literal percent or underscore stays literal. The caller is naming a prefix, not handing over a LIKE pattern — the difference is a scoped listing versus a full table scan. The column is checked against the DCA like every other filter.

## v0.2.29 - 2026-09-01

### Fixed

- **A create command's own options went past every DCA rule.** `convertFields()` sees only the `--set` pairs. `--name`, `--title`, `--email` and the values computed beside them were assigned straight onto the model afterwards, so no rule ever saw them. Half an hour after `eval.unique` started being enforced — v0.2.28 and v0.2.29 are the same morning — `theme create --name "Contao Official Demo"` still produced a **second theme under a name the DCA forbids** — reproduced, then fixed.

  🎯 **Three commands had noticed and each written their own check** (`UserGroupCreate`, `MemberGroupCreate`, `FormCreate`). That is the shape this bundle keeps learning to distrust: a rule every command has to remember, which most of them did not — the same failure as the two field conversions in v0.2.19.

  So there is now one entry point. `preparedFields($table, $own, $set)` takes what the command produced itself together with the `--set` pairs, and the whole record is judged and converted at once. All 21 record-creating commands were moved onto it.

  `--set` still wins on a collision, which is what the direct assignments did before: they ran first and the `--set` loop overwrote them.

### Changed

- **A generated alias is made unique instead of colliding.** `resolveAlias()` follows the split Contao makes in `tl_news::generateAlias` and its twins: an alias the caller *gave* is refused when taken — they chose it, so silently changing it would store something they did not ask for — while a *generated* one is suffixed until it fits, exactly as Contao's slug service does with its `$aliasExists` callback.

  Before this, two newsletters with the same subject both received `alias-test`; the reader then resolves whichever record comes back first. Now the second becomes `alias-test-2`.

  ⚠️ Only where the DCA says unique. `tl_page.alias` and `tl_article.alias` carry no `eval.unique` — a page alias may repeat across roots, and Contao scopes that check by root and domain in its own `save_callback`. Suffixing them would rename a page for a clash that is not one.

  A purely numeric alias stays refused everywhere: Contao cannot tell `123` apart from a record ID.

### Testing

- `CreateCommandConversionTest` no longer asks whether a command calls the entry point but **whether anything reaches the record without it** — the lexical rule could be satisfied while the hole stayed open, which is exactly what happened. Mutation-proven: adding one direct assignment turns it red by name.

  ⚠️ The first version of that check was green against a deliberately broken command. `;$` does not match a line ending in CRLF, so the pattern silently matched nothing. A guard that cannot fail is worth less than no guard, because it is believed.

## v0.2.28 - 2026-09-01

### Added

- **`eval.rgxp` is checked.** It is the rule behind "that is not an e-mail address" in the back end, and until now this write path ignored every one of them — 145 declarations across 28 DCA files in a stock Contao 5.7.12. `--set sender=keine` reached the column unchallenged.

  🎯 **Contao's rule executed, not a second opinion.** `rgxp` is a keyword, not a regular expression, and `Widget::validator()` resolves each keyword to exactly one `Validator` method. That mapping is what this uses, case for case.

  ⚠️ **`date`, `time` and `datim` are deliberately not checked.** Their `rgxp` describes the *widget input* — a date in the configured display format — and `DC_Table::save()` converts that to a timestamp before it reaches the column. `--set` writes the stored form, so `--set date=1756598400` is correct and `Validator::isDatim()` would refuse it. Checking them would reject the right value and accept the wrong one.

  An empty value is not a format error (`Widget::validator()` returns before the switch), and an unknown keyword passes rather than failing — extensions add their own through the `addCustomRegexp` hook, and refusing what the list does not know would break a field whose rule lives elsewhere.

- **`eval.unique` is checked on update, not only on create.** Thirteen fields across the bundled DCAs carry it — `tl_user.username`, `tl_member.email`, `tl_theme.name`, the four aliases — and most have **no unique index behind them**. The rule lives in the DCA alone and was dropped together with `DC_Table`.

  `Database::isUniqueValue($table, $field, $value, $id)` is public and takes the record to exclude; `DC_Table::save()` passes the one being edited, which is what makes "save without changing the name" work. That parameter is the whole reason this stayed create-only.

  ⚠️ **The objection that held it back does not hold.** The note said a DCA-wide check "would also reject renames that pass today (`tl_page.alias`)". `tl_page.alias` carries no `eval.unique` — page aliases may repeat across roots and are checked by a `save_callback` instead. It was never in scope.

  Both checks run inside `convertFields()` on the raw input, before the conversions turn UUIDs binary and lists into serialized strings: a rule about what the caller typed has to see what the caller typed.

  **Behaviour change for both:** values this bundle used to accept are now refused with exit 1. They were wrong before, but they will surface as new failures.

## v0.2.27 - 2026-08-31

### Fixed

- **`--set` with a field that is not a column reported success and changed nothing.** `--set gibtesnicht=1` answered `{"status":"ok","updated":["gibtesnicht"]}`. Nothing was written: `Model::save()` filters `arrModified` against `Database::getFieldNames()` and drops what is not a column — but `ModelWriter::update()` reported back the names it had been *given*.

  🎯 **A silent no-op that reports success is the failure this project keeps hunting.** A wrong answer that looks like an answer is worse than an error, because nobody goes looking. A typo in a field name read as a successful change.

  Now refused, with the field and the table named. Refusing rather than reporting truthfully, because the read side already does: `contao:record:list` validates `--fields`, `--filter` and `--order` against the DCA and refuses the rest — guessing a column name is safe there *because* it fails loudly. Writing should not be the looser of the two.

  ⚠️ **Checked against the real columns, not the DCA.** They are not the same set — `tl_layout.rows` is declared in the DCA and does not exist in the database. What decides whether a write lands is the column list, so the check asks the very function `Model::save()` uses to make that decision.

  A database that cannot answer is not treated as a failed check: the write then fails on its own terms and says what actually went wrong, rather than turning an infrastructure problem into a confusing validation message.

  **Behaviour change:** a script passing a field name that this bundle used to swallow now fails with exit 1. That is the point — it never did anything — but it will surface as a new failure rather than silently.

## v0.2.26 - 2026-08-31

### Changed

- **An uncaught exception now leaves the same JSON error every other failure leaves.** Deliberate failures answer `{"status":"error","message":…,"code":1}` and exit 1. An exception that got past a command answered a PHP stack trace on stdout and exit 255 — not a worse message but *no* message, in a shape nothing here expects. The caller is a script or an agent parsing JSON.

  `JsonErrorBoundary` catches `\Throwable`, not just DBAL: a caller cannot act differently on a `TypeError` than on a `DriverException` — both mean "this command did not do the thing" — and a boundary that lists the exceptions it knows about only holds until the next one nobody listed.

  🎯 **The objection to catching everything is real: it hides the stack trace you want while developing.** So the boundary has a vent — at `-vvv` (`VERBOSITY_DEBUG`) the exception is rethrown untouched and Symfony renders it as before. Nothing in the CLI passes `-vvv`, so the vent costs the normal path nothing.

  Exit code is **1**, the same as every other error here, not 255. The exit code answers one question — "did it work" — and telling a database error from a usage error is what the message is for. The message keeps the exception's short class name (`DriverException: …`), which is the one piece that says which layer failed.

  Applied to **every** command, not only those extending the two base classes: the seven that extend Symfony's `Command` directly (`RecordClone`, `TemplateList`, `TemplateWrite`, `Version*`) use the trait themselves. A boundary that holds for most commands is not a boundary, and which is which is invisible from the outside — `JsonErrorBoundaryTest` fails by name if a command falls outside it.

  Verified live: a 600-character value into `tl_newsletter.alias` (varchar 255) now answers `DriverException: … Data too long for column 'alias'` with exit 1, where it previously produced a stack trace and exit 255.

## v0.2.25 - 2026-08-31

### Fixed

- **`--set field=` crashed on boolean and integer columns** ([#24](https://github.com/webwerkwien/contao-ai-core-bundle/issues/24)). `--set teaser=` cleared a text column and always worked; `--set addFile=` died with *Incorrect integer value* and an uncaught DBAL exception — a stack trace and exit 255 out of a command whose whole contract is a JSON result. Same syntax, two outcomes, decided by a column type the caller cannot see. Affects create and update on every table: 159 `boolean` and 124 `int … NOT NULL default 0` columns in a stock Contao 5.7.12.

  🎯 **Contao already answers this, and it publishes the answer.** `Widget::getEmptyValueByFieldType($sql)` is `public static`, takes the DCA `sql` definition and returns the empty value that column can hold — `null` where nullable, `0` for the integer family, `false` for `boolean`, `''` otherwise. `DC_Table::save()` calls it for exactly this purpose.

  Refusing the empty value was the first instinct and would have been wrong: it would have made this bundle stricter than the back end at a place where Contao has a considered answer and hands it over without a `protected` to reach around. Because the mapping returns `''` for a NOT NULL string column, every empty value can run through it and text fields come out unchanged — no special-casing.

  `convertEmptyValues()` runs last inside `convertFields()`, since the three conversions before it leave empty values alone on purpose.

## v0.2.24 - 2026-08-31

### Added

- **The newsletter can be written.** Nine commands over the module's three tables — `contao:newsletter-channel:*`, `contao:newsletter:*` and `contao:newsletter-recipient:*`, each with create, update and delete. It was the last entry in the back end menu that could be read and not written.

  Registered only where `contao/newsletter-bundle` is installed: excluded from auto-discovery via `Newsletter*.php` and loaded from `config/services_newsletter.yaml` behind `class_exists(NewsletterChannelModel::class)`.

  ⚠️ The `News*.php` exclude pattern already matches `Newsletter*.php` — `fnmatch` does not care about the word boundary. The explicit line is there anyway, because these commands hang off the newsletter bundle rather than the news bundle and would fall through silently the day that pattern is narrowed.

  Nothing new was needed for the field rules. `tl_newsletter.files` is mandatory only inside the `addFile` subpalette, and `missingMandatoryFields()` already covered both levels; `files` is a `fileTree` with `multiple` and `jumpTo` a `pageTree`, both handled by `convertFields()`.

### Changed

- **`newsletter send` does not exist, and `sent` cannot be written.** Contao's send routine is browser-driven — each cycle ends with a JavaScript timer that loads the next batch — so there is nothing to hand through to a console command, and a mail that has gone out cannot be recalled. Sending stays with a person in the back end.

  🎯 **A refusal only in the CLI would be a detour sign, not a boundary.** `NewsletterSendGuard` therefore sits on the write path itself and refuses `sent` and `date` on create, update and the bulk `--ids` form alike. Setting `sent=1` sends nothing: it marks the newsletter as sent *and publishes it in the front end archive*, because `NewsletterModel::findSentByPid()` filters on exactly that flag. It is the one substitute an agent would reach for, and it is worse than doing nothing.

- **Recipients follow Contao's own CSV import, not the front end subscribe module.** Valid address, no duplicate in the channel, and not on the channel's deny list — the three rules of `Newsletter::importRecipients()`. Its permission check is dropped on purpose: it gates a back end user against their module rights, and whoever reaches a console command already has shell access.

  `active` defaults to off and `addedOn` stays empty, so the back end labels the row "added manually" rather than presenting it as an opt-in it never was.

  🎯 **The deny list carries more weight than it looks.** Both opt-out paths write the entry and then *delete* the recipient row (`BlockRecipientListener`, `ModuleUnsubscribe`), so the duplicate check finds nothing for someone who unsubscribed — the row is gone. The deny list is the only thing left that remembers it, and it is not administratively removable: `tl_newsletter_deny_list` has no `dataContainer` and no back end module. Only `ModuleSubscribe::activateRecipient()` clears an entry, after a confirmed opt-in (Contao #4999) — the person who opted out is the only one who can lift it.

- **Address fields are validated.** `tl_newsletter_channel.sender`, `tl_newsletter.sender` and `tl_newsletter_recipients.email` carry `rgxp => 'email'`, which `DC_Table` enforces through the widget and this write path does not. Checked explicitly for now; the write layer validates no `rgxp` at all, which is its own gap and its own release.

### Fixed

- **`active` was written as an empty string.** `tl_newsletter_recipients.active` is declared `['type' => 'boolean']` — a real tinyint, not the `char(1)` older DCAs use for flags — and MySQL in strict mode rejects `''` for it with *Incorrect integer value*. Only the default path died; passing `--active` wrote `'1'` and worked, which is what hid it. Mocked tests cannot see a column type.

## v0.2.23 - 2026-08-31

### Added

- **The form generator can be written.** `contao:form:*` and `contao:form-field:*`, each with create, read, update and delete, plus `contao:form-field:types`. It was the last content module readable but not writable — `form list` and `form fields` had existed for a while, and neither half could be created.

  `tl_form_field` is `tl_module` in miniature: **21 types, a palette each**, and mandatory fields that apply only to some of them. A `submit` needs `slabel`, a `select` needs `name` and `options`, a `captcha` needs nothing at all. Reading `eval.mandatory` alone would demand all of them at once — the trap the module command walked into first, answered the same way through `missingMandatoryFields()`, so no new logic was needed for it.

  `tl_form`'s own requirements are conditional too: `recipient` and `subject` are mandatory, but they live in the `sendViaEmail` subpalette. A form that only stores its values needs neither.

- **`optionWizard` fields take a short form.**

  ```
  --set options="mrs=Mrs.|mr=Mr."     value and label
  --set options="red|green|blue"      label doubles as the value
  ```

  🎯 **This is the one invented shorthand in the bundle, and the reason is that the field is mandatory.** For `tl_settings.allowedAttributes` — optional, rarely touched — the answer is still "pass Contao's serialized form". Here `select`, `radio` and `checkbox` cannot be created without options, so the same answer would leave three of the 21 types uncreatable and the gap this command exists to close still open.

  Verified against live data: a generated `options` value came out structurally identical to the demo install's own, down to the key order. `size` on a textarea came out **byte-identical** to Contao's — checked rather than assumed, because that is where the `pagemounts` int question came from earlier today.

- **The alias is generated and then checked**, the way `tl_form::generateAlias` does it: a purely numeric alias is refused because Contao cannot tell it apart from a record ID, and a duplicate is refused because it does not fail at request time — it routes to whichever record the query returns first.

- **New fields are appended 128 apart**, the gap Contao's back end leaves between neighbours so a later drag can land between them without renumbering the form. Same rule as image size variants.

## v0.2.22 - 2026-08-31

### Added

- **The three parent tables can be created.** `contao:news-archive:*`, `contao:calendar:*` and `contao:faq-category:*`, each with create, read, update and delete.

  `news:create`, `event:create` and `faq:create` have always taken a `--pid`, and the record that `pid` pointed at could not be created. **The child worked, the parent did not** — so the first news item on a fresh install still meant opening the back end. The same gap in the same shape, three times over.

  Only `--title` is a dedicated option on each. **What else is required is read from the DCA**, not hard-coded, and the three tables exercise three different corners of that:

  - `tl_news_archive` and `tl_calendar` need `jumpTo` — the page that renders a single item; without one, every link the module generates goes nowhere. It is mandatory in the default palette, so it is always required.
  - `groups` becomes required only once `protected=1` opens its subpalette. Demanding it always would refuse every public archive.
  - `tl_faq_category` has no `protected` subpalette at all, needs `headline` instead, and offers `jumpTo` without requiring it. `title` is the back end label and `headline` the heading on the page — nothing derives one from the other.

  Nothing in the code knows that FAQ categories are different; the DCA says so.

- **The palette and subpalette rules are now one check.** `AbstractWriteCommand::missingMandatoryFields()` replaces the two that had grown separately — the palette rule in `ModuleCreateCommand` (v0.2.18) and the subpalette rule in `MemberGroupCreateCommand` (v0.2.19), the latter with a note that a third caller would be the moment to unify them rather than guess at the shape early. The parent tables were that caller. Both existing commands delegate to it; the change was invisible to all 313 tests that existed before it.

### Fixed

- **Commands for optional Contao bundles are excluded by filename, and `Calendar*` did not match `Event*`.** `services.yaml` auto-discovers `../src` and excludes the commands that depend on `news-bundle`, `calendar-bundle`, `faq-bundle` or `comments-bundle`, which `ContaoAiCoreBundle::loadExtension()` then registers only when that bundle is installed. The calendar exclusion reads `Event*.php`, because that is what its existing commands are called — so four new `Calendar*Command` classes went straight through it and would have been registered on **every** installation, including ones with no calendar bundle.

  Of twelve new commands, exactly four were registered, and those four were the wrong ones. The other eight were correctly excluded and then registered nowhere — the harmless direction to fail in, but neither half is visible from reading the YAML.

  `PluginCommandRegistrationTest` now asserts both directions: a command referencing a plugin-only model must be excluded from auto-discovery **and** listed in the matching `services_*.yaml`. Verified by mutation — removing the exclusion turns the test red and names the file.

## v0.2.21 - 2026-08-31

### Fixed

- **`contao:dca:schema` answered with array indices instead of the option values.** The line applied `array_keys($def['options'])` unconditionally, and that is right for exactly one of Contao's two forms:

  ```php
  array('de' => 'Deutsch')                 // assoc — the key IS the value
  array('map_default', 'map_always')       // list  — the key is 0, 1, …
  ```

  Contao's own DCAs use the list form almost everywhere, so almost every answer was wrong. Confirmed live before fixing: `tl_page.sitemap` came back as `[0, 1, 2]` against a DCA declaring `map_default, map_always, map_never`.

  🎯 **Two reasons it survived this long, and both are the point.** It *reads* correctly — looking at that line you picture the associative form, and there it is right. And the wrong answer **looks like an answer**: `tl_content` declares `array(1, …, 12)`, whose keys are `0..11`, so the reply is plausible and off by one throughout. A caller building `--set` from it is rejected by the DCA and then goes looking in the wrong field.

  That is this project's recurring silent-failure shape with a turn of the screw: this one does not stay quiet, it answers. `dca:schema` exists so an agent knows what it may set instead of guessing — the same reason `contao:user-group:options` exists — and it was handing out values nobody could set.

  Option groups are flattened too: `array('Group' => array('a', 'b'))` is an optgroup, and the group name is a label rather than something a caller can set.

### Added

- **`optionsSource` per field in `contao:dca:schema`** — `static`, `callback`, `foreignKey` or `null`. A field with an `options_callback` or a `foreignKey` has options; they are simply not in the DCA array, and several callbacks need a live DataContainer this command does not have. Reporting a bare `null` for those made "this field takes any value" and "the values exist but not here" look identical — the same confusion the wrong `options` caused, one step further along. On a live install `tl_page.type` and `tl_page.layout` now say `callback` instead of appearing to have no options at all.

  Verified across nine tables: 61 fields carry options, and the single list that still looks like indices is `tl_module.news_startDay`, which genuinely declares `array(0, …, 6)` for the days of the week.

  The CLI needs no release for this — it passes the server's answer through unchanged.

## v0.2.20 - 2026-08-31

### Added

- **Deleted records can be restored.** `contao:undo:restore` and `contao:undo:read`. `contao:version:restore` has existed since v0.1.0 and answers "this record changed and I want it as it was"; its counterpart never existed. Every delete in this bundle has written a `tl_undo` row since v0.2.8 — for a cascade, one row covering the parent and everything under it — so the safety net was being filled and never emptied.

  Follows `DC_Table::undo()` step for step, because the steps are not decoration: the DCA is loaded before the table is touched (an `onundo_callback` only exists once it is), columns the table no longer has are dropped rather than failing the insert, `onundo_callback` runs per row, the `tl_undo` entry is deleted **only** if every insert succeeded, and the log line is Contao's own `Undone <query>` on Contao's own channel.

  **The column-drop is not theoretical.** On one installation, an existing entry for a theme cascade carried `tl_layout.rows` — a field the DCA declares and the database does not have, confirmed through `record:list` (`unknown column: rows`). Without the intersect that restore would have failed over a field nobody misses. Verified end to end on exactly that entry: four rows across four tables and three levels, and the restored image-size variant pointed at the restored size again, which is what restoring with the original IDs is for.

  `contao:undo:read` decodes the payload — tables, row counts, IDs — plus the two things that decide whether the restore can work at all: `idsTaken`, because Contao re-inserts with the original ID and an occupied one makes the insert fail, and `droppedColumns`, because a silently shortened record is worth knowing about before rather than after.

- **The global settings can be read and changed.** `contao:settings:read` and `contao:settings:update` — the last back end entry with no table behind it. `tl_settings` is a `DC_File`; the values live in `system/config/localconfig.php` as `$GLOBALS['TL_CONFIG'][…]`, which is why `record:list tl_settings` answers "No readable columns" correctly and why a wrapper could not have covered this.

  **The write does not trust a destructor.** `Config::persist()` only marks the instance modified; the file is written by `Config::__destruct()`. So `save()` is called explicitly and `localconfig.php` is read back afterwards — a configuration change that reported success and wrote nothing is precisely the failure shape this project keeps finding.

  **An unknown key is refused, and nothing is written.** `Config::persist()` writes any key given to it, and nothing ever reads it back or complains. A typo would put a dead variable permanently into a file nobody opens by hand. Contao is protected by its form only offering real fields; here the check has to be explicit. A mandatory setting cannot be emptied either — an empty `dateFormat` breaks every date on the site.

  **`read` separates `value` from `persisted`.** The effective value may come from the bundle default rather than from anything an administrator chose; on one installation `resultsPerPage` reads `30` and is not persisted at all. Reporting only the value would make "somebody set this" and "this is the default and will move when the default moves" indistinguishable.

  Values that already match are skipped and the file is not touched, compared loosely because `Config::get()` answers `30` where `--set` always arrives as `"30"`. The log line matches Contao's `DC_File::save()` — same channel, same "from … to …" wording, same omission of the value for a password field.

## v0.2.19 - 2026-08-31

### Fixed

- **The create commands were not converting the fields they stored.** Both conversions on the write path arrived one command at a time — `convertFileTreeFields()` with v0.2.15, `convertMultipleFields()` with v0.2.18 — and both were wired into the update path and then into whichever create command was being written that day. Counted on 2026-08-31: of the **eleven** create commands that accept `--set`, **four** converted fileTree values and exactly **one** converted multi-value fields.

  So `news create --set singleSRC=<uuid>` wrote the UUID as a string into a binary column — the same destruction v0.2.15 fixed on the read side, still live on the other path. `page create --set groups=1,2` wrote a bare string where Contao stores a serialized array. Both reported success.

  There is now one entry point, `convertFields()`, and `CreateCommandConversionTest` asserts that every create command applying `--set` fields calls it. Forgetting is a failing test rather than a silent wrong value. The test also asserts that its own scan found commands, because a scan over nothing passes just as quietly as a scan over everything.

- **`cud` and `chmod` were written as bare strings.** `tl_user_group.cud` and `tl_page.chmod` store a flat serialized list exactly like a multi-value field, but carry no `eval.multiple` — the widget itself is the list, so Contao never sets the flag. Verified against live data: `cud` is `a:60:{i:0;s:21:"tl_form_field::create";…}`, `chmod` is `a:9:{i:0;s:2:"u1";…}`. Both are now recognised by input type.

- **Page mounts were stored as strings where Contao stores integers.** `PageTree::validator()` runs `array_map('\intval', …)`, so the back end writes `a:1:{i:0;i:1;}` and this bundle wrote `a:1:{i:0;s:1:"1";}`. Every consumer compares loosely — `array_intersect` in `BackendAccessVoter`, `in_array(…, false)` for groups — so nothing behaved differently, but a record this bundle writes should be indistinguishable from one the back end wrote.

  The rule is `pageTree` and nothing else, measured rather than assumed: of every widget in core-bundle exactly two cast to int, and `Picker` only does so on its single-value branch — a comma-separated Picker list keeps its strings.

### Added

- **The permission tables can be written.** `contao:user-group:create|read|update|delete` and `contao:member-group:create|read|update|delete`. `tl_user_group` is what decides which back end modules an editor sees, which page and file mounts they reach, which fields they may edit and which tables they may create in; `tl_member_group` is what protected front end content points at. Both were readable through `record:list` and writable nowhere, so "create a back end user" had always been half an answer.

  Only `--name` is required, which mirrors the DCA: `name` is the single mandatory field and every permission defaults to "not granted". A group with nothing but a name is valid and harmless — the right default for a permission record.

  Neither delete cascades, because neither table declares a `ctable`. What stays behind is a dangling reference: `tl_user.groups` and the `groups` field of protected content keep the dead ID, and Contao does not clean those up in the back end either. The commands match that rather than inventing a cleanup the back end does not perform.

- **`contao:user-group:options` — because a wrong permission value is silent.** Everywhere else in this bundle a bad value fails loudly against the DCA. Not here: a permission field accepts any string, stores it, and grants nothing. `--set modules=pages` (plural, wrong) reports success and leaves the group without page access, with no error anywhere to explain it. Guessing does not even self-correct, which is what `contao:module:types` could still rely on.

  Everything comes from the DCA and the registries Contao itself reads, so an extension's back end module or content element appears without a change here — verified on a live install, where the `ai_chat` module of contao-ai-backend-bundle showed up alongside Contao's own. Modules flagged `disablePermissionChecks` are dropped, as `tl_user_group::getModules()` drops them.

  `cud` and `alexf` are per-table and sit behind `--table`: `cud` reads `config.permissions`, which Contao's own `CudPermissionListener` fills, and `alexf` uses `DataContainer::isFieldExcluded()` — the same test the back end applies.

- **A mandatory field is only mandatory where Contao shows it — now at subpalette level too.** `tl_member_group.jumpTo` is marked mandatory in the DCA but lives in the `redirect` subpalette, and DC_Table demands it only once that selector is on. `MemberGroupCreateCommand` reads `subpalettes` rather than hard-coding `redirect => jumpTo`, so an extension adding a subpalette to that table is covered without a change here. Same principle as the palette rule in `ModuleCreateCommand`, one DCA level down.

- **A DCA `unique` value is checked before creating.** `tl_user_group.name` and `tl_member_group.name` carry `eval.unique` and DC_Table refuses a duplicate — but there is no unique index behind it, so a write path that goes around DC_Table drops the rule with it. Create now refuses a taken name. The generic update path does not check `unique` yet; doing so DCA-wide would also start rejecting renames that succeed today (`tl_page.alias` among them), which is a change of its own.

## v0.2.18 - 2026-08-31

### Fixed

- **A multi-value field was written as a bare string, and read back as nothing.** A DCA field with `eval.multiple` holds a serialized array — `tl_module.news_archives` is `a:1:{i:0;s:1:"1";}`. `--set news_archives=1` wrote `1`, and nothing complained: `StringUtil::deserialize()` hands a non-array straight back, so Contao iterated a string and found no archives. The module was configured and did nothing.

  `convertMultipleFields()` now serializes them, DCA-driven like the fileTree and inputUnit conversions beside it, and runs on every update rather than only for modules — the same shape applies to `tl_page.groups`, `tl_module.pages`, `cal_calendar`, `faq_categories`, `nl_channels`. A comma-separated value becomes a list; a value already in Contao's format is left alone, so re-running is a no-op and a caller passing the serialized form still works. Empty values stay empty, because an unset multiple is `''` in the database and not an empty array.

  Verified live: a created module's `news_archives` came out byte-identical to the demo install's own (`a:1:{i:0;s:1:"1";}`), and `--set news_archives=1,2` on update produced `a:2:{i:0;s:1:"1";i:1;s:1:"2";}`.

### Added

- **Image sizes can be written, not only read.** `contao:image-size:create|read|update|delete` and `contao:image-size-item:create|read|update|delete` — the first entity of the theme layer to get commands of its own. Until now `tl_image_size` was reachable for reading through `record:list` and not at all for writing, so creating a size meant the back end by hand.

  Update, delete and read are six-line subclasses: they inherit versioning, the system log, `--ids` and the cascade from the abstract bases, and per-entity code there would only be somewhere for those to drift apart. Verified on a live install — create wrote version 1, update version 2, both attributed to the operator, two `tl_log` rows with source `CLI`.

  **The cascade is now counted rather than assumed.** `tl_image_size.ctable` declares `tl_image_size_item` and `RecordCascadeCollector` follows it, but with no item rows anywhere that had never been exercised. Two variants were created, the size deleted: `cascade: {tl_image_size: 1, tl_image_size_item: 2}`, `rowsTotal: 3`, **zero orphans**, one `tl_undo` row for the whole set. The same assumption went unchecked on 2026-08-24 and left orphans behind, which is why it was worth building the item commands to be able to test it.

  Two pieces of entity knowledge sit in the create commands, and only there:

  - **`--pid` is required and is a theme ID.** `tl_image_size.ptable` is `tl_theme`; a size belonging to no theme is not something Contao has.
  - **New variants are appended, 128 apart.** That is the gap Contao's own back end leaves between neighbours so a later drag can land between them without renumbering.

  `preserveMetadataFields` is marked mandatory in the DCA and stands NULL in every row the back end writes — the requirement only bites in the form, once `preserveMetadata` asks for a field list. Nothing is invented for it, so a created row matches what the back end produces.

- **Themes and layouts too.** `contao:theme:create|read|update|delete` and `contao:layout:create|update|delete` — `contao:layout:read` already existed and was, until today, the theme layer's only command of any kind.

  Three details, each of which would have been a quiet defect:

  - **`tl_theme.author` is free text, not a user reference.** It is a `text` field in the DCA and Contao's own demo theme carries "Joe Ray Gregory, Sascha Müller, Felix Pfeiffer, …" in it — a credit line. Every other create command here fills its `author` column with `resolveAuthorId()`; doing that would have put a number where a name belongs.

  - **`tl_layout.template` gets no default, deliberately.** The DCA marks it mandatory and offers no default; its options come from a callback that needs a live DataContainer, because a legacy layout is offered the `fe_*` PHP template group while a modern one gets the `page/layout` Twig templates found on disk (`ThemeLayoutListener::getTemplateOptions`). A create command has no DataContainer, so it cannot resolve that list — and defaulting to `fe_page` because the demo install uses it would be inventing an answer only the caller can give.

  - **`LayoutUpdateCommand` overrides `defaultInputUnit()` to `px`.** Five columns here are `inputUnit` and all five offer `px % em rem vw vh`. The inherited default is `h2`, the headline unit from `tl_content`, which is meaningless for a layout width. Without the override the validation falls through to the first option — which happens to be `px`, the right answer for the wrong reason, and one a reordering of Contao's list would quietly break.

  Verified live: an update with a plain number kept the record's existing unit, and `--set width=90 --set width_unit=vw` changed it, with the companion key never reaching the database as a column. Both wrote `a:2:{s:5:"value";…;s:4:"unit";…}` — the same key order Contao's own `InputUnit` widget produces, whose form renders `name="field[value]"` before `name="field[unit]"`. (A demo-fixture row carries the reverse order; `unserialize` is order-agnostic and every reader accesses by key, so neither is wrong.)

  **The theme cascade was counted three levels deep:** deleting a theme with one layout, one image size and one variant reported `{tl_theme: 1, tl_layout: 1, tl_image_size: 1, tl_image_size_item: 1}`, `rowsTotal: 4`, and left the neighbouring demo theme's 5 layouts, 3 sizes and 41 modules untouched.

- **Modules complete the theme layer.** `contao:module:create|read|update|delete`, plus `contao:module:types`.

  `tl_module` has 113 fields and twelve of them carry `mandatory`, which reads like a command nobody could call. It is not, because **a mandatory field applies only to the module types whose palette contains it** — which is not an interpretation but how `DC_Table` validates: it walks the active palette, and a field outside it is never asked for. On a stock 5.7 that means 21 of the 45 types need nothing beyond a name and 24 need something more.

  So the requirement is **computed from the DCA at runtime** rather than kept as a table in the command. A second copy of that mapping would be a second thing to maintain, and it would silently miss the module types a third-party extension registers — those arrive with their own palettes and are covered for free.

  Neither failure mode guesses. An unknown `--type` is refused with the valid types listed; a type whose palette wants fields the caller did not supply is refused with those fields named. `contao:module:types` gives both up front, because "provoke a failure to discover what is allowed" is a poor contract for a tool meant to be driven by an agent.

## v0.2.17 - 2026-08-31

### Fixed

- **`contao:record:list` destroyed file references, the same way v0.2.15 had just stopped everything else from doing it.** A `fileTree` column is 16 raw bytes in the database. `outputRecord()` encodes with `JSON_INVALID_UTF8_SUBSTITUTE`, so each of those bytes left as U+FFFD and the reference was gone before anything reached the caller. `record:list --fields singleSRC` returned a row of replacement characters where a UUID belonged, and `RecordListTool` handed that on to the browser chat unchanged.

  v0.2.15 fixed this by putting `convertFileTreeFieldsToUuid()` on `AbstractModelReadCommand`. `RecordListCommand` extends `AbstractReadCommand` directly and so never inherited it — the fix landed one class too low. It has been moved up to `AbstractReadCommand`, which is where it belonged from the start: the conversion is driven by the DCA and takes a table name and a row, not a `Model`. `RecordListCommand` now maps its result rows through it; every existing caller is unaffected, since `AbstractModelReadCommand` still reaches the method by inheritance.

  Worth naming plainly: this is the one read command that accepts an **arbitrary** table, which makes it the likeliest of all of them to be pointed at an unfamiliar `fileTree` field — and it was the only one left without the guard.

- **`contao:record:list` answered an unknown `--fields` column with a stack trace.** The command validates three things against the DCA — the sort clause, the filters and the requested columns — and each raises the same `\InvalidArgumentException`. Two of the three calls were wrapped in a catch that turned it into `{"status":"error","message":...}`. `resolveColumns()` was not, so `--fields gibtsnicht` escaped as an uncaught PHP exception: nothing on stdout, a stack trace on stderr, exit 1 — while the identical mistake in `--order` or `--filter` answered properly.

  Also felt in the browser chat, where `RecordListTool` passes the failure straight through: a model that guessed a column name got a stack trace where it needed the sentence "unknown column".

  Two guarded calls in a row read as if all three were covered.

- **`contao:record:list` died on any table without an `id` or a `tstamp`.** Three separate places assumed every `tl_*` table has both: the allow-list merged them in by decree (with a comment claiming they "always exist"), the `--order` option carried the literal default `id DESC`, and the fallback column list was `['id', 'tstamp']`.

  On a stock 5.7 install that is wrong five times over. `tl_opt_in_related`, `tl_newsletter_deny_list`, `tl_search_index` and `tl_search_term` have no `tstamp`; `tl_search_index` — a join table of `pid`, `termId` and `relevance` — has no `id` either. A missing `tstamp` reached the SELECT as `SQLSTATE[42S22]: Unknown column`; a missing `id` left the column list empty and produced `SELECT  FROM …`, a syntax error. Both exited **255** with a stack trace rather than answering.

  Fixed at all three: the allow-list is intersected with the real schema, the sort default falls back to the table's first real column, and an empty column list falls back to every readable column. `tl_search_index` now lists `pid, termId, relevance` ordered by `pid DESC`.

  The schema comparison is case-insensitive on purpose, keeping the DCA's spelling. Doctrine's `listTableColumns()` lowercases its array keys, so `singleSRC` comes back as `singlesrc` — a plain `array_intersect` would have dropped every camelCase column Contao has (`singleSRC`, `multiSRC`, `pageTitle`, `cspReportLog`) while appearing to work, since most core columns are lowercase anyway.

### Changed

- **A table with no curated column list now describes itself the way Contao does.** The default arm of `defaultColumns()` returned `['id', 'tstamp']` for everything outside the ten curated tables, which made the zero-argument call useless in exactly the case the command exists for: `record:list tl_image_size` answered "I do not know this table, show me what is in it" with two columns that say nothing, and finding a usable size meant a round of `dca:schema`, picking from some thirty fields, and asking again.

  It now uses `list.label.fields` — the column set of Contao's own back end list view, the DCA's answer to which fields identify a record. `tl_image_size` lists `id, name, tstamp`; `tl_module` lists `id, name, type, tstamp`.

  Chosen after measuring, not guessing: of the 29 non-curated tables with a DCA on a live 5.7 install, 22 declare `label.fields` and 7 declare nothing — and those 7 are `tl_search*`, `tl_version`, `tl_opt_in_related`, `tl_comments_notify`, `tl_newsletter_deny_list`, system tables with no back end list at all, where `id` and `tstamp` genuinely is the whole story. `list.sorting.fields` was considered as a middle tier and dropped: it fired on none of the 29, and it answers what to sort by rather than what a record is.

  The ten curated tables are untouched — their hand-picked lists are richer than their label fields (`tl_page` labels with `title` alone, while the curated list carries pid, alias, type and published as well). `RecordListTool` in contao-ai-backend-bundle allows exactly those ten tables and no others, so the browser chat cannot reach the changed branch at all; verified by comparing both lists, not assumed.

### Notes

Suite: 231 tests, 23 skipped, 0 errors (210 before). The fileTree tests were run against the pre-fix source first and failed there with `Call to undefined method RecordListCommand::convertFileTreeFieldsToUuid()`, so they pin the regression rather than merely accompanying the fix.

Verified live against a 5.7.12 install. Every one of the 43 `tl_*` tables was listed: 39 answered `ok`, 4 returned the structured "DCA not found" error they should, and **none** exited 255 — five did before. `singleSRC` came back as a UUID through both the new schema comparison and the fileTree conversion, and all ten curated tables returned their previous column sets unchanged.

## v0.2.16 - 2026-08-29

### Changed

- **The write path sits behind an interface.** `RecordWriterInterface` now owns persisting a record and everything a write owes the audit trail; `ModelWriter` is implementation A and writes through Contao's model layer exactly as the commands did inline. This was a move, not a rewrite — the response shapes, the version ordering, the cascade order and the `tl_undo` payload are unchanged, and verified as such against a live install.

  The reason is not the Contao 6.1 core operations, though they are why it is an *interface*. It is that the rules around a write accreted one bugfix at a time and each landed somewhere else: the cascade and undo entry in v0.2.8/v0.2.9, the `''`-in-a-tinyint normalisation in v0.2.10, the system log in v0.2.11–v0.2.13, the `tinyint` read in v0.2.15. None of them could be tested without booting a container, which is why several shipped uncovered — the cascade order and the `tl_undo.pid` correction among them.

  They can be now. `ModelWriterTest` exercises the delete path against a mocked `Connection` and cascade collector: children before parents, one undo row for the whole set, filed under the deleting user, nothing filed when the snapshot is empty. Five tests where there were none.

  Both abstract bases delegate, so every `contao:*:update` and `contao:*:delete` command inherits the seam without a change of its own. `AbstractWriteCommand::writer()` throws a sentence naming `setRecordWriter()` if it is missing, because no existing test reached the write path — they all assert error paths that return earlier — and the first one that does should not meet a null.

  **Create commands stay outside for now.** They build their model with per-entity knowledge (which fields a page create takes, how an alias is derived) before saving, and that knowledge belongs in the command rather than the writer; their version snapshot already goes through the shared `createVersion()` helper. Folding them in means giving the interface a field-based `insert()`, which is worth doing when the create commands are next touched.

  Signatures speak tables, ids and fields rather than `Contao\Model` objects on purpose: an implementation built on core operations would never see a model, so a model-shaped interface would look swappable without being it.

### Notes

Suite: `vendor/bin/phpunit` → 210 tests, 18 skipped, 0 errors (202 before).

Verified live: clone → update → delete on a test install. Update wrote version 2 under the right operator; delete returned the unchanged payload (`cascade`, `rowsTotal: 3`), wrote one `tl_undo` row with `affectedRows: 3` and `pid: 0` for a CLI deletion, and left no orphans behind.

## v0.2.15 - 2026-08-29

### Fixed

- **`record:clone` reduced every `tinyint` value to 1.** Cloning a page whose extension fields held small numbers turned every 2 and every 4 into 1 — practically all of those fields — while the command reported `status: ok`. `0` survived, and `smallint` and `varchar` were untouched, which is what pointed at a boolean cast rather than at the clone logic.

  The value was already gone before the cloner saw it. Doctrine DBAL maps every MySQL `tinyint` to `Types::BOOLEAN` regardless of the declared length (`AbstractMySQLPlatform`: `'tinyint' => Types::BOOLEAN`), Contao's `Model::convertToPhpValue()` honours that mapping on read, and so `Model::row()` hands out `true` for a stored `2`. Assigning that to the clone and saving it writes `1` back, because `Database\Statement::set()` binds a PHP boolean as `ParameterType::BOOLEAN`. A normal `page:update --set <field>=2` was never affected — it passes a string, which never meets the cast.

  All four cloners now read the source record with a plain `SELECT *` and copy the stored values. That is how stock Contao avoids the same trap: the back end never reads a record through the model layer — `DataContainer::preloadCurrentRecords()` runs a plain `SELECT *` over DBAL, and `DC_Table::copy()` takes its source row from there via `getCurrentRecord()`, which is why copying inside the back end was never affected. The shared `CopiesSourceRows` trait covers the nine copy loops across `PageCloner`, `NewsArchiveCloner`, `CalendarCloner` and `FaqCategoryCloner`; a test fails if a cloner goes back to `Model::row()`.

  **What this deliberately does not change:** read commands still report a `tinyint` column as `true`/`false`. Mapping `tinyint` to boolean is Contao's convention rather than a defect — its own DCA uses `smallint(5)` and `int(10)` for numbers and reserves `tinyint` for flags, and the cast table is generated from the DCA (`ContaoCacheWarmer::generateColumnCastTypes()`), not from the live schema. Returning raw values instead would make `published` come back as `"1"` rather than `true`, putting this bundle at odds with the back end and every other consumer. A column that stores a number and is declared `tinyint` is mis-declared, and the fix belongs in the DCA that owns it. A cloner is the exception, because it has to reproduce stored values whatever their type.

- **`record:clone` discarded `--modifications` it did not accept, in silence.** Anything outside a cloner's allow-list was dropped with no error, no warning and nothing in the response. A call carrying `{"published":"","hide":"1"}` therefore produced two pages that inherited `published = 1` from their source and were publicly reachable for about three minutes; the command had said `status: ok`.

  Every cloner response now carries `ignored_modifications`, always present and empty on a clean call, so a caller can tell an applied override from a discarded one. The `--modifications` description names each cloner's accepted fields and states that `alias` is never taken from there — it is always regenerated from the title with a uniqueness suffix, which was equally undocumented.

- **`published` and `hide` are now accepted modifications for `tl_page`.** "Clone it, but do not put it live yet" is the normal case, not the exception: the cloned content elements are already forced to `invisible = '1'` for exactly that reason, and the page itself had no counterpart. `hide` covers the case after that — a clone that will be published but has to stay out of the navigation, such as a test variant or a page reachable only by its URL; without it that took a second write, with the page sitting in the menu in between.

  Both are normalised to `'0'`/`'1'` first. Callers write `""` for "off", and an empty string in a `tinyint NOT NULL` column is the write that had to be fixed in v0.2.10 — extending the allow-list without normalising would have reintroduced it.

  The allow-list now follows a stated rule rather than accreting field by field: **an override is accepted when it controls whether and where the clone becomes visible.** `protected` and `groups` are deliberately excluded — those are access control, and a `protected: ""` on the clone of a protected page would expose its content, which is what the allow-list exists to prevent. A test pins the policy in both directions, including the invariant that every normalised flag is also whitelisted.

- **Read commands returned binary file references, destroying them on the way out.** A `fileTree` column holds Contao's 16-byte binary UUID. The read path handed it straight to `json_encode()`, and `JSON_INVALID_UTF8_SUBSTITUTE` replaced every byte that is not valid UTF-8 with U+FFFD, so `contao:page:read <id>` answered with `"navigationImage": "GW<FFFD>V+8<0x11><FFFD><FFFD><NUL><NUL>(<FFFD>T"`. The reference was gone before anything left the server; the database and the transport both had it intact.

  A caller could therefore not tell which file a record points at. It also crashed contao-ai-cli on a cp1252 console.

  `AbstractModelReadCommand::convertFileTreeFieldsToUuid()` is the missing inverse of `AbstractWriteCommand::convertFileTreeFields()`, which has converted UUID strings to binary on write since v0.2.1. DCA-driven, handles `multiple` fields, and leaves anything that is not a binary UUID alone.

### Added

- **`--ids` on every entity update command.** `contao:page:update --ids=39,40,41 --set noSearch=1` applies the same values to many records in one invocation. Inherited by all `AbstractModelUpdateCommand` subclasses, so page, news, event, FAQ, article and content all have it.

  Setting one field on 174 pages previously took about four minutes: 1.4 s per record, of which 0.67 s was establishing the SSH connection and nothing else. The only alternative was `bridge rewrite`, an LLM loop that bills API tokens to write a constant.

  **Each record keeps its own version and its own system-log entry** — the audit trail is the reason writes go through the console at all, and it is not what was slow. Only the connection is shared. The response is a summary (`total`, `succeeded`, `failed`, `ids`, `errors`) and the exit code is non-zero when any record failed, so a shell loop notices. A malformed entry in the list is named and refused rather than skipped: a silent skip is exactly how a bulk run can look successful while changing one record out of 174.

  The ID argument stays a single-record path with an unchanged response shape; giving both is an error, as is giving neither.

### Notes

Suite: `vendor/bin/phpunit` → 202 tests, 18 skipped, 0 errors (158 before).

## v0.2.14 - 2026-08-25

### Added

- **`--operator` on `contao:version:restore` and `contao:template:write`.** Both wrote the shell user into `tl_log.username` no matter who was acting. That was harmless before v0.2.11, when nothing reached the system log at all; now it is a wrong name in the audit trail. It also failed quietly rather than loudly: contao-ai-backend-bundle only passes `--operator` to commands whose definition declares it (`AbstractCoreCommandTool::runCommand()`), so a missing option costs the attribution without raising anything.

  The option, its description and the `$_SERVER['USER']` fallback now live in one `OperatorOptionTrait`, shared by the four commands that do not extend `AbstractWriteCommand` — `version:create` and `record:clone` had their own copies of the same three lines.

- **A label for `CLI` in the back end's origin filter.** `tl_log.source` is rendered through a reference lookup; Contao ships `BE` and `FE`, so a console write showed as the raw string. The bundle now carries `contao/languages/{en,de}/tl_log.xlf` with `tl_log.CLI` → *Command line* / *Kommandozeile*. This is the first `contao/` resource directory in the bundle; nothing else was needed to make Contao find it.

### Changed

- **The test suite is no longer red by design.** Every plain `vendor/bin/phpunit` reported 17 errors - all of them `RuntimeException: The Symfony container is not available` from tests that resolve a Contao model. That is a documented consequence of running without `CONTAO_ROOT` (see `tests/bootstrap.php`), but a suite that is red on purpose is a suite nobody reads: the next real regression arrives as error number 18 and looks like the weather.

  They are now skipped instead, with the reason and the fix in the skip message. Same information, and a failure stays visible as a failure. The guard checks whether a container is actually there rather than whether `CONTAO_ROOT` is set, because the container is what the test needs; who supplied it is beside the point.

  Before skipping anything, all 17 behaviours were verified against a live container, so the skip is not hiding a defect.

  `README.md` now documents both test modes; they were only described in a docblock nobody opens.

### Notes

Verified live on Contao 5.7.11: `version:create`, `version:restore` and `template:write` with `--operator webwerkwien` all land in `tl_log` under that name (`CLI`/`GENERAL` and `CLI`/`FILES` respectively), and `System::loadLanguageFile('tl_log')` resolves `CLI` to *Command line* in English and *Kommandozeile* in German. Test template, version rows and the patched vendor files were removed afterwards.

Suite: `vendor/bin/phpunit` → 158 tests, 18 skipped, 0 errors. `CONTAO_ROOT=… vendor/bin/phpunit` → no skips.

## v0.2.13 - 2026-08-25

### Fixed

- **Macro-bridge writes were labelled `FE`.** v0.2.12 decided the `tl_log.source` column on "is a request running", which is the wrong question. contao-ai-cli's macro bridge posts to `/_ai_cli/macro`, deliberately routed outside `/contao/*` so the back-end firewall cannot redirect it - so it carries no backend scope, and `ContaoTableProcessor` filed the CLI under `FE`.

  The test is now `ScopeMatcher::isBackendRequest()`, the same one the processor itself uses: a real back-end request is handed back to Contao (`BE`), everything else - console and bridge alike - is `CLI`.

  Verified on the console; the back-end and bridge branches are read from Contao's `ContaoTableProcessor` and the bridge route definition rather than measured.

## v0.2.12 - 2026-08-25

### Fixed

- **Back-end writes were labelled `CLI`.** v0.2.11 hard-coded `tl_log.source` to `CLI`, which is right for a console write and wrong for everything else: contao-ai-backend-bundle runs these very commands in-process during a back-end request (`AbstractCoreCommandTool::runCommand()`), so an editor's change through the AI chat was attributed to the console.

  `SystemLog` now sets the source only when there is no request. With it left null, `ContaoTableProcessor` reads the request and fills in `BE` (or `FE`) itself - the same answer Contao gives for any other back-end write. Shipped in v0.2.11 and found the same day, before any back-end write had been made against it.

## v0.2.11 - 2026-08-25

### Added

- **Every write now appears in Contao's system log (`tl_log`).** Until this release nothing this bundle did was visible in the back end, and the log line it *did* write went nowhere: `outputSuccess()` logged through the plain app-channel `LoggerInterface`, and in a Managed Edition that channel reaches neither `tl_log` nor `var/logs`. `grep -r "contao-ai-core-bundle audit" var/logs/` returned zero hits, and `tl_log` held nothing but cron and back-end entries. Two graphics had been swapped through the CLI; the only trace left was a `tstamp` on `tl_files`.

  Reaching `tl_log` takes two things, and the bundle had neither. The entry must go through a `contao.*` Monolog channel, which Contao's `LoggerChannelPass` decorates with its `SystemLogger`; and the log context must carry a `ContaoContext`, because `ContaoTableHandler::handle()` returns early without one. The new `Service\SystemLog` does both. It passes its own context rather than letting the decorator build one, because `ContaoTableProcessor` only fills what is still null - and on the console there is no request and no security token, so an auto-built context would land as `username = N/A`, `source = FE`.

  Covered: every command through `AbstractWriteCommand::outputSuccess()` (create, update, delete, publish), plus `contao:template:write`, `contao:version:create`, `contao:version:restore` and `contao:record:clone`, which have their own success paths.

  `contao:version:create` is a special case worth naming: Contao writes *"Version X of record ... has been created"* whenever its own `Versions` class runs, but `VersionManager` writes `tl_version` directly and so bypassed that line entirely.

- **`tl_log.source` is `CLI` for console writes.** Contao itself only ever writes `BE` or `FE`. A console write is neither, and calling it `BE` would be a lie in the one column an operator reads to ask "did a person do this?". The back-end filter falls back to the raw value when no translation exists, so it shows as `CLI` rather than a translated label.

  Attribution follows what the command was given: `--operator` when the backend bundle passes a Contao username, otherwise the shell user. `action` is `GENERAL` for records and `FILES` for the file, folder and template commands.

### Notes

Failed commands are still not logged. A rejected `--set` changed nothing, and logging validation errors would bury the real writes.

Verified live on Contao 5.7.11 (Managed Edition): `page:create`, `page:update`, `page:publish`, `page:delete`, `version:create` and `folder:create` each produced exactly one `tl_log` row with `source=CLI`, the right action, the operator as username and the command name in `func`. Test records and the test folder were removed afterwards, `tl_version` and `tl_undo` left with no orphans.

## v0.2.10 - 2026-08-24

### Fixed

- **`page:publish <id> unpublish` and `comment:publish <id> unpublish` threw instead of unpublishing.** Both wrote `''` into `published`, which is `tinyint(4) NOT NULL`. An empty string is not a falsy tinyint, it is an invalid one: a lax server silently coerces it to 0, a server running `STRICT_ALL_TABLES` / `TRADITIONAL` raises `SQLSTATE[22007] Incorrect integer value: ''`. Publishing worked, so only one of the two directions was ever broken - and only on strict servers.

  The value now comes from a shared `AbstractWriteCommand::booleanFlag()`, so the reason is written down once rather than duplicated into the next command that needs a boolean column.

  Same shape as the `invisible = ''` bug fixed in v0.2.1, and the answer to the follow-up left open in [#1](https://github.com/webwerkwien/contao-ai-core-bundle/issues/1): the create commands do **not** share the pattern, these two publish commands did.

### Notes

Verified live on Contao 5.7.11 with `sql_mode=TRADITIONAL,STRICT_ALL_TABLES`: both directions return `{"status":"ok","published":true|false}` and the column holds 1 or 0.

## v0.2.9 - 2026-08-24

### Fixed

- **`tl_undo.pid` carried the record's author instead of the user who deleted it.** That column means "the backend user who performed the deletion" - `DC_Table::delete()` writes `BackendUser::getInstance()->id` - and the undo module filters on it for everyone who is not an admin. Writing the author put the entry into the undo list of whoever happened to write the record, and left it at 0 on the tables that have no `author` column (`tl_page`, `tl_content`), where only admins could then see it.

  `tl_undo.pid` is now the Contao user behind `--operator`, which the backend bundle already passes on every write command. A plain CLI deletion has no backend user and stays at 0, so it remains admin-visible - that is the honest value rather than an arbitrary attribution.

### Changed

- `resolveAuthorId()` is now a thin wrapper over the new `resolveOperatorUserId(int $fallback)`. The fallback differs by purpose: `author` on create keeps id=1 so a byline is never empty, while `tl_undo.pid` falls back to 0.

### Notes

Verified live on Contao 5.7.11: deleting without `--operator` writes `pid=0`, deleting with `--operator j.wilson` writes that user's id, so the entry appears in their own undo list.

## v0.2.8 — 2026-08-24

### Fixed

- **Deleting a record left its children behind as orphans.** `AbstractModelDeleteCommand` called `Contao\Model::delete()`, which is a plain single-row `DELETE`. Deleting a page therefore removed the page and left its articles and their content elements in the database — invisible in the back end, and unreachable by anything Contao offers: there are no foreign keys in the schema, and the Automator's fourteen tasks are all `purge*` for caches, logs and tokens. Nothing reclaims an orphan, because Contao prevents them instead, in `DC_Table::delete()`.

  `DC_Table` cannot be called from the console — it runs `denyAccessUnlessGranted(new DeleteAction(...))` and there is no security token on the CLI. The new `RecordCascadeCollector` therefore mirrors its collection step: the whole descendant subtree for tree tables (`tl_page`), recursive descent through the DCA `ctable`, `dynamicPtable` children matched on pid *and* ptable, and `doNotDeleteRecords` honoured. Nested content elements — `tl_content` has `ctable => ['tl_content']` — are included, which the old code missed even when deleting a single element.

- The `tl_undo` snapshot now covers **every** collected row rather than only the record named on the command line, in the `[table => [row, …]]` shape `DC_Table::undo()` expects. Restoring brings the children back with the parent, as it does in the back end.

### Changed

- The delete commands report what they took: `"cascade": {"tl_page": 2, "tl_article": 2, "tl_content": 3}, "rowsTotal": 7`. Silence about a cascade is how the orphans went unnoticed.
- Rows are removed children-first, so an interrupted run cannot leave a parent pointing at rows that are already gone.

### Added

- 10 unit tests for the traversal in `tests/Service/RecordCascadeCollectorTest.php`, against DCA and row fixtures rather than a live installation: subtree collection, recursive `ctable` descent, `dynamicPtable` discrimination, nested content, `doNotDeleteRecords`, self-referencing rows, and root-table ordering.

### Notes

Verified live on Contao 5.7.11: a disposable page tree (2 pages, 2 articles, 3 content elements of which one nested) deleted in one call — `rowsTotal: 7`, zero orphans afterwards, and the single `tl_undo` entry replayed all seven rows back into place across all three tables.

Affects the browser chat as much as the console: `page_delete` and its siblings in contao-ai-backend-bundle run through these same commands.

`tl_undo.pid` still carries the record's author rather than the deleting user, so on tables without an `author` column the entry is admin-only. Known and accepted.

## v0.2.7 — 2026-08-13

### Fixed

- Removed the `imagedestroy()` calls in `FileProcessCommand`. GD resources became `GdImage` objects in PHP 8.0 and are released by the garbage collector, so the calls have had no effect since then — and **PHP 8.5 deprecates the function**, which made the bundle emit deprecation notices on a version its own `php: ^8.2` constraint covers.

### Notes

The suite was run across the supported PHP range for the first time, against Contao 5.3.49 (the declared `^5.3` minimum): PHP 8.2, 8.4 and 8.5 all give 126 tests and 200 assertions, with 8.5 now free of deprecations. PHP 8.3 could not be covered locally — winget's package returns a 404 for the archived build.

Testing against 8.2 requires Composer to resolve for that platform (`composer config platform.php 8.2.33 && composer update`); dependencies resolved under 8.4 pull in packages requiring `>= 8.4.1`, and the generated `platform_check.php` then aborts. Note that Contao 5.7.9+ itself requires `php: ^8.3`, so PHP 8.2 is only reachable in combination with Contao 5.3–5.6.

## v0.2.6 — 2026-08-13

### Changed

- `user:update` and `member:update` validate the requested fields **before** loading the record. A rejected field no longer depends on whether the account happens to exist, and the guard stays reachable without a database — which is what made it testable at all. Visible difference: updating a non-existent user with a disallowed field now reports `Field(s) not allowed` instead of `User not found`.

### Added

- Tests for both allow-lists, replacing four placeholders that had been marked incomplete since the first release. They pin the privilege-escalation guard: `admin`, `password`, `secret` and `useTwoFactor` must stay out of the backend-user list, `password`, `activation` and `secret` out of the member list, while ordinary profile administration remains available.
- `CHANGELOG.md` — reconstructed from the git history back to v0.1.0.

## v0.2.5 — 2026-08-13

### Changed

- `export-ignore` keeps development-only files out of the distributed package — `composer require` no longer pulls the test suite and PHPUnit configuration into the consumer's `vendor/`.
- Corrected the `.gitattributes` header comment: `text=auto eol=lf` normalises line endings but does **not** strip a UTF-8 BOM, which the previous wording implied. That gap is exactly how a BOM survived in `tests/Service/VersionManagerTest.php` even after v0.1.2 removed the BOMs from the command files.

### Added

- The PHPUnit suite runs for the first time. It never had: the BOM above made one test file unparsable, the Contao plugin bundles were missing from `require-dev`, and `$GLOBALS['TL_MODELS']` was never seeded.
- `tests/bootstrap.php` has two modes — plain unit run, or `CONTAO_ROOT=/path/to/contao vendor/bin/phpunit` which boots that installation's kernel so the model-driven tests get a real container and database. Against Contao 5.7.11: 114 tests, 183 assertions, 0 errors.

## v0.2.4 — 2026-08-13

### Fixed

- **`tl_news.headline` was stored as a serialized `{value, unit}` payload instead of plain text.** That column is the news *title* — Contao's DCA declares `inputType 'text'` on a `varchar(255)` and renders the value verbatim, so affected entries showed the raw `a:2:{s:5:"value";…}` string in the back end listing, the RSS feed and the front end. Only `tl_content.headline` is a genuine `inputUnit` field. The bug survived because `NewsReadCommand` deserialized the same payload on the way out, so reading a record back looked correct. See [#3](https://github.com/webwerkwien/contao-ai-core-bundle/issues/3).
- `news:create` no longer accepts `--unit`; `tl_news` has no headline level.

### Added

- `contao:news:repair-headlines [--dry-run]` unpacks legacy rows written by earlier versions. Idempotent — values that do not deserialize into an array with a `value` key are left untouched, so it is safe on clean installations and on repeated runs.

## v0.2.3 — 2026-07-26

### Added

- Generic `inputUnit` support: a `<field>_unit` companion (`--set headline_unit=h1`) or a JSON value (`--set 'headline={"unit":"h1","value":"…"}'`) sets the heading level, validated against the DCA options. Covers `content:create`/`content:update` and the news commands, replacing the previously hard-coded per-command logic. Prompted by a question in the Contao community forum.
- Canonical serialisation order `['value' => …, 'unit' => …]`, byte-identical to Contao's own SQL default.

## v0.2.2 — 2026-07-25

### Fixed

- `file:process` guards against `getimagesize()` returning `false` for corrupt uploads, which previously produced "Trying to access array offset on bool" warnings that could contaminate the JSON output.

## v0.2.1 — 2026-07-25

### Added

- `contao:file:write` returns the file `uuid` and syncs new files into the DBAFS directly (`Dbafs::addResource`) — a separate `contao:filesync` is no longer needed.
- String→binary UUID conversion for all `fileTree` DCA fields (`singleSRC`, `multiSRC`, …), so CLI-created records resolve file references exactly like back end ones.

### Fixed

- `content:create` wrote `invisible = ''`, which aborted every insert under MariaDB's strict SQL mode on an integer column.

## v0.2.0 — 2026-05-03

### Added

- Macro layer: `contao:record:clone` with plugin-aware cloner registry (news archive, calendar, FAQ category, page trees including articles and nested content), and `contao:record:list` — a table-agnostic listing with filters, pagination and curated default columns.
- Ownership fields are filled on create (`author`, `cuser`) instead of defaulting to the admin.

### Fixed

- Stable ordering in record/news listings (secondary `id DESC` tie-breaker, full timestamp on `news.date`) so "the newest entry" stops being undefined on same-day ties.
- `tl_content.headline` is serialised as an input-unit payload on both create and update.

## v0.1.4 — 2026-04-26

### Added

- Delete commands snapshot the record into `tl_undo` first, so deletions made through the bundle are recoverable via the standard back end "restore" flow.

## v0.1.3 — 2026-04-26

### Added

- `user:update` accepts the `username` field.
- `.gitattributes` enforcing LF line endings.

## v0.1.2 — 2026-04-26

### Fixed

- Removed UTF-8 BOMs from the PHP command files.
- Added the missing `Command` use statement to ten commands.

## v0.1.1 — 2026-04-24

### Changed

- Removed `roave/security-advisories` from `require-dev` — a library must not constrain its consumers' dependency resolution.
- Package metadata (authors, keywords, homepage, support links); internal planning documents removed from the public repository.

## v0.1.0 — 2026-04-24

Initial public release (beta, MIT).

### Added

- Console commands for agent-driven CRUD across `tl_user`, `tl_member`, `tl_page`, `tl_article`, `tl_content`, `tl_news`, `tl_calendar_events`, `tl_faq`, `tl_comments`, plus file and folder operations.
- Read commands returning full records as JSON, including layout inheritance resolution in `page:read`.
- Template commands enforcing Contao's naming and placement conventions (`override` / `partial` / `variant`).
- Version history commands (`version:list`, `read`, `restore`, `create`) built on direct Doctrine DBAL access — `Contao\Versions` requires an authenticated back end session and is unusable from the CLI.
- Write commands create `tl_version` snapshots so CLI edits appear in the record history like back end edits.
