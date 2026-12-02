# Repository guidelines

This repository contains the standalone Typecho Toolbar plugin. Keep Typecho core, themes, local Docker configuration and site data outside this repository.

- Keep the install directory `Toolbar`, namespace `TypechoPlugin\Toolbar`, and the root `Plugin.php` Typecho entry point. Put implementation, assets and test tooling under `code/`.
- Use four spaces, Typecho's native hooks, URLs and access checks. Scope front-end styles to the toolbar, and keep plugin settings and actions within Typecho's native plugin settings route. Do not add custom tables.
- Test login or saves only against a disposable site with synthetic accounts. Do not commit credentials, databases, session files, logs or private fixtures.
- Develop on `dev`. GitHub Actions verifies `dev`, pull requests and `main`. Only a new stable version at the tip of `main` can publish a release. Set `@version` and the asset version together before merging a release.
- Package tracked runtime files from the commit using the workflow's explicit allowlist. Do not ship `docs`, `test`, `tests`, workflow files, build scripts or development configuration. Include the ZIP and `update.json` in the same release; never overwrite a published release.
- The updater uses only the official GitHub release URLs and verifies SHA-256 before extraction. Never add a branch archive or unverified download fallback.
- Commit or push only when requested. Use an emoji plus Conventional Commit title.
