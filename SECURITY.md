# Security policy

## Supported versions

Security fixes land on `main`, ship to TryPost Cloud with the next deploy, and go out to self-hosted
installs in the next release. Older releases get no backports: upgrade to the latest release.

| Version | Supported |
| --- | --- |
| TryPost Cloud | Yes |
| Latest release | Yes |
| Older releases | No |

## Reporting a vulnerability

Do not open a public issue, discussion or pull request. Use **Security → Report a vulnerability**
on this repository ([open a private advisory](https://github.com/trypostit/trypost/security/advisories/new)).
If you cannot use it, write to support@trypost.it with "Security" in the subject and no technical
details in the first message.

Include:

- the affected version or commit, and whether it affects TryPost Cloud, self-hosted, or both;
- the impact and a realistic attack scenario;
- minimal steps to reproduce, or a proof of concept;
- whether data may already be exposed;
- a suggested fix, if you have one.

Test only against your own install or your own TryPost Cloud account. Do not access other people's
data, do not send spam through connected channels, and do not run load tests against TryPost Cloud.

You get an answer within seven days. Give us a reasonable time to ship a fix before you publish
anything.

## What counts

These boundaries must hold, and a bypass of any of them is a vulnerability:

- A user sees and changes only the workspaces they are a member of, with the permissions of their
  membership.
- An API key and an MCP connection reach only their own workspace.
- OAuth tokens of connected channels, API keys and secrets never show in responses, logs or exports.
- A URL that TryPost fetches for a user (media, link previews, a Mastodon instance) cannot reach the
  server's internal network.
- Webhook deliveries are signed, and a balance or a payment changes only through its own flow.
- The admin area opens only for the emails listed in `ADMIN_EMAILS`, and never on self-hosted.

These are not vulnerabilities on their own:

- Someone with access to the server, its `.env` or its database on a self-hosted install.
- A self-hosted install that sets `TRUSTED_PROXIES=*`, which lets a client choose its own IP.
- Reports from automated scanners without a working attack.
