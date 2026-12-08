import hashlib
import importlib.util
import io
import pathlib
import tarfile
import tempfile
import unittest


spec = importlib.util.spec_from_file_location('stage_release', pathlib.Path(__file__).with_name('stage-release.py'))
release = importlib.util.module_from_spec(spec)
spec.loader.exec_module(release)


class ReleaseStageTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.root = pathlib.Path(self.temp.name)
        self.addCleanup(self.temp.cleanup)

    def build(self, name, content=b'test package content', extra=None):
        package = self.root / name
        with tarfile.open(str(package), 'w:gz') as archive:
            for path in sorted(release.REQUIRED_FILES | (set() if extra is None else {extra})):
                info = tarfile.TarInfo(path)
                info.size = len(content)
                archive.addfile(info, io.BytesIO(content))
        return package, hashlib.sha256(package.read_bytes()).hexdigest()

    def test_stages_once_and_verifies_same_release_on_retry(self):
        package, digest = self.build('release.tgz')
        target = release.stage(package, digest, self.root / 'deploy', 'v1')
        self.assertTrue((target / 'vendor/autoload.php').is_file())
        self.assertEqual(target, release.stage(package, digest, self.root / 'deploy', 'v1'))

    def test_rejects_wrong_digest_and_same_version_with_different_content(self):
        package, digest = self.build('release.tgz')
        with self.assertRaisesRegex(ValueError, 'checksum'):
            release.stage(package, '0' * 64, self.root / 'deploy', 'v1')
        release.stage(package, digest, self.root / 'deploy', 'v1')
        package, digest = self.build('updated.tgz', b'different package')
        with self.assertRaisesRegex(ValueError, 'different package'):
            release.stage(package, digest, self.root / 'deploy', 'v1')

    def test_checks_for_local_configuration_and_staged_changes(self):
        package, digest = self.build('copy.tgz', extra='config/.env')
        with self.assertRaisesRegex(ValueError, 'host-specific'):
            release.stage(package, digest, self.root / 'deploy', 'v1')
        package, digest = self.build('release.tgz')
        target = release.stage(package, digest, self.root / 'deploy', 'v1')
        (target / 'routes/web.php').write_text('unexpected edit')
        with self.assertRaisesRegex(ValueError, 'staged file changed'):
            release.stage(package, digest, self.root / 'deploy', 'v1')


if __name__ == '__main__':
    unittest.main()
