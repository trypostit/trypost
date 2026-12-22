### Fixed

- Self-hosted setups that uncomment the example SMTP settings no longer fail with an unsupported
  scheme error. Before, the commented mail scheme used `tls`, which Laravel rejects in favor of
  `smtp` (STARTTLS on port 587) or `smtps` (implicit TLS on port 465).
- The environment templates now declare `MAIL_SCHEME` instead of the removed `MAIL_ENCRYPTION`
  setting so SMTP scheme overrides match the mail configuration.
