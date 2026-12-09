// js/produccion.js - Control Integral de Órdenes de Producción, Insumos (MPD) y Mano de Obra (MOD)

const API_URL = "../controllers/ProduccionController.php";
const API_PRODUCTOS = "../controllers/ProductoController.php";
const API_MATERIA = "../controllers/MateriaprimaController.php";
const API_EMPLEADOS = "../controllers/EmpleadoController.php";

// Elementos del DOM Principal
const tablaBody = document.getElementById("tablaBody");
const mensajeVacio = document.getElementById("mensajeVacio");
const buscarOrden = document.getElementById("buscarOrden");
const btnNuevo = document.getElementById("btnNuevo");
const btnCancelar = document.getElementById("btnCancelar");
const modalOverlay = document.getElementById("modalOverlay");
const modalTitulo = document.getElementById("modalTitulo");
const produccionForm = document.getElementById("produccionForm");
const formError = document.getElementById("formError");
const selectProducto = document.getElementById("producto_id");
const avisoOrdenCancelada = document.getElementById("avisoOrdenCancelada");

// Elementos del Modal de Insumos (MPD)
const modalInsumosOverlay = document.getElementById("modalInsumosOverlay");
const btnCerrarModalInsumos = document.getElementById("btnCerrarModalInsumos");
const tituloModalInsumos = document.getElementById("tituloModalInsumos");
const subtituloModalInsumos = document.getElementById("subtituloModalInsumos");
const tablaInsumosBody = document.getElementById("tablaInsumosBody");
const mensajeInsumosVacio = document.getElementById("mensajeInsumosVacio");
const totalMpdConsumido = document.getElementById("totalMpdConsumido");
const formAgregarInsumo = document.getElementById("formAgregarInsumo");
const selectMateriaPrimaInsumo = document.getElementById("selectMateriaPrimaInsumo");
const stockInsumoHint = document.getElementById("stockInsumoHint");
const inputCantidadInsumo = document.getElementById("inputCantidadInsumo");
const inputCostoUnitInsumo = document.getElementById("inputCostoUnitInsumo");
const errorInsumoForm = document.getElementById("errorInsumoForm");

// Elementos del Modal de Mano de Obra (MOD)
const modalManoObraOverlay = document.getElementById("modalManoObraOverlay");
const btnCerrarModalMO = document.getElementById("btnCerrarModalMO");
const tituloModalMO = document.getElementById("tituloModalMO");
const subtituloModalMO = document.getElementById("subtituloModalMO");
const tablaManoObraBody = document.getElementById("tablaManoObraBody");
const mensajeMOVacio = document.getElementById("mensajeMOVacio");
const totalModConsumido = document.getElementById("totalModConsumido");
const formAgregarMO = document.getElementById("formAgregarMO");
const selectEmpleadoMO = document.getElementById("selectEmpleadoMO");
const empleadoTarifaHint = document.getElementById("empleadoTarifaHint");
const inputOperacionMO = document.getElementById("inputOperacionMO");
const inputHorasMO = document.getElementById("inputHorasMO");
const inputPiezasMO = document.getElementById("inputPiezasMO");
const inputCostoMO = document.getElementById("inputCostoMO");
const errorMOForm = document.getElementById("errorMOForm");

let listaOrdenes = [];
let listaMateriasPrimas = [];
let listaEmpleados = [];
let ordenActivaParaInsumos = null;
let ordenActivaParaMO = null;

// Inicialización
document.addEventListener("DOMContentLoaded", () => {
    cargarCatalogoPrendas();
    cargarCatalogoMaterias();
    cargarCatalogoEmpleados();
    cargarOrdenes();

    if (btnNuevo) btnNuevo.addEventListener("click", abrirNuevo);
    if (btnCancelar) btnCancelar.addEventListener("click", cerrarModal);
    if (buscarOrden) buscarOrden.addEventListener("input", renderizarTabla);

    // Cerrar modales con clic afuera
    modalOverlay.addEventListener("click", (e) => { if (e.target === modalOverlay) cerrarModal(); });
    modalInsumosOverlay.addEventListener("click", (e) => { if (e.target === modalInsumosOverlay) cerrarModalInsumos(); });
    modalManoObraOverlay.addEventListener("click", (e) => { if (e.target === modalManoObraOverlay) cerrarModalMO(); });

    btnCerrarModalInsumos.addEventListener("click", cerrarModalInsumos);
    btnCerrarModalMO.addEventListener("click", cerrarModalMO);
});


