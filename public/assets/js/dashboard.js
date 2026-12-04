/* Dashboard v2 behaviour — separate cards, animated counters, chart entrances, sparkline. */
(function () {
  'use strict';

  const REDUCED = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const money = (v) => '₵' + Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const units = (v) => Number(v).toLocaleString(undefined, { maximumFractionDigits: 0 });
  const dec   = (v) => Number(v).toLocaleString(undefined, { maximumFractionDigits: 1 });

  /* ---------- Animated numbers ---------- */
  function countUp(el) {
    const to = parseFloat(el.dataset.to);
    if (isNaN(to)) return;
    const format = (el.dataset.fmt === 'units') ? units : (el.dataset.fmt === 'dec' ? dec : money);
    if (REDUCED) { el.textContent = format(to); return; }
    const tick = (cb) => setTimeout(cb, 16);
    el.textContent = format(0);
    const t0 = performance.now();
    const dur = 700;
    const step = () => {
      const k = Math.min(1, (performance.now() - t0) / dur);
      const eased = k < 0.5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 3) / 2;
      el.textContent = format(to * eased);
      if (k < 1) tick(step);
      else el.textContent = format(to);
    };
    tick(step);
  }

  /* ---------- Staggered entrance ---------- */
  const cards = [...document.querySelectorAll('.dash-card')];
  const obs = new IntersectionObserver((entries) => {
    entries.forEach((e) => {
      if (e.isIntersecting) { e.target.classList.add('is-in'); obs.unobserve(e.target); }
    });
  }, { rootMargin: '40px' });
  cards.forEach((el) => {
    const d = parseInt(el.dataset.stagger ?? 0, 10);
    if (d) el.style.transitionDelay = d + 'ms';
    obs.observe(el);
  });
  function dashEnter(el) { if (el) el.classList.add('is-in'); }

  /* ---------- Sparkline — draw + fade ---------- */
  function sparkline(svg, points) {
    if (!svg || points.length < 2) return;
    const W = svg.viewBox.baseVal.width, H = svg.viewBox.baseVal.height;
    const min = Math.min(...points), max = Math.max(...points);
    const span = (max - min) || 0.01;
    const xs = points.map((_, i) => 6 + i * (W - 12) / (points.length - 1));
    const ys = points.map((p) => H - 8 - (H - 16) * ((p - min) / span));
    const d = 'M' + xs.map((x, i) => `${x.toFixed(1)},${ys[i].toFixed(1)}`).join(' L');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', d);
    path.setAttribute('class', 'spark-line');
    svg.appendChild(path);
    setTimeout(() => { svg.classList.add('is-in'); dashEnter(svg); }, 0);
  }

  /* ---------- Chart helpers ---------- */
  function lineChart(el, labels, values) {
    const ctx = el.getContext('2d');
    const g = ctx.createLinearGradient(0, 0, 0, 300);
    g.addColorStop(0, 'rgba(110, 27, 128, 0.22)');
    g.addColorStop(0.5, 'rgba(110, 27, 128, 0.05)');
    g.addColorStop(1, 'rgba(110, 27, 128, 0)');
    return new Chart(el, {
      type: 'line',
      data: { labels, datasets: [{ label: 'Revenue', data: values, borderColor: '#6E1B80', backgroundColor: g, borderWidth: 2, borderRadius: 4, borderCap: 'round', fill: true, tension: 0.25, pointRadius: 3, pointBackgroundColor: '#6E1B80', pointBorderColor: '#FFFFFF', pointBorderWidth: 1 }] },
      options: {
        responsive: true, maintainAspectRatio: false, animation: { duration: 500 },
        plugins: { legend: { display: false }, tooltip: { mode: 'index', intersect: false } },
        scales: {
          x: { border: { display: false }, ticks: { color: 'var(--faint)', font: { family: 'IBM Plex Mono', size: 9 } }, grid: { display: false } },
          y: { border: { display: false }, ticks: { color: 'var(--faint)', font: { family: 'IBM Plex Mono', size: 9 }, padding: 6 }, grid: { color: 'var(--border)', drawTicks: false } },
        },
      },
    });
  }

  function barChart(el, labels, values, opts = {}) {
    return new Chart(el, {
      type: 'bar',
      data: { labels, datasets: [{ label: opts.label || 'Revenue', data: values, backgroundColor: opts.color || '#6E1B80', borderColor: opts.color || '#6E1B80', borderWidth: 0, borderRadius: 6, maxBarThickness: opts.max ? Number(opts.max) : 44 }] },
      options: {
        responsive: true, maintainAspectRatio: false, animation: { duration: 500 },
        indexAxis: opts.horizontal ? 'y' : 'x',
        plugins: { legend: { display: false } },
        scales: {
          x: { border: { display: false }, ticks: { color: 'var(--faint)', font: { family: 'IBM Plex Mono', size: 9 } }, grid: { color: 'var(--border)', drawTicks: false } },
          y: { border: { display: false }, ticks: { color: 'var(--faint)', font: { family: 'IBM Plex Mono', size: 9 } }, grid: { display: false } },
        },
      },
    });
  }

  function pieChart(el, labels, values) {
    return new Chart(el, {
      type: 'doughnut',
      data: { labels, datasets: [{ data: values, backgroundColor: ['#6E1B80', '#248A3D', '#D97756', '#DC2626', '#7C3AED', '#0891B2'], borderWidth: 0, hoverOffset: 4 }] },
      options: {
        responsive: true, maintainAspectRatio: false, cutout: '72%',
        plugins: { legend: { display: false }, tooltip: { padding: 8, cornerRadius: 6 } },
        animation: { duration: 500, animateRotate: true },
      },
    });
  }

  function enterAll() {
    document.querySelectorAll('.dash-chart-skeleton').forEach((sk) => {
      const host = sk.closest('.dash-chart-wrap') || sk.closest('.dash-chart-card');
      dashEnter(host);
      sk.remove();
    });
  }

  window.Dash = { money, units, dec, lineChart, barChart, pieChart, sparkline, dashEnter, enterAll };

  document.addEventListener('DOMContentLoaded', () => {
    enterAll();
    document.querySelectorAll('.dash-kpi-value').forEach(countUp);
    document.querySelectorAll('.dash-kpi-spark').forEach((svg) => {
      let pts = [];
      try { pts = JSON.parse(svg.dataset.points || '[]'); } catch (e) {}
      if (pts.length) sparkline(svg, pts);
    });
  });
})();
