"""Offline checks. Never overwrite the operator's dist or contact a host."""
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
from urllib.robotparser import RobotFileParser
import xml.etree.ElementTree as ET

HERE = Path(__file__).resolve().parent
HOME = HERE.parent / 'home-design-20261218/live/index.html'
ORIGIN = 'https://phonelabsburnley.co.uk'


def schema(page):
    block, = re.findall(r'<script type="application/ld\+json">(.*?)</script>', page, re.S)
    return json.loads(block)


class Discovery(unittest.TestCase):
    def build(self, site, *flags):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        for file in ['build.py', 'site.css']:
            shutil.copy(HERE / file, tmp.name)
        subprocess.run([sys.executable, '-I', 'build.py', '--site', site, *flags],
                       cwd=tmp.name, check=True, stdout=subprocess.PIPE)
        return Path(tmp.name) / 'dist'

    def test_public(self):
        for site in [ORIGIN, 'https://repairagent.uk']:
            with self.subTest(site=site):
                root = self.build(site)
                # Simulate only the public hostname substitution. Never run the publisher.
                home = HOME.read_text().replace(ORIGIN + '/', site + '/')
                for page in (home, (root / 'index.html').read_text()):
                    app = schema(page)
                    self.assertEqual(app['@type'], 'SoftwareApplication')
                    self.assertEqual(app['url'], site + '/')
                    self.assertFalse({'offers', 'review', 'aggregateRating'} & app.keys())
                self.assertIn(schema(home)['description'], home.split('<body>')[1])
                features = (root / 'features.html').read_text()
                faq = schema(features)
                self.assertEqual(faq['@type'], 'FAQPage')
                self.assertEqual(faq['url'], site + '/features.html#questions')
                self.assertEqual([(q['name'], q['acceptedAnswer']['text']) for q in faq['mainEntity']],
                                 re.findall(r'<summary>([^<]+)</summary><p>([^<]+)</p>', features))
                robots = RobotFileParser()
                robots.parse((root / 'robots.txt').read_text().splitlines())
                self.assertEqual(robots.site_maps(), [site + '/sitemap.xml'])
                urls = [e.text for e in ET.parse(root / 'sitemap.xml').iterfind('.//{*}loc')]
                self.assertEqual(len(set(urls)), 12)
                self.assertEqual(len(urls), 12)
                for url in urls:
                    self.assertTrue(url.startswith(site + '/'))
                    path = url[len(site) + 1:]
                    page = (root / path).read_text() if path else home
                    self.assertEqual(re.findall(r'rel="canonical" href="([^"]+)"', page), [url])
                    self.assertIn('name="robots" content="index,follow"', page)
                    for bot in ['Googlebot', 'OAI-SearchBot', 'Claude-SearchBot']:
                        self.assertTrue(robots.can_fetch(bot, url))
                        self.assertFalse(robots.can_fetch(bot, site + '/admin'))
                for href in re.findall(r'<a [^>]*href="(/[^"]*)"', home + features):
                    path, _, anchor = href.partition('#')
                    self.assertIn(site + path, urls)
                    if anchor:
                        self.assertIn(f'id="{anchor}"', (root / path[1:]).read_text())

    def test_private_builder(self):
        root = self.build('https://preview.invalid', '--noindex')
        self.assertEqual((root / 'robots.txt').read_text(), 'User-agent: *\nDisallow: /\n')
        self.assertFalse(list(ET.parse(root / 'sitemap.xml').iterfind('.//{*}loc')))
        self.assertIn('noindex, nofollow', (root / '.htaccess').read_text())
        for page in root.glob('*.html'):
            self.assertIn('name="robots" content="noindex,nofollow"', page.read_text())


if __name__ == '__main__':
    unittest.main()
