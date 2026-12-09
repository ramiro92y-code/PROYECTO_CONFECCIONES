<?php
// models/Produccion.php
require_once __DIR__ . '/../config/Database.php';

class Produccion {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    
    // 1. CABECERA DE ÓRDENES DE PRODUCCIÓN
    
    public function listar() {
        $sql = "SELECT 
                    op.id,
                    op.numero_orden,
                    op.producto_id,
                    p.nombre AS prenda_nombre,
                    p.talla,
                    p.color,
                    op.cantidad_a_producir AS cantidad,
                    op.fecha_inicio,
                    op.fecha_entrega_estimada,
                    op.estado,
                    op.observaciones,
                    u.nombre_completo AS responsable,
                    -- Subconsultas para conteos rápidos
                    (SELECT COUNT(*) FROM detalle_orden_mp WHERE orden_id = op.id) AS total_insumos_asignados,
                    (SELECT COALESCE(SUM(subtotal), 0) FROM detalle_orden_mp WHERE orden_id = op.id) AS costo_mpd_acumulado,
                    (SELECT COUNT(*) FROM registro_mano_obra WHERE orden_id = op.id) AS total_operarios_registrados,
                    (SELECT COALESCE(SUM(costo_aplicado), 0) FROM registro_mano_obra WHERE orden_id = op.id) AS costo_mod_acumulado,
                    (SELECT COUNT(*) FROM costos_indirectos WHERE orden_id = op.id) AS total_cif_registrados,
                    (SELECT COUNT(*) FROM costos_produccion WHERE orden_id = op.id) AS total_hojas_costos
                FROM ordenes_produccion op
                JOIN productos p ON op.producto_id = p.id
                JOIN usuarios u ON op.usuario_id = u.id
                ORDER BY op.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPorId($id) {
        $sql = "SELECT 
                    op.*,
                    p.nombre AS prenda_nombre,
                    p.talla,
                    p.color,
                    p.codigo AS codigo_prenda,
                    u.nombre_completo AS responsable
                FROM ordenes_produccion op
                JOIN productos p ON op.producto_id = p.id
                JOIN usuarios u ON op.usuario_id = u.id
                WHERE op.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function existeNumeroOrden($numero, $idExcluir = null) {
        $sql = "SELECT id FROM ordenes_produccion WHERE numero_orden = :num";
        if ($idExcluir) {
            $sql .= " AND id != :id";
        }
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':num', trim($numero));
        if ($idExcluir) {
            $stmt->bindValue(':id', $idExcluir, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetch() !== false;
    }

    public function crear($datos) {
        $sql = "INSERT INTO ordenes_produccion 
                (numero_orden, producto_id, usuario_id, cantidad_a_producir, fecha_inicio, fecha_entrega_estimada, estado, observaciones) 
                VALUES (:numero_orden, :producto_id, :usuario_id, :cantidad, :fecha_inicio, :fecha_entrega, :estado, :observaciones)";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':numero_orden'   => strtoupper(trim($datos['numero_orden'])),
            ':producto_id'    => (int)$datos['producto_id'],
            ':usuario_id'     => !empty($datos['usuario_id']) ? (int)$datos['usuario_id'] : 1,
            ':cantidad'       => (int)$datos['cantidad'],
            ':fecha_inicio'   => !empty($datos['fecha_inicio']) ? $datos['fecha_inicio'] : date('Y-m-d'),
            ':fecha_entrega'  => !empty($datos['fecha_entrega']) ? $datos['fecha_entrega'] : null,
            ':estado'         => $datos['estado'] ?? 'pendiente',
            ':observaciones'  => trim($datos['observaciones'] ?? '')
        ]);
        return $this->db->lastInsertId();
    }

    public function actualizar($id, $datos) {
        $id = (int)$id;
        $nuevoEstado = (string)($datos['estado'] ?? '');
        $usuarioId = !empty($datos['usuario_id']) ? (int)$datos['usuario_id'] : 1;

        $this->db->beginTransaction();
        try {
            // Bloqueo pesimista: serializa cancelaciones y ediciones concurrentes.
            $stmtLock = $this->db->prepare(
                "SELECT id, numero_orden, producto_id, cantidad_a_producir,
                        fecha_inicio, fecha_entrega_estimada, estado, observaciones
                 FROM ordenes_produccion
                 WHERE id = :id
                 FOR UPDATE"
            );
            $stmtLock->execute([':id' => $id]);
            $ordenActual = $stmtLock->fetch(PDO::FETCH_ASSOC);

            if (!$ordenActual) {
                throw new InvalidArgumentException("La orden de producción no existe.");
            }

            $estadoActual = (string)$ordenActual['estado'];

            // Una orden terminada es terminal: no admite más ediciones ni consumos.
            if ($estadoActual === 'terminado') {
                throw new InvalidArgumentException(
                    "La orden está terminada y no puede modificarse. Registre una nueva orden."
                );
            }

            // fecha_inicio es inmutable: solo se rechaza si el cliente envía
            // explícitamente un valor distinto al registrado.
            if (!empty($datos['fecha_inicio'])
                && (string)$datos['fecha_inicio'] !== (string)$ordenActual['fecha_inicio']) {
                throw new InvalidArgumentException(
                    "La fecha de inicio no se puede modificar."
                );
            }

            // producto_id y cantidad_a_producir solo se editan si la orden aún
            // no tiene consumos ni costos asociados.
            $cambiaProducto = (int)$datos['producto_id'] !== (int)$ordenActual['producto_id'];
            $cambiaCantidad = (int)$datos['cantidad'] !== (int)$ordenActual['cantidad_a_producir'];
            if ($cambiaProducto || $cambiaCantidad) {
                foreach (['detalle_orden_mp', 'registro_mano_obra', 'costos_indirectos', 'costos_produccion'] as $tabla) {
                    $stmtHist = $this->db->prepare(
                        "SELECT 1 FROM {$tabla} WHERE orden_id = :id LIMIT 1"
                    );
                    $stmtHist->execute([':id' => $id]);
                    if ($stmtHist->fetchColumn() !== false) {
                        throw new InvalidArgumentException(
                            "No se puede cambiar la prenda ni la cantidad: la orden ya tiene "
                            . "insumos, mano de obra o costos registrados."
                        );
                    }
                }
            }

            // Una orden cancelada es terminal para los datos operativos.
            // Solo se permite actualizar observaciones; nunca se reactiva ni
            // vuelve a devolver materiales.
            if ($estadoActual === 'cancelado') {
                $estadoSolicitado = $nuevoEstado !== '' ? $nuevoEstado : 'cancelado';
                if ($estadoSolicitado !== 'cancelado') {
                    throw new InvalidArgumentException(
                        "La orden está cancelada y no puede reactivarse. Registre una nueva orden."
                    );
                }

                $this->validarDatosOperativosSinCambios($ordenActual, $datos);

                $stmtObs = $this->db->prepare(
                    "UPDATE ordenes_produccion
                     SET observaciones = :observaciones
                     WHERE id = :id"
                );
                $stmtObs->execute([
                    ':id'            => $id,
                    ':observaciones' => trim((string)($datos['observaciones'] ?? '')),
                ]);

                $this->db->commit();
                return true;
            }

            if ($nuevoEstado === 'cancelado') {
                $this->validarTransicionCancelacion($estadoActual);
                $this->reintegrarInsumosPorCancelacion(
                    $id,
                    (string)$ordenActual['numero_orden'],
                    $usuarioId
                );
            }

            $sql = "UPDATE ordenes_produccion SET 
                        numero_orden = :numero_orden,
                        producto_id = :producto_id,
                        cantidad_a_producir = :cantidad,
                        fecha_entrega_estimada = :fecha_entrega,
                        estado = :estado,
                        observaciones = :observaciones
                    WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':id'             => $id,
                ':numero_orden'   => strtoupper(trim($datos['numero_orden'])),
                ':producto_id'    => (int)$datos['producto_id'],
                ':cantidad'       => (int)$datos['cantidad'],
                ':fecha_entrega'  => !empty($datos['fecha_entrega']) ? $datos['fecha_entrega'] : null,
                ':estado'         => $nuevoEstado !== '' ? $nuevoEstado : $estadoActual,
                ':observaciones'  => trim($datos['observaciones'] ?? '')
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

    /**
     * En una orden cancelada solo se aceptan cambios de observaciones.
     * Si el cliente intenta modificar un dato operativo, se rechaza para no
     * alterar una orden ya cerrada ni disparar devoluciones duplicadas.
     */
    private function validarDatosOperativosSinCambios($ordenActual, $datos) {
        $numeroSolicitado = strtoupper(trim((string)($datos['numero_orden'] ?? '')));
        $numeroActual = strtoupper(trim((string)$ordenActual['numero_orden']));
        if ($numeroSolicitado !== '' && $numeroSolicitado !== $numeroActual) {
            throw new InvalidArgumentException(
                "La orden está cancelada: solo se pueden editar las observaciones."
            );
        }

        $productoSolicitado = isset($datos['producto_id']) ? (int)$datos['producto_id'] : 0;
        if ($productoSolicitado > 0 && $productoSolicitado !== (int)$ordenActual['producto_id']) {
            throw new InvalidArgumentException(
                "La orden está cancelada: no se puede cambiar la prenda."
            );
        }

        $cantidadSolicitada = isset($datos['cantidad']) ? (int)$datos['cantidad'] : 0;
        if ($cantidadSolicitada > 0 && $cantidadSolicitada !== (int)$ordenActual['cantidad_a_producir']) {
            throw new InvalidArgumentException(
                "La orden está cancelada: no se puede cambiar la cantidad."
            );
        }

        $fechaSolicitada = !empty($datos['fecha_entrega']) ? (string)$datos['fecha_entrega'] : '';
        $fechaActual = !empty($ordenActual['fecha_entrega_estimada'])
            ? (string)$ordenActual['fecha_entrega_estimada']
            : '';
        if ($fechaSolicitada !== $fechaActual) {
            throw new InvalidArgumentException(
                "La orden está cancelada: no se puede cambiar la fecha de entrega."
            );
        }
    }

    /**
     * Bloquea la orden y rechaza operaciones sobre órdenes canceladas.
     * Debe invocarse dentro de una transacción abierta.
     */
    private function bloquearOrdenParaOperacion($ordenId, $operacion) {
        $stmt = $this->db->prepare(
            "SELECT id, numero_orden, estado
             FROM ordenes_produccion
             WHERE id = :id
             FOR UPDATE"
        );
        $stmt->execute([':id' => (int)$ordenId]);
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

    /**
     * Estados desde los que se permite cancelar una orden.
     * "terminado" y "cancelado" quedan fuera por regla de negocio.
     */
    private function validarTransicionCancelacion($estadoActual) {
        if ($estadoActual === 'terminado') {
            throw new InvalidArgumentException(
                "Una orden terminada no puede cancelarse. Solo se cancelan órdenes en proceso."
            );
        }

        $cancelables = ['pendiente', 'en_corte', 'en_costura', 'en_acabados'];
        if (!in_array($estadoActual, $cancelables, true)) {
            throw new InvalidArgumentException(
                "La orden no puede cancelarse desde el estado '$estadoActual'."
            );
        }
    }

    /**
     * Devuelve al Kardex exactamente lo consumido por la orden.
     * Debe ejecutarse dentro de la transacción abierta por actualizar().
     * No actualiza stock_actual: el trigger lo hace a partir del movimiento 'devolucion'.
     */
    private function reintegrarInsumosPorCancelacion($ordenId, $numeroOrden, $usuarioId) {
        $stmt = $this->db->prepare(
            "SELECT materia_prima_id, cantidad_usada, costo_unitario_aplicado
             FROM detalle_orden_mp
             WHERE orden_id = :id
             ORDER BY id ASC"
        );
        $stmt->execute([':id' => (int)$ordenId]);
        $detalles = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$detalles) {
            return 0;
        }

        // Misma conexión PDO (singleton) => el INSERT participa de la transacción en curso.
        require_once __DIR__ . '/Kardex.php';
        $kardex = new Kardex();

        foreach ($detalles as $detalle) {
            $kardex->registrar([
                'materia_prima_id' => (int)$detalle['materia_prima_id'],
                'tipo_movimiento'  => 'devolucion',
                'cantidad'         => (float)$detalle['cantidad_usada'],
                'costo_unitario'   => (float)$detalle['costo_unitario_aplicado'],
                'usuario_id'       => (int)$usuarioId,
                'motivo'           => "Reintegro por cancelación de OP #{$numeroOrden}",
            ]);
        }

        return count($detalles);
    }

    public function eliminar($id) {
        $id = (int)$id;
        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare(
                "SELECT id, numero_orden FROM ordenes_produccion WHERE id = :id FOR UPDATE"
            );
            $stmtLock->execute([':id' => $id]);
            $ordenActual = $stmtLock->fetch(PDO::FETCH_ASSOC);
            if (!$ordenActual) {
                $this->db->rollBack();
                return false;
            }

            // Historial asociado: impide el borrado físico y sus CASCADE.
            $tablasHistorial = [
                'detalle_orden_mp',
                'registro_mano_obra',
                'costos_indirectos',
                'costos_produccion',
            ];
            foreach ($tablasHistorial as $tabla) {
                $stmt = $this->db->prepare(
                    "SELECT 1 FROM {$tabla} WHERE orden_id = :id LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                if ($stmt->fetchColumn() !== false) {
                    throw new InvalidArgumentException(
                        "No se puede eliminar la orden porque tiene historial asociado "
                        . "(insumos, mano de obra, costos o movimientos de Kardex). "
                        . "Utilice la opción Cancelar: devuelve los insumos al almacén y conserva el historial."
                    );
                }
            }

            // Los movimientos de Kardex no tienen FK a la orden: se vinculan por el
            // número en el motivo. Se usan dos patrones para no confundir prefijos
            // (p. ej. OP #ORD-1 con OP #ORD-10).
            $stmtMov = $this->db->prepare(
                "SELECT 1 FROM movimientos_inventario
                 WHERE motivo LIKE CONCAT('%OP #', :numero_espacio, ' %')
                    OR motivo LIKE CONCAT('%OP #', :numero_fin)
                 LIMIT 1"
            );
            $stmtMov->execute([
                ':numero_espacio' => (string)$ordenActual['numero_orden'],
                ':numero_fin'     => (string)$ordenActual['numero_orden'],
            ]);
            if ($stmtMov->fetchColumn() !== false) {
                throw new InvalidArgumentException(
                    "No se puede eliminar la orden porque tiene movimientos de Kardex asociados. "
                    . "Utilice la opción Cancelar para conservar el historial."
                );
            }

            $stmtDel = $this->db->prepare("DELETE FROM ordenes_produccion WHERE id = :id");
            $stmtDel->execute([':id' => $id]);

            $this->db->commit();
            return $stmtDel->rowCount() === 1;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    
    // 2. DETALLE DE INSUMOS (MPD - Materia Prima Directa)
    
    public function listarInsumos($orden_id) {
        $sql = "SELECT 
                    d.id,
                    d.orden_id,
                    d.materia_prima_id,
                    mp.codigo AS codigo_mp,
                    mp.nombre AS nombre_mp,
                    c.nombre AS categoria,
                    u.nombre AS unidad,
                    d.cantidad_usada,
                    d.costo_unitario_aplicado,
                    d.subtotal,
                    mp.stock_actual
                FROM detalle_orden_mp d
                JOIN materia_prima mp ON d.materia_prima_id = mp.id
                LEFT JOIN categorias_mp c ON mp.categoria_id = c.id
                LEFT JOIN unidades_medida u ON mp.unidad_medida_id = u.id
                WHERE d.orden_id = :orden_id
                ORDER BY d.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':orden_id' => (int)$orden_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function agregarInsumo($datos) {
        $orden_id = (int)$datos['orden_id'];
        $materia_prima_id = (int)$datos['materia_prima_id'];
        $cantidad_usada = (float)$datos['cantidad_usada'];
        $costo_unitario = (float)($datos['costo_unitario'] ?? 0);
        $usuario_id = !empty($datos['usuario_id']) ? (int)$datos['usuario_id'] : 1;

        if ($cantidad_usada <= 0) {
            throw new InvalidArgumentException("La cantidad de insumo debe ser mayor a 0.");
        }

        // Obtener datos de la orden y materia prima
        $orden = $this->obtenerPorId($orden_id);
        if (!$orden) {
            throw new Exception("La orden de producción no existe.");
        }

        // Iniciar transacción para registrar consumo y movimiento en Kardex
        $this->db->beginTransaction();
        try {
            // Rechaza altas sobre órdenes canceladas y serializa con la cancelación.
            $ordenBloqueada = $this->bloquearOrdenParaOperacion($orden_id, 'agregar insumos');

            // Bloqueo pesimista del insumo: valida stock y evita carreras con el Kardex.
            $stmtMP = $this->db->prepare(
                "SELECT nombre, stock_actual, precio_unitario
                 FROM materia_prima
                 WHERE id = :id
                 FOR UPDATE"
            );
            $stmtMP->execute([':id' => $materia_prima_id]);
            $mp = $stmtMP->fetch(PDO::FETCH_ASSOC);
            if (!$mp) {
                throw new InvalidArgumentException("Materia prima no encontrada.");
            }

            if ($costo_unitario <= 0) {
                $costo_unitario = (float)$mp['precio_unitario'];
            }

            $stockActual = (float)$mp['stock_actual'];
            if ($stockActual < $cantidad_usada) {
                throw new InvalidArgumentException(
                    "Stock insuficiente para '{$mp['nombre']}'. Disponible: {$stockActual}, Requerido: {$cantidad_usada}"
                );
            }

            // 1. Insertar detalle de insumo
            $sqlDetalle = "INSERT INTO detalle_orden_mp 
                           (orden_id, materia_prima_id, cantidad_usada, costo_unitario_aplicado) 
                           VALUES (:orden_id, :mp_id, :cant, :costo)";
            $stmtDet = $this->db->prepare($sqlDetalle);
            $stmtDet->execute([
                ':orden_id' => $orden_id,
                ':mp_id'    => $materia_prima_id,
                ':cant'     => $cantidad_usada,
                ':costo'    => $costo_unitario
            ]);
            $detalleId = $this->db->lastInsertId();

            // 2. Registrar salida en Kardex (el trigger actualizará el stock_actual)
            $motivoKardex = "Consumo OP #{$ordenBloqueada['numero_orden']} ({$orden['prenda_nombre']})";
            $sqlKardex = "INSERT INTO movimientos_inventario 
                          (materia_prima_id, usuario_id, tipo_movimiento, cantidad, costo_unitario, motivo, fecha_movimiento)
                          VALUES (:mp_id, :usr_id, 'salida_produccion', :cant, :costo, :motivo, NOW())";
            $stmtKardex = $this->db->prepare($sqlKardex);
            $stmtKardex->execute([
                ':mp_id'  => $materia_prima_id,
                ':usr_id' => $usuario_id,
                ':cant'   => $cantidad_usada,
                ':costo'  => $costo_unitario,
                ':motivo' => $motivoKardex
            ]);

            $this->db->commit();
            return $detalleId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function eliminarInsumo($detalle_id, $usuario_id = 1) {
        $detalle_id = (int)$detalle_id;
        $this->db->beginTransaction();
        try {
            // Obtener el detalle antes de borrar para reintegrar al inventario
            $stmtGet = $this->db->prepare("SELECT d.*, op.numero_orden, op.id AS orden_id
                                           FROM detalle_orden_mp d 
                                           JOIN ordenes_produccion op ON d.orden_id = op.id 
                                           WHERE d.id = :id");
            $stmtGet->execute([':id' => $detalle_id]);
            $det = $stmtGet->fetch(PDO::FETCH_ASSOC);

            if (!$det) {
                throw new InvalidArgumentException("Detalle de insumo no encontrado.");
            }

            // Bloquea la orden y rechaza el retiro si ya fue cancelada.
            $this->bloquearOrdenParaOperacion((int)$det['orden_id'], 'quitar insumos');

            // 1. Eliminar de detalle_orden_mp
            $stmtDel = $this->db->prepare("DELETE FROM detalle_orden_mp WHERE id = :id");
            $stmtDel->execute([':id' => $detalle_id]);
            if ($stmtDel->rowCount() !== 1) {
                throw new InvalidArgumentException("Detalle de insumo no encontrado.");
            }

            // 2. Reintegrar stock registrando devolución en Kardex
            $motivoDevolucion = "Reintegro / Cancelación en OP #{$det['numero_orden']}";
            $sqlKardex = "INSERT INTO movimientos_inventario 
                          (materia_prima_id, usuario_id, tipo_movimiento, cantidad, costo_unitario, motivo, fecha_movimiento)
                          VALUES (:mp_id, :usr_id, 'devolucion', :cant, :costo, :motivo, NOW())";
            $stmtKardex = $this->db->prepare($sqlKardex);
            $stmtKardex->execute([
                ':mp_id'  => $det['materia_prima_id'],
                ':usr_id' => (int)$usuario_id,
                ':cant'   => $det['cantidad_usada'],
                ':costo'  => $det['costo_unitario_aplicado'],
                ':motivo' => $motivoDevolucion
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

    
    // 3. REGISTRO DE MANO DE OBRA (MOD - Mano de Obra Directa)
    
    public function listarManoObra($orden_id) {
        $sql = "SELECT 
                    mo.id,
                    mo.orden_id,
                    mo.empleado_id,
                    CONCAT(e.nombres, ' ', e.apellidos) AS operario_nombre,
                    e.cargo,
                    e.tipo_pago,
                    e.costo_base_hora,
                    mo.operacion_realizada,
                    mo.horas_trabajadas,
                    mo.piezas_completadas,
                    mo.costo_aplicado,
                    mo.fecha_registro
                FROM registro_mano_obra mo
                JOIN empleados e ON mo.empleado_id = e.id
                WHERE mo.orden_id = :orden_id
                ORDER BY mo.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':orden_id' => (int)$orden_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function agregarManoObra($datos) {
        $orden_id            = (int)$datos['orden_id'];
        $empleado_id         = (int)$datos['empleado_id'];
        $operacion           = trim($datos['operacion_realizada']);
        $horas               = (float)($datos['horas_trabajadas'] ?? 0);
        $piezas              = (int)($datos['piezas_completadas'] ?? 0);
        $costo_aplicado      = (float)($datos['costo_aplicado'] ?? 0);
        $fecha               = !empty($datos['fecha_registro']) ? $datos['fecha_registro'] : date('Y-m-d');

        if (empty($operacion)) {
            throw new InvalidArgumentException("La operación o actividad realizada es requerida.");
        }

        // Obtener datos del empleado para cálculo si costo_aplicado es 0
        if ($costo_aplicado <= 0) {
            $stmtEmp = $this->db->prepare("SELECT tipo_pago, costo_base_hora FROM empleados WHERE id = :id");
            $stmtEmp->execute([':id' => $empleado_id]);
            $emp = $stmtEmp->fetch(PDO::FETCH_ASSOC);

            if (!$emp) {
                throw new Exception("Empleado no encontrado.");
            }

            if ($emp['tipo_pago'] === 'por_hora') {
                $costo_aplicado = round($horas * (float)$emp['costo_base_hora'], 2);
            } else { // destajo o fijo
                $costo_aplicado = round($piezas * (float)$emp['costo_base_hora'], 2);
            }
        }

        $this->db->beginTransaction();
        try {
            // Rechaza altas sobre órdenes canceladas y serializa con la cancelación.
            $this->bloquearOrdenParaOperacion($orden_id, 'registrar mano de obra');

            $sql = "INSERT INTO registro_mano_obra 
                    (orden_id, empleado_id, operacion_realizada, horas_trabajadas, piezas_completadas, costo_aplicado, fecha_registro) 
                    VALUES (:orden_id, :empleado_id, :operacion, :horas, :piezas, :costo, :fecha)";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':orden_id'     => $orden_id,
                ':empleado_id'  => $empleado_id,
                ':operacion'    => $operacion,
                ':horas'        => $horas,
                ':piezas'       => $piezas,
                ':costo'        => $costo_aplicado,
                ':fecha'        => $fecha
            ]);

            $idInsertado = $this->db->lastInsertId();
            $this->db->commit();
            return $idInsertado;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function eliminarManoObra($mo_id) {
        $mo_id = (int)$mo_id;
        $this->db->beginTransaction();
        try {
            $stmtGet = $this->db->prepare(
                "SELECT mo.id, mo.orden_id
                 FROM registro_mano_obra mo
                 WHERE mo.id = :id"
            );
            $stmtGet->execute([':id' => $mo_id]);
            $mo = $stmtGet->fetch(PDO::FETCH_ASSOC);

            if (!$mo) {
                throw new InvalidArgumentException("Registro de mano de obra no encontrado.");
            }

            // Bloquea la orden y rechaza el retiro si ya fue cancelada.
            $this->bloquearOrdenParaOperacion((int)$mo['orden_id'], 'quitar mano de obra');

            $sql = "DELETE FROM registro_mano_obra WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id' => $mo_id]);
            if ($stmt->rowCount() !== 1) {
                throw new InvalidArgumentException("Registro de mano de obra no encontrado.");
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
}
