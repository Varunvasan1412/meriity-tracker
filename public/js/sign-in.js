// The sign-in pages. The night city is the opening scene of the Meriity website (its photoDepthScene.ts, unchanged except that it
// starts lit, draws fewer pixels, passes through the glass card and leaves computers without a graphics card on the still picture). Only the sign-in pages load this file.
(() => {
  const VERT = `#version 300 es
  in vec2 aPos;
  out vec2 vUv;
  void main(){ vUv = aPos * 0.5 + 0.5; gl_Position = vec4(aPos, 0.0, 1.0); }
  `;
  const FRAG = `#version 300 es
  precision highp float;
  uniform sampler2D uPhoto;
  uniform sampler2D uDepth;
  uniform vec2 uRes;        // canvas pixels
  uniform vec2 uImg;        // photo pixels
  uniform vec2 uFocal;
  uniform vec2 uTrans;      // camera translation: parallax shift per unit of depth (frame fractions)
  uniform float uPush;      // dolly: radial parallax per unit of depth
  uniform float uFocus;     // depth that stays put (the camera is aimed at it)
  uniform vec2 uPan;        // camera rotation: a uniform shift (no parallax)
  uniform float uRoll;      // camera roll (radians)
  uniform float uKey;       // perspective from tilting (keystone)
  uniform float uLight;     // 0..1 light-up
  uniform float uTime;
  uniform float uScroll;
  uniform float uSeed;
  uniform float uLite;
  in vec2 vUv;
  out vec4 outColor;

  float hash21(vec2 p){ p = fract(p*vec2(123.34, 456.21)); p += dot(p, p+45.32); return fract(p.x*p.y); }
  float vnoise(vec2 p){
    vec2 i = floor(p), f = fract(p);
    f = f * f * (3.0 - 2.0 * f);
    return mix(mix(hash21(i), hash21(i + vec2(1.0, 0.0)), f.x), mix(hash21(i + vec2(0.0, 1.0)), hash21(i + vec2(1.0, 1.0)), f.x), f.y);
  }

  // object-fit: cover, around the focal point, with a little overscan for the parallax.
  vec2 cover(vec2 uv){
    float sa = uRes.x / uRes.y, ia = uImg.x / uImg.y;
    vec2 scale = sa > ia ? vec2(1.0, ia / sa) : vec2(sa / ia, 1.0);
    float overscan = uLite > 0.5 ? 0.99 : 0.95;
    scale *= overscan;
    vec2 room = 1.0 - scale;
    return uv * scale + room * uFocal;
  }

  void main(){
    // Camera rotation first: roll and a hint of keystone around the frame centre, then pan.
    vec2 p = vUv - 0.5;
    float aspect = uRes.x / uRes.y;
    p.x *= aspect;
    p = mat2(cos(uRoll), -sin(uRoll), sin(uRoll), cos(uRoll)) * p;
    p.x /= aspect;
    p.x *= 1.0 + uKey * p.y;
    vec2 base = cover(p + 0.5 + uPan);
    vec2 centre = cover(vec2(0.5));

    // Camera translation: find the nearest surface along this pixel's parallax ray.
    vec2 dir = uTrans + (base - centre) * uPush;
    vec2 uv;
    if (uLite > 0.5) {
      // Mobile / tablet portrait mode:
      // Direct sampling eliminates depth-map edge-tearing and serration on narrow crops,
      // delivering 100% tack-sharp 4K architectural lines, windows, and reflections.
      uv = base + dir * (0.5 - uFocus);
    } else {
      const int STEPS = __STEPS__;
      float prevS = 1.0;
      float prevDiff = texture(uDepth, base + dir * (1.0 - uFocus)).r - 1.0;
      float hitS = 0.0;
      bool found = false;
      for (int i = 1; i <= STEPS; i++) {
        float s = 1.0 - float(i) / float(STEPS);
        float d = texture(uDepth, base + dir * (s - uFocus)).r;
        float diff = d - s;
        if (!found && diff >= 0.0) {
          float k = prevDiff / (prevDiff - diff);           // linear refine between the two steps
          hitS = mix(prevS, s, clamp(k, 0.0, 1.0));
          found = true;
        }
        prevS = s; prevDiff = diff;
      }
      uv = base + dir * (hitS - uFocus);
    }
    vec4 dm = texture(uDepth, uv);
    float depth = dm.r, water = dm.g;

    // Water: ripples drift across the reflections.
    float t = uTime;
    vec2 wq = vec2(uv.x * 60.0 + t * 0.35, uv.y * 260.0 - t * 0.6);
    float rip = vnoise(wq) * 0.6 + vnoise(wq * 2.3 + 3.1) * 0.4 - 0.5;
    uv.x += rip * 0.0035 * water;
    uv.y += rip * 0.0012 * water;

    // Compute smooth screen-space derivatives from the undistorted camera base UV.
    // This prevents the parallax depth jumps from spiking mipmap calculations (which causes blur)
    // while still providing hardware anti-aliasing and mipmapping (which eliminates jagged aliasing).
    vec2 ddx = dFdx(base);
    vec2 ddy = dFdy(base);
    vec3 col = textureGrad(uPhoto, uv, ddx, ddy).rgb;

    // Linear working space.
    col = pow(col, vec3(2.2));
    float lum = dot(col, vec3(0.2126, 0.7152, 0.0722));

    // Lights: preserve the native 4K sharpness of the architectural windows and streetlights
    // instead of pixelating them into 3x3 blocks.
    float isLight = smoothstep(0.08, 0.35, lum);
    float shimmer = mix(1.0, 0.88 + 0.24 * vnoise(vec2(uv.x * 250.0, t * 1.8 + uv.y * 35.0)), water);
    vec3 lights = col * isLight * uLight * shimmer;
    vec3 rest = col * (1.0 - isLight) * mix(0.35, 1.0, smoothstep(0.0, 0.7, uLight));
    col = rest + lights;

    // Grade: a touch deeper blacks, the photo's own contrast kept; coral creeps into the warm
    // lights as you scroll.
    col = max(col - 0.0015, 0.0) * 1.03;
    vec3 warmCol = vec3(1.0, 0.24, 0.27);
    float warmth = smoothstep(0.1, 0.5, col.r - col.b);
    col = mix(col, col * warmCol * 1.6, warmth * isLight * uScroll * 0.8);

    // Back to display space. (Vignette and grain come from the hero's own overlays.)
    col = pow(clamp(col, 0.0, 1.0), vec3(1.0 / 2.2));
    outColor = vec4(col, 1.0);
  }
  `;
  // The sign-in card is a slab of glass standing in front of the city, drawn from the picture behind it: the face is lightly frosted,
  // the cut edge bends a sharp, squeezed copy of the city, and edges shine only where there are lights near them to catch.
  // The fields are hollows ground into the same slab. "Scene" is whatever is behind: the moving city, or the still picture.
  const GLASS = `#version 300 es
  precision highp float;
  uniform sampler2D uScene;
  uniform vec2 uView;       // window, CSS pixels
  uniform vec2 uOrigin;     // where this canvas starts in the window
  uniform float uDpr;
  uniform float uTall;      // canvas height, canvas pixels
  uniform vec4 uCard;       // left, top, right, bottom in the window
  uniform float uRound;
  uniform float uBevel;
  uniform vec4 uWell[6];
  uniform int uWells;
  out vec4 outColor;

  float hash(vec2 p){ p = fract(p*vec2(123.34, 456.21)); p += dot(p, p+45.32); return fract(p.x*p.y); }
  float box(vec2 p, vec4 b, float r){
    vec2 q = abs(p - (b.xy + b.zw)*0.5) - (b.zw - b.xy)*0.5 + r;
    return length(max(q, 0.0)) + min(max(q.x, q.y), 0.0) - r;
  }
  vec2 outward(vec2 p, vec4 b, float r){
    vec2 e = vec2(0.5, 0.0);
    return normalize(vec2(box(p+e.xy, b, r) - box(p-e.xy, b, r), box(p+e.yx, b, r) - box(p-e.yx, b, r)) + 1e-5);
  }
  float texels;
  // The scene in linear light, averaged over about "wide" CSS pixels.
  vec3 at(vec2 p, float wide){
    return pow(textureLod(uScene, vec2(p.x, uView.y - p.y)/uView, max(0.0, log2(max(wide*texels, 1.0)))).rgb, vec3(2.2));
  }
  // Ground glass scatters each ray a little; the pattern belongs to the glass, so it stays put while the city moves.
  vec3 frost(vec2 p, float r, float turn){
    vec3 sum = vec3(0.0);
    for (int i = 0; i < 16; i++) {
      float a = float(i)*2.39996 + turn*1.6;
      sum += at(p + vec2(cos(a), sin(a))*r*sqrt((float(i) + 0.5)/16.0), r*0.45);
    }
    return sum/16.0;
  }
  float line(float x, float w){ return exp(-x*x/(w*w)); }

  void main(){
    texels = float(textureSize(uScene, 0).x)/uView.x;
    vec2 p = uOrigin + vec2(gl_FragCoord.x, uTall - gl_FragCoord.y)/uDpr;
    float d = box(p, uCard, uRound);
    float cover = clamp(0.5 - d*uDpr, 0.0, 1.0);
    if (cover <= 0.0) { outColor = vec4(0.0); return; }
    vec2 n = outward(p, uCard, uRound);
    float speck = hash(floor((p - uCard.xy)*uDpr));

    // Which hollow, if any, is this pixel in?
    float w = 1e3; vec2 wn = vec2(0.0); float drop = 0.0;
    for (int i = 0; i < uWells; i++) {
      float x = box(p, uWell[i], 14.0);
      if (x < w) { w = x; wn = outward(p, uWell[i], 14.0); drop = p.y - uWell[i].y; }
    }
    float hollow = clamp(0.5 - w*uDpr, 0.0, 1.0);

    // The face.
    vec3 far = at(p, 70.0);
    vec3 face = mix(frost(p, mix(FACE, WELL, hollow), speck), far, 0.2);
    face = face/(1.0 + face*6.0);                       // no light behind a word gets bright enough to hide it
    face = face*mix(1.05, 0.66, hollow) + mix(0.0045, 0.002, hollow);
    face *= 1.0 + (speck - 0.5)*0.09;

    // Hollows: a short sloping wall, dark under the upper lip, lit along the lower one.
    vec3 lampW = at(p + wn*26.0, 40.0);
    float wall = hollow*smoothstep(-6.0, -5.0, w);
    float k = clamp(1.0 + w/6.0, 0.0, 1.0);
    vec3 slope = at(p + wn*(10.0 + 26.0*k), 2.0)*0.6*(0.45 + 0.75*max(wn.y, 0.0)) + lampW*0.25;
    face = mix(face, slope, wall*0.8);
    face *= 1.0 - 0.45*hollow*(1.0 - smoothstep(0.0, 16.0, drop));
    face += line(w - 0.2, 0.75)*(lampW*2.2 + 0.016 + 0.13*pow(max(wn.y, 0.0), 2.0) + 0.02*abs(wn.x));

    // The rounded, polished edge of the slab. It is sharp where the face is frosted, bends the city more and more towards the rim,
    // and splits it very slightly into colours. Close to the rim it mirrors what is beside the slab instead.
    float t = clamp(1.0 + d/uBevel, 0.0, 1.0);
    vec3 col = face;
    vec3 near = at(p + n*22.0, 26.0) + at(p - n*26.0, 26.0);
    vec3 glint = near*smoothstep(0.012, 0.16, dot(near, vec3(0.3, 0.5, 0.2)));   // only real lights make an edge shine
    if (t > 0.0) {
      float bend = uBevel*4.4*(1.0 - sqrt(1.0 - t*t*0.98));
      vec3 through = vec3(at(p - n*bend*0.92, 1.2).r, at(p - n*bend, 1.2).g, at(p - n*bend*1.08, 1.2).b);
      vec3 beside = at(p + n*(10.0 + 90.0*(1.0 - t)), 4.0);
      float f = 0.04 + 0.7*pow(t, 6.0);
      vec3 cut = through*(1.0 - f)*(1.0 - 0.3*t) + beside*f*1.4 + glint*t*0.4;
      col = mix(face, cut, smoothstep(0.05, 0.5, t));
    }
    col *= 1.0 - 0.45*line(d + 3.4, 1.8);                 // the thickness turning away, just inside the rim
    col += line(d + 0.8, 0.75)*(glint*7.0 + near*0.55 + 0.004 + 0.014*max(-n.y, 0.0));

    col = pow(clamp(col, 0.0, 1.0), vec3(1.0/2.2)) + (hash(gl_FragCoord.xy) - 0.5)/255.0;
    outColor = vec4(col*cover, cover);
  }
  `;
  const card = document.querySelector(".auth-card");
  function createGlass(gl) {
    const prog = gl.createProgram();
    for (const [type, src] of [[gl.VERTEX_SHADER, VERT], [gl.FRAGMENT_SHADER, GLASS.replace("FACE", "3.6").replace("WELL", "7.0")]]) {
      const s = gl.createShader(type);
      gl.shaderSource(s, src);
      gl.compileShader(s);
      gl.attachShader(prog, s);
    }
    gl.bindAttribLocation(prog, 0, "aPos");
    gl.linkProgram(prog);
    if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) throw new Error("glass");
    const u = Object.fromEntries(["Scene", "View", "Origin", "Dpr", "Tall", "Card", "Round", "Bevel", "Well", "Wells"].map((n) => [n, gl.getUniformLocation(prog, "u" + n)]));
    const wells = [...card.querySelectorAll("input:not([type=checkbox], [type=hidden])")].slice(0, 6);
    const edges = (el) => { const r = el.getBoundingClientRect(); return [r.left, r.top, r.right, r.bottom]; };
    // Draws the slab over what the canvas already shows. "x, y" is the canvas's own place in the window.
    return (unit, x, y, viewW, viewH, dpr) => {
      const at = edges(card);
      const spots = wells.flatMap(edges);
      gl.useProgram(prog);
      gl.uniform1i(u.Scene, unit);
      gl.uniform2f(u.View, viewW, viewH);
      gl.uniform2f(u.Origin, x, y);
      gl.uniform1f(u.Dpr, dpr);
      gl.uniform1f(u.Tall, gl.drawingBufferHeight);
      gl.uniform4f(u.Card, ...at);
      gl.uniform1f(u.Round, parseFloat(getComputedStyle(card).borderTopLeftRadius));
      gl.uniform1f(u.Bevel, innerWidth > 940 ? 26 : 18);
      if (spots.length) gl.uniform4fv(u.Well, spots);
      gl.uniform1i(u.Wells, wells.length);
      gl.enable(gl.SCISSOR_TEST);
      gl.scissor(Math.floor((at[0] - x) * dpr) - 1, Math.floor(gl.drawingBufferHeight - (at[3] - y) * dpr) - 1, Math.ceil((at[2] - at[0]) * dpr) + 3, Math.ceil((at[3] - at[1]) * dpr) + 3);
      gl.enable(gl.BLEND);
      gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
      gl.drawArrays(gl.TRIANGLES, 0, 3);
      gl.disable(gl.BLEND);
      gl.disable(gl.SCISSOR_TEST);
    };
  }

  // The same slab over the still picture: phones, slow computers, less motion, and everyone until the city starts to move.
  // It is redrawn only when the card or the window changes place.
  function stillGlass(img) {
    const pane = document.createElement("canvas");
    pane.className = "pane";
    pane.setAttribute("aria-hidden", "true");
    const gl = pane.getContext("webgl2", { antialias: false, alpha: true, preserveDrawingBuffer: true });
    if (!gl) return null;
    const slab = createGlass(gl);
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    gl.enableVertexAttribArray(0);
    gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
    gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, true);
    gl.bindTexture(gl.TEXTURE_2D, gl.createTexture());
    for (const wrap of [gl.TEXTURE_WRAP_S, gl.TEXTURE_WRAP_T]) gl.texParameteri(gl.TEXTURE_2D, wrap, gl.MIRRORED_REPEAT);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
    const dpr = Math.min(devicePixelRatio || 1, 2);
    let vw = 0, vh = 0, src = "";
    // The picture as the window shows it: cropped like object-fit: cover, under the same shading as .city::after.
    const photograph = () => {
      vw = img.clientWidth; vh = img.clientHeight; src = img.currentSrc;
      const c = document.createElement("canvas"), k = Math.min(dpr, 1.5);
      c.width = Math.round(vw * k); c.height = Math.round(vh * k);
      const g = c.getContext("2d");
      g.scale(k, k);
      const s = Math.max(vw / img.naturalWidth, vh / img.naturalHeight), w = img.naturalWidth * s, h = img.naturalHeight * s;
      g.drawImage(img, (vw - w) * 0.55, (vh - h) * 0.35, w, h);
      const shade = (grad, stops) => { for (const [at, a] of stops) grad.addColorStop(at, `rgba(7,7,7,${a})`); g.fillStyle = grad; g.fillRect(0, 0, vw, vh); };
      if (innerWidth > 940) {
        g.save(); g.translate(vw * 0.6, vh * 0.45); g.scale(vw * 1.3, vh);
        const round = g.createRadialGradient(0, 0, 0, 0, 0, 1);
        round.addColorStop(0.6, "rgba(0,0,0,0)"); round.addColorStop(1, "rgba(0,0,0,.6)");
        g.fillStyle = round; g.fillRect(-1, -1, 2, 2); g.restore();
        shade(g.createLinearGradient(0, vh, 0, 0), [[0, 0.85], [0.32, 0]]);
        shade(g.createLinearGradient(0, 0, vw, 0), [[0, 0.72], [0.38, 0.38], [0.64, 0]]);
      } else shade(g.createLinearGradient(0, 0, 0, vh), [[0, 0.6], [0.25, 0.3], [0.55, 0.55], [1, 0.9]]);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGB, gl.RGB, gl.UNSIGNED_BYTE, c);
      gl.generateMipmap(gl.TEXTURE_2D);
    };
    const draw = () => {
      if (gl.isContextLost()) return;
      if (img.clientWidth !== vw || img.clientHeight !== vh || img.currentSrc !== src) photograph();
      const r = card.getBoundingClientRect(), w = Math.round(r.width * dpr), h = Math.round(r.height * dpr);
      if (pane.width !== w || pane.height !== h) { pane.width = w; pane.height = h; }
      gl.viewport(0, 0, w, h);
      gl.clearColor(0, 0, 0, 0);
      gl.clear(gl.COLOR_BUFFER_BIT);
      slab(0, r.left, r.top, vw, vh, dpr);
    };
    let due = 0;
    const redraw = () => { due ||= requestAnimationFrame(() => { due = 0; draw(); }); };
    draw();
    card.prepend(pane);
    card.classList.add("glass");
    const sizes = new ResizeObserver(redraw);
    sizes.observe(card); sizes.observe(img);
    addEventListener("scroll", redraw, { passive: true });
    img.addEventListener("load", redraw);
    card.addEventListener("animationend", redraw);
    pane.addEventListener("webglcontextlost", () => { pane.remove(); card.classList.remove("glass"); });
    return () => { // the moving city has taken over
      pane.classList.add("off");
      setTimeout(() => { sizes.disconnect(); removeEventListener("scroll", redraw); pane.width = pane.height = 1; }, 1600);
    };
  }

  const easeOutExpo = (x) => x >= 1 ? 1 : 1 - Math.pow(2, -10 * x);
  function loadImage(src) {
    return new Promise((res, rej) => {
      const img = new Image();
      img.decoding = "async";
      img.onload = () => res(img);
      img.onerror = () => rej(new Error("image failed: " + src));
      img.src = src;
    });
  }
  async function createPhotoDepth(canvas, opts) {
    const gl = canvas.getContext("webgl2", { antialias: false, alpha: false, failIfMajorPerformanceCaveat: true });
    if (!gl) throw new Error("no webgl2");
    const [photo, depthImg] = await Promise.all([loadImage(opts.src), loadImage(opts.depth)]);
    const sh = (type, src) => {
      const s = gl.createShader(type);
      gl.shaderSource(s, src);
      gl.compileShader(s);
      if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(s) || "shader");
      return s;
    };
    const prog = gl.createProgram();
    gl.attachShader(prog, sh(gl.VERTEX_SHADER, VERT));
    gl.attachShader(prog, sh(gl.FRAGMENT_SHADER, FRAG.replace("__STEPS__", opts.lite ? "32" : "48")));
    gl.bindAttribLocation(prog, 0, "aPos");
    gl.linkProgram(prog);
    if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) throw new Error(gl.getProgramInfoLog(prog) || "link");
    gl.useProgram(prog);
    const buf = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, buf);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    gl.enableVertexAttribArray(0);
    gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
    gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, true);
    const tex = (img, unit, mips) => {
      const t = gl.createTexture();
      gl.activeTexture(gl.TEXTURE0 + unit);
      gl.bindTexture(gl.TEXTURE_2D, t);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGB, gl.RGB, gl.UNSIGNED_BYTE, img);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
      if (mips) {
        gl.generateMipmap(gl.TEXTURE_2D);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
        const ext = gl.getExtension("EXT_texture_filter_anisotropic") || gl.getExtension("WEBKIT_EXT_texture_filter_anisotropic");
        if (ext) {
          const max = gl.getParameter(ext.MAX_TEXTURE_MAX_ANISOTROPY_EXT) || 4;
          gl.texParameterf(gl.TEXTURE_2D, ext.TEXTURE_MAX_ANISOTROPY_EXT, Math.min(16, max));
        }
      } else gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
      return t;
    };
    const tPhoto = tex(photo, 0, true);
    const tDepth = tex(depthImg, 1, false);
    // The city is drawn to a texture first, so that the glass can look through it.
    const slab = opts.glass ? createGlass(gl) : null;
    const tScene = gl.createTexture(), frame = gl.createFramebuffer();
    gl.activeTexture(gl.TEXTURE2);
    gl.bindTexture(gl.TEXTURE_2D, tScene);
    for (const wrap of [gl.TEXTURE_WRAP_S, gl.TEXTURE_WRAP_T]) gl.texParameteri(gl.TEXTURE_2D, wrap, gl.MIRRORED_REPEAT);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
    gl.useProgram(prog);
    const U = (n) => gl.getUniformLocation(prog, n);
    const u = {
      photo: U("uPhoto"),
      depth: U("uDepth"),
      res: U("uRes"),
      img: U("uImg"),
      focal: U("uFocal"),
      trans: U("uTrans"),
      push: U("uPush"),
      focus: U("uFocus"),
      pan: U("uPan"),
      roll: U("uRoll"),
      key: U("uKey"),
      light: U("uLight"),
      time: U("uTime"),
      scroll: U("uScroll"),
      seed: U("uSeed"),
      lite: U("uLite")
    };
    gl.uniform1i(u.photo, 0);
    gl.uniform1i(u.depth, 1);
    gl.uniform2f(u.img, photo.naturalWidth, photo.naturalHeight);
    const focal = opts.focal ?? [0.5, 0.5];
    gl.uniform2f(u.focal, focal[0], 1 - focal[1]);
    gl.uniform1f(u.focus, 0.4);
    gl.uniform1f(u.seed, 17);
    gl.uniform1f(u.lite, opts.lite ? 1 : 0);
    const isNarrow = typeof window !== "undefined" && window.innerWidth < 768;
    const strength = (opts.strength ?? 0.016) * (isNarrow ? 0.45 : 1);
    const spring = { x: 0, y: 0, vx: 0, vy: 0, tx: 0, ty: 0 };
    let scroll = 0, scrollS = 0;
    const sstep = (e, a, x) => Math.min(1, Math.max(0, (x - e) / (a - e)));
    const smooth = (x) => x * x * (3 - 2 * x);
    const hand = (t, s) => (Math.sin(t * 0.31 + s) * 0.5 + Math.sin(t * 0.53 + s * 2.1) * 0.3 + Math.sin(t * 0.97 + s * 3.7) * 0.2) * 7e-4;
    let shown = 0;
    function draw(t, dt) {
      shown = t;
      gl.useProgram(prog);
      gl.bindFramebuffer(gl.FRAMEBUFFER, slab ? frame : null);
      const w = 2.2;
      for (const [k, vk, tk] of [["x", "vx", "tx"], ["y", "vy", "ty"]]) {
        const acc = w * w * (spring[tk] - spring[k]) - 2 * w * spring[vk];
        spring[vk] += acc * dt;
        spring[k] += spring[vk] * dt;
      }
      scrollS += (scroll - scrollS) * (1 - Math.exp(-dt * 6));
      const leg = t % 80 / 40;
      const truck = leg < 1 ? smooth(leg) : 1 - smooth(leg - 1);
      const enter = smooth(sstep(0, 5.5, t));
      const tx = (truck - 0.5) * 2 * strength;
      const ty = -0.15 * strength + (1 - enter) * 0.5 * strength;
      const push = 0.02 + 0.05 * smooth(sstep(0, 60, t % 120 < 60 ? t % 120 : 120 - t % 120)) + scrollS * 0.2 - (1 - enter) * 0.05;
      const px = spring.x, py = spring.y;
      gl.uniform2f(u.trans, tx + px * strength * 0.35 + hand(t, 1), ty - py * strength * 0.25 + hand(t, 7));
      gl.uniform1f(u.push, push);
      gl.uniform2f(u.pan, px * 8e-3 + hand(t, 3) * 1.5, -py * 6e-3 + hand(t, 5) * 1.5);
      gl.uniform1f(u.roll, -px * 45e-4 + (truck - 0.5) * 4e-3);
      gl.uniform1f(u.key, py * 0.025);
      const light = Math.min(1, Math.max(0, (t - 0.1) / 3.2));
      gl.uniform1f(u.light, 1 - Math.pow(1 - light, 2));
      gl.uniform1f(u.time, t + 10);
      gl.uniform1f(u.scroll, scrollS);
      gl.drawArrays(gl.TRIANGLES, 0, 3);
      if (!slab) return;
      gl.bindFramebuffer(gl.READ_FRAMEBUFFER, frame);
      gl.bindFramebuffer(gl.DRAW_FRAMEBUFFER, null);
      gl.blitFramebuffer(0, 0, canvas.width, canvas.height, 0, 0, canvas.width, canvas.height, gl.COLOR_BUFFER_BIT, gl.NEAREST);
      gl.bindFramebuffer(gl.FRAMEBUFFER, null);
      gl.activeTexture(gl.TEXTURE2);
      gl.generateMipmap(gl.TEXTURE_2D);
      slab(2, 0, 0, canvas.clientWidth, canvas.clientHeight, canvas.width / canvas.clientWidth);
    }
    function resize() {
      const dpr = Math.min(window.devicePixelRatio || 1, 1.5);
      const cw = canvas.clientWidth || canvas.parentElement?.clientWidth || window.innerWidth;
      const ch = canvas.clientHeight || canvas.parentElement?.clientHeight || window.innerHeight;
      const w = Math.max(1, Math.round(cw * dpr));
      const h = Math.max(1, Math.round(ch * dpr));
      canvas.width = w;
      canvas.height = h;
      gl.viewport(0, 0, w, h);
      gl.useProgram(prog);
      gl.uniform2f(u.res, w, h);
      if (!slab) return;
      gl.activeTexture(gl.TEXTURE2);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA8, w, h, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
      gl.bindFramebuffer(gl.FRAMEBUFFER, frame);
      gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, tScene, 0);
    }
    let slow = 0, raf = 0, active = true, stopped = false, started = false, t0 = 0, last = 0;
    const loop = (now) => {
      raf = requestAnimationFrame(loop);
      const dt = Math.min(0.05, (now - last) / 1e3 || 0.016);
      // A computer that can't keep up (under 20 pictures a second) gets a city that stands still.
      slow = Math.max(0, slow + (now - last > 50 ? 1 : -1) * Math.min(now - last, 400));
      last = now;
      if (slow > 1500) active = false, stopped = true, cancelAnimationFrame(raf);
      draw((now - t0) / 1e3, dt);
    };
    const run = () => {
      cancelAnimationFrame(raf);
      if (!started || !active || opts.still) return;
      last = performance.now();
      raf = requestAnimationFrame(loop);
    };
    resize();
    draw(opts.still ? 30 : 0, 0.016);
    return {
      start() {
        if (started) return;
        started = true;
        if (opts.still) {
          draw(30, 1);
          return;
        }
        t0 = performance.now() - 3400; // its lights are already on: the still picture did that
        run();
      },
      setActive(on) {
        if (on === active || stopped) return;
        if (!on) last = performance.now();
        else t0 += performance.now() - last;
        active = on;
        run();
      },
      setScroll(p) {
        scroll = Math.min(1, Math.max(0, p));
        if (opts.still) {
          scrollS = scroll;
          draw(30, 1);
        }
      },
      setPointer(x, y) {
        spring.tx = x;
        spring.ty = y;
      },
      resize() {
        resize();
        draw(shown, 0.016);
      },
      redraw() {
        if (!active) draw(shown, 0.016);
      },
      renderAt(t) {
        spring.x = spring.tx;
        spring.y = spring.ty;
        spring.vx = spring.vy = 0;
        scrollS = scroll;
        draw(t, 0.016);
      },
      dispose() {
        cancelAnimationFrame(raf);
        gl.deleteTexture(tPhoto);
        gl.deleteTexture(tDepth);
        gl.deleteBuffer(buf);
        gl.deleteProgram(prog);
      }
    };
  }

  const calm = matchMedia("(prefers-reduced-motion: reduce)").matches;

  const picture = document.querySelector(".city img");
  // Windows reports "reduced transparency" on any PC with its transparency effects switched off, often just to save power. The words
  // stay readable on this glass, so only high-contrast mode gets the plain card.
  const plain = matchMedia("(forced-colors: active)").matches;
  let handOver = null;
  const settle = () => { try { handOver = stillGlass(picture); } catch { /* the plain card from the stylesheet stays */ } };
  if (card && picture && !plain) picture.complete && picture.naturalWidth ? settle() : picture.addEventListener("load", settle, { once: true });

  // The city: the picture is already there; on computers the moving version fades in over it.
  const canvas = document.querySelector("[data-city]");
  if (canvas && picture && innerWidth >= 768 && !calm && !navigator.connection?.saveData) {
    const begin = async () => {
      try {
        const city = await createPhotoDepth(canvas, { src: canvas.dataset.city, depth: canvas.dataset.depth, focal: [0.55, 0.35], lite: (navigator.hardwareConcurrency || 8) <= 4, glass: card && !plain });
        city.start();
        canvas.classList.add("on");
        if (handOver) handOver(); else if (!plain) card?.classList.add("glass");
        addEventListener("scroll", () => city.redraw(), { passive: true });
        if (card) new ResizeObserver(() => city.redraw()).observe(card);
        addEventListener("pointermove", (e) => e.pointerType === "mouse" && city.setPointer((e.clientX / innerWidth) * 2 - 1, (e.clientY / innerHeight) * 2 - 1), { passive: true });
        let seen = true; // on the landing page the city scrolls away; it stops drawing then
        const wake = () => city.setActive(seen && !document.hidden);
        document.addEventListener("visibilitychange", wake);
        new IntersectionObserver(([e]) => { seen = e.isIntersecting; wake(); }).observe(canvas);
        addEventListener("resize", () => city.resize());
        canvas.addEventListener("webglcontextlost", () => { canvas.classList.remove("on"); card?.classList.remove("glass"); });
      } catch {
        canvas.remove(); // the still picture stays
      }
    };
    const soon = () => setTimeout(begin, 900); // after the words and the form have arrived
    document.readyState === "complete" ? soon() : addEventListener("load", soon);
  }

  // The statements change a few times, then rest on the first. Typing stops them at once.
  const lines = [...document.querySelectorAll("[data-say] > p")];
  const dashes = [...document.querySelectorAll("[data-say] i")];
  if (lines.length > 1 && !calm && !document.body.classList.contains("still")) {
    let at = 0;
    const timer = setInterval(() => {
      at = (at + 1) % lines.length;
      lines.forEach((l, i) => (l.hidden = i !== at));
      dashes.forEach((d, i) => d.classList.toggle("on", i === at));
      if (at === 0) clearInterval(timer);
    }, 5000);
    document.addEventListener("input", () => clearInterval(timer), { once: true });
  }
})();
