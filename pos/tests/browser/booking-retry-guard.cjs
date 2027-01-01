// Deterministic mocked storefront transport. No network, bookings, payments, or real records.
const assert = require('node:assert/strict'), vm = require('node:vm'), fs = require('node:fs'), path = require('node:path');
const code = fs.readFileSync(path.join(__dirname, '../../resources/views/ra/website/booking-retry.js'), 'utf8');
const A = 'aaaaaaaa-1111-4111-8111-111111111111', B = 'bbbbbbbb-2222-4222-8222-222222222222';
function harness(answers) {
  const saved = new Map(), posts = [], committed = new Map();
  const reply = (data, status=200) => ({ok:status < 400,status,json:async()=>data});
  const ctx = {crypto:require('node:crypto').webcrypto,TextEncoder,submitShopRequest(){},createRecord:async()=>{},S:{view:'wizard',step:7,dateIndex:0,visit:'11:00',records:[]},
    dates:()=>[],render(){},route(){},catalogueLoaded:true,location:{hash:'#/repair/booking/7'},
    document:{createElement:()=>({}),head:{append(){}},querySelector:()=>({content:'token'})},
    sessionStorage:{getItem:k=>saved.get(k),setItem:(k,v)=>saved.set(k,v),removeItem:k=>saved.delete(k)},AbortController,setTimeout,clearTimeout,
    fetch:async (_url,opts)=>{const p=JSON.parse(opts.body);posts.push(p);const a=answers.shift();
      if(a) return a(p,reply,committed);
      if(p.action==='request_state') return reply(committed.has(p.key)?{found:true,ref:committed.get(p.key)}:{found:false});
      if(!committed.has(p.key)) committed.set(p.key,'REP-SYNTHETIC-'+committed.size);
      return reply({ref:committed.get(p.key)});
    }};
  vm.createContext(ctx);vm.runInContext(code,ctx);
  return {ctx,saved,posts,committed,send:v=>ctx.submitShopRequest(v)};
}
const first={key:A,type:'repair',visit:'11:00'}, changed={key:B,type:'repair',visit:'12:00'};
const loss=()=>{throw Error('connection reset')};
const fail=(p,r)=>r({error:'Invalid address'},422);
const old=h=>h.saved.get('ra-booking-kept');
(async()=>{
  // Old request is still processing, absent lookup must NOT let a changed key reach the shop.
  let h=harness([loss]);
  await assert.rejects(h.send(first),/could not confirm/i);
  const snapshot=old(h);h.ctx.S.visit='12:00';
  await assert.rejects(h.send(changed),/earlier request is not confirmed/);
  assert.equal(old(h),snapshot);assert.equal(JSON.parse(snapshot).S.visit,'11:00');
  assert.deepEqual(h.posts.map(p=>p.action||p.key),[A,'request_state']);
  h.committed.set(A,'REP-SYNTHETIC-1'); // first request commits independently after query
  assert.equal((await h.send(first)).ref,'REP-SYNTHETIC-1');
  assert.equal(h.committed.size,1);assert.equal(old(h),undefined);
  assert.equal(h.posts.at(-1).key,A);
  // Lookup fails; original snapshot and key survive. Exact original retry succeeds even if first never arrived.
  h=harness([loss,loss]);
  await assert.rejects(h.send(first));const original=old(h);
  h.ctx.S.visit='12:00';await assert.rejects(h.send(changed),/earlier request/);
  assert.equal(old(h),original);assert.equal((await h.send(first)).ref,'REP-SYNTHETIC-0');assert.equal(h.committed.size,1);
  // Existing reference is returned, no changed POST.
  h=harness([loss]);await assert.rejects(h.send(first));h.committed.set(A,'REP-SYNTHETIC-1');
  await assert.rejects(h.send(changed),e=>e.ref==='REP-SYNTHETIC-1');assert.equal(h.posts.length,2);assert.equal(old(h),undefined);
  // Explicit initial validation failure can be corrected normally.
  h=harness([fail]);await assert.rejects(h.send(first),/Invalid address/);assert.equal(old(h),undefined);
  assert.equal((await h.send(changed)).ref,'REP-SYNTHETIC-0');assert.equal(h.posts.length,2);assert.equal(h.committed.size,1);
  // Refusal of a same-key retry cannot prove the earlier unanswered POST will never commit.
  h=harness([loss,fail]);await assert.rejects(h.send(first));const retained=old(h);
  await assert.rejects(h.send(first),/Invalid address/);assert.equal(old(h),retained);
  await assert.rejects(h.send(changed),/earlier request/);assert.equal(h.posts.filter(p=>p.key===B).length,0);
  // Online previous_key is not an atomic fence: absent, unknown, and awaiting_payment are blocked.
  for(const state of [(p,r)=>r({found:false}),loss,(p,r)=>r({found:false,waiting:true}),(p,r)=>r({found:true})]){
    h=harness([loss,state]);const online={...first,inline_elements:true};
    await assert.rejects(h.send(online));const original=old(h);
    await assert.rejects(h.send({...changed,inline_elements:true,previous_key:A}),/earlier request/);
    assert.equal(old(h),original);assert.equal(h.posts.length,2);
    await h.send(online);assert.equal(h.committed.size,1);
  }
  // Some online choice fields are computed after the storefront's key is calculated.
  h=harness([loss]);await assert.rejects(h.send({...first,inline_elements:true}));
  await assert.rejects(h.send({...first,inline_elements:true,hosted_klarna:true}),/earlier request/);
  assert.equal(h.posts[1].action,'request_state');await h.send({...first,inline_elements:true});
  assert.equal(h.committed.size,1);
  // Normal first submission unchanged.
  h=harness([]);assert.equal((await h.send(first)).ref,'REP-SYNTHETIC-0');assert.equal(h.posts.length,1);
  console.log('PASS synthetic transport scenarios; no changed-key POST while original unresolved, same-key retry, existing reference, explicit rejection, online previous_key; no network.');
})().catch(e=>{console.error(e);process.exitCode=1});
