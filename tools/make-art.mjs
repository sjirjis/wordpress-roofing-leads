// Draws the site's original house illustrations as SVG files. Run: node tools/make-art.mjs
import { writeFileSync, mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const OUT = fileURLToPath(new URL('../wp-content/themes/larkspur-slate/assets/img/', import.meta.url));
mkdirSync(OUT, { recursive: true });

let seed = 7;
const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
const n = (v) => Math.round(v * 10) / 10;
const pts = (p) => p.map(([x, y]) => `${n(x)},${n(y)}`).join(' ');

function shade(hex, f) {
  const c = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
  return '#' + c.map((v) => Math.max(0, Math.min(255, Math.round(f < 0 ? v * (1 + f) : v + (255 - v) * f))).toString(16).padStart(2, '0')).join('');
}

let clipId = 0;
// A roof plane: a polygon filled with individually drawn courses.
function roof(poly, kind, color) {
  const xs = poly.map((p) => p[0]), ys = poly.map((p) => p[1]);
  const x0 = Math.min(...xs), x1 = Math.max(...xs), y0 = Math.min(...ys), y1 = Math.max(...ys);
  const id = `r${++clipId}`;
  let s = `<clipPath id="${id}"><polygon points="${pts(poly)}"/></clipPath><polygon points="${pts(poly)}" fill="${color}"/><g clip-path="url(#${id})">`;
  if (kind === 'metal') {
    for (let x = x0; x < x1; x += 34) {
      s += `<rect x="${n(x)}" y="${y0}" width="17" height="${y1 - y0}" fill="${shade(color, 0.07)}"/><rect x="${n(x)}" y="${y0}" width="3" height="${y1 - y0}" fill="${shade(color, 0.35)}"/><rect x="${n(x + 3)}" y="${y0}" width="3" height="${y1 - y0}" fill="${shade(color, -0.35)}"/>`;
    }
  } else {
    const [h, w, jitter] = kind === 'slate' ? [17, 24, 0.2] : kind === 'shake' ? [19, 17, 0.26] : [13, 30, 0.13];
    let row = 0;
    for (let y = y0; y < y1; y += h, row++) {
      for (let x = x0 - (row % 2) * (w / 2); x < x1; x += w) {
        const f = (rnd() - 0.5) * jitter * 2;
        const drop = kind === 'shake' ? rnd() * 3 : 0;
        s += `<rect x="${n(x)}" y="${n(y)}" width="${w - 1.2}" height="${n(h + drop)}" rx="${kind === 'slate' ? 2 : 0}" fill="${shade(color, f)}"/>`;
      }
      s += `<rect x="${x0}" y="${n(y + h - 1.6)}" width="${x1 - x0}" height="1.8" fill="#000" opacity=".28"/>`;
    }
  }
  return s + `<polygon points="${pts(poly)}" fill="url(#roofLight)"/></g>`;
}

function siding(poly, color, style) {
  const xs = poly.map((p) => p[0]), ys = poly.map((p) => p[1]);
  const x0 = Math.min(...xs), x1 = Math.max(...xs), y0 = Math.min(...ys), y1 = Math.max(...ys);
  const id = `r${++clipId}`;
  let s = `<clipPath id="${id}"><polygon points="${pts(poly)}"/></clipPath><polygon points="${pts(poly)}" fill="${color}"/><g clip-path="url(#${id})">`;
  if (style === 'batten') for (let x = x0 + 8; x < x1; x += 26) s += `<rect x="${n(x)}" y="${y0}" width="5" height="${y1 - y0}" fill="${shade(color, 0.12)}"/><rect x="${n(x + 5)}" y="${y0}" width="2" height="${y1 - y0}" fill="#000" opacity=".14"/>`;
  else for (let y = y0 + 6; y < y1; y += 14) s += `<rect x="${x0}" y="${n(y)}" width="${x1 - x0}" height="2" fill="#000" opacity=".13"/><rect x="${x0}" y="${n(y + 2)}" width="${x1 - x0}" height="1.5" fill="#fff" opacity=".22"/>`;
  return s + '</g>';
}

const line = (a, b, color, w) => `<line x1="${n(a[0])}" y1="${n(a[1])}" x2="${n(b[0])}" y2="${n(b[1])}" stroke="${color}" stroke-width="${w}" stroke-linecap="round"/>`;
const rect = (x, y, w, h, fill, extra = '') => `<rect x="${n(x)}" y="${n(y)}" width="${n(w)}" height="${n(h)}" fill="${fill}" ${extra}/>`;

function win(x, y, w, h, { lit = false, trim = '#f4efe6', cols = 2 } = {}) {
  let s = rect(x - 7, y - 7, w + 14, h + 14, trim) + rect(x - 11, y + h + 6, w + 22, 7, shade(trim, -0.12)) + rect(x, y, w, h, lit ? 'url(#glow)' : 'url(#glass)');
  for (let i = 1; i < cols; i++) s += rect(x + (w * i) / cols - 2, y, 4, h, trim);
  s += rect(x, y + h * 0.42, w, 4, trim);
  if (!lit) s += `<polygon points="${pts([[x + 4, y + h * 0.42], [x + w * 0.45, y + 2], [x + w * 0.65, y + 2], [x + 4, y + h * 0.75]])}" fill="#fff" opacity=".14"/>`;
  return s;
}

function chimney(x, y, w, h) {
  let s = rect(x, y, w, h, '#8d4b36');
  for (let r = 0, yy = y; yy < y + h; yy += 11, r++) {
    s += rect(x, yy, w, 2, '#c8a68f', 'opacity=".55"');
    for (let xx = x + (r % 2) * 10 + 6; xx < x + w; xx += 21) s += rect(xx, yy, 2, 11, '#c8a68f', 'opacity=".5"');
  }
  return s + rect(x + w * 0.65, y, w * 0.35, h, '#000', 'opacity=".2"') + rect(x - 6, y - 10, w + 12, 12, '#4b4f55');
}

function pine(x, base, h, color) {
  let s = rect(x - 4, base - h * 0.12, 8, h * 0.12, '#5b4536');
  for (let i = 0; i < 5; i++) {
    const top = base - h + i * h * 0.15, bot = top + h * 0.3, half = h * (0.09 + i * 0.037);
    s += `<polygon points="${pts([[x, top], [x + half, bot], [x - half, bot]])}" fill="${shade(color, i * -0.04)}"/><polygon points="${pts([[x, top], [x + half, bot], [x, bot]])}" fill="#000" opacity=".12"/>`;
  }
  return s;
}

function bush(x, y, r, color) {
  let s = '';
  for (const [dx, dy, k] of [[-r, 0, 0.75], [r * 0.9, 2, 0.7], [0, -r * 0.3, 1], [r * 0.2, 4, 0.8]]) s += `<circle cx="${n(x + dx)}" cy="${n(y + dy)}" r="${n(r * k)}" fill="${shade(color, (rnd() - 0.5) * 0.2)}"/>`;
  return s;
}

const SKIES = {
  day: ['#b9d3e3', '#eef1ec'],
  dusk: ['#3f5578', '#f0b98a'],
  morning: ['#c9d9dd', '#f8e8d2'],
};

function scene(body, sky = 'day', hill = '#9fb4ad') {
  const [a, b] = SKIES[sky];
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 800" preserveAspectRatio="xMidYMid slice">
<defs>
<linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${a}"/><stop offset="1" stop-color="${b}"/></linearGradient>
<linearGradient id="glass" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#5d7a8c"/><stop offset="1" stop-color="#2b3d4a"/></linearGradient>
<linearGradient id="glow" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe2a8"/><stop offset="1" stop-color="#e79b45"/></linearGradient>
<linearGradient id="roofLight" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".12"/><stop offset=".6" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".22"/></linearGradient>
</defs>
${rect(0, 0, 1200, 800, 'url(#sky)')}
<path d="M0 520 C160 430 300 470 420 455 S700 380 860 440 S1080 420 1200 390 V800 H0Z" fill="${hill}" opacity=".75"/>
<path d="M0 580 C220 520 380 560 560 530 S900 500 1200 540 V800 H0Z" fill="${shade(hill, -0.18)}"/>
${body}
</svg>`;
}

const yard = () =>
  rect(0, 660, 1200, 140, '#6f8a5c') + rect(0, 660, 1200, 8, '#5d764d') +
  `<path d="M560 668 L660 668 L760 800 L470 800Z" fill="#cfc6b6"/><path d="M548 706 H686 M520 750 H722" stroke="#b3a998" stroke-width="3"/>`;

// Two-wing house: long eave-side wing on the left, front gable on the right.
function house({ kind, roofColor, wall, wallStyle = 'lap', door = '#a9502c', lit = false, chim = true }) {
  let s = '';
  if (chim) s += chimney(290, 210, 52, 130);
  // left wing
  s += siding([[170, 420], [650, 420], [650, 665], [170, 665]], wall, wallStyle);
  s += roof([[135, 432], [235, 268], [690, 268], [690, 432]], kind, roofColor);
  s += line([235, 268], [690, 268], shade(roofColor, -0.4), 9) + line([135, 432], [235, 268], '#f4efe6', 8);
  s += rect(135, 428, 555, 12, '#f4efe6') + rect(135, 440, 555, 5, '#40464d') + rect(170, 445, 480, 22, '#000', 'opacity=".16"');
  s += win(215, 495, 100, 110, { lit }) + win(358, 495, 100, 110, { lit });
  s += rect(498, 490, 86, 175, '#f4efe6') + rect(506, 498, 70, 167, door) + rect(516, 510, 50, 42, lit ? 'url(#glow)' : 'url(#glass)') + `<circle cx="564" cy="588" r="5" fill="#e8c887"/>`;
  s += roof([[478, 488], [500, 462], [582, 462], [604, 488]], kind, roofColor) + rect(478, 486, 126, 6, '#f4efe6') + rect(486, 662, 110, 9, '#d9d2c4');
  // front gable wing
  const g = [[645, 380], [835, 215], [1025, 380], [1025, 665], [645, 665]];
  s += siding(g, shade(wall, 0.05), wallStyle);
  s += roof([[600, 405], [835, 190], [835, 226], [640, 402]], kind, roofColor);
  s += roof([[835, 190], [1070, 405], [1030, 402], [835, 226]], kind, shade(roofColor, -0.18));
  s += line([604, 405], [835, 198], '#f4efe6', 10) + line([835, 198], [1066, 405], '#f4efe6', 10);
  s += `<polygon points="${pts([[645, 390], [835, 226], [1025, 390], [1025, 404], [835, 246], [645, 404]])}" fill="#000" opacity=".14"/>`;
  s += `<circle cx="835" cy="315" r="30" fill="#f4efe6"/><circle cx="835" cy="315" r="21" fill="${lit ? 'url(#glow)' : 'url(#glass)'}"/>` + line([835, 294], [835, 336], '#f4efe6', 3) + line([814, 315], [856, 315], '#f4efe6', 3);
  s += win(715, 470, 240, 135, { lit, cols: 3 });
  s += rect(170, 655, 855, 12, '#8f877a');
  for (const [x, r] of [[190, 26], [262, 20], [440, 18], [668, 24], [735, 18], [985, 26], [1035, 20]]) s += bush(x, 650, r, '#4f6d49');
  return s;
}

function exterior(opts, sky = 'day') {
  let trees = '';
  for (const [x, h] of [[55, 260], [110, 190], [1105, 300], [1165, 220], [20, 170], [1060, 170]]) trees += pine(x, 668, h, '#3e5c4c');
  return scene(trees + yard() + house(opts), sky);
}

// Close view of a roof slope with ridge, dormer and gutter.
function closeup({ kind, roofColor, wall }) {
  let s = chimney(880, 90, 100, 300);
  s += roof([[-20, 620], [170, 200], [1050, 200], [1240, 620]], kind, roofColor);
  s += line([170, 200], [1050, 200], shade(roofColor, -0.4), 20) + line([-20, 620], [170, 200], '#f4efe6', 14) + line([1050, 200], [1240, 620], '#f4efe6', 14);
  s += rect(400, 370, 260, 180, shade(wall, 0.05)) + siding([[400, 370], [530, 280], [660, 370]], wall, 'lap') + win(452, 405, 156, 100, { cols: 2 });
  s += roof([[370, 385], [530, 258], [530, 288], [402, 388]], kind, roofColor) + roof([[530, 258], [690, 385], [658, 388], [530, 288]], kind, shade(roofColor, -0.2));
  s += line([372, 385], [530, 262], '#f4efe6', 9) + line([530, 262], [688, 385], '#f4efe6', 9);
  s += rect(-20, 612, 1260, 20, '#f4efe6') + rect(-20, 632, 1260, 16, '#3b4149') + siding([[0, 648], [1200, 648], [1200, 800], [0, 800]], wall, 'lap') + rect(0, 648, 1200, 30, '#000', 'opacity=".18"');
  s += win(140, 710, 170, 120) + win(820, 710, 170, 120);
  return scene(s, 'morning');
}

function kitchen() {
  let s = rect(0, 0, 1200, 800, '#ece6da') + rect(0, 620, 1200, 180, '#a77b52');
  for (let x = -200; x < 1400; x += 90) s += `<path d="M${x + 130} 620 L${x} 800" stroke="#8c6340" stroke-width="3"/>`;
  s += rect(60, 190, 1080, 240, '#f7f4ee');
  for (let y = 210; y < 430; y += 26) for (let x = 60 + ((y / 26) % 2) * 34; x < 1110; x += 70) s += rect(x, y, 66, 22, shade('#c9d3cd', (rnd() - 0.5) * 0.25), 'rx="2"');
  s += win(470, 100, 260, 240, { cols: 3, trim: '#ffffff' });
  const cab = (x, y, w, h) => rect(x, y, w, h, '#33505a') + rect(x + 10, y + 10, w - 20, h - 20, 'none', 'stroke="#ffffff" stroke-opacity=".18" stroke-width="3"') + rect(x + w / 2 - 20, y + 22, 40, 6, '#c9a46a', 'rx="3"');
  for (const x of [60, 195, 330, 750, 885, 1020]) s += cab(x, 60, x === 1020 ? 120 : 133, 210);
  for (const x of [60, 225, 390, 640, 805, 970]) s += cab(x, 446, 163, 180);
  s += rect(555, 446, 85, 180, '#2b434b') + rect(45, 424, 1110, 24, '#f3efe8') + rect(45, 448, 1110, 6, '#000', 'opacity=".2"');
  s += `<path d="M600 424 V370 Q600 345 625 345 Q650 345 650 372" fill="none" stroke="#3a3f45" stroke-width="8"/>`;
  s += rect(250, 560, 700, 30, '#f3efe8') + rect(280, 590, 640, 160, '#6b4f39');
  for (let x = 300; x < 900; x += 40) s += rect(x, 590, 4, 160, '#000', 'opacity=".18"');
  for (const x of [390, 600, 810]) s += line([x, 0], [x, 150], '#3a3f45', 3) + `<path d="M${x - 46} 196 Q${x} 110 ${x + 46} 196Z" fill="#b3582f"/><ellipse cx="${x}" cy="198" rx="30" ry="7" fill="#ffe2a8"/>`;
  for (const x of [130, 160, 190]) s += rect(x, 376, 22, 48, x === 160 ? '#b3582f' : '#d8c8a8', 'rx="6"');
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 800" preserveAspectRatio="xMidYMid slice"><defs><linearGradient id="glass" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#b9d3e3"/><stop offset="1" stop-color="#7e9f77"/></linearGradient></defs>${s}</svg>`;
}

const files = {
  'hero.svg': () => exterior({ kind: 'shingle', roofColor: '#3d4852', wall: '#e4ded0', wallStyle: 'batten', lit: true }, 'dusk'),
  'project-architectural.svg': () => exterior({ kind: 'shingle', roofColor: '#6a4a3a', wall: '#dcd5c2' }),
  'project-metal.svg': () => exterior({ kind: 'metal', roofColor: '#356058', wall: '#f0ebe0', wallStyle: 'batten', door: '#2f3b45', chim: false }, 'morning'),
  'project-slate.svg': () => closeup({ kind: 'slate', roofColor: '#4d5a68', wall: '#cdbfa6' }),
  'project-cedar.svg': () => closeup({ kind: 'shake', roofColor: '#9a6b45', wall: '#70806f' }),
  'project-siding.svg': () => exterior({ kind: 'shingle', roofColor: '#34383d', wall: '#6d8591', wallStyle: 'lap', door: '#d29a3c', chim: false }),
  'project-kitchen.svg': kitchen,
};
for (const [name, make] of Object.entries(files)) {
  seed = 7 + name.length * 13;
  clipId = 0;
  writeFileSync(OUT + name, make());
}

writeFileSync(OUT + 'mark.svg', `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><rect width="48" height="48" rx="8" fill="#1e2a36"/><path d="M6 27 24 11l18 16" fill="none" stroke="#d9713f" stroke-width="5"/><g fill="#f4efe6"><rect x="14" y="28" width="9" height="6"/><rect x="25" y="28" width="9" height="6"/><rect x="19.5" y="36" width="9" height="6"/></g></svg>`);
console.log('art written to', OUT);
