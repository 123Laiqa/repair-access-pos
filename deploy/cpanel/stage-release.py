#!/usr/bin/env python3
"""Validate and stage a packaged Repair Access release on an existing cPanel account."""

import argparse
import fcntl
import hashlib
import json
import os
import pathlib
import re
import shutil
import subprocess
import tarfile
import tempfile


REQUIRED_FILES = {
    'artisan', 'bootstrap/app.php', 'composer.lock', 'public/index.php',
    'routes/web.php', 'vendor/autoload.php',
}
APP_DIRECTORIES = {
    'app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'vendor', 'ra-runtime-deps',
}
APP_FILES = {'artisan', 'composer.json', 'composer.lock', '.env.example'}
MAX_FILES = 50000
MAX_EXPANDED_BYTES = 2 * 1024**3


def sha256(path):
    with path.open('rb') as stream:
        digest = hashlib.sha256()
        for chunk in iter(lambda: stream.read(1024 * 1024), b''):
            digest.update(chunk)
        return digest.hexdigest()


def validate_members(archive):
    archived = {}
    count_bytes = 0
    for member in archive:
        name = pathlib.PurePosixPath(member.name)
        if member.name == '.' and member.isdir():
            continue
        if name.is_absolute() or not name.parts or '..' in name.parts or str(name) in archived:
            raise ValueError('Unsafe or repeated path in the release package.')
        if not (member.isfile() or member.isdir()):
            raise ValueError('The package must contain regular files and directories.')
        if name.parts[0] not in APP_DIRECTORIES | APP_FILES:
            raise ValueError('Unexpected release path: {}'.format(name.parts[0]))
        if (any(part == '.git' or (part.startswith('.env') and part != '.env.example') for part in name.parts)
                or name.parts[:2] == ('bootstrap', 'cache')
                or name.parts[:2] == ('public', 'storage')
                or (name.parts[0] == 'database' and name.suffix in {'.db', '.sqlite', '.sqlite3', '.sql', '.gz', '.zip'})
                or name.name == 'error_log'):
            raise ValueError('Remove host-specific files, cached configuration and data from the package.')
        archived[str(name)] = member
        count_bytes += member.size
        if len(archived) > MAX_FILES or count_bytes > MAX_EXPANDED_BYTES:
            raise ValueError('The uncompressed package exceeds the staging limits.')
    missing = sorted(name for name in REQUIRED_FILES if name not in archived or not archived[name].isfile())
    if missing:
        raise ValueError('Missing release files: {}'.format(', '.join(missing)))
    return archived, count_bytes


def check_php(php):
    result = subprocess.run([php, '-r', """
echo json_encode(['version' => PHP_VERSION, 'id' => PHP_VERSION_ID, 'extensions' => get_loaded_extensions()]);
"""], stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=True)
    info = json.loads(result.stdout.decode())
    required = {'pdo_mysql', 'curl', 'mbstring', 'openssl', 'fileinfo', 'zip'}
    missing = sorted(required - set(info['extensions']))
    if info['id'] < 80200 or missing:
        raise ValueError('PHP 8.2 or newer and the required extensions are needed. Missing: {}'.format(', '.join(missing)))
    return info['version']


def verify_existing(target, fingerprint):
    marker = target / '.release.json'
    if target.is_symlink() or marker.is_symlink() or not marker.is_file():
        raise ValueError('The release directory already exists without a valid staging record.')
    record = json.loads(marker.read_text())
    if record.get('package_sha256') != fingerprint:
        raise ValueError('The release version already exists with a different package digest.')
    for name, expected in record['files'].items():
        relative = pathlib.PurePosixPath(name)
        if relative.is_absolute() or '..' in relative.parts:
            raise ValueError('Invalid path in the staging record.')
        live = target / relative
        if live.is_symlink() or not live.is_file() or sha256(live) != expected:
            raise ValueError('A staged file changed. Use a new release version to stage it again.')
    actual = {str(path.relative_to(target)) for path in target.rglob('*') if path.is_file() and path != marker}
    if actual != set(record['files']):
        raise ValueError('Files were added to this staged release. Use a new version.')
    return target


def stage(archive_path, fingerprint, release_root, version):
    if not re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9._-]{0,79}', version):
        raise ValueError('Choose a release version with letters, numbers, periods, dashes or underscores.')
    if not re.fullmatch(r'[a-f0-9]{64}', fingerprint):
        raise ValueError('Supply the approved 64-character lowercase SHA-256 digest.')
    if archive_path.is_symlink() or not archive_path.is_file() or sha256(archive_path) != fingerprint:
        raise ValueError('The package is missing or its checksum does not match.')
    if release_root.is_symlink() or any(part == 'public_html' for part in release_root.resolve().parts):
        raise ValueError('Stage releases in a private directory outside public_html.')
    release_root.mkdir(parents=True, exist_ok=True, mode=0o700)
    target = release_root / version
    with (release_root / '.stage.lock').open('a') as lock:
        fcntl.flock(lock.fileno(), fcntl.LOCK_EX)
        if target.exists() or target.is_symlink():
            return verify_existing(target, fingerprint)
        with tarfile.open(str(archive_path), mode='r:*') as archive:
            members, expanded = validate_members(archive)
            if shutil.disk_usage(str(release_root)).free < expanded + 32 * 1024**2:
                raise ValueError('The account does not have enough space to stage this release.')
            with tempfile.TemporaryDirectory(prefix='.stage-', dir=str(release_root)) as temporary:
                staged = pathlib.Path(temporary) / 'app'
                staged.mkdir(mode=0o750)
                files = {}
                for name, member in members.items():
                    output = staged / name
                    if member.isdir():
                        output.mkdir(parents=True, exist_ok=True, mode=0o750)
                        continue
                    output.parent.mkdir(parents=True, exist_ok=True, mode=0o750)
                    with archive.extractfile(member) as source, output.open('xb') as destination:
                        shutil.copyfileobj(source, destination)
                    output.chmod(0o750 if name == 'artisan' or name.startswith('vendor/bin/') else 0o640)
                    files[name] = sha256(output)
                record = staged / '.release.json'
                record.write_text(json.dumps({'package_sha256': fingerprint, 'files': files}, indent=2) + '\n')
                record.chmod(0o600)
                os.rename(str(staged), str(target))
    return target


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--package', required=True, type=pathlib.Path, help='Approved tar or tar.gz release')
    parser.add_argument('--sha256', required=True, help='Approved package SHA-256')
    parser.add_argument('--release-root', required=True, type=pathlib.Path, help='Private directory for staged releases')
    parser.add_argument('--version', required=True, help='Immutable release version')
    parser.add_argument('--php', default='php', help='PHP binary used by the target account')
    args = parser.parse_args()
    os.umask(0o077)
    try:
        php = check_php(args.php)
        target = stage(args.package, args.sha256, args.release_root, args.version)
    except (OSError, ValueError, tarfile.TarError, subprocess.CalledProcessError) as error:
        parser.exit(1, 'Staging failed: {}\n'.format(error))
    print('Release {} verified with PHP {} and staged at {}.'.format(args.version, php, target))


if __name__ == '__main__':
    main()
