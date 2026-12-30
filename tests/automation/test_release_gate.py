#!/usr/bin/env python3
"""Behavioral tests for the public automation scripts and release artifact."""

from __future__ import annotations

import os
import shutil
import subprocess
import tempfile
import unittest
import zipfile
from pathlib import Path


ROOT = Path(__file__).resolve().parents[2]
FORBIDDEN = (
    b"License_Guard",
    b"Rastchin_Adapter",
    b"Zhaket_Adapter",
    b"Zhaket_Guard",
    b"license-config",
)


def run_check(cwd: Path) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        ["bash", "scripts/remove-licensing-check.sh"],
        cwd=cwd,
        capture_output=True,
        text=True,
        check=False,
    )


class ReleaseGateTests(unittest.TestCase):
    def test_project_passes_license_removal_gate(self) -> None:
        result = subprocess.run(
            ["bash", str(ROOT / "scripts/remove-licensing-check.sh")],
            cwd=ROOT,
            capture_output=True,
            text=True,
            check=False,
        )
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)

    def test_license_gate_rejects_licensing_files_and_references(self) -> None:
        with tempfile.TemporaryDirectory() as temp_dir:
            fixture = Path(temp_dir)
            (fixture / "scripts").mkdir()
            shutil.copy2(ROOT / "scripts/remove-licensing-check.sh", fixture / "scripts/remove-licensing-check.sh")
            plugin = fixture / "formula-price-sync"
            (plugin / "includes").mkdir(parents=True)
            main_file = plugin / "main.php"
            main_file.write_text("<?php echo 'clean';\n", encoding="utf-8")

            clean = run_check(fixture)
            self.assertEqual(clean.returncode, 0, clean.stdout + clean.stderr)

            main_file.write_text("<?php License_Guard::should_block();\n", encoding="utf-8")
            dangling_reference = run_check(fixture)
            self.assertNotEqual(dangling_reference.returncode, 0, dangling_reference.stdout + dangling_reference.stderr)

            main_file.write_text("<?php echo 'clean';\n", encoding="utf-8")
            licensing_file = plugin / "includes/Licensing/License_Guard.php"
            licensing_file.parent.mkdir(parents=True)
            licensing_file.write_text("<?php // forbidden subsystem\n", encoding="utf-8")
            forbidden_files = run_check(fixture)
            self.assertNotEqual(forbidden_files.returncode, 0, forbidden_files.stdout + forbidden_files.stderr)

    def test_release_zip_is_complete_and_has_no_licensing_subsystem(self) -> None:
        with tempfile.TemporaryDirectory() as temp_dir:
            fixture = Path(temp_dir)
            shutil.copytree(ROOT / "formula-price-sync", fixture / "formula-price-sync")
            (fixture / "scripts").mkdir()
            shutil.copy2(ROOT / "scripts/build-release-zip.sh", fixture / "scripts/build-release-zip.sh")
            shutil.copy2(ROOT / "scripts/remove-licensing-check.sh", fixture / "scripts/remove-licensing-check.sh")
            env = os.environ.copy()
            env["RELEASE_VERSION"] = "2.0.0-test"

            result = subprocess.run(
                ["bash", "scripts/build-release-zip.sh"],
                cwd=fixture,
                env=env,
                capture_output=True,
                text=True,
                check=False,
            )
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            archive_path = fixture / "dist/formula-price-sync-2.0.0-test.zip"
            self.assertTrue(archive_path.is_file(), result.stdout + result.stderr)

            with zipfile.ZipFile(archive_path) as archive:
                names = archive.namelist()
                self.assertIn("formula-price-sync/formula-price-sync.php", names)
                self.assertFalse(
                    any("/includes/Licensing/" in name for name in names),
                    "the release artifact must exclude the licensing directory",
                )
                violations = []
                for name in names:
                    if name.endswith((".php", ".txt", ".json", ".po", ".pot")):
                        content = archive.read(name)
                        if any(marker in content for marker in FORBIDDEN):
                            violations.append(name)
                self.assertEqual(violations, [], f"licensing references remain in: {violations}")

    def test_release_builder_refuses_dangling_license_references(self) -> None:
        with tempfile.TemporaryDirectory() as temp_dir:
            fixture = Path(temp_dir)
            plugin = fixture / "formula-price-sync"
            plugin.mkdir()
            (plugin / "formula-price-sync.php").write_text(
                "<?php License_Guard::should_block();\n", encoding="utf-8"
            )
            (fixture / "scripts").mkdir()
            shutil.copy2(ROOT / "scripts/build-release-zip.sh", fixture / "scripts/build-release-zip.sh")
            shutil.copy2(ROOT / "scripts/remove-licensing-check.sh", fixture / "scripts/remove-licensing-check.sh")

            result = subprocess.run(
                ["bash", "scripts/build-release-zip.sh"],
                cwd=fixture,
                capture_output=True,
                text=True,
                check=False,
            )
            self.assertNotEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertFalse((fixture / "dist/formula-price-sync-2.0.0.zip").exists())


if __name__ == "__main__":
    unittest.main(verbosity=2)
