<?php
require_once __DIR__ . '/conexion.php';

$esAdmin = es_admin();
$mensaje = '';
$tipoMensaje = 'success';

// - Ciudadano: SOLO puede crear reportes y consultar/filtrar.
// - Administrador (con login): único autorizado para editar, cambiar estado y eliminar.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = $_POST['accion'] ?? '';

    try {
        // 1. CREAR REPORTE (Ciudadano o Admin)
        if ($accion === 'crear') {
            $ciudadano   = trim($_POST['ciudadano_nombre'] ?? '');
            $titulo      = trim($_POST['titulo'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $idArea      = (int)($_POST['id_area_urbana'] ?? 0);
            $idProb      = (int)($_POST['id_problematica'] ?? 0);
            $colonia     = trim($_POST['colonia_zona'] ?? '');
            $referencia  = trim($_POST['referencia_ubicacion'] ?? '') ?: null;
            $prioridad   = $_POST['prioridad'] ?? 'media';

            if (mb_strlen($ciudadano) < 2 || mb_strlen($titulo) < 5 || mb_strlen($descripcion) < 10 || $idArea <= 0 || $idProb <= 0 || $colonia === '') {
                throw new Exception('Completa todos los campos obligatorios correctamente.');
            }
            if (!isset(PRIORIDADES[$prioridad])) {
                $prioridad = 'media';
            }

            $foto = subir_foto($_FILES['evidencia_foto'] ?? null);
            $sig = (int)$pdo->query('SELECT COALESCE(MAX(id_reporte), 0) + 1 FROM reporte_ciudadano')->fetchColumn();
            $folio = sprintf('REP-%s-%04d', date('Y'), $sig);

            $stmt = $pdo->prepare(
                "INSERT INTO reporte_ciudadano
                (folio, ciudadano_nombre, id_area_urbana, id_problematica, titulo, descripcion,
                  colonia_zona, referencia_ubicacion, prioridad, estado, evidencia_foto, activo)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente', ?, 1)"
            );
            $stmt->execute([$folio, $ciudadano, $idArea, $idProb, $titulo, $descripcion, $colonia, $referencia, $prioridad, $foto]);
            $nuevoId = (int)$pdo->lastInsertId();
            header("Location: index.php?ver=$nuevoId&ok=creado");
            exit;
        }

        // 2. EDITAR REPORTE (ADMIN)
        elseif ($accion === 'editar') {
            if (!$esAdmin) {
                http_response_code(403);
                throw new Exception('Acceso denegado: solo el administrador puede modificar reportes.');
            }

            $id          = (int)($_POST['id_reporte'] ?? 0);
            $ciudadano   = trim($_POST['ciudadano_nombre'] ?? '');
            $titulo      = trim($_POST['titulo'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $idArea      = (int)($_POST['id_area_urbana'] ?? 0);
            $idProb      = (int)($_POST['id_problematica'] ?? 0);
            $colonia     = trim($_POST['colonia_zona'] ?? '');
            $referencia  = trim($_POST['referencia_ubicacion'] ?? '') ?: null;
            $prioridad   = $_POST['prioridad'] ?? 'media';
            $estado      = $_POST['estado'] ?? 'pendiente';
            $cuadrilla   = trim($_POST['cuadrilla_asignada'] ?? '') ?: null;
            $materiales  = trim($_POST['materiales_utilizados'] ?? '') ?: null;

            if (mb_strlen($ciudadano) < 2 || mb_strlen($titulo) < 5 || mb_strlen($descripcion) < 10 || $idArea <= 0 || $idProb <= 0 || $colonia === '') {
                throw new Exception('Completa todos los campos obligatorios.');
            }
            if (!isset(PRIORIDADES[$prioridad])) $prioridad = 'media';
            if (!isset(ESTADOS[$estado])) $estado = 'pendiente';

            $actual = $pdo->prepare('SELECT evidencia_foto FROM reporte_ciudadano WHERE id_reporte = ? AND activo = 1');
            $actual->execute([$id]);
            $row = $actual->fetch();
            if (!$row) throw new Exception('El reporte no existe.');

            $foto = $row['evidencia_foto'];
            $nuevaFoto = subir_foto($_FILES['evidencia_foto'] ?? null);
            if ($nuevaFoto !== null) $foto = $nuevaFoto;

            $stmt = $pdo->prepare(
                "UPDATE reporte_ciudadano
                SET ciudadano_nombre = ?, id_area_urbana = ?, id_problematica = ?,
                    titulo = ?, descripcion = ?, colonia_zona = ?, referencia_ubicacion = ?,
                    prioridad = ?, estado = ?, cuadrilla_asignada = ?, materiales_utilizados = ?,
                    evidencia_foto = ?
                WHERE id_reporte = ? AND activo = 1"
            );
            $stmt->execute([
                $ciudadano, $idArea, $idProb, $titulo, $descripcion, $colonia, $referencia,
                $prioridad, $estado, $cuadrilla, $materiales, $foto, $id
            ]);
            header("Location: index.php?ver=$id&ok=editado");
            exit;
        }

        // 3. CAMBIO RÁPIDO DE ESTADO (ADMIN)
        elseif ($accion === 'cambiar_estado') {
            if (!$esAdmin) {
                http_response_code(403);
                throw new Exception('Acceso denegado: solo el administrador puede cambiar estados.');
            }
            $id = (int)($_POST['id_reporte'] ?? 0);
            $nuevoEstado = $_POST['estado'] ?? '';
            if (!isset(ESTADOS[$nuevoEstado])) throw new Exception('Estado no válido.');
            $stmt = $pdo->prepare('UPDATE reporte_ciudadano SET estado = ? WHERE id_reporte = ? AND activo = 1');
            $stmt->execute([$nuevoEstado, $id]);
            header("Location: index.php?ver=$id&ok=estado");
            exit;
        }

        // 4. BORRADO LÓGICO (ADMIN)
        elseif ($accion === 'eliminar') {
            if (!$esAdmin) {
                http_response_code(403);
                throw new Exception('Acceso denegado: solo el administrador puede eliminar reportes.');
            }
            $id = (int)($_POST['id_reporte'] ?? 0);
            $stmt = $pdo->prepare('UPDATE reporte_ciudadano SET activo = 0 WHERE id_reporte = ?');
            $stmt->execute([$id]);
            header("Location: index.php?ok=eliminado");
            exit;
        }
    } catch (Exception $ex) {
        $mensaje = $ex->getMessage();
        $tipoMensaje = 'error';
    }
}

if (isset($_GET['ok'])) {
    $mapaOk = [
        'creado'    => 'Reporte registrado correctamente en la base de datos.',
        'editado'   => 'Reporte modificado correctamente por el administrador.',
        'estado'    => 'Estado operativo actualizado.',
        'eliminado' => 'Reporte eliminado correctamente (borrado lógico).',
    ];
    if (isset($mapaOk[$_GET['ok']])) {
        $mensaje = $mapaOk[$_GET['ok']];
    }
}

// Catálogo de la base de datos para filtros y menú
$problematicas = $pdo->query('SELECT id_problematica, nombre FROM problematica ORDER BY id_problematica ASC')->fetchAll();
$areas = $pdo->query(
    'SELECT au.id_area_urbana, au.nombre, e.abreviatura
    FROM area_urbana au
    INNER JOIN estado e ON e.id_estado = au.id_estado
    ORDER BY e.nombre ASC, au.nombre ASC'
)->fetchAll();

// Top colonias para el menú desplegable
$topColonias = $pdo->query(
    "SELECT colonia_zona, COUNT(*) AS total
     FROM reporte_ciudadano WHERE activo = 1
     GROUP BY colonia_zona
     ORDER BY total DESC LIMIT 6"
)->fetchAll();

// Ticker superior con los últimos 8 reportes
$tickerItems = $pdo->query(
    "SELECT r.id_reporte, r.folio, r.colonia_zona, r.estado, r.fecha_reporte, p.nombre AS categoria
     FROM reporte_ciudadano r
     INNER JOIN problematica p ON p.id_problematica = r.id_problematica
     WHERE r.activo = 1
     ORDER BY r.fecha_reporte DESC LIMIT 8"
)->fetchAll();

// Filtros GET
$where = ['r.activo = 1'];
$params = [];

$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $where[] = '(r.folio LIKE ? OR r.titulo LIKE ? OR r.colonia_zona LIKE ? OR r.ciudadano_nombre LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}

$fCat = $_GET['categoria'] ?? '';
if (ctype_digit($fCat)) {
    $where[] = 'r.id_problematica = ?';
    $params[] = (int)$fCat;
}

$fEst = $_GET['estado'] ?? '';
if (isset(ESTADOS[$fEst])) {
    $where[] = 'r.estado = ?';
    $params[] = $fEst;
}

$fZona = trim($_GET['zona'] ?? '');
if ($fZona !== '') {
    $where[] = 'r.colonia_zona LIKE ?';
    $params[] = "%$fZona%";
}

$fDesde = $_GET['desde'] ?? '';
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDesde)) {
    $where[] = 'DATE(r.fecha_reporte) >= ?';
    $params[] = $fDesde;
} else {
    $fDesde = '';
}

$fHasta = $_GET['hasta'] ?? '';
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fHasta)) {
    $where[] = 'DATE(r.fecha_reporte) <= ?';
    $params[] = $fHasta;
} else {
    $fHasta = '';
}

