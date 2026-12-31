"""Exercise only the real cPanel input-validation block against disposable files."""
import pathlib, subprocess, tempfile, unittest

SCRIPT=pathlib.Path(__file__).with_name("ra-release.sh").read_text()
COHORT="3,19,20,21,22,26,27,31,39,42,43"
EXPANDED=COHORT+",44,45"
RIPON=EXPANDED+",50"
KEY="RA_POSTCODE_LOCAL_SHOPS"
# Extract precisely the real allowlist declaration and pre-write switch validation.
DECL=SCRIPT[SCRIPT.index("declare -A SWITCH_ALLOW="):SCRIPT.index(")\n",SCRIPT.index("  [RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT]="))+2]
BLOCK=SCRIPT[SCRIPT.index("  REQ=$(tr -dc",SCRIPT.index("\nswitches)")):SCRIPT.index('  cp -p "$L/.env"',SCRIPT.index("\nswitches)"))]

class TestPostcodeSwitches(unittest.TestCase):
    def check(self,text,allowed):
        with tempfile.TemporaryDirectory() as d:
            pathlib.Path(d,"switches").write_bytes(text)
            command=f'CTL="$1"\n{DECL}\n{BLOCK}\necho VALID\n'
            r=subprocess.run(["bash","-c",command,"test",d],capture_output=True,text=True)
            self.assertEqual(r.returncode==0,allowed,r.stdout+r.stderr)
            self.assertEqual("VALID" in r.stdout,allowed,r.stdout+r.stderr)

    def test_exact_values(self):
        for value in ["3","0",EXPANDED,RIPON]+[",".join(COHORT.split(",")[:i]) for i in range(2,len(COHORT.split(","))+1)]:
            self.check(f"{KEY}={value}\n".encode(),True)
            self.check(f"{KEY}={value}".encode(),True)
        self.check(f"RA_POSTCODE_LOCAL_ENABLED=true\n{KEY}={COHORT}\n".encode(),False)
        self.check(f"{KEY}={COHORT}\nRA_COLLECTION_PAYMENT_ENABLED=true\n".encode(),False)
        self.check(f"RA_POSTCODE_LOCAL_ENABLED=true\n{KEY}={EXPANDED}\n".encode(),False)
        self.check(f"{KEY}={EXPANDED}\nRA_COLLECTION_PAYMENT_ENABLED=true\n".encode(),False)
        self.check(f"{KEY}={RIPON}\nRA_COLLECTION_PAYMENT_ENABLED=true\n".encode(),False)

    def test_mutated_or_unapproved_values_rejected(self):
        for value in (COHORT+" ",COHORT+"\r",COHORT+"!",COHORT+"\n\n",COHORT+",44",COHORT+",45",COHORT+",45,44",EXPANDED+",99",COHORT+",50",COHORT+",44,50,45",RIPON+",99",RIPON+"!",EXPANDED+" ",EXPANDED+"\r",EXPANDED+"!","19","all","3,20","3,19,19","3,19,44"):
            self.check(f"{KEY}={value}\n".encode(),False)
        self.check(f"{KEY}={COHORT}\n{KEY}=3\n".encode(),False)
        self.check(f"RA_POSTCODE_LOCAL_SHOP!S={COHORT}\n".encode(),False)
        self.check(f"{KEY}={COHORT}\nRA_POSTCODE_LOCAL_ENABLED=tru!e\n".encode(),False)

    def test_existing_phone_labs_pin_raw_comparison_preserved(self):
        self.check(b"RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT=acct_SyntheticABC\n",True)
        self.check(b"RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT=acct_SyntheticABC!\n",False)
        self.check(f"RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT=acct_SyntheticABC\n{KEY}={COHORT}\n".encode(),False)

    def test_quick_model_guard_remains_standalone(self):
        self.check(b"RA_PHONELABS_QUICK_MODELS=true\nRA_QUICK_MODELS_FULL_NAME=false\n",True)
        self.check(b"RA_PHONELABS_QUICK_MODELS=tru!e\n",False)
        self.check(f"RA_PHONELABS_QUICK_MODELS=true\n{KEY}=3,19\n".encode(),False)

if __name__=="__main__": unittest.main()
