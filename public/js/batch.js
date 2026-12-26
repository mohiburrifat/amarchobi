import { send, ring } from './common.js';

const $ = (s) => document.querySelector(s);
const root = $('#set');
const base = root.dataset.base;
let state = JSON.parse($('#state').textContent);
const src = (p, kind) => `${base}/${p.id}/${kind}?v=${p.v}`;
const plural = (n, w) => `${n} ${w}${n === 1 ? '' : 's'}`;
const busy = () => ['queued', 'working'].includes(state.status);

const groups = [
  ['check', 'Is this a logo', 'The app found lettering near the edge but is not sure it is a logo. Open a photo to change what is circled.'],
  ['cleaned', 'Logo removed', ''],
  ['none', 'No logo found', 'These are unchanged. If you can see a logo, open the photo and circle it.'],
  ['refused', 'Left alone', ''],
  ['failed', 'Could not be read', ''],
  ['waiting', 'Waiting', ''],
];

function headline() {
  const n = (s) => state.photos.filter((p) => p.status === s).length;
  const cleaned = n('cleaned');
  if (state.status === 'failed') return ['The photos could not be cleaned', state.error];
  if (state.status === 'queued') return ['Waiting to start', state.ahead ? `${plural(state.ahead, 'set')} ahead of yours` : 'This usually takes a few seconds'];
  if (state.status === 'working') return [
    { fetching: 'Collecting the photos', reading: 'Opening the photos', searching: 'Looking for the logo', removing: 'Removing the logo' }[state.step] || 'Working',
    state.step === 'searching' || !state.total ? 'You can close this page and come back to the same address' : `${state.done} of ${state.total}. You can close this page and come back`,
  ];
  if (cleaned) return [`${plural(cleaned, 'photo')} without the logo`, n('check') ? `${plural(n('check'), 'more photo')} ${n('check') === 1 ? 'needs' : 'need'} a quick look` : 'Tap a photo to compare it with the original'];
  if (n('check')) return ['Check what was found', 'Nothing has been changed yet'];
  if (n('refused')) return ['These photos were left alone', state.photos.find((p) => p.status === 'refused').note];
  return ['No logo found', 'Open a photo and circle the logo yourself'];
}

// Photos arrive as changes after the first load
function take(next) {
  const by = new Map(state.photos.map((p) => [p.id, p]));
  for (const p of next.photos) by.set(p.id, p);
  state = { ...next, photos: [...by.values()].sort((a, b) => a.id - b.id) };
}

let drawn = '';
const cells = new Map();
function draw() {
  const [t, sub] = headline();
  $('#title').textContent = t;
  $('#sub').textContent = sub || '';
  const on = busy();
  $('#bar').hidden = !on;
  $('#bar i').style.transform = `scaleX(${state.total && state.step !== 'searching' ? state.done / state.total : 0})`;
  const cleaned = state.photos.filter((p) => p.status === 'cleaned').length;
  $('#all').hidden = on || !cleaned;
  $('#all span').textContent = cleaned === 1 ? 'Download the photo' : `Download all ${cleaned}`;
  $('#delete').hidden = on;
  $('#again').hidden = state.status !== 'failed';
  document.title = `${t} · ${root.dataset.app}`;

  const key = JSON.stringify([on, state.photos.map((p) => [p.id, p.status, p.v])]);
  if (key === drawn) return;
  drawn = key;
  const out = [];
  for (const [status, name, help] of groups) {
    const list = state.photos.filter((p) => p.status === status);
    if (!list.length) continue;
    const g = document.createElement('section');
    g.className = 'group';
    const h = document.createElement('header');
    const words = document.createElement('div');
    words.innerHTML = '<h2><b style="font-weight:500"></b><span></span></h2>';
    words.querySelector('b').textContent = name;
    words.querySelector('span').textContent = list.length;
    const note = help || (status === 'refused' || status === 'failed' ? list[0].note : '');
    if (note) { const p = document.createElement('p'); p.textContent = note; words.append(p); }
    h.append(words);
    if (status === 'check') {
      const b = document.createElement('button');
      b.className = 'btn red'; b.disabled = on;
      b.textContent = list.length === 1 ? 'Yes, remove it' : `Yes, remove all ${list.length}`;
      b.onclick = () => act(b, () => send(base + '/confirm'));
      h.append(b);
    }
    const s = document.createElement('div');
    s.className = 'sheet';
    s.append(...list.map(keep));
    g.append(h, s);
    out.push(g);
  }
  $('#groups').replaceChildren(...out);
}