$whereSql = implode(' AND ', $where);
$porPagina = 10;

$stTotal = $pdo->prepare("SELECT COUNT(*) FROM reporte_ciudadano r WHERE $whereSql");
$stTotal->execute($params);
$totalRegistros = (int)$stTotal->fetchColumn();
$totalPaginas = max(1, (int)ceil($totalRegistros / $porPagina));
$pagina = max(1, min($totalPaginas, (int)($_GET['page'] ?? 1)));
$offset = ($pagina - 1) * $porPagina;

$stLista = $pdo->prepare(
    "SELECT r.*, p.nombre AS categoria, au.nombre AS ciudad, e.nombre AS estado_rep, e.abreviatura
    FROM reporte_ciudadano r
    INNER JOIN problematica p ON p.id_problematica = r.id_problematica
    INNER JOIN area_urbana au ON au.id_area_urbana = r.id_area_urbana
    INNER JOIN estado e ON e.id_estado = au.id_estado
    WHERE $whereSql
    ORDER BY au.nombre ASC, r.fecha_reporte DESC, r.id_reporte DESC
    LIMIT $porPagina OFFSET $offset"
);
$stLista->execute($params);
$reportes = $stLista->fetchAll();

// Agrupar reportes por ciudad/área urbana 
$gruposCiudad = [];
foreach ($reportes as $r) {
    $clave = $r['ciudad'] . '|' . $r['estado_rep'] . '|' . $r['abreviatura'];
    $gruposCiudad[$clave][] = $r;
}

