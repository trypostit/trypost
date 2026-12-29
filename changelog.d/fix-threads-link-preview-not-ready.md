### Fixed

- A Threads text post with a link now waits and tries again when Threads has not loaded the link
  yet. Before, the post failed at once with the message "Fatal", even though the same post published
  a minute later. If Threads still cannot load the link after three more tries, the error says so.
