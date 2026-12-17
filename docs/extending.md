# Extending: the public write API

For bundles that add their own commands for agents (an `#[AiContract]` command) and write through
this bundle. How the commands themselves behave is described in [behaviour.md](behaviour.md).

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
callbacks table in [behaviour.md](behaviour.md#callbacks-run-as-in-dc_table-v140)) and `DcaCallbacks::beforeSubmit()` is public; `update()` reports what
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