// Panel derecho: modo Detalle, Nuevo o Editar (Admin)
$panelDerecho = ($_GET['panel'] ?? '') === 'nuevo' ? 'nuevo' : 'detalle';
$reporteEditar = null;

if (isset($_GET['editar']) && ctype_digit($_GET['editar'])) {
    if ($esAdmin) {
        $st = $pdo->prepare('SELECT * FROM reporte_ciudadano WHERE id_reporte = ? AND activo = 1');
        $st->execute([(int)$_GET['editar']]);
        $reporteEditar = $st->fetch() ?: null;
        if ($reporteEditar) {
            $panelDerecho = 'editar';
        }
    } else {
        $mensaje = 'Inicia sesión como administrador para modificar un reporte.';
        $tipoMensaje = 'error';
    }
}

// Reporte seleccionado en el inspector derecho (si no se pasó ?ver=, toma el primero del listado)
$verId = (isset($_GET['ver']) && ctype_digit($_GET['ver']))
    ? (int)$_GET['ver']
    : (!empty($reportes) ? (int)$reportes[0]['id_reporte'] : 0);

$reporteActivo = null;
$ensuActivo = null;
if ($verId > 0) {
    $stAct = $pdo->prepare(
        "SELECT r.*, p.nombre AS categoria, au.nombre AS ciudad, e.nombre AS estado_rep, e.abreviatura
        FROM reporte_ciudadano r
        INNER JOIN problematica p ON p.id_problematica = r.id_problematica
        INNER JOIN area_urbana au ON au.id_area_urbana = r.id_area_urbana
        INNER JOIN estado e ON e.id_estado = au.id_estado
        WHERE r.id_reporte = ? AND r.activo = 1"
    );
    $stAct->execute([$verId]);
    $reporteActivo = $stAct->fetch() ?: null;

    if ($reporteActivo) {
        $stEnsu = $pdo->prepare(
            "SELECT pct_poblacion, personas_estimadas
            FROM problematica_ciudad
            WHERE id_area_urbana = ? AND id_problematica = ? AND id_periodo = 4"
        );
        $stEnsu->execute([$reporteActivo['id_area_urbana'], $reporteActivo['id_problematica']]);
        $ensuActivo = $stEnsu->fetch() ?: null;
    }
}

