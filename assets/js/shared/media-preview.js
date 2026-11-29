(() => {
  if (window.meelPreviewInstalled) return;
  window.meelPreviewInstalled = true;
  let current;
  const hover = matchMedia('(hover:hover) and (pointer:fine) and (prefers-reduced-motion:no-preference)');

  function stop() {
    if (!current) return;
    const job = current;
    current = null;
    clearTimeout(job.timer);
    job.abort.abort();
    job.canvas?.remove();
    delete job.node.dataset.previewActive;
  }

  function begin(node) {
    stop();
    current = { node, abort: new AbortController() };
    return current;
  }

  async function storyboard(job) {
    if (current !== job || job.started) return;
    job.started = true;
    try {
      const frame = job.node.querySelector('[data-storyboard-frame]');
      const url = job.node.dataset.storyboard;
      const options = { signal: job.abort.signal };
      const response = await fetch(url, options);
      if (!response.ok) throw Error();
      const frames = Array.from((await response.text()).matchAll(/^thumb_sprite\.webp#xywh=(\d+),(\d+),(\d+),(\d+)\s*$/gm),
        match => match.slice(1).map(Number));
      if (current !== job) return;
      if (!frames.length) throw Error();
      const image = await fetch(url + '&image=1', options);
      if (!image.ok) throw Error();
      const bitmap = await createImageBitmap(await image.blob());
      if (current !== job) { bitmap.close(); return; }
      job.abort.signal.addEventListener('abort', () => bitmap.close(), { once:true });
      const canvas = document.createElement('canvas');
      canvas.setAttribute('aria-hidden', 'true');
      job.canvas = canvas;
      frame.insertBefore(canvas, frame.querySelector('a'));
      const count = Math.min(6, frames.length);
      let i = 0;
      function draw() {
        if (current !== job) return;
        if (i === count) { stop(); return; }
        const [x,y,w,h] = frames[Math.round(i * (frames.length - 1) / Math.max(1, count - 1))];
        if (!w || !h || x + w > bitmap.width || y + h > bitmap.height) {
          stop();
          return;
        }
        canvas.width = w;
        canvas.height = h;
        canvas.getContext('2d').drawImage(bitmap, x,y,w,h, 0,0,w,h);
        job.node.dataset.previewActive = 'true';
        i++;
        job.timer = setTimeout(draw, 500);
      }
      draw();
    } catch {
      if (current === job) stop();
    }
  }

  document.addEventListener('pointerover', e => {
    const node = e.target.closest('[data-storyboard]');
    if (!node || !hover.matches || e.pointerType === 'touch' || node.contains(e.relatedTarget)) return;
    const job = begin(node);
    job.timer = setTimeout(() => storyboard(job), 400);
  });
  document.addEventListener('pointerout', e => {
    if (e.pointerType === 'touch') return;
    const node = current?.node;
    if (node?.hasAttribute('data-storyboard') && node.contains(e.target) && !node.contains(e.relatedTarget)) stop();
  });

  document.addEventListener('click', e => {
    const button = e.target.closest('.meel-story-button');
    if (button) {
      const node = button.closest('[data-storyboard]');
      if (!node) return;
      const job = current?.node === node ? current : begin(node);
      if (!job.started) clearTimeout(job.timer);
      storyboard(job);
    } else if (e.target.closest('.video-card a')) stop();
  }, true);
  document.addEventListener('keydown', e => { if (e.key === 'Escape') stop(); });
  document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); });
  window.addEventListener('pagehide', stop);
  new MutationObserver(() => {
    if (current && !current.node.isConnected) stop();
  }).observe(document.documentElement, { childList:true, subtree:true });
})();
