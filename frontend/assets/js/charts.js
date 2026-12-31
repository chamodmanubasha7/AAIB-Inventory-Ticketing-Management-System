/* Draws the charts of a page: one axis, thin marks, tooltips. Each has a table of the same figures next to it (see chart() in ui.js). */
const COLORS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17']; // fixed order, checked for colour blindness
const LEGEND = { labels: { boxWidth: 10, boxHeight: 10, borderRadius: 3, useBorderRadius: true } };
const TOOLTIP = { backgroundColor: '#14233d', padding: 10, cornerRadius: 8 };

let library = null;
/** Chart.js is loaded with the first chart. */
const load = () => (library ??= new Promise((resolve, reject) => {
  const s = document.createElement('script');
  s.src = '/assets/libraries/chartjs/chart.umd.min.js';
  s.onload = async () => {
    await document.fonts.load('12px Inter').catch(() => {}); // otherwise labels are measured too narrow and get cut off
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.animation = false;
    Chart.defaults.color = '#55617a';
    resolve();
  };
  s.onerror = () => { library = null; reject(new Error('Chart.js could not be loaded')); };
  document.head.append(s);
}));

export async function drawCharts(root) {
  const canvases = [...root.querySelectorAll('canvas[data-chart]')];
  if (!canvases.length) return;
  try { await load(); } catch {
    canvases.forEach((c) => { c.closest('.panel-body').querySelector('details').open = true; c.parentElement.hidden = true; }); // the table remains
    return;
  }
  canvases.filter((c) => c.isConnected).forEach(draw);
}

/** Charts keep listeners; they must be removed together with their page. */
export const removeCharts = (root) => root.querySelectorAll('canvas[data-chart]').forEach((c) => window.Chart?.getChart(c)?.destroy());

function draw(canvas) {
  const { type, labels, series } = JSON.parse(canvas.dataset.chart);
  if (type === 'doughnut') {
    const values = series[0].values;
    new Chart(canvas, {
      type,
      data: { labels: labels.map((l, i) => `${l}: ${values[i].toLocaleString('en-US')}`), datasets: [{ data: values, backgroundColor: COLORS, borderColor: '#fff', borderWidth: 2 }] },
      options: { maintainAspectRatio: false, cutout: '62%', plugins: { legend: { ...LEGEND, position: matchMedia('(max-width: 480px)').matches ? 'bottom' : 'right' }, tooltip: { ...TOOLTIP, callbacks: { label: (t) => ` ${((100 * t.raw) / values.reduce((a, b) => a + b, 0)).toFixed(1)} %` } } } },
    });
    return;
  }
  const flat = type === 'hbar';
  const line = type === 'line';
  const value = { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef1f5' }, border: { display: false } };
  const label = { grid: { display: false }, border: { color: '#cdd4df' } };
  const look = (color) => (line
    ? { borderColor: color, backgroundColor: color, borderWidth: 2, pointRadius: 4, pointHoverRadius: 6, pointBorderColor: '#fff', pointBorderWidth: 2, spanGaps: true }
    : { backgroundColor: color, borderRadius: 4, maxBarThickness: flat ? 18 : 20, borderColor: '#fff', borderWidth: { left: flat ? 0 : 1, right: flat ? 0 : 1 } });
  new Chart(canvas, {
    type: line ? 'line' : 'bar',
    data: { labels, datasets: series.map((s, i) => ({ label: s.name, data: s.values, ...look(COLORS[i]) })) },
    options: {
      indexAxis: flat ? 'y' : 'x', maintainAspectRatio: false, interaction: { mode: 'index', axis: flat ? 'y' : 'x', intersect: false },
      scales: flat ? { x: value, y: label } : { x: label, y: value },
      plugins: { legend: { ...LEGEND, display: series.length > 1, position: 'top', align: 'end' }, tooltip: TOOLTIP },
    },
  });
}
