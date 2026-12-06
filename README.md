# Host Panel — Phase 8.2 development import

Controller and node sources from the existing Phase 8.2 archives. CI builds and tests on GitHub-hosted runners only. No deployment workflows, environment secrets or production database connections are used by CI. Existing connection-test workflow is not included in this import; preserve it when merging.

Never publish the live controller `.env`, APP_KEY, node credentials, licenses, SSH keys or customer data. Preserve `/var/www/.env` on the live server. The controller includes its original bundled node sources for compatibility; `node/` is the independent node package. Phase 8.2 is a development preview with manual job delivery; production isolation and quotas are not implemented or verified. Dependency lockfiles were absent in the source archives; builds are not yet reproducible. Review and pin dependencies/actions before production.

Production deployment setup and release requests are documented in
[the deployment guide](deployment/README.md).
