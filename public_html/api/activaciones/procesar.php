<?php
// api/activaciones/procesar.php — Unificado todos los niveles

if (file_exists(__DIR__ . '/../../includes/bootstrap.php')) {
    require_once __DIR__ . '/../../includes/bootstrap.php';
} else { session_start(); }

$rol     = strtolower($_SESSION['user_role'] ?? '');
$user_id = $_SESSION['user_id'] ?? null;

// ── Permisos — todos los roles operativos ─────────────────
$permitidos = [
    'admin','administrador','superadmin','super admin',
    'circunscripcion','coordinadores_circunscripcion','coordinador_circunscripcion',
    'coordinador_estatal',
    'coordinador_regional','regional',
    'coordinador_zona',
];
if (!in_array($rol, $permitidos)) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'msg'=>'Sin permisos']);
    exit();
}

// ── Conexión PDO ──────────────────────────────────────────
try {
    $dbConfigPath = __DIR__ . '/../../includes/database.php';
    $dbConfig = file_exists($dbConfigPath) ? require $dbConfigPath : [
        'host'     => 'localhost',
        'database' => 'u881824383_pverde',
        'username' => 'u881824383_proyverde',
        'password' => 'PProyectoverde8#',
        'charset'  => 'utf8mb4',
        'options'  => [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                       PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
    ];
    $dsn = "mysql:host={$dbConfig['host']};dbname={$dbConfig['database']};charset={$dbConfig['charset']}";
    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], $dbConfig['options'] ?? []);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'msg'=>'DB error: '.$e->getMessage()]);
    exit();
}

header('Content-Type: application/json');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── FILTROS TERRITORIALES por rol ─────────────────────────
$estado_coord      = null;   // estatal: su estado
$estados_circ      = [];     // circ: sus estados
$municipios_region = [];     // regional: sus municipios
$secciones_zona    = [];     // zona: sus secciones

