### Security

- TryPost now runs on versions of its billing, AI and Pinterest libraries that fix their published
  security advisories, among them an open redirect in billing and a missing size limit on files the
  AI downloads.
- A Pinterest channel is now recognized by its Pinterest account, not its username. Before, a
  channel was matched by a username that its owner could change and someone else could then take.
  Channels connected before this release move to the account on their next connection check or
  reconnect, and keep their posts and Insights.
