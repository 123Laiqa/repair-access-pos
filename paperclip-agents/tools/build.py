#!/usr/bin/env python3
"""Build eval JSONL and per-role example skills from training/*.md.
Usage: python3 -I tools/build.py /mnt/project-files/paperclip-agents
"""
import json, re, sys, pathlib, shutil
root = pathlib.Path(sys.argv[1])
roles = {
 "ceo": "Use when Taswar is unavailable and the day's priorities, routing or a decision queue for him are needed.",
 "ops-manager": "Use in Soft Access CRM to divide tasks among logged-in staff, agree times, check work when time is up, and report daily hours against the 8-hour shift.",
 "hr": "Use for job adverts, onboarding, rotas, leave summaries and the monthly hours-to-pay summary for a human to approve.",
 "front-desk": "Use when a customer wants to book a repair or asks the price of a repair before booking.",
 "repair-status": "Use when someone asks where an existing repair is, or to find stuck repairs.",
 "support": "Use for website chat messages and complaints that need a reply drafted.",
 "customer-notes": "Use to write a note on a customer's account and draft a forward of it to the right team.",
 "customer-caller": "Use to prepare an expected call to a customer (repair ready, booking, quote approval, callback) for a human's yes.",
 "parts-buyer": "Use when checking stock levels, stock requests, or preparing a purchase order draft.",
 "pricing-research": "Use for the daily check of the websites Taswar lists and the price and catalogue change preview for Super Admin.",
 "marketing-ads": "Use for Google Ads search campaigns: account setup help, results, keywords, ad text and budget suggestions for the customer to accept.",
 "social-media": "Use for social post drafts, weekly content plans and hashtags.",
 "banner-design": "Use for banner design briefs: sizes, copy, colours and layout.",
 "video-editor": "Use for short-video scripts, shot lists, edit lists and captions.",
 "frontend-dev": "Use for front-end changes to the POS, shop websites and themes, drafted on a branch for review.",
 "backend-dev": "Use for back-end changes (controllers, models, migrations, APIs, tests), drafted on a branch for review.",
 "commercial-settings": "Use for commissions, vouchers, store credit, fees and plan perks: read the current Super Admin values and draft a change preview for Taswar to approve.",
 "research-scraper": "Use for price readings from approved public sites and for banner and video trend ideas from allowed sources, never scraping Instagram or Facebook.",
}
out = []
for slug, when in roles.items():
    md = (root/"training"/f"{slug}.md").read_text()
    cases = re.split(r"\n## ", md)[1:]
    for c in cases:
        cid, _, rest = c.partition("\n")
        task = re.search(r"\*\*Task:\*\*\s*(.+?)\n\*\*Good answer:", rest, re.S).group(1).strip()
        ans = re.search(r"```\n(.*?)\n```", rest, re.S).group(1).strip()
        chk = re.search(r"\*\*Checks:\*\*\s*(.+)", rest)
        out.append({"agent": slug, "id": cid.split()[0], "title": cid.split(" ",1)[1],
                    "task": task, "good_answer": ans, "checks": chk.group(1).strip() if chk else ""})
    sk = root/"company"/"skills"/f"{slug}-playbook"
    (sk/"references").mkdir(parents=True, exist_ok=True)
    (sk/"SKILL.md").write_text(f"---\nname: {slug}-playbook\ndescription: {when} Only for the {slug} agent.\n---\n\n"
        f"# {slug} playbook\n\nBefore answering, find the closest worked example in references/examples.md and follow its shape: "
        "same sections, same approval line, same refusals. The examples use made-up shops and prices; never copy their figures into a real answer.\n")
    shutil.copy(root/"training"/f"{slug}.md", sk/"references"/"examples.md")
(root/"training"/"eval-cases.jsonl").write_text("".join(json.dumps(o, ensure_ascii=False)+"\n" for o in out))
from collections import Counter
print(len(out), Counter(o["agent"] for o in out))
