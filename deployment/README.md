# Phase 8.2 production deployment

The controller and node workflows run independently after a request file changes on
protected `main`. Each downloads a prebuilt, signed GitHub release and sends it to
a dedicated host executor. CI continues to build and test the existing Phase 8.2
sources. The signing key stays with the release operator.

## Configure GitHub

1. Protect `main` with pull request reviews and required CI checks. Restrict
   bypasses. Require review of changes to `.github/workflows/`, `deployment/`,
   and the release request files. Restrict who can publish releases and protect
   the `deploy-*` release tags.
2. In **Settings → Environments**, configure required reviewers for both
   **controller** and **node-nj-01**, enable **Prevent self-review**, disable
   administrator bypass, and restrict deployment branches to `main`. The
   workflows also verify an independent approval from the run's GitHub review
   history before contacting SSH. A repository plan must support required
   environment reviewers. An unavailable approval history fails the job.
3. Keep `SSH_PRIVATE_KEY` and `SSH_KNOWN_HOSTS` as environment secrets and supply
   the existing `SSH_HOST`, `SSH_PORT`, and `SSH_USER` variables. Verify host
   keys out of band. Every authorized copy of the deployment key must use the
   forced command below. If the current key grants interactive or privileged
   access, replace the authorization on the host or rotate the existing secret
   to a dedicated key. The legacy manual connection workflows expect an
   interactive command and will fail with the restricted deployment key.

## Bootstrap each host during a maintenance window

Install from a reviewed checkout as an administrator. The executor expects Linux,
Python 3.11+, OpenSSH, sudo, systemd and GnuPG. The controller additionally needs
curl, PHP CLI and an existing healthy local PHP/web stack. The node package
targets Linux amd64 and uses the existing `host-node.service`.

Install these files and directories with root ownership. The SSH deployment user
must have no write access to these paths or their ancestors.

```sh
install -d -o root -g root -m 0700 /etc/host-panel-deploy
install -d -o root -g root -m 0755 /opt/host-panel-deploy
install -d -o root -g root -m 0755 /opt/host-panel-deploy/releases
install -o root -g root -m 0755 deployment/host-panel-deploy /usr/local/sbin/host-panel-deploy
install -o root -g root -m 0755 deployment/ssh-entrypoint.sh /usr/local/sbin/host-panel-deploy-ssh
```

Install the independently verified release signing public key as a binary
OpenPGP keyring at `/etc/host-panel-deploy/release.gpg`. Export only the
designated key via `gpg --export FULL_FINGERPRINT` and verify its fingerprint
out of band. Every key in this keyring can authorize deployment. Keep signing
and deployment keys separate. Handle revocation and rotation on each host.

Use a dedicated, unprivileged SSH account with a root-managed authorized-keys
file. In its SSH policy, disable password authentication, forwarding, PTY,
user rc, and additional authentication key sources. Restrict the account's
`AcceptEnv` and disallow `PermitUserEnvironment`. Scope its only deploy key to
this command in authorized keys:

```text
restrict,command="/usr/local/sbin/host-panel-deploy-ssh" ssh-ed25519 PUBLIC_DEPLOY_KEY
```

Add a root-owned sudoers drop-in with `visudo -f /etc/sudoers.d/host-panel-deploy`.
Replace `DEPLOY_USER` with the account name. The empty quoted argument limits
sudo to an invocation with zero arguments.

```text
DEPLOY_USER ALL=(root) NOPASSWD: /usr/local/sbin/host-panel-deploy ""
```

For a fresh executor only, initialize `/opt/host-panel-deploy/sequence` to
`0` and create a root-owned release directory named
`/opt/host-panel-deploy/releases/baseline`. Set the relative symlink
`/opt/host-panel-deploy/current` to `releases/baseline` after preparing that
directory. Preserve the sequence and the current pointer across executor upgrades.

### Controller baseline

Back up the existing deployment and database under the site's backup procedure.
Stabilize the existing production `.env` and storage at
`/opt/host-panel-deploy/shared/.env` and `/opt/host-panel-deploy/shared/storage`.
Preserve the exact environment file, including APP_KEY and database settings, its
access restrictions, and the existing storage data. Both baseline and future
releases link to the same files. For a live migration to this layout, stop writers
while moving persistent state and ensure the application user can access the
result. Keep a single source of truth for production state. Initialize Laravel's
usual writable storage directories as the app user if they are missing.

