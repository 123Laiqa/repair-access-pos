#!/usr/bin/env python3
"""W128.1 guarded view + sidebar installer. Does not touch controller, routes or database."""
from pathlib import Path
from datetime import datetime
import sys, shutil
root=Path(__file__).resolve().parents[1]
patch=Path(__file__).resolve().parent
layout=root/'resources/views/ra/layout.blade.php'
view=root/'resources/views/ra/w128-website-apis.blade.php'
issued=root/'resources/views/ra/w128-issued-keys.blade.php'
for p in (layout,view,issued):
    if not p.is_file(): sys.exit('STOP: required file missing: '+str(p))
old=layout.read_text()
placeholder='<span class="nav-link unavailable"><span class="nav-icon">⌁</span> Website APIs · Upcoming</span>'
replacement='<a href="{{ route(\'ra.w128.apis.index\') }}" class="nav-link {{ request()->routeIs(\'ra.w128.apis.*\') ? \'active\' : \'\' }}"><span class="nav-icon">⌁</span> Website APIs</a>'
if replacement in old:
    print('Sidebar link already patched: skipping')
    updated=old
elif old.count(placeholder)==1:
    updated=old.replace(placeholder,replacement)
else:
    sys.exit('STOP: exact Website APIs sidebar placeholder not found exactly once. No changes made. Please provide current layout.blade.php.')
for p in (view,issued):
    current=p.read_text()
    if 'w128' not in p.name: sys.exit('STOP: invalid view path')
    if 'Website API' not in current and 'API keys' not in current: sys.exit('STOP: unexpected W128 view content: '+str(p))
stamp=datetime.now().strftime('%Y%m%d_%H%M%S')
backup=root/'storage/app'/('w128_1_backup_'+stamp)
backup.mkdir(parents=True,exist_ok=False)
for p in (layout,view,issued):
    dst=backup/p.relative_to(root)
    dst.parent.mkdir(parents=True,exist_ok=True)
    shutil.copy2(p,dst)
try:
    if updated!=old: layout.write_text(updated)
    for p in (view,issued): shutil.copy2(patch/p.relative_to(root),p)
except Exception:
    for p in (layout,view,issued): shutil.copy2(backup/p.relative_to(root),p)
    raise
print('W128.1 installed: Sidebar link + both W128 views use ra.layout')
print('Backup:',backup)
print('No API keys created/revoked; no database changes')
