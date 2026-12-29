// Exercise the real message classifier from the website resource, not a copy.
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const src=fs.readFileSync(path.join(__dirname,'../../pos/resources/views/ra/website/phonelabs-collection.js'),'utf8');
const start=src.indexOf('function raCollectionUnavailableMessage('),end=src.indexOf('function raCollectionVisible(',start);
assert.ok(start>=0&&end>start);
const classify=vm.runInNewContext(src.slice(start,end)+'\nraCollectionUnavailableMessage');
assert.equal(classify('not relevant','outside_service_area').kind,'outside');
assert.equal(classify('Sorry, this address is outside our service area.').text,'Outside our collection area');
assert.equal(classify('irrelevant','postcode_unverified').kind,'unknown');
assert.match(classify('irrelevant','postcode_unverified').text,/Postcode not verified/);
assert.match(classify('irrelevant','coverage_unavailable').text,/cannot be checked/);
assert.equal(classify('Unexpected token in JSON').kind,'unknown');
assert.equal(classify('','bogus').kind,'unknown');
assert.ok(src.includes('failure.raQuoteCode=q?.reason_code'));
assert.ok(src.includes('raCollectionUnavailableMessage(e?.message,e?.raQuoteCode)'));
console.log('Collection quote message classifier: 9 checks pass');
