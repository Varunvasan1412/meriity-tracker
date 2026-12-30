// The landing page's one long shot: the visitor's scroll flies a camera through the city (city.ts), and one request goes from a client's
// screen to the team's screen and back for approval. Without this file, or where it decides not to run, the page is a set of still pictures
// with the same words and the same screens, all of them finished. Build: see DESIGN.md, "Landing page".
import { NoColorSpace, Texture, TextureLoader } from "three";
import "./day";
import { createCity, type City, type Pose, type Wave } from "./city";

const root = document.documentElement;
const page = document.querySelector<HTMLElement>(".land")!;
const canvas = document.querySelector<HTMLCanvasElement>(".sky canvas")!;
const scenes = [...document.querySelectorAll<HTMLElement>("[data-scene]")];
const panels = [...document.querySelectorAll<HTMLElement>("[data-panel]")];
const approve = document.querySelector<HTMLButtonElement>("[data-approve]")!;
const card = document.querySelector<HTMLElement>("[data-approval]")!;

const clamp = (v: number, a = 0, b = 1) => Math.min(b, Math.max(a, v));
const smooth = (a: number, b: number, v: number) => { const t = clamp((v - a) / (b - a)); return t * t * (3 - 2 * t); };

// ---- the camera's path: one row per moment, eased so it never overshoots a stop ----
type Key = [at: number, x: number, y: number, z: number, yaw: number, pitch: number];

function pathThrough(keys: Key[]) {
  const n = keys.length;
  const slopes = keys.map(() => [0, 0, 0, 0, 0]);
  for (let c = 0; c < 5; c++) {
    const d = keys.slice(1).map((k, i) => (k[c + 1] - keys[i][c + 1]) / (k[0] - keys[i][0]));
    for (let i = 1; i < n - 1; i++) {
      const h0 = keys[i][0] - keys[i - 1][0], h1 = keys[i + 1][0] - keys[i][0];
      slopes[i][c] = d[i - 1] * d[i] <= 0 ? 0 : (3 * (h0 + h1)) / ((2 * h1 + h0) / d[i - 1] + (h1 + 2 * h0) / d[i]);
    }
  }
  return (at: number): Pose => {
    let i = 0;
    while (i < n - 2 && at > keys[i + 1][0]) i++;
    const a = keys[i], b = keys[i + 1], h = b[0] - a[0], t = clamp((at - a[0]) / h);
    const v = [0, 1, 2, 3, 4].map((c) =>
      (2 * t ** 3 - 3 * t * t + 1) * a[c + 1] + (t ** 3 - 2 * t * t + t) * h * slopes[i][c] + (3 * t * t - 2 * t ** 3) * b[c + 1] + (t ** 3 - t * t) * h * slopes[i + 1][c]);
    return { x: v[0], y: v[1], z: v[2], yaw: v[3], pitch: v[4] };
  };
}

function plan(city: City, upright: boolean) {
  const [one, two] = city.screens;
  const a = city.reach(0, upright ? 0.88 : 0.6, upright ? 0.58 : 0.78), b = city.reach(1, upright ? 0.88 : 0.6, upright ? 0.58 : 0.78);
  const aside = upright ? 0 : 0.165, above = upright ? 0.16 : 0.035;
  const near = [one.centre.x - a.viewWidth * aside, one.centre.y + a.viewHeight * above, one.centre.z + a.distance];
  const desk = [two.centre.x - b.distance, two.centre.y + b.viewHeight * above, two.centre.z - b.viewWidth * aside];
  return pathThrough([
    [0, -14, 10, 330, upright ? 3 : -6, upright ? 7 : 7.5],
    [0.6, -9, 6, 262, upright ? 2 : -3, 5.5],
    [1.05, -2, 5, 130, 0, 4.4],
    [1.5, 0, 8, -20, 0, 5],
    [1.85, 0, 17, -150, 0, 6.5],
    [2.12, near[0], near[1], near[2], 0, 0],
    [2.8, near[0], near[1], near[2] - 1.5, 0, 0],
    [2.97, 4, near[1] - 2, -276, 38, 0],
    [3.17, desk[0], desk[1], desk[2], 90, 0],
    [3.82, desk[0] + 1.5, desk[1], desk[2], 90, 0],
    [3.94, 60, 74, -289, 66, -3],
    [4.03, 14, 118, -272, 34, -10],
    [4.12, 0, 168, -180, 10, -17],
    [4.24, 0, 214, 10, 0, -20],
    [5, 0, 232, 70, 0, -19],
    [5.7, 0, 190, 180, 0, -15],
    [6, -14, 11, 330, upright ? 3 : -6, upright ? 7 : 7.5],
  ]);
}

