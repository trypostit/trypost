Closes #

<!-- A new feature or a change to how TryPost works needs an issue with the `approved` label first: see https://github.com/trypostit/trypost/blob/main/CONTRIBUTING.md#what-you-can-send -->

## Type of change

- [ ] Bug fix
- [ ] Small improvement, with no change to how a feature works
- [ ] Translation or documentation
- [ ] New feature or change to existing behavior (needs an approved issue)

## What changes

<!-- The outcome for the user first, then one line per surface it touches: web, REST API, MCP, webhooks, emails, publishing, self-hosted. -->

## Release notes

- [ ] `changelog.d/<branch>.md` describes what a user sees, or the PR has the `no-changelog` label

## Deploy

<!-- Migrations, new env values, Stripe webhook events, queues, an order to run them in. Write "Nothing" when a plain deploy is enough. -->

## Risk and security

<!-- New OAuth scopes or permissions, money (balance, Stripe), data that is deleted or moved, public endpoints, network calls. Write "None" when there is none. -->

## Rule exceptions

<!-- Remove this section unless the PR sets a rule of AGENTS.md aside (an `eslint-disable`, a union type or `mixed` parameter, a hard-coded URL, …). Name each one and its reason. -->

## Docs

<!-- The trypostit/trypost-docs pull request, or "Not needed". -->

## Verification

- [ ] The tests for the changed behavior pass, and a test for a fix fails without it
- [ ] `vendor/bin/pint --dirty` and `npm run lint` are clean
- [ ] New lang keys are in all 16 locales
- [ ] A query or migration works on PostgreSQL and MySQL, or the PR has none

## Test checklist

<!-- One line per thing to try in the app, ticked once it was tried. -->

- [ ]

## Screenshots

<!-- Before and after, for a visible change. Remove this section when not applicable. -->
