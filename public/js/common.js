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

// A loop drawn by hand, stretched around whatever it circles
export function ring(box) {
  const p = Math.min(.02, box.h * .25);
  const el = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  el.setAttribute('class', 'ring');
  el.setAttribute('viewBox', '0 0 100 100');
  el.setAttribute('preserveAspectRatio', 'none');
  el.setAttribute('aria-hidden', 'true');
  el.style.cssText = `left:${(box.x - p) * 100}%;top:${(box.y - p) * 100}%;width:${(box.w + 2 * p) * 100}%;height:${(box.h + 2 * p) * 100}%`;
  el.innerHTML = '<path d="M62 5C34-1 6 12 2 44c-4 34 24 53 52 53 30 0 47-22 45-51C97 17 72 3 40 5c-8 1-14 3-19 6"/>';
  return el;
}

document.addEventListener('input', (e) => {
  const c = e.target.closest?.('.compare');
  if (c && e.target.type === 'range') c.style.setProperty('--at', e.target.value + '%');
});