// ---- what the screens show, as a function of where the visitor is ----
const typed = document.querySelector<HTMLElement>("[data-typed]")!;
const words = typed.textContent!.trim();
const stepsOf = (el: Element, now: number) => el.querySelectorAll<HTMLElement>("[data-at]").forEach((s) => s.classList.toggle("on", now >= Number(s.dataset.at)));
const rings = [...document.querySelectorAll<HTMLElement>("[data-ring]")].map((el) => {
  const [from, to, a, b] = el.dataset.ring!.split(" ").map(Number);
  return { arc: el.querySelector("circle:last-of-type") as SVGCircleElement, label: el.querySelector("b"), from, to, a, b };
});

function act(at: number) {
  const chars = Math.round(clamp((at - 2.16) / 0.26) * words.length);
  if (typed.textContent!.length !== chars) typed.textContent = words.slice(0, chars);
  panels.forEach((p) => stepsOf(p, at));
  rings.forEach((r) => {
    const v = r.from + (r.to - r.from) * smooth(r.a, r.b, at);
    r.arc.style.strokeDashoffset = String(100 - v);
    if (r.label) r.label.textContent = `${Math.round(v)}%`;
  });
}

// ---- lights that answer to what happened: they run on time, not on scroll ----
class Happening {
  since = -1;
  constructor(private at: number, private x: number, private z: number, private reach: number, private speed: number, private strength: number) {}
  update(at: number, now: number) {
    if (this.since < 0 && at >= this.at) this.since = now;
    if (this.since >= 0 && at < this.at - 0.35) this.since = -1;
  }
  start(now: number) { if (this.since < 0) this.since = now; }
  wave(now: number): Wave | null {
    if (this.since < 0) return null;
    const t = now - this.since;
    return { x: this.x, z: this.z, radius: this.reach * (1 - Math.exp(-t * this.speed / this.reach)) + t * 6, strength: this.strength, front: Math.exp(-((t * this.speed / this.reach / 1.5) ** 2)) };
  }
}

// Some browsers draw 3D without a graphics card and don't say so when asked; that would crawl.
function drawnByHand() {
  const gl = document.createElement("canvas").getContext("webgl2"), info = gl?.getExtension("WEBGL_debug_renderer_info");
  const name = info ? String(gl!.getParameter(info.UNMASKED_RENDERER_WEBGL)) : "";
  gl?.getExtension("WEBGL_lose_context")?.loseContext();
  return !gl || /swiftshader|llvmpipe|softpipe|basic render/i.test(name);
}

