/* Pembuat file PDF untuk unduhan laporan. Tanpa pustaka luar dan tanpa internet.
 *
 * Masukan berupa "dokumen" sederhana: judul, keterangan (periode, cakupan, filter), lalu beberapa bagian
 * yang masing-masing berisi tabel. Hasilnya A4 mendatar dengan kepala halaman, tabel berwarna, kepala
 * tabel yang diulang di setiap halaman, dan nomor halaman.
 *
 * Ada dua cara menggambar:
 * - Teks PDF biasa (huruf Helvetica). File kecil, tajam, dan teksnya bisa dicari atau disalin.
 *   Dipakai bila semua teks bisa ditulis dengan huruf Latin (Indonesia, Inggris, Prancis, Jerman, Spanyol).
 * - Gambar per halaman (digambar oleh browser). Dipakai untuk huruf lain (Tionghoa, Jepang, Arab, atau
 *   nama dengan huruf khusus), karena huruf PDF bawaan tidak punya hurufnya. Bahasa Arab digambar dari kanan.
 *
 * Bentuk dokumen:
 *   { title, company, by, footer, meta: [[label, nilai], ...],
 *     sections: [{ title, note, empty, narrow,
 *                  cols: [{ h, al: 'l'|'r'|'c', wrap, max, pdf }],
 *                  rows: [{ kind: 'group'|'foot'|undefined, cells: [ { t, b, c, heat, dot, ind, sub } | teks ] }] }] }
 */
