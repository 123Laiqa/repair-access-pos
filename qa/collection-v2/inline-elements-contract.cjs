// No provider network or actual card input: run `node qa/collection-v2/inline-elements-contract.cjs`.
const fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
global.repairMethodList=()=>[['postal','Postal repair'],['home','Fix at my address'],['collect','Collect My Device'],['store','Visit']];
global.methodPage=()=>repairMethodList().map(([id])=>id).join(',');
global.esc=s=>s;global.raPaymentChoice=(label)=>label;global.raPaymentBadge=()=>'';global.action=()=>{};global.payForOrder=()=>{};global.SHOP={repairWays:{inlineRepair:true,paymentMode:'test'}};global.raCollectionTotalPence=()=>11000;
vm.runInThisContext(fs.readFileSync(path.resolve(__dirname,'../../pos/resources/views/ra/website/collection-inline-elements.js'),'utf8'));

const assert=require('node:assert/strict');
class El{
 constructor(tag){this.tag=tag;this.children=[];this.events={};this.connected=true;}
 setAttribute(k,v){this[k]=v}
 append(...kids){this.children.push(...kids)}
 addEventListener(k,f){this.events[k]=f}
 scrollIntoView(){}
 remove(){this.connected=false}
 get isConnected(){return this.connected}
}
let panel,redirected='',lastOptions,expressOptions,paid=0,mounted=0;
const submit=new El('button');submit.parentNode={insertBefore(el){panel=el}};
global.document={body:new El('body'),querySelector(k){return k==='#ra-inline-payment'?panel||null:submit},createElement(tag){return new El(tag)}};
global.MutationObserver=class{observe(){} disconnect(){}};
global.location={assign(url){redirected=url}};
let session={id:'cs_test_fixture',livemode:false,status:{type:'open'},currency:'gbp',total:{total:{minorUnitsAmount:1100,amount:'£11.00'}},canConfirm:true};
const payment={on(){},mount(){mounted++},destroy(){}},express={mount(){mounted++},destroy(){},on(e,f){this[e]=f}};
const actions={getSession(){return session},async confirm(){paid++;return {type:'success'}}};
const checkout={async loadActions(){return {type:'success',actions}},on(){},createPaymentElement(o){lastOptions=o;return payment},
createExpressCheckoutElement(o){expressOptions=o;return express}};
global.window={Stripe(key){assert.equal(key,'pk_test_fixture');return{initCheckoutElementsSdk(o){assert.equal(o.clientSecret,'cs_test_fixture_secret_fixture');return checkout}}}};
global.S={collectionPaymentChoice:'deposit'};
global.raCollectionActive=()=>true;global.repairFulfilmentFor=()=>({inlineElements:true});global.raCollectionDue=()=>1100;
(async()=>{
 assert.equal(raUsesElements('repair'),true);
 await raInlineElementsMount({mode:'test',publishableKey:'pk_test_fixture',clientSecret:'cs_test_fixture_secret_fixture',sessionId:'cs_test_fixture',ref:'REP-ABCDE1234567',duePence:1100,wallets:{applePay:true,googlePay:false}},'repair',11000);
 assert.equal(mounted,1);assert.equal(paid,0);assert.equal(lastOptions.layout.type,'accordion');assert.deepEqual(lastOptions.paymentMethodOrder,['card','apple_pay','google_pay','klarna']);
 assert.equal(lastOptions.wallets.link,'never');assert.equal(lastOptions.wallets.applePay,'auto');assert.equal(lastOptions.wallets.googlePay,'never');
 assert.equal(lastOptions.layout.defaultCollapsed,true);assert.equal(panel.children[2].textContent,'Pay today: £11.00');
 const btn=panel.children.find(e=>e.textContent==='Pay securely');
 session.livemode=true;await btn.events.click();assert.equal(paid,0);session.livemode=false;
 session.id='cs_test_other';await btn.events.click();assert.equal(paid,0);session.id='cs_test_fixture';
 session.total.total.minorUnitsAmount=100;
 await btn.events.click();await Promise.resolve();assert.equal(paid,0);
 session.total.total.minorUnitsAmount=1100;
 await btn.events.click();await Promise.resolve();await Promise.resolve();
 assert.equal(paid,1);assert.equal(redirected,'/shop-paid.php?ref=REP-ABCDE1234567&session_id=cs_test_fixture');
 assert.equal(redirected.includes('secret'),false);
 panel=null;SHOP.repairWays.paymentMode='live';
 const live={mode:'live',host:'testweb.hexhalifax.co.uk',publishableKey:'pk_live_fixture',sessionId:'cs_live_fixture',clientSecret:'cs_live_fixture_secret_fixture',ref:'REP-ABCDE1234567',duePence:1100,wallets:{applePay:false,googlePay:true}};
 for(const origin of ['https://testweb.phonelabs.co.uk','https://hexhalifax.co.uk','http://'+live.host]){
  location.origin=origin;await assert.rejects(raInlineElementsMount(live,'repair',11000));assert.equal(mounted,1);
 }
 location.origin='https://'+live.host;session.id=live.sessionId;session.livemode=true;
 window.Stripe=key=>{assert.equal(key,live.publishableKey);return {initCheckoutElementsSdk(o){assert.equal(o.clientSecret,live.clientSecret);return checkout}}};
 await raInlineElementsMount(live,'repair',11000);
 assert.equal(mounted,2);assert.deepEqual(lastOptions.paymentMethodOrder,['card','apple_pay','google_pay']);
 assert.equal(lastOptions.wallets.applePay,'never');assert.equal(lastOptions.wallets.googlePay,'auto');
 S.flow='repair';
 SHOP.repairWays.paymentOptions={signedPolicy:true,store:{payAtStore:true},postal:{online:false},home:{online:false}};
 SHOP.repairWays.collectReturn={onlinePaymentAvailable:false,paymentMethods:[]};
 assert.deepEqual(repairMethodList().map(x=>x[0]),['store']);
 assert.match(methodPage(),/Postal repair is available for enquiry only/);
 assert.match(methodPage(),/Fix at my address is available for enquiry only/);
 SHOP.repairWays.collectReturn={onlinePaymentAvailable:true,paymentMethods:['klarna']};
 SHOP.repairWays.hostedKlarna={repair:true,buy:true};
 assert.equal(raOnlineChoice('online'),'Klarna');assert.equal(raTenderReady('repair'),false);
 S.hostedKlarna='repair';assert.equal(raTenderReady('repair'),true);
 SHOP.repairWays.retailPayment={methods:['klarna'],online:true};global.cartTotal=()=>10;
 assert.equal(raOnlineChoice('online','buy'),'Klarna');
 SHOP.repairWays.retailPayment.methods=['card'];SHOP.repairWays.hostedKlarna.buy=false;
 assert.equal(raOnlineChoice('online','buy'),'Pay online');
 console.log('Mock Stripe UI: contract checks passed, no actual provider network or card input.');
})().catch(e=>{console.error(e);process.exit(1)});
