// Shared by the home page and the photo page
export const token = document.querySelector('meta[name=csrf-token]').content;

export async function send(url, { method = 'POST', json, form, signal } = {}) {
  let r;
  try {
    r = await fetch(url, {
      method, signal,
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, ...(json ? { 'Content-Type': 'application/json' } : {}) },
      body: json ? JSON.stringify(json) : form,
    });
  } catch {
    throw Object.assign(new Error('The connection dropped. Check your internet and try again.'), { offline: true });
  }
  const data = await r.json().catch(() => ({}));
  if (!r.ok) {
    const first = data.errors && Object.values(data.errors)[0]?.[0];
    const known = { 413: 'This file is larger than the server allows.', 419: 'This page was open for a long time. Reload it and try again.', 429: 'Too many requests. Wait a minute and try again.' };
    throw Object.assign(new Error(first || known[r.status] || data.message || 'Something went wrong. Try again.'), { status: r.status });
  }
  return data;
}

// A marked area on a photo. It only ever means "a logo is here".
// The corners are a retoucher's crop marks; in grab mode they are the handles you pull.
export function mark(box, grab = false) {
  const el = document.createElement('div');
  el.className = grab ? 'mark grab' : 'mark';
  el.setAttribute('aria-hidden', 'true');
  for (const at of ['nw', 'ne', 'se', 'sw']) {
    const c = document.createElement('span');
    c.className = 'corner ' + at;
    if (grab) c.dataset.grip = at;
    el.append(c);
  }
  place(el, box);
  return el;
}

export function place(el, b) {
  el.style.left = b.x * 100 + '%';
  el.style.top = b.y * 100 + '%';
  el.style.width = b.w * 100 + '%';
  el.style.height = b.h * 100 + '%';
}

// Everything outside the marked areas goes dim, so the photo shows what will be repainted
export function hole(boxes) {
  const n = (v) => (Math.min(1, Math.max(0, v)) * 100).toFixed(3) + '%';
  let d = '0% 0%, 100% 0%, 100% 100%, 0% 100%, 0% 0%';
  for (const b of boxes) {
    const [x1, y1, x2, y2] = [n(b.x), n(b.y), n(b.x + b.w), n(b.y + b.h)];
    d += `, ${x1} ${y1}, ${x1} ${y2}, ${x2} ${y2}, ${x2} ${y1}, ${x1} ${y1}, 0% 0%`;
  }
  return `polygon(evenodd, ${d})`;
}

export const grip = (n, lo = 0, hi = 1) => Math.min(hi, Math.max(lo, n));

document.addEventListener('input', (e) => {
  const c = e.target.closest?.('.compare');
  if (c && e.target.type === 'range') c.style.setProperty('--at', e.target.value + '%');
});
