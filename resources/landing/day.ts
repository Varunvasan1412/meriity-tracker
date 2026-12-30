// The landing page: a sentence that fills in as it is read, the clients' questions, the calendar, and the team's part. Without this file everything is on the page in its finished state.
const calm = matchMedia("(prefers-reduced-motion: reduce)").matches;
const root = document.documentElement;
const one = <T extends Element = HTMLElement>(s: string, from: ParentNode = document) => from.querySelector<T>(s)!;
const all = <T extends Element = HTMLElement>(s: string, from: ParentNode = document) => [...from.querySelectorAll<T>(s)];

// ---- the app in the opening: answer what is waiting, and the progress follows ----
const app = one("[data-op-app]"), yes = one(".yes", app), two = one(".two", app);
function answer(state: string, label: string, text: string, done: number) {
  two.className = `two ${state}`;
  yes.textContent = label;
  one("[data-op-said]", app).textContent = text;
  one("[data-op-share]", app).textContent = `${done * 2}%`;
  one("[data-op-count]", app).textContent = String(done);
  one<SVGElement>("circle + circle", app).style.strokeDashoffset = String(100 - done * 2);
}
yes.addEventListener("click", () => answer("said", "Approved", "Thank you. The team has been told.", 34));
one(".no", app).addEventListener("click", () => answer("said-no", "Approve", "Tell us what to change, and we'll get on it.", 33));

// ---- questions and answers ----
const questions = one("[data-questions]"), items = all("[data-q]", questions);
const pinned = () => getComputedStyle(questions.firstElementChild!).position === "sticky";
function ask(now: number) { items.forEach((q, i) => { q.classList.toggle("on", i === now); q.classList.toggle("open", i <= now); }); }
items.forEach((q, i) => one("button", q).addEventListener("click", () => {
  if (!pinned()) return;
  const top = questions.getBoundingClientRect().top + scrollY, room = questions.offsetHeight - innerHeight;
  scrollTo({ top: top + (room * (i + 0.5)) / items.length, behavior: calm ? "auto" : "smooth" });
}));

// The plan: drag the line and see what will be done by then. 1 December to 15 January at the start, then the due date.
const when = one("[data-when]"), slider = one<HTMLInputElement>("input", when);
function look() {
  const days = Number(slider.value), day = days + 2, share = days / 45;
  one(".line", when).style.setProperty("--at", `${share * 100}%`);
  one("[data-by]", when).textContent = `By ${day > 31 ? `${day - 31} January` : `${day} December`}`;
  const done = Math.min(50, Math.round(50 * share ** 0.9));
  one("[data-then]", when).textContent = done === 50 ? "All 50 pieces done" : `${done} of 50 pieces done`;
}
let held = false;
slider.addEventListener("input", () => { held = true; look(); });
look();

const need = one("[data-need]"), said = one("[data-said]", need);
one(".yes", need).addEventListener("click", (e) => { need.classList.remove("said-no"); need.classList.add("said"); (e.currentTarget as HTMLElement).textContent = "Approved"; said.textContent = "Thank you. The team has been told."; });
one(".no", need).addEventListener("click", () => { need.classList.remove("said"); need.classList.add("said-no"); one(".yes", need).textContent = "Approve"; said.textContent = "Tell us what to change, and we'll get on it."; });

// ---- the interruptions: they push the sentence apart, then gather into one answer ----
const pull = one("[data-pull]"), asks = all(".pull-asks li", pull);
asks.forEach((a, i) => a.style.setProperty("--n", String(i)));
function gather() {
  const box = asks[0].parentElement!;
  asks.forEach((a) => {
    a.style.setProperty("--x", `${box.offsetLeft + box.offsetWidth / 2 - a.offsetLeft - a.offsetWidth / 2}px`);
    a.style.setProperty("--y", `${box.offsetTop + box.offsetHeight / 2 - a.offsetTop - a.offsetHeight / 2}px`);
  });
}

