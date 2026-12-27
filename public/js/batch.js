import { send, mark, hole, grip } from './common.js';

const $ = (s) => document.querySelector(s);
const root = $('#set');
const base = root.dataset.base;
let state = JSON.parse($('#state').textContent);
const src = (p, kind) => `${base}/${p.id}/${kind}?v=${p.v}`;
const plural = (n, w) => `${n} ${w}${n === 1 ? '' : 's'}`;
const busy = () => ['queued', 'working'].includes(state.status);

const MOST = 6; // areas on one photo, matched to the server

const groups = [
  ['check', 'Is this a logo', 'The app found lettering near the edge but is not sure it is a logo. Open a photo to change the area.'],
  ['cleaned', 'Logo removed', ''],
  ['none', 'No logo found', 'These are unchanged. If you can see a logo, open the photo and select it yourself.'],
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
  return ['No logo found', 'Open a photo and select the logo yourself'];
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
    words.innerHTML = '<h2><b></b><span></span></h2>';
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
  if (p.status === 'check') f.append(...p.boxes.map((b) => mark(b)));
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
let now = null, marks = null, pick = -1, built = '';
const seen = () => groups.flatMap(([s]) => state.photos.filter((p) => p.status === s)).filter((p) => !['waiting', 'failed'].includes(p.status));
const photo = () => state.photos.find((p) => p.id === now);
const frame = () => stage.querySelector('.compare');

function open(id) { now = id; marks = null; pick = -1; built = ''; if (!v.open) v.showModal(); show(); }
function step(d) { const l = seen(), i = l.findIndex((p) => p.id === now) + d; if (l[i]) open(l[i].id); }

function show() {
  const p = photo();
  if (!p) return v.close();
  const l = seen(), at = l.indexOf(p);
  $('#vname').textContent = p.name;
  $('#prev').disabled = at < 1; $('#next').disabled = at >= l.length - 1;
  const clean = p.status === 'cleaned', marking = marks !== null, on = busy();

  const key = `${p.id}|${p.v}|${clean}|${marking}`;
  if (key !== built) { built = key; stage.replaceChildren(build(p, clean, marking)); }
  if (marking) paint(p);

  $('#look').hidden = marking; $('#mark').hidden = !marking;
  $('#save').hidden = !clean; $('#save').href = `${base}/${p.id}/download`;
  $('#yes').hidden = p.status !== 'check'; $('#yes').disabled = on;
  $('#choose').hidden = p.status === 'refused'; $('#choose').disabled = on;
  $('#choose').textContent = clean ? 'Something is left' : p.status === 'check' ? 'Select it myself' : 'Select the logo';
  $('#vsub').textContent = on ? 'Working on it' : p.note || (clean ? 'Cleaned on the left, original on the right' : p.status === 'check' ? 'Is the marked part the logo' : '');
  const peers = state.photos.filter((o) => (o.w >= o.h) === (p.w >= p.h) && (clean ? o.status === 'cleaned' : ['check', 'none'].includes(o.status))).length;
  $('#same').parentElement.hidden = peers < 2;
  $('#samecount').textContent = `Same spot on all ${peers} similar photos`;
  $('#verror').hidden = true;
}

function build(p, clean, marking) {
  const c = document.createElement('div');
  c.className = marking ? 'compare marking' : 'compare';
  c.style.setProperty('--ratio', p.w / p.h);
  const img = (kind) => { const i = new Image(); i.src = src(p, kind); i.alt = ''; i.draggable = false; return i; };
  c.append(img(clean && !marking ? 'after' : 'before'));
  if (marking) {
    const dim = document.createElement('div'); dim.className = 'dim';
    const glass = document.createElement('div'); glass.className = 'glass'; glass.hidden = true;
    glass.style.backgroundImage = `url("${src(p, 'before')}")`;
    c.append(dim, glass);
    pointers(c, p);
  } else if (clean) {
    const old = document.createElement('div');
    old.className = 'old';
    old.append(img('before'), ...p.boxes.map((b) => mark(b)));
    const rule = document.createElement('div'); rule.className = 'rule';
    const range = document.createElement('input');
    Object.assign(range, { type: 'range', min: 0, max: 100, value: 50, ariaLabel: 'Move the line between the cleaned photo and the original' });
    c.append(old, rule, range);
  } else if (p.status === 'check') c.append(...p.boxes.map((b) => mark(b)));
  return c;
}

/* ---- selecting an area ---- */

// Draw the areas, dim what is outside them, and set the buttons to match
function paint(p = photo()) {
  const c = frame();
  if (!c) return;
  const r = c.getBoundingClientRect();
  for (const el of c.querySelectorAll('.mark')) el.remove();
  marks.forEach((b, i) => {
    const el = mark(b, true);
    el.dataset.i = i;
    if (i === pick) {
      el.classList.add('on');
      // the label and the button sit outside the box, so they flip when the edge is close
      if ((1 - b.y - b.h) * r.height < 32) el.classList.add('low');
      if (b.y * r.height < 44) el.classList.add('high');
      const x = document.createElement('button');
      x.type = 'button'; x.className = 'erase'; x.ariaLabel = 'Remove this area';
      x.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
      x.onclick = (e) => { e.stopPropagation(); drop(i); };
      const s = document.createElement('span');
      s.className = 'size';
      s.textContent = `${Math.round(b.w * p.w)} × ${Math.round(b.h * p.h)}`;
      el.append(x, s);
    }
    c.append(el);
  });
  c.querySelector('.dim').style.clipPath = hole(marks);
  const n = marks.length;
  $('#marked').textContent = !n ? 'Drag a box around the logo' : `${plural(n, 'area')} selected${n < MOST ? '' : ', the most allowed'}`;
  $('#remove').disabled = !n;
  $('#undo').disabled = !n;
}

function drop(i) {
  marks.splice(i, 1);
  pick = Math.min(pick, marks.length - 1);
  paint();
}

function tidy(b) {
  const w = Math.max(b.w, 0.004), h = Math.max(b.h, 0.004);
  return { x: grip(b.x, 0, 1 - w), y: grip(b.y, 0, 1 - h), w, h };
}

function pointers(c, p) {
  c.onpointerdown = (e) => {
    if (e.button || e.target.closest('.erase')) return;
    const held = e.target.closest('.mark');
    const pull = e.target.dataset.grip;
    if (!held && marks.length >= MOST) return;
    e.preventDefault();
    c.setPointerCapture(e.pointerId);
    const r = c.getBoundingClientRect();
    const at = (ev) => [grip((ev.clientX - r.left) / r.width), grip((ev.clientY - r.top) / r.height)];
    const [sx, sy] = at(e);
    let i, anchor = null, from = null, fresh = false;

    if (pull) {
      i = +held.dataset.i;
      const b = marks[i];
      anchor = [pull.includes('e') ? b.x : b.x + b.w, pull.includes('s') ? b.y : b.y + b.h];
    } else if (held) {
      i = +held.dataset.i;
      from = { ...marks[i], gx: sx, gy: sy };
    } else {
      fresh = true;
      i = marks.length;
      marks.push({ x: sx, y: sy, w: 0, h: 0 });
      anchor = [sx, sy];
    }
    pick = i;
    c.classList.add('live');
    paint(p);
    loupe(c, r, sx, sy);

    c.onpointermove = (ev) => {
      const [x, y] = at(ev);
      marks[i] = anchor
        ? { x: Math.min(x, anchor[0]), y: Math.min(y, anchor[1]), w: Math.abs(x - anchor[0]), h: Math.abs(y - anchor[1]) }
        : { w: from.w, h: from.h, x: grip(from.x + x - from.gx, 0, 1 - from.w), y: grip(from.y + y - from.gy, 0, 1 - from.h) };
      paint(p);
      loupe(c, r, x, y);
    };
    c.onpointerup = c.onpointercancel = () => {
      c.onpointermove = c.onpointerup = c.onpointercancel = null;
      c.classList.remove('live');
      c.querySelector('.glass').hidden = true;
      const b = marks[i];
      const tiny = b.w * r.width < 12 || b.h * r.height < 12;
      if (tiny && fresh) { marks.splice(i, 1); pick = -1; }
      else if (tiny) marks[i] = tidy({ ...b, w: Math.max(b.w, 12 / r.width), h: Math.max(b.h, 12 / r.height) });
      else marks[i] = tidy(b);
      paint(p);
    };
  };
}

// A loupe, so a fingertip does not hide the thing it is drawing around
function loupe(c, r, x, y) {
  const g = c.querySelector('.glass');
  const size = g.offsetWidth || 112, half = size / 2, zoom = 2.6;
  g.style.backgroundSize = `${r.width * zoom}px ${r.height * zoom}px`;
  g.style.backgroundPosition = `${half - x * r.width * zoom}px ${half - y * r.height * zoom}px`;
  const px = x * r.width, py = y * r.height;
  const above = py > size + 24;
  g.style.left = `${grip(px - half, 8, r.width - size - 8)}px`;
  g.style.top = `${above ? py - size - 24 : Math.min(py + 24, r.height - size - 8)}px`;
  g.hidden = false;
}

function nudge(dx, dy, far) {
  if (pick < 0) return;
  const r = frame()?.getBoundingClientRect();
  if (!r) return;
  const by = far ? 10 : 1;
  const b = marks[pick];
  marks[pick] = tidy({ ...b, x: b.x + dx * by / r.width, y: b.y + dy * by / r.height });
  paint();
}

$('#choose').onclick = () => { marks = []; pick = -1; $('#same').checked = false; $('#whole').checked = false; show(); };
$('#undo').onclick = () => { marks.pop(); pick = marks.length - 1; paint(); };
const stopMarking = () => { marks = null; pick = -1; show(); };
$('#cancel').onclick = stopMarking;
$('#prev').onclick = () => step(-1);
$('#next').onclick = () => step(1);
$('#close').onclick = () => v.close();
v.onclose = () => { now = null; marks = null; pick = -1; built = ''; };
// Escape leaves the selection first, and only closes the photo once there is nothing to leave
v.oncancel = (e) => { if (marks) { e.preventDefault(); stopMarking(); } };
v.onkeydown = (e) => {
  if (e.target.type === 'range') return;
  if (marks) {
    if (e.key === 'Escape') return;
    if ((e.key === 'Delete' || e.key === 'Backspace') && pick >= 0) { e.preventDefault(); return drop(pick); }
    const by = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
    if (by && pick >= 0) { e.preventDefault(); nudge(by[0], by[1], e.shiftKey); }
    return;
  }
  if (e.key === 'ArrowLeft') step(-1);
  if (e.key === 'ArrowRight') step(1);
};
async function sendMarks(boxes, extra = {}) {
  try {
    state = await send(base + '/mark', { json: { photo: now, boxes, ...extra } });
    marks = null; pick = -1; built = ''; draw(); show(); poll();
  } catch (e) { $('#verror').textContent = e.message; $('#verror').hidden = false; }
}
$('#remove').onclick = () => sendMarks(marks, { all: $('#same').checked && !$('#same').parentElement.hidden, whole: $('#whole').checked });
$('#yes').onclick = () => sendMarks(photo().boxes);

draw();
poll();
try { const lost = sessionStorage.getItem(base); if (lost) alertBar(lost); } catch {}