// 1. CARGA DE CATÁLOGOS AUXILIARES

async function cargarCatalogoPrendas() {
    if (!selectProducto) return;
    try {
        const res = await fetch(`${API_PRODUCTOS}?action=listar`);
        const data = await res.json();
        const prendas = Array.isArray(data) ? data : (data.data || []);
        selectProducto.innerHTML = '<option value="">Seleccionar prenda...</option>';
        prendas.forEach(p => {
            selectProducto.innerHTML += `<option value="${Number(p.id)}">[${escapeHtml(p.codigo)}] ${escapeHtml(p.nombre)} (Talla: ${escapeHtml(p.talla)} - ${escapeHtml(p.color)})</option>`;
        });
    } catch (e) {
        console.warn("Error al cargar prendas:", e);
    }
}

async function cargarCatalogoMaterias() {
    try {
        const res = await fetch(`${API_MATERIA}?action=listar`);
        const data = await res.json();
        listaMateriasPrimas = Array.isArray(data) ? data : (data.data || []);
        
        selectMateriaPrimaInsumo.innerHTML = '<option value="">Seleccionar insumo / tela...</option>';
        listaMateriasPrimas.forEach(mp => {
            const opt = document.createElement("option");
            opt.value = mp.id;
            opt.textContent = `[${mp.codigo}] ${mp.nombre} (Stock: ${parseFloat(mp.stock).toFixed(2)} ${mp.unidad})`;
            opt.dataset.stock = mp.stock;
            opt.dataset.precio = mp.precio;
            opt.dataset.unidad = mp.unidad;
            opt.dataset.nombre = mp.nombre;
            selectMateriaPrimaInsumo.appendChild(opt);
        });
    } catch (e) {
        console.warn("Error al cargar materias primas:", e);
    }
}

async function cargarCatalogoEmpleados() {
    try {
        const res = await fetch(`${API_EMPLEADOS}?action=listar`);
        const data = await res.json();
        listaEmpleados = Array.isArray(data) ? data : (data.data || []);

        selectEmpleadoMO.innerHTML = '<option value="">Seleccionar operario...</option>';
        listaEmpleados.forEach(emp => {
            const opt = document.createElement("option");
            opt.value = emp.id;
            const tarifa = parseFloat(emp.costo_base_hora || 0).toFixed(2);
            opt.textContent = `${emp.nombres} ${emp.apellidos} - ${emp.cargo} (${emp.tipo_pago}: Bs. ${tarifa})`;
            opt.dataset.tipo_pago = emp.tipo_pago;
            opt.dataset.tarifa = tarifa;
            selectEmpleadoMO.appendChild(opt);
        });
    } catch (e) {
        console.warn("Error al cargar empleados:", e);
    }
}


// 2. GESTIÓN DE CABECERA DE ÓRDENES

async function cargarOrdenes() {
    try {
        const res = await fetch(`${API_URL}?action=listar`);
        const resJson = await res.json();
        const data = resJson.data || resJson;
        listaOrdenes = Array.isArray(data) ? data : [];
        renderizarTabla();
    } catch (err) {
        console.error("Error al cargar órdenes:", err);
        listaOrdenes = [];
        renderizarTabla();
    }
}

function formatearEstado(estado) {
    const nombres = {
        'pendiente': 'Pendiente',
        'en_corte': 'En Corte',
        'en_costura': 'En Costura',
        'en_acabados': 'En Acabados',
        'terminado': 'Terminado',
        'cancelado': 'Cancelado'
    };
    return nombres[estado] || estado;
}

