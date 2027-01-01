@if(in_array(auth()->user()->ra_role, ['owner', 'manager'], true)
    && auth()->user()->ra_shop_id > 0
    && in_array((string) auth()->user()->ra_shop_id, array_map('trim', explode(',', (string) config('ra_price_page.card_shops'))), true))
<section id="catalogueCards" data-context="{{ $context }}" aria-label="Catalogue filters" hidden>
    <div class="cc-path"></div>
    <p>Catalogue entries only. Check Stock for quantities on hand.</p>
    <dialog aria-labelledby="ccTitle">
        <header><h2 id="ccTitle"></h2><button type="button" class="cc-close">Close</button></header>
        <input type="search" autocomplete="off" placeholder="Quick search" aria-label="Quick search">
        <p role="status"></p>
        <div class="cc-list"></div>
        <button type="button" class="cc-more">Show more</button>
    </dialog>
</section>
<style>
#catalogueCards{margin:14px 0;color:#183650}
#catalogueCards [hidden],.cc-replaced,.cc-filtered{display:none!important}
#catalogueCards :is(.cc-path,.cc-list){display:grid;grid-template-columns:repeat(auto-fit,minmax(min(146px,100%),1fr));gap:9px}
#catalogueCards button{display:block;color:#153654;background:white;border:1px solid #cadae8;border-radius:12px;line-height:1.4;font-family:inherit;font-size:15px;font-weight:600;text-align:left;cursor:pointer;padding:13px;min-height:46px;overflow-wrap:anywhere}
#catalogueCards button:hover,#catalogueCards button[aria-pressed=true]{background:#e4f5f1;border-color:#10715f;color:#105549}
#catalogueCards :focus-visible{outline:3px solid #1566ca;outline-offset:2px}
#catalogueCards small{display:block;font-size:12px;color:#46637d;margin-bottom:4px}
#catalogueCards .cc-path button:after{content:'⌄';float:right;color:#10715f}
#catalogueCards p{color:#496079;font-size:13px;margin:8px 0 12px}
#catalogueCards dialog{margin:auto;width:min(640px,94vw);max-height:85dvh;padding:20px;border:none;border-radius:18px;color:inherit;background:#f5f9fd}
#catalogueCards dialog::backdrop{background:#0c223b80}
#catalogueCards header{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px}
#catalogueCards h2{font-size:20px;margin:0}
#catalogueCards input{width:100%;margin:0;padding:12px;border:1px solid #95afc6;border-radius:10px;font-size:16px;background:white;color:#153654}
#catalogueCards .cc-more{margin:12px auto 0}
</style>
<script defer src="{{ asset('js/ra-catalogue-cards.js') }}?v={{ @filemtime(public_path('js/ra-catalogue-cards.js')) }}"></script>
@endif
