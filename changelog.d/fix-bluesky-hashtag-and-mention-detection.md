### Fixed

- An email address in a Bluesky post stays plain text. Before, `tips@nytimes.com` mentioned the
  account `@nytimes.com`, which got a notification. The same goes for a Mastodon address, such as
  `@alice@mastodon.social`, and for a name inside a link.
- Bluesky hashtags with `_` or `-`, such as `#black_friday`, link in full. Before, the link stopped
  at `#black`.
- `#1`, the `#️⃣` emoji and the `#` part of a web address no longer become hashtags on Bluesky.
- Bluesky hashtags typed with the full-width sign of Japanese keyboards, such as `＃タグ`, now link.
- A hashtag over Bluesky's length limit stays plain text.
- The Bluesky preview underlines the mentions, hashtags and links the post will have. Before, it
  stopped at `@alice` in `@alice.bsky.social` and at `#self` in `#self-hosted`.
