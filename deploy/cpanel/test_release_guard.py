"""Guard-only tests. No live paths, deploy entry point or external applications."""
import fcntl
import json
from pathlib import Path
import sqlite3
import subprocess
import tempfile
import unittest
from unittest.mock import patch

import release_guard as guard


SCRIPT = Path(__file__).with_name('ra-release.sh').read_text()
ACTION = SCRIPT[SCRIPT.index('[ -e "$CTL/action" ]'):SCRIPT.index('TS=$(date')]


class ReleaseGuardTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.home = Path(tmp.name)
        self.ctl = self.home / 'ra-release-control'
        self.ctl.mkdir()

    def dispatch(self, raw):
        (self.ctl / 'action').write_bytes(raw)
        return subprocess.run(['bash', '-c', 'CTL=$1\n' + ACTION + 'echo "$ACTION"', 'test', str(self.ctl)],
                              capture_output=True)

    def test_dispatch(self):
        for raw in (b'status', b'status\n'):
            self.assertEqual(self.dispatch(raw).stdout, b'status\n')
        for raw in (b'', b're lease', b'release\r\n', b'release\n\n', b'rele\x00ase', b'release!', b'release\nstatus'):
            self.assertNotEqual(self.dispatch(raw).returncode, 0)
        import os
        fd = os.open(str(self.ctl), os.O_RDONLY)
        try:
            fcntl.flock(fd, fcntl.LOCK_EX)
            self.assertNotEqual(self.dispatch(b'status').returncode, 0)
        finally:
            os.close(fd)

    def test_plan_and_baseline(self):
        old, rev, tree = guard.BASE, '1'*40, '2'*40
        name = guard.STEPS[1][1]
        plan = ' '.join([old, rev, tree, name]).encode()
        marker = self.home / 'repair-access/storage/app/ra-release.json'
        marker.parent.mkdir(parents=True)
        marker.write_text(json.dumps({'rev': old}))

        def git(*args):
            if '--name-only' in args:
                return '\n'.join(guard.RUNNER_FILES).encode()
            return {'rev-parse': (rev + '\n' + tree + '\n').encode(),
                    'diff': ('A\tpos/database/migrations/' + name + '.php\n').encode(),
                    'status': b'', 'merge-base': b''}[args[0]]

        with patch.object(guard, 'git', git), patch.object(guard, 'step', lambda v: int(v == rev)):
            target = self.ctl / 'release-plan'
            target.write_bytes(plan)
            receipt = self.ctl / 'matrix-result'
            with self.assertRaises(ValueError):
                guard.validate(self.home)
            receipt.write_bytes(plan)
            self.assertEqual(guard.validate(self.home)[2], name)
            for bad in (plan + b'\n\n', plan[:-1], plan.replace(tree.encode(), b'3'*40),
                        plan.replace(rev.encode(), b'4'*40), plan.replace(old.encode(), b'5'*40)):
                target.write_bytes(bad)
                receipt.write_bytes(bad)
                with self.assertRaises(ValueError):
                    guard.validate(self.home)
            target.write_bytes(plan)
            receipt.write_bytes(plan)
            marker.write_text('{}')
            with self.assertRaises(KeyError):
                guard.validate(self.home)

    def test_source_ref_and_non_runner_drift(self):
        source = guard.SOURCES[1]
        paths = '\n'.join(guard.RUNNER_FILES).encode()
        for changed in (b'', paths + b'\ncrm/sales-intake/files/app/Services/SalesIntake.php'):
            with patch.object(guard, 'git', side_effect=[b'', changed]) as git:
                with self.assertRaises(ValueError):
                    guard.check_source('candidate', 1)
                self.assertEqual(git.call_args_list[0].args, ('merge-base', '--is-ancestor', source, 'candidate'))
        with self.assertRaises(ValueError):
            guard.check_source('wrong-base', 0)

    def test_shape_rejects_required_legacy_column(self):
        db = sqlite3.connect(':memory:')
        self.addCleanup(db.close)
        db.execute('create table legacy(id integer)')
        source = "Schema::table('legacy', function ($t) { $t->string('added'); });"
        with self.assertRaises(ValueError):
            guard.shape(db, source)
        guard.shape(db, source.replace("');", "')->nullable();"))
        db.execute('insert into legacy(id) values(1)')
        self.assertEqual(db.execute('select * from legacy').fetchone(), (1, None))

    def test_rollback_touches_only_known_files(self):
        live = self.home / 'repair-access/app'
        live.mkdir(parents=True)
        (live / 'old.php').write_bytes(b'old')
        (live / 'local.php').write_bytes(b'local')
        files = [('M', Path('pos/app/old.php')), ('A', Path('pos/app/new.php'))]
        def transfer(phase):
            guard.transfer(self.home, self.home / 'saved', 'old', 'new', phase)
        with patch.object(guard, 'changes', return_value=files), patch.object(
                guard, 'git', lambda _, arg: arg.split(':')[0].encode()):
            transfer('backup')
            transfer('install')
            self.assertEqual((live / 'old.php').read_bytes(), b'new')
            transfer('restore')
            self.assertEqual((live / 'old.php').read_bytes(), b'old')
            self.assertFalse((live / 'new.php').exists())
            self.assertEqual((live / 'local.php').read_bytes(), b'local')
            (live / 'old.php').write_bytes(b'drift')
            with self.assertRaises(ValueError):
                transfer('install')
            with self.assertRaises(ValueError):
                transfer('restore')

    def test_public_delta_fails_closed(self):
        with patch.object(guard, 'git', return_value=b'M\tpos/public/js/main.js\n'):
            with self.assertRaises(ValueError):
                list(guard.changes('old', 'new'))
