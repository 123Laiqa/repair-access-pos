@extends('ra.layout')
@section('title','Book a repair')
@section('content')
@php
    $bookingPreferences = array_merge(['default_branch_id'=>null,'show_technician'=>true,'show_imei'=>true,'show_notes'=>true], $preferences ?? []);
    $preferredBranch = $bookingPreferences['default_branch_id'];
    $defaultBranch = $branches->contains('id', (int) request('branch')) ? (int) request('branch') : ($preferredBranch && $branches->contains('id', (int) $preferredBranch) ? $preferredBranch : optional($branches->first())->id);
    $chosenBranch = (string) old('branch_id', $defaultBranch);
    $bookingInitialMode = (string) old('fulfilment_mode', '');
    $bookingInitialTechnician = (string) old('assigned_to', '');
    $bookingTechnicians = collect($technicians ?? [])->map(fn ($t) => ['id'=>$t->id,'name'=>$t->name,'branch_ids'=>$t->branch_ids ?? []])->values();
@endphp
<style>
    .page:has(#repair-booking){height:calc(100vh - 76px);height:calc(100dvh - 76px);padding:20px clamp(18px,2.1vw,30px);display:flex;flex-direction:column;gap:12px;overflow:hidden}
    .page:has(#repair-booking)>.notice{flex:none;max-height:88px;overflow:auto;margin:0}.page:has(#repair-booking)>.notice.error{display:none}
    #repair-booking{--rb-blue:#246ee9;--rb-navy:#163553;--rb-muted:#697d94;--rb-line:#e1e9f2;display:flex;flex:1;min-height:0;flex-direction:column;gap:16px;color:var(--rb-navy)}
    #repair-booking [hidden],.rb-dialog [hidden]{display:none!important}
    #repair-booking button,#repair-booking input,#repair-booking select,#repair-booking textarea,.rb-dialog button,.rb-dialog input,.rb-dialog select{font:inherit}
    #repair-booking button,.rb-dialog button{touch-action:manipulation}
    #repair-booking :focus-visible,.rb-dialog :focus-visible{outline:3px solid #8dbbff;outline-offset:3px}
    #repair-booking .rb-header{display:flex;align-items:center;justify-content:space-between;gap:16px;flex:none;min-height:37px}
    #repair-booking h1{font-size:25px;font-weight:780;letter-spacing:-.8px;line-height:1.2;margin:0 0 5px}
    #repair-booking .rb-subtitle{font-size:13px;color:var(--rb-muted);margin:0}
    #repair-booking .rb-header-link{font-size:12px;font-weight:700;color:#32669d;display:inline-flex;align-items:center;gap:7px;white-space:nowrap;padding:8px 12px;border:1px solid #dce7f3;border-radius:10px;background:#fff}
    #repair-booking .rb-workspace{border:1px solid var(--rb-line);border-radius:20px;background:#fff;box-shadow:0 10px 38px #1c45710b;display:flex;flex-direction:column;flex:1;min-height:0;overflow:hidden;margin:0}
    #repair-booking .rb-progress{list-style:none;padding:14px 24px;margin:0;display:flex;align-items:center;gap:8px;border-bottom:1px solid var(--rb-line);flex:none;background:linear-gradient(110deg,#fff,#f8fbff)}
    #repair-booking .rb-progress li{flex:1;position:relative;min-width:0}
    #repair-booking .rb-progress li:not(:last-child)::after{content:'';height:1px;background:#dfe7f2;position:absolute;left:66%;right:6px;top:50%}
    #repair-booking .rb-step-tab{background:none;border:0;color:#8391a4;padding:0;display:flex;gap:9px;align-items:center;font-size:13px;font-weight:700;white-space:nowrap}
    #repair-booking .rb-step-number{height:29px;width:29px;display:grid;place-items:center;border:1px solid #dce5f0;border-radius:10px;background:#fff;font-size:12px;font-weight:800;flex:none}
    #repair-booking .rb-step-tab[aria-current=step]{color:#1c5fd1}
    #repair-booking .rb-step-tab[aria-current=step] .rb-step-number{background:var(--rb-blue);border-color:var(--rb-blue);color:#fff;box-shadow:0 3px 8px #246ee92b}
    #repair-booking .rb-step-tab.is-complete{color:#436785}
    #repair-booking .rb-step-tab.is-complete .rb-step-number{background:#e9f3ff;border-color:#d8e8fc;color:#246ee9}
    #repair-booking .rb-content{display:grid;grid-template-columns:minmax(0,1fr) 282px;flex:1;min-height:0}
    #repair-booking .rb-stage{min-height:0;min-width:0;overflow:auto;overscroll-behavior:contain;padding:22px 24px;scrollbar-width:thin;scrollbar-color:#cbd9ea transparent}
    #repair-booking .rb-step{display:flex;flex-direction:column;gap:17px;min-height:0}
    #repair-booking .rb-step-search{height:100%}
    #repair-booking .rb-step-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex:none}
    #repair-booking h2{font-size:18px;font-weight:750;line-height:1.3;margin:0 0 4px;letter-spacing:-.45px}
    #repair-booking .rb-step-description{font-size:12px;color:var(--rb-muted);margin:0;line-height:1.45}
    #repair-booking .rb-search-wrap{position:relative;flex:none;width:100%;max-width:500px}
    #repair-booking .rb-device-context{margin:0;color:#5f7a97;font-size:12px;font-weight:650;flex:none}
    #repair-booking .rb-search-wrap>svg{position:absolute;left:13px;top:13px;color:#7890aa;pointer-events:none}
    #repair-booking #repair-search{padding:10px 42px 10px 40px;min-height:44px;height:44px;background:#fafcff;border:1px solid #d1dfed;border-radius:11px;font-size:13px;box-shadow:0 2px 3px #142c4602}
    #repair-booking #repair-search::-webkit-search-cancel-button{display:none}
    #repair-booking .rb-icon-button{border:0;background:transparent;padding:0;width:30px;height:30px;min-height:30px;display:grid;place-items:center;color:#7b8da2;border-radius:8px;flex:none}
    #repair-booking .rb-icon-button:hover{background:#e9eff8;color:#254e7d}
    #repair-booking .rb-clear{position:absolute;right:7px;top:7px}
    #repair-booking .rb-results{display:flex;flex-direction:column;gap:7px;flex:1;min-height:100px;overflow:auto;overscroll-behavior:contain;scrollbar-width:thin;padding:2px 3px 2px 1px}
    #repair-booking .rb-result{display:flex;align-items:center;gap:12px;text-align:left;width:100%;border:1px solid #e2eaf4;border-radius:11px;background:#fff;padding:11px 12px;color:var(--rb-navy);flex:none;min-height:64px;transition:border-color .15s,background .15s}
    #repair-booking .rb-result:hover{background:#f3f7ff;border-color:#a8c7fb}
    #repair-booking .rb-result.is-added{background:#f3f7fc;color:#73879d;border-color:#e6edf6;cursor:default}
    #repair-booking .rb-result-info{min-width:0;flex:1}
    #repair-booking .rb-result-name{display:block;font-size:13px;font-weight:750;line-height:1.35;overflow-wrap:anywhere}
    #repair-booking .rb-result-model{display:block;font-size:11px;color:#71849a;margin-top:3px;line-height:1.35}
    #repair-booking .rb-result-price{font-size:13px;font-weight:800;color:#325f98;white-space:nowrap}
    #repair-booking .rb-result-add{height:27px;min-width:27px;padding:0 6px;border-radius:8px;display:grid;place-items:center;background:#edf3ff;color:var(--rb-blue);font-size:19px;line-height:1}
    #repair-booking .rb-result.is-added .rb-result-add{font-size:10px;font-weight:800;background:#e8eff8;color:#6081a4}
    #repair-booking .rb-empty-search{margin:auto;text-align:center;padding:20px 12px;max-width:310px}
    #repair-booking .rb-empty-icon{width:52px;height:52px;margin:0 auto 12px;border:1px solid #e2eafa;border-radius:17px;display:grid;place-items:center;color:#5d8ccd;background:linear-gradient(145deg,#f4f8ff,#eaf2ff)}
    #repair-booking .rb-empty-search strong{display:block;font-size:14px;font-weight:700;margin-bottom:4px}
    #repair-booking .rb-empty-search p{font-size:12px;color:#7b8da3;margin:0;line-height:1.6}
    #repair-booking .rb-search-bottom{border-top:1px solid #edf1f7;padding-top:12px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex:none}
    #repair-booking .rb-add-repair{font-size:12px;font-weight:750;color:#2a69c5;background:#f0f5ff;border:1px solid #e0eafb;padding:7px 10px;border-radius:8px;display:inline-flex;gap:6px;align-items:center;min-height:34px}
    #repair-booking .rb-device-hint{font-size:11px;color:#8291a4}
    #repair-booking .rb-summary{background:linear-gradient(155deg,#f6f9ff,#f1f6fd);border-left:1px solid var(--rb-line);padding:22px 19px 18px;display:flex;flex-direction:column;min-height:0;min-width:0}
    #repair-booking .rb-summary-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;flex:none}
    #repair-booking .rb-summary-heading h3{font-size:13px;font-weight:750;margin:0;display:flex;align-items:center;gap:8px}
    #repair-booking .rb-count{background:#e4edfc;color:#3065ac;font-size:10px;font-weight:800;min-width:22px;height:22px;padding:0 6px;border-radius:7px;display:inline-grid;place-items:center}
    #repair-booking .rb-summary-toggle{display:none}
    #repair-booking .rb-summary-content{display:flex;flex-direction:column;flex:1;min-height:0}
    #repair-booking .rb-device{font-size:12px;font-weight:700;line-height:1.4;margin:16px 0 10px;display:flex;align-items:center;gap:7px;color:#496580;flex:none}
    #repair-booking .rb-device svg{flex:none;color:#7599c4}#repair-booking .rb-device span{overflow-wrap:anywhere}
    #repair-booking .rb-selected{list-style:none;display:flex;flex-direction:column;gap:8px;margin:0;padding:0 2px 4px 0;overflow:auto;overscroll-behavior:contain;min-height:0;flex:1;scrollbar-width:thin}
    #repair-booking .rb-selected-item{display:flex;align-items:flex-start;gap:6px;padding:11px 9px 11px 11px;border:1px solid #e1e9f4;background:#fff;border-radius:11px;box-shadow:0 2px 5px #193b6103;flex:none}
    #repair-booking .rb-selected-info{flex:1;min-width:0}
    #repair-booking .rb-selected-name{font-size:12px;font-weight:700;line-height:1.4;overflow-wrap:anywhere;display:block}
    #repair-booking .rb-selected-price{font-size:12px;color:#5c7799;display:block;margin-top:4px;font-weight:600}
    #repair-booking .rb-selected-item .rb-icon-button{margin:-4px -3px 0 0;width:26px;height:26px;min-height:26px}
    #repair-booking .rb-selected-item .rb-icon-button:hover{background:#fff0ef;color:#bc5250}
    #repair-booking .rb-summary-empty{flex:1;display:flex;flex-direction:column;justify-content:center;align-items:center;text-align:center;padding:15px 8px;min-height:100px;color:#8b9cb1;font-size:12px;line-height:1.6}
    #repair-booking .rb-summary-empty svg{margin-bottom:10px;color:#a8bdd8}
    #repair-booking .rb-summary-bottom{border-top:1px solid #dfe7f1;margin-top:14px;padding-top:13px;flex:none}
    #repair-booking .rb-summary-line{display:flex;justify-content:space-between;gap:10px;font-size:11px;color:#72869e;margin:0 0 6px}
    #repair-booking .rb-summary-line strong{color:#4e6989;font-weight:600;white-space:nowrap}
    #repair-booking .rb-summary-total{display:flex;justify-content:space-between;gap:10px;align-items:baseline;margin-top:10px;color:#26496f;font-size:12px;font-weight:700}
    #repair-booking .rb-summary-total strong{font-size:23px;font-weight:800;letter-spacing:-.6px;white-space:nowrap}
    #repair-booking .rb-summary-note{font-size:10px;color:#8798ad;margin:5px 0 0}
    #repair-booking .rb-footer{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 24px;background:#fff;border-top:1px solid var(--rb-line);flex:none}
    #repair-booking .rb-footer-total{display:flex;align-items:baseline;gap:10px}
    #repair-booking .rb-footer-total>span{font-size:11px;color:#7b8b9f}
    #repair-booking .rb-footer-total strong{font-size:18px;font-weight:800;letter-spacing:-.4px;white-space:nowrap}
    #repair-booking .rb-footer-actions{display:flex;gap:9px;align-items:center}
    #repair-booking .rb-button,.rb-dialog .rb-button{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:1px solid var(--rb-blue,#246ee9);border-radius:10px;background:var(--rb-blue,#246ee9);color:#fff;font-size:13px;font-weight:750;min-height:41px;padding:9px 17px;white-space:nowrap;box-shadow:0 3px 7px #246ee918}
    #repair-booking .rb-button:hover,.rb-dialog .rb-button:hover{background:#1c61d5}
    #repair-booking .rb-button-secondary,.rb-dialog .rb-button-secondary{background:#fff;border-color:#dee7f1;color:#526b87;box-shadow:none}
    #repair-booking .rb-button-secondary:hover,.rb-dialog .rb-button-secondary:hover{background:#f5f8fc}
    #repair-booking button:disabled,.rb-dialog button:disabled{cursor:not-allowed}
    #repair-booking .rb-button:disabled,.rb-dialog .rb-button:disabled{opacity:.48;box-shadow:none}
    #repair-booking .rb-field{min-width:0}
    #repair-booking .rb-field label,.rb-dialog label{font-size:11px;font-weight:750;color:#4e6780;margin:0 0 5px}
    #repair-booking .rb-field label span{font-weight:500;color:#8896a7;font-size:10px}
    #repair-booking .rb-field input,#repair-booking .rb-field select,#repair-booking .rb-field textarea,.rb-dialog input,.rb-dialog select{min-height:39px;height:39px;padding:8px 10px;border:1px solid #d5e1ed;border-radius:9px;background:#fff;color:#25415f;font-size:12px;width:100%}
    #repair-booking .rb-field textarea{height:66px;resize:vertical}
    #repair-booking input::placeholder,.rb-dialog input::placeholder{color:#9aaabd}
    #repair-booking input[aria-invalid=true],#repair-booking select[aria-invalid=true],#repair-booking textarea[aria-invalid=true]{border-color:#cf7777;background:#fffafa}
    #repair-booking .rb-field-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    #repair-booking .rb-field-full{grid-column:1/-1}
    #repair-booking .rb-branch-fieldset{margin:0;padding:0;border:0;min-width:0}
    #repair-booking .rb-branch-fieldset legend{font-size:11px;font-weight:750;color:#4e6780;margin-bottom:7px;padding:0}
    #repair-booking .rb-branches{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;max-height:166px;overflow:auto;padding:2px;scrollbar-width:thin}
    #repair-booking .rb-branch{display:block;position:relative;margin:0;cursor:pointer;min-width:0}
    #repair-booking .rb-branch input{position:absolute;opacity:0;width:1px;height:1px;min-height:0;padding:0;border:0}
    #repair-booking .rb-branch-tile{min-height:69px;padding:10px 11px;border:1px solid #dce6f1;border-radius:11px;background:#fff;display:flex;align-items:center;gap:9px;position:relative;transition:background .15s,border-color .15s}
    #repair-booking .rb-branch-tile>svg{color:#91a6bf;flex:none}
    #repair-booking .rb-branch-name{font-size:12px;font-weight:700;overflow-wrap:anywhere;flex:1;color:#5c728d}
    #repair-booking .rb-branch-check{width:15px;height:15px;border:1.5px solid #d4e0ee;border-radius:50%;flex:none;display:grid;place-items:center;color:transparent}
    #repair-booking .rb-branch input:checked+.rb-branch-tile{background:#f0f6ff;border-color:#80acef;box-shadow:inset 0 0 0 .5px #80acef}
    #repair-booking .rb-branch input:checked+.rb-branch-tile .rb-branch-name,#repair-booking .rb-branch input:checked+.rb-branch-tile>svg{color:#2a66bc}
    #repair-booking .rb-branch input:checked+.rb-branch-tile .rb-branch-check{border-color:var(--rb-blue);background:var(--rb-blue);color:#fff}
    #repair-booking .rb-branch input:focus-visible+.rb-branch-tile{outline:3px solid #8dbbff;outline-offset:2px}
    #repair-booking .rb-mail-options{display:flex;flex-direction:column;gap:7px}
    #repair-booking .rb-check{display:flex;align-items:center;gap:8px;font-size:11px;font-weight:500;color:#61758d;margin:0;cursor:pointer;line-height:1.4}
    #repair-booking .rb-check input{width:14px;height:14px;min-height:14px;padding:0;accent-color:#246ee9;border-radius:4px;flex:none;margin:0}
    #repair-booking .rb-detail-step{gap:14px}
    #repair-booking .rb-review-context{display:grid;grid-template-columns:1fr 1fr;gap:10px;padding:11px 13px;background:#f7faff;border:1px solid #e6edf6;border-radius:11px}
    #repair-booking .rb-review-context span{display:block;font-size:10px;color:#8b9aae;margin-bottom:2px}
    #repair-booking .rb-review-context strong{font-size:12px;font-weight:700;line-height:1.4;display:block;overflow-wrap:anywhere}
    #repair-booking .rb-review-context button{background:none;border:0;padding:0;color:#5482bd;font-size:10px;font-weight:650;margin-top:3px}
    #repair-booking .rb-price-label{display:flex;justify-content:space-between;gap:10px;font-size:11px;font-weight:750;color:#536c86;margin-bottom:7px}
    #repair-booking .rb-confirm-options{display:grid;gap:12px;align-items:start}
    #repair-booking .rb-price-lines{display:grid;gap:0}
    #repair-booking .rb-price-row{display:flex;align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid #edf1f7}
    #repair-booking .rb-price-row:first-child{padding-top:0}#repair-booking .rb-price-row:last-child{border-bottom:0;padding-bottom:0}
    #repair-booking .rb-price-name{flex:1;min-width:0;display:block;font-size:12px;font-weight:650;line-height:1.4;color:#536c87;margin:0;overflow-wrap:anywhere}
    #repair-booking .rb-money-input{position:relative;flex:none;width:105px}
    #repair-booking .rb-money-input>span{position:absolute;top:9px;left:11px;color:#8a9bb0;font-size:12px;pointer-events:none}
    #repair-booking .rb-money-input input{height:35px;min-height:35px;padding:7px 9px 7px 25px;font-size:12px;text-align:right;border-radius:8px}
    #repair-booking .rb-method-label{display:flex;align-items:center;justify-content:space-between;gap:10px}
    #repair-booking .rb-method-label a{font-size:10px;color:#7f98b6;margin-bottom:5px}
    #repair-booking .rb-method-error{font-size:11px;color:#b25050;margin:5px 0 0}
    #repair-booking .rb-extras{border:1px solid #e2eaf3;border-radius:10px;background:#fcfdff}
    #repair-booking .rb-extras summary{display:flex;align-items:center;gap:7px;list-style:none;padding:10px 12px;cursor:pointer;font-size:11px;font-weight:650;color:#70859e}
    #repair-booking .rb-extras summary::-webkit-details-marker{display:none}
    #repair-booking .rb-extras summary::before{content:'+';font-size:15px;line-height:1;color:#7b96b8}
    #repair-booking .rb-extras[open] summary::before{content:'−'}
    #repair-booking .rb-extras summary span{margin-left:auto;font-size:10px;font-weight:400;color:#9aa8ba}
    #repair-booking .rb-extras .rb-field-grid{padding:2px 12px 12px}
    #repair-booking .rb-extras-footer{margin:0 12px 10px;font-size:10px}
    #repair-booking .rb-setup-notice{padding:12px 14px;border-radius:11px;background:#f6faff;border:1px solid #d1dfed;color:#213c59;font-size:13px;line-height:1.5;margin:0 0 14px}#repair-booking .rb-setup-notice p{margin:4px 0 0}#repair-booking .rb-setup-notice a{color:#2583eb;font-weight:600}
    #repair-booking .rb-alert{padding:10px 12px;border-radius:10px;background:#fff6f4;border:1px solid #f1d6d0;color:#a14b3f;font-size:12px;line-height:1.5;margin:0 0 14px}
    #repair-booking .rb-alert ul{margin:0;padding-left:16px}#repair-booking .rb-inline-alert{margin:0;flex:none}
    #repair-booking .rb-matches{border:1px solid #dfebf8;background:#f7faff;border-radius:10px;padding:10px}
    #repair-booking .rb-matches>p{font-size:11px;color:#637d9b;margin:0 0 7px}
    #repair-booking .rb-match-list{display:grid;gap:7px;max-height:170px;overflow:auto;scrollbar-width:thin}
    #repair-booking .rb-match{display:flex;gap:8px;align-items:center;justify-content:space-between;text-align:left;background:#fff;border:1px solid #dce7f4;border-radius:8px;padding:9px 10px;font-size:11px;color:#526d8a}
    #repair-booking .rb-match strong{display:block;color:#345d88;font-size:12px}
    #repair-booking .rb-match small{display:block;font-size:10px;color:#8a9bb0;margin-top:3px;overflow-wrap:anywhere}
    #repair-booking .rb-match.is-selected{border-color:#89b3ee;background:#edf5ff}
    #repair-booking .rb-match>span:last-child{font-weight:700;color:#2f70c7;font-size:10px;flex:none}
    #repair-booking .rb-sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
    .rb-dialog{--rb-blue:#246ee9;width:min(510px,calc(100vw - 28px));max-height:calc(100dvh - 40px);padding:23px;border:1px solid #e0e9f4;border-radius:18px;color:#214463;background:#fff;box-shadow:0 25px 80px #12335626;overflow:auto}
    .rb-dialog::backdrop{background:#18365259;backdrop-filter:blur(3px)}
    .rb-dialog .rb-dialog-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:15px;margin-bottom:18px}
    .rb-dialog h2{font-size:19px;margin:0 0 4px}.rb-dialog .rb-dialog-heading p{font-size:12px;color:#8090a5;margin:0}
    .rb-dialog .rb-dialog-close{border:0;background:#f1f5fa;color:#7389a3;border-radius:9px;width:29px;height:29px;padding:0;font-size:21px;line-height:1;flex:none}
    .rb-dialog .rb-add-grid{display:grid;grid-template-columns:1fr 1fr;gap:13px}.rb-dialog .rb-add-full{grid-column:1/-1}
    .rb-dialog .rb-add-actions{display:flex;gap:9px;justify-content:flex-end;margin-top:20px}.rb-dialog .rb-add-error{font-size:12px;line-height:1.5;color:#a9534b;margin:12px 0 0}
    @media(min-width:661px){#repair-booking .rb-workspace{max-height:586px}}
    @media(min-width:1600px){#repair-booking .rb-content{grid-template-columns:minmax(0,1fr) 315px}#repair-booking .rb-stage{padding:25px 30px}}
    @media(max-width:1080px){#repair-booking .rb-content{grid-template-columns:minmax(0,1fr) 245px}#repair-booking .rb-stage{padding:18px}#repair-booking .rb-summary{padding:19px 15px}#repair-booking .rb-branch-tile{padding:9px 8px;gap:6px}#repair-booking .rb-branch-tile>svg{display:none}#repair-booking .rb-progress li:not(:last-child)::after{left:75%}}
    @media(max-width:800px){.page:has(#repair-booking){height:calc(100vh - 66px);height:calc(100dvh - 66px);padding:16px}#repair-booking{gap:12px}#repair-booking .rb-content{grid-template-columns:minmax(0,1fr) 255px}}
    @media(max-width:660px){
        .page:has(#repair-booking){padding:12px 11px}#repair-booking{gap:10px}#repair-booking .rb-header{min-height:45px;gap:8px}
        #repair-booking h1{font-size:21px;margin-bottom:3px}#repair-booking .rb-subtitle{font-size:11px}
        #repair-booking .rb-header-link{font-size:10px;padding:7px 9px;gap:4px}#repair-booking .rb-header-link svg{width:12px}
        #repair-booking .rb-workspace{border-radius:15px}#repair-booking .rb-progress{padding:12px 14px;gap:5px}
        #repair-booking .rb-step-tab{font-size:11px;gap:6px}#repair-booking .rb-step-number{width:24px;height:24px;border-radius:8px;font-size:10px}
        #repair-booking .rb-progress li:not(:last-child)::after{display:none}
        #repair-booking .rb-content{display:flex;flex-direction:column}#repair-booking .rb-stage{padding:17px 15px;flex:1}#repair-booking .rb-search-wrap{max-width:none}
        #repair-booking .rb-step{gap:14px}#repair-booking h2{font-size:17px}#repair-booking .rb-step-description{font-size:11px}
        #repair-booking .rb-summary{order:-1;flex:none;padding:10px 15px;border-left:0;border-bottom:1px solid var(--rb-line);max-height:45%;overflow:hidden}
        #repair-booking .rb-summary-heading h3{font-size:11px}#repair-booking .rb-count{font-size:9px;height:19px;min-width:19px;border-radius:6px}
        #repair-booking .rb-summary-toggle{display:inline-flex;border:0;background:transparent;gap:5px;align-items:center;font-size:11px;font-weight:750;color:#4c729f;padding:0}
        #repair-booking .rb-summary-toggle svg{transition:transform .15s}#repair-booking .rb-summary-toggle[aria-expanded=true] svg{transform:rotate(180deg)}
        #repair-booking .rb-summary-content{display:none}#repair-booking .rb-summary.is-open .rb-summary-content{display:flex;overflow:auto;flex:1;padding-top:10px}
        #repair-booking .rb-summary.is-open .rb-device{margin:0 0 8px;font-size:11px}#repair-booking .rb-selected{flex:none;overflow:visible;gap:6px;padding:0}
        #repair-booking .rb-selected-item{padding:8px 9px}#repair-booking .rb-selected-name,#repair-booking .rb-selected-price{font-size:11px}
        #repair-booking .rb-selected-info{display:flex;gap:8px;justify-content:space-between;align-items:center}#repair-booking .rb-selected-price{margin:0;white-space:nowrap}
        #repair-booking .rb-summary-empty{padding:8px;min-height:0;font-size:11px}#repair-booking .rb-summary-empty svg{display:none}
        #repair-booking .rb-summary-bottom{margin-top:10px;padding-top:9px}#repair-booking .rb-summary-total,#repair-booking .rb-summary-note{display:none}
        #repair-booking .rb-summary-line:last-of-type{margin-bottom:0}
        #repair-booking .rb-footer{padding:12px 14px;gap:8px}#repair-booking .rb-footer-total{display:block}
        #repair-booking .rb-footer-total>span{display:block;font-size:10px;line-height:1.3}#repair-booking .rb-footer-total strong{font-size:17px}
        #repair-booking .rb-footer-actions{gap:6px}#repair-booking .rb-button{font-size:12px;padding:9px 12px;min-height:42px}
        #repair-booking .rb-button svg{width:14px}#repair-booking .rb-branches{gap:6px}
        #repair-booking .rb-branch-tile{min-height:60px;padding:9px 8px;gap:5px}#repair-booking .rb-branch-name{font-size:11px}#repair-booking .rb-branch-check{width:13px;height:13px}
        #repair-booking .rb-field-grid{gap:10px}#repair-booking .rb-mail-options{gap:8px}
        #repair-booking .rb-field input,#repair-booking .rb-field select,#repair-booking .rb-field textarea,#repair-booking #repair-search,.rb-dialog input,.rb-dialog select{font-size:16px}
        #repair-booking .rb-result{padding:10px;gap:8px;min-height:61px}#repair-booking .rb-result-name{font-size:12px}
        #repair-booking .rb-result-model{font-size:10px}#repair-booking .rb-result-price{font-size:12px}
        #repair-booking .rb-device-hint{font-size:10px;text-align:right;max-width:115px}#repair-booking .rb-empty-search{padding:12px 8px}
        #repair-booking .rb-empty-icon{width:44px;height:44px;border-radius:14px;margin-bottom:8px}
        #repair-booking .rb-empty-search strong{font-size:12px}#repair-booking .rb-empty-search p{font-size:11px}
    }
    @media(max-height:800px) and (min-width:661px){.page:has(#repair-booking){padding-top:13px;padding-bottom:13px}#repair-booking{gap:11px}#repair-booking .rb-progress{padding-top:11px;padding-bottom:11px}#repair-booking .rb-stage{padding-top:16px;padding-bottom:16px}#repair-booking .rb-footer{padding-top:11px;padding-bottom:11px}#repair-booking .rb-step{gap:12px}#repair-booking .rb-branch-tile{min-height:56px}}
    @media(prefers-reduced-motion:reduce){#repair-booking *,#repair-booking *::before{transition:none!important;scroll-behavior:auto!important}}
    #repair-booking .rb-selection-bar{display:flex;flex-wrap:wrap;align-items:center;gap:6px;padding:3px 5px;border:1px solid #d1dfed;border-radius:11px;background:#fafcff}
    #repair-booking .rb-selection-bar:focus-within{border-color:#76a6ee}
    #repair-booking .rb-selection-bar .rb-search-wrap{flex:1 1 210px;max-width:none}
    #repair-booking .rb-selection-bar #repair-search{width:100%;height:36px;min-height:36px;border:0;background:transparent;box-shadow:none}
    #repair-booking .rb-selection-bar .rb-search-wrap>svg{top:9px}
    #repair-booking .rb-selection-bar .rb-clear{top:3px}
    #repair-booking .rb-inline-selected{display:contents}
    #repair-booking .rb-chip{display:inline-flex;align-items:center;max-width:100%;min-width:0;gap:6px;border:1px solid #d5e5fc;border-radius:8px;padding:2px 3px 2px 8px;background:#eaf2ff;color:#285583;font-size:12px;font-weight:650}
    #repair-booking .rb-chip-label{min-width:0;white-space:normal;overflow-wrap:anywhere;line-height:1.4}
    #repair-booking .rb-chip button{width:25px;height:25px;min-height:25px;font-size:17px}
    #repair-booking .rb-customer-lookup{display:grid;gap:7px}
    #repair-booking .rb-technicians{display:flex;flex-wrap:wrap;gap:7px}
    #repair-booking .rb-technician{border:1px solid #dce6f1;border-radius:9px;background:#fff;color:#4e6780;padding:8px 10px;font-size:12px;font-weight:650;overflow-wrap:anywhere}
    #repair-booking .rb-technician[aria-pressed=true]{border-color:#80acef;background:#edf5ff;color:#245eac}
    #repair-booking .rb-step-search{height:auto}
    #repair-booking .rb-results{flex:none;min-height:0;max-height:min(280px,33dvh)}
    #repair-booking .rb-summary-heading strong{font-size:13px;display:flex;align-items:center;gap:8px}
    @media(min-width:661px){
        .page:has(#repair-booking){height:auto;min-height:calc(100dvh - 76px);overflow:visible}
        #repair-booking .rb-workspace{max-height:none}
        #repair-booking .rb-content{grid-template-columns:minmax(0,1fr) clamp(270px,38%,470px);align-items:stretch}
        #repair-booking .rb-stage,#repair-booking .rb-selected{overflow:visible}
        #repair-booking .rb-selected{flex:none}
        #repair-booking .rb-summary-bottom{margin-top:auto}
        #repair-booking .rb-summary-content{gap:8px}
        #repair-booking .rb-device{margin:8px 0 0}
        #repair-booking .rb-selected-item{align-items:center;padding:5px 8px}
        #repair-booking .rb-selected-info{display:flex;align-items:center;justify-content:space-between;gap:8px}
        #repair-booking .rb-selected-price{margin:0;white-space:nowrap}
        #repair-booking .rb-selected-item .rb-icon-button{margin:0}
        #repair-booking .rb-summary-empty{min-height:65px}
        #repair-booking .rb-field input,#repair-booking .rb-field select{height:36px;min-height:36px}
    }
    @media(min-width:1180px){
        #repair-booking .rb-detail-step .rb-field-grid{grid-template-columns:minmax(0,1fr) minmax(0,.85fr) minmax(0,1.2fr)}
        #repair-booking .rb-detail-step .rb-field-full{grid-column:auto}
        #repair-booking .rb-confirm-options{grid-template-columns:repeat(2,minmax(0,1fr))}
    }
    @media(min-width:661px) and (max-height:720px){
        .page:has(#repair-booking){padding-block:9px}
        #repair-booking{gap:7px}
        #repair-booking .rb-header{min-height:34px}
        #repair-booking .rb-progress{padding-block:8px}
        #repair-booking .rb-stage,#repair-booking .rb-summary{padding-block:12px}
        #repair-booking .rb-step{gap:9px}
        #repair-booking .rb-selected{gap:4px}
        #repair-booking .rb-selected-item{padding-block:3px}
        #repair-booking .rb-summary-bottom{display:grid;grid-template-columns:repeat(2,minmax(0,1fr)) auto;align-items:end;gap:8px;padding-top:9px}
        #repair-booking .rb-summary-line,#repair-booking .rb-summary-total{display:grid;gap:1px;margin:0}
        #repair-booking .rb-summary-total{text-align:right}
        #repair-booking .rb-summary-total strong{font-size:19px}
        #repair-booking .rb-price-row{padding-block:4px}
        #repair-booking .rb-footer{padding-block:7px}
    }
    @media(min-width:1180px) and (max-height:720px){
        #repair-booking .rb-price-lines:has(.rb-price-row:nth-child(4)){grid-template-columns:repeat(2,minmax(0,1fr));column-gap:16px}
        #repair-booking .rb-price-lines:has(.rb-price-row:nth-child(4)) .rb-price-row{gap:7px;padding-block:4px}
        #repair-booking .rb-price-lines:has(.rb-price-row:nth-child(4)) .rb-money-input{width:80px}
    }
    @media(max-width:660px){
        #repair-booking .rb-content:has(.rb-summary.is-open) .rb-stage{display:none}
        #repair-booking .rb-summary.is-open{max-height:none;flex:1;overflow:auto}
        #repair-booking .rb-summary.is-open .rb-summary-content{flex:none;overflow:visible}
    }
    @media(max-width:660px) and (max-height:740px){
        #repair-booking{gap:6px}
        #repair-booking .rb-header{min-height:33px}
        #repair-booking .rb-progress{padding-block:8px}
        #repair-booking .rb-stage{padding:12px}
        #repair-booking .rb-step{gap:9px}
        #repair-booking .rb-summary{padding:7px 12px}
        #repair-booking .rb-price-row{padding-block:4px}
        #repair-booking .rb-footer{padding:8px 12px}
    }
</style>
@php $simpler = \App\Support\RaSimpler::on(); @endphp
@if($simpler)
<style>#repair-booking .rb-summary-total,#repair-booking #mobile-total{display:none}#repair-booking .rb-footer{flex-wrap:wrap}#repair-booking .rb-next-why{margin:0 0 0 auto;color:#4f657b;font-size:13px}#repair-booking .rb-next-why:empty{display:none}
#repair-booking{--rb-blue:#1561ba}#repair-booking :is(.rb-step-tab,.rb-footer-total>span,.rb-summary-note){color:#4f657b}@media(max-width:610px){#repair-booking .rb-next-why{order:-1;width:100%;margin:0}}</style>
<script>document.addEventListener('DOMContentLoaded',()=>{const n=document.getElementById('booking-next'),w=document.getElementById('next-why');if(!n||!w)return;
const say=()=>{const t=!n.hidden&&n.disabled?'Choose a repair to continue.':'';if(w.textContent!==t)w.textContent=t;};new MutationObserver(say).observe(n,{attributes:true});say();});</script>
@endif
<section id="repair-booking" aria-labelledby="rb-title">
    <header class="rb-header"><meta charset="utf-8">
        <div><h1 id="rb-title">Book a repair</h1></div>
        <div style="display:flex;gap:8px;align-items:center">@include('ra.partials.manage_prices', ['context' => 'repair'])
        <a class="rb-header-link" data-back-repairs href="{{ route('ra.repairs') }}">All tickets <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg></a></div>
    </header>
    @if($branches->isEmpty())
        <div class="notice error">Add an active branch to start booking. <a href="{{ route('ra.branches') }}">Manage branches</a></div>
    @else
    <form method="POST" action="{{ route('ra.fast_repair.create') }}" id="booking" class="rb-workspace" novalidate>
        @csrf
        <input type="hidden" name="counter_booking_key" value="{{ old('counter_booking_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <input type="hidden" id="customer-id" name="customer_id" value="{{ old('customer_id') }}">
        <nav aria-label="Booking steps"><ol class="rb-progress">
            <li><button class="rb-step-tab" type="button" data-step-to="1" aria-current="step"><span class="rb-step-number" aria-hidden="true">1</span><span>Repairs</span></button></li>
            <li><button class="rb-step-tab" type="button" data-step-to="2"><span class="rb-step-number" aria-hidden="true">2</span><span>Details</span></button></li>
            <li><button class="rb-step-tab" type="button" data-step-to="3"><span class="rb-step-number" aria-hidden="true">3</span><span>Confirm</span></button></li>
        </ol></nav>
        <div class="rb-content">
            <div class="rb-stage" id="rb-stage">
                <div id="booking-errors" class="rb-alert" role="alert" tabindex="-1" hidden></div>
                <section id="rb-step-1" class="rb-step rb-step-search" aria-labelledby="rb-heading-1">
                    <h2 id="rb-heading-1" class="rb-sr-only" tabindex="-1">Choose repairs</h2>
                    <p id="search-description" class="rb-sr-only">Search by device model or repair.</p>
                    <div class="rb-selection-bar"><div id="inline-repairs" class="rb-inline-selected"></div><div class="rb-search-wrap">
                        <label class="rb-sr-only" for="repair-search">Search device model or repair</label>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4" stroke-linecap="round"/></svg>
                        <input id="repair-search" type="search" placeholder="Search device or repair…" autocomplete="off" aria-controls="repair-results" aria-describedby="search-description">
                        <button type="button" id="clear-search" class="rb-icon-button rb-clear" aria-label="Clear repair search" hidden><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke-linecap="round"/></svg></button>
                    </div>
                    </div>
                    <p id="repair-choice-error" class="rb-alert rb-inline-alert" role="alert" hidden></p>
                    @if(collect($deviceModels)->isEmpty())
                    <div class="rb-setup-notice" data-catalogue-empty>
                        <strong>Set up your devices first</strong>
                        @if(in_array(auth()->user()->ra_role, ['owner','manager'], true))
                        <p>Your shop has no device models yet, so there is nothing to book. Add a device type, brand and model, then a repair price, and they will appear here.</p>
                        <p>@if(Route::has('ra.master.available'))<a href="{{ route('ra.master.available', ['pick' => 'model']) }}">Choose from the master catalogue</a> · @endif<a href="{{ route('ra.catalog2.library') }}">Add devices yourself</a>@if(Route::has('ra.catalog2.repairs')) · <a href="{{ route('ra.catalog2.repairs') }}">Set repair prices</a>@endif</p>
                        @else
                        <p>Your shop has no device models yet. Ask a manager or the owner to add devices and repair prices in Catalogue Management.</p>
                        @endif
                    </div>
                    @endif
                    <div id="repair-results" class="rb-results" aria-label="Repair search results" hidden></div>
                    <div id="customer-lookup" class="rb-customer-lookup" hidden>
                        <div class="rb-field"><label for="existing-customer-search">Existing customer</label><input id="existing-customer-search" type="search" placeholder="Search by name, phone or email" autocomplete="off" aria-controls="customer-search-results"></div>
                        <p id="customer-search-status" class="rb-step-description" role="status" hidden></p>
                        <div id="customer-search-results" class="rb-match-list" hidden></div>
                        <div><button id="new-booking-customer" type="button" class="rb-add-repair">Add new customer</button></div>
                    </div>
                    @if(in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true))
                    <div class="rb-search-bottom"><button type="button" id="open-add" class="rb-add-repair"><span aria-hidden="true">＋</span> {{ $simpler ? 'Add service to price list' : 'Add new repair' }}</button></div>
                    @endif
                </section>
                <section id="rb-step-2" class="rb-step rb-detail-step" aria-labelledby="rb-heading-2" hidden>
                    <span id="rb-heading-2" class="rb-sr-only" tabindex="-1">The booking details</span>
                    <fieldset class="rb-branch-fieldset" id="branch-choices"><legend>Branch</legend><div class="rb-branches">
                        @foreach($branches as $b)
                        <label class="rb-branch">
                            <input type="radio" name="branch_id" value="{{ $b->id }}" data-branch-name="{{ $b->name }}" @checked($chosenBranch === (string) $b->id) required>
                            <span class="rb-branch-tile">
                                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" aria-hidden="true"><path d="M4 10v10h16V10M3 10l2-6h14l2 6M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0M10 20v-6h4v6" stroke-linejoin="round" stroke-linecap="round"/></svg>
                                <span class="rb-branch-name">{{ $b->name }}</span>
                                <span class="rb-branch-check"><svg width="9" height="9" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m2.5 6 2 2 5-5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                            </span>
                        </label>
                        @endforeach
                    </div></fieldset>
                    <div class="rb-field-grid" id="customer-details">
                        <div class="rb-field"><label for="customer-name">Name <span aria-hidden="true">*</span></label><input id="customer-name" name="customer_name" maxlength="160" autocomplete="name" value="{{ old('customer_name') }}" placeholder="Customer name" required></div>
                        <div class="rb-field"><label for="customer-phone">Phone <span>(optional)</span></label><input id="customer-phone" name="customer_phone" type="tel" maxlength="40" autocomplete="tel" value="{{ old('customer_phone') }}" placeholder="Phone number"></div>
                        <div class="rb-field rb-field-full"><label for="customer-email">Email <span>(optional)</span></label><input id="customer-email" name="customer_email" type="email" maxlength="254" autocomplete="email" value="{{ old('customer_email') }}" placeholder="name@example.com"></div>
                    </div>
                    <div class="rb-mail-options" id="mail-options" hidden>
                        <label class="rb-check"><input type="checkbox" id="booking-receipt" name="booking_email_receipt" value="1" @checked((bool) old('booking_email_receipt', $receiptDefault ?? false))> Email booking confirmation</label>
                        <label class="rb-check"><input type="checkbox" id="booking-status-email" name="repair_status_consent" value="1"> Customer agrees to repair status emails</label>
                    </div>
                    <div id="customer-matches" class="rb-matches" hidden><p id="customer-match-message">A matching customer already exists. Choose their record to continue.</p><div class="rb-match-list" id="customer-match-list"></div></div>
                </section>
                <section id="rb-step-3" class="rb-step" aria-labelledby="rb-heading-3" hidden>
                    <span id="rb-heading-3" class="rb-sr-only" tabindex="-1">Ready to book?</span>
                    @if(\App\Services\Marketing\Screens\JobChannels::asks((int) auth()->user()->ra_shop_id)) @include('ra.marketing.screens._question') @endif
                    <div class="rb-review-context">
                        <div><span>Branch</span><strong id="review-branch">—</strong><button type="button" data-step-to="2">Change</button></div>
                        <div><span>Customer</span><strong id="review-customer">—</strong><button type="button" data-step-to="2">Edit details</button></div>
                    </div>
                    <div><div class="rb-price-label">Repair prices</div><div id="repair-prices" class="rb-price-lines"></div></div>
                    <div class="rb-confirm-options">
                        <div class="rb-field"><div class="rb-method-label"><label for="repair-mode">Repair method</label>@if(in_array(auth()->user()->ra_role, ['owner','manager'], true))<a href="{{ route('ra.repair.settings') }}">Manage methods</a>@endif</div><select id="repair-mode" name="fulfilment_mode" required></select><p id="method-error" class="rb-method-error" hidden>No repair method is enabled for this branch. Choose another branch or ask a manager.</p></div>
                        @if(\App\Services\RaCustomerRecords::counterOptInEnabled())
                        <div class="rb-field" id="rb-marketing-optin"><label><input type="checkbox" name="marketing_opt_in" value="1"> {{ config('ra_marketing_consent.wording') }}</label></div>
                        @endif
                        @if($bookingPreferences['show_technician'])
                        <fieldset class="rb-branch-fieldset"><legend>Technician</legend><input type="hidden" id="technician" name="assigned_to"><div id="technician-cards" class="rb-technicians"></div></fieldset>
                        @endif
                    </div>
                </section>
            </div>
            <aside class="rb-summary" id="booking-summary" aria-label="Selected repairs">
                <div class="rb-summary-heading"><strong>Your repairs <span id="repair-count" class="rb-count">0</span></strong><button type="button" id="summary-toggle" class="rb-summary-toggle" aria-expanded="false" aria-controls="summary-content"><span id="summary-action">View</span><span id="mobile-total">£0.00</span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linejoin="round" stroke-linecap="round"/></svg><span class="rb-sr-only">Toggle selected repairs</span></button></div>
                <div class="rb-summary-content" id="summary-content">
                    <div id="selected-device" class="rb-device" hidden><svg width="16" height="18" viewBox="0 0 20 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="4" y="2" width="12" height="20" rx="3"/><path d="M8 5h4M9 19h2" stroke-linecap="round"/></svg><span id="selected-device-name"></span></div>
                    <ul id="selected-repairs" class="rb-selected" hidden></ul>
                    <div id="selected-empty" class="rb-summary-empty"><svg width="33" height="40" viewBox="0 0 24 30" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="4" y="2" width="16" height="26" rx="4"/><path d="M9 6h6M10 24h4M9 15h6M12 12v6" stroke-linecap="round"/></svg><span>Your selected repairs<br>will appear here.</span></div>
                    <div class="rb-summary-bottom">
                        <div class="rb-summary-line"><span>Repairs</span><strong id="repair-subtotal">£0.00</strong></div>
                        <div class="rb-summary-line"><span>Method charge</span><strong id="method-charge">£0.00</strong></div>
                        <div class="rb-summary-total"><span>Total</span><strong id="summary-total">£0.00</strong></div>
                    </div>
                </div>
            </aside>
        </div>
        <footer class="rb-footer">
            <div class="rb-footer-total"><span id="footer-total-label">Estimated total</span><strong id="footer-total">£0.00</strong></div>
            @if($simpler)<p id="next-why" class="rb-next-why" role="status"></p>@endif<div class="rb-footer-actions">
                <button type="button" id="booking-back" class="rb-button rb-button-secondary" hidden>Back</button>
                <button type="button" id="booking-next" class="rb-button" disabled>Next <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                <button type="submit" id="book-btn" class="rb-button" hidden>Confirm booking <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m5 12 4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
            </div>
        </footer>
        <div id="booking-live" class="rb-sr-only" aria-live="polite" aria-atomic="true"></div>
        <noscript><div class="rb-alert">Enable JavaScript to search repairs and complete this booking.</div></noscript>
    </form>
    @endif
</section>
@if($branches->isNotEmpty())
<dialog id="add-repair-dialog" class="rb-dialog" aria-labelledby="add-repair-title">
    <div class="rb-dialog-heading"><div><h2 id="add-repair-title">{{ $simpler ? 'Add service to price list' : 'Add a repair' }}</h2><p>{{ $simpler ? 'This stays in your shop’s price list for every future booking, and is added to this one. Cancel saves nothing.' : 'Add a service to your shop’s price list.' }}</p></div><button type="button" id="close-add" class="rb-dialog-close" aria-label="Close add repair">×</button></div>
    <div class="rb-add-grid">
        <div><label for="add-type">Device type</label><select id="add-type"><option value="">Choose type</option></select></div>
        <div><label for="add-brand">Brand</label><select id="add-brand"><option value="">Choose brand</option></select></div>
        <div><label for="add-model">Model</label><select id="add-model"><option value="">Choose model</option></select></div>
        <div><label for="add-repair-type">Repair type</label><select id="add-repair-type"><option value="">Choose repair</option></select></div>
        <div class="rb-add-full"><label for="add-price">Shop service price (£)</label><input id="add-price" inputmode="decimal" maxlength="11" placeholder="45.00"></div>
    </div>
    <p id="add-error" class="rb-add-error" role="alert" hidden></p>
    <div class="rb-add-actions"><button type="button" id="cancel-add" class="rb-button rb-button-secondary">Cancel</button><button type="button" id="save-add" class="rb-button">{{ $simpler ? 'Save and add' : 'Save & add repair' }}</button></div>
</dialog>
<script>
(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const form = $('booking');
    if (!form) return;
    const csrf = @json(csrf_token());
    const searchUrl = @json(route('ra.repair_services.search'));
    const saveUrl = @json(route('ra.repair_services.create'));
    const allModes = @json($modes);
    const modeNames = @json($names);
    const deviceTypes = @json($deviceTypes);
    const deviceBrands = @json($deviceBrands);
    const deviceModels = @json($deviceModels);
    const repairTypes = @json($repairTypes);
    const technicians = @json($bookingTechnicians);
    const restoredServices = @json($restoredServices ?? []);
    const initialErrors = @json($errors->messages());
    const initialMode = @json($bookingInitialMode);
    const initialTechnician = @json($bookingInitialTechnician);
    const search = $('repair-search');
    const closeIcon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke-linecap="round"/></svg>';
    const searchIcon = '<svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4" stroke-linecap="round"/></svg>';
    const state = {step:1, selected:[], results:[], query:'', matchedModel:null, searchSequence:0, searchController:null, searchTimer:null, submitting:false, completed:false, savingRepair:false, customerMatches:[], errors:{}};
    const disabledBeforeSubmit = new Map();
    const money = pence => '£' + (Number(pence) / 100).toLocaleString('en-GB', {minimumFractionDigits:2, maximumFractionDigits:2});
    const pricePence = price => {
        const value = String(price).trim();
        if (!/^\d{1,8}(\.\d{1,2})?$/.test(value)) return null;
        const parts = value.split('.');
        return Number(parts[0]) * 100 + Number((parts[1] || '').padEnd(2, '0'));
    };
    const deviceTitle = item => {
        const model = String(item.device_model || '').trim();
        const brand = String(item.device_brand || '').trim();
        return (brand && !model.toLowerCase().startsWith(brand.toLowerCase()) ? brand + ' ' : '') + model;
    };
    const identity = item => {
        if (item.device_identity) return String(item.device_identity);
        if (Number(item.device_id)) return 'model:' + Number(item.device_id);
        return 'legacy:' + String(item.device_brand || '').trim().toLowerCase() + '|' + String(item.device_model || '').trim().toLowerCase();
    };
    const normalizeService = item => ({
        ...item,
        id:Number(item.id || item.service_id),
        device_id:item.device_id ? Number(item.device_id) : null,
        repair_name:String(item.repair_name || 'Repair'),
        repair_price:item.repair_price !== undefined && item.repair_price !== null ? String(item.repair_price) : (Number(item.price_pence || 0) / 100).toFixed(2)
    });
    const currentBranch = () => form.querySelector('input[name="branch_id"]:checked');
    const announce = text => { $('booking-live').textContent = text; };
    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const setChoiceError = text => {
        $('repair-choice-error').textContent = text || '';
        $('repair-choice-error').hidden = !text;
    };
    function emptyResults(title, description, retry) {
        const results = $('repair-results');
        results.hidden = false;
        results.replaceChildren();
        const empty = element('div', 'rb-empty-search');
        const icon = element('div', 'rb-empty-icon');
        icon.innerHTML = searchIcon;
        empty.append(icon, element('strong', '', title));
        if (description) empty.append(element('p', '', description));
        if (retry) {
            const button = element('button', 'rb-add-repair', 'Try again');
            button.type = 'button';
            button.style.marginTop = '12px';
            button.addEventListener('click', () => queueSearch(true));
            empty.append(button);
        }
        results.append(empty);
    }
    function showSearchPrompt() {
        $('repair-results').hidden = true;
        $('repair-results').replaceChildren();
    }
    function cancelSearch() {
        clearTimeout(state.searchTimer);
        state.searchSequence++;
        if (state.searchController) state.searchController.abort();
        state.searchController = null;
        state.matchedModel = null;
        $('repair-results').removeAttribute('aria-busy');
    }
    function clearSearch(focus = true) {
        cancelSearch();
        search.value = '';
        state.query = '';
        state.results = [];
        $('clear-search').hidden = true;
        showSearchPrompt();
        if (focus) search.focus();
    }
    function renderResults() {
        const results = $('repair-results');
        results.replaceChildren();
        if (!state.results.length) {
            emptyResults('No repairs found', 'Try another device or repair name.');
            return;
        }
        for (const service of state.results) {
            const added = state.selected.some(item => item.id === Number(service.id));
            const button = element('button', 'rb-result' + (added ? ' is-added' : ''));
            button.type = 'button';
            button.disabled = added || state.submitting;
            const info = element('span', 'rb-result-info');
            info.append(element('span', 'rb-result-name', service.repair_name), element('span', 'rb-result-model', deviceTitle(service) + (service.device_type ? ' · ' + service.device_type : '')));
            button.append(info, element('span', 'rb-result-price', money(service.price_pence)), element('span', 'rb-result-add', added ? 'Added' : '+'));
            button.setAttribute('aria-label', (added ? 'Already added: ' : 'Add ') + service.repair_name + ', ' + deviceTitle(service) + ', ' + money(service.price_pence));
            button.addEventListener('click', () => addService(service));
            results.append(button);
        }
    }
    function queueSearch(immediate = false) {
        cancelSearch();
        setChoiceError('');
        state.query = search.value.trim();
        state.results = [];
        $('clear-search').hidden = !search.value;
        if (state.query.length < 2) {
            showSearchPrompt();
            return;
        }
        emptyResults('Searching repairs…');
        const sequence = state.searchSequence;
        const query = state.query;
        const anchor = state.selected[0]?.id;
        state.searchTimer = setTimeout(() => lookup(query, sequence, anchor), immediate ? 0 : 220);
    }
    async function lookup(query, sequence, anchor) {
        const controller = new AbortController();
        state.searchController = controller;
        $('repair-results').setAttribute('aria-busy', 'true');
        const url = searchUrl + '?q=' + encodeURIComponent(query) + (anchor ? '&device_service_id=' + encodeURIComponent(anchor) : '');
        try {
            const response = await fetch(url, {credentials:'same-origin', headers:{Accept:'application/json'}, signal:controller.signal});
            if (!response.ok) throw new Error('Search unavailable');
            const data = await response.json();
            if (sequence !== state.searchSequence || search.value.trim() !== query) return;
            state.results = Array.isArray(data.services) ? data.services : [];
            state.matchedModel = data.model || null;
            renderResults();
            announce(state.results.length + (state.results.length === 1 ? ' repair found.' : ' repairs found.'));
        } catch (error) {
            if (error.name === 'AbortError' || sequence !== state.searchSequence) return;
            emptyResults('Search is unavailable', 'Please try again in a moment.', true);
        } finally {
            if (sequence === state.searchSequence) {
                state.searchController = null;
                $('repair-results').removeAttribute('aria-busy');
            }
        }
    }
    function addService(raw) {
        const service = normalizeService(raw);
        if (!service.id || state.submitting) return false;
        if (state.selected.some(item => item.id === service.id)) {
            announce('This repair is already added.');
            return false;
        }
        if (state.selected.length >= 20) {
            setChoiceError('You can add up to 20 repairs to one booking.');
            return false;
        }
        if (state.selected.length && identity(state.selected[0]) !== identity(service)) {
            setChoiceError('This booking is for ' + deviceTitle(state.selected[0]) + '. Add repairs for the same device, or remove the selected repairs to change device.');
            return false;
        }
        state.selected.push(service);
        setChoiceError('');
        clearErrors();
        renderSelected();
        clearSearch();
        announce(service.repair_name + ' added. ' + state.selected.length + ' repairs selected.');
        return true;
    }
    function removeService(id) {
        if (state.submitting) return;
        const service = state.selected.find(item => item.id === id);
        state.selected = state.selected.filter(item => item.id !== id);
        setChoiceError('');
        clearErrors();
        renderSelected();
        if (!state.selected.length) {
            clearSearch(false);
            setSummaryOpen(false);
        } else if (search.value.trim()) queueSearch(true);
        else showSearchPrompt();
        if (!state.selected.length && state.step !== 1) setStep(1);
        announce((service ? service.repair_name : 'Repair') + ' removed.');
    }
    function renderSelected() {
        const list = $('selected-repairs');
        const prices = $('repair-prices');
        list.replaceChildren();
        prices.replaceChildren();
        const chips = $('inline-repairs');
        chips.replaceChildren();
        $('customer-lookup').hidden = !state.selected.length;
        $('repair-count').textContent = String(state.selected.length);
        $('selected-empty').hidden = state.selected.length > 0;
        list.hidden = !state.selected.length;
        $('selected-device').hidden = !state.selected.length;
        $('selected-device-name').textContent = state.selected.length ? deviceTitle(state.selected[0]) : '';
        $('search-description').textContent = state.selected.length ? 'Repairs for ' + deviceTitle(state.selected[0]) : 'Search by device model or repair.';
        search.placeholder = state.selected.length ? 'Search another repair, e.g. battery…' : 'Search device or repair…';
        for (const [index, item] of state.selected.entries()) {
            const row = element('li', 'rb-selected-item');
            const info = element('div', 'rb-selected-info');
            const amount = pricePence(item.repair_price);
            const selectedPrice = element('span', 'rb-selected-price', amount === null ? 'Check price' : money(amount));
            selectedPrice.id = 'selected-price-' + item.id;
            info.append(element('span', 'rb-selected-name', item.repair_name), selectedPrice);
            const remove = element('button', 'rb-icon-button');
            remove.type = 'button';
            remove.innerHTML = closeIcon;
            remove.setAttribute('aria-label', 'Remove ' + item.repair_name);
            remove.addEventListener('click', () => removeService(item.id));
            row.append(info, remove);
            list.append(row);
            const chip = element('span', 'rb-chip');
            const fullName = [deviceTitle(item), item.repair_name].filter(Boolean).join(' — ');
            chip.append(element('span', 'rb-chip-label', fullName));
            const removeChip = element('button', 'rb-icon-button', '×');
            removeChip.type = 'button';
            removeChip.setAttribute('aria-label', 'Remove ' + fullName + ' from search');
            removeChip.addEventListener('click', () => { removeService(item.id); search.focus(); });
            chip.append(removeChip);
            chips.append(chip);
            const priceRow = element('div', 'rb-price-row');
            const label = element('label', 'rb-price-name', item.repair_name);
            label.htmlFor = 'repair-price-' + item.id;
            const wrapper = element('div', 'rb-money-input');
            const symbol = element('span', '', '£');
            symbol.setAttribute('aria-hidden', 'true');
            const input = element('input');
            input.id = 'repair-price-' + item.id;
            input.name = 'services[' + index + '][repair_price]';
            input.inputMode = 'decimal';
            input.maxLength = 11;
            input.required = true;
            input.value = item.repair_price;
            input.setAttribute('aria-label', item.repair_name + ' price in pounds');
            input.addEventListener('input', () => {
                item.repair_price = input.value;
                input.removeAttribute('aria-invalid');
                renderTotals();
            });
            input.addEventListener('blur', () => {
                const pence = pricePence(input.value);
                if (pence !== null) {
                    item.repair_price = (pence / 100).toFixed(2);
                    input.value = item.repair_price;
                }
                renderTotals();
            });
            wrapper.append(symbol, input);
            priceRow.append(label, wrapper);
            prices.append(priceRow);
        }
        renderTotals();
        updateControls();
    }
    function renderTotals() {
        let subtotal = 0;
        for (const item of state.selected) {
            const price = pricePence(item.repair_price);
            const label = $('selected-price-' + item.id);
            if (label) label.textContent = price === null ? 'Check price' : money(price);
            if (price === null) subtotal = null;
            else if (subtotal !== null) subtotal += price;
        }
        const mode = allModes.find(item => String(item.ra_branch_id) === String(currentBranch()?.value) && item.mode === $('repair-mode').value);
        const fee = state.selected.length && mode ? Number(mode.charge_pence) : 0;
        const total = subtotal === null ? '—' : money(subtotal + fee);
        $('repair-subtotal').textContent = subtotal === null ? '—' : money(subtotal);
        $('method-charge').textContent = money(fee);
        ['summary-total', 'footer-total', 'mobile-total'].forEach(id => { $(id).textContent = total; });
    }
    function renderModes(preferred) {
        const select = $('repair-mode');
        const previous = preferred !== undefined ? String(preferred) : select.value;
        const modes = allModes.filter(item => String(item.ra_branch_id) === String(currentBranch()?.value));
        select.replaceChildren();
        for (const mode of modes) {
            const option = element('option', '', (modeNames[mode.mode] || mode.mode) + '  +' + money(mode.charge_pence));
            option.value = mode.mode;
            select.append(option);
        }
        if (!modes.length) {
            const option = element('option', '', 'No repair method available');
            option.value = '';
            select.append(option);
        } else if (modes.some(mode => mode.mode === previous)) select.value = previous;
        $('method-error').hidden = modes.length > 0;
        renderTotals();
    }
    function renderTechnicians(preferred) {
        const field = $('technician');
        if (!field) return;
        const branch = Number(currentBranch()?.value);
        const choices = [{id:'', name:'Unassigned queue'}, ...technicians.filter(item => Array.isArray(item.branch_ids) && item.branch_ids.some(id => Number(id) === branch))];
        const requested = String(preferred ?? field.value);
        field.value = choices.some(item => String(item.id) === requested) ? requested : '';
        const cards = $('technician-cards');
        cards.replaceChildren();
        for (const item of choices) {
            const card = element('button', 'rb-technician', item.name);
            card.type = 'button';
            card.dataset.technician = String(item.id);
            card.setAttribute('aria-pressed', String(card.dataset.technician === field.value));
            card.addEventListener('click', () => {
                field.value = card.dataset.technician;
                for (const option of cards.children) option.setAttribute('aria-pressed', String(option === card));
                clearErrors();
            });
            cards.append(card);
        }
    }
    function updateReview() {
        $('review-branch').textContent = currentBranch()?.dataset.branchName || 'Choose a branch';
        $('review-customer').textContent = $('customer-name').value.trim() || 'Customer details needed';
        $('mail-options').hidden = !$('customer-email').value.trim();
    }
    function updateControls() {
        $('booking-back').hidden = state.step === 1;
        $('booking-next').hidden = state.step === 3;
        $('book-btn').hidden = state.step !== 3;
        $('booking-next').disabled = state.submitting || (state.step === 1 && !state.selected.length);
        $('booking-back').disabled = state.submitting;
        const found = form.elements.found_by, foundContact = form.elements.found_contact;
        $('book-btn').disabled = state.submitting || !state.selected.length || !!(found && !found.value && !foundContact.value);
        $('footer-total-label').textContent = state.step === 3 ? 'Booking total' : 'Estimated total';
        form.querySelectorAll('[data-step-to]').forEach(button => {
            button.disabled = state.submitting;
            if (!button.classList.contains('rb-step-tab')) return;
            const number = Number(button.dataset.stepTo);
            if (number === state.step) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
            button.classList.toggle('is-complete', number < state.step);
            button.querySelector('.rb-step-number').textContent = number < state.step ? '✓' : String(number);
        });
    }
    function setStep(step, focus = true) {
        state.step = step;
        setSummaryOpen(false);
        for (let number = 1; number <= 3; number++) $('rb-step-' + number).hidden = step !== number;
        updateReview();
        updateControls();
        $('rb-stage').scrollTop = 0;
        if (focus) $('rb-heading-' + step).focus({preventScroll:true});
    }
    function fieldTarget(key) {
        if (key === 'service_id' || /^services(\.\d+(\.service_id)?)?$/.test(key)) return search;
        const price = key.match(/^services\.(\d+)\.repair_price$/);
        if (price) return state.selected[Number(price[1])] ? $('repair-price-' + state.selected[Number(price[1])].id) : null;
        if (key === 'repair_price') return state.selected.length ? $('repair-price-' + state.selected[0].id) : null;
        if (key === 'branch_id') return form.querySelector('input[name="branch_id"]');
        return form.querySelector('[name="' + key.replace(/[^a-zA-Z0-9_]/g, '') + '"]');
    }
    function fieldStep(key) {
        if (key === 'service_id' || /^services(\.\d+(\.service_id)?)?$/.test(key)) return 1;
        if (/^(customer|branch_id|booking_email_receipt|repair_status_consent)/.test(key)) return 2;
        return 3;
    }
    function clearErrors() {
        state.errors = {};
        $('booking-errors').hidden = true;
        $('booking-errors').replaceChildren();
        form.querySelectorAll('[aria-invalid]').forEach(input => input.removeAttribute('aria-invalid'));
    }
    function showErrors(errors, message) {
        clearErrors();
        state.errors = errors || {};
        const keys = Object.keys(state.errors);
        const messages = Object.values(state.errors).flat().filter(Boolean);
        const list = element('ul');
        (messages.length ? [...new Set(messages)] : [message || 'Please check the booking details.']).forEach(text => list.append(element('li', '', text)));
        $('booking-errors').append(list);
        $('booking-errors').hidden = false;
        keys.forEach(key => fieldTarget(key)?.setAttribute('aria-invalid', 'true'));
        const nextStep = keys.length ? Math.min(...keys.map(fieldStep)) : state.step;
        setStep(nextStep, false);
        const firstKey = keys.find(key => fieldStep(key) === nextStep);
        const target = firstKey ? fieldTarget(firstKey) : null;
        if (target && target.type !== 'hidden') target.focus();
        else $('booking-errors').focus({preventScroll:true});
    }
    function validateStep(step) {
        const errors = {};
        if (step === 1 && !state.selected.length) errors.services = ['Add at least one repair to continue.'];
        if (step === 2) {
            if (!currentBranch()) errors.branch_id = ['Choose a branch.'];
            if (!$('customer-name').value.trim() && !$('customer-id').value) errors.customer_name = ['Choose an existing customer or enter a customer name.'];
            const email = $('customer-email');
            if (email.value && !email.validity.valid) errors.customer_email = ['Enter a valid email address.'];
            if ($('booking-status-email').checked && !email.value.trim()) errors.customer_email = ['Add an email address for repair status updates.'];
        }
        if (step === 3) {
            state.selected.forEach((item, index) => {
                if (pricePence(item.repair_price) === null) errors['services.' + index + '.repair_price'] = ['Enter a valid price for ' + item.repair_name + '.'];
            });
            if (!$('repair-mode').value) errors.fulfilment_mode = ['Choose a branch with an active repair method.'];
        }
        if (Object.keys(errors).length) { showErrors(errors); return false; }
        return true;
    }
    function goToStep(step) {
        if (state.submitting) return;
        if (step > state.step) {
            for (let check = 1; check < step; check++) if (!validateStep(check)) return;
        }
        clearErrors();
        setStep(step);
    }
    function clearCustomerMatch() {
        $('customer-id').value = '';
        state.customerMatches = [];
        $('customer-matches').hidden = true;
        $('customer-match-list').replaceChildren();
        $('booking-status-email').checked = false;
    }
    function showCustomerMatches(matches, count) {
        state.customerMatches = matches;
        const list = $('customer-match-list');
        list.replaceChildren();
        $('customer-match-message').textContent = count > matches.length
            ? 'Matching customers found. Choose a record, or refine the contact details.'
            : 'A matching customer already exists. Choose their record to continue.';
        matches.forEach(customer => {
            const button = element('button', 'rb-match');
            button.type = 'button';
            const info = element('span');
            info.append(element('strong', '', customer.name || 'Customer'));
            info.append(element('small', '', [customer.phone, customer.email].filter(Boolean).join(' · ')));
            const selected = element('span', '', 'Choose');
            button.append(info, selected);
            button.addEventListener('click', () => {
                $('customer-id').value = String(customer.id);
                $('customer-name').value = customer.name || '';
                $('customer-phone').value = customer.phone || '';
                $('customer-email').value = customer.email || '';
                customerSearch.value = customer.name || '';
                $('booking-status-email').checked = false;
                updateReview();
                clearErrors();
                list.querySelectorAll('button').forEach(item => {
                    const active = item === button;
                    item.classList.toggle('is-selected', active);
                    item.setAttribute('aria-pressed', String(active));
                    item.lastElementChild.textContent = active ? 'Selected ✓' : 'Choose';
                });
                announce((customer.name || 'Customer') + ' selected. Review email choices before continuing.');
                $('booking-next').focus();
            });
            button.setAttribute('aria-pressed', 'false');
            list.append(button);
        });
        $('customer-matches').hidden = !matches.length;
    }
    const customerSearch = $('existing-customer-search');
    let customerTimer;
    let customerRequest;
    function resetCustomerSearch() {
        clearTimeout(customerTimer);
        customerRequest?.abort();
        $('customer-search-results').hidden = true;
        $('customer-search-results').replaceChildren();
        $('customer-search-status').hidden = true;
    }
    function customerSearchStatus(text) {
        $('customer-search-status').textContent = text;
        $('customer-search-status').hidden = false;
    }
    async function lookupCustomers(query) {
        const request = new AbortController();
        customerRequest = request;
        const url = new URL(@json(route('ra.fast_repair')), location.href);
        url.searchParams.set('customer_search', query);
        url.searchParams.set('branch_id', currentBranch()?.value || '');
        customerSearchStatus('Searching customers…');
        try {
            const response = await fetch(url, {headers:{Accept:'application/json'}, signal:request.signal});
            if (!response.ok) throw new Error('Customer search unavailable');
            const customers = await response.json();
            if (request.signal.aborted) return;
            const matches = $('customer-search-results');
            for (const customer of customers) {
                const option = element('button', 'rb-match');
                option.type = 'button';
                const details = element('span');
                details.append(element('strong', '', customer.name), element('small', '', [customer.phone, customer.email].filter(Boolean).join(' · ')));
                option.append(details, element('span', '', 'Select'));
                option.addEventListener('click', () => {
                    clearCustomerMatch();
                    $('customer-id').value = String(customer.id);
                    $('customer-name').value = customer.name || '';
                    $('customer-phone').value = customer.phone || '';
                    $('customer-email').value = customer.email || '';
                    customerSearch.value = customer.name || '';
                    resetCustomerSearch();
                    updateReview();
                    goToStep(2);
                });
                matches.append(option);
            }
            matches.hidden = !customers.length;
            $('customer-search-status').hidden = !!customers.length;
            if (!customers.length) customerSearchStatus('No matching customer. Select Add new customer to continue.');
        } catch (error) {
            if (error.name !== 'AbortError') customerSearchStatus('Customer search is unavailable. Try again shortly.');
        }
    }
    function clearSelectedCustomer() {
        clearCustomerMatch();
        for (const field of ['customer-name', 'customer-phone', 'customer-email']) $(field).value = '';
        updateReview();
    }
    customerSearch.addEventListener('input', () => {
        resetCustomerSearch();
        if ($('customer-id').value) clearSelectedCustomer();
        const query = customerSearch.value.trim();
        if (query.length >= 2) customerTimer = setTimeout(() => lookupCustomers(query), 250);
    });
    customerSearch.addEventListener('keydown', event => {
        if (event.key === 'Escape') resetCustomerSearch();
        if (event.key === 'ArrowDown') {
            const first = $('customer-search-results').querySelector('button');
            if (first) { event.preventDefault(); first.focus(); }
        }
    });
    $('new-booking-customer').addEventListener('click', () => {
        clearSelectedCustomer();
        customerSearch.value = '';
        resetCustomerSearch();
        goToStep(2);
        $('customer-name').focus();
    });
    function bookingPayload() {
        return {
            counter_booking_key:form.elements.counter_booking_key.value,
            services:state.selected.map(item => ({service_id:item.id, repair_price:item.repair_price.trim()})),
            branch_id:currentBranch()?.value || '',
            customer_id:$('customer-id').value || null,
            customer_name:$('customer-name').value.trim(),
            customer_phone:$('customer-phone').value.trim(),
            customer_email:$('customer-email').value.trim(),
            booking_email_receipt:$('booking-receipt').checked,
            repair_status_consent:$('booking-status-email').checked,
            marketing_opt_in:!!form.elements.marketing_opt_in?.checked,
            assigned_to:$('technician')?.value || null,
            fulfilment_mode:$('repair-mode').value,
            imei_serial:$('imei')?.value || '',
            notes:$('notes')?.value || '',
            ...(form.elements.found_by ? {found_by:form.elements.found_by.value || null, found_contact:form.elements.found_contact.value || null} : {})
        };
    }
    function setBusy(busy) {
        state.submitting = busy;
        if (busy) {
            cancelSearch();
            form.setAttribute('aria-busy', 'true');
            form.querySelectorAll('input:not([type="hidden"]),select,textarea,button').forEach(control => {
                disabledBeforeSubmit.set(control, control.disabled);
                control.disabled = true;
            });
            $('book-btn').textContent = 'Booking…';
        } else {
            form.removeAttribute('aria-busy');
            disabledBeforeSubmit.forEach((disabled, control) => { control.disabled = disabled; });
            disabledBeforeSubmit.clear();
            $('book-btn').textContent = 'Confirm booking';
        }
        updateControls();
    }
    async function submitBooking(event) {
        event.preventDefault();
        if (state.submitting || state.completed) return;
        if (state.step !== 3) { goToStep(Math.min(3, state.step + 1)); return; }
        for (let step = 1; step <= 3; step++) if (!validateStep(step)) return;
        const payload = bookingPayload();
        clearErrors();
        setBusy(true);
        try {
            const response = await fetch(form.action, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json', Accept:'application/json', 'X-CSRF-TOKEN':csrf}, body:JSON.stringify(payload)});
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                setBusy(false);
                if (Array.isArray(data.customer_matches)) showCustomerMatches(data.customer_matches, Number(data.customer_match_count || data.customer_matches.length));
                const message = response.status === 419 ? 'Your session has expired. Refresh this page before booking.' : (data.message || 'The booking could not be saved. Please try again.');
                showErrors(data.errors || {}, message);
                if (data.customer_matches?.length) $('customer-match-list').querySelector('button')?.focus();
                return;
            }
            state.completed = true;
            if (!data.redirect_url) {
                showErrors({}, 'The server received this booking but did not return its ticket link. Please check All tickets.');
                return;
            }
            const destination = new URL(data.redirect_url, window.location.href);
            if (destination.origin !== window.location.origin) {
                showErrors({}, 'The booking was saved. Please open All tickets to review it.');
                return;
            }
            announce('Repair booked. Opening your ticket.');
            window.location.assign(destination.href);
        } catch (error) {
            setBusy(false);
            showErrors({}, 'The connection was interrupted. Please check your connection and try again. Your booking details are still here.');
        } finally {
            if (!state.completed) setBusy(false);
        }
    }
    function fillOptions(select, entries, placeholder, label) {
        select.replaceChildren();
        const empty = element('option', '', placeholder);
        empty.value = '';
        select.append(empty);
        entries.forEach(item => {
            const option = element('option', '', label ? label(item) : item.name);
            option.value = String(item.id);
            select.append(option);
        });
    }
    function fillBrands() {
        fillOptions($('add-brand'), deviceBrands.filter(item => String(item.device_type_id) === $('add-type').value), 'Choose brand');
        fillModels();
    }
    function fillModels() {
        fillOptions($('add-model'), deviceModels.filter(item => String(item.device_brand_id) === $('add-brand').value), 'Choose model', item => item.model || item.name);
    }
    function prepareAdd() {
        if (state.submitting) return;
        $('add-error').hidden = true;
        $('add-error').textContent = '';
        fillOptions($('add-type'), deviceTypes, 'Choose type');
        fillOptions($('add-repair-type'), repairTypes, 'Choose repair');
        const chosen = state.selected[0];
        const hint = chosen ? {id:chosen.device_id, name:chosen.device_model, brand:chosen.device_brand} : state.matchedModel;
        const match = hint ? deviceModels.find(item => hint.id ? Number(item.id) === Number(hint.id) : String(item.model).toLowerCase() === String(hint.name).toLowerCase() && String(item.brand).toLowerCase() === String(hint.brand).toLowerCase()) : null;
        if (match) {
            $('add-type').value = String(match.device_type_id);
            fillBrands();
            $('add-brand').value = String(match.device_brand_id);
            fillModels();
            $('add-model').value = String(match.id);
        } else fillBrands();
        $('add-price').value = '';
        $('add-repair-dialog').showModal();
        (match ? $('add-repair-type') : $('add-type')).focus();
    }
    function closeAdd() {
        if (state.savingRepair) return;
        $('add-repair-dialog').close();
        $('open-add')?.focus();
    }
    async function saveRepair() {
        if (state.savingRepair) return;
        const device = deviceModels.find(item => String(item.id) === $('add-model').value);
        const price = $('add-price').value.trim();
        const error = $('add-error');
        error.hidden = true;
        const reject = text => { error.textContent = text; error.hidden = false; };
        if (!device || !$('add-repair-type').value) { reject('Choose a device type, brand, model and repair type.'); return; }
        if (pricePence(price) === null) { reject('Enter a valid service price, for example 45.00.'); $('add-price').focus(); return; }
        if (state.selected.length >= 20) { reject('This booking already has 20 repairs. Remove one before adding another.'); return; }
        if (state.selected.length && identity(state.selected[0]) !== 'model:' + Number(device.id)) {
            reject('Choose ' + deviceTitle(state.selected[0]) + ' to add a repair to this booking.');
            return;
        }
        state.savingRepair = true;
        ['save-add', 'cancel-add', 'close-add'].forEach(id => { $(id).disabled = true; });
        $('save-add').textContent = 'Saving…';
        try {
            const response = await fetch(saveUrl, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json', Accept:'application/json', 'X-CSRF-TOKEN':csrf}, body:JSON.stringify({device_id:device.id, repair_type_id:$('add-repair-type').value, price})});
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Could not add this repair.');
            const service = data.service || data;
            if (state.selected.some(item => item.id === Number(service.id))) {
                $('add-repair-dialog').close();
                setChoiceError('This repair is already in your booking. Edit its booking price in Confirm.');
                search.focus();
            } else if (addService(service)) {
                $('add-repair-dialog').close();
                search.focus();
            } else reject('The repair was saved. Search for it to add it to the matching device booking.');
        } catch (error) {
            reject(error.message || 'Could not add this repair. Please try again.');
        } finally {
            state.savingRepair = false;
            ['save-add', 'cancel-add', 'close-add'].forEach(id => { $(id).disabled = false; });
            $('save-add').textContent = 'Save & add repair';
        }
    }
    search.addEventListener('input', () => queueSearch());
    search.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown') {
            const first = $('repair-results').querySelector('button:not(:disabled)');
            if (first) { event.preventDefault(); first.focus(); }
        }
        if (event.key === 'Enter') { event.preventDefault(); queueSearch(true); }
        if (event.key === 'Escape' && search.value) { event.preventDefault(); clearSearch(); }
    });
    $('clear-search').addEventListener('click', () => { clearSearch(); setChoiceError(''); });
    form.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.tagName === 'INPUT') event.preventDefault();
    });
    form.addEventListener('submit', submitBooking);
    form.addEventListener('mk-answer', updateControls);
    $('booking-next').addEventListener('click', () => goToStep(Math.min(3, state.step + 1)));
    $('booking-back').addEventListener('click', () => goToStep(Math.max(1, state.step - 1)));
    form.querySelectorAll('[data-step-to]').forEach(button => button.addEventListener('click', () => goToStep(Number(button.dataset.stepTo))));
    form.querySelectorAll('input[name="branch_id"]').forEach(input => input.addEventListener('change', () => {
        renderModes();
        renderTechnicians();
        updateReview();
        clearErrors();
        announce(input.dataset.branchName + ' selected. Repair methods updated.');
    }));
    $('repair-mode').addEventListener('change', () => { renderTotals(); clearErrors(); });
    ['customer-name', 'customer-phone', 'customer-email'].forEach(id => $(id).addEventListener('input', () => {
        clearCustomerMatch();
        customerSearch.value = '';
        $(id).removeAttribute('aria-invalid');
        updateReview();
    }));
    function setSummaryOpen(open) {
        $('booking-summary').classList.toggle('is-open', open);
        $('summary-toggle').setAttribute('aria-expanded', String(open));
        $('summary-action').textContent = open ? 'Close' : 'View';
    }
    $('summary-toggle').addEventListener('click', () => {
        setSummaryOpen(!$('booking-summary').classList.contains('is-open'));
    });
    $('open-add')?.addEventListener('click', prepareAdd);
    $('cancel-add').addEventListener('click', closeAdd);
    $('close-add').addEventListener('click', closeAdd);
    $('add-type').addEventListener('change', fillBrands);
    $('add-brand').addEventListener('change', fillModels);
    $('save-add').addEventListener('click', saveRepair);
    $('add-repair-dialog').addEventListener('cancel', event => { if (state.savingRepair) event.preventDefault(); });
    state.selected = (Array.isArray(restoredServices) ? restoredServices : Object.values(restoredServices || {})).map(normalizeService).filter(item => item.id);
    renderModes(initialMode);
    renderTechnicians(initialTechnician);
    renderSelected();
    updateReview();
    showSearchPrompt();
    setStep(1, false);
    if (Object.keys(initialErrors || {}).length) showErrors(initialErrors);
})();
</script>
@endif
@endsection