// KPIs globales para widget derecho
$resumen = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(estado = 'pendiente'), 0) AS pendientes,
            COALESCE(SUM(estado = 'en_proceso'), 0) AS en_proceso,
            COALESCE(SUM(estado = 'resuelto'), 0) AS resueltos
     FROM reporte_ciudadano WHERE activo = 1"
)->fetch();

// 5 categorías rápidas para la sub-barra
$catRapidas = [
    1  => 'Baches',
    2  => 'Agua potable',
    4  => 'Alumbrado',
    3  => 'Coladeras',
    8  => 'Drenaje',
    11 => 'Basura',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(SITE_NAME) ?> · Reportes Ciudadanos</title>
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
</head>
<body>

<!-- 1. Ticker superior compacto-->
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

<!-- 2. Header principal + Buscador integrado + Sub-barra de categorías -->
<header class="site-header">
  <div class="app-container header-row">
    <a href="index.php" class="brand" aria-label="<?= e(SITE_NAME) ?>">
      <img src="<?= e(LOGO_PATH) ?>" alt="Logo <?= e(SITE_NAME) ?>" class="brand-logo">
    </a>

    <nav class="primary-tabs">
      <a href="index.php" class="primary-tab <?= $panelDerecho !== 'nuevo' ? 'active' : '' ?>">Reportes</a>
      <a href="index.php?panel=nuevo" class="primary-tab <?= $panelDerecho === 'nuevo' ? 'active' : '' ?>">+ Reportar</a>
      <a href="dashboard.php" class="primary-tab">Dashboard</a>
    </nav>

    <form method="get" action="index.php" class="header-search">
      <span class="search-icon">&#128269;</span>
      <input type="search" id="topSearchInput" name="q" value="<?= e($q) ?>" placeholder="Buscar folio, colonia o reporte...">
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

  <!-- Sub-barra de categorías + menú de 3 columnas -->
  <div class="subnav-bar">
    <div class="app-container subnav-inner">
      <div class="cat-pills">
        <a href="index.php" class="cat-pill <?= $fCat === '' && $fEst === '' && $fZona === '' ? 'active' : '' ?>">Todas</a>
        <?php foreach ($catRapidas as $idC => $nomC): ?>
          <a href="index.php?categoria=<?= $idC ?>" class="cat-pill <?= $fCat === (string)$idC ? 'active' : '' ?>"><?= e($nomC) ?></a>
        <?php endforeach; ?>

        <div class="mega-wrapper">
          <button type="button" class="cat-pill" id="btnMegaMenu">Más &#9662;</button>
          <div class="mega-menu" id="megaMenuPanel">
            <div class="mega-col">
              <h4>Todas las categorías (ENSU)</h4>
              <ul class="mega-list">
                <?php foreach (array_slice($problematicas, 0, 8) as $p): ?>
                  <li><a href="index.php?categoria=<?= (int)$p['id_problematica'] ?>"><?= e($p['nombre']) ?></a></li>
                <?php endforeach; ?>
              </ul>
            </div>
            <div class="mega-col">
              <h4>Colonias frecuentes</h4>
              <ul class="mega-list">
                <?php foreach ($topColonias as $col): ?>
                  <li>
                    <a href="index.php?zona=<?= e(urlencode($col['colonia_zona'])) ?>">
                      <span><?= e($col['colonia_zona']) ?></span>
                      <span class="mega-count"><?= (int)$col['total'] ?></span>
                    </a>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
            <div class="mega-col">
              <h4>Más opciones</h4>
              <ul class="mega-list">
                <li><a href="index.php?panel=nuevo">+ Nuevo reporte</a></li>
                <li><a href="dashboard.php">Gráficas en vivo</a></li>
                <li><a href="index.php?estado=pendiente">Solo pendientes</a></li>
                <li><a href="index.php?estado=en_proceso">En proceso</a></li>
                <li><a href="index.php?estado=resuelto">Resueltos</a></li>
                <li><a href="login.php">Panel administrador</a></li>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <div class="quick-status-links">
        <a href="index.php?estado=pendiente" class="quick-status-link <?= $fEst === 'pendiente' ? 'active' : '' ?>">
          <span class="status-dot dot-pendiente"></span> Pendientes (<?= (int)$resumen['pendientes'] ?>)
        </a>
        <a href="index.php?estado=en_proceso" class="quick-status-link <?= $fEst === 'en_proceso' ? 'active' : '' ?>">
          <span class="status-dot dot-en_proceso"></span> En proceso (<?= (int)$resumen['en_proceso'] ?>)
        </a>
        <a href="index.php?estado=resuelto" class="quick-status-link <?= $fEst === 'resuelto' ? 'active' : '' ?>">
          <span class="status-dot dot-resuelto"></span> Resueltos (<?= (int)$resumen['resueltos'] ?>)
        </a>
      </div>
    </div>
  </div>
</header>

<!-- 3. Workspace principal de 2 columnas-->
<main class="workspace">
  <div class="app-container">
    <?php if ($mensaje !== ''): ?>
      <div class="alert-banner <?= $tipoMensaje === 'error' ? 'alert-error' : '' ?>">
        <span><?= e($mensaje) ?></span>
        <button type="button" class="alert-close" onclick="this.parentElement.remove()">&times;</button>
      </div>
    <?php endif; ?>

    <div class="split-grid">
      <!-- COLUMNA IZQUIERDA: Listado compacto agrupado por ciudad -->
      <section class="surface-card">
        <div class="feed-toolbar">
          <div class="feed-title-group">
            <h1>Incidencias activas</h1>
            <span class="count-pill"><?= $totalRegistros ?></span>
          </div>

          <form method="get" action="index.php" class="compact-filters">
            <?php if ($fCat !== ''): ?><input type="hidden" name="categoria" value="<?= e($fCat) ?>"><?php endif; ?>
            <?php if ($fEst !== ''): ?><input type="hidden" name="estado" value="<?= e($fEst) ?>"><?php endif; ?>
            <input type="text" name="zona" value="<?= e($fZona) ?>" placeholder="Colonia..." style="width:120px;">
            <input type="date" name="desde" value="<?= e($fDesde) ?>" title="Desde">
            <input type="date" name="hasta" value="<?= e($fHasta) ?>" title="Hasta">
            <button type="submit" class="mini-btn">Filtrar</button>
            <?php if ($q !== '' || $fCat !== '' || $fEst !== '' || $fZona !== '' || $fDesde !== '' || $fHasta !== ''): ?>
              <a href="index.php" class="mini-btn">Limpiar</a>
            <?php endif; ?>
          </form>
        </div>

        <?php if ($gruposCiudad): ?>
          <?php foreach ($gruposCiudad as $claveGrupo => $items): ?>
            <?php [$ciudadNom, $estadoNom, $estadoAbrev] = explode('|', $claveGrupo); ?>
            <div class="group-header">
              <div class="group-title">
                <span class="group-avatar"><?= e(strtoupper(substr($estadoAbrev, 0, 2))) ?></span>
                <div>
                  <div class="group-name"><?= e($ciudadNom) ?></div>
                  <div class="group-sub"><?= e($estadoNom) ?></div>
                </div>
              </div>
              <span class="group-count"><?= count($items) ?></span>
            </div>

            <?php foreach ($items as $r): ?>
              <?php
                $seleccionado = ($reporteActivo && (int)$reporteActivo['id_reporte'] === (int)$r['id_reporte'] && $panelDerecho === 'detalle');
                $paramsVer = array_merge($_GET, ['ver' => (int)$r['id_reporte']]);
                unset($paramsVer['panel'], $paramsVer['editar'], $paramsVer['ok']);
              ?>
              <div class="report-row <?= $seleccionado ? 'is-selected' : '' ?>">
                <div class="row-time-col">
                  <span class="row-date"><?= date('d/m', strtotime($r['fecha_reporte'])) ?></span>
                  <span class="row-status-txt txt-<?= e($r['estado']) ?>">
                    <?= $r['estado'] === 'en_proceso' ? 'Proceso' : e(ESTADOS[$r['estado']]) ?>
                  </span>
                </div>

                <a class="row-main-link" href="index.php?<?= e(http_build_query($paramsVer)) ?>">
                  <span class="row-title"><?= e($r['titulo']) ?></span>
                  <span class="row-meta">@<?= e($r['colonia_zona']) ?> &middot; <?= e($r['categoria']) ?></span>
                </a>

                <div class="row-right">
                  <span class="prio-dot prio-<?= e($r['prioridad']) ?>"><?= e(PRIORIDADES[$r['prioridad']]) ?></span>

                  <?php if ($esAdmin): ?>
                    <form method="post" action="index.php" class="inline-form">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="accion" value="cambiar_estado">
                      <input type="hidden" name="id_reporte" value="<?= (int)$r['id_reporte'] ?>">
                      <select name="estado" class="row-admin-select" onchange="this.form.submit()" aria-label="Estado">
                        <?php foreach (ESTADOS as $k => $v): ?>
                          <option value="<?= e($k) ?>" <?= $r['estado'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </form>
                    <a href="index.php?editar=<?= (int)$r['id_reporte'] ?>" class="mini-btn">Editar</a>
                    <form method="post" action="index.php" class="inline-form"
                          onsubmit="return confirm('¿Eliminar el reporte <?= e($r['folio']) ?>?');">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="id_reporte" value="<?= (int)$r['id_reporte'] ?>">
                      <button type="submit" class="mini-btn mini-btn-danger">&times;</button>
                    </form>
                  <?php else: ?>
                    <span class="folio-mini"><?= e($r['folio']) ?></span>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endforeach; ?>

          <div class="feed-pagination">
            <span>Página <?= $pagina ?> de <?= $totalPaginas ?> (<?= $totalRegistros ?> reportes)</span>
            <?php if ($totalPaginas > 1): ?>
              <div class="page-nums">
                <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
                  <?php $qPag = array_merge($_GET, ['page' => $i]); unset($qPag['ok']); ?>
                  <a class="page-btn <?= $i === $pagina ? 'active' : '' ?>" href="index.php?<?= e(http_build_query($qPag)) ?>"><?= $i ?></a>
                <?php endfor; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="empty-box">
            No se encontraron reportes con los filtros actuales.
          </div>
        <?php endif; ?>
      </section>

      <!-- COLUMNA DERECHA: Inspector del reporte / Formulario + Resumen ENSU + About -->
      <aside class="right-column">
        <!-- Tarjeta principal derecha (Detalle o Crear/Editar) -->
        <section class="surface-card">
          <div class="inspector-tabs">
            <a href="index.php<?= $verId ? '?ver=' . $verId : '' ?>"
              class="inspector-tab <?= $panelDerecho === 'detalle' ? 'active' : '' ?>">
              Detalle del reporte
            </a>
            <a href="index.php?panel=nuevo"
              class="inspector-tab <?= ($panelDerecho === 'nuevo' || $panelDerecho === 'editar') ? 'active' : '' ?>">
              <?= $panelDerecho === 'editar' ? 'Editando reporte' : '+ Levantar reporte' ?>
            </a>
          </div>

          <?php if ($panelDerecho === 'nuevo' || ($panelDerecho === 'editar' && $esAdmin && $reporteEditar)): ?>
            <div class="inspector-body">
              <form method="post" action="index.php" enctype="multipart/form-data" class="compact-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="accion" value="<?= $panelDerecho === 'editar' ? 'editar' : 'crear' ?>">
                <?php if ($panelDerecho === 'editar'): ?>
                  <input type="hidden" name="id_reporte" value="<?= (int)$reporteEditar['id_reporte'] ?>">
                <?php endif; ?>

                <div class="field-row-2">
                  <div class="field-group">
                    <label for="ciudadano_nombre">Ciudadano *</label>
                    <input type="text" id="ciudadano_nombre" name="ciudadano_nombre" required
                          value="<?= e($reporteEditar['ciudadano_nombre'] ?? '') ?>" placeholder="Tu nombre">
                  </div>
                  <div class="field-group">
                    <label for="prioridad">Prioridad</label>
                    <select id="prioridad" name="prioridad">
                      <?php foreach (PRIORIDADES as $k => $v): ?>
                        <option value="<?= e($k) ?>" <?= (($reporteEditar['prioridad'] ?? 'media') === $k) ? 'selected' : '' ?>><?= e($v) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>

                <div class="field-group">
                  <label for="titulo">Título del reporte *</label>
                  <input type="text" id="titulo" name="titulo" required minlength="5" maxlength="120"
                        value="<?= e($reporteEditar['titulo'] ?? '') ?>" placeholder="Ej. Bache profundo en esquina">
                </div>

                <div class="field-group">
                  <label for="id_problematica">Categoría (catálogo ENSU) *</label>
                  <select id="id_problematica" name="id_problematica" required>
                    <option value="">Selecciona una categoría...</option>
                    <?php foreach ($problematicas as $p): ?>
                      <option value="<?= (int)$p['id_problematica'] ?>"
                        <?= ((string)($reporteEditar['id_problematica'] ?? '') === (string)$p['id_problematica']) ? 'selected' : '' ?>>
                        <?= e($p['nombre']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="field-row-2">
                  <div class="field-group">
                    <label for="id_area_urbana">Ciudad *</label>
                    <select id="id_area_urbana" name="id_area_urbana" required>
                      <?php foreach ($areas as $a): ?>
                        <?php $selArea = $reporteEditar['id_area_urbana'] ?? 70; ?>
                        <option value="<?= (int)$a['id_area_urbana'] ?>" <?= ((int)$selArea === (int)$a['id_area_urbana']) ? 'selected' : '' ?>>
                          <?= e($a['nombre']) ?> (<?= e($a['abreviatura']) ?>)
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="field-group">
                    <label for="colonia_zona">Colonia / Zona *</label>
                    <input type="text" id="colonia_zona" name="colonia_zona" required
                          value="<?= e($reporteEditar['colonia_zona'] ?? '') ?>" placeholder="Ej. Centro Histórico">
                  </div>
                </div>

                <div class="field-group">
                  <label for="referencia_ubicacion">Calle o referencia (opcional)</label>
                  <input type="text" id="referencia_ubicacion" name="referencia_ubicacion"
                        value="<?= e($reporteEditar['referencia_ubicacion'] ?? '') ?>" placeholder="Frente a parque / esquina...">
                </div>

                <div class="field-group">
                  <label for="descripcion">Descripción *</label>
                  <textarea id="descripcion" name="descripcion" rows="3" required minlength="10"
                            placeholder="Describe el problema..."><?= e($reporteEditar['descripcion'] ?? '') ?></textarea>
                </div>

                <div class="field-group">
                  <label for="evidencia_foto">Evidencia fotográfica (opcional · JPG/PNG/WEBP)</label>
                  <input type="file" id="evidencia_foto" name="evidencia_foto" accept=".jpg,.jpeg,.png,.webp">
                </div>

                <?php if ($panelDerecho === 'editar' && $esAdmin): ?>
                  <div class="admin-block">
                    <div class="field-row-2">
                      <div class="field-group">
                        <label for="estado">Estado (Admin)</label>
                        <select id="estado" name="estado">
                          <?php foreach (ESTADOS as $k => $v): ?>
                            <option value="<?= e($k) ?>" <?= ($reporteEditar['estado'] === $k) ? 'selected' : '' ?>><?= e($v) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="field-group">
                        <label for="cuadrilla_asignada">Cuadrilla asignada</label>
                        <input type="text" id="cuadrilla_asignada" name="cuadrilla_asignada" value="<?= e($reporteEditar['cuadrilla_asignada'] ?? '') ?>">
                      </div>
                    </div>
                    <div class="field-group">
                      <label for="materiales_utilizados">Materiales utilizados</label>
                      <input type="text" id="materiales_utilizados" name="materiales_utilizados" value="<?= e($reporteEditar['materiales_utilizados'] ?? '') ?>">
                    </div>
                  </div>
                <?php endif; ?>

                <button type="submit" class="pill-action-btn primary">
                  <?= $panelDerecho === 'editar' ? 'Guardar cambios' : 'Registrar reporte' ?>
                </button>
              </form>
            </div>

          <?php elseif ($reporteActivo): ?>
            <div class="inspector-header-center">
              <div class="inspector-folio-row">
                <span class="folio-mini"><?= e($reporteActivo['folio']) ?></span>
                <span class="prio-dot prio-<?= e($reporteActivo['prioridad']) ?>">Prioridad <?= e(PRIORIDADES[$reporteActivo['prioridad']]) ?></span>
              </div>
              <h2 class="inspector-title"><?= e($reporteActivo['titulo']) ?></h2>
              <p class="inspector-sub">
                <?= date('d/m/Y H:i', strtotime($reporteActivo['fecha_reporte'])) ?> &middot;
                <span class="txt-<?= e($reporteActivo['estado']) ?>" style="font-weight:700;"><?= e(ESTADOS[$reporteActivo['estado']]) ?></span>
              </p>
            </div>

            <div class="inspector-body">
              <p class="inspector-desc"><?= e($reporteActivo['descripcion']) ?></p>

              <?php if (!empty($reporteActivo['evidencia_foto'])): ?>
                <img src="assets/uploads/<?= e($reporteActivo['evidencia_foto']) ?>" alt="Evidencia fotográfica" class="evidence-img">
              <?php endif; ?>

              <div class="spec-grid">
                <div class="spec-box">
                  <span>Categoría</span>
                  <strong><?= e($reporteActivo['categoria']) ?></strong>
                </div>
                <div class="spec-box">
                  <span>Ubicación</span>
                  <strong><?= e($reporteActivo['colonia_zona']) ?>, <?= e($reporteActivo['ciudad']) ?></strong>
                </div>
                <div class="spec-box">
                  <span>Reportado por</span>
                  <strong><?= e($reporteActivo['ciudadano_nombre']) ?></strong>
                </div>
                <div class="spec-box">
                  <span>Cuadrilla</span>
                  <strong><?= e($reporteActivo['cuadrilla_asignada'] ?: 'Sin asignar') ?></strong>
                </div>
                <div class="spec-box">
                  <span>Referencia</span>
                  <strong><?= e($reporteActivo['referencia_ubicacion'] ?: 'Sin referencia') ?></strong>
                </div>
                <div class="spec-box">
                  <span>Materiales</span>
                  <strong><?= e($reporteActivo['materiales_utilizados'] ?: 'Sin registro') ?></strong>
                </div>
              </div>

              <?php if ($esAdmin): ?>
                <div class="inspector-actions">
                  <a href="index.php?editar=<?= (int)$reporteActivo['id_reporte'] ?>" class="pill-action-btn primary">Editar reporte</a>
                  <form method="post" action="index.php"
                        onsubmit="return confirm('¿Eliminar el reporte <?= e($reporteActivo['folio']) ?>?');">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id_reporte" value="<?= (int)$reporteActivo['id_reporte'] ?>">
                    <button type="submit" class="pill-action-btn danger">Eliminar</button>
                  </form>
                </div>
              <?php else: ?>
                <div class="inspector-actions">
                  <a href="index.php?panel=nuevo" class="pill-action-btn primary">+ Nuevo reporte</a>
                  <a href="dashboard.php" class="pill-action-btn">Ver gráficas</a>
                </div>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <div class="empty-box">Selecciona un reporte de la izquierda para ver su detalle.</div>
          <?php endif; ?>
        </section>

        <!-- Widget 2: Resumen operativo + Referencia oficial ENSU-INEGI -->
        <section class="surface-card card-pad">
          <div class="widget-head">
            <h3>Resumen &middot; ENSU INEGI</h3>
            <a href="dashboard.php" class="widget-link">Ver Dashboard &rsaquo;</a>
          </div>

          <div class="mini-stats-4">
            <div class="mini-stat">
              <strong><?= (int)$resumen['total'] ?></strong>
              <span>Total</span>
            </div>
            <div class="mini-stat">
              <strong class="txt-pendiente"><?= (int)$resumen['pendientes'] ?></strong>
              <span>Pend.</span>
            </div>
            <div class="mini-stat">
              <strong class="txt-en_proceso"><?= (int)$resumen['en_proceso'] ?></strong>
              <span>Proceso</span>
            </div>
            <div class="mini-stat">
              <strong class="txt-resuelto"><?= (int)$resumen['resueltos'] ?></strong>
              <span>Resueltos</span>
            </div>
          </div>

          <?php if ($ensuActivo && $reporteActivo): ?>
            <div class="ensu-bar-box">
              <div class="ensu-bar-top">
                <span class="text-muted">INEGI <?= e($reporteActivo['ciudad']) ?> (2026-T3)</span>
                <strong><?= number_format((float)$ensuActivo['pct_poblacion'], 1) ?>%</strong>
              </div>
              <div class="progress-track">
                <div class="progress-fill" style="width: <?= min(100, max(0, (float)$ensuActivo['pct_poblacion'])) ?>%;"></div>
              </div>
              <div style="margin-top:6px; font-size:11.5px; color:var(--text-muted);">
                <?= number_format((int)$ensuActivo['personas_estimadas']) ?> personas reportan <em><?= e($reporteActivo['categoria']) ?></em>.
              </div>
            </div>
          <?php endif; ?>
        </section>

        <!-- Widget 3: Acerca de (igual a la tarjeta inferior "About") -->
        <section class="surface-card card-pad about-card">
          <h3>Acerca de <?= e(SITE_NAME) ?></h3>
          <p>
            Plataforma de gestión de incidencias urbanas alineada al <strong>ODS 11</strong>.
            Los ciudadanos pueden reportar y consultar fallas comunitarias en tiempo real,
            mientras que la edición y baja lógica están reservadas al administrador autenticado
            sobre la base de datos <code>ensu_inegi</code>.
          </p>
        </section>
      </aside>
    </div>
  </div>
</main>

<footer class="site-footer">
  <div class="app-container">
    <?= e(SITE_NAME) ?> &middot; <?= e(SITE_SLOGAN) ?> &middot; Base de datos <code>ensu_inegi</code>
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

  // Dropdown 3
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
</body>
</html>
