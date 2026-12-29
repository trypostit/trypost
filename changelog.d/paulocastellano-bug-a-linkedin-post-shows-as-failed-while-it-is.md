### Fixed

- When LinkedIn refuses a post or does not answer, the error now says that the post may already be
  live and to check LinkedIn first. Before, it said that the content was invalid or to try again,
  which could publish the post twice.
- TryPost now tries a LinkedIn post again by itself when it could not reach LinkedIn at all. Before,
  the post failed at once.
