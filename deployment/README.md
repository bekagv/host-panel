# Phase 8.2 production deployment

The controller and node workflows run independently after a request file changes on
protected `main`. Each downloads a prebuilt, signed GitHub release and sends it to
a dedicated host executor. CI continues to build and test the existing Phase 8.2
sources. The signing key stays with the release operator.

## AlmaLinux host installation

From a reviewed checkout run one command on the corresponding host. Use the
existing `deploy` account and trusted `/etc/host-panel-deploy/release-keyring.gpg`.

| Host | Command |
| --- | --- |
| vps3880699 · 162.35.53.166 | `sudo bash deployment/install-controller.sh` |
| vps3896967 · 206.72.200.114 | `sudo bash deployment/install-node.sh` |

Set each GitHub environment's SSH_HOST to its listed IP, SSH_USER to deploy,
and SSH_PORT to its existing port. Review the existing restricted SSH key
authorization and baseline instructions below before enabling any deployment.
Install AlmaLinux's policycoreutils-python-utils, libselinux-utils, GnuPG,
Python 3.11+ and the target runtime first. The installers register persistent
SELinux file contexts for releases and label their files. Keep the existing
SELinux policy enforcing. Inspect AVC audit events on staging if a custom
policy denies access.

The controller policy uses apache, PHP 8.4, php-fpm.service and a loopback
HTTP health endpoint on port 80. Adapt the supplied Nginx location fragment
to the existing vhost and actual FPM socket. Configure that vhost to handle
loopback requests with Host 127.0.0.1. Keep the original TLS, listener and
other site directives. For the baseline create `release-health.php` in the
baseline root containing `<?php echo basename(__DIR__), "\n";`. The readiness
probe compares both the static marker and the PHP worker's release directory.
Nginx passes the resolved release path to FPM on every request. Test config
and perform the initial web-root switch separately under maintenance control.

After installation and baseline adoption run
`sudo -u deploy sudo -n /usr/local/sbin/host-panel-deploy --probe`.
The probe checks the original environment and storage metadata without reading
credentials, modifying the schema, reloading a service or switching releases.

## Automated signing and controlled migrations

On an isolated signing machine provision a signing-capable subkey certified
by primary fingerprint `60C9C138221B22A7EBA1E8F5229D654C9C23AB47` on a
hardware token or isolated gpg-agent. Keep the primary private key offline.
An operator-authorized local queue or release scheduler calls
`deployment/sign-release.sh TARGET COMMIT SEQUENCE REVIEWED_SHA256 DIRECTORY`
after approving the build digest. The script validates the ZIP and canonical
manifest and uses the agent in batch mode. An unavailable or locked signer
fails the operation. Publish the ZIP, manifest and resulting detached
signature together. Never give pull request jobs access to the agent socket.
Refresh the existing public keyring on the hosts through your trusted
administration channel if a new signing subkey is introduced.

Future backward-compatible migrations run separately on the controller.
Preview the active revision with
`sudo bash deployment/migrate-controller.sh preview FULL_ACTIVE_SHA`.
Review the migration code and test on a restored database copy first.
After verifying a restorable backup, authorize application locally with
`sudo bash deployment/migrate-controller.sh apply FULL_ACTIVE_SHA VERIFIED_BACKUP_ID`.
Both commands lock against deployments and use apache and the existing
environment. The backup ID records the administrator's attestation.
A code rollback does not reverse schema changes.

## Configure GitHub

1. Protect `main` with required CI checks and restricted writes. Restrict
   bypasses. Require review of changes to `.github/workflows/`, `deployment/`,
   and the release request files. Restrict who can publish releases and protect
   the `deploy-*` release tags.
2. In **Settings → Environments**, configure required reviewers for both
   **controller** and **node-nj-01**, disable **Prevent self-review** for the sole administrator, disable
   administrator bypass, and restrict deployment branches to `main`. The
   workflows also verify an explicit approval from the run's GitHub review
   history before contacting SSH. A repository plan must support required
   environment reviewers. An unavailable approval history fails the job.
3. Keep `SSH_PRIVATE_KEY` and `SSH_KNOWN_HOSTS` as environment secrets and supply
   the existing `SSH_HOST`, `SSH_PORT`, and `SSH_USER` variables. Verify host
   keys out of band. Every authorized copy of the deployment key must use the
   forced command below. If the current key grants interactive or privileged
   access, replace the authorization on the host or rotate the existing secret
   to a dedicated key. The **Test Server Connections** workflow exercises
   the restricted executor using its `probe` command.

## Install the protected executor

Run the applicable command from the root of a reviewed checkout on each host.
Supply the existing dedicated SSH account configured as `SSH_USER`. Export the
designated, independently verified release signing public key into
`/root/host-panel-release.gpg` using `gpg --export FULL_FINGERPRINT` on a trusted
machine. The file should contain only the intended signing key and its subkeys.
Keep the private signing key off runners and servers. Rotation requires an
administrator to verify and replace the pinned public key on both hosts.

Linux hosts need OpenSSH, sudo, systemd, GnuPG `gpgv`, and a distribution
Python 3.11 or newer. On Enterprise Linux with an older default Python, install
the versioned Python 3.11 package. The installer selects a supported
interpreter. The controller also needs PHP CLI at `/usr/bin/php` and curl. The
node needs Linux amd64 and the existing `hostnode` service account.

