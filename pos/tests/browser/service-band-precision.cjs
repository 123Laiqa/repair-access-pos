// Generate the exact rendered owner form by running RaServiceBandPrecisionTest with
// RA_SERVICE_BAND_BROWSER_FIXTURE set to a local temp path, then use the same path here.
const assert=require('node:assert/strict'),fs=require('node:fs');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/usr/bin/chromium',args:['--no-sandbox','--host-resolver-rules=MAP * ~NOTFOUND']});
 try{
  const page=await browser.newPage(); await page.route('**/*',route=>route.abort());
  await page.setContent(fs.readFileSync(process.env.RA_SERVICE_BAND_BROWSER_FIXTURE,'utf8'));
  const result=await page.evaluate(()=>{
   const form=document.querySelector('form'),limits=['bands[collect_my_device][3][up_to]','bands[fix_at_my_address][1][up_to]'];
   let submits=0;form.addEventListener('submit',e=>{e.preventDefault();submits++});
   const before=Object.fromEntries(new FormData(form));
   const initial=form.checkValidity(),initialFields=limits.map(name=>({value:form.elements.namedItem(name).value,valid:form.elements.namedItem(name).checkValidity()}));
   form.requestSubmit();const validSubmits=submits;
   const rejected=limits.map(name=>{
    const input=form.elements.namedItem(name);input.value='9.999';
    const invalid=input.validity.stepMismatch&&!form.checkValidity();form.requestSubmit();
    input.value='9.99';return invalid;
   });
   const after=Object.fromEntries(new FormData(form));
   return {initial,initialFields,validSubmits,rejected,submits,before,after,finalValid:form.checkValidity()};
  });
  assert.equal(result.initial,true);
  assert.deepEqual(result.initialFields,[{value:'9.99',valid:true},{value:'9.99',valid:true}]);
  assert.equal(result.validSubmits,1);assert.deepEqual(result.rejected,[true,true]);assert.equal(result.submits,1);
  assert.deepEqual(result.after,result.before);
  assert.equal(result.before['bands[collect_my_device][3][price]'],'20.00');
  assert.equal(result.before['bands[fix_at_my_address][1][price]'],'0.00');
  assert.equal(result.finalValid,true);
  console.log('PASS rendered owner form: both saved 9.99 bands submit; 9.999 blocked; prices and every other form field preserved');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