function renderizarTabla() {
    const texto = buscarOrden ? buscarOrden.value.trim().toLowerCase() : "";
    tablaBody.innerHTML = "";

    const filtrados = listaOrdenes.filter(o => 
        String(o.numero_orden || "").toLowerCase().includes(texto) ||
        String(o.prenda_nombre || "").toLowerCase().includes(texto) ||
        String(o.estado || "").toLowerCase().includes(texto)
    );

    if (filtrados.length === 0) {
        mensajeVacio.style.display = "block";
        return;
    }
    mensajeVacio.style.display = "none";

    filtrados.forEach(o => {
        const fila = document.createElement("tr");

        const insumosCount = parseInt(o.total_insumos_asignados || 0);
        const insumosBs = parseFloat(o.costo_mpd_acumulado || 0).toFixed(2);
        const moCount = parseInt(o.total_operarios_registrados || 0);
        const moBs = parseFloat(o.costo_mod_acumulado || 0).toFixed(2);

        fila.innerHTML = `
            <td>#${Number(o.id)}</td>
            <td><strong style="color: #1e293b;">${escapeHtml(o.numero_orden)}</strong></td>
            <td><strong>${escapeHtml(o.prenda_nombre)}</strong></td>
            <td><span class="badge">${escapeHtml(o.talla)}</span> <small style="color: #64748b;">${escapeHtml(o.color)}</small></td>
            <td><strong style="color: #2563eb;">${escapeHtml(o.cantidad)} und.</strong></td>
            <td>
                <button class="btn" onclick="abrirModalInsumos(${Number(o.id)})" style="padding: 3px 8px; font-size: 11px; background-color: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; border-radius: 4px; cursor: pointer;">
                    🧵 ${insumosCount} insumos <br><strong>Bs. ${insumosBs}</strong>
                </button>
            </td>
            <td>
                <button class="btn" onclick="abrirModalMO(${Number(o.id)})" style="padding: 3px 8px; font-size: 11px; background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; border-radius: 4px; cursor: pointer;">
                    👥 ${moCount} operarios <br><strong>Bs. ${moBs}</strong>
                </button>
            </td>
            <td><span class="badge badge-estado-${escapeHtml(o.estado)}">${escapeHtml(formatearEstado(o.estado))}</span></td>
            <td><small style="color: #475569;">${escapeHtml(o.responsable || 'Admin')}</small></td>
            <td class="actions-cell">
                <button class="btn btn-edit" onclick="abrirEditar(${Number(o.id)})" title="Editar datos de orden">Editar</button>
                <button class="btn btn-danger" onclick="eliminarOrden(${Number(o.id)})" title="Eliminar orden">Eliminar</button>
            </td>
        `;
        tablaBody.appendChild(fila);
    });
}

function abrirNuevo() {
    modalTitulo.textContent = "Nueva Orden de Producción";
    produccionForm.reset();
    document.getElementById("ordenId").value = "";
    document.getElementById("fecha_inicio").value = new Date().toISOString().split("T")[0];
    formError.textContent = "";
    aplicarBloqueoPorEstado("");
    modalOverlay.style.display = "flex";
}

// En una orden cancelada el formulario solo deja editar observaciones.
function aplicarBloqueoPorEstado(estado) {
    const cancelada = estado === "cancelado";
    ["numero_orden", "producto_id", "cantidad", "estado", "fecha_inicio", "fecha_entrega"].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.disabled = cancelada;
    });
    if (avisoOrdenCancelada) {
        avisoOrdenCancelada.style.display = cancelada ? "block" : "none";
    }
}

function abrirEditar(id) {
    const orden = listaOrdenes.find(o => o.id == id);
    if (!orden) return;

    modalTitulo.textContent = `Editar Orden #${orden.numero_orden}`;
    document.getElementById("ordenId").value = orden.id;
    document.getElementById("numero_orden").value = orden.numero_orden;
    document.getElementById("producto_id").value = orden.producto_id;
    document.getElementById("cantidad").value = orden.cantidad;
    document.getElementById("estado").value = orden.estado;
    document.getElementById("fecha_inicio").value = orden.fecha_inicio || '';
    document.getElementById("fecha_entrega").value = orden.fecha_entrega_estimada || '';
    document.getElementById("observaciones").value = orden.observaciones || '';
    formError.textContent = "";
    aplicarBloqueoPorEstado(orden.estado);
    modalOverlay.style.display = "flex";
}

function cerrarModal() {
    modalOverlay.style.display = "none";
    aplicarBloqueoPorEstado("");
}