**Controller** (replace `hostdeploy`, `www-data`, `php8.4-fpm.service` and
`3000` with the dedicated SSH user, application user, reloadable unit and
loopback port for your installation):

```sh
sudo bash deployment/install-executor.sh controller hostdeploy /root/host-panel-release.gpg www-data php8.4-fpm.service 3000
```

**Hosting node** (replace `hostdeploy` with the node's dedicated SSH user):

```sh
sudo bash deployment/install-executor.sh node-nj-01 hostdeploy /root/host-panel-release.gpg
```

The installer provisions the executor, target policy, pinned keyring, lock and
exact sudo rules. It leaves live applications, SSH daemon settings, service
units, and deployment pointers as they are. After reviewing an existing policy
or sudoers drop-in, an administrator can replace that file before running the
installer again. Keep `/opt/host-panel-deploy`, `/etc/host-panel-deploy` and
the installed executables under root control, including their parents.

Use a dedicated non-root SSH account and a root-managed authorized-keys file.
Restrict sshd to that key source for this account. Disable password authentication,
forwarding, PTY, user rc, and user-controlled environment variables. In the
account's authorized-keys file, add the existing deploy public key with the
following forced command, and remove unrestricted authorizations for it:

```text
restrict,command="/usr/local/sbin/host-panel-deploy-ssh" ssh-ed25519 PUBLIC_DEPLOY_KEY
```

The key can invoke precisely `probe`, `dry-run` and `deploy`. Administrator
recovery is a local root operation. Keep the SSH account out of other sudo and
service-management roles. Check the effective sshd policy with `sshd -T -C`
for this account before relying on the forced command.

## Adopt the release layout in staging first

The installer can run before the release layout is active. When ready to test
cutover on a staging host, create a root-owned baseline release under
`/opt/host-panel-deploy/releases/baseline` with the existing known-good files.
Have the administrator point `/opt/host-panel-deploy/current` to the relative
target `releases/baseline`. Preserve the sequence and pointer across upgrades.

### Controller baseline

Back up the deployment and database according to the site's existing procedure.
Keep the original file at `/var/www/.env` and the original directory at
`/var/www/storage`. The release symlinks point directly to these paths, preserving
the file inode, APP_KEY, database settings, and storage. Verify the service user
can read the original environment and use the existing storage directories.

Put a known-good controller tree with its working dependencies and frontend
assets in the baseline directory. Link its `.env` to `/var/www/.env` and its `storage` to `/var/www/storage`. Set the controller's document root to
`/opt/host-panel-deploy/current/public` and account for server-specific
symlink, PHP OPcache, and SELinux behavior. Provide a loopback listener that
serves the controller at `/up` and responds with HTTP 200. Create
`public/host-panel-release.txt` in the baseline with `baseline` and a final
newline. Serve it without caching on the loopback listener. The executor writes
and checks this marker for each release to verify the listener resolved the
selected document root. Configure the local
web/PHP service to reload its workers and resolve the new release path after a
switch. Verify these behaviors on staging before adopting the layout in production.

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

## Verify a release without activating it

After the reviewed workflow is on `main`, choose **Verify signed release on host
(dry run)** in GitHub Actions. Select the target environment and enter the full
revision of its published signed release. The dry run uses the same authenticated
SSH transport and approval gate as deployment. It verifies the manifest
signature, SHA-256, sequence and ZIP contents in a temporary directory. It also
checks the active release layout and health. On the controller it checks the
original environment and storage, the reload capability and the local health
and document-root marker. On the node it checks the executable link, enrollment
file readability as `hostnode`, account, running PID and service status.

The dry run executes no candidate code, reloads no services and leaves both the
active pointer and release sequence in place. A pending recovery blocks the
dry run. An administrator handles recovery explicitly. The **Test Server
Connections** workflow runs the readiness checks alone. Review the server's
compatibility with the required layout in staging before running either workflow
against production.

## Production state and compatibility

| State | Executor behavior |
| --- | --- |
| `/var/www/.env`, APP_KEY and database settings | Symlink to the original file and check readability as the service user. |
| Existing databases and controller storage | Reuse `/var/www/storage` and perform a read-only schema check during live controller activation. Migrations remain a separate operation. |
| Customer directories under `/home/hpc*` | Leave provisioning and home directories outside the executor. |
| `/var/lib/hostnode/host-node/config.json` | Check readability as `hostnode` without loading or replacing credentials. |
| SSL certificates and LiteSpeed configuration | Leave certificate paths, renewal hooks, listeners, vhosts and service configuration outside the executor. Node health checks use service status only. |

The controller preparation command runs signed candidate code under the app
user during deployment. The deployed applications retain the permissions of
their service accounts, so sign only reviewed code and dependencies. Verify
PHP CLI and web SAPI versions, unit names, SELinux policy, loopback routing, and
the legacy node service layout on staging. The node readiness check expects
`host-node.service`, `lshttpd.service`, and `mysqld.service`, as used by the
Phase 8.2 installation notes.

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
