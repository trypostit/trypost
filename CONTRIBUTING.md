# Contributing to TryPost

Thanks for helping improve TryPost. A pull request with a clear outcome and its tests is the easiest
to review.

## What you can send

These rules apply to people outside the `trypostit` organization. Members and users with write
access to this repository skip them, and so does Dependabot.

You can open a pull request without an issue for:

- Bug fixes.
- Small improvements and clean-ups that do not change how a feature works.
- Translations and documentation.

These need an issue with the `approved` label before you write code:

- New features, networks, post types and integrations.
- Changes to how an existing feature works or looks.
- Large refactors, new dependencies, migrations, and changes to the REST API, MCP tools, webhooks,
  OAuth scopes or billing.

To propose one, open a [feature request](https://github.com/trypostit/trypost/issues/new?template=feature_request.yml)
and wait. A maintainer adds `approved` when the change fits TryPost. Then link the issue in your
pull request with `Closes #<number>`.

The `Contribution policy` workflow applies these labels:

| Label | Meaning |
| --- | --- |
| `external` | The author is outside the organization. The workflow adds it. |
| `needs-approved-issue` | A maintainer decided that the pull request needs an approved issue. The `Contribution policy` check fails until the pull request closes an issue with the `approved` label. If it does not in 7 days, the workflow closes the pull request. |
| `approved` | A maintainer accepts the issue. Pull requests that close it pass the check. |
| `policy-exempt` | A maintainer turned the check off for this pull request. |

A maintainer who reopens a closed pull request starts a new 7-day period.

## Before you open an issue

- Use an issue form. The workflow closes an issue from outside the organization that does not come
  from a form or that leaves a required answer empty.
- Search the existing issues first.
- Use [Discussions](https://github.com/trypostit/trypost/discussions) for questions and ideas that
  are not a specific request yet.
- Report a vulnerability as [SECURITY.md](SECURITY.md) says, never in a public issue.
- Remove access tokens, API keys, `.env` values and personal data from logs and screenshots.

## Development setup

You need PHP 8.5, Composer, Node 26, PostgreSQL or MySQL, and Redis. `composer setup`
runs the migrations, so create the database first: `.env.example` points at a PostgreSQL database
named `trypost`. For MySQL or other credentials, copy `.env.example` to `.env` and change the
`DB_*` values before you run it.

```bash
git clone https://github.com/trypostit/trypost.git
cd trypost
composer setup
composer dev
```

[`AGENTS.md`](AGENTS.md) holds the rules of the codebase: where code lives, how to name things, how
to write copy, and the decisions behind each area. Read the sections for the area you change, and
follow them.

## Working with a coding agent

Claude Code, Codex, Cursor and most other coding agents read `AGENTS.md` on their own. Its
"Issues and pull requests" section gives your agent these same rules: what it may send without an
approved issue, how to fill the issue form and the pull request template, and the release notes.
You are still the author: read what your agent writes before it is posted, because it shows under
your account.

## Pull requests

1. Make sure the change is one you can send (see [What you can send](#what-you-can-send)).
2. Start a new branch from the current `main`.
3. Add or update the tests for the behavior you change. A test for a fix must fail without the fix.
   Run the narrowest set: `php artisan test --compact <file>`.
4. Run `vendor/bin/pint --dirty` and `npm run lint`.
5. Write the release notes (see below).
6. Open the pull request with the template, and link the issue it closes. Its title is one
   imperative sentence that says what the user can do now or what stops going wrong, for example
   `Retry a LinkedIn video that is still processing`: no `fix:` or `feat:` prefix, no class or file
   names. It becomes the commit on `main` and the line in the release.

Keep the branch up to date with `main`. Pull requests are merged with **Squash and merge**.

Do not commit `.env` files, credentials, `public/build`, `public/hot`, uploaded media, or real user
data.

## Release notes

Each pull request writes its release notes in its own file, `changelog.d/<branch>.md` (with `-` for
`/`), so two pull requests never change the same lines. [`changelog.d/README.md`](changelog.d/README.md)
has the format. A pull request with no change that a user can see gets the `no-changelog` label
instead. The `Release notes` check fails when it has neither.

## Translations

TryPost ships in every locale of `App\Enums\User\Locale`. A new lang key goes into every `lang/<locale>` file, and
`LocalizationParityTest` fails when one is missing. English is the source text: write the other
languages natively, not word for word, and check that a button or a menu item still fits on one line.

## Databases

TryPost runs on PostgreSQL and MySQL. Every query and migration must work on both. Schema changes
go in a new migration, never in an existing one.

## Security-sensitive changes

Keep the boundaries that [SECURITY.md](SECURITY.md#what-counts) lists, and their tests. A pull
request that adds an OAuth scope, a public endpoint, a URL that TryPost fetches for a user, or a
change to money (balance, Stripe) says so under "Risk and security".

## Licensing

TryPost is licensed under the [GNU Affero General Public License v3.0](LICENSE.md). By sending a
pull request, you agree that your contribution is licensed under the same terms. A contribution
must be your own work, or you must name the source and the license of what you did not write.