// ---- the calendar: loose notes fly to their day, then any task can be dragged, or moved with the arrow keys ----
const cal = one("[data-cal]"), dates = all("[data-date]", cal), notes = all("[data-to]", cal), saying = one("[data-cal-say]", cal);
const free = () => getComputedStyle(cal.firstElementChild!).position === "sticky";
function aim() {
  notes.forEach((n) => {
    const to = dates.find((d) => d.dataset.date === n.dataset.to)!;
    n.style.setProperty("--x", `${to.offsetLeft + to.offsetWidth / 2 - n.offsetLeft - n.offsetWidth / 2}px`);
    n.style.setProperty("--y", `${to.offsetTop + to.offsetHeight / 2 - n.offsetTop - n.offsetHeight / 2}px`);
  });
}
function put(task: HTMLElement, day: HTMLElement) {
  const from = task.getBoundingClientRect(), moved = task.parentElement !== day, focused = document.activeElement === task;
  task.classList.remove("held");
  task.style.transform = "";
  if (moved) day.append(task);
  if (focused) task.focus({ preventScroll: true });
  const to = task.getBoundingClientRect();
  if (!calm) task.animate([{ transform: `translate(${from.left - to.left}px, ${from.top - to.top}px)` }, { transform: "none" }], { duration: 350, easing: "cubic-bezier(.2,.8,.2,1)" });
  if (moved) saying.textContent = `${task.textContent} is now on ${one("span", day).textContent!.trim()} January. Everyone sees the new date.`;
}
all(".cal-task", cal).forEach((task) => {
  let x = 0, y = 0, over: HTMLElement | undefined;
  const drop = (keep: boolean) => {
    if (!task.classList.contains("held")) return;
    over?.classList.remove("cal-over");
    put(task, (keep && over) || task.parentElement!);
    over = undefined;
  };
  task.addEventListener("pointerdown", (e) => {
    if (!free() || e.button) return;
    x = e.clientX; y = e.clientY;
    task.setPointerCapture(e.pointerId);
    task.classList.add("held");
  });
  task.addEventListener("pointermove", (e) => {
    if (!task.classList.contains("held")) return;
    task.style.transform = `translate(${e.clientX - x}px, ${e.clientY - y}px) rotate(-2deg)`;
    const now = dates.find((d) => { const r = d.getBoundingClientRect(); return e.clientX >= r.left && e.clientX < r.right && e.clientY >= r.top && e.clientY < r.bottom; });
    if (now !== over) { over?.classList.remove("cal-over"); now?.classList.add("cal-over"); over = now; }
  });
  task.addEventListener("pointerup", () => drop(true));
  task.addEventListener("pointercancel", () => drop(false));
  task.addEventListener("keydown", (e) => {
    const by = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
    const day = by && free() ? dates[dates.indexOf(task.parentElement!) + by] : undefined;
    if (!day) return;
    e.preventDefault();
    put(task, day);
  });
});

const over = (ms: number, draw: (t: number) => void) => {
  const from = performance.now();
  const step = (now: number) => { const t = Math.min(1, (now - from) / ms); draw(1 - (1 - t) ** 3); if (t < 1) requestAnimationFrame(step); };
  requestAnimationFrame(step);
};

if (!calm) {
  root.classList.add("moving");

  // The sentence, word by word.
  const fill = one("[data-fill]");
  const text = fill.textContent!.trim();
  fill.replaceChildren(...text.split(" ").flatMap((w, i) => {
    const s = document.createElement("span");
    s.textContent = w;
    if (/^(task|request|approval)/.test(w)) s.className = "m-hot";
    return i ? [document.createTextNode(" "), s] : [s];
  }));
  const words = all("span", fill);

  let current = -1, queued = false;
  const read = () => {
    queued = false;
    const r = fill.getBoundingClientRect(), lit = ((innerHeight * 0.86 - r.top) / (r.height + innerHeight * 0.3)) * words.length;
    words.forEach((w, i) => w.classList.toggle("m-lit", i < lit));
    const p = pull.getBoundingClientRect(), far = -p.top / (p.height - innerHeight), solved = far > 0.28;
    pull.classList.toggle("busy", p.top < innerHeight * 0.12);
    if (solved !== pull.classList.contains("solved")) { gather(); pull.classList.toggle("solved", solved); }
    if (free()) {
      const c = cal.getBoundingClientRect(), kept = -c.top > (c.height - innerHeight) * 0.42;
      cal.classList.toggle("drawn", c.top < innerHeight * 0.4);
      if (kept !== cal.classList.contains("kept")) { aim(); cal.classList.toggle("kept", kept); cal.classList.remove("settled"); if (kept) setTimeout(() => cal.classList.toggle("settled", cal.classList.contains("kept")), 1200); }
    }
    if (!pinned()) { if (current !== -2) { current = -2; items.forEach((q) => q.classList.add("on", "open")); } return; }
    const q = questions.getBoundingClientRect(), now = Math.max(0, Math.min(items.length - 1, Math.floor((-q.top / (q.height - innerHeight)) * items.length)));
    const near = q.top < innerHeight * 0.45 ? now : -1;
    if (near !== current) {
      current = near;
      ask(near);
      if (near === 2 && !held) over(1600, (t) => { if (!held) { slider.value = String(Math.round(16 + 29 * t)); look(); } });
    }
  };
  addEventListener("scroll", () => { if (!queued) { queued = true; requestAnimationFrame(read); } }, { passive: true });
  addEventListener("resize", read);
  read();

  // The team's part.
  const jot = one("[data-jot]"), line = jot.textContent!.trim();
  jot.textContent = "";
  const cards = all(".trio article");
  cards.forEach((c) => c.classList.add("up"));
  const order = all(".w-order .sheet-ui");
  const last = order[2], step = () => order[0].offsetHeight + 10;
  order.slice(0, 2).forEach((o) => { o.style.transform = `translateY(${-step()}px)`; });
  last.style.transform = `translateY(${step() * 2}px)`;
  const watch = new IntersectionObserver((entries) => entries.forEach((e) => {
    if (!e.isIntersecting) return;
    watch.unobserve(e.target);
    e.target.classList.add("seen");
    const i = cards.indexOf(e.target as HTMLElement);
    if (i === 0) setTimeout(() => over(1700, (t) => { jot.textContent = line.slice(0, Math.ceil(line.length * (1 - (1 - t) ** (1 / 3)))); if (t === 1) setTimeout(() => jot.parentElement!.classList.add("made"), 250); }), 350);
    if (i === 1) setTimeout(() => order.forEach((o) => { o.style.transform = "none"; }), 1500);
  }), { rootMargin: "0px 0px -25% 0px" });
  cards.forEach((c) => watch.observe(c));
}
