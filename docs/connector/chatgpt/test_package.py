import json
import struct
import tempfile
import unittest
from pathlib import Path
from build_package import make_package, https_url


class PackageTest(unittest.TestCase):
    def test_package_has_only_scoped_dcr_and_no_credentials(self):
        with tempfile.TemporaryDirectory() as d:
            icon = Path(d) / "icon.png"
            # Synthetic PNG header for local metadata checks; actual approved asset needed for upload.
            icon.write_bytes(b"\x89PNG\r\n\x1a\n" + struct.pack(">I", 13) + b"IHDR" + struct.pack(">II", 64, 64))
            files = make_package("https://pos.example.test", *["https://example.test/" + s for s in ("site", "support", "privacy", "terms")], "Sample Publisher", "support@example.test", icon)
            self.assertEqual(set(files), {"plugin.json", "mcp.json", "assets/icon.png"})
            plugin, mcp = map(json.loads, (files["plugin.json"], files["mcp.json"]))
            auth = mcp["mcpServers"]["repair-access"]["extensions"]["com.openai"]["auth"]
            self.assertEqual(auth["client"], {"mode": "dcr"})
            self.assertEqual(auth["baseScopes"], ["pos"])
            self.assertEqual(auth["authorizationUrl"], "https://pos.example.test/pos/connected-apps/authorize")
            self.assertEqual(auth["registrationUrl"], "https://pos.example.test/mcp/register")
            self.assertEqual(auth["tokenUrl"], "https://pos.example.test/mcp/token")
            self.assertNotIn("clientSecret", json.dumps(mcp))
            review = plugin["extensions"]["com.openai"]["review"]
            self.assertEqual(len(review["test_cases"]["positive"]), 5)
            self.assertEqual(len(review["test_cases"]["negative"]), 3)
            self.assertNotIn("commerce", review)

    def test_reject_bad_origins(self):
        for value in ("http://example.test", "https://localhost", "https://127.0.0.1", "https://user:secret@example.test", "https://example.test/?token=secret", "https://example.test/anything", "https://example.test:443"):
            with self.assertRaises(ValueError, msg=value):
                https_url(value, True)


if __name__ == "__main__":
    unittest.main()
