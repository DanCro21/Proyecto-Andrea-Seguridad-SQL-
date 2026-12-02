<?php
require_once __DIR__ . '/conexion.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'logout') {
    verificar_csrf();
    unset($_SESSION['admin_id'], $_SESSION['admin_nombre'], $_SESSION['admin_usuario']);
    session_regenerate_id(true);
    header('Location: index.php');
    exit;
}

if (es_admin()) {
    header('Location: index.php');
    exit;
}

$error = '';
$usuarioIngresado = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $usuarioIngresado = trim($_POST['usuario'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($usuarioIngresado === '' || $password === '') {
        $error = 'Ingresa tu usuario y contraseña de administrador.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT id_admin, nombre, usuario, password_hash FROM administrador WHERE usuario = ? AND activo = 1'
        );
        $stmt->execute([$usuarioIngresado]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id']      = (int)$admin['id_admin'];
            $_SESSION['admin_nombre']  = $admin['nombre'];
            $_SESSION['admin_usuario'] = $admin['usuario'];
            header('Location: index.php');
            exit;
        }
        $error = 'Credenciales incorrectas. Acceso exclusivo para administradores.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Acceso Administrador · <?= e(SITE_NAME) ?></title>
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

<header class="site-header">
  <div class="app-container header-row">
    <a href="index.php" class="brand">
      <img src="<?= e(LOGO_PATH) ?>" alt="Logo <?= e(SITE_NAME) ?>" class="brand-logo">
    </a>
    <nav class="primary-tabs">
      <a href="index.php" class="primary-tab">Reportes</a>
      <a href="dashboard.php" class="primary-tab">Dashboard</a>
    </nav>
    <div class="header-actions">
      <button type="button" class="icon-pill-btn" id="btnTema">
        <span id="btnTemaTexto">Blanco</span>
      </button>
    </div>
  </div>
</header>

<main class="workspace">
  <div class="app-container">
    <section class="surface-card card-pad login-shell">
      <span class="ticker-badge" style="margin-bottom:10px;">Nivel Administrador</span>
      <h1 style="margin:0 0 6px; font-size:19px;">Iniciar sesión</h1>
      <p class="text-muted" style="margin:0 0 16px; font-size:12.5px;">
        Inicia sesión con tus credenciales para habilitar la edición, cambio de estado y borrado lógico de reportes.
      </p>

      <?php if ($error !== ''): ?>
        <div class="alert-banner alert-error">
          <span><?= e($error) ?></span>
          <button type="button" class="alert-close" onclick="this.parentElement.remove()">&times;</button>
        </div>
      <?php endif; ?>

      <form method="post" action="login.php" class="compact-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="field-group">
          <label for="usuario">Usuario administrador</label>
          <input type="text" id="usuario" name="usuario" value="<?= e($usuarioIngresado) ?>" required autocomplete="username" placeholder="admin">
        </div>

        <div class="field-group">
          <label for="password">Contraseña</label>
          <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Tu contraseña">
        </div>

        <button type="submit" class="pill-action-btn primary" style="margin-top:6px;">
          Entrar como administrador
        </button>
      </form>

      <div style="margin-top:14px; text-align:center;">
        <a href="index.php" class="text-muted" style="font-size:12px;">&larr; Volver a los reportes</a>
      </div>
    </section>
  </div>
</main>

<footer class="site-footer">
  <div class="app-container"><?= e(SITE_NAME) ?> &middot; <?= e(SITE_SLOGAN) ?></div>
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
