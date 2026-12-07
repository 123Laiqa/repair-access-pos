W128.1 SIDEBAR & SHARED LAYOUT FIX — Repair Access POS

Based on W128 page screenshot and the POS layout source available in this conversation.
This is NOT a website integration and NOT an API key generator.

1. Upload ZIP to /home/phonelabs/repair-access and EXTRACT HERE.
   It must create folder w128_1_patch with install_w128_1.py inside.
2. cPanel Terminal:
   cd /home/phonelabs/repair-access
   python3 w128_1_patch/install_w128_1.py
   php artisan view:clear
   php artisan view:cache
3. Login Super Admin. Click Website APIs in existing sidebar.
   URL: /admin/website-apis
4. Check sidebar visible on both management page and one-time key display page.
   DO NOT create new keys merely to test layout.

GUARDS: Installer checks the exact existing sidebar placeholder and stops if changed.
Backups of all 3 modified files are saved to storage/app/w128_1_backup_TIMESTAMP.
Existing controller, route registration, API clients and database are unchanged.

If the script says STOP, DO NOT manually overwrite layout; send the STOP output.
