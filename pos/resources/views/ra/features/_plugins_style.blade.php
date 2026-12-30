<style>
.pl-top{position:sticky;top:0;z-index:5;background:var(--bg,#f4f7fb);padding:10px 0 12px;margin-bottom:6px}
.pl-top input{width:100%;max-width:560px;font-size:16px;padding:12px 14px;border-radius:12px}
.pl-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px}.pl-tabs button{border:1px solid #c9d6e3;background:#fff;color:#102641;border-radius:999px;padding:7px 14px;font-weight:700;font-size:13px;cursor:pointer}
.pl-tabs button[aria-pressed="true"]{background:#102641;border-color:#102641;color:#fff}
.pl-group h2{margin:20px 0 10px;font-size:15px}.pl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(270px,100%),1fr));gap:12px}
.pl-card{border:1px solid var(--stroke,#d6e0ea);border-radius:14px;background:#fff;padding:14px;display:flex;flex-direction:column;gap:8px;color:inherit;text-decoration:none}
.pl-group[hidden],.pl-card[hidden]{display:none!important}
.pl-head{display:flex;gap:10px;align-items:flex-start}.pl-head h3{margin:0;font-size:15px;flex:1;line-height:1.3;align-self:center}
.pl-icon{flex:0 0 36px;height:36px;border-radius:10px;background:#e8f0fb;color:#12568d;display:grid;place-items:center;font-weight:800;font-size:15px}
.pl-card p{margin:0;font-size:13.5px;color:#33475b;line-height:1.45}.pl-card .pl-note{color:#7a5410;font-weight:600;font-size:12.5px}
.pl-foot{margin-top:auto;display:flex;gap:8px;align-items:center;justify-content:space-between;flex-wrap:wrap}.pl-foot details{font-size:13px;flex:1 1 auto}.pl-foot summary{cursor:pointer;color:#1668c0;font-weight:700}
.pl-foot details[open]{flex-basis:100%}.pl-foot details p{margin-top:6px}
.pl-switch{border:0;background:none;padding:6px 0;cursor:pointer;display:block}.pl-switch span{display:block;width:44px;height:26px;border-radius:13px;background:#8b98a6;position:relative}
.pl-switch span:after{content:"";position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#fff}.pl-switch[aria-checked="true"] span{background:#1a8a5e}.pl-switch[aria-checked="true"] span:after{left:21px}
.pl-switch:focus-visible{outline:3px solid #1668c0;outline-offset:2px;border-radius:12px}.pl-card form{margin:0}
.pl-tag{font-size:12px;font-weight:700;color:#4c5e6b;background:#eef2f6;border-radius:8px;padding:3px 8px;white-space:nowrap}
a.pl-card{flex-direction:row;align-items:center;font-weight:600}a.pl-card:hover,a.pl-card:focus-visible{border-color:#12568d}
.pl-setup{border:1px solid var(--stroke,#d6e0ea);border-radius:12px;background:#fff;padding:12px 14px;margin:12px 0}.pl-setup>summary{cursor:pointer;font-weight:700}.pl-setup form{margin:0}
.pl-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:10px}
</style>
