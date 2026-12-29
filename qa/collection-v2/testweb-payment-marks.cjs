// Exercise the actual picker footer fragment without remote scripts, inventory or a payment.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const src=fs.readFileSync(require('node:path').resolve(__dirname,'../../pos/resources/views/ra/website/quick-models/picker.js'),'utf8');
const fragment=src.slice(src.indexOf('  const offered ='),src.indexOf('  categoryNav ='))+
 src.slice(src.indexOf('    if (!Object.keys(marks)'),src.indexOf('  // Send the hamburger'));
function render(products,channels,navTabs=['buy','repair','accessories']){
 let count=0;
 const footer={querySelector(){return null},append(){count++}};
 const make=()=>({childElementCount:0,append(){this.childElementCount++},setAttribute(){}});
 vm.runInNewContext('(()=>{'+fragment+')()',{products,navTabs,marks:{visa:{channels}},footer,make});
 return count;
}
const item={channel:'buy',raw:{cat:'Phones'},stock:2};
assert.equal(render([],['buy','accessories']),0);
assert.equal(render([{...item,stock:0}],['buy']),0);
assert.equal(render([item],['repair']),0);
assert.equal(render([item],['buy'],['repair']),0);
assert.equal(render([item],['buy']),1);
assert.equal(render([{...item,channel:'accessories'}],['accessories']),1);
assert.equal(render([{...item,channel:'repair',services:[['Screen',8000]]}],['repair']),1);
assert.equal(render([],undefined),1); // PhoneLabs legacy mark shape
console.log('Footer channel checks passed.');
