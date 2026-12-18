<style>
.pg{--o:#f97316;--line:#e5e7eb;--mut:#6b7280}
.pg-head{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.pg-head h1{margin:0;font-size:22px}.pg-head p{margin:4px 0 0;color:var(--mut);font-size:13.5px}
.pg-bar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px;margin-bottom:12px}
.pg .pg-bar select,.pg .pg-bar input{width:auto;min-width:0;margin:0;height:auto;padding:7px 9px;border:1px solid var(--line);border-radius:8px;font:inherit;font-size:13.5px}
.pg-bar label{display:flex;flex-direction:column;gap:2px;font-size:11.5px;color:var(--mut);font-weight:600}
.pg-bar button{background:var(--o);color:#fff;border:0;border-radius:8px;padding:8px 14px;font-weight:600;cursor:pointer}
.pg-tabs{display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap}.pg-tabs a{padding:7px 14px;border-radius:999px;border:1px solid var(--line);background:#fff;color:#374151;text-decoration:none;font-weight:600;font-size:13px}
.pg-tabs a.on{background:var(--o);border-color:var(--o);color:#fff}
.pg-wrap{overflow:auto;max-height:72vh;border:1px solid var(--line);border-radius:12px;background:#fff}
.pg table{border-collapse:separate;border-spacing:0;font-size:13px;min-width:100%}
.pg th,.pg td{border-bottom:1px solid var(--line);border-right:1px solid var(--line);padding:0;white-space:nowrap}
.pg thead th{position:sticky;top:0;background:#fff7ed;z-index:2;padding:8px 10px;text-align:center;font-weight:700;color:#9a3412}
.pg thead tr.pg-sub th{top:34px;background:#fffbf5;font-weight:600;color:#7c2d12;font-size:12px}
.pg tbody th{position:sticky;left:0;background:#fafafa;z-index:1;padding:8px 10px;text-align:left;font-weight:600;min-width:170px}
.pg thead th:first-child{left:0;z-index:3;text-align:left}
.pg-cell{display:block;width:100%;min-width:76px;border:0;background:transparent;padding:8px 10px;text-align:right;font:inherit;cursor:text}
.pg-cell::placeholder{color:#d1d5db}
.pg-cell:hover{background:#fff7ed}.pg-cell:focus{outline:2px solid var(--o);outline-offset:-2px;background:#fff}
.pg-cell.saving{background:#fef9c3}.pg-cell.saved{background:#dcfce7}.pg-cell.bad{background:#fee2e2}
.pg-pair{display:flex}.pg-pair .pg-cell{min-width:68px}.pg-pair .pg-cell.buy{background:#f0f9ff}.pg-pair .pg-cell.buy:focus{background:#fff}
.pg-k{font-size:10.5px;color:var(--mut);font-weight:600}
.pg td.none{background:repeating-linear-gradient(45deg,#fafafa,#fafafa 6px,#f3f4f6 6px,#f3f4f6 12px)}
.pg-note{font-size:12.5px;color:var(--mut);margin:8px 0}
.pg-msg{position:fixed;right:18px;bottom:18px;background:#111827;color:#fff;padding:10px 14px;border-radius:10px;font-size:13px;display:none;z-index:50}
</style>
