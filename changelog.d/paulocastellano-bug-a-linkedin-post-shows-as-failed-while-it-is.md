### Fixed

- A LinkedIn Page post that LinkedIn publishes but refuses as a duplicate of itself now shows as
  published, with its link. Before, it showed as failed while it was live.
- When LinkedIn refuses the content of a post or does not answer, the error now says that the post
  may already be live and to check LinkedIn first. Before, it said that the content was invalid or
  to try again, which could publish the post twice.
- TryPost now tries a LinkedIn post again by itself when it could not reach LinkedIn at all. Before,
  the post failed at once.
- A LinkedIn post interrupted while it was being sent is no longer sent a second time. It fails and
  asks to check LinkedIn first. Before, it could be published twice.
- On a self-hosted install, `posts:retry` now asks to confirm that a LinkedIn post that may be live
  is missing before it sends it again. Before, it only asked the general question.
