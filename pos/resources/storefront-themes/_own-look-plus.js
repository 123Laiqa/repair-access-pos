/* Extra sections for "Your website look" designs whose manifest says "look_plus" (30 Dec 2026). Loaded after _own-look.js, so designs
   without it keep exactly the page they had. Everything shown comes from the shop's POS: a missing detail leaves its place out. */
/* The shop's own picture for a device type when it saved one, else our drawing. */
OL.pic=c=>{const u=pictureFor('types',c[0]);return u?`<img class="o-own" loading="lazy" alt="${esc(c[0])}" src="${esc(u)}">`:img(c[1],(LOOK.tint||{})[c[1]]||c[2],'','both',c[0])};
OL.links=()=>{const l=MERCHANT_COPY.links||{};return Object.fromEntries(Object.entries(l).filter(([,u])=>/^https:\/\//.test(String(u))))};
OL.tel_=()=>{const p=String(SHOP.publicContact?.phone||'');return /^\+?[\d ()\-.]+$/.test(p)&&/\d/.test(p)?[p,'tel:'+p.replace(/^\+44\s*\(0\)/,'+44').replace(/[^+\d]/g,'')]:null};
OL.out=(u,html,cls='')=>`<a class="${cls}" href="${esc(u)}" target="_blank" rel="noopener noreferrer">${html}</a>`;
OL.social=()=>{const n={facebook:'Facebook',instagram:'Instagram',tiktok:'TikTok',twitter:'X',linkedin:'LinkedIn',snapchat:'Snapchat'},l=OL.links(),a=Object.keys(n).filter(k=>l[k]);return a.length?`<div class="o-social">${a.map(k=>OL.out(l[k],n[k])).join('')}</div>`:''};
/* Banner picture (side: phone): the shop's first device types in a frame, with one or two small cards. */
OL.tel=o=>{const l=S.section==='repair'?OL.cats(3):[];
 return `<div class="o-show"><div class="o-frame ${l.length?'n'+l.length:''}">${l.length?l.map((c,i)=>`<a class="o-shot s${i+1}" ${OL.goCat(c)}>${OL.pic(c)}<b>${esc(c[0])}</b></a>`).join(''):heroArt(S.section)}</div>${(o.notes||[]).map((n,i)=>`<div class="o-float f${i+1}"><span class="o-ico">${ic(n[0])}</span><span><b>${OL.t(n[1])}</b><small>${OL.t(n[2])}</small></span></div>`).join('')}</div>`};
Object.assign(OL.S,{
 /* Ways to reach the shop, straight under the banner. */
 reach(o){const c=SHOP.publicContact||{},t=OL.tel_(),w=OL.links().whatsapp,l=[];
  if(t)l.push(`<a href="${esc(t[1])}"><span class="o-ico">${ic('phone')}</span><span><small>Call us</small><b>${esc(t[0])}</b></span></a>`);
  if(w)l.push(OL.out(w,`<span class="o-ico">${ic('headphones')}</span><span><small>WhatsApp</small><b>Send us a message</b></span>`));
  if(c.address)l.push(OL.out('https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(c.address),`<span class="o-ico">${ic('pin')}</span><span><small>Visit us</small><b>${esc(c.address)}</b></span>`));
  if(c.opening_hours)l.push(`<a href="#/stores"><span class="o-ico">${ic('store')}</span><span><small>Opening hours</small><b class="o-hours">${esc(c.opening_hours)}</b></span></a>`);
  return l.length?OL.sec(o,'reach',`<div class="o-reach n${l.length}">${l.join('')}</div>`):''},
 /* Device types with the shop's own pictures. */
 gadgets(o){const l=OL.cats(o.n);if(!l.length)return '';return OL.sec(o,'dev',OL.head(o)+`<div class="o-cards c${Math.min(l.length,o.cols||l.length)} t${l.length}">${l.map(c=>`<a class="o-card" ${OL.goCat(c)}><span class="o-pic">${OL.pic(c)}</span><span class="o-body">${o.pill?`<span class="o-pill">${OL.cat(c[0],o.pill)}</span>`:''}<b>${OL.cat(c[0],o.name)}</b>${o.d?`<small>${OL.cat(c[0],o.d)}</small>`:''}<span class="o-go">${OL.cat(c[0],o.go||'View options')}</span></span></a>`).join('')}</div>${o.all?`<div class="o-all"><a class="o-btn line" href="#/repair/devices">${OL.t(o.all)}</a></div>`:''}`)},
 /* Status check with the stages beside it. */
 progress(o){const st=[['Received','We have your device.'],['Diagnosing','We check the fault.'],[OL.word()+'ing','The work is being done.'],['Ready','You can collect it.'],['Collected','All finished.']];
  return OL.sec(o,'track',`<div class="o-split"><div>${OL.head({...o,left:1})}<div class="o-trackform"><input data-field="reference" aria-label="Your reference number" placeholder="Enter your reference number" value="${esc(S.form.reference||'')}"><button class="o-btn" ${act('status')}>Track</button></div><p class="o-hint">Your reference is on your receipt.</p></div><ol class="o-stages">${st.map(x=>`<li><b>${esc(x[0])}</b><small>${esc(x[1])}</small></li>`).join('')}</ol></div>`)},
});
/* The usual footer, with the shop's social pages under its name. */
footer=(f=>()=>{const h=f(),i=h.indexOf('<footer');return h.slice(0,i)+h.slice(i).replace('</p></div>',()=>'</p>'+OL.social()+'</div>')})(footer);
/* The repairs most people need come first, each with its own small picture. */
RK.services=(f=>n=>{const k=[[/screen|display|lcd|oled/i,'phone'],[/battery/i,'battery'],[/charg|port|dock/i,'plug'],[/back/i,'shield'],[/camera|lens/i,'camera'],[/water|liquid/i,'drop']],at=v=>{const i=k.findIndex(x=>x[0].test(v[3]||v[0]));return i<0?k.length:i};
 return f().map((v,i)=>[at(v),i,v]).sort((a,b)=>a[0]-b[0]||a[1]-b[1]).slice(0,n??99).map(([a,,v])=>[v[0],v[1],k[a]?.[1]||'wrench',v[3]])})(RK.services);
