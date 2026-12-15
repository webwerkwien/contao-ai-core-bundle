# contao-ai-core-bundle

Contao 5 console commands for agent-driven CRUD. This is the **execution layer**
for both clients: the in-browser agent of `contao-ai-backend-bundle` and the
Python `contao-ai-cli` over SSH. Nothing here talks to a model; it exposes
Contao's own write paths as commands an agent can call.

## Commands

```bash
composer ci        # the gate — PHPStan level 6 then PHPUnit, both must pass
composer phpstan   # static analysis alone
composer phpunit   # tests alone
```

`composer ci` needs no extra flags. The memory limit PHPStan requires and the
`allow-plugins` entry it needs are both in the repository — if the command asks
you for either, something is wrong with the checkout, not with your invocation.

> ⚠️ **Read the whole output, not just the last line.** This package is large
> enough that PHPStan analyses it in worker processes. When one of those dies,
> the run still ends with a count — and a count is what `tail` and `grep` show
> you, while the reason stays further up.
>
> When static analysis was introduced here, that count was
> `[ERROR] Found 4 errors`. For 210 files it read like a well-kept package. It
> was a crash: PHPStan 1.x is not PHP 8.4 compatible in its workers, and it said
> so only in lines nobody had scrolled to.
>
> **The pinned `phpstan/phpstan: ^2.1` is the fix for that**, and it is why the
> constraint is not loosened casually: 2.x prints *Result is incomplete because
> of severe errors* when a worker dies, so the failure announces itself. The
> habit stays useful anyway — the number is still the last thing on screen, and
> a plausible number is more dangerous than an implausible one. `2 of 56` invited
> a second look. `4 of 210` did not.

## Verifying your work

Run `composer ci` before reporting any task complete, and paste the output.
Read the result before committing — never run it and the commit in one chained
command; a red run commits anyway.

Healthy output has two halves, PHPStan first and PHPUnit second:

```
 [OK] No errors

OK, but some tests were skipped!
Tests: …, Assertions: …, Skipped: …
```

The skips are expected — they are the tests that need a booted Contao framework
and skip themselves without one. The counts are deliberately not written down;
they change with every commit, and a documented figure would be wrong by the
next one. What must hold is the shape: `[OK] No errors`, then `OK`.

A failure is a failure — fix the code, never the test. And where PHPStan calls a
defensive check redundant, read the entry in `phpstan.neon.dist` before removing
it: several of those guards exist because a declared type is a promise the
runtime does not keep.

**Test doubles return what the real thing returns.** A `Connection::quoteIdentifier()`
double returns `` `name` ``, not the name: the first undo fix of v1.8.1 handed onundo the
insert's quoted keys, `$row['id']` was empty, and the test passed because its double did
not quote. Rows from DBAL are strings, not ints.

**A command that needs a booted framework is skipped here — prove it on a real Contao
installation.** A mutation
in such a path survives `composer ci`. Where you can, load the DCA only when missing
(`isset($GLOBALS['TL_DCA'][$table]['fields'])`) so a test can seed it and run the command
itself.

**For a bug fix, write the failing test first.** Reproduce the bug as a test, run
it, confirm it fails for the reason you expect, and commit that test before
touching the implementation. Do not edit test files while making the fix.

## Conventions

- **Agent-neutral.** `AGENTS.md` is the one guide for every coding agent; `CLAUDE.md`
  only imports it. Nothing here may depend on one coding agent: no agent-specific instructions,
  paths or file names in the guide, the tests or the code — the `CLAUDE.md` shim that
  only imports this file is the one exception.
- **No internals in the CHANGELOG** — nor in the GitHub release notes, which copy it: no names, no review or
  acceptance tags, no servers or hosts, no test data, no keys or key IDs. Only what changes for the people using
  the bundle.
  Removing internals is not announced either: nothing like "no longer refers to" or "removed internal
  references" — that says there were some, and the diff between the tags shows them. Done with a regular
  release, it goes unmentioned; on its own, the entry reads "Overhaul of code comments and the agent guide."
