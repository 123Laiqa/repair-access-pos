{{-- Owner, 19 Dec call: grid columns are narrow by default (sized for a price), headings wrap onto 2-3 lines, and each column
     can be dragged wider or narrower like Excel, the model column too. Widths are kept for this user in this browser.
     The horizontal scrollbar stays underneath the grid. Use: @include('ra.grids._columns', ['gridKey' => 'repairs']) after the table. --}}
<style>
.pg table.pg-fit{table-layout:fixed;min-width:0}
.pg table.pg-fit thead th{white-space:normal;overflow-wrap:anywhere;line-height:1.2;vertical-align:bottom;font-size:12px;padding:6px 8px}
.pg table.pg-fit th,.pg table.pg-fit td{overflow:hidden}
.pg table.pg-fit tbody th{min-width:0;white-space:normal;overflow-wrap:anywhere}
.pg table.pg-fit .pg-cell{min-width:0;padding:7px 8px}
.pg table.pg-fit .pg-pair .pg-cell{min-width:0}
.pg-rz{position:absolute;top:0;right:-3px;bottom:0;width:7px;cursor:col-resize;z-index:4}
.pg-rz:hover,.pg-rz.on{background:rgba(249,115,22,.35)}
.pg-wrap{overflow-x:scroll}
.pg-cols{display:flex;gap:8px;justify-content:flex-end;margin:6px 0 0}
.pg-cols button{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:4px 10px;font-size:12px;cursor:pointer;color:#374151}
</style>
<script>
(function () {
  const store = 'ra.gridcols.{{ (int) auth()->id() }}.{{ $gridKey }}';
  const MODEL = 150, CELL = 76, PAIR = 136, MIN = 40;
  document.querySelectorAll('.pg-wrap > table').forEach(function (table) {
    const body = table.tBodies[0] && table.tBodies[0].rows[0];
    if (!body) return;
    const n = body.cells.length;
    // Work out which heading covers each column (handles rowspan/colspan), and the bottom heading cell of each column.
    const labels = Array(n).fill(''), leaf = Array(n).fill(null), taken = [];
    Array.from(table.tHead.rows).forEach(function (row, r) {
      let c = 0;
      Array.from(row.cells).forEach(function (th) {
        while (taken[r] && taken[r][c]) c++;
        const span = th.colSpan || 1, rows = th.rowSpan || 1;
        for (let i = c; i < c + span && i < n; i++) {
          labels[i] = (labels[i] ? labels[i] + ' / ' : '') + th.textContent.trim();
          if (span === 1) leaf[i] = th;
          for (let k = r; k < r + rows; k++) { taken[k] = taken[k] || []; taken[k][i] = true; }
        }
        c += span;
      });
    });
    let saved = {};
    try { saved = JSON.parse(localStorage.getItem(store) || '{}'); } catch (e) {}
    const cg = document.createElement('colgroup'), cols = [];
    for (let i = 0; i < n; i++) {
      const col = document.createElement('col');
      const cell = body.cells[i];
      const def = i === 0 ? MODEL : (cell.querySelector('.pg-pair') ? PAIR : (cell.classList.contains('v') && !cell.classList.contains('n') ? 120 : CELL));
      col.dataset.key = i === 0 ? '#model' : labels[i];
      col.style.width = (saved[col.dataset.key] || def) + 'px';
      col.dataset.def = def;
      cg.appendChild(col); cols.push(col);
    }
    table.insertBefore(cg, table.firstChild);
    table.classList.add('pg-fit');
    const fitWidth = function () { table.style.width = cols.reduce((t, c) => t + parseInt(c.style.width, 10), 0) + 'px'; };
    const keep = function () { const o = {}; cols.forEach(c => { if (parseInt(c.style.width, 10) !== +c.dataset.def) o[c.dataset.key] = parseInt(c.style.width, 10); }); try { localStorage.setItem(store, JSON.stringify(o)); } catch (e) {} };
    fitWidth();
    // Two header rows (devices grid): keep the second row just under the first, whatever height the wrapped headings take.
    const sub = table.tHead.rows[1];
    if (sub) { const top = table.tHead.rows[0].getBoundingClientRect().height; Array.from(sub.cells).forEach(th => th.style.top = top + 'px'); }
    leaf.forEach(function (th, i) {
      if (!th) return;
      const h = document.createElement('span'); h.className = 'pg-rz'; h.title = 'Drag to make this column wider or narrower. Double-click to reset.';
      h.setAttribute('aria-hidden', 'true');
      th.appendChild(h);
      h.addEventListener('dblclick', function () { cols[i].style.width = cols[i].dataset.def + 'px'; fitWidth(); keep(); });
      h.addEventListener('pointerdown', function (e) {
        e.preventDefault(); h.classList.add('on'); h.setPointerCapture(e.pointerId);
        const x0 = e.clientX, w0 = parseInt(cols[i].style.width, 10);
        const move = ev => { cols[i].style.width = Math.max(MIN, Math.min(600, w0 + ev.clientX - x0)) + 'px'; fitWidth(); };
        const up = () => { h.classList.remove('on'); h.removeEventListener('pointermove', move); h.removeEventListener('pointerup', up); keep(); };
        h.addEventListener('pointermove', move); h.addEventListener('pointerup', up);
      });
    });
    const bar = document.createElement('div'); bar.className = 'pg-cols';
    const reset = document.createElement('button'); reset.type = 'button'; reset.textContent = 'Reset column widths';
    reset.addEventListener('click', function () { cols.forEach(c => c.style.width = c.dataset.def + 'px'); fitWidth(); try { localStorage.removeItem(store); } catch (e) {} });
    bar.appendChild(reset);
    table.parentNode.parentNode.insertBefore(bar, table.parentNode.nextSibling);
  });
})();
</script>
