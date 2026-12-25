// Gallery thumbnails from the public demos. BASE=http://127.0.0.1:8000 node thumbs.cjs set-menu teardown   (needs playwright and ImageMagick)
const { chromium } = require('playwright'), { execFileSync } = require('child_process'), path = require('path');
const root = path.resolve(__dirname, '../../../resources/storefront-themes'), base = process.env.BASE || 'http://127.0.0.1:8000';
(async () => {
  const b = await chromium.launch();
  await Promise.all(process.argv.slice(2).map(async slug => {
    for (const [name, width, height, out, tall] of [['desktop', 1440, 1080, 640, 1600], ['mobile', 390, 844, 390, 2400]]) {
      const p = await b.newPage({ viewport: { width, height } });
      await p.goto(`${base}/theme-demo/${slug}/1.0.0`); await p.waitForSelector('#main');
      // No demo banner, and pinned scenes at one screen high, so a full-page picture reads properly.
      await p.addStyleTag({ content: '*{animation:none!important}[role=note]{display:none!important}.td-scene{height:auto!important}.td-stick{position:relative!important;top:0!important}' + (name === 'mobile' ? '.bottomnav{display:none!important}' : '') });
      await p.waitForTimeout(1800);
      if (slug === 'teardown') await p.evaluate(() => { document.querySelector('.td-scene').style.setProperty('--k', '.8'); document.querySelector('.td-scene').classList.add('open'); });
      const png = `/tmp/thumb-${slug}-${name}.png`; await p.screenshot({ path: png, fullPage: true }); await p.close();
      execFileSync('convert', [png, '-resize', out + 'x', '-crop', `${out}x${tall}+0+0`, '+repage', '-quality', '80', '-strip', `${root}/${slug}/1.0.0/thumb-${name}.jpg`]);
    }
  }));
  await b.close();
})();