produccionForm.addEventListener("submit", async function(ev) {
    ev.preventDefault();
    formError.textContent = "";

    const payload = {
        id: document.getElementById("ordenId").value,
        numero_orden: document.getElementById("numero_orden").value.trim().toUpperCase(),
        producto_id: document.getElementById("producto_id").value,
        cantidad: Number(document.getElementById("cantidad").value),
        estado: document.getElementById("estado").value,
        fecha_inicio: document.getElementById("fecha_inicio").value,
        fecha_entrega: document.getElementById("fecha_entrega").value,
        observaciones: document.getElementById("observaciones").value.trim()
    };

    const original = payload.id !== "" ? listaOrdenes.find(o => Number(o.id) === Number(payload.id)) : null;

    // Si la orden ya está cancelada, el payload se reconstruye con los valores
    // originales: el servidor solo aceptará el cambio de observaciones.
    if (original && original.estado === "cancelado") {
        payload.numero_orden = original.numero_orden;
        payload.producto_id = String(original.producto_id);
        payload.cantidad = Number(original.cantidad);
        payload.estado = "cancelado";
        payload.fecha_inicio = original.fecha_inicio || "";
        payload.fecha_entrega = original.fecha_entrega_estimada || "";
    }

    if (payload.estado === "cancelado" && original && original.estado !== "cancelado") {
        const ok = confirm(
            `Al cancelar la Orden ${original.numero_orden} se devolverán al almacén los insumos consumidos y se conservará el historial de la orden. ¿Desea continuar?`
        );
        if (!ok) return;
    }

    try {
        const res = await fetchConCsrf(API_URL, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload)
        });

        const data = await res.json();
        if (res.ok && data.exito) {
            cerrarModal();
            await cargarOrdenes();
        } else {
            formError.textContent = data.error || "Ocurrió un error al guardar la orden.";
        }
    } catch (e) {
        formError.textContent = "Error de conexión con el servidor.";
    }
});

async function eliminarOrden(id) {
    const orden = listaOrdenes.find(item => Number(item.id) === Number(id));
    const numero = orden ? orden.numero_orden : "seleccionada";

    const tieneHistorial = !!orden && (
        parseInt(orden.total_insumos_asignados || 0) > 0 ||
        parseInt(orden.total_operarios_registrados || 0) > 0 ||
        parseInt(orden.total_cif_registrados || 0) > 0 ||
        parseInt(orden.total_hojas_costos || 0) > 0
    );

    if (tieneHistorial) {
        alert(
            `La Orden ${numero} tiene insumos, mano de obra o costos registrados y no puede eliminarse.\n\n` +
            `Use "Editar" y cambie el estado a "Cancelado": se devolverán los insumos al almacén y se conservará el historial.`
        );
        return;
    }

    if (!confirm(`¿Está seguro de eliminar la Orden ${numero}? Esta acción solo se permite si la orden no tiene historial asociado.`)) return;

    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar&id=${id}`, { method: "POST" });
        const data = await res.json();
        if (res.ok && data.exito) {
            await cargarOrdenes();
        } else {
            alert(data.error || "No se pudo eliminar la orden.");
        }
    } catch (e) {
        alert("Error de red al intentar eliminar la orden.");
    }
}


// 3. GESTIÓN DEL MODAL DE INSUMOS (MPD)

window.abrirModalInsumos = async function(ordenId) {
    const orden = listaOrdenes.find(o => o.id == ordenId);
    if (!orden) return;
    ordenActivaParaInsumos = orden;

    tituloModalInsumos.textContent = `🧵 Insumos y Materia Prima Directa (MPD) - Orden #${orden.numero_orden}`;
    subtituloModalInsumos.textContent = `Prenda: ${orden.prenda_nombre} (${orden.talla} - ${orden.color}) | Lote a Confeccionar: ${orden.cantidad} prendas`;
    
    formAgregarInsumo.reset();
    stockInsumoHint.textContent = "";
    errorInsumoForm.style.display = "none";

    const canceladaInsumos = orden.estado === "cancelado";
    Array.from(formAgregarInsumo.elements).forEach((el) => { el.disabled = canceladaInsumos; });
    if (canceladaInsumos) {
        errorInsumoForm.textContent = "La orden está cancelada: no se pueden agregar ni quitar insumos.";
        errorInsumoForm.style.display = "block";
    }

    await cargarTablaInsumos(ordenId);
    modalInsumosOverlay.style.display = "flex";
};

