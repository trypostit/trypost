### Security

- TryPost now runs on Laravel 13.48 and Carbon 3.16, which fix the security advisories published
  for the versions it shipped with.
- A self-hosted install with `TRUSTED_PROXIES=*` now takes the client IP from the proxy the
  request came from. Before, a visitor could send a fake IP in `X-Forwarded-For` and get around
  the per-IP limits.
