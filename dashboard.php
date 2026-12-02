<?php
require_once __DIR__ . '/conexion.php';

$esAdmin = es_admin();

// Ticker superior
$tickerItems = $pdo->query(
    "SELECT r.id_reporte, r.folio, r.colonia_zona, r.estado, r.fecha_reporte
    FROM reporte_ciudadano r WHERE r.activo = 1
    ORDER BY r.fecha_reporte DESC LIMIT 8"
)->fetchAll();

// 1. KPIs
$kpi = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(estado = 'pendiente'), 0) AS pendientes,
            COALESCE(SUM(estado = 'en_proceso'), 0) AS en_proceso,
            COALESCE(SUM(estado = 'resuelto'), 0) AS resueltos
    FROM reporte_ciudadano WHERE activo = 1"
)->fetch();

// 2. Por categoría
$porCat = $pdo->query(
    "SELECT p.nombre AS etiqueta, COUNT(*) AS total
    FROM reporte_ciudadano r
    INNER JOIN problematica p ON p.id_problematica = r.id_problematica
    WHERE r.activo = 1
    GROUP BY p.id_problematica, p.nombre
    ORDER BY total DESC"
)->fetchAll();

// 3. Por estado
$porEst = [
    'etiquetas' => ['Pendiente', 'En proceso', 'Resuelto'],
    'valores'   => [(int)$kpi['pendientes'], (int)$kpi['en_proceso'], (int)$kpi['resueltos']],
];

// 4. Por mes
$porMes = $pdo->query(
    "SELECT DATE_FORMAT(fecha_reporte, '%Y-%m') AS etiqueta, COUNT(*) AS total
    FROM reporte_ciudadano WHERE activo = 1
    GROUP BY etiqueta ORDER BY etiqueta ASC"
)->fetchAll();

// 5. Por colonia
$porZona = $pdo->query(
    "SELECT colonia_zona AS etiqueta, COUNT(*) AS total
    FROM reporte_ciudadano WHERE activo = 1
    GROUP BY colonia_zona ORDER BY total DESC LIMIT 8"
)->fetchAll();

// 6. Benchmark ENSU (Querétaro = 70)
$ensuTop = $pdo->query(
    "SELECT p.nombre AS etiqueta, pc.pct_poblacion AS valor
    FROM problematica_ciudad pc
    INNER JOIN problematica p ON p.id_problematica = pc.id_problematica
    WHERE pc.id_area_urbana = 70 AND pc.id_periodo = 4
    ORDER BY pc.pct_poblacion DESC LIMIT 6"
)->fetchAll();

