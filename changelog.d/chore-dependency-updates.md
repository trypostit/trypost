### Security

- **Run php artisan social:adopt-pinterest-account-ids after you upgrade.**
- TryPost now runs on versions of its billing, AI and Pinterest libraries that fix their published
  security advisories, among them an open redirect in billing and a missing size limit on files the
  AI downloads.
- A Pinterest channel is now recognized by its Pinterest account, not its username. Before, a
  channel was matched by a username that its owner could change and someone else could then take.
  Connected channels keep their posts and Insights. A Pinterest channel that was disconnected
  before the upgrade is removed, and its owner connects it again.