async function fly() {
  if (drawnByHand()) throw new Error("no graphics card");
  const upright = innerWidth < innerHeight || innerWidth < 760;
  const small = matchMedia("(pointer: coarse)").matches || innerWidth < 760;
  const load = (src: string) => new Promise<Texture>((ok, no) => new TextureLoader().load(src, (t) => { t.colorSpace = NoColorSpace; t.anisotropy = 8; ok(t); }, undefined, no));
  root.classList.add("fly");                                                   // the canvas needs its size before it can be drawn on
  const pictures = await Promise.all(panels.map((p) => load(upright ? p.dataset.tall! : p.dataset.wide!)));
  const city = createCity(canvas, { lite: small, upright, pictures });
  // Laptop graphics can fill about a million and a half pixels sixty times a second; a bigger window is drawn a little softer.
  let scale = Math.min(1, Math.sqrt(1.5e6 / (innerWidth * innerHeight * Math.min(devicePixelRatio || 1, 1.5) ** 2)));
  city.resize(scale);
  await city.prepare();

  let route = plan(city, upright);
  let marks: number[] = [];
  const measure = () => { marks = scenes.map((s) => s.getBoundingClientRect().top + scrollY); };
  const where = () => {
    let i = 0;
    while (i < marks.length - 2 && scrollY >= marks[i + 1]) i++;
    return clamp(i + (scrollY - marks[i]) / (marks[i + 1] - marks[i]), 0, scenes.length - 1);
  };
  measure();

  const received = new Happening(2.56, 0, -326, 150, 130, 0.72);
  const finished = new Happening(3.62, 196, -290, 190, 150, 0.85);
  const approved = new Happening(4.46, 0, -300, 1500, 420, 3);
  let at = where(), begun = performance.now() / 1000, last = begun, spent = 0, frames = 0, before = 0, settled = false;
  const aim = { x: 0, y: 0 }, sway = { x: 0, y: 0 };
  const notes = [...document.querySelectorAll<HTMLElement>(".m-note")], plate = document.querySelector<HTMLElement>(".plate")!, legs = [...plate.querySelectorAll<HTMLElement>("li")];
  let visible = true, raf = 0, telling = -2;
  const cover = document.querySelector<HTMLElement>(".day")!;
  const covered = () => { const r = cover.getBoundingClientRect(); return r.top < -innerWidth * 0.08 && r.bottom > innerHeight * 1.12 + innerWidth * 0.08; };

  approve.addEventListener("click", () => approved.start(performance.now() / 1000));

  const step = (ms: number) => {
    raf = requestAnimationFrame(step);
    const now = ms / 1000, dt = clamp(now - last, 0.001, 0.1);
    // Draw smaller, never slower, when a computer can't keep up. If smaller doesn't help, the wait is elsewhere, so the sharp picture comes back.
    if (!settled && now - begun > 2 && now - last < 0.25) {                    // a longer gap is a page in the background
      spent += now - last;
      if (++frames === 45) {
        const mean = spent / frames;
        if (before && mean > before * 0.9) { scale /= 0.8; settled = true; city.resize(scale); }
        else if (mean > 0.021 && scale > 0.45) { before = mean; scale *= 0.8; city.resize(scale); }
        else before = 0;
        spent = frames = 0;
      }
    }
    last = now;
    const to = where();
    at += (to - at) * (1 - Math.exp(-dt * 5.5));
    if (Math.abs(to - at) < 0.0004) at = to;
    sway.x += (aim.x - sway.x) * (1 - Math.exp(-dt * 3)); sway.y += (aim.y - sway.y) * (1 - Math.exp(-dt * 3));

    const t = now - begun;
    [received, finished, approved].forEach((h) => h.update(at, now));
    const wake = 1 - (1 - clamp(t / 3.4)) ** 2.4;
    const waves = [approved.wave(now), finished.wave(now) ?? received.wave(now)].map((w) => w ?? { x: 0, z: 0, radius: 0, strength: 0, front: 0 });
    const pose = route(at);
    const drift = 1 - smooth(1.4, 2.05, at) + smooth(4.1, 4.4, at);          // the camera breathes, except in front of a screen
    pose.y += Math.sin(t * 0.8) * 0.08 * drift; pose.x += Math.sin(t * 0.11) * 5 * drift * (at < 1 || at > 4.3 ? 1 - smooth(0.4, 1, at) + smooth(4.3, 6, at) : 0);
    const sent = smooth(2.1, 2.12, at);
    if (!covered()) city.draw({
      time: t, pose, light: wake * (0.72 + 0.08 * smooth(0.4, 2, at) + 0.12 * smooth(2.6, 3.8, at)), waves,
      request: [clamp((at - 0.35) / 1.72) * 1.02 + sent * 0.6, at < 2.5 ? -1 : (at - 2.74) / 0.36],
      sway,
    });

    act(at);
    // The real panels take over from their pictures once nothing stands in front of them.
    const seen = [smooth(1.98, 2.05, at) * (1 - smooth(2.93, 2.97, at)), smooth(3.02, 3.09, at) * (1 - smooth(3.9, 3.95, at))];
    panels.forEach((p, i) => {
      p.style.visibility = seen[i] > 0.001 ? "visible" : "hidden";
      if (seen[i] > 0.001) { p.style.opacity = seen[i].toFixed(3); p.style.transform = city.over(i, p.offsetWidth, p.offsetHeight); }
    });
    const done = approved.since >= 0;
    if (card.classList.contains("done") !== done) { card.classList.toggle("done", done); approve.disabled = done; }
    // The headline and the ending fade in the sky; between them one card tells the story, and only its words change.
    [scenes[0], scenes[6]].forEach((s, i) => {
      const inn = i ? smooth(5.86, 5.97, at) : 1, out = i ? 0 : smooth(0.4, 0.72, at), show = inn * (1 - out);
      s.style.setProperty("--show", show.toFixed(3));
      s.style.setProperty("--shift", (((1 - inn) - out) * 60).toFixed(1) + "px");
      s.classList.toggle("off", show < 0.02);
    });
    const part = at < 0.9 || at >= 4.96 ? -1 : at < 2.02 ? 0 : at < 2.92 ? 1 : at < 3.96 ? 2 : 3;
    if (part !== telling) {
      telling = part;
      notes.forEach((n, i) => { n.classList.toggle("on", i === part); n.classList.toggle("later", i > part); });
      plate.classList.toggle("on", part >= 0);
      if (part >= 0) plate.style.setProperty("--tall", `${notes[part].offsetHeight}px`);
    }
    [clamp((at - 1) / 1.6), clamp((at - 2.86) / 0.8), done ? 1 : 0].forEach((v, i) => { legs[i].style.setProperty("--go", `${Math.round(v * 100)}%`); legs[i].classList.toggle("on", v > 0); });
  };
  const run = () => { cancelAnimationFrame(raf); if (visible && !document.hidden) { last = performance.now() / 1000; spent = frames = 0; raf = requestAnimationFrame(step); } };
  run();
  requestAnimationFrame(() => requestAnimationFrame(() => root.classList.add("flying")));

  let wide = innerWidth;
  addEventListener("resize", () => {
    // Phones change height as their toolbars hide; the canvas is sized for the tallest view, so only a new width needs work.
    if (small && innerWidth === wide) return;
    wide = innerWidth;
    if ((innerWidth < innerHeight || innerWidth < 760) !== upright) { location.reload(); return; }
    city.resize(scale); route = plan(city, upright); measure();
  });
  document.fonts?.ready.then(measure);
  document.addEventListener("visibilitychange", run);
  new IntersectionObserver(([e]) => { visible = e.isIntersecting; run(); }).observe(document.querySelector(".journey")!);
  if (matchMedia("(pointer: fine)").matches) addEventListener("pointermove", (e) => { aim.x = (e.clientX / innerWidth) * 2 - 1; aim.y = (e.clientY / innerHeight) * 2 - 1; }, { passive: true });
  canvas.addEventListener("webglcontextlost", () => { cancelAnimationFrame(raf); root.classList.remove("fly", "flying"); panels.forEach((p) => p.removeAttribute("style")); finish(); });
}

const saving = (navigator as { connection?: { saveData?: boolean } }).connection?.saveData;
const finish = () => { panels.forEach((p) => stepsOf(p, 9)); typed.textContent = words; rings.forEach((r) => { r.arc.style.strokeDashoffset = String(100 - r.to); if (r.label) r.label.textContent = `${r.to}%`; }); };
if (page && !saving && !matchMedia("(prefers-reduced-motion: reduce)").matches && !matchMedia("(forced-colors: active)").matches) {
  fly().catch(() => { root.classList.remove("fly", "flying"); finish(); });   // no graphics card, or an old browser: the still pictures stay
} else finish();
// The still page can be approved too.
approve.addEventListener("click", () => { if (!root.classList.contains("fly")) { card.classList.add("done"); approve.disabled = true; } });
