{{-- Where the shop's layout puts the menu and the summary side. Phones keep the usual Menu button. --}}
<style>
@media(min-width:801px){
.ra-nav-top .app{flex-direction:column}.ra-nav-top .work,.ra-nav-bottom .work{width:100%}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar{width:100%;height:auto;max-height:none;overflow:visible;padding:7px clamp(14px,2vw,30px);border-right:0;z-index:60}
.ra-nav-top .sidebar{position:sticky;top:0;border-bottom:1px solid var(--stroke)}
.ra-nav-bottom .sidebar{position:fixed;left:0;right:0;bottom:0;top:auto;border-top:1px solid var(--stroke);box-shadow:0 -6px 20px rgba(15,23,42,.07)}
.ra-nav-bottom .page{padding-bottom:150px}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar>#ra-navigation{display:flex;align-items:center;gap:14px}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar .brand{padding:0;font-size:0;gap:0;flex:none}:is(.ra-nav-top,.ra-nav-bottom) .sidebar .brand .brand-mark{font-size:16px}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar #ra-workspace-pages{flex:1;min-width:0;order:1;display:flex;align-items:center;gap:8px;position:relative}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar #raMenuList{display:flex;flex-wrap:wrap;gap:3px;flex:1;min-width:0}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar .nav-link{margin:0;padding:8px 11px;gap:7px;font-size:13.5px;white-space:nowrap}
.ra-nav-bottom .sidebar .nav-link{flex-direction:column;gap:1px;font-size:12px;padding:6px 12px}.ra-nav-bottom .sidebar #raMenuList{justify-content:center}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar :is(.ra-pin,.nav-bottom,.ra-invite-nav){display:none!important}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar .nav-label{order:2;margin:0;font-size:0;letter-spacing:0}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar .ra-nav-search{order:2;margin:0;width:150px;flex:none;position:relative}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar .ra-nav-search label{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar .ra-find-panel{position:absolute;right:0;z-index:70;width:320px;max-height:60vh;overflow:auto;background:#fff;border:1px solid var(--stroke);border-radius:12px;box-shadow:0 12px 30px #10264126;padding:8px}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar .ra-find-panel:has(>[role=status]:empty){display:none}
.ra-nav-top .sidebar .ra-find-panel{top:calc(100% + 6px)}.ra-nav-bottom .sidebar .ra-find-panel{bottom:calc(100% + 6px)}
:is(.ra-nav-top,.ra-nav-bottom) .sidebar :is(.ra-nav-group,.ra-menu-edit-panel){position:absolute;right:0;z-index:5;width:300px;max-height:60vh;overflow:auto;background:#fff;border:1px solid var(--stroke);border-radius:12px;box-shadow:0 12px 30px #10264126;padding:8px}
.ra-nav-top .sidebar :is(.ra-nav-group,.ra-menu-edit-panel){top:calc(100% + 6px)}.ra-nav-bottom .sidebar :is(.ra-nav-group,.ra-menu-edit-panel){bottom:calc(100% + 6px)}
.ra-nav-bottom :is(.ck-basket){max-height:calc(100vh - 180px)}.ra-nav-bottom .ck-bar{bottom:70px}
.ra-nav-home .sidebar{display:none}
.ra-sum-left .ra-repair-two{grid-template-columns:minmax(280px,1fr) minmax(0,1.6fr)}.ra-sum-left .ra-repair-two>.card:last-child{order:-1}
.ra-sum-left #repair-booking .rb-content{grid-template-columns:282px minmax(0,1fr)}.ra-sum-left #repair-booking .rb-summary{order:-1;border-left:0;border-right:1px solid var(--rb-line)}
}
.ra-home-btn{display:inline-flex;align-items:center;gap:6px;min-height:40px;border:1px solid var(--stroke);border-radius:9px;padding:6px 12px;background:#eaf4ff;color:#1567bd;font-weight:700;flex:none}
@media(max-width:800px){.ra-home-btn{display:none}}
@media(min-width:801px) and (min-height:651px){
:is(.ra-nav-top,.ra-nav-bottom) .app:has(#repair-booking){min-height:100dvh}.ra-nav-bottom .app:has(#repair-booking){padding-bottom:78px}
:is(.ra-nav-top,.ra-nav-bottom) .work:has(#repair-booking){min-height:0;height:auto;flex:1 0 auto;display:flex;flex-direction:column}
:is(.ra-nav-top,.ra-nav-bottom) .page:has(#repair-booking){height:auto!important;flex:1 0 auto;min-height:0!important;padding-bottom:16px!important}
}
</style>
