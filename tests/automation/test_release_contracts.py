from __future__ import annotations

import shutil
import subprocess
import tempfile
import unittest
import zipfile
from pathlib import Path


REPO_ROOT = Path(__file__).resolve().parents[2]
LICENSE_CHECK = REPO_ROOT / "scripts" / "remove-licensing-check.sh"
RELEASE_BUILDER = REPO_ROOT / "scripts" / "build-release-zip.sh"
FORBIDDEN_MARKERS = (
    b"License_Guard",
    b"Rastchin_Adapter",
    b"Zhaket_Adapter",
    b"Zhaket_Guard",
    b"license-config",
)


class ReleaseContractTests(unittest.TestCase):
    def test_removing_the_commercial_gate_preserves_plugin_settings_and_queue_safety(self) -> None:
        settings = (REPO_ROOT / "formula-price-sync/includes/Admin/Settings_API.php").read_text(encoding="utf-8")
        uninstall = (REPO_ROOT / "formula-price-sync/uninstall.php").read_text(encoding="utf-8")
        queue = (REPO_ROOT / "formula-price-sync/includes/Queue/Action_Scheduler_Handler.php").read_text(encoding="utf-8")
        admin_menu = (REPO_ROOT / "formula-price-sync/includes/Admin/Admin_Menu.php").read_text(encoding="utf-8")
        ajax = (REPO_ROOT / "formula-price-sync/includes/Admin/Ajax_Handler.php").read_text(encoding="utf-8")
        cron = (REPO_ROOT / "formula-price-sync/includes/Core/Cron_Manager.php").read_text(encoding="utf-8")
        bulk = (REPO_ROOT / "formula-price-sync/includes/Admin/Bulk_Form_Page.php").read_text(encoding="utf-8")
        health = (REPO_ROOT / "formula-price-sync/includes/Admin/System_Health_Page.php").read_text(encoding="utf-8")

        self.assertNotIn("'license_key'", settings)
        self.assertNotIn("'fps_options',", uninstall)
        self.assertIn("'fps_options' !== $option_name", uninstall)
        self.assertNotIn("License_Guard", queue)
        self.assertNotIn("license_blocked", queue)
        self.assertIn("'run_lock_contention'", queue)
        self.assertIn("self::defer_chunk(", queue)
        self.assertIn("self::renew_chunk_lock(", queue)
        self.assertIn("self::schedule_product_retry(", queue)
        self.assertIn("current_user_can( 'manage_woocommerce' )", admin_menu)
        self.assertIn("self::check_rate_limit()", admin_menu)
        self.assertIn("check_admin_referer( 'fps_manual_sync_action'", admin_menu)
        self.assertIn("check_ajax_referer( 'fps_admin_ajax', 'nonce' )", ajax)
        self.assertIn("current_user_can( 'manage_woocommerce' )", ajax)
        self.assertIn("self::check_rate_limit()", ajax)
        self.assertNotIn("License_Guard", cron)
        self.assertIn("hash_equals( $stored_token, $token )", cron)
        self.assertIn("self::acquire_lock()", cron)
        self.assertIn("self::is_rate_limited()", cron)
        self.assertNotIn("License_Guard", bulk)
        self.assertNotIn("render_license_card", health)
        self.assertNotIn("$data['license']", health)
        self.assertIn("self::get_product_categories()", bulk)
        self.assertIn("self::get_product_tags()", bulk)

    def test_workflow_uses_reproducible_playground_and_requires_release_artifact(self) -> None:
        workflow = (REPO_ROOT / ".github/workflows/ratematic-release-gate.yml").read_text(encoding="utf-8")
        self.assertIn("node-version: '24.18.0'", workflow)
        self.assertIn("npm install --global npm@12.2.3", workflow)
        self.assertIn("@wp-playground/cli@3.1.73", workflow)
        self.assertIn("wp-playground-cli server", workflow)
        self.assertIn("tests/e2e/package-lock.json", workflow)
        self.assertIn("/wordpress/wp-content/plugins/formula-price-sync", workflow)
        self.assertIn("curl --fail --silent http://127.0.0.1:9400/", workflow)
        self.assertIn("setsid npm exec", workflow)
        self.assertIn('kill -- "-$SERVER_PID" 2>/dev/null || :', workflow)
        self.assertNotIn('if kill -0 "$SERVER_PID" 2>/dev/null; then', workflow)
        self.assertIn("if-no-files-found: error", workflow)
        self.assertNotIn("--auto-halt", workflow)
        self.assertNotIn("override_passed_done", workflow)
        self.assertNotIn("|| true", workflow)

    def test_repository_source_passes_the_licensing_removal_gate(self) -> None:
        result = subprocess.run(
            ["bash", str(LICENSE_CHECK)],
            cwd=REPO_ROOT,
            text=True,
            capture_output=True,
            check=False,
        )
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)

    def test_licensing_gate_rejects_a_leftover_reference(self) -> None:
        with tempfile.TemporaryDirectory() as temporary_directory:
            root = Path(temporary_directory)
            (root / "scripts").mkdir()
            (root / "formula-price-sync" / "includes").mkdir(parents=True)
            shutil.copy2(LICENSE_CHECK, root / "scripts" / LICENSE_CHECK.name)
            (root / "formula-price-sync" / "includes" / "legacy.php").write_text(
                "<?php // License_Guard must not remain\n", encoding="utf-8"
            )

            result = subprocess.run(
                ["bash", str(root / "scripts" / LICENSE_CHECK.name)],
                cwd=root,
                text=True,
                capture_output=True,
                check=False,
            )

            self.assertNotEqual(result.returncode, 0)
            self.assertIn("Dangling commercial licensing reference", result.stdout)

    def test_licensing_gate_rejects_a_leftover_licensing_directory(self) -> None:
        with tempfile.TemporaryDirectory() as temporary_directory:
            root = Path(temporary_directory)
            (root / "scripts").mkdir()
            licensing_directory = root / "formula-price-sync" / "includes" / "Licensing"
            licensing_directory.mkdir(parents=True)
            shutil.copy2(LICENSE_CHECK, root / "scripts" / LICENSE_CHECK.name)
            (licensing_directory / "legacy.php").write_text("<?php\n", encoding="utf-8")

            result = subprocess.run(
                ["bash", str(root / "scripts" / LICENSE_CHECK.name)],
                cwd=root,
                text=True,
                capture_output=True,
                check=False,
            )

            self.assertNotEqual(result.returncode, 0)
            self.assertIn("must be removed", result.stdout)

    def test_repository_release_zip_contains_no_licensing_code(self) -> None:
        result = subprocess.run(
            ["bash", str(RELEASE_BUILDER)],
            cwd=REPO_ROOT,
            text=True,
            capture_output=True,
            check=False,
        )
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)

        version = __import__("os").environ.get("RELEASE_VERSION", "2.0.0")
        archive_path = REPO_ROOT / "dist" / f"formula-price-sync-{version}.zip"
        self.assertTrue(archive_path.is_file(), f"Missing release archive: {archive_path}")
        with zipfile.ZipFile(archive_path) as archive:
            names = archive.namelist()
            self.assertIn("formula-price-sync/formula-price-sync.php", names)
            self.assertFalse(
                any("/includes/Licensing/" in name for name in names),
                "The release archive must not contain the commercial licensing subsystem.",
            )
            content = b"\n".join(archive.read(name) for name in names if not name.endswith("/"))

        for marker in FORBIDDEN_MARKERS:
            self.assertNotIn(marker, content, f"Release archive contains forbidden marker: {marker!r}")

    def test_release_builder_excludes_development_files_and_has_no_licensing_directory(self) -> None:
        with tempfile.TemporaryDirectory() as temporary_directory:
            root = Path(temporary_directory)
            shutil.copy2(RELEASE_BUILDER, root / "build-release-zip.sh")
            plugin = root / "formula-price-sync"
            (plugin / "includes" / "Core").mkdir(parents=True)
            (plugin / "tests").mkdir()
            (plugin / "vendor" / "node_modules").mkdir(parents=True)
            (plugin / "formula-price-sync.php").write_text("<?php // plugin entrypoint\n", encoding="utf-8")
            (plugin / "includes" / "Core" / "service.php").write_text("<?php // required runtime file\n", encoding="utf-8")
            (plugin / "tests" / "fixture.php").write_text("<?php // dev-only\n", encoding="utf-8")
            (plugin / "vendor" / "node_modules" / "fixture.js").write_text("// dev-only\n", encoding="utf-8")
            (plugin / ".DS_Store").write_text("dev-only", encoding="utf-8")

            result = subprocess.run(
                ["bash", str(root / "build-release-zip.sh")],
                cwd=root,
                text=True,
                capture_output=True,
                check=False,
            )
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)

            archive_path = root / "dist" / "formula-price-sync-2.0.0.zip"
            self.assertTrue(archive_path.is_file())
            with zipfile.ZipFile(archive_path) as archive:
                names = set(archive.namelist())
            self.assertIn("formula-price-sync/formula-price-sync.php", names)
            self.assertIn("formula-price-sync/includes/Core/service.php", names)
            self.assertFalse(any("/includes/Licensing/" in name for name in names))
            self.assertFalse(any("/tests/" in name for name in names))
            self.assertFalse(any("/node_modules/" in name for name in names))
            self.assertFalse(any(name.endswith("/.DS_Store") for name in names))

    def test_release_builder_refuses_a_leftover_licensing_directory(self) -> None:
        with tempfile.TemporaryDirectory() as temporary_directory:
            root = Path(temporary_directory)
            shutil.copy2(RELEASE_BUILDER, root / "build-release-zip.sh")
            plugin = root / "formula-price-sync"
            (plugin / "includes" / "Licensing").mkdir(parents=True)
            (plugin / "formula-price-sync.php").write_text("<?php // plugin entrypoint\n", encoding="utf-8")
            (plugin / "includes" / "Licensing" / "legacy.php").write_text("<?php\n", encoding="utf-8")

            result = subprocess.run(
                ["bash", str(root / "build-release-zip.sh")],
                cwd=root,
                text=True,
                capture_output=True,
                check=False,
            )
            self.assertNotEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertIn("commercial licensing subsystem must be removed", result.stderr)
            self.assertFalse((root / "dist" / "formula-price-sync-2.0.0.zip").exists())


if __name__ == "__main__":
    unittest.main()
