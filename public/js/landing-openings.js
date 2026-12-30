// The small working parts of the openings on offer. Goes when one is picked.
(() => {
  const app = document.querySelector('[data-op-app]'), pair = document.querySelector('[data-op-pair]');
  if (app) {
    const ring = app.querySelector('circle + circle'), yes = app.querySelector('.yes'), no = app.querySelector('.no'), two = app.querySelector('.two'), said = app.querySelector('[data-op-said]');
    const show = (done) => { app.querySelector('[data-op-share]').textContent = `${done * 2}%`; app.querySelector('[data-op-count]').textContent = done; ring.style.strokeDashoffset = 100 - done * 2; };
    yes.addEventListener('click', () => { two.className = 'two said'; yes.textContent = 'Approved'; said.textContent = 'Thank you. The team has been told.'; show(34); });
    no.addEventListener('click', () => { two.className = 'two said-no'; yes.textContent = 'Approve'; said.textContent = "Tell us what to change, and we'll get on it."; show(33); });
  }
  if (pair && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const wait = [1500, 1500, 2200, 1700, 3600];
    let step = 0;
    const next = () => { if (!document.hidden) { pair.dataset.step = step; step = (step + 1) % 5; } setTimeout(next, wait[(step + 4) % 5]); };
    next();
  }
})();
