"use strict";
/* Meriity Teams. Every page works as plain forms; this adds windows, filters that apply themselves and the board.
   Turbo (turbo.js) swaps pages in place, so the browser never reloads. setup() therefore runs once for each new page;
   what listens on the document is added once, at the top. */
(() => {
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];

  /* ---------- windows (dialogs) ---------- */
  const open = (id) => {
    const d = document.getElementById(id);
    if (d && !d.open) d.showModal();
  };
  document.addEventListener("click", (e) => {
    const o = e.target.closest("[data-open]");
    if (o) return open(o.dataset.open);
    const c = e.target.closest("[data-close]");
    if (c) return c.closest("dialog").close();
    // A press on the backdrop closes the window, but not when it started inside (selecting text, for example).
    if (e.target.tagName === "DIALOG" && pressedOn === e.target) e.target.close();
  });
  let pressedOn = null;
  document.addEventListener("mousedown", (e) => (pressedOn = e.target));
  /* ---------- shortcut keys: all of them are listed in the "keys" window ---------- */
  // Going to another page would lose what is being filled in, so that has to be saved or cancelled first.
  let unsaved = false;
  document.addEventListener("input", (e) => (unsaved ||= !!e.target.closest('main form[method="post"]')));
  document.addEventListener("submit", () => (unsaved = false));
  document.addEventListener("turbo:load", () => (unsaved = false));
  const go = (visit) => (unsaved ? say("Save or cancel what you're filling in first.", "ok") : visit());
  const shown = (s) => $$(s).find((el) => el.checkVisibility());
  let focusNext = null; // the box to type in once the next page is there
  document.addEventListener("turbo:load", () => {
    if (focusNext) shown(focusNext)?.focus();
    focusNext = null;
  });
  const keys = {
    n: () => open("quick"),
    "?": () => open("keys"),
    "/": () => {
      const box = shown(".find input[type=search], [data-find] input[name=q]") // on Projects the box searches projects;
      if (box) return box.select();
      go(() => {
        focusNext = "[data-find] input[name=q]";
        $(".find-link").click();
      });
    },
    c: () => {
      const again = $(".again");
      if (again) again.open = true;
      const box = shown("main textarea[name=text]");
      if (box) return box.focus();
      go(() => {
        focusNext = "main textarea[name=text]";
        Turbo.visit($("#keys").dataset.notes);
      });
    },
  };
  document.addEventListener("keydown", (e) => {
    if (e.ctrlKey || e.metaKey || e.altKey || e.repeat || !$("#keys") || $("dialog[open]")) return;
    if (e.target.closest("input, textarea, select, [contenteditable]")) return;
    const key = e.key.toLowerCase();
    const link = /^[a-z]$/.test(key) && $(`.nav [data-key=${key}]`);
    if (!link && !Object.hasOwn(keys, key)) return;
    e.preventDefault();
    link ? go(() => link.click()) : keys[key]();
  });

  /* ---------- nothing typed gets lost ---------- */
  // A status button on a task takes along what was typed under "Work done" and not saved yet.
  document.addEventListener("formdata", (e) => {
    const from = document.getElementById(e.target.dataset?.carry);
    if (from) ["opened", "evidence", "actual_hours"].forEach((k) => e.formData.set(k, from.elements[k].value));
  });
  // A comment you haven't sent waits in this tab until you come back to it, and goes when you sign out.
  const drafts = {
    set: (k, v) => {
      try {
        v ? sessionStorage.setItem(`draft/${k}`, v) : sessionStorage.removeItem(`draft/${k}`);
      } catch {
        // Storage is switched off: the page works as before.
      }
    },
    get: (k) => {
      try {
        return sessionStorage.getItem(`draft/${k}`);
      } catch {
        return null;
      }
    },
  };
  document.addEventListener("input", (e) => e.target.dataset.draft && drafts.set(e.target.dataset.draft, e.target.value));
  document.addEventListener("turbo:submit-end", (e) => {
    const box = $("[data-draft]", e.target);
    if (box && e.detail.success) drafts.set(box.dataset.draft, "");
  });
  document.addEventListener("submit", (e) => {
    if (!e.target.action.endsWith("/logout")) return;
    try {
      sessionStorage.clear();
    } catch {
      // as above
    }
  });

  /* ---------- small things ---------- */
  document.addEventListener("submit", (e) => {
    const f = e.target;
    if (f.dataset.confirm && !window.confirm(f.dataset.confirm)) return e.preventDefault();
    if (f.method === "post") {
      if (f.dataset.sent) return e.preventDefault(); // a double click must not create two tasks
      f.dataset.sent = "1";
    }
  });
  const again = () => $$("form[data-sent]").forEach((f) => delete f.dataset.sent);
  window.addEventListener("pageshow", again);

  // The menu closes when you press elsewhere or Escape.
  document.addEventListener("click", (e) => {
    const me = $(".me[open]");
    if (me && !me.contains(e.target)) me.open = false;
  });
  document.addEventListener("keydown", (e) => {
    const me = $(".me[open]");
    if (e.key !== "Escape" || !me) return;
    me.open = false;
    $("summary", me).focus();
  });

  /* ---------- saving without leaving the page ---------- */
  const say = (text, kind) => {
    $(".toast")?.remove();
    const t = document.createElement("div");
    t.className = `toast ${kind}`;
    t.setAttribute("role", kind === "error" ? "alert" : "status");
    t.textContent = text;
    document.body.append(t);
    setTimeout(() => t.remove(), kind === "error" ? 8000 : 2500);
  };
  let turn = 0; // counts changes, so an answer from before the newest one is not shown
  const post = async (url, body) => {
    turn++;
    const r = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": $('meta[name="csrf-token"]').content },
      body: JSON.stringify(body),
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(r.status === 419 || r.status === 401 ? "You've been signed out. Reload the page." : j.message || "That didn't save. Try again.");
    window.Turbo?.cache.clear(); // kept pages show the old state
    return j;
  };
  const why = (err, back) => (err instanceof TypeError ? `No connection. ${back}` : err.message);

  // After a change made in place, everything that counts or sums up tasks is fetched again: the parts marked data-live,
  // and the cards on the board. The server works the figures out, so they are the same as after a reload.
  const refresh = async () => {
    const mine = turn;
    const url = location.href;
    try {
      const r = await fetch(url, { headers: { Accept: "text/html" } });
      if (!r.ok) return;
      const fresh = new DOMParser().parseFromString(await r.text(), "text/html");
      while ($(".dragging")) await new Promise((done) => setTimeout(done, 200)); // never under someone's hand
      if (mine !== turn || url !== location.href) return;
      $$("[data-live]").forEach((old) => {
        const now = $(`[data-live="${old.dataset.live}"]`, fresh);
        if (!now || $("dialog[open]", old) || old.isEqualNode(now)) return;
        const tabs = $$(".tabset [aria-selected=true]", old).map((b) => b.dataset.name);
        const el = document.importNode(now, true);
        setup(el);
        $$("[data-keep]", old).forEach((k, i) => $$("[data-keep]", el)[i]?.replaceWith(k)); // what is being typed stays
        old.replaceWith(el);
        tabs.forEach((t) => $$(".tabset button", el).find((b) => b.dataset.name === t)?.click());
      });
      $$("[data-board] .card").forEach((old) => {
        const now = $(`[data-board] [data-id="${old.dataset.id}"]`, fresh);
        if (now && now.innerHTML !== old.innerHTML) old.innerHTML = now.innerHTML;
      });
    } catch {
      // No connection: the change itself was already reported.
    }
  };

  /* ---------- the clocks for India and Melbourne ---------- */
  const tick = () =>
    $$("[data-clocks]").forEach((box) => {
      const now = new Date();
      const times = $$("time", box);
      const read = (t, how) => new Intl.DateTimeFormat("en-US", { timeZone: t.dataset.zone, ...how }).format(now);
      const apart = new Set(times.map((t) => read(t, { dateStyle: "short" }))).size > 1;
      times.forEach((t) => {
        const time = read(t, { hour: "numeric", minute: "2-digit", hour12: true }).replace(/\s/g, " ").toLowerCase();
        const text = apart ? `${read(t, { weekday: "short" })} ${time}` : time;
        if (t.textContent !== text) t.textContent = text;
      });
    });
  setInterval(tick, 5000);
  document.addEventListener("turbo:load", tick);
  document.addEventListener("visibilitychange", tick); // a tab left in the background can fall behind

  /* ---------- moving between pages without a reload ---------- */
  // These answer with a file, or change something just by being opened, so they are never fetched ahead.
  const isFile = (url) => /\/(pdf|excel)$|^\/files\/\d+$|\.ics$/.test(new URL(url, location.href).pathname);
  document.addEventListener("turbo:click", (e) => isFile(e.detail.url) && e.preventDefault());
  document.addEventListener("turbo:before-prefetch", (e) => {
    const path = new URL(e.target.href, location.href).pathname;
    if (isFile(path) || /^\/(alerts|issues)\/\d+$/.test(path)) e.preventDefault();
  });
  // The menu answers the press at once; the page follows.
  document.addEventListener("turbo:click", (e) => {
    const a = e.target.closest(".nav a, .dock a");
    if (!a) return;
    $$("[aria-current=page]", a.parentElement).forEach((x) => x.removeAttribute("aria-current"));
    a.setAttribute("aria-current", "page");
  });
  document.addEventListener("turbo:submit-end", again);
  // A page is kept for the Back button and for coming back to it. Keep it as it would look when opened.
  document.addEventListener("turbo:before-cache", () => {
    $$("dialog[open]").forEach((d) => d.close());
    $$(".toast, .flash").forEach((t) => t.remove());
    $$(".me[open]").forEach((m) => (m.open = false));
    again();
  });
  document.addEventListener("turbo:before-render", (e) => setup(e.detail.newBody));
  document.addEventListener("turbo:load", () => {
    $$("dialog[data-autoopen]").forEach((d) => d.open || d.showModal());
    const picked = $(".set-nav [aria-current]"); // on phones the list scrolls sideways
    if (picked) picked.parentElement.scrollLeft = picked.offsetLeft - 16;
    // Kept pages still count this request as unseen. Turbo stores the page being left a moment after this, so wait for it.
    if ($("[data-first-look]")) setTimeout(() => Turbo.cache.clear(), 60);
    // Never keep pages that hold secrets, or a form this script has rearranged.
    if ($("[data-qr], .codes, [data-client-projects]")) Turbo.cache.exemptPageFromCache();
  });

  /* ---------- each new page ---------- */
  const setup = (root) => {
    const $ = (s, el = root) => el.querySelector(s);
    const $$ = (s, el = root) => [...el.querySelectorAll(s)];
    $$(".tabset").forEach((b) => b.remove()); // from a kept copy of the page
    $$("[data-draft]").forEach((box) => (box.value ||= drafts.get(box.dataset.draft) ?? ""));
    $$("form[data-auto]").forEach((f) => {
      f.classList.add("auto");
      $$("select, input[type=date]", f).forEach((s) =>
        s.addEventListener("change", () => {
          // "Choose dates" opens the two date boxes instead of loading straight away.
          const dates = $$("[data-dates] input", f);
          const custom = s.name === "period" && s.value === "custom";
          if (s.name === "period") dates.forEach((d) => (d.disabled = !custom));
          if (custom) return dates[0].focus();
          if (s.type !== "date" || dates.every((d) => d.value)) f.requestSubmit();
        }),
      );
    });
    // Settings: the section you picked is marked in the list beside it.
    if ($("#profile")) {
      const here = $$('.set-nav a[href*="#"]');
      const mark = (hash) => here.forEach((a) => (a.hash === hash ? a.setAttribute("aria-current", "true") : a.removeAttribute("aria-current")));
      mark("#profile");
      here.forEach((a) => a.addEventListener("click", () => mark(a.hash)));
    }
    $$("[data-peek]").forEach((b) => {
      const input = b.previousElementSibling;
      b.hidden = false;
      b.addEventListener("click", () => {
        const show = input.type === "password";
        input.type = show ? "text" : "password";
        b.textContent = show ? "Hide" : "Show";
        b.setAttribute("aria-label", `${b.textContent} the password`);
        input.focus();
      });
    });
    $$("[data-copy]").forEach((b) =>
      b.addEventListener("click", async () => {
        try {
          await navigator.clipboard.writeText(b.dataset.copy);
          b.textContent = "Copied";
        } catch {
          b.textContent = "Select it and copy";
        }
      }),
    );
    // Copies what a text box holds now, with any changes made to it.
    $$("[data-copy-from]").forEach((b) => {
      const text = b.textContent;
      b.addEventListener("click", async () => {
        const box = document.getElementById(b.dataset.copyFrom);
        try {
          await navigator.clipboard.writeText(box.value);
          b.textContent = "Copied";
        } catch {
          box.closest("details").open = true;
          box.select();
          b.textContent = "Press Ctrl and C";
        }
        setTimeout(() => (b.textContent = text), 2500);
      });
    });
    // "What's blocking it?" only matters for Blocked.
    $$("[data-status-pick]").forEach((s) => {
      const sync = () => $$("[data-when]", s.form).forEach((el) => (el.hidden = el.dataset.when !== s.value));
      s.addEventListener("change", sync);
      sync();
    });
    // New project: the type decides the groups, the groups decide the sub-groups, and those decide the tasks.
    $$("[data-picker]").forEach((f) => {
      const box = $("[data-tasks]", f);
      const fits = (el, type) => el.dataset.types.split(" ").includes(type);
      const sync = () => {
        const type = $("[name=type]:checked", f)?.value;
        const offer = (l, ok) => {
          l.hidden = !ok;
          if (!ok) $("input", l).checked = false; // what isn't on screen is not chosen
        };
        $("[data-first]", f).hidden = !!type;
        $$('label:has([name="services[]"])', f).forEach((l) => offer(l, fits(l, type)));
        const groups = $$('[name="services[]"]:checked', f).map((c) => c.value);
        $$("[data-subs]", f).forEach((set) => {
          const on = groups.includes(set.dataset.subs);
          const subs = $$("label", set);
          subs.forEach((l) => offer(l, on && fits(l, type)));
          set.hidden = subs.every((l) => l.hidden);
        });
        const picked = $$('[name="subgroups[]"]:checked', f).map((c) => c.value);
        $$("[data-sub]", box).forEach((part) => {
          const on = picked.includes(part.dataset.sub);
          const tasks = $$("[data-type]", part);
          tasks.forEach((l) => (l.hidden = !on || l.dataset.type !== type));
          part.hidden = !on || tasks.every((l) => l.hidden);
        });
        box.hidden = !groups.length;
        $("[data-none]", box).hidden = !!picked.length;
        const n = $$('[data-type]:not([hidden]) [name="templates[]"]:checked', box).length;
        $("[data-chosen]", box).textContent = picked.length ? `${n} will be added` : "";
      };
      f.addEventListener("change", sync);
      sync();
    });
    // Master list: how often, for the chosen type.
    $$("[data-often]").forEach((f) => {
      const often = f.elements.frequency;
      const sync = () => {
        const type = $("[name=type]:checked", f)?.value;
        $$("[data-for]", f).forEach((el) => {
          el.hidden = el.dataset.for !== type;
          if (el.tagName === "OPTGROUP") el.disabled = el.hidden;
        });
        if (often.selectedOptions[0]?.parentElement.disabled ?? true) often.value = type === "recurring" ? "monthly" : "once";
      };
      f.addEventListener("change", sync);
      sync();
    });
    // New task in a project with several services: which one is it for? The project's main service comes first.
    $$("[data-services-of]").forEach((s) => {
      const labels = JSON.parse(s.dataset.servicesOf);
      const project = $("select[name*=project_id]", s.closest("li, form"));
      const sync = () => {
        const own = labels[project.value];
        const keep = s.value || s.dataset.value;
        s.replaceChildren(...Object.entries(own || {}).map(([value, label]) => new Option(label, value)));
        if (own?.[keep]) s.value = keep;
        s.disabled = !own;
        (s.closest("label") || s).hidden = !own;
      };
      project.addEventListener("change", sync);
      sync();
    });
    // Clear your head: a line that isn't ticked doesn't need a project.
    $$(".drafts .keep input").forEach((box) => {
      const project = $("select[name*=project_id]", box.closest("li"));
      const sync = () => (project.required = box.checked);
      box.addEventListener("change", sync);
      sync();
    });
    // Log an issue: only the chosen client's projects.
    $$("[data-client-projects]").forEach((f) => {
      const client = $("[data-client]", f);
      const project = f.elements.project_id;
      const all = $$("option", project);
      const sync = () => {
        const keep = project.value;
        project.replaceChildren(...all.filter((o) => !o.value || o.dataset.client === client.value));
        project.value = [...project.options].some((o) => o.value === keep) ? keep : "";
      };
      client.addEventListener("change", sync);
      sync();
    });

    $("[data-theme-switch]")?.addEventListener("click", (e) => {
      const root = document.documentElement;
      const light = root.dataset.theme !== "light";
      if (light) root.dataset.theme = "light";
      else delete root.dataset.theme;
      document.cookie = `theme=${light ? "light" : "dark"}; path=/; max-age=31536000; samesite=lax${location.protocol === "https:" ? "; secure" : ""}`;
      $("span", e.currentTarget).textContent = light ? "Use the dark look" : "Use the light look";
    });
    // Lists under headings become tabs. Without this script they simply follow each other.
    $$("[data-tabset]").forEach((box) => {
      const parts = $$("[data-tab]", box);
      if (parts.length < 2) return;
      const bar = document.createElement("div");
      bar.className = "tabset";
      bar.setAttribute("role", "tablist");
      const show = (i, focus) => {
        parts.forEach((p, n) => (p.hidden = n !== i));
        $$("button", bar).forEach((b, n) => {
          b.setAttribute("aria-selected", n === i);
          b.tabIndex = n === i ? 0 : -1;
          if (n === i && focus) b.focus();
        });
      };
      parts.forEach((p, i) => {
        const b = document.createElement("button");
        b.type = "button";
        b.id = `tab-${i}`;
        b.setAttribute("role", "tab");
        b.textContent = `${p.dataset.tab} ${p.dataset.n}`;
        b.dataset.name = p.dataset.tab;
        p.id = `tab-panel-${i}`;
        p.setAttribute("role", "tabpanel");
        p.setAttribute("aria-labelledby", b.id);
        b.setAttribute("aria-controls", p.id);
        $("h3", p)?.remove();
        b.addEventListener("click", () => show(i));
        bar.append(b);
      });
      bar.addEventListener("keydown", (e) => {
        const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
        if (!step) return;
        e.preventDefault();
        const now = parts.findIndex((p) => !p.hidden);
        show((now + step + parts.length) % parts.length, true);
      });
      parts[0].before(bar);
      show(0);
    });

    /* ---------- the week: drag a task to another day ---------- */
    $$("[data-lanes]").forEach((lanes) => {
      let chip = null;
      const lane = (e) => chip && e.target.closest?.(".lane");
      const clear = () => $$(".lane.over", lanes).forEach((l) => l.classList.remove("over"));
      lanes.addEventListener("dragstart", (e) => {
        chip = e.target.closest?.("[data-id]");
        if (!chip) return;
        e.dataTransfer.effectAllowed = "move";
        e.dataTransfer.setData("text/plain", chip.dataset.id);
        requestAnimationFrame(() => chip?.classList.add("dragging"));
      });
      lanes.addEventListener("dragenter", (e) => lane(e) && e.preventDefault());
      lanes.addEventListener("dragover", (e) => {
        const l = lane(e);
        if (!l) return;
        e.preventDefault();
        if (!l.classList.contains("over")) {
          clear();
          l.classList.add("over");
        }
      });
      lanes.addEventListener("drop", async (e) => {
        const l = lane(e);
        if (!l) return;
        e.preventDefault();
        const c = chip;
        const from = c.parentElement;
        const next = c.nextElementSibling;
        if (l.contains(from)) return;
        $("ul", l).append(c);
        c.classList.add("saving");
        try {
          say((await post(c.dataset.url, { due_date: l.dataset.day })).message, "ok");
        } catch (err) {
          from.insertBefore(c, next);
          say(why(err, "The task is back on its old day."), "error");
        } finally {
          c.classList.remove("saving");
          refresh();
        }
      });
      lanes.addEventListener("dragend", () => {
        chip?.classList.remove("dragging");
        chip = null;
        clear();
      });
    });

    /* ---------- the board ---------- */
    const board = $("[data-board]");
    if (!board) return;
    let card = null;
    let home = null; // where it was, to put it back if the server refuses

    const bump = (list, by) => {
      const n = $("[data-count]", list.closest(".col"));
      n.textContent = Number(n.textContent) + by;
    };
    const askWhy = () =>
      new Promise((done) => {
        const d = document.getElementById("block");
        d.returnValue = "";
        d.addEventListener("close", () => done(d.returnValue === "ok" ? { reason: $("[name=reason]", d).value, note: $("[name=note]", d).value } : null), { once: true });
        d.showModal();
      });

    board.addEventListener("dragstart", (e) => {
      card = e.target.closest?.(".card");
      if (!card) return;
      home = { list: card.parentElement, next: card.nextElementSibling };
      e.dataTransfer.effectAllowed = "move";
      e.dataTransfer.setData("text/plain", card.dataset.id);
      requestAnimationFrame(() => card?.classList.add("dragging"));
    });
    // Both events must be accepted, or letting go just as a card slides under the pointer cancels the drop.
    board.addEventListener("dragenter", (e) => card && e.preventDefault());
    // Short columns end above the bottom of the board. Below one still counts as that column.
    const colAt = (x) => $$(".col", board).find((c) => { const r = c.getBoundingClientRect(); return x >= r.left && x <= r.right; });
    // Holding a card near an edge scrolls the column, or the board, so it can go to a place that is out of view.
    let at = null;
    const edge = (p, from, to) => (p < from + 48 ? -1 : p > to - 48 ? 1 : 0);
    const roll = () => {
      if (!card || !at) return (at = null);
      const list = colAt(at.x) && $("[data-list]", colAt(at.x));
      if (list) { const r = list.getBoundingClientRect(); list.scrollTop += 9 * edge(at.y, r.top, r.bottom); }
      const b = board.getBoundingClientRect();
      board.scrollLeft += 12 * edge(at.x, Math.max(b.left, 0), Math.min(b.right, innerWidth));
      requestAnimationFrame(roll);
    };
    board.addEventListener("dragover", (e) => {
      if (!card) return;
      const rolling = at;
      at = { x: e.clientX, y: e.clientY };
      if (!rolling) requestAnimationFrame(roll);
      const col = colAt(e.clientX);
      if (!col) return;
      e.preventDefault();
      $$(".col.over", board).forEach((c) => c !== col && c.classList.remove("over"));
      col.classList.add("over");
      const list = $("[data-list]", col);
      const next = $$(".card:not(.dragging)", list).find((c) => {
        const r = c.getBoundingClientRect();
        return e.clientY < r.top + r.height / 2;
      });
      if (card.nextElementSibling !== (next ?? null) || card.parentElement !== list) list.insertBefore(card, next ?? null);
    });
    let dropped = false;
    board.addEventListener("drop", async (e) => {
      if (!card) return;
      e.preventDefault();
      dropped = true;
      const c = card;
      const from = home;
      const list = c.parentElement;
      const next = c.nextElementSibling;
      if (list === from.list && next === from.next) return;
      const back = () => from.list.insertBefore(c, from.next?.parentElement === from.list ? from.next : null);
      const status = c.closest(".col").dataset.status;
      const body = { status, before: next ? Number(next.dataset.id) : 0 };
      const changed = list !== from.list;
      if (changed && status === "blocked") {
        const blocked = await askWhy();
        if (!blocked) return back();
        Object.assign(body, blocked);
      }
      if (changed) {
        bump(from.list, -1);
        bump(list, 1);
      }
      c.classList.add("saving");
      try {
        const done = await post(c.dataset.url, body);
        if (changed) {
          say(done.message, "ok");
          $(".why", c)?.remove();
          if (status === "completed") list.prepend(c); // the newest finished task is first there
          if (body.reason) {
            const p = document.createElement("p");
            p.className = "why";
            p.textContent = $(`#block option[value="${body.reason}"]`).textContent;
            $("a", c).after(p);
          }
        }
      } catch (err) {
        back();
        if (changed) {
          bump(from.list, 1);
          bump(list, -1);
        }
        say(why(err, "The card is back where it was."), "error");
      } finally {
        c.classList.remove("saving");
        refresh();
      }
    });
    board.addEventListener("dragend", () => {
      if (card && !dropped) home.list.insertBefore(card, home.next); // dropped outside the board
      card?.classList.remove("dragging");
      $$(".col.over", board).forEach((c) => c.classList.remove("over"));
      card = home = at = null;
      dropped = false;
    });
    board.addEventListener("dragleave", (e) => !board.contains(e.relatedTarget) && (at = null));

    /* ---------- "Add a task" under a column ---------- */
    const adding = (form, open) => {
      form.hidden = !open;
      form.previousElementSibling.hidden = open; // the button it replaces
    };
    const closeAdder = (form) => {
      form.reset();
      adding(form, false);
      form.previousElementSibling.focus();
    };
    board.addEventListener("click", (e) => {
      const add = e.target.closest("[data-add]");
      if (add) {
        $$("[data-adder]", board).forEach((f) => adding(f, f === add.nextElementSibling));
        $("textarea", add.nextElementSibling).focus();
      }
      if (e.target.closest("[data-add-close]")) closeAdder(e.target.closest("form"));
    });
    board.addEventListener("keydown", (e) => {
      const form = e.target.closest("[data-adder]");
      if (!form || e.isComposing) return;
      if (e.key === "Escape") {
        e.stopPropagation();
        closeAdder(form);
      } else if (e.key === "Enter" && e.target.name === "title") {
        e.preventDefault();
        form.requestSubmit();
      }
    });
    board.addEventListener("submit", async (e) => {
      const form = e.target.closest("[data-adder]");
      if (!form) return;
      e.preventDefault();
      const box = form.elements.title;
      const title = box.value.trim().replace(/\s+/g, " ");
      if (!title || box.readOnly) return box.focus();
      box.readOnly = true; // one at a time, and the box keeps the cursor for the next one
      try {
        const made = await post(form.dataset.url, { ...Object.fromEntries(new FormData(form)), title, priority: 2 });
        const list = $("[data-list]", form.closest(".col"));
        const hold = document.createElement("template");
        hold.innerHTML = made.card.trim();
        const li = hold.content.firstElementChild;
        const next = made.before.map((id) => $(`[data-id="${id}"]`, list)).find(Boolean);
        list.insertBefore(li, next ?? null);
        bump(list, 1);
        $$(".card.new", board).forEach((c) => c.classList.remove("new"));
        li.classList.add("new");
        li.scrollIntoView({ block: "nearest", inline: "nearest" });
        $("[data-added]").textContent = `${title} added`;
        box.value = "";
      } catch (err) {
        say(why(err, "What you typed is still here."), "error");
      } finally {
        box.readOnly = false;
        if (!form.hidden) box.focus();
        refresh();
      }
    });
  };
  setup(document.body);
})();