- **Every tracked file is public, and English.** Code, comments, tests, test data, docs and commit messages
  carry no internals either: no names of people or clients, no servers, hosts or paths on them, no data
  from real sites (field names, page IDs, aliases, e-mail addresses — use neutral examples and
  `example.com`), no review or acceptance tags, no references to private notes, plans or project files.
  A reason belongs in the comment as a plain statement, not as a pointer elsewhere. Comments and docs are
  English even where a file still has German ones; German stays only where the content is German by nature
  (language files, Contao's German messages as test data, German sample text for editors).
- PHP 8.2+, `declare(strict_types=1)` in every file, `Command::SUCCESS` rather
  than `return 0`.
- A write goes through Contao's record writer, never through raw SQL — that is
  what produces the `tl_version` entry the whole bundle exists for.
- **A table name is checked with `Service\Dca\TableName::isValid()`, never against
  `tl_`** (v1.9.2). Extensions name their tables as they like — the Catalog Manager
  refuses `tl_` for its catalogs — and whether a name is a Contao table is the DCA's to
  say. A `tl_` pattern made every catalog unreachable for `record list` and made
  `undo restore` delete entries it had skipped. Theme archives and example websites
  still ask for `tl_` on purpose: they hold Contao's own tables only. `FileUsageFinder`
  does too, and that one is open — an extension table with a file field is not searched
  (it would also need the extension's DCA on the console, see the CHANGELOG of v1.9.2).
- Log labels are bilingual: `contao/languages/de/tl_log.xlf` and `en/`, same ids
  in both. Console output is English — it addresses agents and developers, not
  editors. (Where exactly that boundary runs has not been decided; ask before
  translating command output.)
- Every scanning test needs a counter and at least one known non-match. A search
  that finds nothing passes exactly like one that finds everything.
- **A refusal is thrown as `\InvalidArgumentException`** — exactly that class, not a
  subclass — for a page tree rule, an input check, a record that is not there. Every
  other exception counts as a defect, Symfony's own `InvalidArgumentException` subclasses
  (Console, DependencyInjection, Finder) included: they mean a programming error. Where
  an exception is caught and answered with its own message (`JsonErrorBoundary`, a clone,
  each record of a bulk update), the answer carries `"exception": "<ShortClassName>"`
  next to `message`, `code` and the exit staying 1 (v1.3.0). The backend bundle turns that
  field into a bug report, the CLI too. So throw a new refusal as
  `\InvalidArgumentException`, or it reads as a crash; `JsonErrorBoundary::defectOf()` is
  the one place that decides. Commands that catch a failure and explain it in their own
  words stay without the field — a partial success ("deleted, but tl_files could not be
  updated — run contao:filesync") as well as `undo:restore`, `dca:palette` and
  `news:repair-headlines`.

## What `--set` refuses

Every write command runs the caller's fields through `convertFields()` before
anything reaches the database. These rules refuse rather than write, each of them
a rule Contao has in the DCA and loses when a write goes around `DC_Table`:

| rule | refuses |
|---|---|
| `refuseUnknownFields()` | a field that is not a column of the table |
| `refuseInvalidValues()` | a value failing the field's `eval.rgxp` |
| `refuseWidgetLimitViolations()` | **from v0.27.0** — a value breaking the widget's other limits: `eval.maxlength` (for `text`/`textarea` without one: the column's `sql.length`, as the widget does), `minlength`, `minval`, `maxval`, `nospace`. Checked like `Widget::validator()`: on the trimmed value, never on an empty one or on `0` for lengths, on the same parts as `rgxp` (a list — serialized or comma form — entry by entry), never on a `password` field |
| `refuseInvalidBooleans()` | anything but `1`, `0` or empty for a `sql.type => boolean` column |
| `refuseInvalidOptions()` | a value not in the field's declared `options` list |
| `refuseUnknownSelectorValues()` | **from v1.6.1** — a value of a palette selector (`select`/`radio` in `__selector__`, `type` of pages, content elements, modules, form fields, `source` of news/events) whose options come from a callback, held against `OptionsResolver`. The record's current value and a blank where the field offers one pass; an unresolvable list refuses nothing. The refusal names the values and the lookups `contao:dca:options` / `contao:dca:palette` — CLI and backend translate those names into their own |
| `refuseTakenUniqueValues()` | a duplicate in a `eval.unique` field |
| `refuseMissingParent()` | **from v0.27.0** — a `pid` with no record in the parent table, on create and on `--set pid=` / `ptable=`. The parent comes from the DCA: the record's `ptable` for `dynamicPtable` (tl_content), else `config.ptable`; a tree without `ptable` (tl_page) points into itself and allows `0`, but not a move below the record itself or its own subpages. An empty `pid` counts as `0`; a `ptable` naming no existing table is refused as such. Tables with neither are not checked |
| `refuseUnstructuredValues()` | **from v0.12.0** — a value that is not a serialized array for a field whose widget stores one (`moduleWizard`, `sectionWizard`, `rowWizard`, `imageSize`, … — 14 input types). Runs **after** the conversions, so a short form that becomes an array (`options="red\|green"`) passes |
| `refuseNonNumericValues()` | **from v0.28.0** — text for an integer column (`int`, `bigint`, … in string or Doctrine form) or for a field with `rgxp` `date`, `time` or `datim`, whatever its column (`tl_news.start` is a `varchar(10)` holding a timestamp). Empty passes. For a date the message names the timestamp the text stands for on this server; on `tl_calendar_events` it points at the date and time options. Runs last, on the values as they will be written |

All of them answer with `{"status":"error"}` and exit 1, and nothing is written. (Two more
refuse in the same place and are described elsewhere: `refuseInvalidFileTreeValues()` and
`refuseUnknownTemplates()`.)

> 🔴 **Why the newest exists.** Without it, `--set startTime=17:30`
> on an event ended in `DriverException: Data truncated for column 'startTime'` — the
> database the only thing to object. On a text column nothing objects at all:
> `--set start=2026-10-01` on a news entry would have been stored as that string.

## Values are encoded as the back-end form encodes them (v1.19.0)

`convertFields()` ends with `InputEncoding::encodeFields()`: every value is stored the way
`Widget::getPost()` would have stored it, on Contao 5 with `Input::encodeInput()` and the mode
the widget derives (`useRawRequestData` → as given; `preserveTags` and the option widgets →
`encodeNone`; `allowHtml`, implied by `rte` tinyMCE / `ace|html` → `sanitizeHtml`;
`decodeEntities` → `encodeLessThanSign`; else `encodeAll`), insert tags not encoded. On Contao 6
only `allowHtml` fields are filtered, everything else stays raw — that version encodes on
output. Serialized arrays (inputUnit, lists) are encoded entry by entry.

Why: Contao 5 prints text fields raw in back-end lists and legacy templates, relying on the
encoding at input. A news headline written with `<img onerror=…>` before v1.19.0 was live
markup in the news archive list.

Rules that follow from it:

- **Plain text is decoded before it is encoded** (`html_entity_decode`), so a value read back
  in its stored form and written again stays the same. Rich text and preserved values are not
  decoded. **Encoded braces stay encoded** (`&#123;`, `&lbrace;`, … → `&#123;`): the front end
  stores `{{` from a form that way, and decoding it would make a visitor's text an insert tag.
- **`sanitized` is reset at the start of every run** (`execute()`), like the other reports: a
  command instance serves several runs in the chat and in `contao:ai:apply`.
- **`refuseEncodedLengthViolations()`** measures the encoded value against `maxlength` (or the
  column's length), as `Widget::validator()` does on Contao 5. Lists are left to the widget check.
- **`refuseTakenUniqueValues()`** checks the raw and the encoded form: back-end records hold the
  encoded one, records written before v1.19.0 the raw one.
- **`sanitized`** in the answer names the tags and attributes the HTML filter removed, per field.
  Line breaks and quotes the filter normalises are not reported.
- **Paths past `convertFields()`** encode on their own: `contao:file:meta` (meta values and
  direct columns) and the cloners (`partitionModifications()` takes the table). A new write path
  that does not use `convertFields()` has to do the same.

## Event dates are derived, as in the back end (v0.28.0)

An event stores its days (`startDate`, `endDate`) and the moments the front end works
with (`startTime`, `endTime`, `repeatEnd`); every list asks `endTime >= now`. The back end
derives the second set in the `adjustTime()` onsubmit callback, which this write path
does not run. `Service\Calendar\EventTimes` mirrors it line for line (identical in
Contao 5.3, 5.7 and 6.0) and runs on `event create` and on every `event update` that
touches a date, time or recurrence field:

- all day: `startTime` = start date 00:00, `endTime` = last day 23:59:59, one-day events keep no `endDate`
- `addTime`: the time of day of `startTime`/`endTime` on the start and end day
- an `endDate` not after the start becomes the start; `repeatEnd` follows `recurrences` × `repeatEach`

`event create` and `event update` take `--startDate`/`--endDate` (`Y-m-d`) and
`--startTime`/`--endTime` (`H:i`, which sets `addTime`). `EventTimes::refusal()` refuses
what the back end's form cannot produce: an emptied `startDate`, a `startTime`/`endTime`
on an event without `addTime`, and `addTime` turned on without a start time. `event create` has no end-date
default any more: until v0.27.0 it was the day of the call, so an event created without
one ended that day and dropped out of "upcoming events" at once.

## Created records get the DCA defaults (v0.28.0)

`DC_Table::create()` fills every column that has a `default` in the DCA before its
INSERT; `preparedFields()` now does the same on create (never on update), after the
caller's values are converted and checked, raw as the back end inserts them
(`AbstractWriteCommand::dcaDefaults()`). A closure default that cannot run on the
console — the `author` defaults read the logged-in back end user — is skipped; the
commands set those fields themselves. Two more deliberate differences from `DC_Table`:
a `null` default is skipped (the column default applies), and virtual fields (5.7+) get
none — only real columns (written since v1.6.0, see `Service\Dca\VirtualFields`, but not
defaulted). Without them a
subscribe module had no `nl_subscribe` mail text and the first front end subscription
answered HTTP 500; a created layout had no modules.

⚠️ **Defaults read from `$GLOBALS['TL_LANG']` need the language file before the DCA.**
The DCA file evaluates them when it is included, and a DCA is included once per
process. `module create` therefore loads `tl_module`'s language file first; a command
that needs another language-dependent default must do the same before anything loads
that table's DCA. Texts come in the console's language (English unless configured).

## Create answers carry the alias (v0.28.0)

`article`, `news`, `event`, `faq` and `newsletter create` answer with `alias` next to the
id, as `page create` did already. FAQ questions get Contao's alias for the first time;
until v0.27.0 they had none and the reader linked to `/faq/21.html`.

## Restoring a calendar, archive, category or channel (v0.28.0)

`undo restore` invalidates the tags of every record it brings back. For a calendar, news
archive, FAQ category or newsletter channel that is not enough: Contao's list modules drop
a container that does not exist and return **before** tagging the page with it
(`ModuleEventlist` and its twins). A list visited while the container was deleted is
cached without any tag the restore could reach. The answer then carries a
`cacheWarnings` entry naming the container; `cache clear` fixes it. Restoring a single
entry is not affected — its container was there and tagged the page.

> 🔴 **Why the two newest exist.** In v0.26.0 `member create --username "anna muster"`
> was stored where the back end says "no spaces allowed", a username over 64 characters
> ended in a database error or was cut off, and `content create --pid 99999` stored an
> element below an article that does not exist — reachable from no list, removed by no
> cascade.

> 🔴 **Why the sixth exists.** Up to v0.11.0 `layout update 25 --set modules=66`
> answered `ok` and stored the string `66` — the layout lost its module list and
> rendered nothing, with no error anywhere. Measured on Contao 5.7.13. For a
> wizard field pass Contao's own form:
> `modules=a:1:{i:0;a:3:{s:3:"mod";s:2:"66";s:3:"col";s:6:"header";s:6:"enable";s:1:"1";}}`.
> `eval.multiple` is not covered on purpose — with `eval.csv` such a field stores a
> comma-separated string.

> ⚠️ **Booleans take `1` or `0` — not `true`, `yes` or `on`.** From v0.7.0 those
> are refused with a message naming the field. This is stricter than it looks
> necessary, and the reason is Contao 6: it casts a value into the column's
> declared type instead of letting the database refuse it, so
> `--set published=vielleicht` became `published=true` and reported success.
> Measured — on Contao 5.7.13 the same input was an error, so this
> is a Contao-6-only silent failure. An empty value (`--set published=`) is
> accepted and means 0, because that is what an unchecked checkbox submits.

### `eval.rgxp` applies to the parts the widget checks (v0.14.0)

`refuseInvalidValues()` never holds a rule against a serialized whole or a comma list.
`rgxpParts()` hands it what Contao's widget would validate:

| widget | rgxp applies to |
|---|---|
| `inputUnit` | the value — the unit goes against `options` |
| `imageSize` | width `[0]` and height `[1]` — `[2]` is a size ID or mode |
| `timePeriod` | the value — the unit goes against `options` |
| `text` with `eval.multiple` | every entry, comma list or serialized |

> 🔴 Up to v0.13.0 only `inputUnit` was split. No image size could be set on an element
> (a bare `6` is refused as unstructured, the serialized triple failed `natural`), and
> `playerSize`, `mooClasses`, `contextLength` and the mandatory `tl_form_field.size` could
> not be written in any form. See `RgxpPartsTest`.

### Page URLs follow Contao's back-end rules (v0.15.0)

`PageUrlGuard` keeps page create, update and clone to what `PageUrlListener` enforces in
the back end. Each of the three writes **in a transaction and checks afterwards**; a
refusal rolls the write back, version and log entry included.

| rule | how |
|---|---|
| no second root with the same `dns` and `urlPrefix` (an empty prefix is a prefix) | Contao's own query from `validateUrlPrefix()`, verbatim — identical in 5.3, 5.7, 6.0 |
| no second page at the same URL | **Contao's `generateAlias()` is called**, not rebuilt — it compares whole URLs through the router |

**Similar aliases are a hint, not a refusal** (v0.20.0). Contao's back end saves a second
page with alias `index` under the same root and shows only *"the following pages have a
similar alias that may conflict"* (`PageRoutingListener::generateRouteConflicts()`). Page
create and update now report the same as `routeConflicts: [{id, title, alias, path}]` —
`PageUrlGuard::routeConflicts()` applies Contao's rule (same domain, routable, same static
URL prefix plus suffix) through `selectRouteConflicts()`, which is testable without Contao.
Up to v0.19.0 the bundle saved such a page silently (checked in the back end). A bulk
`page update --ids` reports them per record,
`routeConflicts: {"<id>": [...]}`. The check runs after the write has committed and never
fails it: anything it throws means no hint, not an error. `generateAlias()` does not catch the `index` case because `RouteProvider` gives
`index` pages an extra `.root` route that its URL match does not see.

`validateUrlPrefix()` itself cannot be called: it goes through `getCurrentRecord()`, which
asks the permission voters and fails without a back-end user. `generateAlias()` needs only
`$dc->id` and reads the stored record — hence check-after-write.

> ⚠️ **`generateAlias()` detaches the model it looks up.** `findWithDetails()` →
> `loadDetails()` removes that instance from the registry and forbids saving it. Holding
> the same `PageModel` and calling `save()` afterwards fails with *"The model instance has
> been detached"*. Load a fresh instance with `PageModel::findByPk()` — once detached, the
> registry no longer holds it — and save through that. v0.15.0 wrote through the
> connection instead; it worked but left the model layer, and was replaced in v0.15.1.

**Cloning a root** accepts `language`, `urlPrefix`, `urlSuffix`, `fallback` and `dns` as
modifications, so the root takes its new language in one step. The cloned page carries
Contao's copy mark (`… (Kopie)`, alias `…-kopie`, in the operator's back-end language
through `Service\Copier\CopyLabel`); the pages below keep their titles, as Contao marks the
pasted record in `copy()` and nothing in `copyChildren()`. Translate them afterwards. A root
cloned onto its source's domain and prefix is refused. Cloned pages get their alias from
`generateAlias()`, as a back-end copy does (`tl_page.alias` carries `doNotCopy`); the cloned
root goes behind its last sibling (`Service\Sorting`).

### Generated aliases are Contao's (v0.17.0)

A create without an alias gets the one Contao's own `save_callback` of the alias field
makes — from the title, with the language and `validAliasCharacters` of the page the
record belongs to, unique as Contao checks it. `Über uns` on a German root is `ueber-uns`.

- **Pages:** `PageCreateCommand` writes an empty alias and asks `PageUrlGuard::generateAlias()`
  after the save, in the same transaction — `PageUrlListener::generateAlias()` loads the page
  by its id. Saved through a fresh `findByPk()` instance (see the detached-model note above).
- **Everything else** (articles, news, events, newsletters, any extension with a
  `generateAlias` callback): `resolveAlias($table, '', $from, record: [...])` calls the
  callback before the write through `Service\Dca\ContaoAlias`, with a `RecordDataContainer`
  that answers `activeRecord` with the fields to be created and `id` with 0. Pass the fields
  the callback reads — `title`/`headline`/`subject` and `pid`.
- A callback that throws leaves the old slug (`StringUtil::generateAlias()`) and says so:
  `aliasWarning` in the answer, a warning in the log. **Never catch it silently** — a
  missing import lands there too and looks exactly like success.

> 🔴 Up to v0.16.0 every create used `StringUtil::generateAlias()`: `über-uns` where Contao
> makes `ueber-uns`, and on a root set to `0-9a-z` aliases the installation forbids. A clone
> of the same page got Contao's `uber-uns-kopie`. Measured on Contao 6.0.

> 🔴 Up to v0.14.0: `page update --set urlPrefix=en` made a second root `example.com/en`,
> `--set alias=packages` a second page at `/en/packages`, and `record clone` of a root left
> two roots on the same domain and prefix — all `ok`. See `PageUrlGuardTest`.

### New records go behind their last sibling (v0.14.0)

A create in a table with `pid` and `sorting` passes `'sorting' => $this->nextSorting($table,
$pid[, $ptable])` to `preparedFields()`: `MAX(sorting)` of the siblings plus 128, Contao's
step. Siblings are the same `pid`, for tl_content also the same `ptable`. As the command's
own value it loses to a `--set sorting=` of the caller. `maxSorting()` is the lookup alone
and may be overridden by a command that has a Doctrine connection.

> 🔴 Up to v0.13.0 pages, articles, content elements and FAQs were created with
> `sorting = 0` — the order on a page was the database's tie-break. Form fields and image
> size items did it right with private copies. `SortingOnCreateTest` now lists all six;
> **a new create command for a sorted table belongs in that list.**

### A moved record goes behind its new siblings (v1.2.0)

An update that changes `pid` (for tl_content also `ptable`) gets `sorting` from
`sortingForMove()`, applied in `AbstractModelUpdateCommand::applyToRecord()` after
`convertFields()`: the same `nextSorting()` as a create. A `--set sorting=` wins, and an
update that keeps the parent leaves the position alone. Up to v1.1.0 a moved record kept
its old number and landed wherever it fell among the new siblings. `SortingOnMoveTest`.

### "Directly behind this sibling": one rule for move and create (v1.12.0)

`SiblingPositions::slotAfter()` places a record behind a sibling the way the back end's
paste does (`DC_Table::getNewPosition()`): halfway to the next sibling, behind the last
one with +128, or the siblings renumbered in steps of 128. It takes the sibling's parent
and, for tl_content, its `ptable`. `move --after` (MovesRecord) and `--after` of
`page:create`, `article:create` and `content:create` use it; with `--after` a create
refuses `--pid` (and `--ptable`), since the parent is the sibling's. It loads the DCA
before reading `dynamicPtable` (v1.11.2). Tests: `MoveCommandTest`, `CreateAfterTest`.

### `inputUnit` fields: each half has its own rule (v0.11.0)

`tl_content.headline`, `tl_layout.width` and the other `inputUnit` fields store a
pair, `serialize(['value' => …, 'unit' => …])`. The caller gives the value with
`--set headline=…` and the unit with `--set headline_unit=h1` (or both as JSON,
`{"unit":"h1","value":"…"}`). Without a unit, an update keeps the stored one and a
create takes the unit in the field's **SQL default** (`tl_module.headline`: `h2`),
or the first option when the default has none (`tl_layout.width`: `px`).

**Every write command converts, from v0.12.0.** The conversion runs first in
`convertFields()`. Until v0.11.0 only `content create` and `layout create` did it —
`module create --set headline=…` stored the bare string and answered `ok`. A value
that already is a `{value, unit}` pair is left alone.

| half | checked against |
|---|---|
| value | `eval.rgxp` — `width=abc` is refused, `width=90` passes |
| unit | the field's `options` — for `inputUnit` they list **units**, not values |

**A unit the caller names and the DCA does not list is refused**, with
`headline_unit=h9` in the message. A stored or default unit that is not listed
still falls back to the default, so old data cannot make a record unwritable.
The option list is read as Contao reads it (`optionValues()`): the values of a list,
the **keys** of an associative array (v0.17.0; before, `['h1' => 'Heading 1']` refused `h1`).

**A unit on its own changes the unit and keeps the value** (v0.17.0): `content update 5
--set headline_unit=h1` rewrites the stored pair with `h1`. Up to v0.16.0 the companion key
was consumed, nothing was written and the answer was `ok` with `updated: []`.

**An empty unit is no unit** (v1.12.1). `headline_unit=` on its own names nothing to write
and is refused with the allowed units (as are `null` and numbers from a caller in code);
up to v1.12.0 it still slipped through as `ok` with `updated: []`. Next to a value, as companion or as `"unit":""` in the JSON, it counts as
absent: an update keeps the stored unit, a create takes the default. Up to v1.12.0 the
empty JSON unit skipped the stored one and reset the level to the default.

**A value that starts with `{` but is not the `{"value", "unit"}` object is refused**
(v1.18.2), exit 1, nothing written: invalid JSON, and valid JSON without a `value` key.
Windows PowerShell 5.1 drops the inner double quotes of
`--set 'headline={"value":"Titel","unit":"h1"}'`, so `{value:Titel,unit:h1}` arrived and
was stored as the headline text with the stored or default unit, answered `ok`. Insert tags
(`{{…}}`) at the start are text and pass; a text that really starts with a single `{` goes
in the JSON form. Test: `InputUnitJsonRefusalTest`.

> 🔴 **v0.2.28 to v0.10.0 could not write these fields at all.** The conversion
> into the pair ran before the checks, so `refuseInvalidValues()` held the whole
> serialized string against `rgxp` (since v0.2.28: `width=90 --set width_unit=vw`
> failed with *expected: digit*), and `refuseInvalidOptions()` held it against
> the unit list (since v0.9.0: **no headline could be set on any content
> element**). And up to v0.10.0 an unknown unit was silently swapped for the
> default and answered `ok`.
> See `InputUnitValidationTest`.

## What `contao:dca:schema` answers about columns

**A DCA field is not necessarily a column** (v1.16.0). Each field carries:

| field | meaning |
|---|---|
| `column` | `true` when the DCA declares a truthy `sql`, the check `DcaExtractor` uses to tell a virtual field from a column |
| `storedIn` | for a virtual field (5.7, 6.0), the JSON column that holds it; `null` otherwise |

`column: false` with `storedIn: null` is a field saved by a callback somewhere else, or
not at all, or a virtual field whose target is misconfigured (Contao refuses such a
DCA). `contao:record:list` reads real columns only: the DCA's fields intersected
with the table's actual schema. Read column names from here, never infer them; an
unknown column in `record:list` is answered with likely candidates and the full list
(`unknownColumn()`, see `RecordListUnknownColumnTest`).

`column` is the DCA's answer, not the database's: a column declared but not yet
created by `contao migrate` is `true`. The command reads the DCA only.

**The table's actual columns come from `Dca\TableColumns`, never from the keys of
`listTableColumns()`** (v1.16.1). Doctrine keys that list by the quoted name, so a
column named like an SQL keyword sits under "`` `rows` ``" and a lookup for `rows`
misses it. Up to v1.16.0 that made `undo:restore` drop `tl_layout.rows` from a
restored layout. `TableColumnsTest` builds the keys the way Doctrine does.

## What `contao:dca:schema` answers about options

Three fields, and they answer different questions:

| field | meaning |
|---|---|
| `options` | the values a caller may set — or `null` when they are not in the DCA array |
| `optionsSource` | where they come from: `static`, `callback`, `foreignKey`, or `null` for a field that takes any value |
| `optionsTarget` | **from v0.8.1** — for a `foreignKey`, the table the values live in: `{"table": "tl_consho_shop", "labelField": "title"}` |

**`options` are values, not labels — also for `eval.isAssociative`** (v0.21.1). A
list declared `isAssociative` stores its index: Contao's `tl_page.useSSL` declares
`array('http://', 'https://')` and answers `["0", "1"]`, so `--set useSSL=1` is the way
to set https. Up to v0.21.0 the labels came back and `useSSL=1` was refused. As in Contao's widget, the flag applies to the top level only;
an optgroup decides by its own keys. In 5.7.13 `useSSL` is the only such field.

`optionsTarget` is `null` for everything else, **including a `foreignKey` whose
label is computed** — Contao's own `tl_member` declares
`CONCAT(firstname," ",lastname)`, where there is no column to name. In that case
`optionsSource` still says `foreignKey`, so a caller learns the values are
elsewhere either way.

> ⚠️ **`--set` enforces `static` only.** From v0.9.0 a value outside a declared
> `options` list is refused; `foreignKey` and `options_callback` are not checked.
> Measured against a stock 5.7.13 with all five optional bundles,
> **279 of 1183 fields declare an options source**:
>
> | source | fields | enforced | why |
> |---|---|---|---|
> | `options` | 94 | **yes** | the list is in the DCA, complete and closed |
> | `foreignKey` | 79 | no | Contao itself produces dangling references — see below |
> | `options_callback` | 106 | no | needs a live `DataContainer` this path has not, and may answer differently per record — **except palette selectors since v1.6.1** (`refuseUnknownSelectorValues()`, through `OptionsResolver`; a wrong `type` left a record nothing renders) |
>
> **The `foreignKey` exclusion is deliberate.** Of 55 scalar, checkable
> foreign-key fields on that installation, one was broken: `tl_news.jumpTo`
> points at page 13 in all 27 rows that set it, and page 13 does not exist — in
> a field declared `mandatory`. Contao allowed the page to be deleted and cleans
> up nothing. Refusing that on write while the framework creates it on delete
> would make this CLI stricter than Contao.
>
> `optionsTarget` is what lets a caller run the check itself where it wants one.

### The sentence that bounds all five rules — and since v1.4.0 the callbacks

> **What the five rules check is what the DCA *declares*. What an extension checks in a
> `save_callback` runs since v1.4.0 as the callback itself** (next sections).

Until v1.4.0 this write path ran no DCA callback at all. Reported from the Consho bundle:
`page update --set conshoPathTemplate={category}/{alias}` was stored — the
back end refuses `{category}` in a `save_callback` — and the same callback's recording of
the old product URLs never happened. Both run now.

⚠️ **What stays an instruction for an agent:** a callback that depends on the request —
POST fields, `FORM_SUBMIT`, `SUBMIT_TYPE`, the edit mask's virtual fields — does nothing on
the console, because the console has no such request (it gets a throw-away one). Consho
names its own: locks on finished payments and deliveries, stock bookings,
price conversion, translation fields. Where an extension acts that way, drive the field
through its own command (`ext run`, see `#[AiContract]`) or the back end — not through
`--set`.

## Callbacks run as in `DC_Table` (v1.4.0)

`Service\Dca\DcaCallbacks` calls the DCA's callbacks with `DC_Table`'s signatures and timing
(identical in 5.3, 5.7 and 6.0):

| Event | Where in this bundle | Called with |
|---|---|---|
| `oncreate`, `onsubmit` | every create (`createVersion(created: true)`, `RecordWriterInterface::create()`), before the first version | `$table, $id, $set, $dc` / `$dc` |
| `onsubmit` | `ModelWriter::update()` when a field other than `pid`/`ptable`/`sorting` changed, before the new version | `$dc` |
| `oncut` | `ModelWriter::update()` when `pid` or `ptable` changed (moves) | `$dc` |
| `ondelete` | `ModelWriter::delete()`, after the undo row, before the DELETE, for the record itself | `$dc, $undoId` |
| `oncopy` | every cloner, per copied row after its children, the root last | `$newId, $dc` (the source) |
| field `save_callback` | `convertFields()`, last, on the stored values, in DCA order | `$value, $dc` |
| `onbeforesubmit` (v1.5.0) | `ModelWriter` before every write that is not a move (with or without `$saveCallbacks`), and a command's create after its deferred save_callbacks; returns the values to write | `$values, $dc` (current record = the stored row) |

`onbeforesubmit` may add, change and drop fields. In the writer a field the DCA declares
without a column passes `refuseUnknownKeys()` only when the table has such callbacks, and
whatever is still no column afterwards is refused by name in `beforeSubmit()` — never
dropped. Contao's `StartStopValidationListener` hangs there (stop before start on tl_page,
tl_article, tl_content, tl_member, tl_user and their groups); before v1.5.0 commands
stored it. Mocks of `DcaCallbacks` need `beforeSubmit` → `willReturnArgument(2)`, or the
mock's `[]` empties every write.

