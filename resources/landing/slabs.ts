// The three coloured slabs of the landing page: they come in as they are reached, and each has something to try. None of it needs the city.
const calm = matchMedia("(prefers-reduced-motion: reduce)").matches;
const slabs = [...document.querySelectorAll<HTMLElement>(".slab")];

// ---- the project you can drag through ----
const scrub = document.querySelector<HTMLElement>("[data-scrub]")!;
const slider = scrub.querySelector("input")!, figure = scrub.querySelector("[data-value]")!, parts = [...scrub.querySelectorAll("li")];
function show(value: number) {
  slider.value = String(value);
  slider.style.setProperty("--at", `${value}%`);
  figure.textContent = String(Math.round(value));
  const reached = (value / 100) * parts.length;
  parts.forEach((li, i) => { li.classList.toggle("done", reached >= i + 1 || value >= 100); li.classList.toggle("doing", reached > i && reached < i + 1); });
}
let touched = false;
slider.addEventListener("pointerdown", () => { touched = true; });
slider.addEventListener("input", () => { touched = true; show(Number(slider.value)); });
show(66);

// ---- one list, two screens ----
const pair = document.querySelector<HTMLElement>("[data-pair]")!;
const ticks = [...pair.querySelectorAll("button")], wire = pair.querySelector(".wire")!, phone = pair.querySelector(".phone")!;
function tell(button: HTMLButtonElement) {
  const on = button.getAttribute("aria-pressed") !== "true";
  button.setAttribute("aria-pressed", String(on));
  wire.classList.remove("go"); void (wire as SVGElement).getBoundingClientRect(); wire.classList.add("go");
  setTimeout(() => {
    const done = ticks.filter((b) => b.getAttribute("aria-pressed") === "true").length, share = (done / ticks.length) * 100;
    phone.querySelector<SVGCircleElement>("circle:last-of-type")!.style.strokeDashoffset = String(100 - share);
    phone.querySelector("b")!.textContent = `${share}%`;
    phone.querySelector("strong")!.textContent = `${done} of ${ticks.length} done`;
    phone.querySelector("small")!.textContent = `${button.textContent} was ${on ? "finished" : "opened again"}`;
  }, calm ? 0 : 380);
}
let tried = false;
ticks.forEach((b) => b.addEventListener("click", () => { tried = true; tell(b); }));

// ---- coming into view ----
const over = (ms: number, draw: (t: number) => void) => {
  const from = performance.now();
  const step = (now: number) => { const t = Math.min(1, (now - from) / ms); draw(1 - (1 - t) ** 3); if (t < 1) requestAnimationFrame(step); };
  requestAnimationFrame(step);
};
const arrive: Record<string, () => void> = {
  progress: () => over(1700, (t) => { if (!touched) show(Math.round(66 * t)); }),
  reports: () => document.querySelectorAll<HTMLElement>("[data-count]").forEach((el) => over(1500, (t) => { el.textContent = String(Math.round(Number(el.dataset.count) * t)); })),
  together: () => setTimeout(() => { if (!tried) tell(ticks[1]); }, 1500),
};
if (!calm) {
  document.documentElement.classList.add("moving");
  const watch = new IntersectionObserver((entries) => entries.forEach((e) => {
    if (!e.isIntersecting) return;
    watch.unobserve(e.target);
    e.target.classList.add("seen");
    arrive[e.target.id]?.();
  }), { rootMargin: "0px 0px -38% 0px" });
  slabs.forEach((s) => watch.observe(s));

  // A slab steps back as the next one slides over it.
  let queued = false;
  addEventListener("scroll", () => {
    if (queued) return;
    queued = true;
    requestAnimationFrame(() => {
      queued = false;
      slabs.slice(0, -1).forEach((s, i) => {
        const under = Math.min(1, Math.max(0, 1 - slabs[i + 1].getBoundingClientRect().top / innerHeight));
        (s.firstElementChild as HTMLElement).style.setProperty("--under", getComputedStyle(s).position === "sticky" ? under.toFixed(3) : "0");
        s.style.visibility = getComputedStyle(s).position === "sticky" && under === 1 ? "hidden" : "";   // nothing may show through the cut at the end
      });
    });
  }, { passive: true });

  // The headline's word changes while the top of the page is in view.
  const roll = document.querySelector<HTMLElement>("[data-roll]")!, faces = [...roll.children];
  let at = 0;
  setInterval(() => {
    if (document.hidden || scrollY > innerHeight) return;
    faces.forEach((f) => f.classList.remove("was"));
    roll.classList.add("on");
    faces[at].classList.remove("now"); faces[at].classList.add("was");
    at = (at + 1) % faces.length;
    faces[at].classList.add("now");
  }, 2600);
}
