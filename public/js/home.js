import { send, ring } from './common.js';

const $ = (s) => document.querySelector(s);
const panel = $('.panel');
const limits = JSON.parse(panel.dataset.limits);
const error = $('#error');
const files = new Map();
let mode = 'upload';
let busy = false;

const demo = $('#demo .old');
demo.append(ring(JSON.parse(demo.dataset.box)));

const mb = (n) => n < 1073741824 ? Math.max(1, Math.round(n / 1048576)) + ' MB' : (n / 1073741824).toFixed(1) + ' GB';
const say = (t = '') => { error.textContent = t; error.hidden = !t; };

const tabs = [...document.querySelectorAll('.tabs button')];
function show(m) {
  mode = m;
  for (const t of tabs) {
    const on = t.dataset.mode === m;
    t.setAttribute('aria-selected', on);
    t.tabIndex = on ? 0 : -1;
    $('#pane-' + t.dataset.mode).hidden = !on;
  }
  say();
}
for (const t of tabs) {
  t.onclick = () => show(t.dataset.mode);
  t.onkeydown = (e) => {
    if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
    const o = tabs.find((x) => x !== t);
    show(o.dataset.mode); o.focus();
  };
}

function add(list) {
  let odd = 0, big = 0, over = 0;
  for (const f of list) {
    const zip = /\.zip$/i.test(f.name);
    if (!zip && !/\.(jpe?g|png|webp)$/i.test(f.name)) { if (!f.name.startsWith('.')) odd++; continue; }
    if (limits.file && !zip && f.size > limits.file) { big++; continue; }
    if (limits.count && files.size >= limits.count) { over++; continue; }
    files.set([f.webkitRelativePath || f.name, f.size, f.lastModified].join('|'), f);
  }
  draw();
  const parts = [];
  if (big) parts.push(`${big} ${big > 1 ? 'files are' : 'file is'} larger than ${mb(limits.file)}`);
  if (odd) parts.push(`${odd} ${odd > 1 ? 'files are' : 'file is'} not JPG, PNG or WebP`);
  if (over) parts.push(`only the first ${limits.count} photos were added`);
  const t = parts.join(', ');
  say(t && t[0].toUpperCase() + t.slice(1));
}
function draw() {
  const n = files.size;
  $('#drop').hidden = n > 0;
  $('#picked').hidden = !n;
  const size = [...files.values()].reduce((a, f) => a + f.size, 0);
  $('#count').textContent = `${n} ${n === 1 ? 'file' : 'files'}, ${mb(size)}`;
}
for (const id of ['photos', 'folder', 'more']) {
  $('#' + id).onchange = (e) => { add(e.target.files); e.target.value = ''; };
}
for (const b of document.querySelectorAll('[data-pick]')) b.onclick = () => $('#' + b.dataset.pick).click();
$('#clear').onclick = () => { files.clear(); draw(); say(); };
if (!('webkitdirectory' in document.createElement('input'))) document.querySelector('[data-pick=folder]').hidden = true;

async function walk(entry, out) {
  if (entry.isFile) return void out.push(await new Promise((ok, no) => entry.file(ok, no)));
  const reader = entry.createReader();
  for (;;) {
    const part = await new Promise((ok, no) => reader.readEntries(ok, no));
    if (!part.length) return;
    for (const e of part) await walk(e, out).catch(() => {});
  }
}
const drop = $('#drop');
let depth = 0;
addEventListener('dragenter', (e) => { if (e.dataTransfer?.types.includes('Files') && !busy) { depth++; show('upload'); drop.classList.add('over'); } });
addEventListener('dragleave', () => { if (--depth <= 0) { depth = 0; drop.classList.remove('over'); } });
addEventListener('dragover', (e) => e.preventDefault());
addEventListener('drop', async (e) => {
  e.preventDefault();
  depth = 0; drop.classList.remove('over');
  if (busy) return;
  const entries = [...e.dataTransfer.items].map((i) => i.webkitGetAsEntry?.()).filter(Boolean);
  const out = [];
  for (const en of entries) await walk(en, out).catch(() => {});
  add(out);
});

// Every file goes up in pieces. A lost piece is sent again, the rest of the file is not
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
async function uploadOne(url, f, key, moved) {
  let at = 0, tries = 0;
  while (at < f.size) {
    const form = new FormData();
    form.append('piece', f.slice(at, at + limits.piece), 'piece');
    form.append('key', key); form.append('name', f.name); form.append('at', at); form.append('size', f.size);
    try {
      const next = (await send(url, { form })).at;
      moved(next - at);
      at = next; tries = 0;
    } catch (e) {
      const again = e.offline || (e.status >= 500 && e.status !== 507) || e.status === 429;
      if (!again || ++tries > 8) throw e;
      $('#sent').textContent = 'The connection dropped. Trying again';
      await wait(Math.min(1000 * 2 ** tries, 20000));
    }
  }
}

async function uploadAll(url, list) {
  const total = list.reduce((a, f) => a + f.size, 0);
  const queue = list.map((f, i) => [f, i]);
  const lost = [];
  const run = Math.random().toString(36).slice(2, 10).padEnd(8, '0');
  let sent = 0, done = 0, stop = null;
  const tick = () => {
    $('#sending i').style.transform = `scaleX(${total ? sent / total : 0})`;
    $('#sent').textContent = `${done} of ${list.length} files, ${mb(sent)} of ${mb(total)}`;
  };
  tick();
  await Promise.all(Array.from({ length: 4 }, async () => {
    while (queue.length && !stop) {
      const [f, i] = queue.shift();
      try { if (f.size) await uploadOne(url, f, run + i.toString(36), (n) => { sent += n; tick(); }); } catch (e) {
        if (e.status === 422) lost.push(f.name); else stop = e;
      }
      done++; tick();
    }
  }));
  if (stop) throw stop;
  return lost;
}

$('#form').onsubmit = async (e) => {
  e.preventDefault();
  if (busy) return;
  say();
  const links = $('#links').value.trim();
  if (mode === 'upload' && !files.size) return say('Choose photos or a folder first');
  if (mode === 'link' && !links) { $('#links').focus(); return say('Paste a link first'); }
  if (!$('#rights').checked) { $('#rights').focus(); return say('Tick the box to say the photos are yours to edit'); }
  busy = true;
  $('#go').disabled = true;
  try {
    const set = await send(panel.dataset.store, { json: { source: mode, rights: true, links } });
    if (mode === 'upload') {
      $('#body').hidden = true; $('#sending').hidden = false;
      addEventListener('beforeunload', hold);
      const lost = await uploadAll(set.upload, [...files.values()]);
      try { sessionStorage.setItem(set.page, lost.length ? `${lost.length} ${lost.length > 1 ? 'files' : 'file'} could not be added: ${lost.slice(0, 5).join(', ')}` : ''); } catch {}
      await send(set.start);
      removeEventListener('beforeunload', hold);
    }
    location.href = set.page;
  } catch (err) {
    removeEventListener('beforeunload', hold);
    $('#body').hidden = false; $('#sending').hidden = true;
    $('#go').disabled = false; busy = false;
    say(err.message);
  }
};
function hold(e) { e.preventDefault(); }
addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
