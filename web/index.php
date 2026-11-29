<?php
session_start();
// Si no hay sesión, al login
if (!isset($_SESSION['usuario'])) {
    header('Location: login.php');
    exit;
}
require 'config.php';

$ou  = $_GET['ou']  ?? 'todos';
$uid = trim($_GET['uid'] ?? '');
$usuarios = ['count' => 0];
$error = '';

// Solo se permiten estas opciones de OU
if (!in_array($ou, ['todos', 'profesores', 'alumnos'])) {
    $ou = 'todos';
}

if (isset($_GET['buscar'])) {
    // 1. Conectar con el servidor LDAP
    $conn = ldap_connect($ldap_host);
    ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);

    // 2. Bind con el usuario que ha iniciado sesión
    if (!@ldap_bind($conn, $_SESSION['dn'], $_SESSION['password'])) {
        $error = "No se pudo conectar con el servidor LDAP ($ldap_host)";
    } else {
        // 3. Dónde buscar: todo el árbol o una OU concreta
        $base = ($ou === 'todos') ? $ldap_base : "ou=$ou,$ldap_base";

        // 4. Qué buscar: todos los usuarios o uno concreto
        if ($uid === '') {
            $filtro = "(objectClass=posixAccount)";
        } else {
            $filtro = "(&(objectClass=posixAccount)(uid=" . ldap_escape($uid, '', LDAP_ESCAPE_FILTER) . "))";
        }

        $atributos = ['uid', 'cn', 'sn', 'mail', 'ou', 'uidNumber', 'homeDirectory'];
        $resultado = @ldap_search($conn, $base, $filtro, $atributos);

        if ($resultado) {
            $usuarios = ldap_get_entries($conn, $resultado);
        } else {
            $error = "Error en la búsqueda: " . ldap_error($conn);
        }
        ldap_unbind($conn);
    }
}

// Devuelve el valor de un atributo (o "-" si no lo tiene)
function v($entrada, $campo) {
    return htmlspecialchars($entrada[$campo][0] ?? '-');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Usuarios LDAP - daw2.com</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 40px; }
        form { margin-bottom: 20px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #999; padding: 8px; text-align: left; }
        th { background: #ddd; }
        .error { color: red; }
    </style>
</head>
<body>
    <h1>Usuarios del directorio LDAP</h1>
    <p>Sesión iniciada como <strong><?= htmlspecialchars($_SESSION['usuario']) ?></strong> · <a href="logout.php">Cerrar sesión</a></p>
    <p>Servidor: <?= htmlspecialchars($ldap_host) ?> · Base: <?= htmlspecialchars($ldap_base) ?></p>

    <form method="get">
        <label>Unidad organizativa:
            <select name="ou">
                <option value="todos" <?= $ou === 'todos' ? 'selected' : '' ?>>Todas</option>
                <option value="profesores" <?= $ou === 'profesores' ? 'selected' : '' ?>>Profesores</option>
                <option value="alumnos" <?= $ou === 'alumnos' ? 'selected' : '' ?>>Alumnos</option>
            </select>
        </label>
        <label>Usuario (uid):
            <input type="text" name="uid" value="<?= htmlspecialchars($uid) ?>" placeholder="vacío = todos">
        </label>
        <button type="submit" name="buscar" value="1">Buscar</button>
    </form>

    <?php if ($error): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
    <?php elseif (isset($_GET['buscar'])): ?>
        <p><?= $usuarios['count'] ?> usuario(s) encontrado(s)</p>
        <?php if ($usuarios['count'] > 0): ?>
        <table>
            <tr>
                <th>UID</th><th>Nombre</th><th>Apellidos</th><th>Mail</th>
                <th>OU</th><th>uidNumber</th><th>Home</th>
            </tr>
            <?php for ($i = 0; $i < $usuarios['count']; $i++): $u = $usuarios[$i]; ?>
            <tr>
                <td><?= v($u, 'uid') ?></td>
                <td><?= v($u, 'cn') ?></td>
                <td><?= v($u, 'sn') ?></td>
                <td><?= v($u, 'mail') ?></td>
                <td><?= v($u, 'ou') ?></td>
                <td><?= v($u, 'uidnumber') ?></td>
                <td><?= v($u, 'homedirectory') ?></td>
            </tr>
            <?php endfor; ?>
        </table>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>