**Virtual fields (v1.6.0, `Service\Dca\VirtualFields`).** Contao 5.7/6.0 keep a DCA field
without `sql` in a JSON column (`targetColumn`, auto-mapped to `jsonData`). Contao's
**model** expands them on load and folds them on save from its own values — so on the
model path hand them over as they are; folding them first made `save()` rebuild the
column from the old values (Contao 6.0). Fold (`VirtualFields::combine()`, stored row
expanded, new values over it) only where a write goes past the model: the writer's row
path and insert, `writeBack()`. `RecordDataContainer` and the read commands expand them,
as `DC_Table::getCurrentRecord()` does. `VirtualFields` mirrors the core handler instead
of calling it (it needs a `DcaExtractor` and a database, and 5.3 has none);
tests set `VirtualFields::$supported = true`, the dev vendor is 5.3.

**Messages (v1.6.0).** `DcaCallbacks::withSession()` takes what the callbacks add to the
flash bag (`contao.BE|FE.*`) into `drainMessages()` and restores what was there before;
write commands answer it as `messages` via `callbackMessages()`, also through
`guarded()`'s third argument and `outputError()`.

**Console error log (v1.6.0).** `RedactingConsoleErrorListenerPass` swaps the class of
`console.error_listener` (only when it is Symfony's own) for
`RedactingConsoleErrorListener`; keep that class out of the service autodiscovery, or it
subscribes twice. Since v1.7.2 it logs a refusal as a warning instead of CRITICAL: the
error is exactly `\InvalidArgumentException` (the `defectOf()` rule) and the failing
command — for `contao:ai:run` the one it runs, the event names it — carries an
`#[AiContract]`. Keep that rule identical to `defectOf()`: what the answer calls a refusal,
the log does too. At `-vvv` the vent of `guarded()` rethrows and `contao:ai:run`, which has
no contract, logs CRITICAL on top: deliberate, that is the debug path (pinned by a test).

What holds for all of them:

- **Coercive mode.** `CallbackInvoker` is the one file without `strict_types`: Contao calls
  from `DC_Table`, which has none, and hands e.g. a string undo ID to
  `RecordPreviewListener::storePrecompiledRecordPreview(DataContainer, string $undoId)`.
  From a strict file that was a TypeError on the first page delete.
- **A session and a user.** The console gets one throw-away session for the run (so that
  oncreate's `new_records` entry is still there for onsubmit's `generateArticleForPage`)
  and the user `contao-ai` (`Service\CliUser`, see below). In the chat both are real.
- **The back end's labels:** `default` and the table's language file are loaded first.
- **Failures.** An `\Exception` refuses: `\InvalidArgumentException` naming the callback,
  and the write rolls back — updates and deletes are transactions in the writer, creates
  (`CreatesRecord`) in `AbstractWriteCommand::execute()`. Not around the whole of other
  commands: a bulk update keeps the records that succeeded. An `\Error` is a defect. A
  response (redirect) ends the event; the write stands.
- **save_callbacks and the palette.** The back end submits only the fields of the record's
  palette. Fields set on purpose (`--set`, the field of `language link`) always run their
  callbacks — a package may add a field to the palette only in its onload callback for the
  edit mask (changelanguage's `languageMain`). Fields a command adds itself run theirs only
  where Contao's `getPalette()` shows them: `tl_page.language` is in the root palette only,
  and its callback refused the `''` a page create writes for a regular page. After the
  callbacks an empty value becomes the column's empty value (`Widget::getEmptyValueByFieldType`).
  Fields with a path of their own are skipped: `tl_member.password` (MemberPassword),
  `tl_page.alias` (PageUrlGuard).
- Answers name what ran under `callbacks`.

**Hand-made counterparts that stay, on purpose:** the deny list check of newsletter
recipients and `EventTimes` refuse or derive with more explanation than Contao's callbacks;
those run as well and change nothing twice.

### The user `contao-ai` (v1.4.0)

Contao's callbacks assume a logged-in user; on the console `BackendUser::getInstance()` is an
empty one (RecordPreviewListener warned on every delete, the 5.3 `adjustPermissions` built a
query from no groups). `CliUserMigration` creates `contao-ai`: admin, `disable` set, no
password — both checked only by the UserChecker at login, which it never goes through.
`CliUser` puts it into the token storage for a callback run and takes it out again; an
empty `BackendUser::$objInstance` cached earlier is dropped first. `CliUserProtectionListener`
hides it from the user list and refuses edit, delete, copy, toggle and cut (a voter cannot:
Contao decides affirmatively), the bulk actions on a selection containing it (IDs from the
session's `CURRENT.IDS`), and `_switch_user` into it (`SwitchUserEvent`: Contao checks
`disable` at login only, and changes made as `contao-ai` would carry its name).
`user update` and `user delete` refuse it too. **The migration waits for the first real
user** — on a fresh install `contao:migrate` runs before the admin exists, and `contao-ai`
would become user 1, the fallback author. **The commands' rights do not change** — they
check none.

### The one kind of callback that does run: cache tags (v0.10.0)

Every write invalidates the HTTP cache the way `DC_Table` does. Before v0.10.0
nothing did — `Model::save()` does not invalidate on its own — and cached pages
kept their old state, `/sitemap.xml` (`s-maxage=2592000`) for up to thirty days.

The tags are `DataContainer::invalidateCacheTags()`'s, identical in Contao 5.3,
5.7 and 6.0: the record's tag, its parent's tag (or the table tag), and whatever
the table's **`oninvalidate_cache_tags_callback`s** add. Those callbacks are the
only source of `contao.sitemap.<root>` — in tl_page, tl_news, tl_calendar and in
every extension with addresses of its own in the sitemap. So they run; they are
declared in the DCA and only hand back a list of tags. The other callbacks run since
v1.4.0 (above); this section is about the cache.

What a caller sees in a successful answer:

| key | present | meaning |
|---|---|---|
| `cacheTags` | when anything was invalidated | the tags that went out |
| `cacheWarnings` | **only** when something failed | that part of the cache may still be stale — `cache clear` removes it |

Where it happens, and where it differs from the back end:

- **Delete:** tags are collected **before** the rows go, as `DC_Table::delete()`
  does — the sitemap callbacks look the record up. Only the root record.
- **`undo restore`: every restored row is invalidated. This is better than the
  back end, on purpose.** `DC_Table::undo()` invalidates on itself, whose table
  is `tl_undo` at that point, so restored records are never invalidated there.
  An extension that works around this with an `onundo_callback` needs that
  workaround for the back end still.
- **Creates, `record clone`, `version restore`, `--set`, `publish`:** after the
  write.
- **tl_content and other `dynamicPtable` tables:** the parent tag comes from the
  record's `ptable` column, as `DC_Table::findPtable()` does — the DCA has no
  ptable for them. A nested element's parent is `tl_content` itself.
- The callbacks get a `DC_Table` built without its constructor (which needs a
  session and a request), carrying `id`, `table` and `activeRecord` — what
  Contao's own callbacks read. One that needs a request, a user or
  `getCurrentRecord()` fails, is named in `cacheWarnings`, and does not stop the
  others.
- Contao 5.3 has no `contao.cache.tag_manager`; `fos_http_cache.cache_manager`
  is used there, as 5.3's own `DataContainer` does.
- **Not covered:** file writes (`tl_files`), and anything written around this
  bundle (raw SQL). For those, `cache clear` is still the way.

## Deleting files: as the back end, but not while used (v0.18.0, v0.19.0)

`contao:file:delete --path files/… [--force]` follows `DC_Folder::delete()` of 5.7.13 and 6.0.0:
`Files::rrdir()` plus the web-dir symlink for a folder, `Files::delete()` for a file, the script
cache for css/js (`purgeCache()`), **then** `contao.filesystem.dbafs_manager->sync($path)`, which
compares `tl_files` with what is really left on disk (5.3's back end still calls
`Dbafs::deleteResource()`; the manager exists there as well). The sync also runs when the
resource could not be deleted completely — whatever did go leaves `tl_files` — and the answer is
then an error that says so. Every run that deleted something is logged, also when it answers
with an error (partial deletion, failed sync); one `tl_log` entry, the bundle's own, with the
operator. A dot entry directly below files/ (`files/.htaccess`, `files/.hidden`) cannot go through
the manager ("Dot path … is not allowed"), but a filesync records dot *folders* — its records are
removed with `Dbafs::deleteResource()` once nothing is left on disk.

**The path is canonicalised first** (`FileDeleteCommand::canonicalPath()`): `//`, `./` and
backslashes go, `..`, files/ itself and anything outside files/ are refused. **A symbolic link is
removed as a link** (`type: link`), never through to its target. A path that runs *through* a
linked folder is refused (`files/link/a.png`).

> 🔴 Up to v0.18.0 neither held — both reproduced on 6.0.0.
> `files/rv/b//a.txt` found no `tl_files` record by that string: the UUID was never searched for,
> a used file went without `--force`, and its record stayed behind while the answer said
> `records: 1`. `files/rv/link` (→ `real`) emptied `real/`, kept the link, and answered that
> nothing had changed.

**Before deleting, `Service\Files\FileUsageFinder`** — the check Contao does not make. It searches
every `tl_` table with a DCA, except `tl_files`, `tl_version`, `tl_undo`, `tl_log`: `fileTree`
columns for the binary UUID (equality, or containment for serialized lists), and
`text`/`textarea`/`inputUnit` columns for the UUID as text (insert tags) and for the path. The
database preselects with `LOCATE`, one query per table and field for all resources (in chunks of
100); PHP then decides per resource — case-sensitively, and a path only as a whole path
(`FileUsageFinder::textNamesPath()`: `files/media` is not used by `files/media2/a.jpg`, `files/a.png`
not by `files/a.png.bak` — but a full stop ending a sentence after the path still counts). A hit
refuses the delete with `usages` (at most 50) unless `--force`; with `--force` the answer still
carries them. **`skippedTables`** appears when a table's DCA failed to load — without it, a clean
result would silently cover less than it claims. Not searched: templates and CSS on disk, values
outside a DCA.

**`records`** is the number of `tl_files` rows that are gone afterwards (counted before and after),
0 for a file the DBAFS never knew.

`undoable: false` is part of the answer on purpose: there is no `tl_undo` and no version for a
file. `WritePathTest` excuses the command — the record work is Contao's DBAFS. Like every file
command, it works on `files/`; a custom `contao.upload_path` is not supported.

> 🔴 Up to v0.17.0 there was no way to delete a file through the bundle. Verified live on
> 5.7.13 (a file used by four image elements refused, free files
> deleted with their records) and on 6.0.0 (folder with a used file refused, `--force` deleted
> three records; an insert tag `{{picture::…}}` in a text element found).

## Finding usages (v1.18.0)

`contao:file:usages --path files/… [--paths-only]` runs the search of `contao:file:delete` on its
own: the `tl_files` records of the path and everything below it
(`FileUsageFinder::resourcesOf()`), then `FileUsageFinder::find()`. A path on disk without a
record is searched for by path only. The answer lists at most `MAX_USAGES` usages; `complete` is
false when the limit was reached.

`--paths-only` drops the UUIDs (`FileUsageFinder::pathsOnly()`). Contao refers to files by UUID,
so a rename or a move keeps those references; what breaks is a path written into a text field.
That is the question before a rename or a move. Before a delete, ask without the option.

## Files: the installation's rules, and the DBAFS (v0.13.0)

**What goes into files/ is what the installation allows to be uploaded.** `UploadPolicy`
(trait, used by `FileWriteCommand` and `FileProcessCommand`) applies the rules of
`Contao\FileUpload::uploadTo()`: `maxFileSize` and `uploadTypes` first, then image dimensions
(`imageWidth`/`imageHeight`, refused when `contao.image.reject_large_uploads`, else resized
after the write), `FileUpload::sanitizeSvg()`. The one difference: PHP's
`upload_max_filesize` is not applied — it governs HTTP uploads, not a file that came over
SCP. `--allowed-types` on file process narrows `uploadTypes` and may not widen it.
Since v1.14.0 one rule of our own comes first: PHP files (`php`, `php3`–`php8`, `pht`,
`phtml`, `phar`, `phps`), `.htaccess` and `.user.ini` are refused whatever `uploadTypes`
lists (`SERVER_RUN_EXTENSIONS`).

**Links are resolved against files/ and templates/, not the project** (v1.14.0,
`Service\PathJail`). File read/write/process, folder create/publish and template
read/write require the resolved path — for a new one its deepest existing ancestor — to
stay below that root. Before, a link inside files/ to `../.env.local` resolved inside the
project and passed. A link whose target does not exist yet is refused: `file_exists()`
calls it missing, and a write would follow it. The root itself may be a link (a shared
files/ in a deployment); a missing root is fine as long as nothing on the way leads
elsewhere. `contao:file:process`
takes only `files/…` paths since then.

> 🔴 Up to v0.12.0 `contao:file:write` checked none of it — any extension, a hard-coded
> 10 MB, no SVG sanitising — and `--allowed-types` replaced the system list. See
> `UploadPolicyTest`. `contao:file:write` reads bytes; the CLI's
> `file upload` sends binaries through it.

**Resizing computes the size itself and calls `File::resizeTo()`** (v0.17.0), not
`FileUpload::resizeUploadedImage()`. That method calls `Message::addInfo()`, which needs a
session the console lacks — it only got through because the language file was not loaded,
with PHP warnings in the log. And with only one limit set it scales to 0×0: `imageWidth=100`,
`imageHeight=0` turned a 600×20 PNG into a file of **0 bytes** (measured; the back end
does the same). `resizeDimensions()` treats a limit below 1 as unset.

**Overwriting a file updates the folder hashes above it** (v0.26.0): `FileWriteCommand` sets
the file's hash from `(new File($path))->hash` and then calls `Dbafs::updateFolderHashes()`.
A folder's hash is built from its children's; before, every parent kept the old one until
the next `contao:filesync` (measured on 5.3.51, 5.7.13 and 6.0.0). Creating never had the
gap — `Dbafs::addResource()` updates the folders itself. `DbafsHashIsNotComputedLocallyTest`
holds both rules: no locally computed hash, and no file hash without the folder update.

**A folder record comes from `Dbafs::addResource()`, never from `new FilesModel()`.**
`FolderCreateCommand` built one by hand until v0.12.0 and never set a UUID; a file written
into such a folder hung under no parent. An existing record without a UUID is now repaired
in place (`repairFolder()`): delete-and-re-add would make `addResource()` duplicate every
child, and a child's UUID may be referenced already. `contao:filesync` does **not** repair
it — it answered "No changes". See `FolderCreateDbafsTest`.

**`contao:folder:publish`** does the back end's five steps from the `protected` field of
tl_files: `isUnprotected()`, refuse when public only through a parent, `unprotect()` /
`protect()`, `Automator::generateSymlinks()`, the files-channel log line. Note that
`new Folder()` creates a missing directory — check before constructing it.

**`contao:file:move --path … --to <folder>`** (v0.23.0) is the back end's cut and paste
(`DC_Folder::cut()`): no circular move, no overwriting, `Files::rename()`, then
`contao.filesystem.dbafs_manager->sync($source, $destination)` — its move detection keeps
the UUIDs, on 5.3 as well as 5.7/6.0 (measured) — symlinks for a folder, and the files-channel
line with the operator. The answer carries `uuidsKept` (tl_files UUIDs before and after) and
`pathUsages`: `FileUsageFinder` run with the UUIDs left out, so it reports only text fields
naming the old path — the references a move breaks. Delete-and-write is no substitute: a new
UUID, and every element pointing at the old one renders nothing.

**Reading:** every `binary(16)` column comes out as a UUID string
(`AbstractReadCommand::convertFileTreeFieldsToUuid()`), not only `fileTree` fields —
`tl_files.uuid` and `tl_files.pid` have no widget, and their raw bytes left as `null`.

## Moving pages, articles and content — the back end's cut and paste (v1.2.0)

`contao:page:move`, `contao:article:move` and `contao:content:move` take one ID and either
`--to <parent>` (behind the parent's last child) or `--after <sibling>` (directly behind it,
below the sibling's parent; for content also in the sibling's `ptable`). `content:move --to`
keeps the element's `ptable` unless `--ptable` is given. No `--set`, no `--ids`.

Each extends the table's update command and uses the `MovesRecord` trait, which computes
only the position and hands `pid` and `sorting` to `applyToRecord()` — so every rule of an
update applies: parent check and no move below itself (`refuseMissingParent()`), the page
tree rules and URL rules below, version, log, cache.

The position is `DC_Table::getNewPosition()` (5.3, 5.7, 6.0): halfway between the sibling
and the next one; behind the last sibling `+128`; and when no integer is left in between,
the siblings are renumbered in steps of 128 with the slot behind the sibling left free.
**That renumbering writes `sorting` directly, as Contao does** — the one write here that
bypasses the record writer, because a version per sibling would record a change nobody
made. Only values that change are written. The record being moved is renumbered at its
old place when it shares the parent, so a move refused afterwards leaves the order as it
was, only renumbered; and the record is looked up before anything is renumbered, so a
mistyped ID changes nothing. (The first version left the moved record out of the
renumbering — a refused move in the same parent then swapped it with a neighbour; found
before the release.) `--ptable` with `--after` is refused: the element takes the
sibling's parent table. `MoveCommandTest`.

**The page tree has rules of its own** (`Service\Page\PageTreeRules`, from Contao's
`PageTypeAccessVoter`, a voter the console never asks): a website root stands at the top
level and nothing else does; an error page (`error_401/403/404/503`) stands directly below a
root, one of each type per root. Checked on `page:create`, on every `page:update` (and
so `page:move`) that changes `type` or `pid`, and on the root of a `record:clone` of a page
(`assertPlaced()`, inside the clone's transaction — a cloned 404 was a second one); an
update touching neither is not checked, so a page already in the wrong place stays editable. Up to v1.1.0 `page create` without
`--pid` made a regular page at the top level. `PageTreeRulesTest`.

**A move invalidates the old parent too.** `ModelWriter::update()` collects the record's tags
before the write when `pid` or `ptable` changes, and invalidates them after. Contao's own
`cut()` invalidates nothing, so this goes beyond the back end on purpose.

> 🔴 **Collect before `findById()`.** The first version collected after loading the record,
> and every page move answered *"The model instance has been detached and cannot be
> saved"*: tl_page's sitemap callback (`addSitemapCacheInvalidationTag`) calls
> `PageModel::findWithDetails()`, and `loadDetails()` takes the registry's instance out —
> the one just loaded. Articles and content moved fine, so a test on those alone passes.
> The same trap as `generateAlias()` under *Page URLs follow Contao's back-end rules*.

## Copying articles and content — the back end's copy and paste (v1.17.0)

`contao:content:copy` and `contao:article:copy` take one ID and at most one target: none
(directly behind the source), `--after <sibling>` or `--to <parent>` (content also
`--ptable`, default the source's). The position comes from the same `SiblingPositions` as
a move; `CopiesRecord` holds the option handling for both commands. No `--set`.

The copy itself is `Service\Copier\RecordCopier`, written after `DC_Table::copy()` and
`copyChildren()` (5.3, 5.7, 6.0):

- **every field, without field rights.** Contao asks the voters one question, may this
  record be created at the target, and copies the rest as stored; the field rights apply
  in the edit form that follows. The back-end bundle asks those voter questions before it
  calls these commands, the commands themselves ask none. As in `copy()`, the copied record
  takes the columns its DCA has a field for (a column without one gets its database
  default), the children every column, as in `copyChildren()`. A table whose DCA sets
  `notCopyable` is refused.
- **resets from the DCA** through `DcaCopyReset` (`doNotCopy`, `unique`, `fallback`,
  passwords). A closure default cannot be resolved without a back-end request, so the
  article command gives `author` itself (the operator, as Contao's default does). The
  alias stays empty as in the back end, where the edit form makes it.
- **`config.markAsCopy`** on the copied record only, through `MarkAsCopy` with
  `MSC.copyOf` in the operator's back-end language (`tl_user.language` of `--operator`),
  fetched through Contao's translator, which restores `$GLOBALS['TL_LANG']` afterwards.
  `CopyLabel` does this for the copier and the cloners alike; do not write a mark by hand.
  Without that, Contao's loaded language: the request's, and English without a request,
  so a console run with an unknown operator marks "(copy)". Never marked twice
  (contao/contao#6058); for an `inputUnit` field inside `value`; an empty value or "0" is
  not marked (Contao's `!empty()`).
- **children per `ctable`**, for a `dynamicPtable` table matched on pid and ptable, in
  `sorting, id` order, `doNotCopyRecords` honoured. The whole tree is read before the first
  row is written, so a copy below its own source never copies itself, which is what
  `copyChildren()` achieves by leaving the new record out. The back end disables a paste
  into the record's own tree for cut only, not for copy, so `content:copy` allows `--to`
  and `--after` inside the source's own tree. Do not add a refusal there: it would refuse
  what the back end allows (`RecordCopierTest::testACopyInsideItsOwnTreeDoesNotCopyItself`).
- **`oncopy_callback`** for each child after its own children, the copied record last; a
  first version for every row, as the cloners write one; rows through DBAL,
  never the model layer (`CopiesSourceRows`). The command runs in one transaction.

`RecordCopierTest`, `CopyCommandTest`, `ArticleCopyCommandTest`.

## Renaming files and folders: `contao:file:rename`

`FileMoveCommand` and `FileRenameCommand` extend `AbstractFileRelocateCommand`, which holds
everything a path change has in common: the `.public`, dot-path, existing-target and linked-folder
refusals, `Files::rename()`, the DBAFS sync that keeps the UUIDs, the symlinks for a folder, the
files-channel line and `pathUsages`. A command only decides the destination and may add a
refusal of its own (`refuseDestination()`, before the framework is initialised) and work of
its own after the rename (`afterRename()`). Do not copy that sequence into a third command;
add a subclass.

- `--name` is a name, held to the back end's name field (`DC_Folder::save()`,
  `tl_files::checkFilename()`, 5.3 to 6.0): no `/` or `\`, no control characters or `"`, no
  leading or trailing dot, at most 255 bytes (`FileRenameCommand::nameRefusal()`). A
  separator would turn a rename into a move.
- **A file keeps its extension exactly as written** (`extensionRefusal()`): none added,
  none removed, no change of case — the back end only lets you edit the name in front of
  it. That is the whole defence against `a.txt` -> `a.php`, `x.PHP` -> `x.php` or
  `a.htaccess` -> `.htaccess`: the file type is the one the file was accepted with, so no
  `uploadTypes` check is needed. Folders are free.
- **A rename is not a move in the back end.** `DC_Folder::save()` for the name field (5.3 to
  6.0) also removes an image's thumbnails under the old name (Contao #6641) and empties the
  script cache for a style sheet or script; `cut()` does neither. `FileRenameCommand` does
  both in `afterRename()` and names them in the answer (`thumbnailsRemoved`,
  `scriptCachePurged`). The old name is matched literally (`[`, `*`, `?` escaped for
  `glob()`, unlike the back end) and only files are removed. A failing clean-up does not
  stop the DBAFS sync: it becomes `cleanupWarning` in the answer. A folder move or rename logs one *Undefined array key* warning per
  child from Contao's own DBAFS sync — the back end calls the same `sync()` — and the UUIDs
  are kept all the same.
- The rename is verified on a real installation, not by `composer ci`: the unit tests pin the
  refusals and the extension rule, the DBAFS part needs a booted framework.

## Cloning and creating pages — as the back end does (v0.22.0)

- **A new cloner extends `AbstractDcaCloner`** (v1.8.0: forms, newsletter channels,
  modules, layouts). It reads and writes over DBAL, never the model layer
  (`CopiesSourceRows` explains the `tinyint` trap), takes what is not copied from the DCA
  (`DcaCopyReset`, the rules of `DC_Table::copyChildren()`) instead of a field list, and
  names the references it left in place. Columns are quoted (`tl_layout.rows` is a reserved
  word in MySQL 8), booleans go in as integers (DBAL binds `false` as `''`). A cloner for a
  plugin's table is excluded in `services.yaml` and registered in that plugin's services
  file with its own `_instanceof`. Copying people (newsletter recipients) needs an explicit
  option, never a default: consent belongs to the record they agreed to.
- **`references` goes by the DCA, plus the rules Contao's own DCA does not state**
  (v1.9.1, `AbstractDcaCloner::references()`): `foreignKey`, `relation`, the tree and
  wizard input types (`rootPageDependentSelect` included), and `namesModule()` — the same
  rule `ThemeCloner` bends by, so the two cannot disagree about what names a module. The
  news bundle declares `news_readerModule` with no relation; it was
  missing on a cloned news list while the events list showed its
  reader. Sixteen zero bytes in a `binary(16)` field are "no file" (`isEmpty()`), or every
  module of the Contao demo lists `reg_homeDir`. A reference left out is one the caller never repoints; one
  listed on every record teaches the caller to ignore the list.
- **Theme import/export and example websites run Contao's own `Contao\Theme`** (v1.9.0,
  `ThemeArchive`, `ExampleWebsite`), not a rebuild: the id mapping of an import is
  Contao's to keep right. The class assumes the back end; `DcaCallbacks::inBackEnd()` gives
  it a session, the back-end scope and `contao-ai`, and its messages land in
  `drainMessages()`. The export's `sendToBrowser()` is caught as `ResponseException`, the
  import's closing redirect as `RedirectResponseException`; the private
  `importExampleWebsite()` is called through a closure bound to `Theme`. If a Contao
  version renames these, a round trip on a real installation of all three versions is
  what notices — the
  unit tests stand the Contao parts in.
- **A theme import is a code import** (v1.14.0). Contao extracts every file under files/,
  templates/ and var/backups/ without a type filter; a legacy `.html5` template is PHP and
  replaces the core template of its name. `ThemeArchive::isCode()` lists such files —
  PHP, `.html5`, `.twig`, `.htaccess`, `.user.ini` — in `code_files`, new or
  overwritten, and `contao:theme:import --confirm` refuses them without `--allow-code`.
- **The example website preview names what is no insert** (v1.14.0). `full` runs every
  line, so `other_statements` lists statements other than inserts and table definitions
  (comments and what a dump sets for its session aside — `SESSION_STATEMENT`; a versioned
  comment `/*!… */` runs in MySQL and counts unless it holds such a setting, `SET
  PASSWORD` counts) and `user_statements` counts every statement on tl_user; one of those
  asks for the `--admins` decision too. After the run, `settleAdmins()` tells a new
  administrator from an account of before the file promoted (`admins.promoted`, by name
  or, renamed, by id); `existing` puts the latter back as it was instead of deleting it.
  In `data` tl_user is emptied first, so there is nothing to compare against.
- **A theme clone bends references into the theme, never out of it** (v1.9.0,
  `ThemeCloner`). Contao has no theme copy (`tl_theme` is `notCopyable`; the first draft of
  this note claimed Contao's copy left the references behind — there is no such copy, only
  export/import). A row copy alone would have left them on the old theme, so editing the
  copy changed the original site. Recognised: `moduleWizard` and `rootPageDependentSelect`
  values (module id or `content-<id>`), fields naming a module by DCA
  (`relation`/`foreignKey` to tl_module) or by the name `…readerModule` — the news bundle's
  reader field declares neither —, fields relating to tl_content (`cteAlias`), and
  `imageSize` fields. `rootPageDependentModules` and `cteAlias` were missing in the first
  version: a DCA-marker rule does not see what a field
  stores. Versions and oncopy callbacks run after the bending, so the first version shows
  the final row. A new kind of reference inside a theme needs a branch in
  `bendReferences()`; otherwise the copy keeps pointing at the original. Known limit, on
  purpose: insert tags in text (`{{insert_module::12}}`, `{{insert_content::7}}`) stay —
  rewriting text by pattern would touch content nobody asked to change.

- **`record:clone` keeps each content element's visibility.** Pages and articles come out
  unpublished; a hidden element stays hidden, a visible one shows once its page and
  article are published — what Contao's "copy with subpages" does (`tl_content.invisible`
  has no `doNotCopy`, checked on 5.7.13). Up to v0.21.1 every cloned element was
  forced invisible.
- **A cloned page takes from its source what a back-end copy takes** (v1.7.4,
  `PageCopyReset`). `published`, `fallback`, `disableLanguageRedirect` and `robotsTxt`
  carry `doNotCopy` and are reset on every cloned page, before `--modifications` apply.
  Until v1.7.3 they were copied: the pages of a clone were as public as their source —
  although the line above said otherwise since v0.22.0 — and a root cloned without
  `"fallback": ""` became a second main language. Which language is the main one is the
  operator's choice; ask before cloning a root, never assume the source stays it. A clone
  with `{"fallback":"1"}` on a domain that already has one is refused
  (`PageUrlGuard::assertSingleFallback()`, Contao's `checkFallback()` query) — a clone runs
  no save callbacks, so the back end's own check would not fire.
- **Only a root stores `tl_page.language`.** `contao:page:create --language` applies to
  `--type root`; any other page stores `''` and takes its root's language at runtime, as
  one created in the back end. An explicit `--set language=` is written as given, like any
  column (writes are checked per column, not per palette). A cloned subpage stores none; a
  cloned root keeps its own
  or the one from `--modifications`. (Contao's own copy empties it on the root too —
  `doNotCopy` — but a clone into another language sets it in the same call.)
- **Lines Contao's channels write for a command carry the CLI context.**
  `contao:folder:publish` logs *Regenerated the symlinks* and *Folder … has been
  published* as `CLI` with the operator; before, the console left them `FE` / `N/A`.
  `SystemLog::context()` gives the context for such a line.

## Deleting templates, clearing the cache — as the back end does (v0.21.0)

**`contao:template:delete --path templates/….html.twig`** mirrors the Template Studio of 5.7
(`DeleteOperation`, `AbstractDeleteVariantOperation`): delete the file, then
`TemplateCacheRefresher`, then — for `templates/content_element/<type>/<name>.html.twig` and
`templates/frontend_module/…`, the name deeper too (`…/text/a/b`, as `canExecute()` allows) —
`customTpl` of every `tl_content`/`tl_module` record naming the variant back to `''`, so it
renders the default template. Contao updates those rows through the connection without a
version or `tstamp`; the bundle sets both per record. Answer: `deleted`, `undoable: false`,
`migratedUsages: {table, field, ids}` when any, `templateCacheRefreshed`/`cacheWarning`.
**If resetting a record fails, the file is already gone:** the answer is `status: error`
with a message naming the table and the IDs not reset, and the attempt is logged with
`notReset`. Templates that extend or include the deleted one are not checked — neither
does the Studio. The path is canonicalised, a symlink or a path through a linked folder is
refused (lessons of `file:delete`). Contao 5.3 has no Template Studio — the rules are
rebuilt here, not called. Before this command, cleaning up a test installation needed
a shell `rm`.

**`contao:template:rename --path templates/….html.twig --name <variant>`** mirrors
`AbstractRenameVariantOperation` of 5.7 and 6.0. Templates are named, not referenced by
UUID: `write` plus `delete` would reset every element using the variant, a rename carries
them along. Only a variant is renamed — `templates/content_element|frontend_module|page/
<type>/<name>.html.twig`, deeper names too, no theme folder — and only its last segment
(`--name`: letters, digits, `_`, `-`; `.html.twig` may be given and is taken off). An
override keeps its name to override anything, other templates are named by those that
include them; both are refused. No overwriting. Then, as for `delete`: move the file,
`TemplateCacheRefresher`, every record naming the old identifier gets the new one —
`tl_content.customTpl`, `tl_module.customTpl`, **`tl_layout.template`** for a page variant
(`RenamePageVariantOperation`; `delete` has no page counterpart in the Studio) — with a
version and `tstamp` each. Answer: `to`, `identifier`, `newIdentifier`,
`migratedUsages` when any, `templateCacheRefreshed`/`cacheWarning`; a failed update after
the move is `status: error`, names the IDs left and what to set, and is logged with
`notMigrated`. Legacy `.html5` variants (`RenameLegacyVariantOperation`) are not covered:
the template commands are Twig only.

**`contao:cache:clear`** runs Symfony's `cache:clear` in the same process and then logs
*"Purged the internal cache"* in `monolog.logger.contao.cron` — what
`Automator::purgeInternalCache()` writes when the back end purges — with the operator and
`source = CLI`. Writing after the clear works because Symfony's `cache:clear` keeps the
running container's directory for in-process callers (`.legacy`), from which Contao's table
handler resolves its connection lazily. If writing fails, the answer says `logged: false`.
The entry says "internal cache" as Contao does, although this is a full `cache:clear` with
container rebuild. Before, every step was found in `tl_log` except `cache clear`.

## Writing templates: refresh as the Template Studio does (v0.20.0)

`contao:template:write` calls `Service\Template\TemplateCacheRefresher` after writing:
`ContaoFilesystemLoader::warmUp(true)`, then `Environment::removeCache()` for every template
outside `backend/` — what Contao's Template Studio does after saving
(`AbstractOperation::refreshTemplateHierarchy()`, `CacheInvalidator::invalidateCache()`). The
answer carries `templateCacheRefreshed: true`; if the refresh throws, the file is written
anyway and `cacheWarning` says to run `cache clear`.

When the refresh cannot reach everything from the console, `templateCacheRefreshed` is
`false` and `cacheWarning` says what:
- **Contao 5.3** keeps the hierarchy in `cache.system`. With APCu that includes an APCu
  layer the console never sees (`apc.enable_cli` is off), so the web server may keep the
  old list. Detected by identity: the loader's `cachePool` is the injected `cache.system`
  service; 5.7 uses `cache.app`, a filesystem pool.
- **Twig before 3.15** has no `Environment::removeCache()` (Contao 5.3 allows `^3.10.2`):
  the hierarchy is refreshed, compiled templates are not.
- Not detectable from here, same limit as `cache:clear`: with
  `opcache.validate_timestamps=0` the web server's opcache keeps compiled PHP files until it
  is reset.

`routeConflicts()` catches `\Exception` only — an `\Error` stays visible, because only the
pure `selectRouteConflicts()` is unit-tested and the Contao glue is verified live.

> 🟡 Up to v0.19.0 it only wrote the file. In production Contao caches the template
> hierarchy and Twig does not auto-reload: a new variant was refused as `customTpl` ("not a
> template Contao offers") and an edited override kept rendering the old version until
> `cache clear`. Invisible before v0.16.0, when `customTpl` was not checked.

## Calling Contao's callbacks from the console (v0.16.0)

**`Service\Dca\RecordDataContainer::create($table, $id, $record)`** is how this bundle calls
a callback that expects a DataContainer. It overrides `getCurrentRecord()` and
`getActiveRecord()` to answer with the given record: both ask the permission voters and
fail without a back-end user, and `getActiveRecord()`, the palette code and many listeners
go through them. Setting `objActiveRecord` by reflection is **not enough** — measured,
Contao's `TemplateOptionsListener` still got nothing. Signatures identical in 5.3/5.7/6.0.
A factory, not a named `DC_Table` subclass under `src/`, which autowiring would try to
register.

Used by:

| | what | why |
|---|---|---|
| `OptionsResolver`, `contao:dca:options` | a field's `options_callback` | page types from the `PageRegistry` (`#[AsPage]`), templates per element type |
| `contao:dca:palette` | `DataContainer::getPalette()` | mandatory fields of one kind of record (selectors, sub-palettes, `onpalette_callback`); since v1.7.0 `selectors` names the select/radio selectors of that palette still without a value in the record as the palette saw it — defaults included once any `--set` is given, a field with `includeBlankOption` excepted (`tl_content` without a type: `["type"]`); always present, `[]` when none |
| `ContaoAlias` | the alias field's `generateAlias` save callback | aliases of new records as Contao makes them |
| `DcaCallbacks` (v1.4.0) | record callbacks and field `save_callback`s | every write, see "Callbacks run as in `DC_Table`" |

A callback that needs more (a request, a user) throws and is reported as unresolvable; the
image size list returns `[]` on the console — "not known", not "none".

**The record looks like a back-end row (v0.25.0).** Two differences from Contao's
`DataContainer::getCurrentRecord()` made Contao's `AccordionListener` log
`Undefined array key "ptable"`, once per
`contao:dca:palette tl_content` call:

- The given values are laid over **every column's default** (`listTableColumns()`, cached
  per connection and table), typed as `SELECT *` returns them through pdo_mysql: integer
  columns as int, the rest as string; NOT NULL without a default as `0`/`''`; an
  expression default (DBAL 4: `CURRENT_TIMESTAMP`) as null. In the back end even a new
  element is a full row before its palette is built; a callback may read any column. An
  empty record stays "no record".
- **`getCurrentRecord($id, $table)` for another row reads that row** (`SELECT *`, null when
  there is none or the ID is not positive), as `preloadCurrentRecords()` does; no ID, ID 0
  or the own ID/table answer the own record — ID 0 as in Contao's `$id ?: $this->intId`.
  It used to answer the own record for everything, so an element was its own parent:
  `--set ptable=tl_content --set pid=<accordion>` did not show `sectionHeadline`, which
  the back end shows.
- **No permission check on that read.** Contao's voters need a back-end user, which the
  console has not. The backend bundle runs these commands inside a logged-in user's
  request, and there it skips the voters too — acceptable because the row only reaches
  the callback that asked for it (a parent's `type`, an option list), never an answer.

Without a container (unit tests) the record stays as given and other rows answer null.
`create()` takes the connection as an optional fourth argument for tests.

**`options_callback` is still not enforced on write in general** (see above) — with one
exception, `customTpl`: `TemplateOptionsListener` needs only the element type.
`refuseUnknownTemplates()` checks it when the list can be resolved and refuses nothing
when it cannot.

## Member passwords: `contao:member:create`, `contao:member:password` (v0.26.0)

Until v0.26.0 neither existed. The CLI offered `member create` from the start and called
`contao:member:create`, which this bundle never had — unnoticed,
because no test ever called it. `contao:member:update` refuses `password` on purpose.

Both share `MemberPassword` (trait):
- **Password only on stdin** (`--password-stdin`, required). There is no password option;
  a command line is readable by every user of the server. One line, only `\r\n`
  stripped; an empty line is refused.
- **Contao's checks, in its order** (`Widget\Password::validator()`): `minlength` of the field,
  else `minPasswordLength`; not equal to the username. Hash from the `FrontendUser` hasher
  (the widget asks for `BackendUser`'s; under `Contao\User: auto` both are the same).
  On a terminal the input is not hidden — the flag is for piping.
- **`tl_member.password`'s save callbacks run** with a `RecordDataContainer` — on this path
  of their own, after hashing, so `setNewPassword` hooks see the change (the general field
  callbacks since v1.4.0 skip this field). Create:
  after the save and the version (the row exists, as in the back end — but it already holds
  the new hash); a throwing callback is reported with the member's id, which then exists.
  Password: before the write, and what the callback returns is stored. `CreateCommandConversionTest` lists the create case as its
  second allowed assignment outside `preparedFields()`.
- Create: every value through `preparedFields()` (username/email unique, email valid), plus
  `login=1` and `dateAdded=time()`; `--set` refuses `MemberUpdateCommand::DENIED_FIELDS`
  and lets the column check decide the rest (see below).
- Answers never carry the password or the hash. Verified on 5.3.51, 5.7.13 and 6.0.0: the
  stored hash verifies against the piped password (trailing space kept), the old one no
  longer does, three versions, `tl_log` with source CLI.

## Masked values in read answers (v1.14.0)

`Service\SensitiveFields` masks what the DCA marks as secret (`inputType` `password`,
`doNotShow`, `hideInput`) in read answers and refuses those columns as filter or sort.
`UNMARKED` adds columns that hold secrets without such a marker: `tl_version.data` (the
serialised record, password hashes included) and `tl_opt_in.token`. A new one goes there,
not into a command. `contao:listing:data` refuses a module condition or sort that names a
masked column or holds a subquery (`select`, `table`, `values` outside string literals,
read with and without backslash escapes, or a versioned comment): it would test a masked
value row by row through what is listed.

## Member and user fields: a deny list, not an allow list (v1.1.0)

`contao:member:update`, `contao:member:create` and `contao:user:update` refuse a **short,
named set** of fields and leave everything else to the ordinary column check in
`refuseUnknownFields()`. **Any field another bundle adds to `tl_member` or `tl_user` is
therefore writable through `--set`**, exactly as it is on every other table.

| Command | refused | why |
| --- | --- | --- |
| `member:update` | `password` `secret` `useTwoFactor` `backupCodes` `trustedTokenVersion` `session` | credentials and authentication state |
| `member:create` | the same, plus `username` | `--set` wins over `--username`, so it renamed the member while the answer reported the option |
| `user:update` | the same as member, plus `admin` `pwChange` `amg` | direct privilege escalation and impersonation |

Plus `id` and `tstamp`, refused **on every table** one level up — see the next section.

`login`, `disable`, `start`, `stop` and `groups` stay writable on purpose — the CLI operator
manages account state. So do the back-end permission fields: `elements`, `fields`,
`pagemounts`, `fop`, `forms`, `formp` and `modules` were on the old allow list, and **`cud`
belongs to that group** — on 5.7 it is the successor of `formp`
(`Version507\FieldPermissionMigration`), so refusing it would make this release stricter
than the one it fixes. `groups` can carry admin-equivalent rights; the guard is against the
*direct* escalation, not against every path to power.

**`amg` is the one that looks like a preference and is not.** It is the allowed member
groups, and Contao's front-end preview authenticates **as** them — so setting it is
impersonation of front-end accounts, not a display setting.

⚠️ **The deny lists are lower case and compared lower-case and trimmed.** MySQL column names
are not case-sensitive, so `--set Password=…` addresses the same column; a raw comparison
would have let it past. A test asserts the lists stay lower case, because an entry spelled
`useTwoFactor` would never match and the guard would be silently open.

> 🔴 **Until v1.0.0 these three commands carried ALLOW lists** of 20–22 hand-maintained
> names. To keep two fields out they kept every third-party field out with them: `--set
> consho_shippingStreet=…` answered *"Field(s) not allowed"* while `contao:dca:schema
> tl_member` listed the very same field as writable — two commands of this bundle
> contradicting each other about one table (Issue #71). A hand-maintained allow list also
> silently drops whatever Contao adds in a future version.
>
> 🎯 **The rule that follows: guard by naming what is dangerous, not by enumerating what is
> harmless.** The second list is never finished.

**Consequence for callers:** a misspelled member field is still refused, but by the column
check — so the refusal now needs a database and names the table (`check the spelling against
contao:dca:schema tl_member`).

**Newly writable besides foreign columns**, because the allow lists held back more than
credentials — measured against the DCAs of 5.3.51 and 5.7.13: on `tl_member` `username`,
`fax`, `assignDir`, `homeDir`, `dateAdded`, `lastLogin`, `currentLogin` and the newsletter
bundle's `newsletter`; on `tl_user` `uploader`, `showHelp`, `thumbnails`, `useRTE`, `useCE`,
`doNotCollapse`, `frontendModules`, `imageSizes`, `dateAdded`, `lastLogin`, `currentLogin`,
on 5.7 also `backendWidth`, `doNotHideMessages` and `cud`, plus the optional bundles'
permission fields — which differ by version, since 5.7 folded the `…p` half of them
into `cud`.

## `id` and `tstamp` are refused on every table (v1.1.0)

`AbstractWriteCommand::refuseIdentityFields()` runs inside `convertFields()`, so it covers
every create and every update.

> 🔴 **`--set id=…` really renumbered the row, in every version up to v1.0.0.** Contao's
> `Model::save()` has explicit handling for a changed primary key — it keeps the OLD key for
> the `WHERE` and writes the new one into the `SET` — and `ModelWriter::update()` assigned
> whatever it was given. Measured against the released v1.0.0:
>
> ```
> member-group update 12 --set id=9012
> -> {"status":"ok","id":12,"updated":["id"]}        … and the row is 9012
> ```
>
> The back end cannot do this (`id` is in no palette), the version snapshot was taken under
> the old id so the row lost its history, and the answer named the id that was passed in.
> **On `tl_user` it is privilege escalation:** page ownership is `$cuser === $user->id` with
> a fallback to `Config defaultUser` — user 1 almost everywhere.
>
> 🎯 The commands that were safe were safe **by accident** — `member:update` and
> `user:update`, because they happened to carry allow lists. Every other table was open.
> [#72](https://github.com/webwerkwien/contao-ai-core-bundle/issues/72).

`tstamp` is refused for a quieter reason: `ModelWriter::update()` sets it to `time()` after
the field loop, so `--set tstamp=0` was reported as written and never was.

## Structured fields: read as arrays, written as JSON (v0.16.0)

`Service\Dca\StructuredFields::storesArray()` is the one definition of "Contao stores this
as a serialized array": the structured input types (`STRUCTURED_INPUT_TYPES`) and
`eval.multiple` without `eval.csv`; `fileTree` excluded. Three users:

- `refuseUnstructuredValues()` (write, v0.12.0) — types only
- `convertJsonStructuredFields()` (write) — a JSON array/object becomes the serialized form,
  leaves as strings; runs first in `convertFields()`; `inputUnit` keeps its own JSON path
  (with its own refusal since v1.18.2, see *`inputUnit` fields*).
  **A value that starts with `[` or `{` but does not parse is refused** (v0.26.0), before
  any conversion. Until then it was left for `refuseUnstructuredValues()`, which only
  covers the wizards: a list or table field went through the comma conversion first, and
  `[Eins,Zwei,Drei]` — what Windows PowerShell leaves of a quoted JSON list — was stored
  as `['[Eins', 'Zwei', 'Drei]']` with `ok`
- `convertStructuredFieldsForRead()` (read) — every model read and `record list`

**Contract since v0.16.0: a caller reads arrays and can write them back unchanged.**
`ContentReadCommand::postProcessRow()` still unpacks `headline`, now a no-op.

## Versions and reused IDs (v0.16.0)

Create commands call `createVersion($table, $id, created: true)`, cloners
`createInitialVersion()`: the first version's `description` is `VersionManager::CREATED`.
Everything older under that ID belongs to a deleted record whose ID the database handed
out again — on a test installation routinely. `belongsToEarlierRecord()` drives the refusal in `version
restore` and `before_creation` in `version list`; a create answers `earlierVersions`.
`tl_undo` could not tell: it is purged after the undo period.

## Versions through Contao (v1.4.0)

`VersionManager` hands creating and restoring to Contao's `Versions` class — `create()`,
`initialize()`, `restore()` are the same code in 5.3, 5.7 and 6.0. Username, user ID and the
edit URL (`contao?do=…&table=…&act=edit&id=…`, as the back end stores it) are set from
outside: the class was dropped in April 2026 because it "requires an authenticated
session", which `setUsername()` answers.

- **Timing as `DC_Table::edit()`:** `initialize()` before a write, `create()` after. The
  newest version is the current state. A move, a template reset and a file write follow
  the same pattern.
- **Which tables:** every table whose DCA keeps versions (`refusal()` names why not). The
  fixed list of 24 is gone; `VersionAllowListTest` now checks that create and restore ask
  the same method.
- **Restore** keeps `id`, `pid`, `ptable` and `sorting`, honours `versionize` and `unique`,
  defaults columns added since and runs `onrestore_version` — inside a transaction; its
  failure path (flash message, reload) cannot work on the console and is caught. An
  exact `\InvalidArgumentException` from a callback stays a refusal (Consho's order
  tables), anything else becomes a `\RuntimeException`; both roll back.
- What stays ours: the `created` marker on the first version (`createInitialVersion()`
  overwrites Contao's description for it) and the refusal of versions of an earlier record.

## Translation links: changelanguage (v1.4.0)

`contao:language:link --table --id --main` and `contao:language:check [--root]`, registered
(services_changelanguage.yaml) only where `Terminal42\ChangeLanguage\PageFinder` exists.
`Service\Language\ChangeLanguageLinks` answers the two questions the back end answers with
its widgets: which field (`languageMain`, `master` on the three archive tables,
`languageRoot` on a fallback root) and which targets — the package's own options callbacks
through `OptionsResolver`, its `PageFinder` for the tree of the main language. The write
goes through `convertFields()` and the record writer, so the package's own save callbacks
refuse a duplicate. The package's rules on copy, cut and delete run as its callbacks.

⚠️ changelanguage finds associated pages **only when they and their roots are published**:
on an unpublished test tree the article options are empty, in the back end as well.
Since v1.11.1 `Service\Language\LinkTargetDiagnosis` says which page or root it is (the
counterpart in the main language and its root; the article's own page is not asked, as
the package does not ask): in the refusal of `language:link` and as `unlinkableArticles`
in `language:check`. Keep it in step with `PageFinder::addPublishingConditions()`.
Known gaps, both old data and only in the `link` refusal: an article whose page is in the
main tree itself gets "link the page first" (the page link then says why not), and a
`languageMain` pointing outside the main tree is named as "page of the main language"
(`language:check` lists it under `invalid`).

**Language versions (v1.11.0).** `contao:language:versions <table> <id>` and
`Service\Language\LanguageVersions` answer "which versions does this record have": the
record `languageMain` points to (or itself), plus everything pointing there, each with its
root and language (an entry's language through its archive's `jumpTo` page). Reads
`languageMain` only — no PageFinder, so it also sees unpublished versions. When nothing is
linked it names the other roots and says a version may still exist unlinked: the point is
that a caller never claims "there is no other language" without having looked.
`contao:content:find` takes the service as an **optional** constructor argument and adds
`versions` (page, article — or entry) per hit; without the package the service is not
registered, the argument is null, and on a site with several roots the answer carries a
`versionsNote` instead. `PluginCommandRegistrationTest::OPTIONAL_USERS` lists such
commands — register a package-bound command conditionally unless it degrades like this.

## Public write API (v1.4.0 – v1.5.0)

`RecordWriterInterface` (with `create()` since v1.4.0), `DcaCallbacks` and `VersionManager`
are marked `@api` for Consho Connect: an
extension's `#[AiContract]` commands write through them. **A signature change needs a major
version.** Since v1.4.1 also `CacheTagInvalidator::drainReport()` and `reset()`,
so such a command can answer `cacheTags`/`cacheWarnings` like ours: `reset()`
at its start (the service lives for the request, and several commands run in one in the
chat), keys only when not empty (`InvalidatesCacheTags::withCacheReport()`, not `@api`).
Since v1.4.2 also `OptionsResolver::values()` and `lastError()` (Consho
Connect validates option fields with it): `null` is "cannot say", never "nothing allowed" —
a caller skips the check and reports the reason. `options()` (labels, groups) is not `@api`.
All are services under their class name, autowirable by type, private.
`ModelWriter::update()` writes a table without a registered model row by row —
Contao 5's `Model::getClassFromTable()` throws for one instead of guessing. Both `update()`
and `create()` refuse a key that is no column (before v1.4.0 was tagged, `update()` on a
model table reported such a key as written — `Model::save()` drops it silently). Since
v1.5.0 a DCA field without a column may wait for an `onbeforesubmit_callback` (see the
callbacks table above) and `DcaCallbacks::beforeSubmit()` is public; `update()` reports what
the callbacks added. **Behaviour change for API callers:** onbeforesubmit runs even
without `$saveCallbacks`, like onsubmit — the record callbacks are the table's rules.

**Secrets in the log of `contao:ai:run`** (v1.5.0, `Service\CommandLineRedactor`): the line
is logged before the run, so values of options and `--set` keys whose name reads like a
secret, plus the contract's `secrets`, are blanked first. It protects `tl_log` only — the
line still reaches the server and, from the chat, the model provider; say so wherever
this is documented, don't sell it as more. Since v1.6.0 the redactor also reads a quoted
value that is itself a command line (how Symfony logs `contao:ai:run`) — but a value whose
first key is a secret is blanked whole, never split (`"password=a b"` read as a line kept
`b`) — and `redacted()` returns the blanked values, so the console error listener can
strike them from the message. Since v1.14.0 it also blanks the short form of a secret
option (`-p x`, `-px`, `-p=x`, bundled as `-rp x`; `secretShortcuts()` reads the letters
from the target's `InputDefinition`) and the password of a URL (`scheme://user:pw@host`)
in any token.

**`contao:ai:run` hands on `--operator`** (v1.7.1): when the target defines an `operator`
option that takes a value, the run's `--operator` is inserted right after the command name
(behind `--` it would be an argument), written as its own token or, starting with `-`, in
the `=` form. The line in the log carries it too. A line whose own `--operator` names
another user — or none: an empty value after ours would win — is a refusal; the same user
passes. Decisive is the outcome, not the input form: the line as it will run is bound the
way the command binds it (keeping what was parsed before a binding error, as with
`ignoreValidationErrors()`), and the run is refused unless the command would find exactly
this user — so shortcut clusters (`-xo system`), a value equal to the option's default and
a padded name are caught too. The raw-token check before it only decides whether to insert. Before, the operator reached only the log
entry, and Consho's write commands stored the shell user in `tl_version`.

- **For the console and the back end, not for a front-end request.** `DcaCallbacks` uses
  the current request's session and, without a token, puts `contao-ai` (an admin) into the
  token storage for the length of a callback. In a front-end request that would be the
  visitor's request. No caller does this today; don't add one without changing that.
- **Save callbacks of an update run before the writer's transaction** (in
  `convertFields()`), as in `DC_Table`, which is not atomic there either. A side effect of
  a save callback (Consho records old URLs) stays when the write is rolled back afterwards.
- **A create's save callbacks run after its INSERT** (`runDeferredSaveCallbacks()` from
  `createVersion(created: true)`): oncreate → field save callbacks with the real ID →
  onsubmit → first version, as `DC_Table::create()` plus the saved mask. What a callback
  changes is written back to the row and merged into a model instance still in the
  registry.

## Finding an element by its text: `contao:content:find` (v1.10.0)

The search index is not a way to elements: `contao:search:query` answers pages, and a page
with `noindex` is not in the index (Contao's SearchIndexListener and the crawler skip it;
from Contao 5.7 a page can be set to be indexed anyway). On a staging or demo site
it is empty, and with search indexing disabled the tables can be missing altogether, which
the command answers as an error that says so. `contao:content:find` searches the text
columns of `tl_content` (`headline`, `text`, `html`) and answers each element with article, page, root and language — what a
caller needs to change the right one, and the right language. Since v1.11.0 each hit also
names the linked versions of its page and article, and the answer lists the roots when
there are several (see "Language versions" above). Keep it read-only and
voter-free like the other commands; the backend bundle filters by Contao's voters. When a
table or column joins the search, add a test with a known non-match.

## One plan, all or nothing: `contao:ai:apply` (v1.13.0)

`ApplyCommand` writes nothing itself: it runs the bundle's own commands through
`Application::doRun()`, as `contao:ai:run` does, inside one transaction. Keep it that way: a
step gets exactly what the single command gets, or the guarantees of that command stop
holding inside a plan.

- **What a step may be is a fixed list** (`ApplyPlan::STEPS`: command, how it takes the ID,
  its options, whether it takes `set`). A new step type needs its options checked against the
  command's `configure()`, and every table it writes in `ApplyCommand::TABLES`, so the engine
  check covers it. A table family joins only with a test that it rolls back with the rest.
- **`@name` is resolved in two places only** (`ApplyReferences`): a whole value and an insert
  tag argument. Do not widen it to free text; e-mail addresses and mentions must pass
  unchanged.
- **The cache is invalidated a second time after the commit.** Each step invalidates inside
  the open transaction, and a page request in that moment would cache the old state again.
- **Only `\InvalidArgumentException` from resolving a reference fails a step quietly.** Around
  `doRun()` the same class out of a command's own code is a defect and goes to
  JsonErrorBoundary; the `catch (\Throwable)` rolls back first either way.

## Layout modules (v0.16.0)

`contao:layout:module --layout --module --col [--remove]` validates module, theme and
column. Columns of a classic layout come from `LayoutModuleCommand::legacyColumns()`,
copied from Contao's `ModuleWizard`. **Quote column names in SQL here: `rows` is a reserved
word in MySQL 8** — unquoted, the query fails with a syntax error no unit test can see.

Since v0.24.0 `--module content-<id>` puts a **theme's content element** into a column —
Contao 5.7 stores it in `modules` as `mod: "content-<id>"` (`ModuleWizard`, `PageRegular`).
The element must be a `tl_content` row with `ptable = tl_theme` and the layout's theme as
`pid`; removing does not look the element up, so a deleted one can still be taken out.

## fileTree values on write (v0.24.0)

`convertFields()` refuses a `fileTree` value that resolves to no file
(`refuseInvalidFileTreeValues()`, on the raw input): single — a UUID, or the 16-byte binary;
multiple — a JSON list or comma list of UUIDs, or Contao's serialized form. A multiple field
takes the JSON list reads answer it with, so a read value can be written back. Until v0.24.0
`external=["<uuid>"]` stored the JSON text and answered ok, and a comma list dropped a part
that was not a UUID without a word (`FileTreeValueRefusalTest`).

The serialized form counts only as `serializedFileList()` reads it (v1.16.2): a plain list in
exactly the form `serialize()` writes, each element a UUID (binary or text). It is converted
element by element and never split at commas. Before, anything that unserialized to an array
passed, and the conversion split the text at commas: `a:0:{},<uuid>` stored `<uuid>`, which
Contao reads as an empty list.

## Lines on Contao's log channels

A line written to `monolog.logger.contao.*` takes `$this->logContext(ContaoContext::…)`.
Without it Contao's processor labels a console line FE / N/A.
`ContaoChannelContextTest` scans `src/` for such lines.

## Things that go wrong here

Both of the following are already pinned by tests. Extend those tests when you
add a command; do not write new ones for the same rule.

**1. A command that needs an optional Contao bundle must be excluded by filename
pattern — and the pattern is a filename, not a concept.**

`services.yaml` auto-discovers `../src` and excludes the commands depending on
`news`, `calendar`, `faq` or `comments` by pattern; `loadExtension()` then loads
`services_<bundle>.yaml` only when that bundle is installed.

Once, four new `tl_calendar` commands were named `Calendar*Command`,
while the calendar exclusion reads `Event*.php` — the name the existing commands
happened to have. All four slipped through and were registered on installations
with no calendar bundle at all.

> **Neither half of that failure is visible from reading the YAML.** A new
> command whose name does not match the existing family is the dangerous case.

Enforced by `tests/Command/PluginCommandRegistrationTest.php`.

**2. A command that calls the writer must call `$this->framework->initialize()`.**

The writer resolves its model class through `$GLOBALS['TL_MODELS']`, which is
empty until the framework is initialised. A command converted from raw SQL to the
writer does not inherit the initialisation, because raw SQL never needed one.

This shipped once and died on the first real run, with 603 green unit tests and a
clean `--dry-run` behind it — the tests mock the framework away, and a dry run
writes nothing and therefore never reaches the writer.

Enforced by `tests/Command/WritePathTest.php`, which pairs the two statically.

**3. A verification claim is not a verification.**

The `Contract` classes exist to keep "the command writes a version" apart from
"the command claims it writes a version". Do not flatten them into one object —
a caller cannot recover the difference afterwards.
