<?php
namespace GestionUsuarios\Models;

use GestionUsuarios\Config\Database;
use Exception;

class Estructura {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance()->connectApps();
    }

    // ==================== SECTORES ====================
    public function listarSectores() {
        $sql = "SELECT s.id, s.codigo, s.nombre, s.descripcion, s.activo,
                       (SELECT COUNT(*) FROM FP_SUBSECTORES sub WHERE sub.sector_id = s.id) as cant_subsectores,
                       (SELECT COUNT(*) FROM FP_SOF_USUARIOS u WHERE u.sector_id = s.id) as cant_usuarios
                FROM FP_SECTORES s ORDER BY s.nombre ASC";
        $stmt = sqlsrv_query($this->db, $sql);
        $res = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $res[] = $r;
            }
        }
        return $res;
    }

    public function crearSector($codigo, $nombre, $descripcion = '') {
        $sql = "INSERT INTO FP_SECTORES (codigo, nombre, descripcion, activo) VALUES (?, ?, ?, 1)";
        return sqlsrv_query($this->db, $sql, [strtoupper(trim($codigo)), trim($nombre), trim($descripcion)]);
    }

    public function actualizarSector($id, $codigo, $nombre, $descripcion = '', $activo = 1) {
        $sql = "UPDATE FP_SECTORES SET codigo = ?, nombre = ?, descripcion = ?, activo = ? WHERE id = ?";
        return sqlsrv_query($this->db, $sql, [strtoupper(trim($codigo)), trim($nombre), trim($descripcion), (int)$activo, (int)$id]);
    }

    public function eliminarSector($id) {
        // Verificar si tiene subsectores o usuarios
        $sqlCheck = "SELECT (SELECT COUNT(*) FROM FP_SUBSECTORES WHERE sector_id = ?) as sub,
                            (SELECT COUNT(*) FROM FP_SOF_USUARIOS WHERE sector_id = ?) as usr";
        $stmt = sqlsrv_query($this->db, $sqlCheck, [(int)$id, (int)$id]);
        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        if (($row['sub'] ?? 0) > 0 || ($row['usr'] ?? 0) > 0) {
            return false;
        }
        return sqlsrv_query($this->db, "DELETE FROM FP_SECTORES WHERE id = ?", [(int)$id]);
    }

    // ==================== SUBSECTORES ====================
    public function listarSubsectores($sectorId = null) {
        $sql = "SELECT sub.id, sub.sector_id, s.nombre as sector_nombre, s.codigo as sector_codigo,
                       sub.codigo, sub.nombre, sub.descripcion, sub.activo,
                       (SELECT COUNT(*) FROM FP_ROLES_PERMISOS_MAP r WHERE r.subsector_id = sub.id) as cant_roles,
                       (SELECT COUNT(*) FROM FP_SOF_USUARIOS u WHERE u.subsector_id = sub.id) as cant_usuarios
                FROM FP_SUBSECTORES sub
                JOIN FP_SECTORES s ON s.id = sub.sector_id";
        $params = [];
        if ($sectorId) {
            $sql .= " WHERE sub.sector_id = ?";
            $params[] = (int)$sectorId;
        }
        $sql .= " ORDER BY s.nombre ASC, sub.nombre ASC";
        $stmt = sqlsrv_query($this->db, $sql, $params);
        $res = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $res[] = $r;
            }
        }
        return $res;
    }

    public function crearSubsector($sectorId, $codigo, $nombre, $descripcion = '') {
        $sql = "INSERT INTO FP_SUBSECTORES (sector_id, codigo, nombre, descripcion, activo) VALUES (?, ?, ?, ?, 1)";
        return sqlsrv_query($this->db, $sql, [(int)$sectorId, strtoupper(trim($codigo)), trim($nombre), trim($descripcion)]);
    }

    public function actualizarSubsector($id, $sectorId, $codigo, $nombre, $descripcion = '', $activo = 1) {
        $sql = "UPDATE FP_SUBSECTORES SET sector_id = ?, codigo = ?, nombre = ?, descripcion = ?, activo = ? WHERE id = ?";
        return sqlsrv_query($this->db, $sql, [(int)$sectorId, strtoupper(trim($codigo)), trim($nombre), trim($descripcion), (int)$activo, (int)$id]);
    }

    public function eliminarSubsector($id) {
        // Verificar si tiene roles o usuarios asignados
        $sqlCheck = "SELECT (SELECT COUNT(*) FROM FP_ROLES_PERMISOS_MAP WHERE subsector_id = ?) as cant_roles,
                            (SELECT COUNT(*) FROM FP_SOF_USUARIOS WHERE subsector_id = ?) as cant_usuarios";
        $stmt = sqlsrv_query($this->db, $sqlCheck, [(int)$id, (int)$id]);
        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        $cantRoles = (int)($row['cant_roles'] ?? 0);
        $cantUsuarios = (int)($row['cant_usuarios'] ?? 0);

        if ($cantUsuarios > 0) {
            throw new Exception("No se puede eliminar el subsector porque tiene {$cantUsuarios} usuario(s) asignado(s). Reasigne o desvincule los usuarios primero.");
        }
        if ($cantRoles > 0) {
            throw new Exception("No se puede eliminar el subsector porque tiene {$cantRoles} rol(es) asignado(s). Reasigne o elimine los roles primero.");
        }

        $res = sqlsrv_query($this->db, "DELETE FROM FP_SUBSECTORES WHERE id = ?", [(int)$id]);
        if ($res === false) {
            $errs = sqlsrv_errors();
            $msg = is_array($errs) && isset($errs[0]['message']) ? $errs[0]['message'] : 'Error SQL desconocido';
            throw new Exception("Error al eliminar subsector: " . $msg);
        }
        return true;
    }

    // ==================== ROLES & PERMISOS ====================
    public function listarRoles() {
        $sql = "SELECT r.id, r.codigo, r.nombre, r.descripcion, r.es_admin, r.subsector_id,
                       sub.nombre as subsector_nombre, s.nombre as sector_nombre,
                       (SELECT COUNT(*) FROM FP_ROL_PERMISO rp WHERE rp.rol_id = r.id) as cant_permisos,
                       (SELECT COUNT(*) FROM FP_SOF_USUARIOS u WHERE u.rol_id = r.id) as cant_usuarios
                FROM FP_ROLES_PERMISOS_MAP r
                LEFT JOIN FP_SUBSECTORES sub ON sub.id = r.subsector_id
                LEFT JOIN FP_SECTORES s ON s.id = sub.sector_id
                ORDER BY r.nombre ASC";
        $stmt = sqlsrv_query($this->db, $sql);
        $res = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $res[] = $r;
            }
        }
        return $res;
    }

    public function crearRol($subsectorId, $codigo, $nombre, $descripcion = '', $esAdmin = 0) {
        $subId = !empty($subsectorId) ? (int)$subsectorId : null;
        $sql = "INSERT INTO FP_ROLES_PERMISOS_MAP (subsector_id, codigo, nombre, descripcion, es_admin, activo) VALUES (?, ?, ?, ?, ?, 1)";
        return sqlsrv_query($this->db, $sql, [$subId, strtoupper(trim($codigo)), trim($nombre), trim($descripcion), (int)$esAdmin]);
    }

    public function actualizarRol($id, $subsectorId, $codigo, $nombre, $descripcion = '', $esAdmin = 0) {
        $subId = !empty($subsectorId) ? (int)$subsectorId : null;
        $sql = "UPDATE FP_ROLES_PERMISOS_MAP SET subsector_id = ?, codigo = ?, nombre = ?, descripcion = ?, es_admin = ? WHERE id = ?";
        return sqlsrv_query($this->db, $sql, [$subId, strtoupper(trim($codigo)), trim($nombre), trim($descripcion), (int)$esAdmin, (int)$id]);
    }

    public function listarModulosConPermisos() {
        $sqlModulos = "SELECT * FROM FP_MODULOS ORDER BY id ASC";
        $stmt = sqlsrv_query($this->db, $sqlModulos);
        $modulos = [];
        if ($stmt) {
            while ($m = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $mId = $m['id'];
                $sqlPermisos = "SELECT * FROM FP_PERMISOS WHERE modulo_id = ? ORDER BY id ASC";
                $stmtP = sqlsrv_query($this->db, $sqlPermisos, [$mId]);
                $permisos = [];
                $submodulos = [];

                if ($stmtP) {
                    while ($p = sqlsrv_fetch_array($stmtP, SQLSRV_FETCH_ASSOC)) {
                        $desc = $p['descripcion'] ?? '';
                        $subNombre = 'General';
                        if (preg_match('/^\[(.*?)\]\s*(.*)$/', $desc, $matches)) {
                            $subNombre = trim($matches[1]);
                            $p['descripcion'] = trim($matches[2]);
                        }
                        $p['submodulo'] = $subNombre;
                        $permisos[] = $p;
                        $submodulos[$subNombre][] = $p;
                    }
                }
                $m['permisos'] = $permisos;
                $m['submodulos'] = $submodulos;
                $modulos[] = $m;
            }
        }
        return $modulos;
    }

    public function obtenerPermisosRol($rolId) {
        $sql = "SELECT permiso_id FROM FP_ROL_PERMISO WHERE rol_id = ?";
        $stmt = sqlsrv_query($this->db, $sql, [(int)$rolId]);
        $ids = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $ids[] = $r['permiso_id'];
            }
        }
        return $ids;
    }

    public function obtenerMapaPermisosTodosLosRoles() {
        $sql = "SELECT rol_id, permiso_id FROM FP_ROL_PERMISO";
        $stmt = sqlsrv_query($this->db, $sql);
        $mapa = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $rolId = (int)$r['rol_id'];
                if (!isset($mapa[$rolId])) {
                    $mapa[$rolId] = [];
                }
                $mapa[$rolId][] = (int)$r['permiso_id'];
            }
        }
        return $mapa;
    }

    public function guardarPermisosRol($rolId, array $permisoIds) {
        sqlsrv_begin_transaction($this->db);
        sqlsrv_query($this->db, "DELETE FROM FP_ROL_PERMISO WHERE rol_id = ?", [(int)$rolId]);
        $sqlIns = "INSERT INTO FP_ROL_PERMISO (rol_id, permiso_id) VALUES (?, ?)";
        foreach ($permisoIds as $pId) {
            sqlsrv_query($this->db, $sqlIns, [(int)$rolId, (int)$pId]);
        }
        sqlsrv_commit($this->db);
        return true;
    }

    // ==================== MATRIZ HUB & APLICACIONES ====================
    public function listarModulosHub() {
        $sql = "SELECT m.id, m.codigo, m.nombre, m.categoria, m.ruta_url, m.icono, m.color, m.descripcion, m.target_blank, m.orden, m.activo,
                       p.id as permiso_id, p.clave as permiso_clave,
                       (SELECT COUNT(*) FROM FP_PERMISOS sp WHERE sp.modulo_id = m.id AND sp.clave NOT LIKE 'hub.app.%' AND sp.clave NOT LIKE 'hub.acceso.%') as cant_submodulos
                FROM FP_MODULOS m
                LEFT JOIN FP_PERMISOS p ON p.modulo_id = m.id AND p.clave LIKE 'hub.app.%'
                WHERE m.activo = 1
                  AND NOT EXISTS (
                      SELECT 1 FROM FP_PERMISOS pacc
                      WHERE pacc.modulo_id = m.id AND pacc.clave LIKE 'hub.acceso.%'
                  )
                ORDER BY m.categoria ASC, m.orden ASC, m.nombre ASC";
        $stmt = sqlsrv_query($this->db, $sql);
        $modulos = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $modulos[] = $r;
            }
        }
        return $modulos;
    }

    public function listarAccesosRapidos() {
        $sql = "SELECT m.id, m.codigo, m.nombre, m.categoria, m.ruta_url, m.icono, m.color, m.descripcion, m.target_blank, m.orden, m.activo,
                       p.id as permiso_id, p.clave as permiso_clave,
                       (SELECT COUNT(*) FROM FP_PERMISOS sp WHERE sp.modulo_id = m.id AND sp.clave NOT LIKE 'hub.app.%' AND sp.clave NOT LIKE 'hub.acceso.%') as cant_submodulos
                FROM FP_MODULOS m
                INNER JOIN FP_PERMISOS p ON p.modulo_id = m.id AND p.clave LIKE 'hub.acceso.%'
                WHERE m.activo = 1
                ORDER BY m.orden ASC, m.nombre ASC";
        $stmt = sqlsrv_query($this->db, $sql);
        $accesos = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $accesos[] = $r;
            }
        }
        return $accesos;
    }

    public function obtenerMatrizEstructuraCompleta() {
        // Sectores
        $sqlSec = "SELECT s.id, s.codigo, s.nombre, s.descripcion, s.activo,
                          (SELECT COUNT(*) FROM FP_SOF_USUARIOS u WHERE u.sector_id = s.id) as cant_usuarios
                   FROM FP_SECTORES s WHERE s.activo = 1 ORDER BY s.nombre ASC";
        $stmtSec = sqlsrv_query($this->db, $sqlSec);
        $sectores = [];
        if ($stmtSec) {
            while ($s = sqlsrv_fetch_array($stmtSec, SQLSRV_FETCH_ASSOC)) {
                $sId = $s['id'];
                // Subsectores
                $sqlSub = "SELECT sub.id, sub.sector_id, sub.codigo, sub.nombre, sub.descripcion, sub.activo,
                                  (SELECT COUNT(*) FROM FP_SOF_USUARIOS u WHERE u.subsector_id = sub.id) as cant_usuarios
                           FROM FP_SUBSECTORES sub WHERE sub.sector_id = ? AND sub.activo = 1 ORDER BY sub.nombre ASC";
                $stmtSub = sqlsrv_query($this->db, $sqlSub, [$sId]);
                $subsectores = [];
                if ($stmtSub) {
                    while ($sub = sqlsrv_fetch_array($stmtSub, SQLSRV_FETCH_ASSOC)) {
                        $subId = $sub['id'];
                        // Roles
                        $sqlRol = "SELECT r.id, r.subsector_id, r.codigo, r.nombre, r.descripcion, r.es_admin, r.activo,
                                          (SELECT COUNT(*) FROM FP_SOF_USUARIOS u WHERE u.rol_id = r.id) as cant_usuarios
                                   FROM FP_ROLES_PERMISOS_MAP r WHERE r.subsector_id = ? AND r.activo = 1 ORDER BY r.nombre ASC";
                        $stmtRol = sqlsrv_query($this->db, $sqlRol, [$subId]);
                        $roles = [];
                        if ($stmtRol) {
                            while ($rol = sqlsrv_fetch_array($stmtRol, SQLSRV_FETCH_ASSOC)) {
                                $rol['permisos_hub'] = $this->obtenerPermisosHubRol($rol['id']);
                                $rol['permisos_acceso_rapido'] = $this->obtenerPermisosAccesoRapidoRol($rol['id']);
                                $roles[] = $rol;
                            }
                        }
                        $sub['roles'] = $roles;
                        $subsectores[] = $sub;
                    }
                }
                $s['subsectores'] = $subsectores;
                $sectores[] = $s;
            }
        }
        return $sectores;
    }

    public function obtenerPermisosHubRol($rolId) {
        $sql = "SELECT p.id, p.clave, m.codigo as modulo_codigo
                FROM FP_ROL_PERMISO rp
                JOIN FP_PERMISOS p ON p.id = rp.permiso_id
                JOIN FP_MODULOS m ON m.id = p.modulo_id
                WHERE rp.rol_id = ? AND p.clave LIKE 'hub.app.%'";
        $stmt = sqlsrv_query($this->db, $sql, [(int)$rolId]);
        $res = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $res[$r['clave']] = $r['id'];
            }
        }
        return $res;
    }

    public function obtenerPermisosAccesoRapidoRol($rolId) {
        $sql = "SELECT p.id, p.clave, m.codigo as modulo_codigo
                FROM FP_ROL_PERMISO rp
                JOIN FP_PERMISOS p ON p.id = rp.permiso_id
                JOIN FP_MODULOS m ON m.id = p.modulo_id
                WHERE rp.rol_id = ? AND p.clave LIKE 'hub.acceso.%'";
        $stmt = sqlsrv_query($this->db, $sql, [(int)$rolId]);
        $res = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $res[$r['clave']] = $r['id'];
            }
        }
        return $res;
    }

    public function togglePermisoHubRol($rolId, $permisoId, $activo) {
        $rolId = (int)$rolId;
        $permisoId = (int)$permisoId;
        if ($rolId <= 0 || $permisoId <= 0) return false;

        if ($activo) {
            $sqlCheck = "SELECT 1 FROM FP_ROL_PERMISO WHERE rol_id = ? AND permiso_id = ?";
            $stmt = sqlsrv_query($this->db, $sqlCheck, [$rolId, $permisoId]);
            if (!sqlsrv_has_rows($stmt)) {
                return sqlsrv_query($this->db, "INSERT INTO FP_ROL_PERMISO (rol_id, permiso_id) VALUES (?, ?)", [$rolId, $permisoId]);
            }
            return true;
        } else {
            return sqlsrv_query($this->db, "DELETE FROM FP_ROL_PERMISO WHERE rol_id = ? AND permiso_id = ?", [$rolId, $permisoId]);
        }
    }

    public function guardarPermisosHubRol($rolId, array $permisoIds) {
        $rolId = (int)$rolId;
        if ($rolId <= 0) return false;
        sqlsrv_begin_transaction($this->db);
        // Borrar solo los permisos del Hub asignados a este rol
        $sqlDel = "DELETE FROM FP_ROL_PERMISO WHERE rol_id = ? AND permiso_id IN (SELECT id FROM FP_PERMISOS WHERE clave LIKE 'hub.app.%')";
        sqlsrv_query($this->db, $sqlDel, [$rolId]);
        $sqlIns = "INSERT INTO FP_ROL_PERMISO (rol_id, permiso_id) VALUES (?, ?)";
        foreach ($permisoIds as $pId) {
            $pId = (int)$pId;
            if ($pId > 0) {
                sqlsrv_query($this->db, $sqlIns, [$rolId, $pId]);
            }
        }
        sqlsrv_commit($this->db);
        return true;
    }

    public function copiarPermisosHubRol($rolOrigenId, $rolDestinoId) {
        $rolOrigenId = (int)$rolOrigenId;
        $rolDestinoId = (int)$rolDestinoId;
        if ($rolOrigenId <= 0 || $rolDestinoId <= 0) return false;

        $permisosOrigen = $this->obtenerPermisosHubRol($rolOrigenId);
        $this->guardarPermisosHubRol($rolDestinoId, array_values($permisosOrigen));

        $accesosOrigen = $this->obtenerPermisosAccesoRapidoRol($rolOrigenId);
        $sqlDelAcc = "DELETE FROM FP_ROL_PERMISO WHERE rol_id = ? AND permiso_id IN (SELECT id FROM FP_PERMISOS WHERE clave LIKE 'hub.acceso.%')";
        sqlsrv_query($this->db, $sqlDelAcc, [$rolDestinoId]);
        $sqlInsAcc = "INSERT INTO FP_ROL_PERMISO (rol_id, permiso_id) VALUES (?, ?)";
        foreach (array_values($accesosOrigen) as $pId) {
            $pId = (int)$pId;
            if ($pId > 0) {
                sqlsrv_query($this->db, $sqlInsAcc, [$rolDestinoId, $pId]);
            }
        }
        return true;
    }

    public function aplicarPermisosHubSubsector($subsectorId, array $permisoIds) {
        $subsectorId = (int)$subsectorId;
        if ($subsectorId <= 0) return false;
        
        $sqlRoles = "SELECT id FROM FP_ROLES_PERMISOS_MAP WHERE subsector_id = ? AND activo = 1";
        $stmt = sqlsrv_query($this->db, $sqlRoles, [$subsectorId]);
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $this->guardarPermisosHubRol($r['id'], $permisoIds);
            }
        }
        return true;
    }

    /**
     * Obtiene el mapa de URLs destino para las aplicaciones internas de un centralizador.
     * Solo aplica para los módulos centralizadores (ADMIN, COMER, COMPR, DEI, DIREC, ECOMM, FINAN, LOGIS).
     * Si el módulo no es un centralizador (ej: NODO, Cashflow, Informe Económico), retorna un array vacío.
     */
    public function obtenerMapaUrlsCentralizador($codigo) {
        $codigo = strtoupper(trim((string)$codigo));
        $folderMap = [
            'ADMIN' => 'admin',
            'COMER' => 'comer',
            'COMPR' => 'compr',
            'DEI'   => 'dei',
            'DIREC' => 'direccion',
            'ECOMM' => 'ecomm',
            'FINAN' => 'finan',
            'LOGIS' => 'logis',
        ];

        if (!isset($folderMap[$codigo])) {
            return [];
        }

        $folder = $folderMap[$codigo];
        $urlMap = [];

        // 1. Cargar base desde archivo de configuración centralizado
        $configFile = __DIR__ . '/../../config/urls_centralizadores.json';
        if (file_exists($configFile)) {
            $json = @json_decode(@file_get_contents($configFile), true);
            if (!empty($json[$codigo]) && is_array($json[$codigo])) {
                $urlMap = $json[$codigo];
            }
        }

        // 2. Intentar lectura dinámica en tiempo real desde Menu.php del centralizador para detectar cambios o nuevos ítems
        $candidates = [
            dirname(__DIR__, 3) . '/centralizadores/' . $folder . '/Class/Menu.php',
            (!empty($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/centralizadores/' . $folder . '/Class/Menu.php' : ''),
            'W:/centralizadores/' . $folder . '/Class/Menu.php',
            'C:/xampp/htdocs/centralizadores/' . $folder . '/Class/Menu.php',
            'D:/htdocs/centralizadores/' . $folder . '/Class/Menu.php',
        ];

        $menuPath = null;
        foreach ($candidates as $c) {
            if ($c && file_exists($c)) {
                $menuPath = $c;
                break;
            }
        }

        if ($menuPath) {
            $content = @file_get_contents($menuPath);
            if ($content && preg_match('/public static function get\(\)\s*\{\s*return (array\s*\(.*?\));\s*\}/s', $content, $m)) {
                $arr = @eval('return ' . $m[1] . ';');
                if (is_array($arr)) {
                    foreach ($arr as $sec) {
                        if (empty($sec['items']) || !is_array($sec['items'])) continue;
                        foreach ($sec['items'] as $it) {
                            if (!empty($it['clave']) && !empty($it['url'])) {
                                $urlMap[$it['clave']] = $it['url'];
                            }
                        }
                    }
                }
            }
        }

        // 3. Fallbacks especiales directos
        if ($codigo === 'COMER') {
            if (empty($urlMap['comer.item.precios_productos_y_auditoria_administrar_cuotas'])) {
                $urlMap['comer.item.precios_productos_y_auditoria_administrar_cuotas'] = '/promociones/Cuotas/gestionar.php';
            }
            if (empty($urlMap['comer.item.precios_productos_y_auditoria_promo_bancos'])) {
                $urlMap['comer.item.precios_productos_y_auditoria_promo_bancos'] = '/promociones/promoBancos/index.php';
            }
            if (empty($urlMap['comer.item.recepcion_y_personal_comercial_gestion_de_clientes'])) {
                $urlMap['comer.item.recepcion_y_personal_comercial_gestion_de_clientes'] = '/recursosHumanos/clientes/index.php';
            }
        }

        return $urlMap;
    }

    public function obtenerSubmodulosCentralizador($moduloId, $rolId) {
        $moduloId = (int)$moduloId;
        $rolId = (int)$rolId;
        if ($moduloId <= 0) return null;

        // Info del módulo
        $stmtMod = sqlsrv_query($this->db, "SELECT * FROM FP_MODULOS WHERE id = ?", [$moduloId]);
        $modulo = sqlsrv_fetch_array($stmtMod, SQLSRV_FETCH_ASSOC);
        if (!$modulo) return null;

        $codigoMod = $modulo['codigo'] ?? '';
        $urlMap = $this->obtenerMapaUrlsCentralizador($codigoMod);

        // Info del rol
        $rolNombre = '';
        $esRolAdmin = false;
        if ($rolId > 0) {
            $stmtRol = sqlsrv_query($this->db, "SELECT nombre, es_admin FROM FP_ROLES_PERMISOS_MAP WHERE id = ?", [$rolId]);
            if ($stmtRol && ($rRol = sqlsrv_fetch_array($stmtRol, SQLSRV_FETCH_ASSOC))) {
                $rolNombre = $rRol['nombre'];
                $esRolAdmin = !empty($rRol['es_admin']) || ($rolId === 1);
            }
        }

        // Permisos del rol para este módulo
        $permisosRolIds = [];
        if ($rolId > 0) {
            $sqlPermRol = "SELECT rp.permiso_id FROM FP_ROL_PERMISO rp 
                           JOIN FP_PERMISOS p ON p.id = rp.permiso_id 
                           WHERE rp.rol_id = ? AND p.modulo_id = ? AND p.clave NOT LIKE 'hub.app.%' AND p.clave NOT LIKE 'hub.acceso.%'";
            $stmtPR = sqlsrv_query($this->db, $sqlPermRol, [$rolId, $moduloId]);
            if ($stmtPR) {
                while ($rPR = sqlsrv_fetch_array($stmtPR, SQLSRV_FETCH_ASSOC)) {
                    $permisosRolIds[$rPR['permiso_id']] = true;
                }
            }
        }

        // Obtener todos los ítems/permisos de este centralizador
        $sqlItems = "SELECT * FROM FP_PERMISOS WHERE modulo_id = ? AND clave NOT LIKE 'hub.app.%' AND clave NOT LIKE 'hub.acceso.%' ORDER BY id ASC";
        $stmtItems = sqlsrv_query($this->db, $sqlItems, [$moduloId]);
        $secciones = [];
        $totalItems = 0;
        $totalActivos = 0;

        // Si el rol no tiene ningún permiso específico configurado para este módulo pero tiene acceso al Hub,
        // por defecto consideramos activos todos los ítems (hasta que el admin personalice),
        // excepto en módulos de acceso rápido / opt-in (DocuGest, Direccionario, Internos, Intranet XL).
        $esModuloAccesoOptIn = in_array(strtoupper(trim($codigoMod)), ['INTRANET', 'DOCUGEST', 'DIRECCIONARIO', 'INTERNOS', 'ANTICIPO_SUELDOS'], true);
        $tieneConfiguracionEspecifica = $esModuloAccesoOptIn ? !$esRolAdmin : !empty($permisosRolIds);

        $mapaHijos = [
            'admin.item.dashboard_y_reportes_reportes_de_administracion' => [
                'modulo_hijo_id' => 23,
                'modulo_hijo_nombre' => 'Reportes de Administración',
                'modulo_hijo_cant_permisos' => 4,
            ],
            'finan.item.sistemas_y_reportes_financieros_cashflow' => [
                'modulo_hijo_id' => 7,
                'modulo_hijo_nombre' => 'Cashflow - Flujo de Fondos',
                'modulo_hijo_cant_permisos' => 46,
            ],
            'finan.item.sistemas_y_reportes_financieros_informe_economico' => [
                'modulo_hijo_id' => 20,
                'modulo_hijo_nombre' => 'Informe Económico',
                'modulo_hijo_cant_permisos' => 6,
            ]
        ];

        // Valores y Cobranzas 599: módulo hijo de FINAN (13). A diferencia de los anteriores, su id y su
        // cantidad de permisos se resuelven por código (VALORES_COBRANZAS_599, lo crea
        // finanzas/599/sql/599_permisos.sql). Si el módulo todavía no existe, el ítem se ve como uno común.
        $subIdsFinanExtra = [];
        if ($moduloId === 13) {
            $sql599 = "SELECT m.id, (SELECT COUNT(*) FROM FP_PERMISOS p WHERE p.modulo_id = m.id) AS cant_permisos
                       FROM FP_MODULOS m WHERE m.codigo = ?";
            $stmt599 = sqlsrv_query($this->db, $sql599, ['VALORES_COBRANZAS_599']);
            if ($stmt599 && ($r599 = sqlsrv_fetch_array($stmt599, SQLSRV_FETCH_ASSOC))) {
                $mapaHijos['finan.item.valores_y_cobranzas_599'] = [
                    'modulo_hijo_id' => (int)$r599['id'],
                    'modulo_hijo_nombre' => 'Valores y Cobranzas 599',
                    'modulo_hijo_cant_permisos' => (int)$r599['cant_permisos'],
                ];
                $subIdsFinanExtra[] = (int)$r599['id'];
            }
        }

        $hijosPermitidosRol = [];
        if (($moduloId === 12 || $moduloId === 13) && $rolId > 0) {
            $subIds = ($moduloId === 12) ? '23' : implode(', ', array_merge([7, 20], $subIdsFinanExtra));
            $sqlH = "SELECT DISTINCT p.modulo_id 
                     FROM FP_ROL_PERMISO rp 
                     JOIN FP_PERMISOS p ON p.id = rp.permiso_id 
                     WHERE rp.rol_id = ? AND p.modulo_id IN ($subIds)";
            $stmtH = sqlsrv_query($this->db, $sqlH, [$rolId]);
            if ($stmtH) {
                while ($rH = sqlsrv_fetch_array($stmtH, SQLSRV_FETCH_ASSOC)) {
                    $hijosPermitidosRol[(int)$rH['modulo_id']] = true;
                }
            }
        }

        if ($stmtItems) {
            while ($p = sqlsrv_fetch_array($stmtItems, SQLSRV_FETCH_ASSOC)) {
                $desc = $p['descripcion'] ?? '';
                $secNombre = 'General';
                $itemDesc = $desc;
                if (preg_match('/^\[(.*?)\]\s*(.*)$/', $desc, $matches)) {
                    $secNombre = trim($matches[1]);
                    $itemDesc = trim($matches[2]);
                }

                $p['seccion'] = $secNombre;
                $p['descripcion_limpia'] = $itemDesc;
                $p['url'] = !empty($urlMap[$p['clave']]) ? $urlMap[$p['clave']] : null;
                $activo = $tieneConfiguracionEspecifica ? isset($permisosRolIds[$p['id']]) : true;

                if (($moduloId === 12 || $moduloId === 13) && isset($mapaHijos[$p['clave']])) {
                    $hijoInfo = $mapaHijos[$p['clave']];
                    $p['modulo_hijo_id'] = $hijoInfo['modulo_hijo_id'];
                    $p['modulo_hijo_nombre'] = $hijoInfo['modulo_hijo_nombre'];
                    $p['modulo_hijo_cant_permisos'] = $hijoInfo['modulo_hijo_cant_permisos'];
                    if (!$tieneConfiguracionEspecifica) {
                        $activo = $esRolAdmin ? true : !empty($hijosPermitidosRol[$hijoInfo['modulo_hijo_id']]);
                    }
                }

                $p['activo'] = $activo;

                $secciones[$secNombre][] = $p;
                $totalItems++;
                if ($activo) $totalActivos++;
            }
        }

        // En ADMIN, posicionar la sección 'Dashboard y Reportes' en primer lugar (al igual que Portal Dirección)
        if ($moduloId === 12 && isset($secciones['Dashboard y Reportes'])) {
            $secDash = ['Dashboard y Reportes' => $secciones['Dashboard y Reportes']];
            unset($secciones['Dashboard y Reportes']);
            $secciones = $secDash + $secciones;
        }

        // Ordenamiento amigable dentro de cada sección para Cashflow (emparejar Ver con Editar)
        if ($moduloId === 7) {
            foreach ($secciones as $sec => &$itemsSec) {
                usort($itemsSec, function($a, $b) {
                    $fnSortKey = function($it) {
                        $k = $it['clave'] ?? '';
                        if ($k === 'cashflow.tab.parametros') return '00_tab_parametros';
                        if (strpos($k, 'cashflow.editar.parametros.') === 0) return '01_param_' . str_replace('cashflow.editar.parametros.', '', $k);
                        if (strpos($k, 'cashflow.tab.') === 0) return str_replace('cashflow.tab.', '', $k) . '_00_ver';
                        if (strpos($k, 'cashflow.editar.') === 0) return str_replace('cashflow.editar.', '', $k) . '_01_editar';
                        return $k;
                    };
                    return strcmp($fnSortKey($a), $fnSortKey($b));
                });
            }
            unset($itemsSec);
        }

        // Ordenamiento amigable para DEI según el orden de sus tarjetas
        if ($moduloId === 18) {
            $ordenClavesDei = [
                'dei.item.control_de_gestion_y_metricas_kpis_innovacion' => 0,
                'dei.item.control_de_gestion_y_metricas_comparar_ventas' => 1,
                'dei.item.control_de_gestion_y_metricas_comparar_stock' => 2,
                'dei.item.control_de_gestion_y_metricas_comparador_de_tablas_checker' => 3,
                'dei.item.control_de_gestion_y_metricas_tablero_resultado_inventarios' => 4,
                'dei.item.control_de_gestion_y_metricas_app_conteos_locales_propios' => 5,
                'dei.item.control_de_gestion_y_metricas_app_conteos_franquicias' => 6,
                'dei.item.control_de_gestion_y_metricas_administrador_contador_ingresos_locales' => 7,
                'dei.item.gestion_de_proyectos_administracion_de_proyectos' => 8,
                'dei.item.gestion_de_proyectos_cargar_proyecto' => 9,
            ];
            foreach ($secciones as $sec => &$itemsSec) {
                usort($itemsSec, function($a, $b) use ($ordenClavesDei) {
                    $posA = $ordenClavesDei[$a['clave'] ?? ''] ?? 999;
                    $posB = $ordenClavesDei[$b['clave'] ?? ''] ?? 999;
                    return $posA <=> $posB;
                });
            }
            unset($itemsSec);
        }

        return [
            'modulo' => $modulo,
            'rol_id' => $rolId,
            'rol_nombre' => $rolNombre,
            'total_items' => $totalItems,
            'total_activos' => $totalActivos,
            'secciones' => $secciones
        ];
    }

    public function guardarSubmodulosRol($rolId, $moduloId, array $permisoIds) {
        $rolId = (int)$rolId;
        $moduloId = (int)$moduloId;
        if ($rolId <= 0 || $moduloId <= 0) return false;

        sqlsrv_begin_transaction($this->db);
        // Borrar solo los permisos internos de este módulo para este rol (sin tocar hub.app.% ni hub.acceso.%)
        $sqlDel = "DELETE FROM FP_ROL_PERMISO 
                   WHERE rol_id = ? AND permiso_id IN (SELECT id FROM FP_PERMISOS WHERE modulo_id = ? AND clave NOT LIKE 'hub.app.%' AND clave NOT LIKE 'hub.acceso.%')";
        sqlsrv_query($this->db, $sqlDel, [$rolId, $moduloId]);

        $sqlIns = "INSERT INTO FP_ROL_PERMISO (rol_id, permiso_id) VALUES (?, ?)";
        foreach ($permisoIds as $pId) {
            $pId = (int)$pId;
            if ($pId > 0) {
                sqlsrv_query($this->db, $sqlIns, [$rolId, $pId]);
            }
        }
        sqlsrv_commit($this->db);
        return true;
    }

    public function sembrarSectoresIniciales() {
        // Sectores y subsectores de XL
        $datos = [
            'COMERCIAL' => [
                'nombre' => 'Comercial y Ventas',
                'desc' => 'Gestión de locales propios, franquicias, mayoristas y canales de venta',
                'subsectores' => [
                    ['LOCALES_PROPIOS', 'Locales Propios', 'Gestión de sucursales directas'],
                    ['FRANQUICIAS', 'Franquicias', 'Gestión de locales y grupos franquiciados'],
                    ['MAYORISTAS', 'Mayoristas', 'Cuentas mayoristas y distribuidores'],
                    ['SUPERVISION', 'Supervisión Comercial', 'Supervisión regional y auditoría de tiendas']
                ]
            ],
            'ADMINISTRACION' => [
                'nombre' => 'Administración y Finanzas',
                'desc' => 'Tesorería, cobros, pagos, bancos y contabilidad',
                'subsectores' => [
                    ['TESORERIA', 'Tesorería', 'Egresos, cajas y cheques'],
                    ['COBRANZAS', 'Cobranzas', 'Cuentas corrientes y seguimiento de cobros'],
                    ['PROVEEDORES', 'Cuentas a Pagar', 'Pagos a proveedores y compras'],
                    ['CONTABILIDAD', 'Contabilidad e Impuestos', 'Libros contables e impositivos']
                ]
            ],
            'LOGISTICA' => [
                'nombre' => 'Logística y Abastecimiento',
                'desc' => 'Depósito central, inventarios, abastecimiento y distribución',
                'subsectores' => [
                    ['DEPOSITO_CENTRAL', 'Depósito Central', 'Recepción, picking y despacho'],
                    ['ABASTECIMIENTO', 'Abastecimiento', 'Planificación de compras y reposición'],
                    ['CONTROL_STOCK', 'Control de Stock', 'Conteos físicos, fallas y ajustes']
                ]
            ],
            'ECOMMERCE' => [
                'nombre' => 'E-Commerce y Digital',
                'desc' => 'Canales digitales, plataformas online y atención digital',
                'subsectores' => [
                    ['TIENDA_ONLINE', 'Tienda Online', 'Operaciones web y pedidos online'],
                    ['MARKETPLACES', 'Marketplaces', 'MercadoLibre y otros canales']
                ]
            ],
            'RRHH' => [
                'nombre' => 'Recursos Humanos',
                'desc' => 'Personal, legajos, control de horarios y sueldos',
                'subsectores' => [
                    ['PERSONAL', 'Administración de Personal', 'Legajos y asistencias'],
                    ['SUELDOS', 'Liquidación de Sueldos', 'Nóminas y anticipos']
                ]
            ],
            'SISTEMAS' => [
                'nombre' => 'Sistemas e IT',
                'desc' => 'Infraestructura, desarrollo, soporte y seguridad',
                'subsectores' => [
                    ['DESARROLLO', 'Desarrollo de Software', 'Aplicaciones web y backend'],
                    ['INFRAESTRUCTURA', 'Soporte e Infraestructura', 'Redes, servidores y puestos']
                ]
            ]
        ];

        foreach ($datos as $secCodigo => $info) {
            $sql = "IF NOT EXISTS (SELECT 1 FROM FP_SECTORES WHERE codigo = ?)
                    INSERT INTO FP_SECTORES (codigo, nombre, descripcion, activo) VALUES (?, ?, ?, 1)";
            sqlsrv_query($this->db, $sql, [$secCodigo, $secCodigo, $info['nombre'], $info['desc']]);

            $stmt = sqlsrv_query($this->db, "SELECT id FROM FP_SECTORES WHERE codigo = ?", [$secCodigo]);
            $secRow = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
            $sectorId = $secRow['id'] ?? null;

            if ($sectorId) {
                foreach ($info['subsectores'] as $sub) {
                    $sqlSub = "IF NOT EXISTS (SELECT 1 FROM FP_SUBSECTORES WHERE sector_id = ? AND codigo = ?)
                               INSERT INTO FP_SUBSECTORES (sector_id, codigo, nombre, descripcion, activo) VALUES (?, ?, ?, ?, 1)";
                    sqlsrv_query($this->db, $sqlSub, [$sectorId, $sub[0], $sectorId, $sub[0], $sub[1], $sub[2]]);
                }
            }
        }

        $this->sembrarPermisosNodo();
    }

    public function sembrarPermisosNodo() {
        $permisosNodo = [
            ['tiempo.ver', 'Acceso a Planificación de Vacaciones', '[Planificación de Vacaciones] Permite visualizar el calendario general de vacaciones y estado de saldos'],
            ['vacaciones.solicitar', 'Solicitar Vacaciones de Personal', '[Planificación de Vacaciones] Permite cargar y planificar tramos de vacaciones para el personal a cargo'],
            ['vacaciones.modificar', 'Solicitar Modificación / Reprogramación', '[Planificación de Vacaciones] Permite solicitar cancelaciones, cambios de fechas y resolver rechazos'],
            ['tiempo.aprobar', 'Aprobar Solicitudes Comerciales (Etapa 2)', '[Planificación de Vacaciones] Aprobación formal de tramos de vacaciones para Supervisión / Dirección'],
            ['vacaciones.cobertura_ver', 'Matriz de Cobertura y Dotación Mínima', '[Planificación de Vacaciones] Acceso a la solapa de matriz de cobertura, cupos y dotación por local'],
            ['vacaciones.propio_ver', 'Ver Mis Propias Vacaciones', '[Planificación de Vacaciones] Consulta de saldo de vacaciones y períodos propios del empleado'],
            ['vacaciones.configurar', 'Configuración General de Vacaciones', '[Planificación de Vacaciones] Parámetros anuales, reglas de cobertura y carga de días de años anteriores'],

            ['tiempo.ausencias_ver', 'Acceso y Consulta de Ausencias', '[Gestión de Ausencias] Visualización de inasistencias repentinas y programadas del personal'],
            ['tiempo.ausencias_cargar', 'Cargar / Solicitar Ausencias', '[Gestión de Ausencias] Carga de ausencias repentinas del día y solicitud de ausencias programadas con certificado'],
            ['tiempo.ausencias_aprobar', 'Aprobación Comercial de Ausencias', '[Gestión de Ausencias] 1ª Validación comercial de ausencias para gestión de cobertura y reemplazos'],
            ['tiempo.ausencias_rrhh', 'Validación Médica y Dictamen RRHH', '[Gestión de Ausencias] Revisión de certificados médicos, justificación y dictamen de descuento'],

            ['tiempo.permisos_ver', 'Acceso y Consulta de Permisos', '[Gestión de Permisos] Visualización del registro de permisos de locales comerciales y turnos'],
            ['tiempo.permisos_solicitar', 'Solicitar / Cargar Permisos', '[Gestión de Permisos] Solicitud de permisos programados y de urgencia con esquema de compensación'],
            ['tiempo.permisos_validar_local', '1ª Validación de Permisos (Encargadas)', '[Gestión de Permisos] Validación inicial del local y verificación de compensación de horas'],
            ['tiempo.permisos_autorizar_comercial', '2ª Autorización Final Comercial / RRHH', '[Gestión de Permisos] Autorización definitiva por Comercial/Supervisoras y control de plazos'],

            ['tiempo.planificacion_ver', 'Planificación Horaria y Turnos', '[Gestión de Tiempo y Turnos] Visualización y gestión de grillas horarias semanales y mensuales'],
            ['tiempo.planificacion_editar', 'Editar Planificación Horaria', '[Gestión de Tiempo y Turnos] Crear, modificar y guardar asignaciones de turnos'],
            ['tiempo.distribucion_ver', 'Distribución de Horas y Curvas', '[Gestión de Tiempo y Turnos] Análisis de cobertura horaria y curvas de dotación'],
            ['tiempo.fichadas_ver', 'Control de Fichadas y Asistencia', '[Gestión de Tiempo y Turnos] Consulta de marcas de reloj y fichadas biométricas'],
            ['tiempo.fichadas_editar', 'Modificar / Gestionar Fichadas', '[Gestión de Tiempo y Turnos] Permite a RRHH corregir marcas erróneas, registrar fichadas manuales faltantes (ingreso/egreso) y auditar cambios en el control diario'],
            ['tiempo.fichadas_sincronizar', 'Sincronizar Relojes Biométricos', '[Gestión de Tiempo y Turnos] Sincronización manual de registros ZKTeco'],
            ['homeoffice.fichar', 'Fichada Home Office con Foto', '[Gestión de Tiempo y Turnos] Registro seguro de ingreso y egreso remoto con verificación fotográfica'],

            ['personas.ver', 'Fichas de Personal y Legajos', '[Personas y Estructura] Directorio general de colaboradores, legajo 360° y datos de contacto'],
            ['estructura.ver', 'Organigrama y Jerarquías', '[Personas y Estructura] Visualización de la estructura organizacional, sectores, áreas y locales'],
            ['puestos.ver', 'Catálogo de Puestos', '[Personas y Estructura] Consulta de descriptivos de puestos y perfiles de rol'],

            ['liquidacion.ver', 'Consulta de Liquidación y Novedades', '[Liquidación y Novedades] Acceso al módulo de novedades, comisiones y anticipos salariales'],
            ['liquidacion.pvc_ver', 'Plan de Ventas y Comisiones (PVC)', '[Liquidación y Novedades] Control y cálculo del plan de ventas y comisiones'],
            ['liquidacion.anticipos_ver', 'Anticipos de Sueldo', '[Liquidación y Novedades] Consulta y gestión de anticipos salariales'],
            ['liquidacion.cerrar', 'Cierre de Período y Exportación', '[Liquidación y Novedades] Cierre mensual de novedades y generación de asiento contable'],

            ['analisis.ver', 'Métricas e Indicadores de Gestión', '[Análisis e Indicadores] Reportes y tableros analíticos de capital humano y dotación'],
            ['analisis.costo_ver', 'Costo de Personal', '[Análisis e Indicadores] Reporte analítico de costos laborales y masa salarial'],
            ['analisis.ausentismo_ver', 'Índice de Ausentismo', '[Análisis e Indicadores] Tasa de ausentismo, motivos frecuentes y estadísticas comparativas'],

            ['config.ver', 'Ver Configuración NODO', '[Configuración NODO] Consulta de parámetros y tablas maestras'],
            ['config.editar', 'Gestión de Motivos y Reglas', '[Configuración NODO] Alta y edición de motivos estandarizados y reglas de negocio'],
            ['config.vacaciones_ver', 'Políticas de Vacaciones y Cobertura (RRHH)', '[Configuración NODO] Configuración de solapamientos, puestos espejo y fechas críticas por equipo'],

            ['hub.app.nodo', 'Acceso a NODO en Hub', '[Hub] Plataforma centralizada de gestión de capital humano, control de tiempo, licencias y asistencias.']
        ];

        foreach ($permisosNodo as $p) {
            $sql = "IF EXISTS (SELECT 1 FROM FP_PERMISOS WHERE modulo_id = 1 AND clave = ?)
                    BEGIN
                        UPDATE FP_PERMISOS SET nombre = ?, descripcion = ? WHERE modulo_id = 1 AND clave = ?
                    END
                    ELSE
                    BEGIN
                        INSERT INTO FP_PERMISOS (modulo_id, clave, nombre, descripcion) VALUES (1, ?, ?, ?)
                    END";
            sqlsrv_query($this->db, $sql, [
                $p[0], $p[1], $p[2], $p[0],
                $p[0], $p[1], $p[2]
            ]);
        }
    }

    // ==================== GESTIÓN DE MÓDULOS & APPS (CRUD) ====================

    public function listarModulosTodos() {
        $sql = "SELECT m.id, m.codigo, m.nombre, m.categoria, m.ruta_url, m.icono, m.color, m.descripcion, m.target_blank, m.orden, m.activo,
                       (SELECT COUNT(*) FROM FP_PERMISOS sp WHERE sp.modulo_id = m.id) as cant_permisos_total,
                       (SELECT COUNT(*) FROM FP_PERMISOS sp WHERE sp.modulo_id = m.id AND sp.clave NOT LIKE 'hub.app.%' AND sp.clave NOT LIKE 'hub.acceso.%') as cant_submodulos,
                       (SELECT COUNT(DISTINCT rp.rol_id) FROM FP_ROL_PERMISO rp JOIN FP_PERMISOS p ON p.id = rp.permiso_id WHERE p.modulo_id = m.id) as cant_roles_asignados,
                       CASE WHEN EXISTS (SELECT 1 FROM FP_PERMISOS sp WHERE sp.modulo_id = m.id AND sp.clave LIKE 'hub.acceso.%') THEN 1 ELSE 0 END as es_acceso_rapido
                FROM FP_MODULOS m
                ORDER BY m.categoria ASC, m.orden ASC, m.nombre ASC";
        $stmt = sqlsrv_query($this->db, $sql);
        $modulos = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $modulos[] = $r;
            }
        }
        return $modulos;
    }

    public function obtenerModulo($id) {
        $sql = "SELECT * FROM FP_MODULOS WHERE id = ?";
        $stmt = sqlsrv_query($this->db, $sql, [(int)$id]);
        if ($stmt && ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC))) {
            return $r;
        }
        return null;
    }

    public function crearModulo($codigo, $nombre, $categoria, $rutaUrl, $icono, $color, $descripcion = '', $orden = 100, $targetBlank = 0, $activo = 1) {
        $codigo = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', trim($codigo)));
        $nombre = trim($nombre);
        $categoria = trim($categoria) ?: 'General';
        $rutaUrl = trim($rutaUrl);
        $icono = trim($icono) ?: 'fa-cube';
        $color = trim($color) ?: 'linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%)';
        $descripcion = trim($descripcion);
        $orden = (int)$orden;
        $targetBlank = $targetBlank ? 1 : 0;
        $activo = $activo ? 1 : 0;

        if (empty($codigo) || empty($nombre)) {
            throw new Exception("El código y el nombre del módulo son obligatorios.");
        }

        // Verificar código único
        $stmtCheck = sqlsrv_query($this->db, "SELECT 1 FROM FP_MODULOS WHERE codigo = ?", [$codigo]);
        if ($stmtCheck && sqlsrv_has_rows($stmtCheck)) {
            throw new Exception("Ya existe un módulo con el código '$codigo'.");
        }

        sqlsrv_begin_transaction($this->db);
        try {
            $sql = "INSERT INTO FP_MODULOS (codigo, nombre, categoria, ruta_url, icono, color, descripcion, orden, target_blank, activo) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = sqlsrv_query($this->db, $sql, [
                $codigo, $nombre, $categoria, $rutaUrl, $icono, $color, $descripcion, $orden, $targetBlank, $activo
            ]);
            if (!$stmt) {
                throw new Exception("Error al insertar en FP_MODULOS: " . print_r(sqlsrv_errors(), true));
            }

            // Obtener el ID generado
            $stmtId = sqlsrv_query($this->db, "SELECT id FROM FP_MODULOS WHERE codigo = ?", [$codigo]);
            $rowId = sqlsrv_fetch_array($stmtId, SQLSRV_FETCH_ASSOC);
            $moduloId = $rowId['id'] ?? null;

            if ($moduloId) {
                // Crear automáticamente el permiso principal del Hub para este módulo
                $claveHub = 'hub.app.' . strtolower($codigo);
                $nombreHub = 'Acceso a ' . $nombre . ' en Hub';
                $descHub = '[Hub] ' . ($descripcion ?: $nombre);

                $sqlHub = "IF NOT EXISTS (SELECT 1 FROM FP_PERMISOS WHERE modulo_id = ? AND clave = ?)
                           INSERT INTO FP_PERMISOS (modulo_id, clave, nombre, descripcion) VALUES (?, ?, ?, ?)";
                sqlsrv_query($this->db, $sqlHub, [$moduloId, $claveHub, $moduloId, $claveHub, $nombreHub, $descHub]);
            }

            sqlsrv_commit($this->db);
            return $moduloId;
        } catch (Exception $e) {
            sqlsrv_rollback($this->db);
            throw $e;
        }
    }

    public function actualizarModulo($id, $codigo, $nombre, $categoria, $rutaUrl, $icono, $color, $descripcion = '', $orden = 100, $targetBlank = 0, $activo = 1) {
        $id = (int)$id;
        $codigo = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', trim($codigo)));
        $nombre = trim($nombre);
        $categoria = trim($categoria) ?: 'General';
        $rutaUrl = trim($rutaUrl);
        $icono = trim($icono) ?: 'fa-cube';
        $color = trim($color) ?: 'linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%)';
        $descripcion = trim($descripcion);
        $orden = (int)$orden;
        $targetBlank = $targetBlank ? 1 : 0;
        $activo = $activo ? 1 : 0;

        if ($id <= 0 || empty($codigo) || empty($nombre)) {
            throw new Exception("Datos incompletos para actualizar el módulo.");
        }

        // Verificar código único en otros módulos
        $stmtCheck = sqlsrv_query($this->db, "SELECT 1 FROM FP_MODULOS WHERE codigo = ? AND id != ?", [$codigo, $id]);
        if ($stmtCheck && sqlsrv_has_rows($stmtCheck)) {
            throw new Exception("Ya existe otro módulo con el código '$codigo'.");
        }

        sqlsrv_begin_transaction($this->db);
        try {
            $sql = "UPDATE FP_MODULOS SET 
                        codigo = ?, nombre = ?, categoria = ?, ruta_url = ?, icono = ?, 
                        color = ?, descripcion = ?, orden = ?, target_blank = ?, activo = ? 
                    WHERE id = ?";
            $stmt = sqlsrv_query($this->db, $sql, [
                $codigo, $nombre, $categoria, $rutaUrl, $icono, $color, $descripcion, $orden, $targetBlank, $activo, $id
            ]);
            if (!$stmt) {
                throw new Exception("Error al actualizar FP_MODULOS: " . print_r(sqlsrv_errors(), true));
            }

            // Asegurar permiso raíz del Hub / Acceso Rápido sin contaminar módulos inactivos o accesos rápidos
            $stmtCheckAcc = sqlsrv_query($this->db, "SELECT id FROM FP_PERMISOS WHERE modulo_id = ? AND clave LIKE 'hub.acceso.%'", [$id]);
            if ($stmtCheckAcc && ($rAcc = sqlsrv_fetch_array($stmtCheckAcc, SQLSRV_FETCH_ASSOC))) {
                $claveAcc = 'hub.acceso.' . strtolower($codigo);
                $nombreAcc = 'Acceso a ' . $nombre . ' en Acceso Rápido';
                $descAcc = '[Acceso Rápido] Permite visualizar y acceder a ' . $nombre . ' desde Accesos Directos del Hub';
                sqlsrv_query($this->db, "UPDATE FP_PERMISOS SET clave = ?, nombre = ?, descripcion = ? WHERE id = ?", [
                    $claveAcc, $nombreAcc, $descAcc, $rAcc['id']
                ]);
            } else {
                $claveHub = 'hub.app.' . strtolower($codigo);
                $nombreHub = 'Acceso a ' . $nombre . ' en Hub';
                $descHub = '[Hub] ' . ($descripcion ?: $nombre);

                $stmtCheckHub = sqlsrv_query($this->db, "SELECT id FROM FP_PERMISOS WHERE modulo_id = ? AND clave LIKE 'hub.app.%'", [$id]);
                if ($stmtCheckHub && ($rHub = sqlsrv_fetch_array($stmtCheckHub, SQLSRV_FETCH_ASSOC))) {
                    sqlsrv_query($this->db, "UPDATE FP_PERMISOS SET clave = ?, nombre = ?, descripcion = ? WHERE id = ?", [
                        $claveHub, $nombreHub, $descHub, $rHub['id']
                    ]);
                } elseif ($activo) {
                    sqlsrv_query($this->db, "INSERT INTO FP_PERMISOS (modulo_id, clave, nombre, descripcion) VALUES (?, ?, ?, ?)", [
                        $id, $claveHub, $nombreHub, $descHub
                    ]);
                }
            }

            sqlsrv_commit($this->db);
            return true;
        } catch (Exception $e) {
            sqlsrv_rollback($this->db);
            throw $e;
        }
    }

    public function eliminarModulo($id) {
        $id = (int)$id;
        if ($id <= 0) return false;

        sqlsrv_begin_transaction($this->db);
        try {
            // Eliminar excepciones individuales y asignaciones de permisos a roles
            @sqlsrv_query($this->db, "DELETE FROM FP_USUARIO_PERMISO WHERE permiso_id IN (SELECT id FROM FP_PERMISOS WHERE modulo_id = ?)", [$id]);
            sqlsrv_query($this->db, "DELETE FROM FP_ROL_PERMISO WHERE permiso_id IN (SELECT id FROM FP_PERMISOS WHERE modulo_id = ?)", [$id]);
            // Eliminar permisos
            sqlsrv_query($this->db, "DELETE FROM FP_PERMISOS WHERE modulo_id = ?", [$id]);
            // Eliminar módulo
            $stmt = sqlsrv_query($this->db, "DELETE FROM FP_MODULOS WHERE id = ?", [$id]);
            sqlsrv_commit($this->db);
            return true;
        } catch (Exception $e) {
            sqlsrv_rollback($this->db);
            throw $e;
        }
    }

    public function listarPermisosDeModulo($moduloId) {
        $moduloId = (int)$moduloId;
        $stmtMod = sqlsrv_query($this->db, "SELECT codigo FROM FP_MODULOS WHERE id = ?", [$moduloId]);
        $rMod = $stmtMod ? sqlsrv_fetch_array($stmtMod, SQLSRV_FETCH_ASSOC) : null;
        $urlMap = $rMod ? $this->obtenerMapaUrlsCentralizador($rMod['codigo']) : [];

        $sql = "SELECT p.id, p.modulo_id, p.clave, p.nombre, p.descripcion,
                       (SELECT COUNT(*) FROM FP_ROL_PERMISO rp WHERE rp.permiso_id = p.id) as cant_roles_con_permiso
                FROM FP_PERMISOS p
                WHERE p.modulo_id = ?
                ORDER BY CASE WHEN p.clave LIKE 'hub.app.%' OR p.clave LIKE 'hub.acceso.%' THEN 0 ELSE 1 END, p.id ASC";
        $stmt = sqlsrv_query($this->db, $sql, [$moduloId]);
        $res = [];
        if ($stmt) {
            while ($p = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $desc = $p['descripcion'] ?? '';
                $secNombre = 'General';
                $itemDesc = $desc;
                if (preg_match('/^\[(.*?)\]\s*(.*)$/', $desc, $matches)) {
                    $secNombre = trim($matches[1]);
                    $itemDesc = trim($matches[2]);
                }
                $p['seccion'] = $secNombre;
                $p['descripcion_limpia'] = $itemDesc;
                $p['url'] = !empty($urlMap[$p['clave']]) ? $urlMap[$p['clave']] : null;
                $p['es_acceso_rapido'] = (strpos($p['clave'], 'hub.acceso.') === 0);
                $p['es_raiz_hub'] = (strpos($p['clave'], 'hub.app.') === 0) || $p['es_acceso_rapido'];
                $res[] = $p;
            }
        }
        return $res;
    }

    public function crearPermisoModulo($moduloId, $clave, $nombre, $seccion = '', $descripcion = '') {
        $moduloId = (int)$moduloId;
        $clave = strtolower(trim($clave));
        $nombre = trim($nombre);
        $seccion = trim($seccion);
        $descripcion = trim($descripcion);

        if ($moduloId <= 0 || empty($clave) || empty($nombre)) {
            throw new Exception("La clave y el nombre del permiso son obligatorios.");
        }

        // Verificar clave única dentro del módulo
        $stmtCheck = sqlsrv_query($this->db, "SELECT 1 FROM FP_PERMISOS WHERE modulo_id = ? AND clave = ?", [$moduloId, $clave]);
        if ($stmtCheck && sqlsrv_has_rows($stmtCheck)) {
            throw new Exception("Ya existe un permiso con la clave '$clave' en este módulo.");
        }

        $descCompleta = !empty($seccion) ? "[$seccion] $descripcion" : $descripcion;
        $sql = "INSERT INTO FP_PERMISOS (modulo_id, clave, nombre, descripcion) VALUES (?, ?, ?, ?)";
        $stmt = sqlsrv_query($this->db, $sql, [$moduloId, $clave, $nombre, $descCompleta]);
        if (!$stmt) {
            throw new Exception("Error al guardar el permiso: " . print_r(sqlsrv_errors(), true));
        }
        return true;
    }

    public function actualizarPermisoModulo($permisoId, $clave, $nombre, $seccion = '', $descripcion = '') {
        $permisoId = (int)$permisoId;
        $clave = strtolower(trim($clave));
        $nombre = trim($nombre);
        $seccion = trim($seccion);
        $descripcion = trim($descripcion);

        if ($permisoId <= 0 || empty($clave) || empty($nombre)) {
            throw new Exception("Datos incompletos para actualizar el permiso.");
        }

        $descCompleta = !empty($seccion) ? "[$seccion] $descripcion" : $descripcion;
        $sql = "UPDATE FP_PERMISOS SET clave = ?, nombre = ?, descripcion = ? WHERE id = ?";
        $stmt = sqlsrv_query($this->db, $sql, [$clave, $nombre, $descCompleta, $permisoId]);
        if (!$stmt) {
            throw new Exception("Error al actualizar el permiso: " . print_r(sqlsrv_errors(), true));
        }
        return true;
    }

    public function eliminarPermisoModulo($permisoId) {
        $permisoId = (int)$permisoId;
        if ($permisoId <= 0) return false;

        sqlsrv_begin_transaction($this->db);
        try {
            @sqlsrv_query($this->db, "DELETE FROM FP_USUARIO_PERMISO WHERE permiso_id = ?", [$permisoId]);
            sqlsrv_query($this->db, "DELETE FROM FP_ROL_PERMISO WHERE permiso_id = ?", [$permisoId]);
            sqlsrv_query($this->db, "DELETE FROM FP_PERMISOS WHERE id = ?", [$permisoId]);
            sqlsrv_commit($this->db);
            return true;
        } catch (Exception $e) {
            sqlsrv_rollback($this->db);
            throw $e;
        }
    }

    // ==================== EQUIPOS DE TRABAJO (CENTRAL & SUCURSALES) ====================
    public function listarEquipos($sectorId = null) {
        $sql = "SELECT e.*, s.nombre as sector_nombre, s.codigo as sector_codigo,
                       sub.nombre as subsector_nombre,
                       COALESCE(ul.nombre_completo, ul.username, CAST(e.lider_legajo AS VARCHAR)) as lider_nombre,
                       COALESCE(ug.nombre_completo, ug.username, CAST(e.gerente_legajo AS VARCHAR)) as gerente_nombre,
                       (SELECT COUNT(*) FROM FP_EQUIPO_MIEMBROS m WHERE m.equipo_id = e.id AND m.activo = 1) as cant_miembros
                FROM FP_EQUIPOS e
                LEFT JOIN FP_SECTORES s ON s.id = e.sector_id
                LEFT JOIN FP_SUBSECTORES sub ON sub.id = e.subsector_id
                LEFT JOIN FP_SOF_USUARIOS ul ON (ul.id = e.lider_usuario_id OR (e.lider_usuario_id IS NULL AND ul.legajo = e.lider_legajo))
                LEFT JOIN FP_SOF_USUARIOS ug ON (ug.id = e.gerente_usuario_id OR (e.gerente_usuario_id IS NULL AND ug.legajo = e.gerente_legajo))
                WHERE 1=1";
        $params = [];
        if ($sectorId) {
            $sql .= " AND e.sector_id = ?";
            $params[] = (int)$sectorId;
        }
        $sql .= " ORDER BY s.nombre ASC, e.nombre ASC";
        $stmt = sqlsrv_query($this->db, $sql, $params);
        $res = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $res[] = $r;
            }
        }
        return $res;
    }

    public function listarEquiposConMiembros($busqueda = '') {
        $equipos = $this->listarEquipos();
        $q = mb_strtolower(trim((string)$busqueda), 'UTF-8');

        if ($q !== '') {
            $equipos = array_values(array_filter($equipos, function ($eq) use ($q) {
                $haystack = mb_strtolower(
                    ($eq['nombre'] ?? '') . ' ' .
                    ($eq['descripcion'] ?? '') . ' ' .
                    ($eq['sector_nombre'] ?? '') . ' ' .
                    ($eq['lider_nombre'] ?? '') . ' ' .
                    ($eq['gerente_nombre'] ?? ''),
                    'UTF-8'
                );
                return mb_strpos($haystack, $q) !== false;
            }));
        }

        if (empty($equipos)) {
            return [];
        }

        $equipoIds = array_map(fn($e) => (int)$e['id'], $equipos);
        $placeholders = implode(',', array_fill(0, count($equipoIds), '?'));

        $sqlM = "SELECT m.equipo_id, m.legajo, m.usuario_id, m.rol_en_equipo, m.es_critico,
                        u.username, u.nombre_completo, u.email,
                        r.nombre as rol_nombre, sub.nombre as subsector_nombre
                 FROM FP_EQUIPO_MIEMBROS m
                 LEFT JOIN FP_SOF_USUARIOS u ON (u.id = m.usuario_id OR (m.usuario_id IS NULL AND u.legajo = m.legajo))
                 LEFT JOIN FP_ROLES_PERMISOS_MAP r ON r.id = u.rol_id
                 LEFT JOIN FP_SUBSECTORES sub ON sub.id = u.subsector_id
                 WHERE m.activo = 1 AND m.equipo_id IN ($placeholders)
                 ORDER BY m.equipo_id ASC,
                          CASE WHEN UPPER(ISNULL(m.rol_en_equipo, '')) = 'LIDER' THEN 0 ELSE 1 END,
                          COALESCE(u.nombre_completo, u.username, CAST(m.legajo AS VARCHAR)) ASC";

        $stmtM = sqlsrv_query($this->db, $sqlM, $equipoIds);
        $miembrosPorEquipo = [];
        if ($stmtM) {
            while ($rm = sqlsrv_fetch_array($stmtM, SQLSRV_FETCH_ASSOC)) {
                $eqId = (int)$rm['equipo_id'];
                $miembrosPorEquipo[$eqId][] = $rm;
            }
        }

        foreach ($equipos as &$eq) {
            $eqId = (int)$eq['id'];
            $eq['miembros'] = $miembrosPorEquipo[$eqId] ?? [];
        }
        unset($eq);

        return $equipos;
    }

    public function contarEquipos() {
        $sql = "SELECT COUNT(*) as total FROM FP_EQUIPOS WHERE activo = 1";
        $stmt = sqlsrv_query($this->db, $sql);
        if ($stmt && ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC))) {
            return (int)$r['total'];
        }
        return 0;
    }

    public function obtenerEquipo($id) {
        $sql = "SELECT e.*, s.nombre as sector_nombre, sub.nombre as subsector_nombre,
                       COALESCE(ul.nombre_completo, ul.username) as lider_nombre,
                       COALESCE(ug.nombre_completo, ug.username) as gerente_nombre
                FROM FP_EQUIPOS e
                LEFT JOIN FP_SECTORES s ON s.id = e.sector_id
                LEFT JOIN FP_SUBSECTORES sub ON sub.id = e.subsector_id
                LEFT JOIN FP_SOF_USUARIOS ul ON (ul.id = e.lider_usuario_id OR (e.lider_usuario_id IS NULL AND ul.legajo = e.lider_legajo))
                LEFT JOIN FP_SOF_USUARIOS ug ON (ug.id = e.gerente_usuario_id OR (e.gerente_usuario_id IS NULL AND ug.legajo = e.gerente_legajo))
                WHERE e.id = ?";
        $stmt = sqlsrv_query($this->db, $sql, [(int)$id]);
        $equipo = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        if (!$equipo) return null;

        // Miembros
        $sqlM = "SELECT m.*, u.username, u.nombre_completo, u.email, r.nombre as rol_nombre, sub.nombre as subsector_nombre
                 FROM FP_EQUIPO_MIEMBROS m
                 LEFT JOIN FP_SOF_USUARIOS u ON (u.id = m.usuario_id OR (m.usuario_id IS NULL AND u.legajo = m.legajo))
                 LEFT JOIN FP_ROLES_PERMISOS_MAP r ON r.id = u.rol_id
                 LEFT JOIN FP_SUBSECTORES sub ON sub.id = u.subsector_id
                 WHERE m.equipo_id = ? AND m.activo = 1
                 ORDER BY CASE WHEN m.rol_en_equipo = 'LIDER' THEN 0 ELSE 1 END, u.nombre_completo ASC";
        $stmtM = sqlsrv_query($this->db, $sqlM, [(int)$id]);
        $miembros = [];
        if ($stmtM) {
            while ($rm = sqlsrv_fetch_array($stmtM, SQLSRV_FETCH_ASSOC)) {
                $miembros[] = $rm;
            }
        }
        $equipo['miembros'] = $miembros;
        return $equipo;
    }

    public function crearEquipo($datos) {
        $nombre = trim($datos['nombre'] ?? '');
        $sectorId = (int)($datos['sector_id'] ?? 0);
        $subsectorId = !empty($datos['subsector_id']) ? (int)$datos['subsector_id'] : null;
        $liderLegajo = !empty($datos['lider_legajo']) ? (int)$datos['lider_legajo'] : null;
        $liderUserId = !empty($datos['lider_usuario_id']) ? (int)$datos['lider_usuario_id'] : null;
        $gerenteLegajo = !empty($datos['gerente_legajo']) ? (int)$datos['gerente_legajo'] : null;
        $gerenteUserId = !empty($datos['gerente_usuario_id']) ? (int)$datos['gerente_usuario_id'] : null;
        $tipoFlujo = trim($datos['tipo_flujo'] ?? 'CENTRAL');
        $desc = trim($datos['descripcion'] ?? '');
        $miembros = $datos['miembros'] ?? []; // array de ['legajo' => ..., 'usuario_id' => ..., 'rol_en_equipo' => ...]

        if (empty($nombre) || $sectorId <= 0) {
            throw new Exception("El nombre y el sector son obligatorios para crear el equipo.");
        }

        sqlsrv_begin_transaction($this->db);
        try {
            $sql = "INSERT INTO FP_EQUIPOS (nombre, sector_id, subsector_id, lider_legajo, lider_usuario_id, gerente_legajo, gerente_usuario_id, tipo_flujo, descripcion, activo)
                    OUTPUT INSERTED.id
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
            $stmt = sqlsrv_query($this->db, $sql, [$nombre, $sectorId, $subsectorId, $liderLegajo, $liderUserId, $gerenteLegajo, $gerenteUserId, $tipoFlujo, $desc]);
            if (!$stmt) {
                throw new Exception("Error al insertar equipo: " . print_r(sqlsrv_errors(), true));
            }
            $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
            $equipoId = (int)$row['id'];

            if (!empty($miembros)) {
                $sqlM = "INSERT INTO FP_EQUIPO_MIEMBROS (equipo_id, legajo, usuario_id, rol_en_equipo, es_critico, activo) VALUES (?, ?, ?, ?, ?, 1)";
                foreach ($miembros as $m) {
                    $leg = (int)($m['legajo'] ?? 0);
                    if ($leg <= 0) continue;
                    $uId = !empty($m['usuario_id']) ? (int)$m['usuario_id'] : null;
                    $rolEq = trim($m['rol_en_equipo'] ?? 'MIEMBRO');
                    $esCrit = !empty($m['es_critico']) ? 1 : 0;
                    sqlsrv_query($this->db, $sqlM, [$equipoId, $leg, $uId, $rolEq, $esCrit]);
                }
            }

            sqlsrv_commit($this->db);
            return $equipoId;
        } catch (Exception $e) {
            sqlsrv_rollback($this->db);
            throw $e;
        }
    }

    public function actualizarEquipo($id, $datos) {
        $id = (int)$id;
        $nombre = trim($datos['nombre'] ?? '');
        $sectorId = (int)($datos['sector_id'] ?? 0);
        $subsectorId = !empty($datos['subsector_id']) ? (int)$datos['subsector_id'] : null;
        $liderLegajo = !empty($datos['lider_legajo']) ? (int)$datos['lider_legajo'] : null;
        $liderUserId = !empty($datos['lider_usuario_id']) ? (int)$datos['lider_usuario_id'] : null;
        $gerenteLegajo = !empty($datos['gerente_legajo']) ? (int)$datos['gerente_legajo'] : null;
        $gerenteUserId = !empty($datos['gerente_usuario_id']) ? (int)$datos['gerente_usuario_id'] : null;
        $tipoFlujo = trim($datos['tipo_flujo'] ?? 'CENTRAL');
        $desc = trim($datos['descripcion'] ?? '');
        $activo = isset($datos['activo']) ? (int)$datos['activo'] : 1;
        $miembros = $datos['miembros'] ?? null;

        if ($id <= 0 || empty($nombre) || $sectorId <= 0) {
            throw new Exception("Datos incompletos para actualizar el equipo.");
        }

        sqlsrv_begin_transaction($this->db);
        try {
            $sql = "UPDATE FP_EQUIPOS SET nombre = ?, sector_id = ?, subsector_id = ?, lider_legajo = ?, lider_usuario_id = ?, gerente_legajo = ?, gerente_usuario_id = ?, tipo_flujo = ?, descripcion = ?, activo = ?, updated_at = GETDATE() WHERE id = ?";
            $stmt = sqlsrv_query($this->db, $sql, [$nombre, $sectorId, $subsectorId, $liderLegajo, $liderUserId, $gerenteLegajo, $gerenteUserId, $tipoFlujo, $desc, $activo, $id]);
            if (!$stmt) {
                throw new Exception("Error al actualizar equipo: " . print_r(sqlsrv_errors(), true));
            }

            if (is_array($miembros)) {
                sqlsrv_query($this->db, "DELETE FROM FP_EQUIPO_MIEMBROS WHERE equipo_id = ?", [$id]);
                $sqlM = "INSERT INTO FP_EQUIPO_MIEMBROS (equipo_id, legajo, usuario_id, rol_en_equipo, es_critico, activo) VALUES (?, ?, ?, ?, ?, 1)";
                foreach ($miembros as $m) {
                    $leg = (int)($m['legajo'] ?? 0);
                    if ($leg <= 0) continue;
                    $uId = !empty($m['usuario_id']) ? (int)$m['usuario_id'] : null;
                    $rolEq = trim($m['rol_en_equipo'] ?? 'MIEMBRO');
                    $esCrit = !empty($m['es_critico']) ? 1 : 0;
                    sqlsrv_query($this->db, $sqlM, [$id, $leg, $uId, $rolEq, $esCrit]);
                }
            }

            sqlsrv_commit($this->db);
            return true;
        } catch (Exception $e) {
            sqlsrv_rollback($this->db);
            throw $e;
        }
    }

    public function eliminarEquipo($id) {
        $id = (int)$id;
        if ($id <= 0) return false;
        sqlsrv_begin_transaction($this->db);
        try {
            sqlsrv_query($this->db, "DELETE FROM FP_EQUIPO_MIEMBROS WHERE equipo_id = ?", [$id]);
            sqlsrv_query($this->db, "DELETE FROM FP_EQUIPOS WHERE id = ?", [$id]);
            sqlsrv_commit($this->db);
            return true;
        } catch (Exception $e) {
            sqlsrv_rollback($this->db);
            throw $e;
        }
    }

    public function buscarUsuariosParaEquipo($q = '', $sectorId = null) {
        $sql = "SELECT u.id, u.legajo, u.username, u.nombre_completo, u.sector_id, u.subsector_id, u.rol_id,
                       s.nombre as sector_nombre, sub.nombre as subsector_nombre, r.nombre as rol_nombre
                FROM FP_SOF_USUARIOS u
                LEFT JOIN FP_SECTORES s ON s.id = u.sector_id
                LEFT JOIN FP_SUBSECTORES sub ON sub.id = u.subsector_id
                LEFT JOIN FP_ROLES_PERMISOS_MAP r ON r.id = u.rol_id
                WHERE u.activo = 1 AND u.legajo IS NOT NULL AND u.legajo > 0";
        $params = [];
        if (!empty($q)) {
            $sql .= " AND (u.nombre_completo LIKE ? OR u.username LIKE ? OR CAST(u.legajo AS VARCHAR) LIKE ?)";
            $b = "%$q%";
            $params[] = $b;
            $params[] = $b;
            $params[] = $b;
        }
        if ($sectorId) {
            $sql .= " AND u.sector_id = ?";
            $params[] = (int)$sectorId;
        }
        $sql .= " ORDER BY u.nombre_completo ASC";
        $stmt = sqlsrv_query($this->db, $sql, $params);
        $res = [];
        if ($stmt) {
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $res[] = $r;
            }
        }
        return $res;
    }

    // ==================== EXCEPCIONES DE PERMISOS POR USUARIO ====================

    public function contarExcepcionesUsuario($usuarioId) {
        $usuarioId = (int)$usuarioId;
        if ($usuarioId <= 0) return 0;
        $sql = "SELECT COUNT(*) as total
                FROM FP_USUARIO_PERMISO
                WHERE usuario_id = ?
                  AND (fecha_hasta IS NULL OR fecha_hasta >= CAST(GETDATE() AS DATE))";
        $stmt = @sqlsrv_query($this->db, $sql, [$usuarioId]);
        if ($stmt && ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC))) {
            return (int)($r['total'] ?? 0);
        }
        return 0;
    }

    public function obtenerExcepcionesUsuario($usuarioId) {
        $usuarioId = (int)$usuarioId;
        if ($usuarioId <= 0) return null;

        $sqlUser = "SELECT u.id, u.username, u.nombre_completo, u.rol_id, u.sector_id, u.subsector_id, u.activo,
                           r.nombre as rol_nombre, r.codigo as rol_codigo, r.es_admin as rol_es_admin,
                           s.nombre as sector_nombre, sub.nombre as subsector_nombre
                    FROM FP_SOF_USUARIOS u
                    LEFT JOIN FP_ROLES_PERMISOS_MAP r ON r.id = u.rol_id
                    LEFT JOIN FP_SECTORES s ON s.id = u.sector_id
                    LEFT JOIN FP_SUBSECTORES sub ON sub.id = u.subsector_id
                    WHERE u.id = ?";
        $stmtUser = sqlsrv_query($this->db, $sqlUser, [$usuarioId]);
        $usuario = $stmtUser ? sqlsrv_fetch_array($stmtUser, SQLSRV_FETCH_ASSOC) : null;
        if (!$usuario) return null;

        $rolId = (int)($usuario['rol_id'] ?? 0);
        $esAdminRol = !empty($usuario['rol_es_admin']) || $rolId === 1 || strtoupper(trim($usuario['username'] ?? '')) === 'FRANCOPERTUS';
        $usuario['es_admin_total'] = $esAdminRol;

        // Permisos heredados del rol
        $permisosRolMap = [];
        if ($rolId > 0) {
            $stmtRP = sqlsrv_query($this->db, "SELECT permiso_id FROM FP_ROL_PERMISO WHERE rol_id = ?", [$rolId]);
            if ($stmtRP) {
                while ($r = sqlsrv_fetch_array($stmtRP, SQLSRV_FETCH_ASSOC)) {
                    $permisosRolMap[(int)$r['permiso_id']] = true;
                }
            }
        }

        // Excepciones actuales del usuario (incluyendo vencidas para visibilidad y limpieza)
        $hoy = date('Y-m-d');
        $excepcionesMap = [];
        $excepcionesLista = [];
        $sqlEx = "SELECT up.id, up.usuario_id, up.permiso_id, up.tipo, up.motivo, up.fecha_hasta, up.creado_por, up.created_at,
                         p.clave, p.nombre as permiso_nombre, p.descripcion as permiso_desc,
                         m.id as modulo_id, m.codigo as modulo_codigo, m.nombre as modulo_nombre, m.icono as modulo_icono, m.color as modulo_color
                  FROM FP_USUARIO_PERMISO up
                  INNER JOIN FP_PERMISOS p ON p.id = up.permiso_id
                  INNER JOIN FP_MODULOS m ON m.id = p.modulo_id
                  WHERE up.usuario_id = ?
                  ORDER BY CASE WHEN up.fecha_hasta IS NULL OR up.fecha_hasta >= CAST(GETDATE() AS DATE) THEN 0 ELSE 1 END, up.created_at DESC";
        $stmtEx = sqlsrv_query($this->db, $sqlEx, [$usuarioId]);
        if ($stmtEx) {
            while ($r = sqlsrv_fetch_array($stmtEx, SQLSRV_FETCH_ASSOC)) {
                $fechaHastaStr = null;
                if ($r['fecha_hasta'] instanceof \DateTimeInterface) {
                    $fechaHastaStr = $r['fecha_hasta']->format('Y-m-d');
                } elseif (!empty($r['fecha_hasta'])) {
                    $fechaHastaStr = substr((string)$r['fecha_hasta'], 0, 10);
                }
                $createdStr = null;
                if ($r['created_at'] instanceof \DateTimeInterface) {
                    $createdStr = $r['created_at']->format('d/m/Y H:i');
                } elseif (!empty($r['created_at'])) {
                    $createdStr = (string)$r['created_at'];
                }

                $vencida = ($fechaHastaStr !== null && $fechaHastaStr < $hoy);
                $clave = (string)($r['clave'] ?? '');
                $categoriaPermiso = 'PERMISO';
                if (strpos($clave, 'hub.app.') === 0) $categoriaPermiso = 'HUB_APP';
                elseif (strpos($clave, 'hub.acceso.') === 0) $categoriaPermiso = 'ACCESO_RAPIDO';

                $item = [
                    'id' => (int)$r['id'],
                    'permiso_id' => (int)$r['permiso_id'],
                    'tipo' => strtoupper(trim((string)$r['tipo'])),
                    'motivo' => (string)($r['motivo'] ?? ''),
                    'fecha_hasta' => $fechaHastaStr,
                    'vencida' => $vencida,
                    'creado_por' => (string)($r['creado_por'] ?? ''),
                    'created_at' => $createdStr,
                    'clave' => $clave,
                    'permiso_nombre' => (string)($r['permiso_nombre'] ?? ''),
                    'modulo_id' => (int)$r['modulo_id'],
                    'modulo_codigo' => (string)($r['modulo_codigo'] ?? ''),
                    'modulo_nombre' => (string)($r['modulo_nombre'] ?? ''),
                    'modulo_icono' => (string)($r['modulo_icono'] ?? 'fa-cube'),
                    'modulo_color' => (string)($r['modulo_color'] ?? ''),
                    'categoria_permiso' => $categoriaPermiso,
                ];
                $excepcionesMap[(int)$r['permiso_id']] = $item;
                $excepcionesLista[] = $item;
            }
        }

        // Apps del Hub
        $appsHub = [];
        foreach ($this->listarModulosHub() as $m) {
            $pId = (int)($m['permiso_id'] ?? 0);
            if ($pId <= 0) continue;
            $appsHub[] = [
                'modulo_id' => (int)$m['id'],
                'codigo' => $m['codigo'],
                'nombre' => $m['nombre'],
                'categoria' => $m['categoria'],
                'ruta_url' => $m['ruta_url'],
                'icono' => $m['icono'] ?: 'fa-cube',
                'color' => $m['color'] ?: '',
                'permiso_id' => $pId,
                'permiso_clave' => $m['permiso_clave'],
                'heredado_rol' => $esAdminRol || isset($permisosRolMap[$pId]),
                'excepcion' => $excepcionesMap[$pId] ?? null,
            ];
        }

        // Accesos Rápidos del Hub
        $accesosRapidos = [];
        foreach ($this->listarAccesosRapidos() as $a) {
            $pId = (int)($a['permiso_id'] ?? 0);
            if ($pId <= 0) continue;
            $accesosRapidos[] = [
                'modulo_id' => (int)$a['id'],
                'codigo' => $a['codigo'],
                'nombre' => $a['nombre'],
                'ruta_url' => $a['ruta_url'],
                'icono' => $a['icono'] ?: 'fa-bolt',
                'color' => $a['color'] ?: '',
                'permiso_id' => $pId,
                'permiso_clave' => $a['permiso_clave'],
                'heredado_rol' => $esAdminRol || isset($permisosRolMap[$pId]),
                'excepcion' => $excepcionesMap[$pId] ?? null,
            ];
        }

        // Permisos granulares por módulo (NODO, Cashflow, Centralizadores, etc.)
        $modulosPermisos = [];
        $sqlModP = "SELECT m.id as modulo_id, m.codigo as modulo_codigo, m.nombre as modulo_nombre, m.icono as modulo_icono,
                           p.id as permiso_id, p.clave, p.nombre as permiso_nombre, p.descripcion
                    FROM FP_MODULOS m
                    INNER JOIN FP_PERMISOS p ON p.modulo_id = m.id
                    WHERE m.activo = 1
                      AND p.clave NOT LIKE 'hub.app.%'
                      AND p.clave NOT LIKE 'hub.acceso.%'
                    ORDER BY m.orden ASC, m.nombre ASC, p.id ASC";
        $stmtModP = sqlsrv_query($this->db, $sqlModP);
        if ($stmtModP) {
            $agrupado = [];
            while ($rp = sqlsrv_fetch_array($stmtModP, SQLSRV_FETCH_ASSOC)) {
                $mId = (int)$rp['modulo_id'];
                if (!isset($agrupado[$mId])) {
                    $agrupado[$mId] = [
                        'modulo_id' => $mId,
                        'codigo' => $rp['modulo_codigo'],
                        'nombre' => $rp['modulo_nombre'],
                        'icono' => $rp['modulo_icono'] ?: 'fa-cube',
                        'permisos' => [],
                    ];
                }
                $desc = (string)($rp['descripcion'] ?? '');
                $seccion = 'General';
                $descLimpia = $desc;
                if (preg_match('/^\[(.*?)\]\s*(.*)$/', $desc, $matches)) {
                    $seccion = trim($matches[1]);
                    $descLimpia = trim($matches[2]);
                }
                $pId = (int)$rp['permiso_id'];
                $agrupado[$mId]['permisos'][] = [
                    'permiso_id' => $pId,
                    'clave' => $rp['clave'],
                    'nombre' => $rp['permiso_nombre'],
                    'seccion' => $seccion,
                    'descripcion' => $descLimpia,
                    'heredado_rol' => $esAdminRol || isset($permisosRolMap[$pId]),
                    'excepcion' => $excepcionesMap[$pId] ?? null,
                ];
            }
            $modulosPermisos = array_values($agrupado);
        }

        $cantActivas = 0;
        foreach ($excepcionesLista as $ex) {
            if (!$ex['vencida']) $cantActivas++;
        }

        return [
            'usuario' => $usuario,
            'cant_activas' => $cantActivas,
            'excepciones' => $excepcionesLista,
            'apps_hub' => $appsHub,
            'accesos_rapidos' => $accesosRapidos,
            'modulos_permisos' => $modulosPermisos,
        ];
    }

    public function guardarExcepcionUsuario($usuarioId, $permisoId, $tipo = 'ALLOW', $motivo = '', $fechaHasta = null, $creadoPor = '') {
        $usuarioId = (int)$usuarioId;
        $permisoId = (int)$permisoId;
        $tipo = strtoupper(trim((string)$tipo));
        $motivo = trim((string)$motivo);
        $creadoPor = trim((string)$creadoPor);
        $fechaHasta = trim((string)($fechaHasta ?? ''));

        if ($usuarioId <= 0 || $permisoId <= 0) {
            throw new Exception("Usuario o permiso inválido.");
        }
        if (!in_array($tipo, ['ALLOW', 'DENY'], true)) {
            throw new Exception("Tipo de excepción inválido (debe ser ALLOW o DENY).");
        }
        if ($fechaHasta !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHasta)) {
                throw new Exception("Formato de fecha de vencimiento inválido (YYYY-MM-DD).");
            }
        } else {
            $fechaHasta = null;
        }
        if (mb_strlen($motivo) > 250) {
            $motivo = mb_substr($motivo, 0, 250);
        }
        $motivoVal = ($motivo !== '') ? $motivo : null;
        $creadoVal = ($creadoPor !== '') ? $creadoPor : null;

        $sql = "IF EXISTS (SELECT 1 FROM FP_USUARIO_PERMISO WHERE usuario_id = ? AND permiso_id = ?)
                BEGIN
                    UPDATE FP_USUARIO_PERMISO
                    SET tipo = ?, motivo = ?, fecha_hasta = ?, creado_por = ?, updated_at = GETDATE()
                    WHERE usuario_id = ? AND permiso_id = ?
                END
                ELSE
                BEGIN
                    INSERT INTO FP_USUARIO_PERMISO (usuario_id, permiso_id, tipo, motivo, fecha_hasta, creado_por, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, GETDATE())
                END";
        $params = [
            $usuarioId, $permisoId,
            $tipo, $motivoVal, $fechaHasta, $creadoVal, $usuarioId, $permisoId,
            $usuarioId, $permisoId, $tipo, $motivoVal, $fechaHasta, $creadoVal
        ];
        $stmt = sqlsrv_query($this->db, $sql, $params);
        if ($stmt === false) {
            $errs = sqlsrv_errors();
            $msg = is_array($errs) && isset($errs[0]['message']) ? $errs[0]['message'] : 'Error SQL';
            throw new Exception("Error al guardar excepción de usuario: " . $msg);
        }
        return $this->contarExcepcionesUsuario($usuarioId);
    }

    public function eliminarExcepcionUsuario($usuarioId, $permisoId) {
        $usuarioId = (int)$usuarioId;
        $permisoId = (int)$permisoId;
        if ($usuarioId <= 0 || $permisoId <= 0) {
            throw new Exception("Usuario o permiso inválido.");
        }
        $stmt = sqlsrv_query($this->db, "DELETE FROM FP_USUARIO_PERMISO WHERE usuario_id = ? AND permiso_id = ?", [$usuarioId, $permisoId]);
        if ($stmt === false) {
            $errs = sqlsrv_errors();
            $msg = is_array($errs) && isset($errs[0]['message']) ? $errs[0]['message'] : 'Error SQL';
            throw new Exception("Error al eliminar excepción de usuario: " . $msg);
        }
        return $this->contarExcepcionesUsuario($usuarioId);
    }
}

