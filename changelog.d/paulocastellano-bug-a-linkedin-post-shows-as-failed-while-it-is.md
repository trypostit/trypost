### Fixed

- When LinkedIn refuses a post or does not answer, the error now says that the post may already be
  live and to check LinkedIn first. Before, it said that the content was invalid or to try again,
  which could publish the post twice.
- TryPost now tries a LinkedIn post again by itself when it could not reach LinkedIn at all. Before,
  the post failed at once.
- A LinkedIn post interrupted while it was being sent is no longer sent a second time. It fails and
  asks to check LinkedIn first. Before, it could be published twice.
- Retrying a failed LinkedIn post that may be live now asks to confirm first that it is missing on
  LinkedIn. Before, the retry sent it again at once.
