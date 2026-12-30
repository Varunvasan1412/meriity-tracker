// The Meriity mark above the sign-in form, built from small tiles like the one on the website. Only the sign-in pages load this.
(() => {
  const canvas = document.querySelector("[data-wall]");
  const card = document.querySelector(".auth-card");
  const pen = canvas?.getContext("2d");
  if (!pen || !card) return;
  const ROWS = 6; // how thick each chevron is, in tiles
  const GAP = 3; // rows left empty between the two chevrons
  const SLOPE = 0.56;
  const still = matchMedia("(prefers-reduced-motion: reduce)").matches || canvas.hasAttribute("data-still");
  const started = performance.now();
  const light = { x: 0.74, y: 0.3 };
  let W, H, tiles, waiting;

  // Where the words of the form are, so that no tile sits behind them.
  const taken = () => {
    const at = canvas.getBoundingClientRect();
    return [...card.children].map((el) => {
      const words = document.createRange();
      words.selectNodeContents(el);
      const r = (el.tagName === "H1" ? words : el).getBoundingClientRect();
      return [r.left - at.left - 18, r.top - at.top - 14, r.right - at.left + 18, r.bottom - at.top + 14];
    });
  };

  const build = () => {
    const box = canvas.getBoundingClientRect();
    const sharp = Math.min(devicePixelRatio || 1, 2);
    [W, H] = [box.width, box.height];
    canvas.width = W * sharp;
    canvas.height = H * sharp;
    pen.setTransform(sharp, 0, 0, sharp, 0, 0);
    // The mark fills the space above the form. Its arms slope down past the sides of the form, so the widest words set the
    // size, and when two chevrons would be tiny, one is drawn.
    const small = W < 760;
    const head = small ? 84 : 30;
    const reach = W * 0.44;
    const words = taken();
    const room = Math.min(...words.map(([l, t, r]) => t - head - Math.min((r - l) / 2, reach) * SLOPE));
    const fit = (rows) => Math.min(small ? W / 30 : W / 74, room / (rows + 1));
    const marks = fit(ROWS * 2 + GAP) >= 8 ? 2 : 1;
    const tall = marks === 2 ? ROWS * 2 + GAP : ROWS;
    const s = Math.max(6, fit(tall));
    const top = head + Math.max(0, room - (tall + 1) * s) * 0.4 + s / 2;
    const cols = Math.floor(reach / s);
    tiles = [];
    for (let mark = 0; mark < marks; mark++) {
      for (let i = -cols; i <= cols; i++) {
        for (let row = 0; row < ROWS; row++) {
          const x = W / 2 + i * s;
          const y = top + (mark * (ROWS + GAP) + Math.round(Math.abs(i) * SLOPE) + row) * s;
          if (y > H || words.some(([l, t, r, b]) => x + s / 2 > l && x - s / 2 < r && y + s / 2 > t && y - s / 2 < b)) continue;
          const turn = Math.random() * Math.PI * 2;
          const far = 300 + Math.random() * 900;
          tiles.push({ x, y, s, dx: Math.cos(turn) * far, dy: Math.sin(turn) * far, late: Math.random() * 0.35, shade: Math.random() * 9, coral: (mark ? [0.8, 0.3, 0.08] : [1, 0.8, 0.42, 0.16, 0.05])[row] || 0 });
        }
      }
    }
  };

  const draw = () => {
    waiting = false;
    const time = still ? 9 : (performance.now() - started) / 1100;
    const [lx, ly] = [light.x * W, light.y * Math.min(H, innerHeight)];
    pen.clearRect(0, 0, W, H);
    const glow = pen.createRadialGradient(lx, ly, 0, lx, ly, 430);
    glow.addColorStop(0, "rgba(255,255,255,.15)");
    glow.addColorStop(1, "rgba(255,255,255,0)");
    pen.fillStyle = glow;
    pen.fillRect(0, 0, W, H);
    for (const t of tiles) {
      const there = 1 - (1 - Math.min(1, Math.max(0, (time - t.late) / 0.65))) ** 4;
      const [x, y] = [t.x + t.dx * (1 - there), t.y + t.dy * (1 - there)];
      const lit = Math.max(0, 1 - Math.hypot(x - lx, y - ly) / 360);
      const grey = 26 + t.shade + lit * lit * 150;
      const face = [215 + lit * 36, 58 + lit * 50, 66 + lit * 48].map((v) => grey * (1 - t.coral) + v * t.coral);
      const size = t.s - Math.max(1, t.s * 0.13);
      const [l, u] = [x - size / 2, y - size / 2];
      pen.globalAlpha = 0.15 + 0.85 * there;
      pen.fillStyle = `rgb(${face.map((v) => v * 0.42)})`;
      pen.fillRect(l, u + t.s * 0.15, size, size);
      pen.fillStyle = `rgb(${face})`;
      pen.fillRect(l, u, size, size * 0.92);
      pen.fillStyle = `rgba(255,255,255,${0.1 + lit * 0.45 + t.coral * 0.16})`;
      pen.fillRect(l, u, size, Math.max(1, t.s * 0.07));
    }
    pen.globalAlpha = 1;
    if (time < 1.05) next();
  };
  const next = () => {
    if (!waiting) requestAnimationFrame(draw);
    waiting = true;
  };
  const again = () => {
    build();
    next();
  };

  again();
  document.fonts?.ready.then(again);
  new ResizeObserver(again).observe(document.body);
  addEventListener("pointermove", (e) => {
    if (e.pointerType === "touch") return;
    light.x = e.clientX / innerWidth;
    light.y = e.clientY / innerHeight;
    next();
  });
})();
