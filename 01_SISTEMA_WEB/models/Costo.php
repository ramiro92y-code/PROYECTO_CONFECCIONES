<?php
// models/Costo.php
require_once __DIR__ . '/../config/Database.php';

class Costo {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    // Listar todas las hojas de costos liquidadas
    public function listar() {
        $sql = "SELECT 
                    cp.id,
                    cp.orden_id,
                    op.numero_orden,
                    p.nombre AS prenda_nombre,
                    p.talla,
                    p.color,
                    op.cantidad_a_producir AS cantidad,
                    cp.total_mpd,
                    cp.total_mod,
                    cp.total_cif,
                    cp.costo_total_fabricacion,
                    cp.costo_unitario,
                    cp.margen_utilidad_pct,
                    cp.precio_venta_calculado,
                    DATE_FORMAT(cp.fecha_calculo, '%d/%m/%Y %H:%i') AS fecha_calculo
                FROM costos_produccion cp
                JOIN ordenes_produccion op ON cp.orden_id = op.id
                JOIN productos p ON op.producto_id = p.id
                ORDER BY cp.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Obtener los costos reales acumulados desde insumos (MPD), mano de obra (MOD) y CIF
    public function calcularCostosRealesOrden($orden_id) {
        $orden_id = (int)$orden_id;

        // 1. MPD (Materia Prima Directa)
        $sqlMpd = "SELECT COALESCE(SUM(subtotal), 0) FROM detalle_orden_mp WHERE orden_id = :id";
        $stmtMpd = $this->db->prepare($sqlMpd);
        $stmtMpd->execute([':id' => $orden_id]);
        $total_mpd = (float)$stmtMpd->fetchColumn();

        // 2. MOD (Mano de Obra Directa)
        $sqlMod = "SELECT COALESCE(SUM(costo_aplicado), 0) FROM registro_mano_obra WHERE orden_id = :id";
        $stmtMod = $this->db->prepare($sqlMod);
        $stmtMod->execute([':id' => $orden_id]);
        $total_mod = (float)$stmtMod->fetchColumn();

        // 3. CIF (Costos Indirectos de Fabricación)
        $sqlCif = "SELECT COALESCE(SUM(monto), 0) FROM costos_indirectos WHERE orden_id = :id";
        $stmtCif = $this->db->prepare($sqlCif);
        $stmtCif->execute([':id' => $orden_id]);
        $total_cif = (float)$stmtCif->fetchColumn();

        // 4. Datos de la orden
        $sqlOrd = "SELECT op.id, op.numero_orden, op.cantidad_a_producir, p.nombre AS prenda_nombre, p.talla, p.color 
                   FROM ordenes_produccion op 
                   JOIN productos p ON op.producto_id = p.id 
                   WHERE op.id = :id";
        $stmtOrd = $this->db->prepare($sqlOrd);
        $stmtOrd->execute([':id' => $orden_id]);
        $orden = $stmtOrd->fetch(PDO::FETCH_ASSOC);

        $cant = !empty($orden['cantidad_a_producir']) ? (int)$orden['cantidad_a_producir'] : 1;
        $costoTotal = $total_mpd + $total_mod + $total_cif;
        $costoUnit = round($costoTotal / $cant, 2);

        return [
            'orden'                  => $orden,
            'total_mpd'              => $total_mpd,
            'total_mod'              => $total_mod,
            'total_cif'              => $total_cif,
            'costo_total_fabricacion'=> $costoTotal,
            'costo_unitario'         => $costoUnit
        ];
    }

    // Guardar o actualizar la liquidación de costos de la orden
    public function registrarOActualizar($datos) {
        $orden_id   = (int)$datos['orden_id'];
        $total_mpd  = (float)($datos['total_mpd'] ?? 0);
        $total_mod  = (float)($datos['total_mod'] ?? 0);
        $total_cif  = (float)($datos['total_cif'] ?? 0);
        $margen     = (float)($datos['margen_utilidad_pct'] ?? 30.00);

        $this->db->beginTransaction();
        try {
            // Bloquea la orden y rechaza liquidaciones sobre órdenes canceladas.
            $this->bloquearOrdenParaCostos($orden_id, 'liquidar o editar la hoja de costos');

            $sql = "INSERT INTO costos_produccion 
                    (orden_id, total_mpd, total_mod, total_cif, margen_utilidad_pct) 
                    VALUES (:orden_id, :total_mpd, :total_mod, :total_cif, :margen)
                    ON DUPLICATE KEY UPDATE 
                        total_mpd = VALUES(total_mpd),
                        total_mod = VALUES(total_mod),
                        total_cif = VALUES(total_cif),
                        margen_utilidad_pct = VALUES(margen_utilidad_pct),
                        fecha_calculo = NOW()";

            $stmt = $this->db->prepare($sql);
            $ok = $stmt->execute([
                ':orden_id'   => $orden_id,
                ':total_mpd'  => $total_mpd,
                ':total_mod'  => $total_mod,
                ':total_cif'  => $total_cif,
                ':margen'     => $margen
            ]);

            $this->db->commit();
            return $ok;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    
    // COSTOS INDIRECTOS DE FABRICACIÓN (CIF)
    
    public function listarCIF($orden_id) {
        $sql = "SELECT id, orden_id, concepto, monto 
                FROM costos_indirectos 
                WHERE orden_id = :orden_id 
                ORDER BY id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':orden_id' => (int)$orden_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function agregarCIF($orden_id, $concepto, $monto) {
        $orden_id = (int)$orden_id;
        $this->db->beginTransaction();
        try {
            // Bloquea la orden y rechaza CIF sobre órdenes canceladas.
            $this->bloquearOrdenParaCostos($orden_id, 'registrar costos indirectos');

            $sql = "INSERT INTO costos_indirectos (orden_id, concepto, monto) 
                    VALUES (:orden_id, :concepto, :monto)";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':orden_id' => $orden_id,
                ':concepto' => trim($concepto),
                ':monto'    => (float)$monto
            ]);

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function eliminarCIF($id) {
        $id = (int)$id;
        $this->db->beginTransaction();
        try {
            $stmtGet = $this->db->prepare(
                "SELECT id, orden_id FROM costos_indirectos WHERE id = :id"
            );
            $stmtGet->execute([':id' => $id]);
            $cif = $stmtGet->fetch(PDO::FETCH_ASSOC);

            if (!$cif) {
                throw new InvalidArgumentException("Costo indirecto no encontrado.");
            }

            // Bloquea la orden y rechaza el retiro si ya fue cancelada.
            $this->bloquearOrdenParaCostos((int)$cif['orden_id'], 'quitar costos indirectos');

            $sql = "DELETE FROM costos_indirectos WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id' => $id]);
            if ($stmt->rowCount() !== 1) {
                throw new InvalidArgumentException("Costo indirecto no encontrado.");
            }

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    
    // FICHA DE COSTOS COMPLETA (HOJA DE COSTOS POR ORDEN)
    
    public function obtenerFichaCompleta($orden_id) {
        $orden_id = (int)$orden_id;

        // Cabecera
        $sqlCab = "SELECT cp.*, op.numero_orden, op.cantidad_a_producir, op.fecha_inicio, op.fecha_entrega_estimada, op.estado,
                          p.codigo AS codigo_prenda, p.nombre AS prenda_nombre, p.talla, p.color
                   FROM costos_produccion cp
                   JOIN ordenes_produccion op ON cp.orden_id = op.id
                   JOIN productos p ON op.producto_id = p.id
                   WHERE cp.orden_id = :orden_id";
        $stmtCab = $this->db->prepare($sqlCab);
        $stmtCab->execute([':orden_id' => $orden_id]);
        $cabecera = $stmtCab->fetch(PDO::FETCH_ASSOC);

        if (!$cabecera) {
            // Si no está liquidada aún, obtener datos de la orden
            $sqlOrd = "SELECT op.id AS orden_id, op.numero_orden, op.cantidad_a_producir, op.fecha_inicio, op.fecha_entrega_estimada, op.estado,
                              p.codigo AS codigo_prenda, p.nombre AS prenda_nombre, p.talla, p.color
                       FROM ordenes_produccion op
                       JOIN productos p ON op.producto_id = p.id
                       WHERE op.id = :orden_id";
            $stmtOrd = $this->db->prepare($sqlOrd);
            $stmtOrd->execute([':orden_id' => $orden_id]);
            $cabecera = $stmtOrd->fetch(PDO::FETCH_ASSOC);
        }

        // Insumos MPD
        $sqlMpd = "SELECT d.*, mp.codigo AS codigo_mp, mp.nombre AS nombre_mp, u.nombre AS unidad
                   FROM detalle_orden_mp d
                   JOIN materia_prima mp ON d.materia_prima_id = mp.id
                   LEFT JOIN unidades_medida u ON mp.unidad_medida_id = u.id
                   WHERE d.orden_id = :orden_id";
        $stmtMpd = $this->db->prepare($sqlMpd);
        $stmtMpd->execute([':orden_id' => $orden_id]);
        $insumosMpd = $stmtMpd->fetchAll(PDO::FETCH_ASSOC);

        // Mano de Obra MOD
        $sqlMod = "SELECT mo.*, CONCAT(e.nombres, ' ', e.apellidos) AS operario_nombre, e.cargo, e.tipo_pago
                   FROM registro_mano_obra mo
                   JOIN empleados e ON mo.empleado_id = e.id
                   WHERE mo.orden_id = :orden_id";
        $stmtMod = $this->db->prepare($sqlMod);
        $stmtMod->execute([':orden_id' => $orden_id]);
        $manoObraMod = $stmtMod->fetchAll(PDO::FETCH_ASSOC);

        // Costos Indirectos CIF
        $cifItems = $this->listarCIF($orden_id);

        return [
            'cabecera'   => $cabecera,
            'insumos_mpd'=> $insumosMpd,
            'mano_obra'  => $manoObraMod,
            'cif_items'  => $cifItems
        ];
    }

    public function eliminar($id) {
        $id = (int)$id;
        $this->db->beginTransaction();
        try {
            $stmtGet = $this->db->prepare(
                "SELECT id, orden_id FROM costos_produccion WHERE id = :id"
            );
            $stmtGet->execute([':id' => $id]);
            $hoja = $stmtGet->fetch(PDO::FETCH_ASSOC);

            if (!$hoja) {
                throw new InvalidArgumentException("Hoja de costos no encontrada.");
            }

            // Bloquea la orden y rechaza el borrado si ya fue cancelada.
            $this->bloquearOrdenParaCostos((int)$hoja['orden_id'], 'eliminar la hoja de costos');

            $sql = "DELETE FROM costos_produccion WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id' => $id]);
            if ($stmt->rowCount() !== 1) {
                throw new InvalidArgumentException("Hoja de costos no encontrada.");
            }

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Bloquea la orden y rechaza operaciones de costos sobre órdenes canceladas.
     * Debe invocarse dentro de una transacción abierta.
     */
    private function bloquearOrdenParaCostos($orden_id, $operacion) {
        $stmt = $this->db->prepare(
            "SELECT id, numero_orden, estado
             FROM ordenes_produccion
             WHERE id = :id
             FOR UPDATE"
        );
        $stmt->execute([':id' => (int)$orden_id]);
        $orden = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$orden) {
            throw new InvalidArgumentException("La orden de producción no existe.");
        }

        if ((string)$orden['estado'] === 'cancelado') {
            throw new InvalidArgumentException(
                "La orden #{$orden['numero_orden']} está cancelada; no se pueden {$operacion}."
            );
        }

        return $orden;
    }
}
