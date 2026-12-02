# Repository guidelines

This repository contains TypechoPro, a Typecho plugin with independently configurable Toolbar and SVG CAPTCHA modules. Keep Typecho core, themes, local Docker configuration and site data outside this repository.

- Keep the install directory `TypechoPro`, namespace `TypechoPlugin\TypechoPro`, and root `Plugin.php` and `Action.php` Typecho entry points. Put implementation, assets and test tooling under `code/`; keep module code in its own directory.
- Use four spaces, Typecho's native hooks, URLs and access checks, and keep styles scoped. Use native plugin settings and do not add custom tables.
- Modules default off, and switching them must not migrate other plugins or replace an action they own. Keep CAPTCHA challenges single-use and bound to their session and scene. Do not add compatibility for the previous standalone modules.
- Test login or saves only against a disposable site with synthetic accounts. Do not commit credentials, databases, session files, logs or private fixtures.
- Develop on `dev`. GitHub Actions verifies `dev`, pull requests and `main`. Only a new stable version at the tip of `main` can publish a release. Set `@version` and the asset version together before merging a release.
- Package tracked runtime files from the commit using the workflow's explicit allowlist. Do not ship `docs`, `test`, `tests`, workflow files, build scripts or development configuration. Include the ZIP and `update.json` in the same release; never overwrite a published release.
- The updater uses only the official GitHub release URLs and verifies SHA-256 before extraction. Never add a branch archive or unverified download fallback.
- Commit or push only when requested. Use an emoji plus Conventional Commit title.
