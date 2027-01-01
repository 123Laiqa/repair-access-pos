"""Private native release gate. No host application bootstrap during rehearsal."""
import json
import os
from pathlib import Path
import re
import shutil
import sqlite3
import subprocess
import sys
import tempfile

BASE = 'bd0739a3b17bf83be9dbf97fd4ea316bb89c0742'
# Published, immutable UUID-corrected sources in release order. Only the
# five reviewed runner files may differ in an integrated candidate.
SOURCES = (
    BASE,
    '80ecff81360e85a5aa39675c99f9367ab2373106',
    '05a9bd5f2d8cea95d15162e8d1baf1c20a3cd0e6',
    '90417fbb611baa386a237dca38fc4a3216a741fa',
    '256bfd5e15dc7a092da63ccaec173389e938aad6',
)
RUNNER_FILES = frozenset([
    'deploy/cpanel/ra-release.sh', 'deploy/cpanel/release_guard.py',
    'deploy/cpanel/release-schema.php', 'deploy/cpanel/test_release_guard.py',
    'qa/native-release-matrix.sh',
])
# Exact cumulative POS trees from the reviewed release branches, in order.
STEPS = [
    ('1f8d7f4e585367f51678e0592276d3216402de6e', ''),
    ('462115f64c4a27c9d9006364e7be51a82200a19f',
     '2027_01_01_090000_create_ra_sales_intake_outbox'),
    ('858a3e61b0fbb603326b230373e2050e2ae997e6',
     '2027_01_01_093500_create_crm_super_admin_handoffs'),
    ('108bf4c8351608b3b5b64d7732c9324ec6333ea7',
     '2027_01_01_093000_verified_google_ads_shop_links'),
    ('0c63aa06d5471283388b2d2069d6f3ba748d1940',
     '2027_01_01_090800_bind_chatgpt_connector_resource'),
]


def require(ok):
    if not ok:
        raise ValueError('release invariant failed')


def git(*args):
    return subprocess.check_output(['git', *args])


def step(rev):
    return [s[0] for s in STEPS].index(git('rev-parse', rev + ':pos').decode().strip())


def read(path):
    require(path.is_file() and not path.is_symlink() and path.stat().st_nlink == 1)
    return path.read_bytes()


def check_source(rev, index):
    if index == 0:
        require(rev == BASE)
        return
    source = SOURCES[index]
    git('merge-base', '--is-ancestor', source, rev)
    changed = git('diff', '--no-renames', '--name-only', source, rev).decode().splitlines()
    require(set(changed) == RUNNER_FILES)


def validate(home):
    ctl = home / 'ra-release-control'
    plan = read(ctl / 'release-plan')
    require(read(ctl / 'matrix-result') == plan)
    require(re.fullmatch(rb'[0-9a-f]{40} [0-9a-f]{40} [0-9a-f]{40} [a-z0-9_]+\n?', plan))
    old, rev, tree, migration = plan.decode().split()
    require(json.loads(read(home / 'repair-access/storage/app/ra-release.json').decode())['rev'] == old)
    require(git('rev-parse', 'HEAD', 'HEAD^{tree}').decode().split() == [rev, tree])
    require(not git('status', '--porcelain', '--untracked-files=all', '--ignored', '--',
                    'pos', 'deploy/cpanel', '.cpanel.yml'))
    git('merge-base', '--is-ancestor', old, rev)
    i = step(rev)
    require(i > 0 and step(old) == i - 1 and migration == STEPS[i][1])
    git('merge-base', '--is-ancestor', BASE, old)
    check_source(old, i - 1)
    check_source(rev, i)
    require(git('diff', '--name-status', old, rev, '--', 'pos/database/migrations') ==
            ('A\tpos/database/migrations/' + migration + '.php\n').encode())
    return old, rev, migration, plan


def changes(old, rev):
    for line in git('diff', '--no-renames', '--name-status', old, rev, '--', 'pos/').decode().splitlines():
        status, path = line.split('\t')
        if path.startswith(('pos/tests/', 'pos/tools/ci/')) or path == 'pos/.env.example':
            continue
        require(status in ('A', 'M') and re.fullmatch(
            r'pos/(app|config|routes|database/migrations|resources/views)/[A-Za-z0-9_./-]+\.php', path))
        yield status, Path(path)