function cerrarModalInsumos() {
    modalInsumosOverlay.style.display = "none";
    ordenActivaParaInsumos = null;
    Array.from(formAgregarInsumo.elements).forEach((el) => { el.disabled = false; });
    errorInsumoForm.style.display = "none";
    cargarOrdenes(); // refrescar conteos en tabla principal
}

async function cargarTablaInsumos(ordenId) {
    tablaInsumosBody.innerHTML = '<tr><td colspan="8" style="text-align: center;">Cargando insumos...</td></tr>';
    const cancelada = !!(ordenActivaParaInsumos && ordenActivaParaInsumos.estado === "cancelado");
    try {
        const res = await fetch(`${API_URL}?action=insumos&orden_id=${ordenId}`);
        const resJson = await res.json();
        const insumos = resJson.data || [];

        tablaInsumosBody.innerHTML = "";
        if (insumos.length === 0) {
            mensajeInsumosVacio.style.display = "block";
            totalMpdConsumido.textContent = "0.00 Bs.";
            return;
        }

        mensajeInsumosVacio.style.display = "none";
        let sumaTotal = 0;

        insumos.forEach(item => {
            const sub = parseFloat(item.subtotal || 0);
            sumaTotal += sub;
            const tr = document.createElement("tr");
            tr.innerHTML = `
                <td><code>${escapeHtml(item.codigo_mp)}</code></td>
                <td><strong>${escapeHtml(item.nombre_mp)}</strong></td>
                <td><small style="color: #64748b;">${escapeHtml(item.categoria || '-')}</small></td>
                <td style="text-align: right; font-weight: bold;">${parseFloat(item.cantidad_usada).toFixed(2)}</td>
                <td>${escapeHtml(item.unidad)}</td>
                <td style="text-align: right;">${parseFloat(item.costo_unitario_aplicado).toFixed(2)} Bs.</td>
                <td style="text-align: right; font-weight: bold; color: #059669;">${sub.toFixed(2)} Bs.</td>
                <td style="text-align: center;">
                    ${cancelada
                        ? '<span style="color:#94a3b8;font-size:11px;">Orden cancelada</span>'
                        : `<button type="button" class="btn btn-danger" style="padding: 2px 6px; font-size: 11px;" onclick="eliminarInsumo(${Number(item.id)})">Quitar</button>`}
                </td>
            `;
            tablaInsumosBody.appendChild(tr);
        });

        totalMpdConsumido.textContent = sumaTotal.toFixed(2) + " Bs.";
    } catch (e) {
        tablaInsumosBody.innerHTML = '<tr><td colspan="8" style="text-align: center; color: red;">Error al cargar insumos.</td></tr>';
    }
}

// Al seleccionar insumo en el selector rápido
selectMateriaPrimaInsumo.addEventListener("change", () => {
    const opt = selectMateriaPrimaInsumo.selectedOptions[0];
    if (opt && opt.value) {
        const stock = parseFloat(opt.dataset.stock || 0).toFixed(2);
        const precio = parseFloat(opt.dataset.precio || 0).toFixed(2);
        const unidad = opt.dataset.unidad || "";
        stockInsumoHint.textContent = `Stock disponible: ${stock} ${unidad}`;
        inputCostoUnitInsumo.value = precio;
    } else {
        stockInsumoHint.textContent = "";
        inputCostoUnitInsumo.value = "";
    }
});

