### Added

- Label a Facebook post, Reel or video Story as AI-generated with the same switch as Instagram,
  TikTok, YouTube and X, also through the API and MCP. If Facebook doesn't add the label to a post,
  the post stays published and its card tells you. Facebook has no label for photo Stories.

### Changed

- **If you set FACEBOOK_GRAPH_API, change it to https://graph.facebook.com/v27.0 or remove it, since Facebook posts cannot be labeled as AI-generated on an older version.**

### Fixed

- A post sent through the API or MCP with `is_ai_generated` as `1` now gets the AI label on X and
  Instagram. Before, it was published without the label.
