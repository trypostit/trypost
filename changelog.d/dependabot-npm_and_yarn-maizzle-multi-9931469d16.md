### Security

- TryPost now runs on versions of its Redis and date libraries that fix their published security
  advisories, among them one where a self-hosted install with `REDIS_PERSISTENT=true` could mix up
  the Redis replies of two requests.