if ($rol === 'coordinador_estatal') {
    $stmt = $pdo->prepare("SELECT estado FROM coordinador_estatal WHERE id=?");
    $stmt->execute([$user_id]);
    $estado_coord = $stmt->fetchColumn() ?: ($_SESSION['user_estado'] ?? '');
    if (!$estado_coord) {
        echo json_encode(['ok'=>false,'msg'=>'Coordinador estatal sin estado asignado']);
        exit();
    }

} elseif (in_array($rol, ['circunscripcion','coordinadores_circunscripcion','coordinador_circunscripcion'])) {
    $user_circ = $_SESSION['user_circunscripcion'] ?? '';
    $CIRCS = [
        'Circunscripcion 1' => ['Baja California','Baja California Sur','Chihuahua','Durango','Jalisco','Nayarit','Sinaloa','Sonora'],
        'Circunscripcion 2' => ['Aguascalientes','Coahuila','Guanajuato','Nuevo Leon','San Luis Potosi','Tamaulipas','Zacatecas'],
        'Circunscripcion 3' => ['Campeche','Chiapas','Oaxaca','Quintana Roo','Tabasco','Veracruz','Yucatan'],
        'Circunscripcion 4' => ['Ciudad de Mexico','Guerrero','Hidalgo','Morelos','Puebla','Tlaxcala'],
        'Circunscripcion 5' => ['Colima','Estado de Mexico','Michoacan','Queretaro'],
    ];
    $estados_circ = $CIRCS[$user_circ] ?? [];
    if (empty($estados_circ)) {
        echo json_encode(['ok'=>false,'msg'=>'Circunscripcion no configurada']);
        exit();
    }

} elseif (in_array($rol, ['coordinador_regional','regional'])) {
    $user_region = $_SESSION['user_region'] ?? '';
    $user_estado = $_SESSION['user_estado'] ?? '';
    if ($user_region) {
        $st = $pdo->prepare("SELECT municipio FROM region_municipios WHERE region_id=?");
        $st->execute([$user_region]);
        $municipios_region = $st->fetchAll(PDO::FETCH_COLUMN);
    }
    // Sin municipios de region -> restringir al menos por estado
    if (empty($municipios_region)) {
        $estado_coord = $user_estado;
    }

} elseif ($rol === 'coordinador_zona') {
    $user_zona   = $_SESSION['user_zona_nombre'] ?? '';
    $user_estado = $_SESSION['user_estado'] ?? '';
    // Intentar primero desde secciones_electorales (tabla legacy)
    if ($user_zona) {
        $st = $pdo->prepare("SELECT nombre_seccion FROM secciones_electorales WHERE TRIM(zona_asignada)=TRIM(?) AND activo=1");
        $st->execute([$user_zona]);
        $secciones_zona = $st->fetchAll(PDO::FETCH_COLUMN);
    }
    // Fallback: cargar desde zonas_estatales (tabla principal)
    if (empty($secciones_zona)) {
        $zona_id_s = (int)($_SESSION['user_zona_id'] ?? 0);
        // Intentar por ID de sesión
        if ($zona_id_s > 0) {
            $stZ = $pdo->prepare("SELECT secciones FROM zonas_estatales WHERE id = ? LIMIT 1");
            $stZ->execute([$zona_id_s]);
            $secJson = $stZ->fetchColumn();
            if ($secJson) $secciones_zona = json_decode($secJson, true) ?: [];
        }
        // Si no, buscar por coordinador_zona.zona → zonas_estatales
        if (empty($secciones_zona)) {
            $stCZ = $pdo->prepare("
                SELECT z.secciones FROM coordinador_zona cz
                INNER JOIN zonas_estatales z ON cz.zona = z.id
                WHERE cz.id = ? LIMIT 1
            ");
            $stCZ->execute([$user_id]);
            $secJson2 = $stCZ->fetchColumn();
            if ($secJson2) $secciones_zona = json_decode($secJson2, true) ?: [];
        }
    }
}

// ── Verificar scope territorial de una activacion ─────────
function verificarScope(PDO $pdo, int $id, string $rol, ?string $estado_coord,
                        array $estados_circ, array $municipios_region, array $secciones_zona): bool {
    $check = $pdo->prepare("SELECT estado, municipio, seccion_electoral FROM activaciones WHERE id=?");
    $check->execute([$id]);
    $row = $check->fetch();
    if (!$row) return false;

    if (in_array($rol, ['admin','administrador','superadmin','super admin'])) return true;
    if ($rol === 'coordinador_estatal' && $estado_coord)
        return $row['estado'] === $estado_coord;
    if (in_array($rol, ['circunscripcion','coordinadores_circunscripcion','coordinador_circunscripcion']))
        return in_array($row['estado'], $estados_circ);
    if (in_array($rol, ['coordinador_regional','regional'])) {
        if (!empty($municipios_region)) return in_array($row['municipio'], $municipios_region);
        if ($estado_coord)              return $row['estado'] === $estado_coord;
    }
    if ($rol === 'coordinador_zona')
        return in_array($row['seccion_electoral'], $secciones_zona);
    return false;
}

// ── Generar codigo de referencia ──────────────────────────
function generarCodigo(PDO $pdo): string {
    $prefix = 'ACT-'.date('ymd').'-';
    $stmt = $pdo->prepare("SELECT codigo_referencia FROM activaciones WHERE codigo_referencia LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$prefix.'%']);
    $ultimo = $stmt->fetchColumn();
    $num = $ultimo ? (intval(substr($ultimo, -3))+1) : 1;
    return $prefix.str_pad($num, 3, '0', STR_PAD_LEFT);
}

// ── CREATE ────────────────────────────────────────────────
if ($action === 'create') {
    $titulo  = trim($_POST['titulo']         ?? '');
    $tipo    = $_POST['tipo']                ?? 'territorial';
    $fecha   = $_POST['fecha_actividad']     ?? null;
    $estatus = $_POST['estatus']             ?? 'programada';

    if (!$titulo) { echo json_encode(['ok'=>false,'msg'=>'Titulo requerido']); exit(); }

    // Estado: roles con scope fijo usan estado_coord; admin/circ toman del POST
    if ($estado_coord) {
        $estado_post = $estado_coord;
    } else {
        $estado_post = trim($_POST['estado'] ?? '');
        if (!empty($estados_circ) && $estado_post && !in_array($estado_post, $estados_circ)) {
            echo json_encode(['ok'=>false,'msg'=>'Estado fuera de tu circunscripcion']); exit();
        }
    }

    $municipio_post = trim($_POST['municipio'] ?? '');
    if (!empty($municipios_region) && $municipio_post && !in_array($municipio_post, $municipios_region)) {
        echo json_encode(['ok'=>false,'msg'=>'Municipio fuera de tu region']); exit();
    }

    $seccion_post = trim($_POST['seccion_electoral'] ?? '');
    if (!empty($secciones_zona) && $seccion_post && !in_array($seccion_post, $secciones_zona)) {
        echo json_encode(['ok'=>false,'msg'=>'Seccion fuera de tu zona']); exit();
    }

    $codigo = generarCodigo($pdo);

    try {
        $stmt = $pdo->prepare("
            INSERT INTO activaciones
                (codigo_referencia, titulo, tipo, estatus, estado, municipio, fecha_actividad,
                 coordinador, seccion_electoral, contactos_estimados, asistentes_estimados,
                 costo, notas, latitud, longitud, fotos, candidato, colonia,
                 creado_por_id, creado_por_rol, activo)
            VALUES
                (:codigo, :titulo, :tipo, :estatus, :estado, :municipio, :fecha,
                 :coordinador, :seccion, :contactos, :asistentes,
                 :costo, :notas, :lat, :lng, :fotos, :candidato, :colonia,
                 :creado_por_id, :creado_por_rol, 1)
        ");
        $stmt->execute([
            ':codigo'        => $codigo,
            ':titulo'        => $titulo,
            ':tipo'          => $tipo,
            ':estatus'       => $estatus,
            ':estado'        => $estado_post,
            ':municipio'     => $municipio_post,
            ':fecha'         => $fecha ?: null,
            ':coordinador'   => trim($_POST['coordinador']          ?? ''),
            ':seccion'       => $seccion_post,
            ':contactos'     => intval($_POST['contactos_estimados']  ?? 0),
            ':asistentes'    => intval($_POST['asistentes_estimados'] ?? 0),
            ':costo'         => floatval($_POST['costo']              ?? 0),
            ':notas'         => trim($_POST['notas']                  ?? ''),
            ':lat'           => $_POST['latitud']  ? floatval($_POST['latitud'])  : null,
            ':lng'           => $_POST['longitud'] ? floatval($_POST['longitud']) : null,
            ':fotos'         => $_POST['fotos']    ?? '[]',
            ':candidato'     => trim($_POST['candidato']              ?? ''),
            ':colonia'       => trim($_POST['colonia']                ?? ''),
            ':creado_por_id' => $user_id,
            ':creado_por_rol'=> $rol,
        ]);
        echo json_encode(['ok'=>true, 'id'=>$pdo->lastInsertId(), 'codigo'=>$codigo]);
    } catch (PDOException $e) {
        echo json_encode(['ok'=>false,'msg'=>'Error de BD al crear: '.$e->getMessage()]);
    }
    exit();
}

// ── UPDATE ────────────────────────────────────────────────
if ($action === 'update') {
    $id = intval($_POST['id'] ?? 0);
    if (!$id) { echo json_encode(['ok'=>false,'msg'=>'ID requerido']); exit(); }

    if (!verificarScope($pdo, $id, $rol, $estado_coord, $estados_circ, $municipios_region, $secciones_zona)) {
        echo json_encode(['ok'=>false,'msg'=>'No tienes permiso para editar esta activacion']); exit();
    }

    $estado_post    = $estado_coord ?: trim($_POST['estado']           ?? '');
    $municipio_post = trim($_POST['municipio']         ?? '');
    $seccion_post   = trim($_POST['seccion_electoral'] ?? '');

    // Re-validar territorialmente en update
    if (!empty($municipios_region) && $municipio_post && !in_array($municipio_post, $municipios_region)) {
        echo json_encode(['ok'=>false,'msg'=>'Municipio fuera de tu region']); exit();
    }
    if (!empty($secciones_zona) && $seccion_post && !in_array($seccion_post, $secciones_zona)) {
        echo json_encode(['ok'=>false,'msg'=>'Seccion fuera de tu zona']); exit();
    }

    try {
        $stmt = $pdo->prepare("
            UPDATE activaciones SET
                titulo               = :titulo,
                tipo                 = :tipo,
                estatus              = :estatus,
                estado               = :estado,
                municipio            = :municipio,
                fecha_actividad      = :fecha,
                coordinador          = :coordinador,
                seccion_electoral    = :seccion,
                contactos_estimados  = :contactos,
                asistentes_estimados = :asistentes,
                costo                = :costo,
                notas                = :notas,
                latitud              = :lat,
                longitud             = :lng,
                fotos                = :fotos,
                candidato            = :candidato,
                colonia              = :colonia
            WHERE id=:id AND activo=1
        ");
        $stmt->execute([
            ':titulo'     => trim($_POST['titulo']            ?? ''),
            ':tipo'       => $_POST['tipo']                   ?? 'territorial',
            ':estatus'    => $_POST['estatus']                ?? 'programada',
            ':estado'     => $estado_post,
            ':municipio'  => $municipio_post,
            ':fecha'      => $_POST['fecha_actividad']        ?: null,
            ':coordinador'=> trim($_POST['coordinador']       ?? ''),
            ':seccion'    => $seccion_post,
            ':contactos'  => intval($_POST['contactos_estimados']  ?? 0),
            ':asistentes' => intval($_POST['asistentes_estimados'] ?? 0),
            ':costo'      => floatval($_POST['costo']              ?? 0),
            ':notas'      => trim($_POST['notas']                  ?? ''),
            ':lat'        => $_POST['latitud']  ? floatval($_POST['latitud'])  : null,
            ':lng'        => $_POST['longitud'] ? floatval($_POST['longitud']) : null,
            ':fotos'      => $_POST['fotos']    ?? '[]',
            ':candidato'  => trim($_POST['candidato']              ?? ''),
            ':colonia'    => trim($_POST['colonia']                ?? ''),
            ':id'         => $id,
        ]);
        echo json_encode(['ok'=>true]);
    } catch (PDOException $e) {
        echo json_encode(['ok'=>false,'msg'=>'Error de BD al actualizar: '.$e->getMessage()]);
    }
    exit();
}

// ── DELETE (soft) ─────────────────────────────────────────
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    if (!$id) { echo json_encode(['ok'=>false,'msg'=>'ID requerido']); exit(); }

    if (!verificarScope($pdo, $id, $rol, $estado_coord, $estados_circ, $municipios_region, $secciones_zona)) {
        echo json_encode(['ok'=>false,'msg'=>'No tienes permiso para eliminar esta activacion']); exit();
    }

    try {
        $pdo->prepare("UPDATE activaciones SET activo=0 WHERE id=:id")->execute([':id'=>$id]);
        echo json_encode(['ok'=>true]);
    } catch (PDOException $e) {
        echo json_encode(['ok'=>false,'msg'=>'Error de BD al eliminar: '.$e->getMessage()]);
    }
    exit();
}

// ── LIST (uso futuro / debug) ─────────────────────────────
if ($action === 'list') {
    try {
        if ($estado_coord) {
            $stmt = $pdo->prepare("SELECT * FROM activaciones WHERE activo=1 AND estado=? ORDER BY fecha_creacion DESC");
            $stmt->execute([$estado_coord]);
        } elseif (!empty($estados_circ)) {
            $ph = implode(',', array_fill(0, count($estados_circ), '?'));
            $stmt = $pdo->prepare("SELECT * FROM activaciones WHERE activo=1 AND estado IN ($ph) ORDER BY fecha_creacion DESC");
            $stmt->execute($estados_circ);
        } elseif (!empty($municipios_region)) {
            $ph = implode(',', array_fill(0, count($municipios_region), '?'));
            $stmt = $pdo->prepare("SELECT * FROM activaciones WHERE activo=1 AND municipio IN ($ph) ORDER BY fecha_creacion DESC");
            $stmt->execute($municipios_region);
        } elseif (!empty($secciones_zona)) {
            $ph = implode(',', array_fill(0, count($secciones_zona), '?'));
            $stmt = $pdo->prepare("SELECT * FROM activaciones WHERE activo=1 AND seccion_electoral IN ($ph) ORDER BY fecha_creacion DESC");
            $stmt->execute($secciones_zona);
        } else {
            $stmt = $pdo->query("SELECT * FROM activaciones WHERE activo=1 ORDER BY fecha_creacion DESC");
        }
        echo json_encode(['ok'=>true,'activaciones'=>$stmt->fetchAll()]);
    } catch (PDOException $e) {
        echo json_encode(['ok'=>false,'msg'=>'Error de BD al listar: '.$e->getMessage()]);
    }
    exit();
}

echo json_encode(['ok'=>false,'msg'=>'Accion no reconocida']);