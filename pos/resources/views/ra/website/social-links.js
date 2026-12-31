/* Added by RaSocialLinks: the shop's own social pages at the end of the footer. Drawn again after every page change, whatever the design. */
(function(){
  const links=window.RA_SOCIAL||[];
  function draw(){
    const all=document.querySelectorAll('footer'),f=all[all.length-1];
    if(!f||f.querySelector('[data-ra-social]'))return;
    const n=document.createElement('nav');
    n.dataset.raSocial='';n.setAttribute('aria-label','Follow us');
    n.style.cssText='display:flex;flex-wrap:wrap;justify-content:center;gap:4px 18px;max-width:1200px;margin:0 auto;padding:14px 16px;grid-column:1/-1';
    for(const [name,url] of links){
      const a=document.createElement('a');
      a.href=url;a.target='_blank';a.rel='noopener noreferrer';a.textContent=name;
      a.style.cssText='display:inline-flex;align-items:center;min-height:44px;color:inherit;text-decoration:underline';
      n.append(a);
    }
    f.append(n);
  }
  let queued=false;
  new MutationObserver(()=>{if(!queued){queued=true;requestAnimationFrame(()=>{queued=false;draw()})}}).observe(document.body,{childList:true,subtree:true});
  draw();
})();
