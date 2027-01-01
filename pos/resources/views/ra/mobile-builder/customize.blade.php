<script>
(()=>{
 const form=document.querySelector('#design'), choices=window.builderChoices;
 const brand={{ Illuminate\Support\Js::from($brand) }}, saved={{ Illuminate\Support\Js::from($data) }};
 const theme=()=>form.querySelector('[name=theme]:checked');
 if(!theme()) form.querySelector('[name=theme]').checked=true;
 const status=document.querySelector('#layout-status');
 const home=document.querySelector('#tiles'), bar=document.querySelector('#shortcuts');
 const enabled=group=>[...group.querySelectorAll('input:checked')].map(i=>i.value);
 // Match the existing RaThemeShop::readable colour adjustment in the live editor.
 function readable(hex){
   let rgb=hex.slice(1).match(/../g).map(pair=>parseInt(pair,16));
   for(let i=0;i<20;i++){
     const [r,g,b]=rgb.map(n=>n/255).map(n=>n<=0.04045?n/12.92:((n+.055)/1.055)**2.4);
     if(1.05/(.05+.2126*r+.7152*g+.0722*b)>=4.5)break;
     rgb=rgb.map(n=>Math.round(n*.92))
   }
   return '#'+rgb.map(n=>n.toString(16).padStart(2,'0')).join('')
 }
 const refresh=()=>{
   const services=enabled(home), bottom=enabled(bar);
   home.querySelectorAll('input').forEach(i=>i.setCustomValidity(!services.length?'Choose at least one service.':''));
   bar.querySelectorAll('input').forEach(i=>i.disabled=!i.checked && bottom.length>=4);
   window.drawConcept({brand:{...brand,colour:readable(form.elements.colour.value)},theme:theme().value,services,bottom});
   if(window.showReview)window.showReview(theme().parentElement.querySelector('b').textContent,services,bottom)
 };
 function group(root,order,selected){
   const labels=choices[theme().dataset.kind];
   root.replaceChildren();
   order.forEach((key,index)=>{
     const row=document.createElement('div');row.className='line';root.append(row);
     const label=document.createElement('label'),box=document.createElement('input');
     box.type='checkbox';box.name=root===home?'services[]':'bottom[]';box.value=key;
     box.checked=selected.includes(key);label.append(box,' '+labels[key]);row.append(label);
     box.onchange=()=>{
       if(root===home) shortcuts(enabled(bar).filter(k=>enabled(home).includes(k)));
       refresh()
     };
     [-1,1].forEach(step=>{
       const arrow=document.createElement('button');arrow.type='button';row.append(arrow);
       arrow.textContent=step<0?'↑':'↓';arrow.disabled=!order[index+step];
       arrow.setAttribute('aria-label','Move '+labels[key]+(step<0?' up':' down')+(root===home?' on home':' in navigation'));
       arrow.onclick=()=>{
         const next=[...order];next.splice(index,1);next.splice(index+step,0,key);
         group(root,next,enabled(root));refresh();
         const buttons=root.children[index+step].querySelectorAll('button');
         const target=buttons[step<0?0:1];
         (target.disabled?buttons[step<0?1:0]:target).focus();
         status.textContent=labels[key]+' moved to position '+(index+step+1)
       }
     })
   })
 }
 function shortcuts(list){group(bar,[...new Set([...list,...enabled(home)])],list)}
 const states={};let current;
 function select(){
   if(current)states[current]={services:enabled(home),bottom:enabled(bar)};
   current=theme().value;
   const labels=choices[theme().dataset.kind];
   const preference={'signature@2':['repair','buy','sell','accessories','test'],'care@2':['test','repair','sell','buy','accessories'],'supply@2':['parts','history','bulk'],'workshop@2':['bulk','parts','history'],'ledger@2':['history','parts','bulk']}[current];
   const source=states[current]||(saved?.theme===current?saved:null);
   const services=(source?.services||preference).filter(k=>labels[k]);
   group(home,[...new Set([...services,...Object.keys(labels)])],services);
   shortcuts((source?.bottom||services.slice(0,3)).filter(k=>services.includes(k)));
   status.textContent='';refresh()
 }
 form.querySelectorAll('[name=theme]').forEach(i=>i.onchange=select);
 form.elements.colour.addEventListener('input',refresh);select()
})();
</script>