// Reuse what is on screen, so thousands of pictures are not loaded again at every step
function keep(p) {
  const key = `${p.status} ${p.v}`, old = cells.get(p.id);
  if (old?.key === key) return old.el;
  const el = cell(p);
  cells.set(p.id, { key, el });
  return el;
}

function cell(p) {
  const waiting = p.status === 'waiting' || p.status === 'failed';
  const el = document.createElement(waiting ? 'div' : 'button');
  el.className = 'cell';
  if (waiting) {
    const n = document.createElement('span'); n.className = 'wait'; n.textContent = p.name; el.append(n);
    return el;
  }
  const f = document.createElement('div');
  f.className = 'fit';
  const r = p.w / p.h;
  f.style.cssText = r >= 1 ? `width:100%;height:${100 / r}%` : `height:100%;width:${100 * r}%`;
  const i = document.createElement('img');
  i.loading = 'lazy'; i.alt = p.name; i.src = src(p, 'thumb');
  f.append(i);
  if (p.status === 'check') f.append(...p.boxes.map(ring));
  el.append(f);
  el.onclick = () => open(p.id);
  return el;
}

async function act(button, fn) {
  button.disabled = true;
  try { state = await fn(); draw(); poll(); return true; } catch (e) { alertBar(e.message); button.disabled = false; return false; }
}
function alertBar(t) { const e = $('#error'); e.textContent = t; e.hidden = !t; if (t) e.scrollIntoView({ block: 'nearest' }); }

let timer = 0, slow = 1200;
function poll() {
  clearTimeout(timer);
  if (!busy()) return;
  timer = setTimeout(async () => {
    try {
      take(await send(`${base}/status?since=${state.now}`, { method: 'GET' })); slow = 1200;
      draw();
      if (!busy() && now) show();
    } catch (e) {
      if (e.status === 410 || e.status === 404) return location.reload();
      slow = Math.min(slow * 1.6, 15000);
    }
    poll();
  }, document.hidden ? 6000 : slow);
}

$('#copy').onclick = async (e) => {
  const b = e.currentTarget;
  try { await navigator.clipboard.writeText(location.href); b.textContent = 'Link copied'; } catch { prompt('Copy this link', location.href); }
  setTimeout(() => { b.textContent = 'Copy page link'; }, 2000);
};
$('#delete').onclick = async (e) => {
  if (!confirm('Delete these photos from the server now? Download them first if you want to keep them.')) return;
  try { location.href = (await send(base, { method: 'DELETE' })).page; } catch (err) { alertBar(err.message); }
};

/* ---- one photo ---- */
const v = $('#viewer'), stage = $('#stage');
let now = null, marks = null;
const seen = () => groups.flatMap(([s]) => state.photos.filter((p) => p.status === s)).filter((p) => !['waiting', 'failed'].includes(p.status));
const photo = () => state.photos.find((p) => p.id === now);

function open(id) { now = id; marks = null; if (!v.open) v.showModal(); show(); }
function step(d) { const l = seen(), i = l.findIndex((p) => p.id === now) + d; if (l[i]) open(l[i].id); }