$datos = [
    'categoria' => ['etiquetas' => array_column($porCat, 'etiqueta'), 'valores' => array_map('intval', array_column($porCat, 'total'))],
    'estado'    => $porEst,
    'mes'       => ['etiquetas' => array_column($porMes, 'etiqueta'), 'valores' => array_map('intval', array_column($porMes, 'total'))],
    'zona'      => ['etiquetas' => array_column($porZona, 'etiqueta'), 'valores' => array_map('intval', array_column($porZona, 'total'))],
    'ensu'      => ['etiquetas' => array_column($ensuTop, 'etiqueta'), 'valores' => array_map('floatval', array_column($ensuTop, 'valor'))],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard · <?= e(SITE_NAME) ?></title>
  <link rel="icon" type="image/png" href="<?= e(LOGO_PATH) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="estilos.css">
  <script>
    (function () {
      var t = localStorage.getItem('urbe_tema') || 'dark';
      document.documentElement.setAttribute('data-theme', t);
    })();
  </script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js"></script>
</head>
<body>

<div class="ticker-bar">
  <div class="app-container ticker-inner">
    <span class="ticker-badge">Recientes</span>
    <?php foreach ($tickerItems as $tk): ?>
      <a class="ticker-chip" href="index.php?ver=<?= (int)$tk['id_reporte'] ?>">
        <span class="status-dot dot-<?= e($tk['estado']) ?>"></span>
        <span><?= date('d/m', strtotime($tk['fecha_reporte'])) ?></span>
        <strong><?= e($tk['colonia_zona']) ?></strong>
        <span><?= e($tk['folio']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<header class="site-header">
  <div class="app-container header-row">
    <a href="index.php" class="brand">
      <img src="<?= e(LOGO_PATH) ?>" alt="Logo <?= e(SITE_NAME) ?>" class="brand-logo">
    </a>

    <nav class="primary-tabs">
      <a href="index.php" class="primary-tab">Reportes</a>
      <a href="index.php?panel=nuevo" class="primary-tab">+ Reportar</a>
      <a href="dashboard.php" class="primary-tab active">Dashboard</a>
    </nav>

    <form method="get" action="index.php" class="header-search">
      <span class="search-icon">&#128269;</span>
      <input type="search" id="topSearchInput" name="q" placeholder="Buscar reportes...">
      <span class="search-kbd">Ctrl K</span>
    </form>

    <div class="header-actions">
      <button type="button" class="icon-pill-btn" id="btnTema" title="Cambiar fondo entre negro y blanco">
        <span id="btnTemaTexto">Blanco</span>
      </button>
      <?php if ($esAdmin): ?>
        <span class="admin-tag">Admin</span>
        <form method="post" action="login.php" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="accion" value="logout">
          <button type="submit" class="icon-pill-btn">Salir</button>
        </form>
      <?php else: ?>
        <a href="login.php" class="icon-pill-btn btn-accent">Acceso Admin</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<main class="workspace">
  <div class="app-container">
    <!-- 4 Tarjetas KPI compactas -->
    <section class="kpi-row-4">
      <div class="kpi-tile">
        <span>Total de reportes</span>
        <strong><?= (int)$kpi['total'] ?></strong>
      </div>
      <div class="kpi-tile">
        <span>Pendientes</span>
        <strong class="txt-pendiente"><?= (int)$kpi['pendientes'] ?></strong>
      </div>
      <div class="kpi-tile">
        <span>En proceso</span>
        <strong class="txt-en_proceso"><?= (int)$kpi['en_proceso'] ?></strong>
      </div>
      <div class="kpi-tile">
        <span>Resueltos</span>
        <strong class="txt-resuelto"><?= (int)$kpi['resueltos'] ?></strong>
      </div>
    </section>

    <!-- 4 Gráficas principales -->
    <section class="charts-2col">
      <article class="surface-card">
        <div class="chart-head">
          <h3>Reportes por categoría</h3>
          <p>Distribución por problemática urbana registrada.</p>
        </div>
        <div class="chart-canvas-wrap"><canvas id="gCategoria"></canvas></div>
      </article>

      <article class="surface-card">
        <div class="chart-head">
          <h3>Reportes por estado</h3>
          <p>Seguimiento operativo actual de incidencias.</p>
        </div>
        <div class="chart-canvas-wrap"><canvas id="gEstado"></canvas></div>
      </article>

      <article class="surface-card">
        <div class="chart-head">
          <h3>Reportes por mes</h3>
          <p>Tendencia histórica en la base de datos.</p>
        </div>
        <div class="chart-canvas-wrap"><canvas id="gMes"></canvas></div>
      </article>

      <article class="surface-card">
        <div class="chart-head">
          <h3>Reportes por colonia o zona</h3>
          <p>Principales colonias con más reportes activos.</p>
        </div>
        <div class="chart-canvas-wrap"><canvas id="gZona"></canvas></div>
      </article>
    </section>

    <!-- Benchmark ENSU-INEGI -->
    <section class="surface-card" style="margin-top:14px;">
      <div class="chart-head">
        <h3>Benchmark oficial INEGI &middot; ENSU (Querétaro, 2026-T3)</h3>
        <p>Porcentaje de población de 18+ años que reporta cada falla en <code>problematica_ciudad</code>.</p>
      </div>
      <div class="chart-canvas-wrap"><canvas id="gEnsu"></canvas></div>
    </section>
  </div>
</main>

<footer class="site-footer">
  <div class="app-container">
    <?= e(SITE_NAME) ?> &middot; <?= e(SITE_SLOGAN) ?>
  </div>
</footer>

<script>
(function () {
  var btn = document.getElementById('btnTema');
  var lbl = document.getElementById('btnTemaTexto');
  function syncThemeBtn() {
    var actual = document.documentElement.getAttribute('data-theme') || 'dark';
    if (lbl) lbl.textContent = actual === 'dark' ? 'Blanco' : 'Negro';
  }
  syncThemeBtn();
  if (btn) {
    btn.addEventListener('click', function () {
      var actual = document.documentElement.getAttribute('data-theme') || 'dark';
      var nuevo = actual === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', nuevo);
      localStorage.setItem('urbe_tema', nuevo);
      syncThemeBtn();
      window.dispatchEvent(new Event('tema-cambiado'));
    });
  }

  // Atajo Ctrl+K para enfocar buscador en barra superior
  document.addEventListener('keydown', function (ev) {
    if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
      var inp = document.getElementById('topSearchInput');
      if (inp) {
        ev.preventDefault();
        inp.focus();
      }
    }
  });

  // Dropdown 3 columnas estilo Sofascore ("Más ▾")
  var btnMega = document.getElementById('btnMegaMenu');
  var mega = document.getElementById('megaMenuPanel');
  if (btnMega && mega) {
    btnMega.addEventListener('click', function (ev) {
      ev.stopPropagation();
      mega.classList.toggle('open');
    });
    document.addEventListener('click', function (ev) {
      if (!mega.contains(ev.target) && ev.target !== btnMega) {
        mega.classList.remove('open');
      }
    });
  }
})();
</script>
<script>
const d = <?= json_encode($datos, JSON_UNESCAPED_UNICODE) ?>;
let charts = [];

function renderizarGraficas() {
  charts.forEach(c => c.destroy());
  charts = [];

  const oscuro = (document.documentElement.getAttribute('data-theme') || 'dark') === 'dark';
  const texto = oscuro ? '#d1d5db' : '#1f2937';
  const grilla = oscuro ? '#262932' : '#e5e7eb';
  const bordeDona = oscuro ? '#17191e' : '#ffffff';
  const azul = '#374df5';

  const paleta = ['#374df5', '#22c55e', '#f59e0b', '#06b6d4', '#a855f7', '#ec4899', '#64748b'];

  charts.push(new Chart(document.getElementById('gCategoria'), {
    type: 'doughnut',
    data: {
      labels: d.categoria.etiquetas,
      datasets: [{ data: d.categoria.valores, backgroundColor: paleta, borderWidth: 2, borderColor: bordeDona }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '62%',
      plugins: { legend: { position: 'bottom', labels: { color: texto, boxWidth: 11, font: { size: 11.5 } } } }
    }
  }));

  charts.push(new Chart(document.getElementById('gEstado'), {
    type: 'bar',
    data: {
      labels: d.estado.etiquetas,
      datasets: [{ label: 'Reportes', data: d.estado.valores, backgroundColor: ['#f59e0b', '#3b82f6', '#22c55e'], borderRadius: 6, maxBarThickness: 28 }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { beginAtZero: true, ticks: { precision: 0, color: texto }, grid: { color: grilla } },
        y: { ticks: { color: texto }, grid: { display: false } }
      }
    }
  }));

  const ctxMes = document.getElementById('gMes').getContext('2d');
  const grad = ctxMes.createLinearGradient(0, 0, 0, 240);
  grad.addColorStop(0, 'rgba(55, 77, 245, 0.38)');
  grad.addColorStop(1, 'rgba(55, 77, 245, 0.02)');
  charts.push(new Chart(ctxMes, {
    type: 'line',
    data: {
      labels: d.mes.etiquetas,
      datasets: [{ label: 'Reportes', data: d.mes.valores, fill: true, backgroundColor: grad, borderColor: azul, borderWidth: 2.5, tension: 0.3, pointRadius: 4, pointBackgroundColor: '#ffffff', pointBorderColor: azul }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        y: { beginAtZero: true, ticks: { precision: 0, color: texto }, grid: { color: grilla } },
        x: { ticks: { color: texto }, grid: { display: false } }
      }
    }
  }));

  charts.push(new Chart(document.getElementById('gZona'), {
    type: 'bar',
    data: {
      labels: d.zona.etiquetas,
      datasets: [{ label: 'Reportes', data: d.zona.valores, backgroundColor: azul, borderRadius: 6, maxBarThickness: 32 }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        y: { beginAtZero: true, ticks: { precision: 0, color: texto }, grid: { color: grilla } },
        x: { ticks: { color: texto }, grid: { display: false } }
      }
    }
  }));

  charts.push(new Chart(document.getElementById('gEnsu'), {
    type: 'bar',
    data: {
      labels: d.ensu.etiquetas,
      datasets: [{ label: '% Población 18+', data: d.ensu.valores, backgroundColor: '#6366f1', borderRadius: 6, maxBarThickness: 24 }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { beginAtZero: true, max: 100, ticks: { color: texto, callback: v => v + '%' }, grid: { color: grilla } },
        y: { ticks: { color: texto }, grid: { display: false } }
      }
    }
  }));
}

renderizarGraficas();
window.addEventListener('tema-cambiado', renderizarGraficas);
</script>
</body>
</html>
