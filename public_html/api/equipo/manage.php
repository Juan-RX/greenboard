<?php
header('Content-Type: application/json; charset=utf-8');

try {
    // 1. Carga del sistema y seguridad
    require_once __DIR__ . '/../../includes/bootstrap.php';

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $rol_sesion = strtolower($_SESSION['user_role'] ?? '');
    
    // --- 2. MAPEO EXACTO DE JERARQUÍAS (CANDADO DE SEGURIDAD) ---
    $jerarquia_roles = [
        'admin'                         => 1,
        'administrador'                 => 1,
        'superadmin'                    => 1,
        'super admin'                   => 1,
        'coordinadores_circunscripcion' => 2,
        'coordinador_circunscripcion'   => 2,
        'circunscripcion'               => 2,
        'coordinador_estatal'           => 3,
        'coordinador_regional'          => 4,
        'coordinador_zona'              => 5,
        'coordinador_seccion'           => 6,
        'usuarios'                      => 6 // La tabla general se considera el nivel más bajo
    ];

    $mi_nivel = $jerarquia_roles[$rol_sesion] ?? 99; // Si no existe, nivel bajo sin permisos
    $es_admin = ($mi_nivel === 1);

    // Niveles 1 al 4 pueden editar. Nivel 5 (Zona) y superiores solo lectura.
    $puede_editar = ($mi_nivel <= 4);

    $db = Database::getInstance()->getConnection();
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    // Si NO puede editar, SOLO puede ejecutar la acción 'get' (ver ficha)
    if (!$puede_editar && $action !== 'get') {
        throw new Exception("Solo lectura. No tienes permisos para modificar, crear o eliminar usuarios.");
    }

    // Clasificación de tablas permitidas
    $tablas_coordinadores = [
        'coordinadores_circunscripcion', 'coordinador_estatal', 'coordinador_regional', 
        'coordinador_zona', 'coordinador_seccion',
        'coordinador_municipal', 'coordinador_distrital', 'responsable_zona', 'promotor'
    ];
    
    // Nombres cortos que viajan desde el frontend y pertenecen a la tabla "usuarios"
    $roles_usuarios_generales = [
        'operador', 'movilizador', 'ciudadano', 'voluntario', 'simpatizante',
        'estatal', 'regional', 'zona', 'seccion' 
    ];

    // --- 3. REGLA ESTRICTA DE VISIBILIDAD EN BACKEND ---
    $tabla_destino = '';
    if ($action === 'create') {
        $tabla_destino = trim($_POST['rol'] ?? '');
    } elseif ($action === 'edit' || $action === 'delete') {
        // Robustez: Buscamos variaciones posibles enviadas por el Frontend
        $tabla_destino = trim($_POST['table'] ?? $_POST['userTable'] ?? $_POST['rol'] ?? '');
    } elseif ($action === 'get') {
        $tabla_destino = trim($_GET['table'] ?? '');
    }

    // Calcular el nivel real del usuario que se quiere afectar
    $rol_evaluar = in_array($tabla_destino, $roles_usuarios_generales) ? 'usuarios' : $tabla_destino;
    $nivel_destino = $jerarquia_roles[$rol_evaluar] ?? 1; // Default a 1 para proteger tablas desconocidas

    // Si no es admin y quiere modificar/crear/borrar, debe ser sobre alguien de menor jerarquía (número mayor)
    if (!$es_admin && in_array($action, ['create', 'edit', 'delete'])) {
        if ($nivel_destino <= $mi_nivel) {
            throw new Exception("Violación de Seguridad: No tienes jerarquía suficiente para modificar a este tipo de usuario.");
        }
    }

    // --- 4. EJECUCIÓN DE ACCIONES (CRUD) ---
    switch ($action) {
        case 'create':
            $nombres = trim($_POST['nombre_pila'] ?? '');
            $apPaterno = trim($_POST['ap_paterno'] ?? '');
            $apMaterno = trim($_POST['ap_materno'] ?? '');
            $nombreCompleto = trim("$nombres $apPaterno $apMaterno");
            
            $telefono = trim($_POST['telefono'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            
            $estado = trim($_POST['estado'] ?? '');
            $colonia = trim($_POST['colonia'] ?? '');
            $calle = trim($_POST['calle'] ?? '');
            $seccion = trim($_POST['seccion_electoral'] ?? '');
            $rolSeleccionado = trim($_POST['rol'] ?? '');

            if (empty($nombres) || empty($apPaterno) || empty($email) || empty($rolSeleccionado)) {
                throw new Exception("Nombre, Apellido Paterno, Email y Rol son obligatorios.");
            }

            $esTablaUsuarios = in_array($rolSeleccionado, $roles_usuarios_generales);
            $tablaDestino = $esTablaUsuarios ? 'usuarios' : $rolSeleccionado;

            if (in_array($rolSeleccionado, $tablas_coordinadores) || !empty($password)) {
                if (empty($password)) throw new Exception("La contraseña es obligatoria para este perfil.");
                if ($password !== $confirmPassword) throw new Exception("Las contraseñas no coinciden.");
                if (strlen($password) < 8) throw new Exception("La contraseña debe tener al menos 8 caracteres.");
            }

            $passwordHash = !empty($password) ? password_hash($password, PASSWORD_DEFAULT) : null;

            // VALIDACIÓN DE DUPLICADOS CORREGIDA
            if ($esTablaUsuarios) {
                $stmt = $db->prepare("SELECT id FROM usuarios WHERE correo = :correo");
                $stmt->execute([':correo' => $email]);
                if ($stmt->fetch()) throw new Exception("El correo electrónico ya está registrado en el sistema.");
            } else {
                if(!in_array($tablaDestino, $tablas_coordinadores)) throw new Exception("Rol destino no válido.");
                
                if ($tablaDestino === 'coordinadores_circunscripcion') {
                    $stmt = $db->prepare("SELECT id FROM `$tablaDestino` WHERE correo = :correo");
                    $stmt->execute([':correo' => $email]);
                } else {
                    $stmt = $db->prepare("SELECT id FROM `$tablaDestino` WHERE email = :email");
                    $stmt->execute([':email' => $email]);
                }
                
                if ($stmt->fetch()) throw new Exception("El correo electrónico ya está asignado a otro coordinador.");
            }

            // CREAR EN TABLA USUARIOS
            if ($esTablaUsuarios) {
                $estatus_val = (strtolower(trim($_POST['estatus'] ?? 'activo')) === 'activo') ? 1 : 0;
                
                $sql = "INSERT INTO usuarios (
                            nombre_completo, telefono, correo, username, contrasena, 
                            colonia, direccion, estado, seccion_electoral, rol, activo, fecha_registro
                        ) VALUES (
                            :nombre_completo, :telefono, :correo, :username, :contrasena, 
                            :colonia, :direccion, :estado, :seccion, :rol, :activo, NOW()
                        )";
                
                $stmt = $db->prepare($sql);
                $result = $stmt->execute([
                    ':nombre_completo' => $nombreCompleto, ':telefono' => $telefono, ':correo' => $email,
                    ':username' => $email, ':contrasena' => $passwordHash, ':colonia' => $colonia,
                    ':direccion' => $calle, ':estado' => $estado, ':seccion' => $seccion ?: 0,
                    ':rol' => $rolSeleccionado, ':activo' => $estatus_val
                ]);
            
            // CREAR EN TABLA CIRCUNSCRIPCION (Estructura especial)
            } elseif ($tablaDestino === 'coordinadores_circunscripcion') {
                $estatus_val = (strtolower(trim($_POST['estatus'] ?? 'activo')) === 'activo') ? 1 : 0;
                $sql = "INSERT INTO coordinadores_circunscripcion (
                            nombre_completo, correo, contrasena, circunscripcion, activo, creado_por
                        ) VALUES (
                            :nombre_completo, :correo, :contrasena, :circunscripcion, :activo, :creado_por
                        )";
                $stmt = $db->prepare($sql);
                $result = $stmt->execute([
                    ':nombre_completo' => $nombreCompleto, ':correo' => $email, ':contrasena' => $passwordHash, 
                    ':circunscripcion' => $estado, // El front manda la circunscripcion en el campo estado
                    ':activo' => $estatus_val, ':creado_por' => $_SESSION['user_id'] ?? null
                ]);

            // CREAR EN RESTO DE COORDINADORES (Estatal, Regional, Zona, etc)
            } else {
                $telefonoAlterno = trim($_POST['telefono_alterno'] ?? '');
                $estatus = trim($_POST['estatus'] ?? 'activo');
                // Prevenir crash con ENUM si mandan "baja" al crear
                $estatus_enum = (strtolower($estatus) === 'activo') ? 'activo' : 'inactivo';

                // Capturar Region y Zona enviadas desde el frontend
                $region_id = !empty($_POST['region_id']) ? (int)$_POST['region_id'] : null;
                $zona_id = !empty($_POST['zona_id']) ? (int)$_POST['zona_id'] : null;

                $sql = "INSERT INTO `$tablaDestino` (
                            nombres, ap_paterno, ap_materno, nombre, telefono, telefono_alterno, email, password, 
                            estado, colonia, calle, seccion_electoral, estatus, region, zona, fecha_registro
                        ) VALUES (
                            :nombres, :ap_paterno, :ap_materno, :nombre_completo, :telefono, :telefono_alterno, :email, :password, 
                            :estado, :colonia, :calle, :seccion, :estatus, :region, :zona, NOW()
                        )";
                
                $stmt = $db->prepare($sql);
                $result = $stmt->execute([
                    ':nombres' => $nombres, ':ap_paterno' => $apPaterno, ':ap_materno' => $apMaterno, 
                    ':nombre_completo' => $nombreCompleto, ':telefono' => $telefono, ':telefono_alterno' => $telefonoAlterno, 
                    ':email' => $email, ':password' => $passwordHash, ':estado' => $estado, ':colonia' => $colonia, 
                    ':calle' => $calle, ':seccion' => $seccion, ':estatus' => $estatus_enum,
                    ':region' => $region_id, ':zona' => $zona_id
                ]);
            }

            // RESPUESTA CON LAST_INSERT_ID PARA EL FRONTEND
            if ($result) {
                $nuevoId = $db->lastInsertId();
                echo json_encode([
                    'success' => true, 
                    'message' => 'Usuario creado exitosamente',
                    'insert_id' => $nuevoId
                ]);
            } else {
                throw new Exception("Error al crear el usuario en la base de datos.");
            }
            break;

        case 'edit':
            // ROBUSTEZ: Capturar variaciones de IDs desde el frontend
            $userId = $_POST['id'] ?? $_POST['userId'] ?? '';
            $tablaActual = trim($_POST['table'] ?? $_POST['userTable'] ?? $_POST['rol'] ?? '');
            
            $nombres = trim($_POST['nombre_pila'] ?? '');
            $apPaterno = trim($_POST['ap_paterno'] ?? '');
            $apMaterno = trim($_POST['ap_materno'] ?? '');
            $nombreCompleto = trim("$nombres $apPaterno $apMaterno");

            $telefono = trim($_POST['telefono'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $estado = trim($_POST['estado'] ?? '');
            $colonia = trim($_POST['colonia'] ?? '');
            $calle = trim($_POST['calle'] ?? '');
            $seccion = trim($_POST['seccion_electoral'] ?? '');
            $estatusFront = trim($_POST['estatus'] ?? 'Activo');
            
            // NUEVO: Capturar Regiones y Zonas
            $region_id = !empty($_POST['region_id']) ? (int)$_POST['region_id'] : null;
            $zona_id = !empty($_POST['zona_id']) ? (int)$_POST['zona_id'] : null;

            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (empty($userId) || empty($nombres) || empty($apPaterno) || empty($email) || empty($tablaActual)) {
                throw new Exception("Faltan datos obligatorios para editar (Revisa nombres, correo, y permisos de rol).");
            }

            // Validar password
            $passwordSQL = ""; 
            $passwordParams = [];
            if (!empty($password)) {
                if ($password !== $confirmPassword) throw new Exception("Las contraseñas no coinciden");
                if (strlen($password) < 8) throw new Exception("La contraseña es muy corta");
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                
                $columnaPass = ($tablaActual === 'usuarios' || in_array($tablaActual, $roles_usuarios_generales) || $tablaActual === 'coordinadores_circunscripcion') ? 'contrasena' : 'password';
                $passwordSQL = ", $columnaPass = :password";
                $passwordParams = [':password' => $passwordHash];
            }

            // EDITAR TABLA USUARIOS
            if ($tablaActual === 'usuarios' || in_array($tablaActual, $roles_usuarios_generales)) {
                $tablaReal = 'usuarios';
                
                $stmtCheck = $db->prepare("SELECT id FROM usuarios WHERE correo = :correo AND id != :id");
                $stmtCheck->execute([':correo' => $email, ':id' => $userId]);
                if ($stmtCheck->fetch()) throw new Exception("El correo ya pertenece a otro usuario.");

                $estatus_val = (strtolower($estatusFront) === 'activo') ? 1 : 0;

                $sql = "UPDATE usuarios SET 
                            nombre_completo = :nombre_completo, telefono = :telefono, correo = :correo, 
                            estado = :estado, colonia = :colonia, direccion = :direccion, 
                            seccion_electoral = :seccion, activo = :activo,
                            region = :region, zona = :zona
                            $passwordSQL 
                        WHERE id = :id";
                
                $params = [
                    ':nombre_completo' => $nombreCompleto, ':telefono' => $telefono, ':correo' => $email,
                    ':estado' => $estado, ':colonia' => $colonia, ':direccion' => $calle, 
                    ':seccion' => $seccion ?: 0, ':activo' => $estatus_val, 
                    ':region' => $region_id, ':zona' => $zona_id, ':id' => $userId
                ];
                
                $params = array_merge($params, $passwordParams);
                $db->prepare($sql)->execute($params);

            // EDITAR TABLA CIRCUNSCRIPCION (Estructura especial)
            } elseif ($tablaActual === 'coordinadores_circunscripcion') {
                $stmtCheck = $db->prepare("SELECT id FROM coordinadores_circunscripcion WHERE correo = :correo AND id != :id");
                $stmtCheck->execute([':correo' => $email, ':id' => $userId]);
                if ($stmtCheck->fetch()) throw new Exception("El correo ya pertenece a otro coordinador.");

                $estatus_val = (strtolower($estatusFront) === 'activo') ? 1 : 0;

                $sql = "UPDATE coordinadores_circunscripcion SET 
                            nombre_completo = :nombre_completo, correo = :correo, 
                            circunscripcion = :circunscripcion, activo = :activo
                            $passwordSQL 
                        WHERE id = :id";
                
                $params = [
                    ':nombre_completo' => $nombreCompleto, ':correo' => $email,
                    ':circunscripcion' => $estado, // El front lo envía en el campo estado
                    ':activo' => $estatus_val, ':id' => $userId
                ];
                $params = array_merge($params, $passwordParams);
                $db->prepare($sql)->execute($params);

            // EDITAR RESTO DE COORDINADORES
            } else {
                if (!in_array($tablaActual, $tablas_coordinadores)) throw new Exception("Tabla de coordinador no válida ($tablaActual).");

                $stmtCheck = $db->prepare("SELECT id FROM `$tablaActual` WHERE email = :email AND id != :id");
                $stmtCheck->execute([':email' => $email, ':id' => $userId]);
                if ($stmtCheck->fetch()) throw new Exception("El correo ya pertenece a otro coordinador.");

                $telefonoAlterno = trim($_POST['telefono_alterno'] ?? '');

                // FIX ENUM: Mapeo de seguridad para evitar Crash de MySQL con "Baja"
                $estatus_enum = (strtolower($estatusFront) === 'activo') ? 'activo' : 'inactivo';

                // Schema por tabla: coordinador_estatal NO tiene region/zona
                $tablasTienenRegion = ['coordinador_regional', 'coordinador_zona', 'coordinador_seccion'];
                $tablasTienenZona   = ['coordinador_zona', 'coordinador_seccion'];

                $regionSQL = in_array($tablaActual, $tablasTienenRegion) ? ', region = :region' : '';
                $zonaSQL   = in_array($tablaActual, $tablasTienenZona)   ? ', zona = :zona'     : '';

                $sql = "UPDATE `$tablaActual` SET 
                            nombres = :nombres, ap_paterno = :ap_paterno, ap_materno = :ap_materno, nombre = :nombre_completo,
                            telefono = :telefono, telefono_alterno = :telefono_alterno, email = :email, estado = :estado, 
                            colonia = :colonia, calle = :calle, seccion_electoral = :seccion, estatus = :estatus
                            $regionSQL $zonaSQL $passwordSQL 
                        WHERE id = :id";

                $params = [
                    ':nombres' => $nombres, ':ap_paterno' => $apPaterno, ':ap_materno' => $apMaterno, 
                    ':nombre_completo' => $nombreCompleto, ':telefono' => $telefono, ':telefono_alterno' => $telefonoAlterno, 
                    ':email' => $email, ':estado' => $estado, ':colonia' => $colonia, ':calle' => $calle, 
                    ':seccion' => $seccion, ':estatus' => $estatus_enum, ':id' => $userId
                ];

                if (in_array($tablaActual, $tablasTienenRegion)) $params[':region'] = $region_id;
                if (in_array($tablaActual, $tablasTienenZona))   $params[':zona']   = $zona_id;

                $params = array_merge($params, $passwordParams);
                $db->prepare($sql)->execute($params);
            }

            echo json_encode(['success' => true, 'message' => 'Usuario actualizado exitosamente']);
            break;

        case 'delete':
            $userId = $_POST['id'] ?? $_POST['userId'] ?? '';
            $tabla = $_POST['table'] ?? $_POST['userTable'] ?? $_POST['rol'] ?? '';
            
            // Forzamos nombre de tabla si el frontend envía el nombre del rol general
            if (in_array($tabla, $roles_usuarios_generales)) {
                $tabla = 'usuarios';
            }

            if ($tabla !== 'usuarios' && !in_array($tabla, $tablas_coordinadores)) {
                throw new Exception("Tabla inválida ($tabla)");
            }
            
            $stmt = $db->prepare("DELETE FROM `$tabla` WHERE id = :id");
            $result = $stmt->execute([':id' => $userId]);
            echo json_encode(['success' => $result]);
            break;

        case 'get':
            $userId = $_GET['id'] ?? '';
            $tabla = $_GET['table'] ?? '';
            
            if (in_array($tabla, $roles_usuarios_generales)) {
                $tabla = 'usuarios';
            }
            
            if ($tabla === 'usuarios') {
                $sql = "SELECT id, nombre_completo, telefono, correo as email, 
                               estado, colonia, direccion as calle, seccion_electoral, 
                               IF(activo=1, 'Activo', 'Inactivo') as estatus, rol as rol_tabla, region, zona
                        FROM usuarios WHERE id = :id";
            } else if ($tabla === 'coordinadores_circunscripcion') {
                $sql = "SELECT id, nombre_completo, '' as telefono, correo as email, 
                               circunscripcion as estado, IF(activo=1, 'Activo', 'Inactivo') as estatus, 
                               '$tabla' as rol_tabla, NULL as region, NULL as zona
                        FROM `$tabla` WHERE id = :id";
            } else if (in_array($tabla, $tablas_coordinadores)) {
                $sql = "SELECT id, nombres, ap_paterno, ap_materno, nombre as nombre_completo, telefono, telefono_alterno, email, 
                               estado, colonia, calle, seccion_electoral, estatus, region, zona,
                               '$tabla' as rol_tabla
                        FROM `$tabla` WHERE id = :id";
            } else {
                throw new Exception("Tabla inválida");
            }
            
            $stmt = $db->prepare($sql);
            $stmt->execute([':id' => $userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if($user) {
                // Rellenamos campos vacíos para evitar que truene el JS del frontend viejo
                if (!isset($user['nombres'])) {
                    $partes = explode(' ', trim($user['nombre_completo']));
                    $user['nombres'] = $partes[0] ?? '';
                    $user['ap_paterno'] = $partes[1] ?? '';
                    $user['ap_materno'] = $partes[2] ?? '';
                }
                if (!isset($user['telefono_alterno'])) $user['telefono_alterno'] = '';
                
                // Mantenemos estas claves vacías por si algún script JS viejo las sigue buscando al editar
                $user['capacitaciones'] = '';
                $user['disponibilidad'] = '';
                $user['horario'] = '';
                $user['dias_disponibles'] = '';
                $user['movilidad'] = '';
                $user['fecha_alta'] = '';
                $user['fecha_baja'] = '';

                echo json_encode(['success' => true, 'user' => $user]);
            } else {
                throw new Exception("Usuario no encontrado");
            }
            break;

        default:
            throw new Exception("Acción no válida");
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>