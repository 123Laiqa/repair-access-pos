<script>
(()=>{const menu=document.querySelector('.ra-lookup'),wide=matchMedia('(min-width:801px)');
 document.querySelectorAll('[data-l2-menu]').forEach(b=>b.addEventListener('click',()=>menu.click()));
 // On wide screens the branch sits at the top of a side menu; on phones it stays in the header.
 const slot=document.getElementById('l2-branch'),chip=document.querySelector('.ra-branch-chip'),home=chip?.parentElement,after=chip?.nextSibling;
 if(slot&&chip){const place=()=>wide.matches?slot.append(chip):home.insertBefore(chip,after);place();wide.addEventListener('change',place);}})();
</script>
