### Fixed

- When LinkedIn does not confirm the comment of a post, the error now says to check the post on
  LinkedIn, and trying again no longer sends the comment until someone confirms it is missing.
  Before, the comment could be published twice.
- TryPost now tries a LinkedIn comment again by itself when it could not reach LinkedIn at all.
  Before, the post failed at once.