formAgregarInsumo.addEventListener("submit", async (e) => {
    e.preventDefault();
    errorInsumoForm.style.display = "none";

    if (!ordenActivaParaInsumos) return;

    const mpId = selectMateriaPrimaInsumo.value;
    const cant = parseFloat(inputCantidadInsumo.value);
    const costo = parseFloat(inputCostoUnitInsumo.value) || 0;

    if (!mpId || !cant || cant <= 0) {
        mostrarErrorInsumo("Seleccione una materia prima y una cantidad válida mayor a 0.");
        return;
    }

    const payload = {
        orden_id: ordenActivaParaInsumos.id,
        materia_prima_id: parseInt(mpId),
        cantidad_usada: cant,
        costo_unitario: costo
    };

    try {
        const res = await fetchConCsrf(`${API_URL}?action=agregar_insumo`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (data.exito) {
            formAgregarInsumo.reset();
            stockInsumoHint.textContent = "";
            await cargarCatalogoMaterias(); // refrescar stock en selector
            await cargarTablaInsumos(ordenActivaParaInsumos.id);
        } else {
            mostrarErrorInsumo(data.error || "No se pudo asignar el insumo.");
        }
    } catch (err) {
        mostrarErrorInsumo("Error de conexión al asignar insumo.");
    }
});

function mostrarErrorInsumo(msg) {
    errorInsumoForm.textContent = msg;
    errorInsumoForm.style.display = "block";
}

window.eliminarInsumo = async function(detalleId) {
    if (!confirm("¿Desea retirar este insumo de la orden? El stock será reintegrado automáticamente en almacén.")) return;
    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar_insumo`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ detalle_id: detalleId })
        });
        const data = await res.json();
        if (data.exito) {
            await cargarCatalogoMaterias();
            if (ordenActivaParaInsumos) {
                await cargarTablaInsumos(ordenActivaParaInsumos.id);
            }
        } else {
            alert(data.error || "No se pudo retirar el insumo.");
        }
    } catch (e) {
        alert("Error de red al retirar insumo.");
    }
};


// 4. GESTIÓN DEL MODAL DE MANO DE OBRA (MOD)

window.abrirModalMO = async function(ordenId) {
    const orden = listaOrdenes.find(o => o.id == ordenId);
    if (!orden) return;
    ordenActivaParaMO = orden;

    tituloModalMO.textContent = `👥 Mano de Obra Directa (MOD) - Orden #${orden.numero_orden}`;
    subtituloModalMO.textContent = `Prenda: ${orden.prenda_nombre} | Lote: ${orden.cantidad} prendas`;

    formAgregarMO.reset();
    empleadoTarifaHint.textContent = "";
    errorMOForm.style.display = "none";

    const canceladaMO = orden.estado === "cancelado";
    Array.from(formAgregarMO.elements).forEach((el) => { el.disabled = canceladaMO; });
    if (canceladaMO) {
        errorMOForm.textContent = "La orden está cancelada: no se puede agregar ni quitar mano de obra.";
        errorMOForm.style.display = "block";
    }

    await cargarTablaMO(ordenId);
    modalManoObraOverlay.style.display = "flex";
};

function cerrarModalMO() {
    modalManoObraOverlay.style.display = "none";
    ordenActivaParaMO = null;
    Array.from(formAgregarMO.elements).forEach((el) => { el.disabled = false; });
    errorMOForm.style.display = "none";
    cargarOrdenes();
}

async function cargarTablaMO(ordenId) {
    tablaManoObraBody.innerHTML = '<tr><td colspan="8" style="text-align: center;">Cargando mano de obra...</td></tr>';
    const cancelada = !!(ordenActivaParaMO && ordenActivaParaMO.estado === "cancelado");
    try {
        const res = await fetch(`${API_URL}?action=mano_obra&orden_id=${ordenId}`);
        const resJson = await res.json();
        const manoObra = resJson.data || [];

        tablaManoObraBody.innerHTML = "";
        if (manoObra.length === 0) {
            mensajeMOVacio.style.display = "block";
            totalModConsumido.textContent = "0.00 Bs.";
            return;
        }

        mensajeMOVacio.style.display = "none";
        let sumaTotal = 0;

        manoObra.forEach(item => {
            const costo = parseFloat(item.costo_aplicado || 0);
            sumaTotal += costo;
            const cantDesc = item.tipo_pago === 'por_hora' 
                ? `${parseFloat(item.horas_trabajadas).toFixed(1)} hrs` 
                : `${item.piezas_completadas} pzas`;

            const tr = document.createElement("tr");
            tr.innerHTML = `
                <td><strong>${escapeHtml(item.operario_nombre)}</strong></td>
                <td><small style="color: #64748b;">${escapeHtml(item.cargo)}</small></td>
                <td>${escapeHtml(item.operacion_realizada)}</td>
                <td><span class="badge">${escapeHtml(item.tipo_pago)}</span></td>
                <td style="text-align: right; font-weight: bold;">${escapeHtml(cantDesc)}</td>
                <td style="text-align: right; font-weight: bold; color: #2563eb;">${costo.toFixed(2)} Bs.</td>
                <td><small style="color: #64748b;">${escapeHtml(item.fecha_registro)}</small></td>
                <td style="text-align: center;">
                    ${cancelada
                        ? '<span style="color:#94a3b8;font-size:11px;">Orden cancelada</span>'
                        : `<button type="button" class="btn btn-danger" style="padding: 2px 6px; font-size: 11px;" onclick="eliminarMO(${Number(item.id)})">Quitar</button>`}
                </td>
            `;
            tablaManoObraBody.appendChild(tr);
        });

        totalModConsumido.textContent = sumaTotal.toFixed(2) + " Bs.";
    } catch (e) {
        tablaManoObraBody.innerHTML = '<tr><td colspan="8" style="text-align: center; color: red;">Error al cargar mano de obra.</td></tr>';
    }
}

// Cálculo automático de costo de mano de obra
selectEmpleadoMO.addEventListener("change", calcularCostoMO);
inputHorasMO.addEventListener("input", calcularCostoMO);
inputPiezasMO.addEventListener("input", calcularCostoMO);

function calcularCostoMO() {
    const opt = selectEmpleadoMO.selectedOptions[0];
    if (!opt || !opt.value) {
        empleadoTarifaHint.textContent = "";
        return;
    }
    const tipo = opt.dataset.tipo_pago;
    const tarifa = parseFloat(opt.dataset.tarifa || 0);
    empleadoTarifaHint.textContent = `Modalidad: ${tipo} (Tarifa: Bs. ${tarifa})`;

    const horas = parseFloat(inputHorasMO.value) || 0;
    const piezas = parseInt(inputPiezasMO.value) || 0;

    let calculado = 0;
    if (tipo === 'por_hora') {
        calculado = horas * tarifa;
    } else {
        calculado = piezas * tarifa;
    }
    inputCostoMO.value = calculado.toFixed(2);
}

formAgregarMO.addEventListener("submit", async (e) => {
    e.preventDefault();
    errorMOForm.style.display = "none";

    if (!ordenActivaParaMO) return;

    const empId = selectEmpleadoMO.value;
    const operacion = inputOperacionMO.value.trim();
    const horas = parseFloat(inputHorasMO.value) || 0;
    const piezas = parseInt(inputPiezasMO.value) || 0;
    const costo = parseFloat(inputCostoMO.value) || 0;

    if (!empId || !operacion || costo <= 0) {
        mostrarErrorMO("Seleccione operario, indique la operación y un costo válido.");
        return;
    }

    const payload = {
        orden_id: ordenActivaParaMO.id,
        empleado_id: parseInt(empId),
        operacion_realizada: operacion,
        horas_trabajadas: horas,
        piezas_completadas: piezas,
        costo_aplicado: costo
    };

    try {
        const res = await fetchConCsrf(`${API_URL}?action=agregar_mano_obra`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (data.exito) {
            formAgregarMO.reset();
            empleadoTarifaHint.textContent = "";
            await cargarTablaMO(ordenActivaParaMO.id);
        } else {
            mostrarErrorMO(data.error || "No se pudo registrar la mano de obra.");
        }
    } catch (err) {
        mostrarErrorMO("Error de conexión al registrar mano de obra.");
    }
});

function mostrarErrorMO(msg) {
    errorMOForm.textContent = msg;
    errorMOForm.style.display = "block";
}

window.eliminarMO = async function(moId) {
    if (!confirm("¿Desea eliminar este registro de mano de obra?")) return;
    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar_mano_obra`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ mo_id: moId })
        });
        const data = await res.json();
        if (data.exito) {
            if (ordenActivaParaMO) {
                await cargarTablaMO(ordenActivaParaMO.id);
            }
        } else {
            alert(data.error || "No se pudo eliminar el registro.");
        }
    } catch (e) {
        alert("Error de red al eliminar mano de obra.");
    }
};
