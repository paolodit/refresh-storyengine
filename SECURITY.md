# Reporting security issues

Use [Report a vulnerability](https://github.com/paolodit/refresh-storyengine/security/advisories/new) under the repository’s Security tab. If the form is unavailable, contact the maintainer privately. Do not open a public issue or pull request for a suspected vulnerability.

Include the plugin, WordPress and PHP versions, the affected feature, the minimum user role involved and a minimal reproduction on a clean test site with [fictional content](docs/demo/README.md). Describe the expected and actual behaviour. Do not include credentials, personal data, real articles, production URLs, raw logs, exports or database dumps.

Keep provider keys in server configuration where possible. If a credential was exposed, revoke or rotate it immediately. Restrict the StoryEngine capability to trusted editors. Review [data flows](docs/photography.md) before enabling remote services. No provider credentials are needed for the automated checks.

## Before installing

Use the plugin ZIP from [GitHub Releases](https://github.com/paolodit/refresh-storyengine/releases) and compare the SHA-256 digest with the release notes, or build it yourself using [the packaging instructions](CONTRIBUTING.md). Back up the site and test on staging first. Use a maintained WordPress and PHP version. Minimum compatibility versions are not recommendations for a production host.
