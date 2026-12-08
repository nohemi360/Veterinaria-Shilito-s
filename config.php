<?php
// ============================================================================
// CONEXIÓN A BASE DE DATOS - VETERINARIA SHILITO'S
// ============================================================================
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'veterinaria_shilitos');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

define('FALLBACK_JSON_PATH', __DIR__ . '/data_store.json');

function getDbConnection() {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    return new PDO($dsn, DB_USER, DB_PASS, $options);
}

function getDefaultStore() {
    return [
        'cliente' => [
            'id' => 1,
            'nombre' => 'Nohemí González',
            'shilopuntos' => 150
        ],
        'usuarios' => [
            [
                'id' => 1,
                'nombre_completo' => 'Nohemí González',
                'correo' => 'contacto@veterinariashilitos.com',
                'telefono' => '+52 (81) 1234-5678',
                'password_hash' => password_hash('123456', PASSWORD_DEFAULT),
                'rol' => 'admin',
                'shilopuntos' => 150,
                'estado' => 'activo'
            ]
        ],
        'servicios' => [
            [
                'codigo' => 'chequeo',
                'nombre' => 'Chequeo General',
                'categoria' => 'medico',
                'descripcion' => 'Revisión física completa y diagnósticos',
                'disponible' => true,
                'promo' => [
                    'titulo' => '¡15% DE DESCUENTO EN TU PRIMERA CONSULTA!',
                    'desc' => 'Obtén un 15% de descuento en el chequeo general agendando hoy mismo.'
                ]
            ],
            [
                'codigo' => 'esterilizacion',
                'nombre' => 'Esterilización',
                'categoria' => 'medico',
                'descripcion' => 'Cirugía ambulatoria bajo cita previa',
                'disponible' => true,
                'promo' => [
                    'titulo' => '¡INCLUYE KIT DE RECUPERACIÓN GRATIS!',
                    'desc' => 'Tu cita de esterilización incluye el primer cambio de vendaje de regalo.'
                ]
            ],
            [
                'codigo' => 'tratamiento',
                'nombre' => 'Tratamientos Especializados',
                'categoria' => 'medico',
                'descripcion' => 'Tratamiento para enfermedades crónicas',
                'disponible' => false,
                'promo' => null
            ],
            [
                'codigo' => 'bano',
                'nombre' => 'Baño Sanitario y Medicado',
                'categoria' => 'estetica',
                'descripcion' => 'Incluye secado y cepillado especial',
                'disponible' => true,
                'promo' => [
                    'titulo' => '¡DESCUENTO EN BAÑO SANITARIO!',
                    'desc' => 'Añade corte de uñas por solo $30 adicionales al agendar baño.'
                ]
            ],
            [
                'codigo' => 'corte',
                'nombre' => 'Corte de Pelo y Peinado',
                'categoria' => 'estetica',
                'descripcion' => 'Estilos según la raza de tu mascota',
                'disponible' => true,
                'promo' => [
                    'titulo' => '¡PROMO ESTÉTICA PELUDITA!',
                    'desc' => '10% de descuento en servicios de peinado estilizado.'
                ]
            ],
            [
                'codigo' => 'unas',
                'nombre' => 'Corte de Uñas y Oídos',
                'categoria' => 'estetica',
                'descripcion' => 'Cuidado e higiene preventiva',
                'disponible' => true,
                'promo' => [
                    'titulo' => '¡OFERTA EXPRESS!',
                    'desc' => 'Servicio rápido de uñas y oídos con 20 ShiloPuntos de regalo.'
                ]
            ]
        ],
        'citas' => [
            [
                'id' => 101,
                'id_usuario' => 1,
                'dueno' => 'Nohemí González',
                'mascota' => 'Shiloh',
                'servicio_codigo' => 'bano',
                'servicio_nombre' => 'Baño Sanitario y Medicado',
                'fecha' => date('Y-m-d', strtotime('+2 days')),
                'hora' => '10:30',
                'estado' => 'Confirmada',
                'puntos_ganados' => 50
            ]
        ]
    ];
}

function loadStore() {
    if (!file_exists(FALLBACK_JSON_PATH)) {
        $initial = getDefaultStore();
        saveStore($initial);
        return $initial;
    }
    $raw = file_get_contents(FALLBACK_JSON_PATH);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return getDefaultStore();
    }
    if (!isset($decoded['usuarios']) || !is_array($decoded['usuarios'])) {
        $decoded['usuarios'] = getDefaultStore()['usuarios'];
    }
    return $decoded;
}

function saveStore(array $data) {
    file_put_contents(FALLBACK_JSON_PATH, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