Put a known-good controller tree with its working dependencies and frontend
assets in the baseline directory. Link its `.env` and `storage` to the shared
paths. Set the controller's document root to
`/opt/host-panel-deploy/current/public` and account for server-specific
symlink, PHP OPcache, and SELinux behavior. Provide a loopback listener that
serves the controller at `/up` and responds with HTTP 200. Create
`public/host-panel-release.txt` in the baseline with `baseline` and a final
newline. Serve it without caching on the loopback listener. The executor writes
and checks this marker for each release to verify the listener resolved the
selected document root. Configure the local
web/PHP service to reload its workers and resolve the new release path after a
switch. Verify these behaviors on staging before adopting the layout in production.

Write `/etc/host-panel-deploy/policy.json` with your actual service and app user:

```json
{
  "target": "controller",
  "app_user": "www-data",
  "service": "php8.4-fpm.service",
  "health_url": "http://127.0.0.1:3000/up"
}
```

The executor runs `panel:check-phase82` as the application user before switching
code. Apply database migrations separately under the existing backup procedure.
Keep schema changes compatible with both releases during a rollout. Code rollback
switches the release pointer and reloads workers. Shared data remains live during
rollback.

### Node baseline

Place the existing known-good node binary at
`/opt/host-panel-deploy/releases/baseline/host-node` and point the existing
`/usr/local/bin/host-node` path at
`/opt/host-panel-deploy/current/host-node`. Preserve the systemd unit and
`/var/lib/hostnode` enrollment state. Verify the baseline service after the
one-time symlink change. The executor checks the restarted process is running
the selected binary and checks `host-node`, `lshttpd`, and `mysqld` remain
active for three consecutive samples. Verify end-to-end heartbeat separately
in your isolated staging environment. The deploy action does not call the
node installer or provisioning scripts.

Write `/etc/host-panel-deploy/policy.json`:

```json
{"target":"node-nj-01"}
```

## Prepare and request a release

Use an isolated, clean checkout of the reviewed commit on `main` with successful
CI. Prepare the controller using PHP 8.4, Composer 2 and Node 22. Use resolved
dependency lockfiles retained from a trusted build and review dependency changes
before signing. This Phase 8.2 import lacks tracked lockfiles, so resolve them in
the release workspace, record them as build inputs and use `npm ci` for rebuilds
from the retained npm lock. Install the controller's production Composer
dependencies with `composer install --no-dev --prefer-dist --no-interaction`
and build assets with `npm run build`. The packager takes those outputs and the
tracked application source, so use a fresh workspace with no unrelated vendor
or frontend files. Go follows `node/agent/go.mod`.

For each target, increment its release sequence. The destination must be a new
directory, preferably outside the checkout. For example:

```sh
target=controller
revision=$(git rev-parse HEAD)
output=/tmp/host-panel-release
bash deployment/package-release.sh "$target" 1 "$output"
gpg --local-user FULL_FINGERPRINT --detach-sign \
  --output "$output/release.manifest.sig" "$output/release.manifest"
gh release create "deploy-$target-$revision" --target "$revision" \
  --title "Deploy $target $revision" \
  "$output/release.zip" "$output/release.manifest" "$output/release.manifest.sig"
```

Inspect the archive before signing, including the dependency inputs. The manifest
binds the target, commit, monotonic sequence and archive SHA-256. The receiver
verifies the detached signature before inspecting the ZIP. The ZIP accepts
bounded regular files and directories with safe relative names, and the
node's package contains one binary. Never package production files or credentials.

Create a separate reviewed commit on `main` changing
`deployment/requests/controller.txt` or `deployment/requests/node-nj-01.txt`
to the full, lowercase release commit SHA and a final newline. For example:
`printf '%s\n' "$revision" > "deployment/requests/$target.txt"`. The release
commit must be an ancestor of the request commit. An authorized reviewer approves
the environment job in GitHub. Use a fresh request run for a retry, since an
Actions rerun cannot reuse a prior approval. To request the same release again
after a transient download or connection failure, add or change an optional
second line containing a unique retry ID of up to 64 letters, digits,
underscores or hyphens. A release already staged on the server requires a
new revision for a retry, after investigating the failure.

## Recover a failed activation

The executor holds a host-local lock and switches `current` atomically. A
failed health check restores the previous pointer and rechecks service health.
A pending journal survives an interrupted activation. With the incident
investigated, an administrator can run `/usr/local/sbin/host-panel-deploy --recover`
to restore and check the previous release. A failed rollback keeps the journal
for administrator recovery. Inspect service logs directly on the host because
the executor suppresses service and application output over SSH. Retain the
baseline, active, and recovery releases. Prune older root-owned releases
manually under the deployment lock.