function show() {
  const p = photo();
  if (!p) return v.close();
  const l = seen(), at = l.indexOf(p);
  $('#vname').textContent = p.name;
  $('#prev').disabled = at < 1; $('#next').disabled = at >= l.length - 1;
  const clean = p.status === 'cleaned', marking = marks !== null, on = busy();
  const c = document.createElement('div');
  c.className = 'compare' + (marking ? ' marking' : '');
  c.style.setProperty('--ratio', p.w / p.h);
  const img = (kind) => { const i = new Image(); i.src = src(p, kind); i.alt = ''; i.draggable = false; return i; };
  c.append(img(clean ? 'after' : 'before'));
  if (clean && !marking) {
    const old = document.createElement('div');
    old.className = 'old';
    old.append(img('before'), ...p.boxes.map(ring));
    const rule = document.createElement('div'); rule.className = 'rule';
    const range = document.createElement('input');
    Object.assign(range, { type: 'range', min: 0, max: 100, value: 50, ariaLabel: 'Move the line between the cleaned photo and the original' });
    c.append(old, rule, range);
  } else if (marking) {
    c.append(...marks.map(ring));
    drawOn(c);
  } else if (p.status === 'check') c.append(...p.boxes.map(ring));
  stage.replaceChildren(c);

  $('#look').hidden = marking; $('#mark').hidden = !marking;
  $('#save').hidden = !clean; $('#save').href = `${base}/${p.id}/download`;
  $('#yes').hidden = p.status !== 'check'; $('#yes').disabled = on;
  $('#circle').hidden = p.status === 'refused'; $('#circle').disabled = on;
  $('#circle').textContent = clean ? 'Something is left' : p.status === 'check' ? 'Circle it myself' : 'Circle the logo';
  $('#vsub').textContent = on ? 'Working on it' : p.note || (clean ? 'Cleaned on the left, original on the right' : p.status === 'check' ? 'Is the circled part the logo' : '');
  const peers = state.photos.filter((o) => (o.w >= o.h) === (p.w >= p.h) && (clean ? o.status === 'cleaned' : ['check', 'none'].includes(o.status))).length;
  $('#same').parentElement.hidden = peers < 2;
  $('#samecount').textContent = `Same spot on all ${peers} similar photos`;
  $('#remove').disabled = !marks?.length; $('#undo').disabled = !marks?.length;
  $('#verror').hidden = true;
}

function drawOn(c) {
  c.onpointerdown = (e) => {
    if (e.button || marks.length >= 6) return;
    e.preventDefault();
    c.setPointerCapture(e.pointerId);
    const r = c.getBoundingClientRect();
    const pos = (ev) => [Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width)), Math.min(1, Math.max(0, (ev.clientY - r.top) / r.height))];
    const [x0, y0] = pos(e);
    let live = null, box = null;
    c.onpointermove = (ev) => {
      const [x, y] = pos(ev);
      box = { x: Math.min(x, x0), y: Math.min(y, y0), w: Math.abs(x - x0), h: Math.abs(y - y0) };
      live?.remove(); live = ring(box); c.append(live);
    };
    c.onpointerup = c.onpointercancel = () => {
      c.onpointermove = null;
      if (box && box.w * r.width > 10 && box.h * r.height > 6) marks.push({ ...box, w: Math.max(box.w, .004), h: Math.max(box.h, .004) });
      show();
    };
  };
}

$('#circle').onclick = () => { marks = []; $('#same').checked = false; $('#whole').checked = false; show(); };
$('#undo').onclick = () => { marks.pop(); show(); };
$('#cancel').onclick = () => { marks = null; show(); };
$('#prev').onclick = () => step(-1);
$('#next').onclick = () => step(1);
$('#close').onclick = () => v.close();
v.onclose = () => { now = null; marks = null; };
v.onkeydown = (e) => {
  if (marks || e.target.type === 'range') return;
  if (e.key === 'ArrowLeft') step(-1);
  if (e.key === 'ArrowRight') step(1);
};
async function sendMarks(boxes, extra = {}) {
  try {
    state = await send(base + '/mark', { json: { photo: now, boxes, ...extra } });
    marks = null; draw(); show(); poll();
  } catch (e) { $('#verror').textContent = e.message; $('#verror').hidden = false; }
}
$('#remove').onclick = () => sendMarks(marks, { all: $('#same').checked && !$('#same').parentElement.hidden, whole: $('#whole').checked });
$('#yes').onclick = () => sendMarks(photo().boxes);

draw();
poll();
try { const lost = sessionStorage.getItem(base); if (lost) alertBar(lost); } catch {}
