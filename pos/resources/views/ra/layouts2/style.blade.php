{{-- Second edition of the POS layouts: menu, header and shared look. Placement comes from config/ra_layouts2.php. --}}
<style id="l2-look">{!! \App\Support\RaLayoutLook::css($raPlaces) !!}
body.l2{color:#26313d;--dark:#141b23;--ink:#26313d;--muted:#56636f;--paper:#fff;--shadow:none;--l-top:58px;--l-foot:0px}
.l2 h1,.l2 h2,.l2 h3{letter-spacing:0}.l2 a{color:var(--l-link)}.l2 button,.l2 input,.l2 select,.l2 textarea{font-family:inherit}
.l2 .btn,.l2 button.btn{border-radius:var(--l-r);background:var(--l-accent);border-color:var(--l-accent);color:var(--l-accent-ink)}.l2 .btn:hover{filter:brightness(.94);background:var(--l-accent)}
.l2 .btn:is(.light,.soft),.l2 button.btn:is(.light,.soft){background:#fff;border-color:var(--l-line);color:var(--l-link)}.l2 .btn.danger{background:#fff2f2;color:#a32a2a;border-color:#f0c4c4}
.l2 :is(input,select,textarea){border-color:var(--l-line);border-radius:min(var(--l-r),12px)}.l2 :is(a,button,input,select,summary,textarea):focus-visible{outline:3px solid var(--l-link);outline-offset:2px}
.l2 .app{display:block}.l2 .topbar{height:var(--l-top);background:var(--l-bar);border-bottom:1px solid var(--l-bar-line);padding:0 16px;gap:14px;position:sticky;top:0;z-index:70}
.l2 .topbar-title{color:var(--l-bar-ink);font-size:16px}.l2 .ra-header-left{flex:1 1 0}.l2 .ra-lookup-area{flex:0 1 420px}.l2 .top-actions{flex:1 1 0;justify-content:flex-end;gap:9px}
.l2 .ra-lookup-form input{border-radius:min(var(--l-r),20px);border-color:var(--l-bar-line);background:#fff}.l2 .ra-lookup-form button{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);padding:0}
.l2 .topbar :is(.ra-lookup,.ra-account summary,.ra-desktop summary,.ra-bell,.ra-order-alert,.ra-branch-chip,.ra-notify>summary,.ra-home-btn){background:transparent;border-color:var(--l-bar-line);color:var(--l-bar-ink);border-radius:var(--l-r)}
.l2 .topbar .ra-branch-chip :is(select,.ra-branch-name){background:transparent;color:var(--l-bar-ink);border:0}.l2 .ra-branch-chip select option{color:#14181d;background:#fff}.l2 .ra-branch-mark{display:none}
.l2 .topbar .avatar{background:var(--l-bar-soft);color:inherit;border-radius:50%}.l2 .topbar .hd>summary{color:var(--l-bar-ink)}.l2 .topbar .hd-ring{fill:currentColor;color:inherit}.l2 .topbar .hd circle:nth-of-type(1){stroke:var(--l-bar-line)}.l2 .topbar .hd circle:nth-of-type(2){stroke:currentColor}.l2 .ra-desktop .ra-desktop-long{display:none}.l2 .ra-account .name{display:none}
.l2-act{display:inline-flex;align-items:center;min-height:40px;padding:0 15px;border-radius:var(--l-r);background:var(--l-accent);color:var(--l-accent-ink)!important;font-weight:700;white-space:nowrap;border:1px solid var(--l-bar-line)}.l2-act.b{background:#fff;color:var(--l-link)!important}
.l2 .page{max-width:none;padding:20px 20px 60px}.l2 .card,.l2 .panel,.l2 .stat{border-radius:var(--l-r);border-color:var(--l-line)}
.l2 .l2-bar{display:none}.l2-links{display:flex}.l2-links :is(a,button){display:flex;align-items:center;gap:11px;border:0;background:none;color:var(--l-bar-ink);font-weight:600;font-size:14.5px;min-height:44px;padding:0 12px;border-radius:var(--l-r);cursor:pointer;white-space:nowrap}
.l2-links :is(a,button):hover{background:var(--l-bar-soft)}.l2-links a[aria-current]{background:var(--l-on);color:var(--l-on-ink)}.l2-links svg{flex:none}.l2-links span{overflow:hidden;text-overflow:ellipsis}
.l2 #ra-nav-dialog .nav-link:is(:hover,.active){background:var(--l-soft);color:var(--l-link)}
.l2-try{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;background:#14181d;color:#fff;padding:9px 16px;font-weight:600}.l2-try form{display:inline}.l2-try button{border:1px solid #ffffff66;background:none;color:#fff;border-radius:8px;min-height:38px;padding:0 14px;font-weight:700;cursor:pointer}.l2-try button.yes{background:#fff;color:#14181d}
@media(min-width:801px){
.l2 .sidebar{display:none}.l2 #ra-nav-dialog{max-height:100dvh;height:100dvh;border:0}
.l2b-drawer .ra-lookup,.l2b-home .ra-lookup{border:0!important;font-size:16px;font-weight:700;padding:0 8px 0 0}
.l2:not(.l2b-drawer,.l2b-home) .ra-lookup{display:none}.l2 .ra-lookup .ra-desktop-label{display:none}.l2 .ra-lookup .ra-mobile-label{display:inline-flex;align-items:center;gap:8px}
.l2 .l2-bar{display:flex}.l2f-left .ra-header-left{flex:0 1 auto}.l2f-left .ra-lookup-area{flex:0 1 460px}.l2f-right .ra-lookup-area{flex:0 1 260px;order:2}.l2f-right .top-actions{flex:0 0 auto;order:3}.l2f-right .ra-branch-chip{order:1}
.l2:is(.l2b-side,.l2b-rail,.l2b-right) .app{display:grid;grid-template-columns:var(--l-side) minmax(0,1fr)}.l2.l2b-right .app{grid-template-columns:minmax(0,1fr) var(--l-side)}
.l2:is(.l2b-side,.l2b-right){--l-side:204px}.l2.l2b-rail{--l-side:86px}
.l2:is(.l2b-side,.l2b-rail,.l2b-right) .l2-bar{flex-direction:column;gap:10px;position:sticky;top:0;height:100dvh;overflow-y:auto;background:var(--l-bar);padding:12px 10px;border-right:1px solid var(--l-bar-line);z-index:71}
.l2.l2b-right .l2-bar{order:2;border-right:0;border-left:1px solid var(--l-bar-line)}
.l2:is(.l2b-side,.l2b-rail,.l2b-right) .l2-links{flex-direction:column;gap:3px;flex:1}
.l2.l2b-rail .l2-bar{padding:8px 6px}.l2.l2b-rail .l2-links :is(a,button){flex-direction:column;gap:3px;justify-content:center;min-height:58px;padding:5px 2px;font-size:12px}.l2.l2b-rail .l2-links span{max-width:100%;white-space:normal;text-align:center;line-height:1.15}
.l2:is(.l2b-side,.l2b-rail,.l2b-right) .topbar{background:#fff;border-color:var(--l-line);--l-bar-ink:#1c2733;--l-bar-line:var(--l-line);--l-bar-soft:#0000000d}
.l2 .l2-slot .ra-branch-chip{display:flex;border:1px solid var(--l-bar-line);border-radius:var(--l-r);min-height:42px;align-items:center;padding:0 8px;background:transparent}.l2 .l2-slot .ra-branch-chip :is(select,.ra-branch-name){color:var(--l-bar-ink);background:transparent;border:0;font-weight:700;width:100%;max-width:none}
.l2.l2b-top .app{padding-top:0}.l2.l2b-top .l2-bar{position:sticky;top:0;z-index:72;background:var(--l-bar);height:54px;padding:0 10px;align-items:stretch;border-bottom:3px solid var(--l-accent)}.l2.l2b-top .l2-links{flex:1;min-width:0}.l2.l2b-top .l2-links :is(a,button){border-radius:0;min-height:100%;padding:0 clamp(9px,1.25vw,17px)}.l2.l2b-top .l2-links svg{display:none}
.l2.l2b-top .topbar{top:54px;--l-top:52px;height:52px;background:var(--l-page);border:0;--l-bar-ink:#1c2733;--l-bar-line:var(--l-line);--l-bar-soft:#0000000d}.l2.l2b-top{--l-top:106px}
.l2 .ra-home-btn{font-weight:700}
.l2 .app:has(#repair-booking) .page{height:auto!important}
.l2s-left .ra-repair-two{grid-template-columns:minmax(280px,1fr) minmax(0,1.6fr)}.l2s-left .ra-repair-two>.card:last-child{order:-1}.l2s-left #repair-booking .rb-content{grid-template-columns:282px minmax(0,1fr)}.l2s-left #repair-booking .rb-summary{order:-1;border-left:0;border-right:1px solid var(--rb-line)}
}
.l2s-top .ra-repair-two{grid-template-columns:minmax(0,1fr)}.l2s-top .ra-repair-two>.card:last-child{order:-1}
.l2.l2b-bottom .l2-bar{display:flex;position:fixed;left:0;right:0;bottom:0;z-index:72;background:var(--l-bar);border-top:1px solid var(--l-bar-line);height:64px}.l2.l2b-bottom .l2-links{flex:1;justify-content:space-around}
.l2.l2b-bottom .l2-links :is(a,button){flex-direction:column;gap:2px;justify-content:center;font-size:12.5px;min-width:64px;flex:1;border-radius:0;padding:0 4px;min-width:0}.l2.l2b-bottom .l2-links a[aria-current]{background:none;color:var(--l-on-text);box-shadow:inset 0 3px 0 var(--l-on)}
.l2.l2b-bottom{--l-foot:64px}.l2.l2b-bottom .page{padding-bottom:110px}
@media(max-width:1180px) and (min-width:801px){.l2.l2b-side,.l2.l2b-right{--l-side:172px}.l2 .topbar{gap:8px;padding:0 12px}.l2-act{padding:0 11px}}
@media(max-width:800px){.l2 .topbar{position:relative;gap:8px}.l2 .ra-lookup-area{flex-basis:100%}.l2 .ra-header-left{flex:1 1 0;min-width:0;overflow:hidden}.l2 .topbar .ra-header-left button{padding-inline:8px}.l2 .topbar .top-actions{gap:6px}.l2 .topbar .ra-header-left .topbar-title{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;white-space:normal;overflow:hidden;font-size:12.5px;letter-spacing:-.02em;line-height:1.15;min-width:0}.l2 .topbar .ra-home-btn{display:none}.l2 .ra-lookup .ra-mobile-label{display:inline-flex;align-items:center;gap:6px}.l2 .ra-branch-chip{max-width:24vw;overflow:hidden}.l2 .ra-branch-chip .ra-branch-name{overflow:hidden;text-overflow:ellipsis}.l2 .top-actions{flex:0 0 auto}.l2-act{display:none}.l2 .page{padding:14px 14px 60px}.l2{--l-top:0px}.l2.l2b-bottom .l2-links :is(a,button):nth-child(n+5):not(:last-child){display:none}}
.l2 .retail-nav{border-color:var(--l-line);border-radius:var(--l-r)}.l2 .retail-nav a{border-radius:var(--l-r)}.l2 .retail-nav a:hover{background:var(--l-soft)}.l2 .retail-nav a[aria-current="page"]{background:var(--l-link);color:#fff}.l2 :is(#repair-booking,.rb-dialog){--rb-blue:var(--l-link)}
@media(min-width:801px){.l2.l2b-right #ra-nav-dialog{margin-left:auto}}
</style>