def synthetic(old, rev, php):
    # Never execute candidate PHP or import host dependencies. Parse only the
    # pinned additive Blueprint subset into an ephemeral SQLite shape fixture.
    with tempfile.TemporaryDirectory(prefix='ra-synthetic-') as tmp:
        db = sqlite3.connect(str(Path(tmp) / 'throwaway.sqlite'))
        try:
            for table in ('ra_marketing_connections', 'ra_connector_links'):
                db.execute('CREATE TABLE ' + table + '(id INTEGER PRIMARY KEY)')
                db.execute('INSERT INTO ' + table + ' VALUES (1)')
            for status, path in changes(old, rev):
                data = git('show', rev + ':' + str(path))
                subprocess.run([php, '-n', '-l'], input=data, check=True, cwd=tmp,
                               env={}, stdout=subprocess.DEVNULL)
                if path.parent == Path('pos/database/migrations'):
                    shape(db, data.decode())
            for table in ('ra_marketing_connections', 'ra_connector_links'):
                db.execute('INSERT INTO ' + table + '(id) VALUES (2)')
                require(db.execute('SELECT id FROM ' + table + ' ORDER BY id').fetchall() == [(1,), (2,)])
            for version in (old, rev):
                require(b"require __DIR__.'/repair_access.php';" in git('show', version + ':pos/routes/web.php'))
                routes = git('show', version + ':pos/routes/repair_access.php')
                for uri in (b'/', b'/login'):
                    require(b"Route::get('" + uri + b"'," in routes)
        finally:
            db.close()


def shape(db, source):
    blocks = re.findall(r"Schema::(create|table)\('([a-z_]+)', [^{]+\{(.*?)\}\);",
                        source.split('function down')[0], re.S)
    require(blocks)
    for op, table, body in blocks:
        if op == 'create':
            db.execute('CREATE TABLE ' + table + '(id INTEGER PRIMARY KEY)')
        for col, flags in re.findall(r"\$\w+->\w+\('([a-z_]+)'[^)]*\)([^;]*);", body):
            require(op == 'create' or '->nullable()' in flags)
            db.execute('ALTER TABLE ' + table + ' ADD COLUMN ' + col + ' TEXT')
        require(len(db.execute('PRAGMA table_info(' + table + ')').fetchall()) > 1)


def put(path, data, mode):
    with tempfile.NamedTemporaryFile(dir=str(path.parent), delete=False) as out:
        out.write(data)
        os.fchmod(out.fileno(), mode)
    os.replace(out.name, str(path))


def transfer(home, backup, old, rev, phase):
    # Pinned steps have no public assets. Reject any asset delta rather than
    # touching public_html. Restore only this release's own changed files.
    for status, path in changes(old, rev):
        dest = home / 'repair-access' / path.relative_to('pos')
        saved = backup / path
        require(dest.parent.resolve(strict=False) == dest.parent and not dest.is_symlink())
        new = git('show', rev + ':' + str(path))
        previous = git('show', old + ':' + str(path)) if status == 'M' else None
        current = read(dest) if dest.exists() else None
        if phase == 'restore':
            if current == previous:
                continue
            require(current == new)
            if previous is None:
                dest.unlink()
            else:
                require(read(saved) == previous)
                put(dest, previous, saved.stat().st_mode & 0o777)
        else:
            require(current == previous)
            if phase == 'backup' and previous is not None:
                saved.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(str(dest), str(saved))
                require(read(saved) == previous)
            if phase == 'install':
                dest.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
                put(dest, new, dest.stat().st_mode & 0o777 if previous is not None else 0o644)
                require(read(dest) == new)


def main():
    home = Path('/home/phonelabs')
    ctl = home / 'ra-release-control'
    os.chdir(str(home / 'ra-release-repo'))
    phase, php, timestamp = sys.argv[1:]
    require(re.fullmatch(r'[0-9]{8}-[0-9]{6}', timestamp))
    backup = home / 'backups' / ('release-' + timestamp)
    marker = ctl / 'rehearsed-rev'
    if phase == 'restore':
        old, rev, _, _ = read(backup / 'plan').decode().split()
        require(re.fullmatch('[0-9a-f]{40}', old) and re.fullmatch('[0-9a-f]{40}', rev))
        require(step(old) + 1 == step(rev))
        return transfer(home, backup, old, rev, phase)
    if phase == 'rehearse' and (marker.exists() or marker.is_symlink()):
        marker.unlink()
    old, rev, migration, plan = validate(home)
    if phase == 'rehearse':
        synthetic(old, rev, php)
        require(validate(home)[3] == plan)
        put(ctl / 'rehearsed-plan', plan, 0o600)
        put(marker, (rev + '\n').encode(), 0o600)
        print('REHEARSAL=PASS synthetic route declarations and schema shape only')
        return
    if phase == 'backup':
        require(read(marker) == (rev + '\n').encode() and read(ctl / 'rehearsed-plan') == plan)
        marker.unlink()
        backup.mkdir(mode=0o700)
        put(backup / 'plan', plan, 0o600)
    require(read(backup / 'plan') == plan)
    if phase in ('backup', 'install'):
        transfer(home, backup, old, rev, phase)
    elif phase == 'finish':
        from datetime import datetime
        record = dict(rev=rev, released_at=datetime.utcnow().strftime('%Y-%m-%dT%H:%M:%SZ'))
        put(home / 'repair-access/storage/app/ra-release.json', json.dumps(record).encode(), 0o600)
    else:
        raise ValueError('invalid phase')
    print(rev, migration)


if __name__ == '__main__':
    main()
