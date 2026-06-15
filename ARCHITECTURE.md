# 🏗️ ARQUITECTURA UNIFICADA MODULAR - GREENBOARD

## Tabla de Contenidos
1. [Visión General](#visión-general)
2. [Estructura de Directorios](#estructura-de-directorios)
3. [Arquitectura de BD Normalizada](#arquitectura-de-bd-normalizada)
4. [Dominios de Negocio](#dominios-de-negocio)
5. [Flujo de Autenticación](#flujo-de-autenticación)
6. [Patrones de Implementación](#patrones-de-implementación)
7. [Mapa de Migración](#mapa-de-migración)
8. [Ejemplos de Código](#ejemplos-de-código)

---

## Visión General

### Problema Actual ❌

```
┌─────────────────────────────────────────────────────────────┐
│                   ARQUITECTURA FRAGMENTADA                  │
├─────────────────────────────────────────────────────────────┤
│                                                              │
│  /App                              /api                     │
│  ├── admin/                        ├── activaciones/        │
│  ├── circunscripcion/              ├── agenda/              │
│  ├── citizens/                     ├── auth/                │
│  ├── regional_coordinator/         ├── banco_actividades/   │
│  ├── state_coordinator/            ├── create_users/        │
│  ├── zone_coordinator/             ├── dashboard/           │
│  └── global/                       ├── dirigentes/          │
│                                    ├── documents/           │
│  RESULTADO:                        └── ... (20+ carpetas)   │
│  • Lógica duplicada en 30+ archivos                         │
│  • 7 tablas de usuarios distintas                           │
│  • Validación de roles repetida                            │
│  • Ubicaciones como strings (sin integridad)               │
│  • Visión/Misión en 3 tablas distintas                     │
│  • JSON incrustado (no queryable)                          │
│  • Sin permisos centralizados                              │
│                                                              │
└─────────────────────────────────────────────────────────────┘
```

### Solución: Arquitectura Modular 🎯

```
┌──────────────────────────────────────────────────────────────────────┐
│          ARQUITECTURA MODULAR BASADA EN DOMINIOS DE NEGOCIO          │
├──────────────────────────────────────────────────────────────────────┤
│                                                                       │
│  /src                                    /public_html/App            │
│  ├── Domains/                            ├── Views/                  │
│  │   ├── User/                           │   ├── admin/              │
│  │   ├── Auth/                           │   ├── coordinator/        │
│  │   ├── Geography/                      │   ├── citizen/            │
│  │   ├── Planning/                       │   └── shared/             │
│  │   ├── Coordination/                   │                           │
│  │   ├── Activation/                     └── Controllers/            │
│  │   └── ...                                 (no más lógica aquí)    │
│  │                                                                    │
│  ├── Http/                               RESULTADO:                  │
│  │   ├── Controllers/                    ✓ Lógica única             │
│  │   ├── Middleware/                     ✓ BD normalizada           │
│  │   └── Routes/                         ✓ Permisos centralizados  │
│  │                                       ✓ 1 tabla de usuarios       │
│  ├── Database/                           ✓ Ubicaciones con FK       │
│  │   ├── Connection.php                  ✓ Código modular/testable  │
│  │   └── Migrations/                     ✓ Reutilización 80%+      │
│  │                                                                    │
│  └── Shared/                                                         │
│      ├── Auth/AuthService.php                                       │
│      ├── Permissions/PermissionService.php                          │
│      ├── Exceptions/                                                │
│      ├── Helpers/                                                   │
│      └── Traits/                                                    │
│                                                                       │
└──────────────────────────────────────────────────────────────────────┘
```

---

## Estructura de Directorios

```
greenboard/
├── public_html/
│   ├── index.php                          (Login - SIN CAMBIOS)
│   ├── App/
│   │   ├── Views/                         (RENOMBRADO: solo vistas)
│   │   │   ├── admin/
│   │   │   ├── coordinator/
│   │   │   ├── citizen/
│   │   │   └── shared/
│   │   │
│   │   ├── Controllers/                   (NUEVO: endpoints HTTP)
│   │   │   ├── AuthController.php         (Reemplaza api/auth/*)
│   │   │   ├── PlanController.php         (Reemplaza api/gestion/*)
│   │   │   ├── ActivationController.php   (Reemplaza api/activaciones/*)
│   │   │   ├── UserController.php         (Reemplaza api/create_users/*)
│   │   │   ├── GeographyController.php    (Reemplaza api/territorio/*)
│   │   │   ├── DashboardController.php
│   │   │   └── ReportController.php
│   │   │
│   │   ├── Middleware/
│   │   │   ├── AuthMiddleware.php         (1 lugar para validar sesión)
│   │   │   ├── RoleMiddleware.php         (1 lugar para validar rol)
│   │   │   └── SessionMiddleware.php
│   │   │
│   │   └── Routes/
│   │       └── api.php                    (Router central)
│   │
│   ├── assets/                            (SIN CAMBIOS)
│   ├── storage/                           (SIN CAMBIOS)
│   └── includes/
│       ├── bootstrap.php                  (SIN CAMBIOS)
│       └── components/                    (SIN CAMBIOS)
│
├── src/                                   (NUEVA carpeta)
│   ├── Domains/
│   │   ├── User/
│   │   │   ├── User.php                   (Entity/Model)
│   │   │   ├── UserRepository.php         (DB access)
│   │   │   ├── UserService.php            (Business logic)
│   │   │   ├── UserController.php         (HTTP handler)
│   │   │   ├── Dto/
│   │   │   │   ├── CreateUserDto.php
│   │   │   │   └── UpdateUserDto.php
│   │   │   └── Exceptions/
│   │   │       ├── UserNotFoundException.php
│   │   │       └── InvalidUserException.php
│   │   │
│   │   ├── Auth/
│   │   │   ├── Auth.php
│   │   │   ├── AuthRepository.php
│   │   │   ├── AuthService.php
│   │   │   ├── AuthController.php
│   │   │   └── Exceptions/
│   │   │       ├── InvalidCredentialsException.php
│   │   │       └── UnauthorizedException.php
│   │   │
│   │   ├── Geography/
│   │   │   ├── State.php
│   │   │   ├── Municipality.php
│   │   │   ├── Region.php
│   │   │   ├── Zone.php
│   │   │   ├── Section.php
│   │   │   ├── GeographyRepository.php
│   │   │   ├── GeographyService.php
│   │   │   ├── GeographyController.php
│   │   │   └── Dto/
│   │   │
│   │   ├── Planning/
│   │   │   ├── Plan.php
│   │   │   ├── PlanRepository.php
│   │   │   ├── PlanService.php
│   │   │   ├── PlanController.php
│   │   │   ├── Dto/
│   │   │   └── Exceptions/
│   │   │
│   │   ├── Coordination/
│   │   │   ├── Coordination.php
│   │   │   ├── CoordinationRepository.php
│   │   │   ├── CoordinationService.php
│   │   │   ├── CoordinationController.php
│   │   │   └── Dto/
│   │   │
│   │   ├── Activation/
│   │   │   ├── Activation.php
│   │   │   ├── ActivationRepository.php
│   │   │   ├── ActivationService.php
│   │   │   ├── ActivationController.php
│   │   │   └── Dto/
│   │   │
│   │   └── ... (otros dominios)
│   │
│   ├── Http/
│   │   ├── Controllers/
│   │   │   └── (Controllers centrales)
│   │   ├── Middleware/
│   │   │   ├── AuthMiddleware.php
│   │   │   ├── RoleMiddleware.php
│   │   │   ├── CorsMiddleware.php
│   │   │   └── ValidationMiddleware.php
│   │   └── Routes/
│   │       └── api.php
│   │
│   ├── Database/
│   │   ├── Connection.php                 (Singleton PDO)
│   │   ├── QueryBuilder.php               (Helper)
│   │   └── Migrations/
│   │       ├── Migration_001_CreateUsers.php
│   │       ├── Migration_002_NormalizeGeography.php
│   │       └── ... (scripts de BD)
│   │
│   ├── Shared/
│   │   ├── Auth/
│   │   │   └── PermissionService.php      (Control de permisos unificado)
│   │   ├── Exceptions/
│   │   │   ├── Exception.php              (Base)
│   │   │   ├── NotFoundException.php
│   │   │   ├── UnauthorizedException.php
│   │   │   ├── ValidationException.php
│   │   │   └── ...
│   │   ├── Helpers/
│   │   │   ├── StringHelper.php
│   │   │   ├── DateHelper.php
│   │   │   └── ...
│   │   ├── Traits/
│   │   │   ├── Timestamped.php            (created_at, updated_at)
│   │   │   ├── Loggable.php               (Log automático)
│   │   │   └── Sortable.php
│   │   ├── Validators/
│   │   │   ├── EmailValidator.php
│   │   │   ├── PhoneValidator.php
│   │   │   └── ...
│   │   └── Enums/
│   │       ├── RoleEnum.php
│   │       ├── StatusEnum.php
│   │       └── ...
│   │
│   ├── Container/
│   │   └── ServiceContainer.php           (Inyección de dependencias)
│   │
│   └── bootstrap.php                      (Inicialización)
│
└── docs/
    ├── ARCHITECTURE.md                    (Este archivo)
    ├── API.md                             (Documentación de endpoints)
    ├── DATABASE.md                        (Schema normalizado)
    └── MIGRATION.md                       (Plan de migración)
```

---

## Arquitectura de BD Normalizada

### Antes: Fragmentada ❌

```sql
administradores (tabla 1)
coordinadores_circunscripcion (tabla 2)
usuarios (tabla 3)
coordinador_estatal (tabla 4)
coordinador_regional (tabla 5)
coordinador_zona (tabla 6)
responsable_zona (tabla 7)
promotor (tabla 8)
  ↓
RESULTADO: 8 tablas, 0 integridad, duplicación de datos
```

### Después: Normalizada ✅

```sql
-- CORE: Usuarios centralizados
┌─────────────────────────────────────────────────────────────┐
│                        users (1 tabla)                      │
├─────────────────────────────────────────────────────────────┤
│ id | email | password | full_name | phone | state_id |      │
│    | is_active | created_at | updated_at | ...             │
├─────────────────────────────────────────────────────────────┤
│ Todos los usuarios: admin, coordinador_estatal, regional,   │
│ zona, ciudadano, etc. - EN UNA TABLA                        │
└─────────────────────────────────────────────────────────────┘

-- ROLES & PERMISSIONS: Control centralizado
┌────────────────────┐  ┌──────────────────┐  ┌────────────────────┐
│      roles         │  │   user_roles     │  │  role_permissions  │
├────────────────────┤  ├──────────────────┤  ├────────────────────┤
│ id | name | desc   │  │ user_id | role_id│  │ role_id | perm_id  │
├────────────────────┤  ├──────────────────┤  ├────────────────────┤
│ 1|admin    │...    │  │ 1 | 1          │  │ 1 | 1            │
│ 2|coord_est│...    │  │ 2 | 2          │  │ 1 | 2            │
│ 3|coord_reg│...    │  │ 3 | 2          │  │ 1 | 3            │
│ 4|coord_zon│...    │  │ 3 | 3          │  │ 2 | 4            │
│ 5|citizen  │...    │  └──────────────────┘  └────────────────────┘
└────────────────────┘
       ↓
  Un usuario puede tener
  múltiples roles
  (Juan es coord_estatal
   Y coord_regional)

-- GEOGRAPHY: Jerarquía normalizada
┌──────────────┐
│    states    │
├──────────────┤
│ id | name    │
├──────────────┤
│ 1|Sonora     │
│ 2|Chihuahua  │
└──┬───────────┘
   │
   ├──→ municipalities (estado_id FK)
   │   ├──→ regions (state_id FK, municipios JSON→DEPRECATED)
   │   │   ├──→ zones (region_id FK)
   │   │   │   ├──→ sections (zone_id FK via zona_sections)
   │   │   │   └──→ zone_sections (junction table)
   │   │   │       └──→ sections (id FK)
   │   │   └──→ coordinador asignado (user_id FK)
   │   └──→ sections (municipality_id FK)
   │
   └──→ activations (state_id FK, NO strings!)

-- PLANNING: Centralizado por estado/zona
┌─────────────────────────────────────────────────────────┐
│              planning (antes: geo_vision_mision          │
│                     + dirigentes_mision_vision           │
│                     + geo_configuracion)                 │
├─────────────────────────────────────────────────────────┤
│ id | type | state_id | zone_id | title | description |   │
├─────────────────────────────────────────────────────────┤
│ Tipos: vision, mision, objetivo, estrategia, meta        │
│ state_id NULL = GLOBAL, zone_id NULL = estatal           │
└─────────────────────────────────────────────────────────┘

-- ACTIVITIES: Con FK correctos
┌──────────────────────────────────────────────────────┐
│            activations (antes: strings)              │
├──────────────────────────────────────────────────────┤
│ id | code | title | state_id (FK) | municipality_id │
│    | (FK) | zone_id (FK) | section_id (FK)          │
├──────────────────────────────────────────────────────┤
│ ✓ Integridad referencial                            │
│ ✓ Sin typos en datos                                │
│ ✓ Reportes eficientes con JOINs                     │
└──────────────────────────────────────────────────────┘
```

---

## Dominios de Negocio

### Relación entre Dominios

```
                          ┌─────────────────┐
                          │   User Domain   │
                          │  (Usuarios +    │
                          │   Autenticación)│
                          └────────┬────────┘
                                   │
                    ┌──────────────┼──────────────┐
                    │              │              │
                    ▼              ▼              ▼
          ┌──────────────┐ ┌────────────────┐ ┌────────────┐
          │    Auth      │ │  Permission    │ │  Geography │
          │   Domain     │ │    Domain      │ │   Domain   │
          │ (Login,      │ │  (Roles,       │ │ (Estados,  │
          │ Session)     │ │   Permisos)    │ │  Zonas)    │
          └──────────────┘ └────────────────┘ └─────┬──────┘
                    │              │                 │
                    └──────────────┼─────────────────┘
                                   │
                    ┌──────────────┼──────────────┐
                    │              │              │
                    ▼              ▼              ▼
          ┌──────────────┐ ┌────────────────┐ ┌──────────────┐
          │ Planning     │ │  Coordination  │ │  Activation  │
          │ Domain       │ │    Domain      │ │   Domain     │
          │(Visión,      │ │  (Asignaciones,│ │ (Actividades,│
          │Objetivos)    │ │   Zonas)       │ │  Eventos)    │
          └──────────────┘ └────────────────┘ └──────────────┘

PRINCIPIO: Cada dominio es INDEPENDIENTE e INYECTABLE
- UserService nunca conoce PlanningService
- PlanningService puede usar GeographyService
- Todos usan AuthService para permisos
```

### Ejemplo: Domain User

```
src/Domains/User/
│
├── User.php                       (Entity - Representa un usuario)
│   ├── properties: id, email, password, full_name, state_id, is_active
│   ├── methods: getId(), getEmail(), hasRole($role)
│   └── immutable donde sea posible
│
├── UserRepository.php             (Data Access Layer)
│   ├── constructor(PDO $db)
│   ├── findById(int $id): User
│   ├── findByEmail(string $email): User
│   ├── save(User $user): bool
│   ├── delete(int $id): bool
│   ├── getUsersByRole(string $role): User[]
│   └── getUsersByState(int $state_id): User[]
│
├── UserService.php                (Business Logic Layer)
│   ├── constructor(UserRepository $repo, PermissionService $perms)
│   ├── createUser(CreateUserDto $dto): User
│   ├── updateUser(int $id, UpdateUserDto $dto): User
│   ├── deleteUser(int $id): bool
│   ├── assignRole(int $user_id, string $role): bool
│   ├── getMyGeographicScope(int $user_id): array
│   │   └── Retorna: {state_id, region_id, zone_id, section_id}
│   └── validateEmail(string $email): bool
│
├── UserController.php             (HTTP Handler)
│   ├── constructor(UserService $service)
│   ├── create(Request $req, Response $res): void
│   │   └── POST /api/users
│   ├── update(Request $req, Response $res): void
│   │   └── PUT /api/users/{id}
│   ├── show(Request $req, Response $res): void
│   │   └── GET /api/users/{id}
│   ├── list(Request $req, Response $res): void
│   │   └── GET /api/users?role=admin&state=1
│   └── (cada método valida permisos con PermissionService)
│
├── Dto/
│   ├── CreateUserDto.php          (Data Transfer Object para CREATE)
│   │   ├── email: string
│   │   ├── password: string
│   │   ├── full_name: string
│   │   ├── roles: string[]
│   │   └── validate(): bool
│   │
│   └── UpdateUserDto.php          (Data Transfer Object para UPDATE)
│       ├── email?: string
│       ├── full_name?: string
│       ├── is_active?: bool
│       └── validate(): bool
│
└── Exceptions/
    ├── UserNotFoundException.php
    └── InvalidUserException.php
```

---

## Flujo de Autenticación

### Antes: Login.php (300 líneas, 6 búsquedas) ❌

```php
<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

// Búsqueda 1: administradores
$stmt = $db->prepare("SELECT * FROM administradores WHERE correo = :id AND activo = 1");
// ...

// Búsqueda 2: coordinadores_circunscripcion
$stmt = $db->prepare("SELECT * FROM coordinadores_circunscripcion WHERE correo = :id AND activo = 1");
// ...

// Búsqueda 3: usuarios
$stmt = $db->prepare("SELECT * FROM usuarios WHERE (correo = :id1 OR username = :id2) AND activo = 1");
// ...

// Búsqueda 4-6: coordinador_estatal, regional, zona
foreach ($tablas_coord as $tipo => $tabla) {
    $stmt = $db->prepare("SELECT * FROM `$tabla` WHERE email = :id AND estatus = 'activo'");
    // ...
}
// Y así 200+ líneas más...
```

### Después: AuthService + Middleware (modular) ✅

```
User hits /api/auth/login
    │
    ├─→ AuthController::login()
    │       │
    │       ├─→ Validate input (email, password)
    │       │
    │       ├─→ AuthService::authenticate($email, $password)
    │       │       │
    │       │       ├─→ UserRepository::findByEmail($email) [1 query, 1 tabla]
    │       │       │       │
    │       │       │       └─→ user_roles JOIN roles
    │       │       │           (obtiene todos los roles del usuario)
    │       │       │
    │       │       ├─→ password_verify($password, user.password)
    │       │       │
    │       │       └─→ if valid: return User object
    │       │
    │       ├─→ SessionManager::createSession($user)
    │       │       │
    │       │       └─→ $_SESSION['user_id'] = $user->getId()
    │       │           $_SESSION['user_roles'] = $user->getRoles()
    │       │           $_SESSION['user_state_id'] = $user->getStateId()
    │       │
    │       └─→ return { success: true, redirect: '/App/...' }
    │
    └─→ Browser redirects to user dashboard

Subsequent requests:
    │
    ├─→ AuthMiddleware::authenticate()
    │       │
    │       ├─→ check $_SESSION['user_id'] exists
    │       │
    │       ├─→ UserRepository::findById($_SESSION['user_id'])
    │       │
    │       └─→ if not found or inactive: throw UnauthorizedException
    │
    ├─→ RoleMiddleware::authorize(['admin', 'coord_estatal'])
    │       │
    │       ├─→ check if user has ANY of required roles
    │       │
    │       └─→ if not: throw ForbiddenException
    │
    └─→ Handler executes with authorized user
```

**AuthController.php (antes: api/auth/login.php 300 líneas)**

```php
<?php
namespace App\Http\Controllers;

use Src\Domains\Auth\AuthService;
use Src\Shared\Auth\SessionManager;

class AuthController {
    private AuthService $authService;
    private SessionManager $sessionManager;
    
    public function __construct(AuthService $authService, SessionManager $sessionManager) {
        $this->authService = $authService;
        $this->sessionManager = $sessionManager;
    }
    
    public function login() {
        try {
            $email = $_POST['correo'] ?? '';
            $password = $_POST['contrasena'] ?? '';
            
            if (empty($email) || empty($password)) {
                return $this->json(['success' => false, 'message' => 'Datos incompletos'], 400);
            }
            
            // 1 línea de lógica real (el resto está en AuthService)
            $user = $this->authService->authenticate($email, $password);
            
            // Crear sesión
            $this->sessionManager->createSession($user);
            
            // Determinar redirección
            $redirect = $this->getRedirectUrl($user->getRoles());
            
            return $this->json([
                'success' => true,
                'message' => 'Autenticado',
                'redirect' => $redirect
            ]);
            
        } catch (UnauthorizedException $e) {
            return $this->json(['success' => false, 'message' => 'Credenciales inválidas'], 401);
        } catch (Exception $e) {
            return $this->json(['success' => false, 'message' => 'Error servidor'], 500);
        }
    }
    
    private function getRedirectUrl(array $roles): string {
        // Prioridad de redirección basada en roles
        if (in_array('admin', $roles)) return '/App/admin/dashboard.php';
        if (in_array('coordinador_estatal', $roles)) return '/App/state_coordinator/dashboard.php';
        if (in_array('coordinador_regional', $roles)) return '/App/regional_coordinator/dashboard.php';
        if (in_array('coordinador_zona', $roles)) return '/App/zone_coordinator/dashboard.php';
        if (in_array('ciudadano', $roles)) return '/App/citizens/dashboard.php';
        return '/';
    }
    
    private function json(array $data, int $code = 200): void {
        header('Content-Type: application/json');
        http_response_code($code);
        echo json_encode($data);
    }
}
```

---

## Patrones de Implementación

### Patrón 1: Repository Pattern (Data Access)

```php
<?php
namespace Src\Domains\Planning;

class PlanRepository {
    private \PDO $db;
    
    public function __construct(\PDO $db) {
        $this->db = $db;
    }
    
    /**
     * Obtener visión y misión de un estado
     * @param int $state_id
     * @return array ['vision' => '...', 'mision' => '...']
     */
    public function getVisionMission(int $state_id): array {
        $stmt = $this->db->prepare("
            SELECT type, description
            FROM planning
            WHERE state_id = ? AND type IN ('vision', 'mision')
        ");
        $stmt->execute([$state_id]);
        
        $result = ['vision' => '', 'mision' => ''];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $result[$row['type']] = $row['description'];
        }
        
        return $result;
    }
    
    /**
     * Obtener todos los objetivos activos de una zona
     * @param int|null $zone_id NULL = estatal
     * @return array
     */
    public function getObjectives(?int $zone_id = null): array {
        $query = "
            SELECT id, title, description, created_at
            FROM planning
            WHERE type = 'objetivo' AND is_active = 1
        ";
        
        $params = [];
        if ($zone_id === null) {
            $query .= " AND zone_id IS NULL AND state_id IS NOT NULL";
        } else {
            $query .= " AND zone_id = ?";
            $params = [$zone_id];
        }
        
        $query .= " ORDER BY created_at DESC";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Crear un plan element
     * @param array $data
     * @return int ID del elemento creado
     */
    public function create(array $data): int {
        $stmt = $this->db->prepare("
            INSERT INTO planning (type, state_id, zone_id, title, description, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, 1, NOW())
        ");
        
        $stmt->execute([
            $data['type'],
            $data['state_id'] ?? null,
            $data['zone_id'] ?? null,
            $data['title'],
            $data['description'] ?? null
        ]);
        
        return (int)$this->db->lastInsertId();
    }
}
```

### Patrón 2: Service Pattern (Business Logic)

```php
<?php
namespace Src\Domains\Planning;

use Src\Shared\Auth\PermissionService;

class PlanService {
    private PlanRepository $repository;
    private PermissionService $permissionService;
    
    public function __construct(PlanRepository $repo, PermissionService $perms) {
        $this->repository = $repo;
        $this->permissionService = $perms;
    }
    
    /**
     * Obtener visión/misión accesibles por usuario
     * @param int $user_id
     * @return array
     */
    public function getVisionMissionByUser(int $user_id): array {
        // 1. Obtener scope geográfico del usuario
        $scope = $this->permissionService->getUserGeographicScope($user_id);
        
        // 2. Si es admin: acceso global, Si no: solo su estado
        if ($this->permissionService->hasRole($user_id, 'admin')) {
            // NULL = acceso a todo
            return $this->repository->getVisionMission(null);
        }
        
        return $this->repository->getVisionMission($scope['state_id']);
    }
    
    /**
     * Crear elemento de plan con validaciones
     * @param int $user_id
     * @param array $data
     * @return int Plan ID
     * @throws UnauthorizedException
     * @throws ValidationException
     */
    public function create(int $user_id, array $data): int {
        // 1. Validar que el usuario puede crear planes
        if (!$this->permissionService->can($user_id, 'create_plan')) {
            throw new UnauthorizedException('No tienes permiso para crear planes');
        }
        
        // 2. Validar datos
        if (empty($data['type']) || empty($data['title'])) {
            throw new ValidationException('Tipo y título son obligatorios');
        }
        
        // 3. Si el usuario es coordinador_estatal, solo puede editar su estado
        if ($this->permissionService->hasRole($user_id, 'coordinador_estatal')) {
            $scope = $this->permissionService->getUserGeographicScope($user_id);
            $data['state_id'] = $scope['state_id'];
        }
        
        // 4. Crear en BD
        return $this->repository->create($data);
    }
}
```

### Patrón 3: Middleware Pattern (Request Handling)

```php
<?php
namespace Src\Http\Middleware;

use Src\Shared\Auth\PermissionService;
use Src\Shared\Exceptions\UnauthorizedException;

class RoleMiddleware {
    private PermissionService $permissionService;
    private array $requiredRoles;
    
    public function __construct(PermissionService $perms, array $requiredRoles = []) {
        $this->permissionService = $perms;
        $this->requiredRoles = $requiredRoles;
    }
    
    /**
     * Ejecutar middleware
     * @param Callable $next Siguiente middleware/handler
     * @return mixed
     * @throws UnauthorizedException
     */
    public function handle(callable $next) {
        // 1. Verificar que usuario está autenticado
        $user_id = $_SESSION['user_id'] ?? null;
        if (!$user_id) {
            throw new UnauthorizedException('Usuario no autenticado');
        }
        
        // 2. Si hay roles requeridos, validarlos
        if (!empty($this->requiredRoles)) {
            $hasRole = $this->permissionService->hasAnyRole($user_id, $this->requiredRoles);
            if (!$hasRole) {
                throw new UnauthorizedException(
                    'Necesitas uno de estos roles: ' . implode(', ', $this->requiredRoles)
                );
            }
        }
        
        // 3. Continuar al siguiente middleware/handler
        return $next();
    }
}

// USO EN ROUTES:
// Route::post('/api/plans', [PlanController::class, 'create'])
//     ->middleware(AuthMiddleware::class)
//     ->middleware(new RoleMiddleware($perms, ['admin', 'coordinador_estatal']));
```

### Patrón 4: Data Transfer Object (DTO)

```php
<?php
namespace Src\Domains\Planning\Dto;

class CreatePlanDto {
    public string $type;           // vision, mision, objetivo, estrategia, meta
    public ?int $state_id;
    public ?int $zone_id;
    public string $title;
    public ?string $description;
    
    public function __construct(array $data) {
        $this->type = $data['type'] ?? '';
        $this->state_id = $data['state_id'] ?? null;
        $this->zone_id = $data['zone_id'] ?? null;
        $this->title = $data['title'] ?? '';
        $this->description = $data['description'] ?? null;
    }
    
    /**
     * Validar DTO
     * @return array Errores (vacío = válido)
     */
    public function validate(): array {
        $errors = [];
        
        $validTypes = ['vision', 'mision', 'objetivo', 'estrategia', 'meta'];
        if (!in_array($this->type, $validTypes)) {
            $errors['type'] = 'Tipo inválido';
        }
        
        if (empty($this->title) || strlen($this->title) > 255) {
            $errors['title'] = 'Título es obligatorio y máximo 255 caracteres';
        }
        
        if ($this->state_id && $this->zone_id) {
            $errors['scope'] = 'No puede tener state_id y zone_id simultáneamente';
        }
        
        return $errors;
    }
    
    public function toArray(): array {
        return [
            'type' => $this->type,
            'state_id' => $this->state_id,
            'zone_id' => $this->zone_id,
            'title' => $this->title,
            'description' => $this->description
        ];
    }
}
```

---

## Mapa de Migración

### Fase 1: Preparación (Semana 1)

```sql
-- Crear nuevas tablas en paralelo (sin tocar existentes)

CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL UNIQUE,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `phone` varchar(20),
  `state_id` int(10) UNSIGNED,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp DEFAULT current_timestamp(),
  `updated_at` timestamp DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`state_id`) REFERENCES `estados` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  `description` text,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `user_roles` (
  `user_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `assigned_at` timestamp DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`, `role_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Normalizar geografía
CREATE TABLE `zone_sections` (
  `zone_id` int(10) UNSIGNED NOT NULL,
  `section_id` int(10) UNSIGNED NOT NULL,
  PRIMARY KEY (`zone_id`, `section_id`),
  FOREIGN KEY (`zone_id`) REFERENCES `zonas_estatales` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`section_id`) REFERENCES `secciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Centralizar Planning
CREATE TABLE `planning` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` enum('vision', 'mision', 'objetivo', 'estrategia', 'meta') NOT NULL,
  `state_id` int(10) UNSIGNED,
  `zone_id` int(10) UNSIGNED,
  `title` varchar(255) NOT NULL,
  `description` longtext,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp DEFAULT current_timestamp(),
  `updated_at` timestamp DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`state_id`) REFERENCES `estados` (`id`) ON DELETE SET NULL,
  FOREIGN KEY (`zone_id`) REFERENCES `zonas_estatales` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Fase 2: Migración de Datos (Semana 2)

```sql
-- 1. Insertar roles
INSERT INTO roles (name, description) VALUES
  ('admin', 'Administrador del sistema'),
  ('coordinador_estatal', 'Coordinador a nivel estatal'),
  ('coordinador_regional', 'Coordinador a nivel regional'),
  ('coordinador_zona', 'Coordinador a nivel de zona'),
  ('coordinador_circunscripcion', 'Coordinador de circunscripción'),
  ('ciudadano', 'Usuario ciudadano');

-- 2. Migrar administradores a users
INSERT INTO users (email, password, full_name, phone, state_id, is_active, created_at)
SELECT correo, contrasena, nombre_completo, '0000000000', NULL, activo, fecha_creacion
FROM administradores;

-- 3. Asignar rol admin a estos usuarios
INSERT INTO user_roles (user_id, role_id)
SELECT u.id, r.id
FROM users u
JOIN administradores a ON u.email = a.correo
JOIN roles r ON r.name = 'admin';

-- 4. Migrar coordinadores_estatal
INSERT INTO users (email, password, full_name, phone, state_id, is_active, created_at)
SELECT email, password, nombre, telefono, 
       (SELECT id FROM estados WHERE nombre = coordinador_estatal.estado),
       CASE WHEN estatus = 'activo' THEN 1 ELSE 0 END,
       fecha_registro
FROM coordinador_estatal;

-- Y así para cada tabla...

-- 5. Migrar Planning
INSERT INTO planning (type, state_id, title, description, is_active, created_at)
SELECT 'vision', (SELECT id FROM estados WHERE nombre = geo_vision_mision.estado),
       'Visión', vision, 1, updated_at
FROM geo_vision_mision
WHERE vision IS NOT NULL;

-- 6. Migrar zonas-secciones del JSON
INSERT INTO zone_sections (zone_id, section_id)
SELECT ze.id, s.id
FROM zonas_estatales ze, secciones s
WHERE JSON_CONTAINS(ze.secciones, JSON_QUOTE(CAST(s.seccion AS CHAR)))
  AND s.estado_id = (SELECT id FROM estados WHERE nombre = ...)
```

### Fase 3: Crear Estructura de Código (Semana 2-3)

```bash
# Crear estructura de directorios
mkdir -p src/Domains/{User,Auth,Geography,Planning,Coordination,Activation}/Dto
mkdir -p src/Domains/{User,Auth,Geography,Planning,Coordination,Activation}/Exceptions
mkdir -p src/Http/{Controllers,Middleware,Routes}
mkdir -p src/Shared/{Auth,Exceptions,Helpers,Traits,Validators,Enums}
mkdir -p src/Database/Migrations

# Crear archivos base
touch src/bootstrap.php
touch src/Container/ServiceContainer.php
touch src/Http/Routes/api.php
```

### Fase 4: Implementar Servicios Centrales (Semana 3-4)

1. **AuthService** (Login unificado)
2. **PermissionService** (Control de permisos)
3. **UserService** (Gestión de usuarios)
4. **GeographyService** (Datos geográficos)

### Fase 5: Reemplazar Endpoints API (Semana 5-6)

Cambiar de:
```
/api/gestion/create.php
/api/gestion/update.php
/api/auth/login.php
```

A:
```
POST   /api/planning
PUT    /api/planning/{id}
DELETE /api/planning/{id}
POST   /api/auth/login
GET    /api/user/me
```

### Fase 6: Testing + Cleanup (Semana 7)

- Tests unitarios para cada servicio
- Deprecar archivos viejos
- Documentación

---

## Ejemplos de Código

### Ejemplo 1: Obtener Vision/Misión (Antes vs Después)

**ANTES (Admin Gestion.php - 68 líneas):**
```php
<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

$rol = $_SESSION['user_role'] ?? '';
$permitidos = ['admin', 'administrador', 'superadmin'];
if (!in_array($rol, $permitidos)) {
    header('Location: /public/index.php');
    exit();
}

$db = Database::getInstance()->getConnection();

try {
    $stmt = $db->query("SELECT clave, valor FROM geo_configuracion WHERE clave IN ('vision', 'mision')");
    $config = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($config as $item) {
        if ($item['clave'] === 'vision') $data['vision'] = $item['valor'];
        if ($item['clave'] === 'mision') $data['mision'] = $item['valor'];
    }
} catch (PDOException $e) {
    error_log("Error DB: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html>
<head>...</head>
<body>
    <div class="content">
        <?php echo htmlspecialchars($data['vision']); ?>
        <!-- ... 200+ líneas más HTML -->
    </div>
</body>
</html>
```

**DESPUÉS (Controller + View - Separado):**

```php
// app/Http/Controllers/PlanController.php
<?php
namespace App\Http\Controllers;

use Src\Domains\Planning\PlanService;
use Src\Http\Middleware\RoleMiddleware;

class PlanController {
    private PlanService $planService;
    
    public function __construct(PlanService $service) {
        $this->planService = $service;
    }
    
    public function show() {
        // Middleware se ejecutó antes, usuario está autenticado
        $user_id = $_SESSION['user_id'];
        
        $planning = $this->planService->getVisionMissionByUser($user_id);
        
        // Renderizar vista
        require __DIR__ . '/../../public_html/App/Views/admin/planning.php';
    }
}
```

```php
// public_html/App/Views/admin/planning.php (SOLO HTML)
<?php $planning = $planning ?? []; ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <title>Gestión de Planes</title>
</head>
<body>
    <div class="vision-card">
        <h2>Nuestra Visión</h2>
        <p><?php echo htmlspecialchars($planning['vision'] ?? 'Sin definir'); ?></p>
    </div>
    
    <div class="mission-card">
        <h2>Nuestra Misión</h2>
        <p><?php echo htmlspecialchars($planning['mision'] ?? 'Sin definir'); ?></p>
    </div>
</body>
</html>
```

### Ejemplo 2: Crear Activación (Auth + Permisos)

**ANTES (Lógica mezclada en api/activaciones/create.php):**
```php
<?php
require_once '../../includes/bootstrap.php';

$rol = $_SESSION['user_role'] ?? '';
$user_id = $_SESSION['user_id'] ?? 0;

if (!in_array($rol, ['admin', 'coordinador_regional', 'coordinador_zona'])) {
    die(json_encode(['error' => 'Sin permisos']));
}

$titulo = $_POST['titulo'] ?? '';
// ... más validaciones

$db = Database::getInstance()->getConnection();

// Validar que el usuario puede crear en esta zona
if ($rol === 'coordinador_zona') {
    $user_zona = $_SESSION['user_zona_nombre'] ?? null;
    // ... lógica específica de zona
}

// Crear activación
$stmt = $db->prepare("INSERT INTO activaciones (titulo, estado, zona, ...) VALUES (...)");
// ...

echo json_encode(['success' => true, 'id' => $id]);
```

**DESPUÉS (Separado en Service + Controller):**

```php
// src/Domains/Activation/ActivationService.php
<?php
namespace Src\Domains\Activation;

use Src\Shared\Auth\PermissionService;
use Src\Shared\Exceptions\UnauthorizedException;

class ActivationService {
    private ActivationRepository $repo;
    private PermissionService $perms;
    private GeographyService $geo;
    
    public function create(int $user_id, array $data): int {
        // 1. Verificar permiso
        if (!$this->perms->can($user_id, 'create_activation')) {
            throw new UnauthorizedException('No puedes crear activaciones');
        }
        
        // 2. Obtener scope del usuario
        $scope = $this->perms->getUserGeographicScope($user_id);
        
        // 3. Validar que la zona pertenece al usuario
        if (!$this->geo->userCanAccessZone($user_id, $data['zone_id'])) {
            throw new UnauthorizedException('No tienes acceso a esta zona');
        }
        
        // 4. Validar datos
        if (empty($data['title']) || empty($data['type'])) {
            throw new ValidationException('Título y tipo son obligatorios');
        }
        
        // 5. Crear
        return $this->repo->create($data);
    }
}

// app/Http/Controllers/ActivationController.php
<?php
namespace App\Http\Controllers;

class ActivationController {
    private ActivationService $service;
    
    public function create() {
        try {
            $user_id = $_SESSION['user_id'];
            $data = [
                'title' => $_POST['titulo'] ?? '',
                'type' => $_POST['tipo'] ?? '',
                'zone_id' => $_POST['zona_id'] ?? null,
            ];
            
            $id = $this->service->create($user_id, $data);
            
            return $this->json(['success' => true, 'id' => $id], 201);
        } catch (UnauthorizedException $e) {
            return $this->json(['error' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        }
    }
    
    private function json($data, $code = 200) {
        http_response_code($code);
        echo json_encode($data);
    }
}
```

### Ejemplo 3: Reporte de Usuarios por Zona

**ANTES (Código en la vista, duplicado en 3 lugares):**
```php
<?php
$user_zona = $_SESSION['user_zona_nombre'];
$stmt = $db->prepare("
    SELECT id, nombre_completo, telefono, rol
    FROM usuarios
    WHERE zona = :zona
    AND activo = 1
    ORDER BY nombre_completo
");
$stmt->execute([':zona' => $user_zona]);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<table>
    <?php foreach ($users as $user): ?>
        <tr>
            <td><?php echo $user['nombre_completo']; ?></td>
            <td><?php echo $user['telefono']; ?></td>
            <td><?php echo $user['rol']; ?></td>
        </tr>
    <?php endforeach; ?>
</table>
```

**DESPUÉS (Centralizado en Service):**

```php
// src/Domains/Coordination/CoordinationService.php
<?php
public function getUsersByZone(int $zone_id): array {
    return $this->repo->findByZone($zone_id);
}

// app/Http/Controllers/ReportController.php
<?php
public function usersByZone() {
    $user_id = $_SESSION['user_id'];
    $zone_id = $this->perms->getUserGeographicScope($user_id)['zone_id'];
    
    $users = $this->coordinationService->getUsersByZone($zone_id);
    
    require 'views/reports/users_by_zone.php';
}

// public_html/App/Views/reports/users_by_zone.php (SOLO HTML)
<?php $users = $users ?? []; ?>
<table>
    <?php foreach ($users as $user): ?>
        <tr>
            <td><?php echo htmlspecialchars($user['full_name']); ?></td>
            <td><?php echo htmlspecialchars($user['phone']); ?></td>
            <td><?php echo htmlspecialchars($user['role']); ?></td>
        </tr>
    <?php endforeach; ?>
</table>
```

---

## Resumen: Ventajas de la Nueva Arquitectura

| Aspecto | Antes | Después |
|--------|-------|---------|
| **Tablas de Usuarios** | 8 | 1 (users) + roles |
| **Ubicaciones como strings** | ✗ Sí | ✓ FK a tablas |
| **Validación de permisos** | En 30+ archivos | 1 Middleware |
| **Líneas de código login** | 300 | 50 |
| **Duplicación de lógica** | 80% | <10% |
| **Testing posible** | Difícil | Fácil (mockeable) |
| **Nuevas features** | Cambiar 6+ archivos | Cambiar 1 Service |
| **Mantenibilidad** | 🔴 Baja | 🟢 Alta |
| **Performance** | O(n) queries | O(1) queries |

---

## Próximos Pasos

1. ✅ Revisión de este documento
2. 📝 Ajustar según tu feedback
3. 🔧 Crear script SQL de migración
4. 💾 Implementar primeros Services (Auth, User)
5. 🚀 Migración progresiva sin downtime

¿Hay algo que quieras que aclare o modifique?
