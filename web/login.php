<?php
session_start();
require 'config.php';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Guardar nombre y contraseña recibidos del formulario
    $uid  = trim($_POST['uid'] ?? '');
    $pass = $_POST['password'] ?? '';

    // Con contraseña vacía LDAP haría un bind anónimo y aceptaría a cualquiera
    if ($uid === '' || $pass === '') {
        $error = 'Introduce usuario y contraseña';
    } else {
        // 1. Conectar con el servidor LDAP
        $conn = ldap_connect($ldap_host);
        ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);

        // 2. Buscar el DN del usuario (puede estar en profesores o alumnos)
        $filtro = "(uid=" . ldap_escape($uid, '', LDAP_ESCAPE_FILTER) . ")";
        $res = @ldap_search($conn, $ldap_base, $filtro, ['dn']);
        $ent = $res ? ldap_get_entries($conn, $res) : ['count' => 0];

        // 3. Validar la contraseña en el LDAP haciendo bind con ese DN
        if ($ent['count'] === 1 && @ldap_bind($conn, $ent[0]['dn'], $pass)) {
            // Login correcto: guardar nombre, DN y contraseña en la sesión
            $_SESSION['usuario']  = $uid;
            $_SESSION['dn']       = $ent[0]['dn'];
            $_SESSION['password'] = $pass;
            ldap_unbind($conn);
            header('Location: index.php');
            exit;
        }
        $error = 'Usuario o contraseña incorrectos';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Login LDAP - daw2.com</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 40px; }
        label { display: block; margin: 10px 0; }
        .error { color: red; }
    </style>
</head>
<body>
    <h1>Iniciar sesión</h1>
    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="post">
        <label>Usuario: <input type="text" name="uid" required></label>
        <label>Contraseña: <input type="password" name="password" required></label>
        <button type="submit">Entrar</button>
    </form>
</body>
</html>
