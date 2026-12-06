"""Exercise release verification and activation without production services."""
import hashlib
import importlib.machinery
import importlib.util
import io
import os
from pathlib import Path
import stat
import struct
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch
import zipfile

loader = importlib.machinery.SourceFileLoader(
    "executor", str(Path(__file__).with_name("host-panel-deploy"))
)
executor = importlib.util.module_from_spec(importlib.util.spec_from_loader(loader.name, loader))
loader.exec_module(executor)


class DeploymentTests(unittest.TestCase):
    revision = "a" * 40
    target = "node-nj-01"

    @classmethod
    def setUpClass(cls):
        cls.keys = tempfile.TemporaryDirectory()
        cls.addClassCleanup(cls.keys.cleanup)
        cls.signing_home = Path(cls.keys.name)
        subprocess.run(
            ["gpg", "--homedir", cls.keys.name, "--batch", "--passphrase", "",
             "--quick-generate-key", "Deployment test <test@example.test>", "ed25519", "sign", "1d"],
            check=True, capture_output=True,
        )
        with (cls.signing_home / "release.gpg").open("wb") as keyring:
            subprocess.run(["gpg", "--homedir", cls.keys.name, "--export"],
                           check=True, stdout=keyring)

    def setUp(self):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        self.root = Path(temporary.name)
        self.incoming = self.root / "payload"
        self.incoming.mkdir()
        self.archive = self.incoming / "archive"
        config = self.root / "config"
        config.mkdir(mode=0o700)
        (config / "release.gpg").write_bytes((self.signing_home / "release.gpg").read_bytes())
        (config / "policy.json").write_text('{"target":"node-nj-01"}')
        self.enterContext(patch.multiple(
            executor, ROOT=self.root, CONFIG=config,
            GPGV=os.getenv("TEST_GPGV", executor.GPGV),
        ))

    def make_archive(self, entries):
        with zipfile.ZipFile(self.archive, "w") as archive:
            for entry, contents in entries:
                archive.writestr(entry, contents)

    def signed_payload(self, sequence=1):
        self.make_archive([("host-node", b"fixture binary")])
        revision = self.revision
        (self.incoming / "request").write_text(f"{self.target} {revision}\n")
        digest = hashlib.sha256(self.archive.read_bytes()).hexdigest()
        manifest = self.incoming / "manifest"
        manifest.write_text(f"host-panel-release-v1\n{self.target}\n{revision}\n{sequence}\n{digest}\n")
        subprocess.run(
            ["gpg", "--homedir", self.keys.name, "--batch", "--yes", "--detach-sign",
             "--output", self.incoming / "signature", manifest],
            check=True, capture_output=True,
        )

    def packet(self):
        packet = b""
        for name in ("request", "manifest", "signature", "archive"):
            data = (self.incoming / name).read_bytes()
            packet += struct.pack(">Q", len(data)) + data
        return packet

    def baseline(self):
        baseline = self.root / "releases/baseline"
        baseline.mkdir(parents=True)
        (self.root / "current").symlink_to("releases/baseline")
        (self.root / "sequence").write_text("0\n")

    def invoke(self, service_check):
        cwd = Path.cwd()
        mask = os.umask(0o022)
        try:
            with (patch.object(sys, "argv", ["executor"]),
                  patch.object(sys, "stdin", io.TextIOWrapper(io.BytesIO(self.packet()))),
                  patch.object(executor.os, "geteuid", return_value=0),
                  patch.object(executor, "restart_and_check", side_effect=service_check)):
                executor.deploy()
        finally:
            os.chdir(cwd)
            os.umask(mask)

    def test_verified_release_activates_and_replay_fails(self):
        self.signed_payload()
        self.baseline()
        self.invoke(lambda _: None)
        self.assertEqual(os.readlink(self.root / "current"), f"releases/{self.revision}")
        self.assertEqual((self.root / "current/host-node").read_bytes(), b"fixture binary")
        self.assertFalse((self.root / "pending").exists())
        with self.assertRaisesRegex(executor.DeploymentError, "sequence is stale"):
            self.invoke(lambda _: self.fail("Replay reached activation"))

    def test_bad_health_restores_previous_release(self):
        self.signed_payload()
        self.baseline()
        selected = []

        def check(_):
            selected.append(os.readlink(self.root / "current"))
            if selected[-1] != "releases/baseline":
                raise executor.DeploymentError("health failed")

        with self.assertRaisesRegex(executor.DeploymentError, "Previous release restored"):
            self.invoke(check)
        self.assertEqual(selected, [f"releases/{self.revision}", "releases/baseline"])
        self.assertFalse((self.root / "pending").exists())

    def test_failed_recovery_retains_journal(self):
        self.signed_payload()
        self.baseline()

        def check(_):
            raise executor.DeploymentError("service failed")

        with self.assertRaisesRegex(executor.DeploymentError, "Administrator recovery"):
            self.invoke(check)
        self.assertEqual((self.root / "pending").read_text(), "releases/baseline\n")

    def test_rejects_tampering_and_wrong_target(self):
        self.signed_payload()
        with self.assertRaisesRegex(executor.DeploymentError, "different host"):
            executor.verify(self.incoming, "controller")
        self.archive.write_bytes(b"changed archive")
        with self.assertRaisesRegex(executor.DeploymentError, "digest mismatch"):
            executor.verify(self.incoming, self.target)
        (self.incoming / "manifest").write_bytes(b"changed manifest")
        with self.assertRaisesRegex(executor.DeploymentError, "signature failed"):
            executor.verify(self.incoming, self.target)

    def test_rejects_traversal_and_symlink(self):
        self.make_archive([("../host-node", b"outside")])
        with self.assertRaisesRegex(executor.DeploymentError, "Unsafe archive path"):
            executor.extract(self.archive, self.root / "traversal", self.target)
        link = zipfile.ZipInfo("host-node")
        link.create_system = 3
        link.external_attr = stat.S_IFLNK << 16
        self.make_archive([(link, b"/etc/passwd")])
        with self.assertRaisesRegex(executor.DeploymentError, "link or special file"):
            executor.extract(self.archive, self.root / "symlink", self.target)

    def test_rejects_controller_state_and_prebuilt_cache(self):
        entries = [
            (".env", "Unsafe archive path"),
            ("storage/app/local-data", "Unexpected controller archive path"),
            ("bootstrap/cache/config.php", "Packaged bootstrap cache"),
        ]
        for index, (name, message) in enumerate(entries):
            with self.subTest(name=name):
                self.make_archive([(name, b"test")])
                with self.assertRaisesRegex(executor.DeploymentError, message):
                    executor.extract(self.archive, self.root / f"controller-{index}", "controller")

    def test_approval_guard_requires_an_independent_review_on_first_attempt(self):
        gh = self.root / "gh"
        gh.write_text('#!/bin/sh\nprintf "%s\\n" "$MOCK_HISTORY"\n')
        gh.chmod(0o755)
        script = Path(__file__).with_name("require-approval.sh").resolve()
        environment = dict(os.environ, PATH=f"{self.root}:{os.environ['PATH']}",
                           GH_REPO="test/repository", GITHUB_RUN_ID="123",
                           GITHUB_ACTOR="operator", GITHUB_RUN_ATTEMPT="1")
        accepted = '[{"state":"approved","user":{"login":"reviewer"},"environments":[{"name":"controller"}]}]'
        scenarios = [
            (accepted, "1", 0),
            (accepted, "2", 1),
            (accepted.replace("reviewer", "Operator"), "1", 1),
            (accepted.replace("controller", "node-nj-01"), "1", 1),
            (accepted.replace("approved", "rejected"), "1", 1),
            ("[]", "1", 1),
        ]
        for history, attempt, expected in scenarios:
            with self.subTest(history=history, attempt=attempt):
                result = subprocess.run(
                    ["bash", script, "controller"], capture_output=True,
                    env=dict(environment, MOCK_HISTORY=history, GITHUB_RUN_ATTEMPT=attempt),
                )
                self.assertEqual(result.returncode, expected, result.stderr)

    def test_rejects_truncated_and_oversized_packets(self):
        with self.assertRaisesRegex(executor.DeploymentError, "Incomplete release payload"):
            executor.receive(io.BytesIO(struct.pack(">Q", 4) + b"x"), self.incoming)
        with self.assertRaisesRegex(executor.DeploymentError, "Invalid release field size"):
            executor.receive(io.BytesIO(struct.pack(">Q", 65)), self.incoming)


if __name__ == "__main__":
    unittest.main()
