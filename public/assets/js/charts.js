// Thin wrappers around Chart.js so every page renders charts the same way.

function cssValue(name, fallback) {
  const value = getComputedStyle(document.body).getPropertyValue(name).trim();
  return value || fallback;
}

// Pages may supply their own typography/colours before loading this file.
const CHART_FONT = window.CHART_FONT || "'SF Pro Display', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif";

if (typeof Chart !== 'undefined') {
  Chart.defaults.font.family = CHART_FONT;
  Chart.defaults.font.size = 11;
  Chart.defaults.color = '#86868B';
}

// When web fonts finish loading, update any already-rendered charts so canvas text displays crisp SF Pro Display
if (typeof document !== 'undefined' && document.fonts && document.fonts.ready) {
  document.fonts.ready.then(() => {
    if (typeof Chart !== 'undefined' && Chart.instances) {
      Object.values(Chart.instances).forEach(chart => chart.update('none'));
    }
  });
}

function baseOptions(extra = {}) {
  const border = cssValue('--color-border', '#D2D2D7');
  const muted = cssValue('--color-muted', '#86868B');
  const font = CHART_FONT;

  return Object.assign({
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 350 },
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: {
        labels: {
          font: { family: font, size: 11 },
          color: muted,
          usePointStyle: true,
          pointStyle: 'circle',
          boxWidth: 7,
          boxHeight: 7,
          padding: 14,
        },
      },
      tooltip: {
        backgroundColor: '#1D1D1F',
        titleFont: { family: font, size: 12, weight: '600' },
        bodyFont: { family: font, size: 11 },
        padding: 12,
        cornerRadius: 12,
        displayColors: false,
      },
    },
    scales: {
      x: {
        grid: { display: false },
        border: { color: border },
        ticks: { color: muted, font: { family: font, size: 10 } },
      },
      y: {
        grid: { color: border, drawTicks: false },
        border: { display: false },
        ticks: { color: muted, font: { family: font, size: 10 }, padding: 6 },
      },
    },
  }, extra);
}

function renderLineChart(canvasId, labels, datasets, opts = {}) {
  const ctx = document.getElementById(canvasId);
  if (!ctx) return null;
  return new Chart(ctx, {
    type: 'line',
    data: {
      labels,
      datasets: datasets.map((d, i) => ({
        label: d.label,
        data: d.data,
        borderColor: CHART_COLORS.palette[i % CHART_COLORS.palette.length],
        backgroundColor: opts.area ? CHART_COLORS.accentSoft : 'transparent',
        fill: !!opts.area,
        tension: 0.32,
        borderWidth: 2,
        pointRadius: 2,
        pointHoverRadius: 4,
        pointBackgroundColor: CHART_COLORS.palette[i % CHART_COLORS.palette.length],
      })),
    },
    options: baseOptions(),
  });
}

function renderBarChart(canvasId, labels, values, label = 'Revenue', horizontal = false) {
  const ctx = document.getElementById(canvasId);
  if (!ctx) return null;
  return new Chart(ctx, {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label,
        data: values,
        backgroundColor: CHART_COLORS.accent,
        hoverBackgroundColor: CHART_COLORS.accentStrong,
        borderRadius: 4,
        maxBarThickness: 26,
      }],
    },
    options: baseOptions({ indexAxis: horizontal ? 'y' : 'x' }),
  });
}

function renderPieChart(canvasId, labels, values) {
  const ctx = document.getElementById(canvasId);
  if (!ctx) return null;
  const surface = cssValue('--color-surface', '#FFFFFF');
  return new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels,
      datasets: [{
        data: values,
        backgroundColor: CHART_COLORS.palette,
        borderColor: surface,
        borderWidth: 2,
        hoverOffset: 5,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '58%',
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            font: { family: CHART_FONT, size: 10 },
            usePointStyle: true,
            pointStyle: 'circle',
            boxWidth: 6,
            boxHeight: 6,
            padding: 12,
          },
        },
        tooltip: {
          backgroundColor: '#1D1D1F',
          bodyFont: { family: CHART_FONT, size: 11 },
          padding: 9,
          cornerRadius: 12,
          displayColors: false,
        },
      },
    },
  });
}