(function () {
  'use strict';
  const PW = 842, PH = 595, M = 30;            // A4 mendatar, dalam pt
  const INK = '#151A2E', MUTED = '#5B6280', LINE = '#DFE3EC', HEAD = '#F1F3F8', GROUP = '#ECEEF5';
  const HEAT = { r1: ['#DDF2E8', '#16845A'], r2: ['#DAF1F1', '#13838A'], r3: ['#FAEDCF', '#B07A0C'], r4: ['#FBE2DF', '#C2392F'] };

  /* ---- Huruf Helvetica: lebar huruf (AFM standar, per 1000) untuk kode 32..126 ---- */
  const HW = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
  const HB = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];
  /* Kode WinAnsi 128..159 (tanda kutip melengkung, tanda pisah, dll.) dan lebarnya. */
  const WIN = { 0x20AC: 0x80, 0x201A: 0x82, 0x0192: 0x83, 0x201E: 0x84, 0x2026: 0x85, 0x2020: 0x86, 0x2021: 0x87, 0x02C6: 0x88, 0x2030: 0x89, 0x0160: 0x8A, 0x2039: 0x8B, 0x0152: 0x8C, 0x017D: 0x8E, 0x2018: 0x91, 0x2019: 0x92, 0x201C: 0x93, 0x201D: 0x94, 0x2022: 0x95, 0x2013: 0x96, 0x2014: 0x97, 0x02DC: 0x98, 0x2122: 0x99, 0x0161: 0x9A, 0x203A: 0x9B, 0x0153: 0x9C, 0x017E: 0x9E, 0x0178: 0x9F };
  const WINW = { 0x80: 556, 0x82: 222, 0x83: 556, 0x84: 333, 0x85: 1000, 0x86: 556, 0x87: 556, 0x88: 333, 0x89: 1000, 0x8A: 667, 0x8B: 333, 0x8C: 1000, 0x8E: 611, 0x91: 222, 0x92: 222, 0x93: 333, 0x94: 333, 0x95: 350, 0x96: 556, 0x97: 1000, 0x98: 333, 0x99: 1000, 0x9A: 500, 0x9B: 333, 0x9C: 944, 0x9E: 500, 0x9F: 667 };
  const LATIN1W = { 0xA0: 278, 0xA9: 737, 0xAB: 556, 0xB0: 400, 0xB7: 278, 0xBB: 556, 0xD7: 584, 0xF7: 584 };
  /* Huruf yang tidak ada di WinAnsi tetapi punya pengganti yang wajar. */
  const SUB = { '≥': '>=', '≤': '<=', '→': '->', '←': '<-', '−': '-', ' ': ' ', ' ': ' ', '​': '', '‎': '', '‏': '', '✓': 'v' };
  const norm = s => String(s == null ? '' : s).replace(/[≥≤→←−  ​‎‏✓]/g, ch => SUB[ch]).replace(/[\t\r\n]+/g, ' ');
  /** Kode WinAnsi untuk teks, atau null bila ada huruf yang tidak bisa ditulis. */
  function enc(s) {
    const out = [];
    for (const ch of norm(s)) {
      const c = ch.codePointAt(0);
      if ((c >= 32 && c <= 126) || (c >= 160 && c <= 255)) out.push(c);
      else if (WIN[c]) out.push(WIN[c]);
      else return null;
    }
    return out;
  }
  function cw(c, bold) {
    if (c >= 32 && c <= 126) return (bold ? HB : HW)[c - 32];
    if (WINW[c]) return WINW[c];
    if (LATIN1W[c]) return LATIN1W[c];
    const base = String.fromCharCode(c).normalize('NFD').charCodeAt(0);   // é -> e
    return base >= 32 && base <= 126 ? (bold ? HB : HW)[base - 32] : 556;
  }
  const vecMeasure = { w: (s, z, b) => { const a = enc(s) || []; let t = 0; for (const c of a) t += cw(c, b); return t * z / 1000; } };
  function rasMeasure(family) {
    const ctx = document.createElement('canvas').getContext('2d');
    return { w: (s, z, b) => { ctx.font = `${b ? 700 : 400} ${z}px ${family}`; return ctx.measureText(String(s == null ? '' : s)).width; } };
  }

  /* ---- Tata letak: menghasilkan daftar gambar (kotak, garis, teks) per halaman ---- */
  function layout(doc, mz, opt) {
    const pages = []; let ops, y;
    const bottom = PH - M - 16;
    const R = (x, y0, w, h, c) => ops.push({ o: 'r', x, y: y0, w, h, c });
    const L = (x1, y1, x2, y2, c, lw) => ops.push({ o: 'l', x1, y1, x2, y2, c, lw: lw || 0.5 });
    const T = (x, yb, s, z, b, c, a) => { if (s !== '' && s != null) ops.push({ o: 't', x, y: yb, s: String(s), z, b: !!b, c: c || INK, a: a || 'l' }); };
    const fit = (s, w, z, b) => { s = String(s == null ? '' : s); if (mz.w(s, z, b) <= w) return s; let lo = 0, hi = s.length; while (lo < hi) { const mid = (lo + hi + 1) >> 1; if (mz.w(s.slice(0, mid) + '…', z, b) <= w) lo = mid; else hi = mid - 1; } return lo ? s.slice(0, lo).trimEnd() + '…' : ''; };
    function wrap(s, w, z, b) {
      s = String(s == null ? '' : s).trim(); if (!s) return [''];
      const words = s.split(/(\s+)/), lines = []; let cur = '';
      for (const part of words) {
        if (!part) continue;
        const next = cur + part;
        if (mz.w(next.trimEnd(), z, b) <= w || !cur.trim()) {
          if (!cur.trim() && mz.w(part, z, b) > w) {          // satu kata terlalu panjang: potong per huruf
            let piece = '';
            for (const ch of part) { if (mz.w(piece + ch, z, b) > w && piece) { lines.push(piece); piece = ''; } piece += ch; }
            cur = piece;
          } else cur = next;
        } else { lines.push(cur.trimEnd()); cur = /^\s+$/.test(part) ? '' : part; }
      }
      if (cur.trim()) lines.push(cur.trimEnd());
      return lines.length ? lines : [''];
    }
    const newPage = () => {
      ops = []; pages.push(ops); y = M;
      if (pages.length === 1) {
        let x = M;
        if (opt.logo) { ops.push({ o: 'i', x: M, y: M - 2, w: 34, h: 34 }); x = M + 44; }
        T(x, M + 9, doc.company, 9, false, MUTED);
        T(PW - M, M + 9, doc.by, 7.5, false, MUTED, 'r');
        T(x, M + 29, fit(doc.title, PW - M - x, 16, true), 16, true, INK);
        y = M + 44;
        let mx = M; const parts = doc.meta || [];
        parts.forEach(([k, v]) => {
          const lab = k + ': ', w = mz.w(lab, 8.5, true) + mz.w(v, 8.5, false);
          if (mx > M && mx + w > PW - M) { mx = M; y += 13; }
          T(mx, y, lab, 8.5, true, MUTED); T(mx + mz.w(lab, 8.5, true), y, fit(v, PW - M - mx - mz.w(lab, 8.5, true), 8.5, false), 8.5, false, INK);
          mx += w + 16;
        });
        y += 9; L(M, y, PW - M, y, opt.accent, 1.2); y += 16;
      } else {
        T(M, M + 8, fit(doc.title, PW - 2 * M - 120, 9, true), 9, true, INK);
        T(PW - M, M + 8, doc.period || '', 8, false, MUTED, 'r');
        L(M, M + 14, PW - M, M + 14, LINE, 0.6); y = M + 28;
      }
    };
    newPage();

    for (const sec of doc.sections) {
      const cols = sec.cols.map((c, i) => Object.assign({ i }, c)).filter(c => c.pdf !== false);
      const rows = (sec.rows || []).map(r => Object.assign({}, r, { cells: cols.map(c => { const v = r.cells[c.i]; return v && typeof v === 'object' ? v : { t: v == null ? '' : String(v) }; }) }));
      const avail = PW - 2 * M;
      let z = 8, zh = 7.4; const pad = 5;
      // Lebar kolom: selebar isi terpanjang; kolom teks panjang (wrap) dibatasi lalu dibungkus ke beberapa baris.
      const natural = (zz, zzh) => cols.map((c, ci) => {
        let w = c.h ? Math.min(mz.w(c.h, zzh, true), c.wrap ? 90 : 1e9) : 0;
        rows.forEach(r => { if (r.kind === 'group') return; const cell = r.cells[ci]; const extra = (cell.ind || 0) * 9 + (cell.dot ? 9 : 0);
          w = Math.max(w, mz.w(cell.t, zz, cell.b || r.kind === 'foot') + extra, cell.sub ? Math.min(mz.w(cell.sub, zz * 0.85, false), 150) : 0); });
        if (c.wrap) w = Math.min(w, c.max || 210);
        return w + 2 * pad + 1;                              // +1: sisa kecil supaya teks yang pas tidak terpotong
      });
      let ws = natural(z, zh), total = ws.reduce((a, b) => a + b, 0);
      if (total > avail) {                                   // terlalu lebar: kecilkan huruf
        const k = Math.max(0.6, avail / total); z *= k; zh *= k; ws = natural(z, zh); total = ws.reduce((a, b) => a + b, 0);
        if (total > avail) { const k2 = avail / total; ws = ws.map(w => w * k2); total = avail; }
      }
      if (total < avail && !sec.narrow) {                    // sisa ruang: ke kolom teks panjang, atau dibagi rata ke semua kolom
        const grow = cols.map((c, i) => c.wrap ? i : -1).filter(i => i >= 0), list = grow.length ? grow : cols.map((c, i) => i);
        const add = (avail - total) / list.length; list.forEach(i => { ws[i] += add; }); total = avail;
      }
      const xs = []; ws.reduce((x, w, i) => { xs[i] = x; return x + w; }, M);
      const lh = z * 1.28, py = 4;
      const headLines = cols.map((c, i) => wrap(c.h || '', ws[i] - 2 * pad, zh, true));
      const headH = Math.max(1, ...headLines.map(l => l.length)) * zh * 1.25 + 2 * py;
      const showHead = cols.some(c => c.h);
      const drawHead = () => {
        if (!showHead) return;
        R(M, y, total, headH, HEAD);
        cols.forEach((c, i) => headLines[i].forEach((ln, j) => {
          const by = y + py + zh * 0.95 + j * zh * 1.25, a = c.al || 'l';
          T(a === 'r' ? xs[i] + ws[i] - pad : a === 'c' ? xs[i] + ws[i] / 2 : xs[i] + pad, by, ln, zh, true, MUTED, a);
        }));
        y += headH; L(M, y, M + total, y, '#C9CFDC', 0.8);
      };
      const secTitle = (cont) => {
        T(M, y + 10, fit(sec.title + (cont ? ' (' + opt.cont + ')' : ''), avail, cont ? 9 : 11, true), cont ? 9 : 11, true, cont ? MUTED : INK); y += cont ? 16 : 17;
        if (!cont && sec.note) { wrap(sec.note, avail, 8, false).forEach(ln => { T(M, y + 7, ln, 8, false, MUTED); y += 11; }); y += 3; }
      };
      // Bagian baru: pindah halaman bila judul, kepala tabel, dan baris pertama tidak muat.
      if (y + 17 + (sec.note ? 14 : 0) + headH + lh * 2 + 2 * py > bottom) newPage();
      secTitle(false);
      if (!rows.length) { wrap(sec.empty || '', avail, 9, false).forEach(ln => { T(M, y + 9, ln, 9, false, MUTED); y += 13; }); y += 14; continue; }
      drawHead();
      for (const r of rows) {
        let h, lines;
        if (r.kind === 'group') { lines = wrap(r.cells.map(c => c.t).filter(Boolean).join(' '), total - 2 * pad, z, true); h = lines.length * lh + 2 * py + 2; }
        else {
          lines = r.cells.map((cell, i) => { const inner = ws[i] - 2 * pad - (cell.ind || 0) * 9 - (cell.dot ? 9 : 0); return cols[i].wrap ? wrap(cell.t, inner, z, cell.b || r.kind === 'foot') : [fit(cell.t, inner, z, cell.b || r.kind === 'foot')]; });
          const sub = r.cells.some(c => c.sub);
          h = Math.max(...lines.map(l => l.length)) * lh + (sub ? z * 1.1 : 0) + 2 * py;
        }
        if (y + h > bottom) { newPage(); secTitle(true); drawHead(); }
        if (r.kind === 'group') {
          R(M, y, total, h, GROUP);
          lines.forEach((ln, j) => T(M + pad, y + py + 1 + z * 0.95 + j * lh, ln, z, true, INK));
        } else {
          if (r.kind === 'foot') { R(M, y, total, h, HEAD); L(M, y, M + total, y, '#C9CFDC', 0.8); }
          r.cells.forEach((cell, i) => {
            const c = cols[i], a = c.al || 'l', heat = HEAT[cell.heat];
            if (heat) R(xs[i], y, ws[i], h, heat[0]);
            const off = (cell.ind || 0) * 9 + (cell.dot ? 9 : 0), bold = cell.b || r.kind === 'foot';
            const top = y + (h - (lines[i].length * lh + (cell.sub ? z * 1.1 : 0))) / 2;   // isi sel di tengah (tegak)
            if (cell.dot && HEAT[cell.dot]) R(xs[i] + pad + (cell.ind || 0) * 9, top + z * 0.2, 6, 6, HEAT[cell.dot][1]);
            else if (cell.dot === 'na') R(xs[i] + pad, top + z * 0.2, 6, 6, '#C5CAD8');
            const color = heat ? heat[1] : cell.c || INK;
            lines[i].forEach((ln, j) => {
              const by = top + z * 0.95 + j * lh;
              T(a === 'r' ? xs[i] + ws[i] - pad : a === 'c' ? xs[i] + ws[i] / 2 : xs[i] + pad + off, by, ln, z, bold, color, a);
            });
            if (cell.sub) T(xs[i] + pad + off, top + z * 0.95 + lines[i].length * lh + z * 0.05, fit(cell.sub, ws[i] - 2 * pad - off, z * 0.85, false), z * 0.85, false, MUTED);
          });
        }
        y += h; L(M, y, M + total, y, LINE, 0.5);
      }
      y += 18;
    }
    // Kaki halaman: judul laporan dan nomor halaman.
    pages.forEach((p, i) => {
      ops = p;
      L(M, PH - M - 8, PW - M, PH - M - 8, LINE, 0.5);
      T(M, PH - M + 2, fit(doc.footer || doc.title, PW - 2 * M - 120, 7.5, false), 7.5, false, MUTED);
      T(PW - M, PH - M + 2, opt.page.replace('{0}', i + 1).replace('{1}', pages.length), 7.5, false, MUTED, 'r');
    });
    return pages;
  }

  /* ---- Penulis file PDF ---- */
  const bytes = s => { const a = new Uint8Array(s.length); for (let i = 0; i < s.length; i++) a[i] = s.charCodeAt(i) & 255; return a; };
  const num = v => (Math.round(v * 100) / 100).toString();
  const rgb = hex => { const n = parseInt(String(hex).slice(1), 16); return [(n >> 16) & 255, (n >> 8) & 255, n & 255].map(v => num(v / 255)).join(' '); };
  const pdfStr = codes => '(' + codes.map(c => c === 40 || c === 41 || c === 92 ? '\\' + String.fromCharCode(c) : c < 32 || c > 126 ? '\\' + c.toString(8).padStart(3, '0') : String.fromCharCode(c)).join('') + ')';
  const utf16 = s => { let h = 'FEFF'; for (let i = 0; i < s.length; i++) h += s.charCodeAt(i).toString(16).padStart(4, '0'); return '<' + h.toUpperCase() + '>'; };
  function jpegOf(canvas, q) { const b64 = canvas.toDataURL('image/jpeg', q).split(',')[1], bin = atob(b64), a = new Uint8Array(bin.length); for (let i = 0; i < bin.length; i++) a[i] = bin.charCodeAt(i); return a; }

  function writePdf(pageContents, fonts, images, title) {
    // pageContents: [{ stream: teks, img: indeks gambar atau null }]
    const objs = [];
    const add = (dict, stream) => { objs.push({ dict, stream }); return objs.length; };
    add('');  // 1: katalog (diisi di akhir)
    add('');  // 2: daftar halaman
    const f1 = fonts ? add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>') : 0;
    const f2 = fonts ? add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>') : 0;
    const imgIds = images.map(im => add(`<< /Type /XObject /Subtype /Image /Width ${im.w} /Height ${im.h} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${im.data.length} >>`, im.data));
    const kids = pageContents.map(pc => {
      const content = bytes(pc.stream);
      const cid = add(`<< /Length ${content.length} >>`, content);
      const res = (fonts ? `/Font << /F1 ${f1} 0 R /F2 ${f2} 0 R >> ` : '') + (pc.img != null ? `/XObject << /Im1 ${imgIds[pc.img]} 0 R >>` : '');
      return add(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${PW} ${PH}] /Resources << ${res} >> /Contents ${cid} 0 R >>`);
    });
    objs[0].dict = '<< /Type /Catalog /Pages 2 0 R >>';
    objs[1].dict = `<< /Type /Pages /Kids [${kids.map(k => k + ' 0 R').join(' ')}] /Count ${kids.length} >>`;
    const d = new Date(), p2 = n => String(n).padStart(2, '0');
    const info = add(`<< /Title ${utf16(title || '')} /Producer (Key Performance Indicator) /CreationDate (D:${d.getFullYear()}${p2(d.getMonth() + 1)}${p2(d.getDate())}${p2(d.getHours())}${p2(d.getMinutes())}${p2(d.getSeconds())}) >>`);
    const parts = [bytes('%PDF-1.4\n%\xE2\xE3\xCF\xD3\n')]; let len = parts[0].length; const offs = [];
    objs.forEach((o, i) => {
      offs.push(len);
      const head = bytes(`${i + 1} 0 obj\n${o.dict}\n`); parts.push(head); len += head.length;
      if (o.stream) { const s1 = bytes('stream\n'), s2 = bytes('\nendstream\n'); parts.push(s1, o.stream, s2); len += s1.length + o.stream.length + s2.length; }
      const tail = bytes('endobj\n'); parts.push(tail); len += tail.length;
    });
    const xref = `xref\n0 ${objs.length + 1}\n0000000000 65535 f \n` + offs.map(o => String(o).padStart(10, '0') + ' 00000 n \n').join('') +
      `trailer\n<< /Size ${objs.length + 1} /Root 1 0 R /Info ${info} 0 R >>\nstartxref\n${len}\n%%EOF\n`;
    parts.push(bytes(xref));
    return new Blob(parts, { type: 'application/pdf' });
  }

  /* Gambar logo di atas latar putih (JPEG tidak punya latar tembus pandang). */
  function logoCanvas(img, size) {
    try {
      if (!img || !img.complete || !img.naturalWidth) return null;
      const c = document.createElement('canvas'); c.width = c.height = size; const ctx = c.getContext('2d');
      ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, size, size);
      const k = Math.min(size / img.naturalWidth, size / img.naturalHeight), w = img.naturalWidth * k, h = img.naturalHeight * k;
      ctx.drawImage(img, (size - w) / 2, (size - h) / 2, w, h);
      c.toDataURL('image/jpeg');   // memastikan kanvas boleh dibaca
      return c;
    } catch (e) { return null; }
  }

  function allText(doc, opt) {
    const out = [doc.title, doc.company, doc.by, doc.footer, doc.period, opt.page, opt.cont];
    (doc.meta || []).forEach(([k, v]) => out.push(k, v));
    doc.sections.forEach(s => { out.push(s.title, s.note, s.empty); s.cols.forEach(c => { if (c.pdf !== false) out.push(c.h); });
      (s.rows || []).forEach(r => r.cells.forEach((c, i) => { if (s.cols[i] && s.cols[i].pdf === false) return; if (c && typeof c === 'object') out.push(c.t, c.sub); else out.push(c); })); });
    return out.filter(v => v != null && v !== '');
  }

  /**
   * Membuat PDF. opt: { page: 'Halaman {0} dari {1}', cont: 'lanjutan', rtl, font, logo (elemen <img>), accent }.
   * Hasil: Blob PDF.
   */
  function build(doc, opt) {
    opt = Object.assign({ page: '{0} / {1}', cont: '…', rtl: false, font: 'sans-serif', logo: null, accent: '#2E3D8F' }, opt || {});
    const vector = !opt.rtl && allText(doc, opt).every(s => enc(s) !== null);
    const logo = logoCanvas(opt.logo, 160);
    const lo = Object.assign({}, opt, { logo: !!logo });
    if (vector) {
      const pages = layout(doc, vecMeasure, lo), images = logo ? [{ w: logo.width, h: logo.height, data: jpegOf(logo, 0.92) }] : [];
      const contents = pages.map((ops, pi) => {
        const out = [];
        ops.forEach(op => {
          if (op.o === 'r') out.push(`${rgb(op.c)} rg ${num(op.x)} ${num(PH - op.y - op.h)} ${num(op.w)} ${num(op.h)} re f`);
          else if (op.o === 'l') out.push(`${rgb(op.c)} RG ${num(op.lw)} w ${num(op.x1)} ${num(PH - op.y1)} m ${num(op.x2)} ${num(PH - op.y2)} l S`);
          else if (op.o === 't') { const codes = enc(op.s) || [], w = vecMeasure.w(op.s, op.z, op.b), x = op.a === 'r' ? op.x - w : op.a === 'c' ? op.x - w / 2 : op.x;
            out.push(`BT /F${op.b ? 2 : 1} ${num(op.z)} Tf ${rgb(op.c)} rg ${num(x)} ${num(PH - op.y)} Td ${pdfStr(codes)} Tj ET`); }
          else if (op.o === 'i' && images.length) out.push(`q ${num(op.w)} 0 0 ${num(op.h)} ${num(op.x)} ${num(PH - op.y - op.h)} cm /Im1 Do Q`);
        });
        return { stream: out.join('\n'), img: pi === 0 && images.length ? 0 : null };
      });
      return writePdf(contents, true, images, doc.title);
    }
    // Gambar per halaman: semua huruf digambar oleh browser.
    const mz = rasMeasure(opt.font), pages = layout(doc, mz, lo), S = 2.5, images = [];
    pages.forEach(ops => {
      const c = document.createElement('canvas'); c.width = Math.round(PW * S); c.height = Math.round(PH * S);
      const ctx = c.getContext('2d'); ctx.scale(S, S); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, PW, PH);
      ctx.textBaseline = 'alphabetic'; if (opt.rtl) ctx.direction = 'rtl';
      const fx = (x, w) => opt.rtl ? PW - x - (w || 0) : x;
      ops.forEach(op => {
        if (op.o === 'r') { ctx.fillStyle = op.c; ctx.fillRect(fx(op.x, op.w), op.y, op.w, op.h); }
        else if (op.o === 'l') { ctx.strokeStyle = op.c; ctx.lineWidth = op.lw; ctx.beginPath(); ctx.moveTo(fx(op.x1), op.y1); ctx.lineTo(fx(op.x2), op.y2); ctx.stroke(); }
        else if (op.o === 't') { ctx.font = `${op.b ? 700 : 400} ${op.z}px ${opt.font}`; ctx.fillStyle = op.c;
          ctx.textAlign = op.a === 'c' ? 'center' : (op.a === 'r') !== !!opt.rtl ? 'right' : 'left'; ctx.fillText(op.s, fx(op.x), op.y); }
        else if (op.o === 'i' && logo) ctx.drawImage(logo, fx(op.x, op.w), op.y, op.w, op.h);
      });
      images.push({ w: c.width, h: c.height, data: jpegOf(c, 0.9) });
    });
    return writePdf(images.map((im, i) => ({ stream: `q ${PW} 0 0 ${PH} 0 0 cm /Im1 Do Q`, img: i })), false, images, doc.title);
  }

  window.KpiPdf = { build, _enc: enc, _measure: vecMeasure };
})();
