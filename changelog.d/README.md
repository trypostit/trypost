# Unreleased notes

Each pull request writes its release notes in its own file here, so two pull requests never change
the same lines. Name the file after the branch, with `-` for `/`:
`changelog.d/fix-instagram-reel-cover.md`.

```md
### Fixed

- A Facebook Reel with a cover now publishes with it. Before, the cover was dropped when the
  video took more than a minute to process.
```

- Put each change that a user can see under one of these groups: `### Added`, `### Changed`,
  `### Removed`, `### Fixed`, `### Security`. A file can have more than one group.
- Write one `- ` item per change, for the person who uses TryPost, not for a developer: no class
  names, file paths or pull request numbers. Say what changed. For a fix, say what happened before.
  Continue a long item on the next line, indented by two spaces.
- Write a step that a self-hosted install must take after the upgrade as a bold sentence that ends
  with a full stop, for example `- **Run php artisan migrate after you upgrade.**`. The release lists
  these items first, under "Action needed after you upgrade". Use bold for nothing else.

The `Release notes` check reads every file here on each pull request. A pull request with no change
that a user can see gets the `no-changelog` label instead of a file.

`/release` reads the files into the GitHub release and the customer email, and its artifacts pull
request deletes them.
