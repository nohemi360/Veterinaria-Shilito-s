<?php
// ============================================================================
// API REST - VETERINARIA SHILITO'S (CITAS, SERVICIOS, SHILOPUNTOS Y CUENTAS)
// ============================================================================
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'estado';

function responder($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function sanitizarUsuario(array $u) {
    return [
        'id' => (int)($u['id'] ?? $u['id_usuario'] ?? 0),
        'nombre_completo' => $u['nombre_completo'] ?? '',
        'correo' => $u['correo'] ?? '',
        'telefono' => $u['telefono'] ?? '',
        'rol' => $u['rol'] ?? 'cliente',
        'shilopuntos' => (int)($u['shilopuntos'] ?? 150),
        'estado' => $u['estado'] ?? 'activo'
    ];
}

function obtenerServiciosDesdeDb(PDO $pdo) {
    $stmt = $pdo->query("SELECT codigo, nombre, categoria, descripcion, disponible, promo_titulo, promo_descripcion FROM servicios ORDER BY id_servicio ASC");
    $rows = $stmt->fetchAll();
    $servicios = [];
    foreach ($rows as $r) {
        $promo = null;
        if (!empty($r['promo_titulo']) && !empty($r['promo_descripcion'])) {
            $promo = [
                'titulo' => $r['promo_titulo'],
                'desc' => $r['promo_descripcion']
            ];
        }
        $servicios[] = [
            'codigo' => $r['codigo'],
            'nombre' => $r['nombre'],
            'categoria' => $r['categoria'],
            'descripcion' => $r['descripcion'],
            'disponible' => (bool)$r['disponible'],
            'promo' => $promo
        ];
    }
    return $servicios;
}

function cargarEstadoCompleto($usuarioId = null) {
    try {
        $pdo = getDbConnection();
        $cliente = $pdo->query("SELECT id_cliente AS id, nombre_completo AS nombre, shilopuntos FROM clientes WHERE id_cliente = 1")->fetch();
        if (!$cliente) {
            $pdo->exec("INSERT INTO clientes (id_cliente, nombre_completo, shilopuntos) VALUES (1, 'Nohemí González', 150)");
            $cliente = ['id' => 1, 'nombre' => 'Nohemí González', 'shilopuntos' => 150];
        }
        $servicios = obtenerServiciosDesdeDb($pdo);
        $citas = $pdo->query("
            SELECT id_cita AS id, nombre_dueno AS dueno, nombre_mascota AS mascota,
                   servicio_codigo, servicio_nombre, fecha_cita AS fecha,
                   TIME_FORMAT(hora_cita, '%H:%i') AS hora, estado, puntos_ganados
            FROM citas
            ORDER BY fecha_cita ASC, hora_cita ASC, id_cita DESC
        ")->fetchAll();

        $usuariosLista = [];
        try {
            $stmtU = $pdo->query("SELECT id_usuario AS id, nombre_completo, correo, telefono, rol, shilopuntos, estado FROM usuarios ORDER BY id_usuario ASC");
            $usuariosLista = array_map('sanitizarUsuario', $stmtU->fetchAll());
        } catch (Throwable $ignore) {}

        return [
            'ok' => true,
            'motor' => 'MySQL',
            'cliente' => [
                'id' => (int)$cliente['id'],
                'nombre' => $cliente['nombre'],
                'shilopuntos' => (int)$cliente['shilopuntos']
            ],
            'servicios' => $servicios,
            'citas' => $citas,
            'usuarios' => $usuariosLista
        ];
    } catch (Throwable $e) {
        $store = loadStore();
        $usuariosLista = array_map('sanitizarUsuario', $store['usuarios'] ?? []);
        return [
            'ok' => true,
            'motor' => 'Respaldo Local (JSON)',
            'cliente' => $store['cliente'],
            'servicios' => $store['servicios'],
            'citas' => $store['citas'],
            'usuarios' => $usuariosLista
        ];
    }
}

if ($method === 'GET' && ($action === 'estado' || $action === 'citas')) {
    responder(cargarEstadoCompleto());
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

// ----------------------------------------------------------------------------
// CREAR CUENTA DE USUARIO (INSERT)
// ----------------------------------------------------------------------------
if ($method === 'POST' && $action === 'registrar_usuario') {
    $nombre = trim($input['nombre_completo'] ?? $input['nombre'] ?? '');
    $correo = strtolower(trim($input['correo'] ?? ''));
    $telefono = trim($input['telefono'] ?? '');
    $password = (string)($input['contrasena'] ?? $input['password'] ?? '');
    $rol = ($input['rol'] ?? 'cliente') === 'admin' ? 'admin' : 'cliente';
    $shilopuntos = isset($input['shilopuntos']) ? max(0, (int)$input['shilopuntos']) : 150;
    $estado = ($input['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo';

    if ($nombre === '' || $correo === '' || $password === '') {
        responder(['ok' => false, 'error' => 'Completa nombre, correo y contraseña para crear tu cuenta.'], 400);
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        responder(['ok' => false, 'error' => 'Ingresa un correo electrónico válido.'], 400);
    }

    try {
        $pdo = getDbConnection();
        $check = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE LOWER(correo) = LOWER(?) LIMIT 1");
        $check->execute([$correo]);
        if ($check->fetch()) {
            responder(['ok' => false, 'error' => 'Ya existe una cuenta registrada con ese correo.'], 409);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $ins = $pdo->prepare("
            INSERT INTO usuarios (nombre_completo, correo, telefono, contrasena, rol, shilopuntos, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([$nombre, $correo, $telefono, $hash, $rol, $shilopuntos, $estado]);
        $nuevoId = (int)$pdo->lastInsertId();

        $usuarioCreado = [
            'id' => $nuevoId,
            'nombre_completo' => $nombre,
            'correo' => $correo,
            'telefono' => $telefono,
            'rol' => $rol,
            'shilopuntos' => $shilopuntos,
            'estado' => $estado
        ];

        $estadoActual = cargarEstadoCompleto($nuevoId);
        $estadoActual['usuario_activo'] = $usuarioCreado;
        $estadoActual['mensaje'] = "¡Cuenta creada para {$nombre}! Ya puedes consultar y agendar citas.";
        responder($estadoActual, 201);
    } catch (Throwable $e) {
        $store = loadStore();
        foreach ($store['usuarios'] as $u) {
            if (strtolower($u['correo'] ?? '') === $correo) {
                responder(['ok' => false, 'error' => 'Ya existe una cuenta registrada con ese correo.'], 409);
            }
        }

        $nuevoId = count($store['usuarios']) > 0 ? (max(array_column($store['usuarios'], 'id')) + 1) : 1;
        $nuevoUsuario = [
            'id' => $nuevoId,
            'nombre_completo' => $nombre,
            'correo' => $correo,
            'telefono' => $telefono,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'rol' => $rol,
            'shilopuntos' => $shilopuntos,
            'estado' => $estado
        ];
        $store['usuarios'][] = $nuevoUsuario;
        saveStore($store);

        $estadoActual = cargarEstadoCompleto($nuevoId);
        $estadoActual['usuario_activo'] = sanitizarUsuario($nuevoUsuario);
        $estadoActual['mensaje'] = "¡Cuenta creada para {$nombre}! Ya puedes consultar y agendar citas.";
        responder($estadoActual, 201);
    }
}

// ----------------------------------------------------------------------------
// INICIAR SESIÓN (SELECT)
// ----------------------------------------------------------------------------
if ($method === 'POST' && $action === 'iniciar_sesion') {
    $correo = strtolower(trim($input['correo'] ?? ''));
    $password = (string)($input['contrasena'] ?? $input['password'] ?? '');

    if ($correo === '' || $password === '') {
        responder(['ok' => false, 'error' => 'Ingresa tu correo y contraseña.'], 400);
    }

    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE LOWER(correo) = LOWER(?) LIMIT 1");
        $stmt->execute([$correo]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['contrasena'] ?? '')) {
            responder(['ok' => false, 'error' => 'Correo o contraseña incorrectos.'], 401);
        }

        if (($user['estado'] ?? 'activo') === 'inactivo') {
            responder(['ok' => false, 'error' => 'Esta cuenta se encuentra inactiva.'], 403);
        }

        $usuarioSanitizado = sanitizarUsuario($user);
        $estadoActual = cargarEstadoCompleto($usuarioSanitizado['id']);
        $estadoActual['usuario_activo'] = $usuarioSanitizado;
        $estadoActual['mensaje'] = "Bienvenido/a de nuevo, {$usuarioSanitizado['nombre_completo']}.";
        responder($estadoActual);
    } catch (Throwable $e) {
        $store = loadStore();
        foreach ($store['usuarios'] as $u) {
            if (strtolower($u['correo'] ?? '') === $correo && password_verify($password, $u['password_hash'] ?? '')) {
                if (($u['estado'] ?? 'activo') === 'inactivo') {
                    responder(['ok' => false, 'error' => 'Esta cuenta se encuentra inactiva.'], 403);
                }
                $usuarioSanitizado = sanitizarUsuario($u);
                $estadoActual = cargarEstadoCompleto($usuarioSanitizado['id']);
                $estadoActual['usuario_activo'] = $usuarioSanitizado;
                $estadoActual['mensaje'] = "Bienvenido/a de nuevo, {$usuarioSanitizado['nombre_completo']}.";
                responder($estadoActual);
            }
        }
        responder(['ok' => false, 'error' => 'Correo o contraseña incorrectos.'], 401);
    }
}

// ----------------------------------------------------------------------------
// ACTUALIZAR PERFIL DE USUARIO (UPDATE)
// ----------------------------------------------------------------------------
if (($method === 'PATCH' || $method === 'POST') && $action === 'actualizar_usuario') {
    $idUsuario = (int)($input['id'] ?? 0);
    $nombre = trim($input['nombre_completo'] ?? '');
    $correo = strtolower(trim($input['correo'] ?? ''));
    $telefono = trim($input['telefono'] ?? '');
    $password = (string)($input['contrasena'] ?? '');

    if ($idUsuario <= 0 || $nombre === '' || $correo === '') {
        responder(['ok' => false, 'error' => 'Nombre y correo son obligatorios para actualizar tu cuenta.'], 400);
    }

    try {
        $pdo = getDbConnection();
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE usuarios SET nombre_completo = ?, correo = ?, telefono = ?, contrasena = ? WHERE id_usuario = ?");
            $stmt->execute([$nombre, $correo, $telefono, $hash, $idUsuario]);
        } else {
            $stmt = $pdo->prepare("UPDATE usuarios SET nombre_completo = ?, correo = ?, telefono = ? WHERE id_usuario = ?");
            $stmt->execute([$nombre, $correo, $telefono, $idUsuario]);
        }

        $stmtU = $pdo->prepare("SELECT * FROM usuarios WHERE id_usuario = ? LIMIT 1");
        $stmtU->execute([$idUsuario]);
        $actualizado = $stmtU->fetch();

        $estadoActual = cargarEstadoCompleto($idUsuario);
        $estadoActual['usuario_activo'] = $actualizado ? sanitizarUsuario($actualizado) : null;
        $estadoActual['mensaje'] = "Datos de tu cuenta actualizados.";
        responder($estadoActual);
    } catch (Throwable $e) {
        $store = loadStore();
        $actualizado = null;
        foreach ($store['usuarios'] as &$u) {
            if ((int)$u['id'] === $idUsuario) {
                $u['nombre_completo'] = $nombre;
                $u['correo'] = $correo;
                $u['telefono'] = $telefono;
                if ($password !== '') {
                    $u['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                }
                $actualizado = sanitizarUsuario($u);
                break;
            }
        }
        unset($u);
        saveStore($store);

        $estadoActual = cargarEstadoCompleto($idUsuario);
        $estadoActual['usuario_activo'] = $actualizado;
        $estadoActual['mensaje'] = "Datos de tu cuenta actualizados.";
        responder($estadoActual);
    }
}

// ----------------------------------------------------------------------------
// ELIMINAR CUENTA DE USUARIO (DELETE)
// ----------------------------------------------------------------------------
if (($method === 'DELETE' || $method === 'POST') && $action === 'eliminar_usuario') {
    $idUsuario = (int)($input['id'] ?? 0);
    if ($idUsuario <= 0) {
        responder(['ok' => false, 'error' => 'ID de usuario no válido.'], 400);
    }

    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare("DELETE FROM usuarios WHERE id_usuario = ?");
        $stmt->execute([$idUsuario]);
        $estadoActual = cargarEstadoCompleto();
        $estadoActual['mensaje'] = "Tu cuenta ha sido eliminada correctamente.";
        responder($estadoActual);
    } catch (Throwable $e) {
        $store = loadStore();
        $store['usuarios'] = array_values(array_filter($store['usuarios'], fn($u) => (int)$u['id'] !== $idUsuario));
        saveStore($store);
        $estadoActual = cargarEstadoCompleto();
        $estadoActual['mensaje'] = "Tu cuenta ha sido eliminada correctamente.";
        responder($estadoActual);
    }
}

// ----------------------------------------------------------------------------
// CREAR CITA
// ----------------------------------------------------------------------------
if ($method === 'POST' && $action === 'crear_cita') {
    $dueno = trim($input['dueno'] ?? '');
    $mascota = trim($input['mascota'] ?? '');
    $servicioCodigo = trim($input['servicio_codigo'] ?? '');
    $fecha = trim($input['fecha'] ?? '');
    $hora = trim($input['hora'] ?? '');
    $idUsuario = isset($input['id_usuario']) ? (int)$input['id_usuario'] : null;

    if ($dueno === '' || $mascota === '' || $servicioCodigo === '' || $fecha === '' || $hora === '') {
        responder(['ok' => false, 'error' => 'Todos los campos de la cita son obligatorios.'], 400);
    }

    $puntosGanados = ($servicioCodigo === 'unas') ? 70 : 50;

    try {
        $pdo = getDbConnection();
        $stmtServ = $pdo->prepare("SELECT nombre, disponible FROM servicios WHERE codigo = ? LIMIT 1");
        $stmtServ->execute([$servicioCodigo]);
        $serv = $stmtServ->fetch();

        if (!$serv || !(bool)$serv['disponible']) {
            responder(['ok' => false, 'error' => 'El servicio seleccionado no está disponible en este momento.'], 400);
        }

        $pdo->beginTransaction();

        $stmtMascota = $pdo->prepare("SELECT id_mascota FROM mascotas WHERE id_cliente = 1 AND LOWER(nombre_mascota) = LOWER(?) LIMIT 1");
        $stmtMascota->execute([$mascota]);
        if (!$stmtMascota->fetch()) {
            $insMascota = $pdo->prepare("INSERT INTO mascotas (id_cliente, nombre_mascota) VALUES (1, ?)");
            $insMascota->execute([$mascota]);
        }

        $insCita = $pdo->prepare("
            INSERT INTO citas (id_cliente, nombre_dueno, nombre_mascota, servicio_codigo, servicio_nombre, fecha_cita, hora_cita, estado, puntos_ganados)
            VALUES (1, ?, ?, ?, ?, ?, ?, 'Confirmada', ?)
        ");
        $insCita->execute([$dueno, $mascota, $servicioCodigo, $serv['nombre'], $fecha, $hora, $puntosGanados]);
        $nuevaId = (int)$pdo->lastInsertId();

        $updPuntos = $pdo->prepare("UPDATE clientes SET nombre_completo = ?, shilopuntos = shilopuntos + ? WHERE id_cliente = 1");
        $updPuntos->execute([$dueno, $puntosGanados]);

        if ($idUsuario && $idUsuario > 0) {
            try {
                $pdo->prepare("UPDATE usuarios SET shilopuntos = shilopuntos + ? WHERE id_usuario = ?")->execute([$puntosGanados, $idUsuario]);
            } catch (Throwable $ignore) {}
        }

        $hist = $pdo->prepare("INSERT INTO historial_puntos (id_cliente, tipo, puntos, motivo) VALUES (1, 'GANADO', ?, ?)");
        $hist->execute([$puntosGanados, "Cita agendada: " . $serv['nombre'] . " para " . $mascota]);

        $pdo->commit();

        $estadoActual = cargarEstadoCompleto($idUsuario);
        $estadoActual['mensaje'] = "¡Cita confirmada para {$mascota}! Ganaste +{$puntosGanados} ShiloPuntos.";
        $estadoActual['nueva_cita_id'] = $nuevaId;
        responder($estadoActual, 201);
    } catch (Throwable $e) {
        $store = loadStore();
        $servicioEncontrado = null;
        foreach ($store['servicios'] as $s) {
            if ($s['codigo'] === $servicioCodigo && $s['disponible']) {
                $servicioEncontrado = $s;
                break;
            }
        }
        if (!$servicioEncontrado) {
            responder(['ok' => false, 'error' => 'El servicio seleccionado no está disponible.'], 400);
        }
        $nuevaId = count($store['citas']) > 0 ? (max(array_column($store['citas'], 'id')) + 1) : 101;
        $cita = [
            'id' => $nuevaId,
            'id_usuario' => $idUsuario,
            'dueno' => $dueno,
            'mascota' => $mascota,
            'servicio_codigo' => $servicioCodigo,
            'servicio_nombre' => $servicioEncontrado['nombre'],
            'fecha' => $fecha,
            'hora' => $hora,
            'estado' => 'Confirmada',
            'puntos_ganados' => $puntosGanados
        ];
        array_unshift($store['citas'], $cita);
        $store['cliente']['nombre'] = $dueno;
        $store['cliente']['shilopuntos'] = (int)$store['cliente']['shilopuntos'] + $puntosGanados;
        if ($idUsuario && $idUsuario > 0) {
            foreach ($store['usuarios'] as &$u) {
                if ((int)$u['id'] === $idUsuario) {
                    $u['shilopuntos'] = (int)$u['shilopuntos'] + $puntosGanados;
                    break;
                }
            }
            unset($u);
        }
        saveStore($store);

        $estadoActual = cargarEstadoCompleto($idUsuario);
        $estadoActual['mensaje'] = "¡Cita confirmada para {$mascota}! Ganaste +{$puntosGanados} ShiloPuntos.";
        responder($estadoActual, 201);
    }
}

// ----------------------------------------------------------------------------
// ACTUALIZAR ESTADO DE CITA
// ----------------------------------------------------------------------------
if (($method === 'PATCH' || $method === 'POST') && $action === 'actualizar_estado') {
    $idCita = (int)($input['id'] ?? 0);
    $nuevoEstado = trim($input['estado'] ?? '');
    $permitidos = ['Pendiente', 'Confirmada', 'Completada', 'Cancelada'];

    if ($idCita <= 0 || !in_array($nuevoEstado, $permitidos, true)) {
        responder(['ok' => false, 'error' => 'Datos de estado no válidos.'], 400);
    }

    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare("UPDATE citas SET estado = ? WHERE id_cita = ?");
        $stmt->execute([$nuevoEstado, $idCita]);
        $estadoActual = cargarEstadoCompleto();
        $estadoActual['mensaje'] = "Estado de la cita #{$idCita} actualizado a {$nuevoEstado}.";
        responder($estadoActual);
    } catch (Throwable $e) {
        $store = loadStore();
        foreach ($store['citas'] as &$c) {
            if ((int)$c['id'] === $idCita) {
                $c['estado'] = $nuevoEstado;
                break;
            }
        }
        unset($c);
        saveStore($store);
        $estadoActual = cargarEstadoCompleto();
        $estadoActual['mensaje'] = "Estado de la cita #{$idCita} actualizado a {$nuevoEstado}.";
        responder($estadoActual);
    }
}

// ----------------------------------------------------------------------------
// SUMAR O CANJEAR PUNTOS
// ----------------------------------------------------------------------------
if ($method === 'POST' && $action === 'sumar_puntos') {
    $delta = (int)($input['puntos'] ?? 20);
    if ($delta === 0) $delta = 20;

    try {
        $pdo = getDbConnection();
        $pdo->prepare("UPDATE clientes SET shilopuntos = GREATEST(0, shilopuntos + ?) WHERE id_cliente = 1")->execute([$delta]);
        $tipo = $delta > 0 ? 'GANADO' : 'CANJEADO';
        $motivo = $delta > 0 ? "Bonificación / Actividad ShiloPuntos" : "Canje de beneficio en clínica";
        $pdo->prepare("INSERT INTO historial_puntos (id_cliente, tipo, puntos, motivo) VALUES (1, ?, ?, ?)")->execute([$tipo, abs($delta), $motivo]);
        $estadoActual = cargarEstadoCompleto();
        $estadoActual['mensaje'] = $delta > 0 ? "¡Se sumaron +{$delta} ShiloPuntos!" : "Se canjearon " . abs($delta) . " ShiloPuntos.";
        responder($estadoActual);
    } catch (Throwable $e) {
        $store = loadStore();
        $actual = (int)$store['cliente']['shilopuntos'];
        $store['cliente']['shilopuntos'] = max(0, $actual + $delta);
        saveStore($store);
        $estadoActual = cargarEstadoCompleto();
        $estadoActual['mensaje'] = $delta > 0 ? "¡Se sumaron +{$delta} ShiloPuntos!" : "Se canjearon " . abs($delta) . " ShiloPuntos.";
        responder($estadoActual);
    }
}

if ($method === 'POST' && $action === 'canjear_premio') {
    $costo = (int)($input['costo'] ?? 100);
    $premio = trim($input['premio'] ?? 'Premio ShiloPuntos');

    try {
        $pdo = getDbConnection();
        $cliente = $pdo->query("SELECT shilopuntos FROM clientes WHERE id_cliente = 1")->fetch();
        $actual = (int)($cliente['shilopuntos'] ?? 0);
        if ($actual < $costo) {
            responder(['ok' => false, 'error' => "Necesitas al menos {$costo} ShiloPuntos para canjear {$premio}."], 400);
        }
        $pdo->prepare("UPDATE clientes SET shilopuntos = shilopuntos - ? WHERE id_cliente = 1")->execute([$costo]);
        $pdo->prepare("INSERT INTO historial_puntos (id_cliente, tipo, puntos, motivo) VALUES (1, 'CANJEADO', ?, ?)")->execute([$costo, "Canje: {$premio}"]);
        $estadoActual = cargarEstadoCompleto();
        $estadoActual['mensaje'] = "¡Canjeaste '{$premio}' por {$costo} ShiloPuntos!";
        responder($estadoActual);
    } catch (Throwable $e) {
        $store = loadStore();
        $actual = (int)$store['cliente']['shilopuntos'];
        if ($actual < $costo) {
            responder(['ok' => false, 'error' => "Necesitas al menos {$costo} ShiloPuntos para canjear {$premio}."], 400);
        }
        $store['cliente']['shilopuntos'] = $actual - $costo;
        saveStore($store);
        $estadoActual = cargarEstadoCompleto();
        $estadoActual['mensaje'] = "¡Canjeaste '{$premio}' por {$costo} ShiloPuntos!";
        responder($estadoActual);
    }
}

responder(['ok' => false, 'error' => 'Acción no encontrada.'], 404);
