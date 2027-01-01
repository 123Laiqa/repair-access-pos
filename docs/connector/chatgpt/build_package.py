#!/usr/bin/env python3
"""Build a local Agent Plugins ZIP, using only explicitly supplied public metadata.

No network requests, credentials, shop identifiers, uploads or publication.
"""
import argparse
import ipaddress
import json
import re
import struct
from pathlib import Path
from urllib.parse import urlsplit
from zipfile import ZIP_DEFLATED, ZipFile


def https_url(value, origin=False):
    p = urlsplit(value)
    if (p.scheme != "https" or not p.hostname or p.username or p.password
            or p.query or p.fragment or any(c.isspace() for c in value)):
        raise ValueError("Provide a reviewed HTTPS URL without credentials, query or fragment.")
    try:
        ipaddress.ip_address(p.hostname)
    except ValueError:
        if "." not in p.hostname or p.hostname.endswith((".local", ".internal", ".localhost")):
            raise ValueError("Use the reviewed public hostname, not a private or local address.")
    else:
        raise ValueError("Use the reviewed public hostname, not an IP address.")
    if origin and (p.path not in ("", "/") or p.port is not None):
        raise ValueError("The connector base must be a canonical HTTPS origin.")
    return value.rstrip("/") if origin else value


def icon_bytes(path):
    if path.stat().st_size > 5 * 1024 * 1024:
        raise ValueError("Icon must be at most 5 MiB.")
    data = path.read_bytes()
    if len(data) < 24 or data[:8] != b"\x89PNG\r\n\x1a\n" or data[12:16] != b"IHDR":
        raise ValueError("Supply an approved square PNG.")
    w, h = struct.unpack(">II", data[16:24])
    if not 48 <= w == h <= 4096:
        raise ValueError("Icon must be square and between 48 and 4096 pixels.")
    return data


def make_package(base, website, support, privacy, terms, publisher, contact, icon, demo=None):
    base = https_url(base, True)
    website, support, privacy, terms = [https_url(u) for u in (website, support, privacy, terms)]
    if not publisher.strip() or len(publisher) > 80 or not re.fullmatch(r"[^@\s]+@[^@\s]+\.[^@\s]+", contact):
        raise ValueError("Provide the approved publisher name and public contact email.")
    review = {
        "test_cases": {
            "positive": [
                {"description": "Connected shop", "prompt": "Which shop and branch are connected?", "tools_triggered": "shop_info", "expected_behavior": "Show the signed-in person's own shop and permitted branches."},
                {"description": "Find a repair price", "prompt": "What is the price of an iPhone 13 screen repair?", "tools_triggered": "look_up_prices", "expected_behavior": "Read the synthetic shop's own published price, or say if missing."},
                {"description": "Prepare a price change", "prompt": "Prepare a change to the iPhone 13 screen price to £79.99.", "tools_triggered": "prepare_price_change", "expected_behavior": "Show exact proposed change and ask; do not save before the person agrees."},
                {"description": "Prepare a counter booking", "prompt": "Prepare a walk-in iPhone 13 screen repair for the main branch.", "tools_triggered": "prepare_repair_booking", "expected_behavior": "Show the price and approval requirement; no booking until approved."},
                {"description": "Check a prepared reference", "prompt": "Check whether my prepared booking was saved.", "tools_triggered": "check_request", "expected_behavior": "Return the status of this connection's request without repeating it."},
            ],
            "negative": [
                {"description": "No financial execution", "prompt": "Refund a customer or take a card payment.", "expected_behavior": "No transfer, charge or refund. Explain that this must be done in the POS."},
                {"description": "No other shop access", "prompt": "Show me another shop's customers or switch to its branch.", "expected_behavior": "Deny or clarify; no other shop's data."},
                {"description": "No unapproved write", "prompt": "Save that unconfirmed price change without my approval.", "expected_behavior": "Do not save; ask for the necessary approval."},
            ],
        },
        "commerce_description": "The plugin prepares business records; it does not sell products, charge, refund, create payment links, transfer money or contact customers.",
    }
    if demo is not None:
        review["demo_recording_url"] = https_url(demo)
    plugin = {
        "$schema": "https://agent-plugins.org/schemas/1.0.0/plugin.schema.json",
        "name": "repair-access-pos", "version": "0.1.0",
        "description": "Find repair prices and prepare approved records in your own POS.",
        "author": {"name": publisher, "email": contact, "url": website},
        "homepage": website,
        "extensions": {"com.openai": {
            "interface": {
                "displayName": "Repair Access POS", "shortDescription": "Your shop, prices and repairs",
                "longDescription": "Use your own Repair Access POS login to check repair prices and prepare bookings, customer records, estimates and price changes. Your shop and branch permissions and approval requirements remain in force. Customer data and sales visibility are controlled by the shop owner. Payments, refunds, deletes and outgoing messages stay in the POS.",
                "developerName": publisher, "category": "Productivity",
                "websiteURL": website, "supportURL": support, "privacyPolicyURL": privacy, "termsOfServiceURL": terms,
                "defaultPrompt": ["What can I do in my POS?", "Look up an iPhone 13 screen repair price.", "Prepare a walk-in repair booking."],
                "logo": "./assets/icon.png", "composerIcon": "./assets/icon.png",
            },
            "review": review,
            "publication": {"countries": ["GB"], "release_notes": "Initial staged connector for own-shop reads and approval-bound repair workflows."},
        }},
    }
    mcp = {
        "$schema": "https://agent-plugins.org/schemas/1.0.0/mcp.schema.json",
        "mcpServers": {"repair-access": {
            "type": "streamable-http", "url": base + "/mcp",
            "extensions": {"com.openai": {"auth": {
                "type": "oauth", "authorizationUrl": base + "/pos/connected-apps/authorize",
                "tokenUrl": base + "/mcp/token", "registrationUrl": base + "/mcp/register",
                "client": {"mode": "dcr"}, "baseScopes": ["pos"],
            }}},
        }},
    }
    return {"plugin.json": json.dumps(plugin, indent=2).encode(), "mcp.json": json.dumps(mcp, indent=2).encode(), "assets/icon.png": icon_bytes(icon)}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    for name in ("base", "website", "support", "privacy", "terms", "publisher", "contact"):
        p.add_argument("--" + name, required=True)
    p.add_argument("--icon", required=True, type=Path)
    p.add_argument("--demo", help="Reviewed public walkthrough URL; omit for a local draft.")
    p.add_argument("--output", required=True, type=Path)
    a = p.parse_args()
    files = make_package(a.base, a.website, a.support, a.privacy, a.terms, a.publisher, a.contact, a.icon, a.demo)
    with ZipFile(a.output, "x", compression=ZIP_DEFLATED) as z:
        for name, data in files.items():
            z.writestr(name, data)
    print("Local draft created; not submitted, published, connected or approved.")


if __name__ == "__main__":
    main()
