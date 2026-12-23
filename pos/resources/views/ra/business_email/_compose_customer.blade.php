<style>
.ec-pick{display:inline-flex;border:1px solid #c9d8e8;border-radius:10px;overflow:hidden}.ec-pick button{border:0;background:#fff;padding:9px 16px;font:inherit;font-weight:600;color:#35506d;cursor:pointer;min-height:40px}
.ec-pick button[aria-pressed=true]{background:#1668c0;color:#fff}.ec-pick button:focus-visible,.ec-list button:focus-visible,.linkish:focus-visible{outline:3px solid #7fb4ec;outline-offset:-3px}
.ec-list{list-style:none;margin:6px 0 0;padding:0;border:1px solid #dbe5f0;border-radius:10px;max-height:264px;overflow:auto;background:#fff}.ec-list:empty{display:none}
.ec-list button{display:block;width:100%;text-align:left;border:0;border-bottom:1px solid #edf2f7;background:#fff;padding:9px 12px;font:inherit;cursor:pointer}.ec-list button:hover{background:#f1f7fd}
.ec-list small,.ec-chosen small{display:block;color:#5b7088}.ec-list p{margin:0;padding:12px;color:#5b7088}
.ec-chosen{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between;border:1px solid #b9d5f2;background:#f1f7fd;border-radius:10px;padding:10px 12px}
.linkish{border:0;background:none;padding:0;font:inherit;color:#1668c0;text-decoration:underline;cursor:pointer}
.ec-tools{display:flex;flex-wrap:wrap;gap:6px;align-items:center;padding:8px;border:1px solid #dbe5f0;border-bottom:0;border-radius:10px 10px 0 0;background:#f8fafc}
.ec-tools button:not(.linkish){min-width:38px;min-height:36px;border:1px solid #c9d8e8;border-radius:8px;background:#fff;font:inherit;cursor:pointer}
#ec-frame{display:block;width:100%;min-height:420px;border:1px solid #dbe5f0;border-radius:0 0 10px 10px;background:#eef2f7}
#ec-left{margin:8px 0 0;padding:9px 12px;border-radius:10px;background:#fff6d6;color:#5c4400}#ec-form [hidden]{display:none!important}
</style>
<div><label id="ec-who">Send to</label>
<div class="ec-pick" role="group" aria-labelledby="ec-who"><button type="button" data-ec-mode="customer" aria-pressed="false">Choose a customer</button><button type="button" data-ec-mode="typed" aria-pressed="true">Type an email</button></div></div>
<div id="ec-customer" hidden>
<div id="ec-find"><label for="ec-search">Find a customer{{ in_array(auth()->user()->ra_role, ['owner','manager'], true) ? ' or supplier' : '' }}</label><input id="ec-search" type="search" autocomplete="off" placeholder="Name, phone or email"><ul class="ec-list" id="ec-results" aria-live="polite"></ul></div>
<div id="ec-picked" hidden><div class="ec-chosen"><span><b id="ec-name"></b><small id="ec-contact"></small></span><button type="button" class="btn light small" id="ec-change">Change</button></div>
<div id="ec-about" style="margin-top:10px"><label for="ec-record">What is this email about?</label><select id="ec-record"></select></div></div>
</div>
