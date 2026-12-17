# Contributing

Thank you for your interest in contao-ai-core-bundle.

## Reporting a bug or suggesting a change

Open an [issue](https://github.com/webwerkwien/contao-ai-core-bundle/issues/new/choose). For a bug,
please include the Contao and PHP versions, the version of this package and the steps that lead to the problem.

Do not report security issues in a public issue. Use [private vulnerability
reporting](https://github.com/webwerkwien/contao-ai-core-bundle/security/advisories/new) instead.

## Pull requests

Pull requests are welcome **after we have agreed on the change in an issue**:

1. Open an issue that describes the problem and the change you have in mind.
2. Wait until the issue carries the label `pr welcome`. We may also answer that we will make the change ourselves or
   that we would solve it differently.
3. Open the pull request and refer to the issue (`Fixes #123`).

Pull requests without such an issue are closed with a short note, so that nobody does work that cannot be merged.

## Before you change code

[docs/behaviour.md](docs/behaviour.md) describes what the commands do and why: which values `--set` refuses, how
values are encoded, which callbacks run, how files, versions and moves are handled. Most of it follows Contao's
back end on purpose; a change that departs from the back end needs a reason in the issue.
[docs/extending.md](docs/extending.md) describes the API other bundles build on; a signature change there needs a
major version.

## What a contribution needs

- PHP and Contao versions as required in `composer.json`; `declare(strict_types=1)` in every file
- Writes go through the bundle's record writer, never through raw SQL — the `tl_version` entry is the point of
  the bundle
- A refusal is thrown as `\InvalidArgumentException` (exactly that class); every other exception reads as a defect
- For a bug fix, a test that fails without the fix; tests for every change. The gate must be green:

  ```bash
  composer ci   # PHPStan, then PHPUnit
  ```

  Tests that need a booted Contao framework skip themselves; a change in such a path also needs a check on a real
  installation, described in the pull request.
- Code, comments and commit messages in English; neutral example data (`example.com`), nothing from real sites
- A short note in the pull request on what changes for users of the package; the CHANGELOG entry is written at
  release

## Licence

By contributing, you agree that your contribution is licensed under the [MIT licence](LICENSE) of this project.
