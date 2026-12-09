// js/costos.js - Automatización y Liquidación de Costos de Confección (MPD + MOD + CIF)

const API_URL = "../controllers/CostoController.php";
const API_ORDENES = "../controllers/ProduccionController.php";

// Elementos del DOM Principal
const tablaBody = document.getElementById("tablaBody");
const mensajeVacio = document.getElementById("mensajeVacio");
const contadorCostos = document.getElementById("contadorCostos");
const buscarCosto = document.getElementById("buscarCosto");
const btnNuevo = document.getElementById("btnNuevo");
const btnCancelar = document.getElementById("btnCancelar");

// KPIs
const kpiTotalFabricacion = document.getElementById("kpiTotalFabricacion");
const kpiTotalMpd = document.getElementById("kpiTotalMpd");
const kpiTotalMod = document.getElementById("kpiTotalMod");
const kpiTotalCif = document.getElementById("kpiTotalCif");

// Modal Liquidación
const modalOverlay = document.getElementById("modalOverlay");
const modalTitulo = document.getElementById("modalTitulo");
const costosForm = document.getElementById("costosForm");
const formError = document.getElementById("formError");
const selectOrden = document.getElementById("orden_id");
const boxCalculoAuto = document.getElementById("boxCalculoAuto");
const detalleCalculoAuto = document.getElementById("detalleCalculoAuto");
const inputTotalMpd = document.getElementById("total_mpd");
const inputTotalMod = document.getElementById("total_mod");
const inputTotalCif = document.getElementById("total_cif");
const inputMargen = document.getElementById("margen_utilidad_pct");
const btnGestionarCif = document.getElementById("btnGestionarCif");

// Previews
const previewCostoTotal = document.getElementById("previewCostoTotal");
const previewCostoUnitario = document.getElementById("previewCostoUnitario");
const previewPrecioVenta = document.getElementById("previewPrecioVenta");

// Modal CIF
const modalCifOverlay = document.getElementById("modalCifOverlay");
const btnCerrarModalCif = document.getElementById("btnCerrarModalCif");
const tablaCifBody = document.getElementById("tablaCifBody");
const mensajeCifVacio = document.getElementById("mensajeCifVacio");
const formAgregarCif = document.getElementById("formAgregarCif");
const inputConceptoCif = document.getElementById("inputConceptoCif");
const inputMontoCif = document.getElementById("inputMontoCif");

// Modal Ficha Completa
const modalFichaOverlay = document.getElementById("modalFichaOverlay");
const btnCerrarFicha = document.getElementById("btnCerrarFicha");
const btnImprimirFicha = document.getElementById("btnImprimirFicha");
const btnImprimirCostos = document.getElementById("btnImprimirCostos");
const fichaTitulo = document.getElementById("fichaTitulo");
const fichaSubtitulo = document.getElementById("fichaSubtitulo");
const fichaContenido = document.getElementById("fichaContenido");

let listaCostos = [];
let listaOrdenes = [];
let cantidadOrdenSeleccionada = 1;

document.addEventListener("DOMContentLoaded", () => {
    cargarOrdenesSelect();
    cargarCostos();

    if (btnNuevo) btnNuevo.addEventListener("click", abrirNuevo);
    if (btnCancelar) btnCancelar.addEventListener("click", cerrarModal);
    if (buscarCosto) buscarCosto.addEventListener("input", renderizarTabla);

    // Eventos de recálculo en vivo en el modal
    selectOrden.addEventListener("change", alSeleccionarOrden);
    inputTotalMpd.addEventListener("input", recalcularPreviews);
    inputTotalMod.addEventListener("input", recalcularPreviews);
    inputTotalCif.addEventListener("input", recalcularPreviews);
    inputMargen.addEventListener("input", recalcularPreviews);

    // CIF
    btnGestionarCif.addEventListener("click", abrirModalCif);
    btnCerrarModalCif.addEventListener("click", () => { modalCifOverlay.style.display = "none"; });
    formAgregarCif.addEventListener("submit", agregarCifItem);

    // Ficha
    btnCerrarFicha.addEventListener("click", () => { modalFichaOverlay.style.display = "none"; });
    if (btnImprimirFicha) btnImprimirFicha.addEventListener("click", window.imprimirFichaCostos);
    if (btnImprimirCostos) btnImprimirCostos.addEventListener("click", window.imprimirListadoCostos);

    // Clic fuera para cerrar modales
    modalOverlay.addEventListener("click", (e) => { if (e.target === modalOverlay) cerrarModal(); });
    modalCifOverlay.addEventListener("click", (e) => { if (e.target === modalCifOverlay) modalCifOverlay.style.display = "none"; });
    modalFichaOverlay.addEventListener("click", (e) => { if (e.target === modalFichaOverlay) modalFichaOverlay.style.display = "none"; });
});


// 1. CARGA DE DATOS PRINCIPALES Y KPIS

async function cargarOrdenesSelect() {
    try {
        const res = await fetch(`${API_ORDENES}?action=listar`);
        const resJson = await res.json();
        listaOrdenes = resJson.data || resJson || [];

        selectOrden.innerHTML = '<option value="">Seleccionar orden de producción...</option>';
        listaOrdenes.forEach(o => {
            selectOrden.innerHTML += `<option value="${Number(o.id)}">[${escapeHtml(o.numero_orden)}] ${escapeHtml(o.prenda_nombre)} - ${escapeHtml(o.cantidad)} prendas (${escapeHtml(o.estado)})</option>`;
        });
    } catch (e) {
        console.warn("Error al cargar selector de órdenes:", e);
    }
}

async function cargarCostos() {
    try {
        const res = await fetch(`${API_URL}?action=listar`);
        const resJson = await res.json();
        listaCostos = resJson.data || [];
        actualizarKpis();
        renderizarTabla();
    } catch (err) {
        console.error("Error al cargar costos:", err);
        listaCostos = [];
        renderizarTabla();
    }
}

function actualizarKpis() {
    let totFabricacion = 0;
    let totMpd = 0;
    let totMod = 0;
    let totCif = 0;

    listaCostos.forEach(c => {
        totFabricacion += parseFloat(c.costo_total_fabricacion || 0);
        totMpd += parseFloat(c.total_mpd || 0);
        totMod += parseFloat(c.total_mod || 0);
        totCif += parseFloat(c.total_cif || 0);
    });

    kpiTotalFabricacion.textContent = totFabricacion.toFixed(2) + " Bs.";
    kpiTotalMpd.textContent = totMpd.toFixed(2) + " Bs.";
    kpiTotalMod.textContent = totMod.toFixed(2) + " Bs.";
    kpiTotalCif.textContent = totCif.toFixed(2) + " Bs.";
}

function renderizarTabla() {
    const texto = buscarCosto ? buscarCosto.value.trim().toLowerCase() : "";
    tablaBody.innerHTML = "";

    const filtrados = listaCostos.filter(c => 
        String(c.numero_orden || "").toLowerCase().includes(texto) ||
        String(c.prenda_nombre || "").toLowerCase().includes(texto)
    );

    if (filtrados.length === 0) {
        mensajeVacio.style.display = "block";
        contadorCostos.textContent = "0 liquidaciones mostradas";
        return;
    }
    mensajeVacio.style.display = "none";
    contadorCostos.textContent = `${filtrados.length} de ${listaCostos.length} órdenes liquidadas`;

    filtrados.forEach(c => {
        const fila = document.createElement("tr");
        fila.innerHTML = `
            <td>#${Number(c.id)}</td>
            <td><strong style="color: #1e293b;">${escapeHtml(c.numero_orden)}</strong></td>
            <td><strong>${escapeHtml(c.prenda_nombre)}</strong> <br><small style="color: #64748b;">${escapeHtml(c.talla || '')} ${escapeHtml(c.color || '')}</small></td>
            <td style="text-align: right; font-weight: bold;">${escapeHtml(c.cantidad)} und.</td>
            <td style="text-align: right; color: #059669;">Bs. ${Number(c.total_mpd).toFixed(2)}</td>
            <td style="text-align: right; color: #2563eb;">Bs. ${Number(c.total_mod).toFixed(2)}</td>
            <td style="text-align: right; color: #ca8a04;">Bs. ${Number(c.total_cif).toFixed(2)}</td>
            <td style="text-align: right; font-weight: bold; color: #0f172a;">Bs. ${Number(c.costo_total_fabricacion).toFixed(2)}</td>
            <td style="text-align: right; color: #dc2626; font-weight: bold; font-size: 14px;">Bs. ${Number(c.costo_unitario).toFixed(2)}</td>
            <td style="text-align: center;"><span class="badge" style="background-color: #f1f5f9; color: #334155;">${Number(c.margen_utilidad_pct).toFixed(1)}%</span></td>
            <td style="text-align: right; color: #16a34a; font-weight: bold; font-size: 14px;">Bs. ${Number(c.precio_venta_calculado).toFixed(2)}</td>
            <td class="actions-cell no-print" style="text-align: center;">
                <button class="btn btn-secondary" onclick="abrirFichaCostos(${Number(c.orden_id)})" style="padding: 3px 7px; font-size: 11px; background-color: #0284c7; color: white; border: none; margin-bottom: 2px;">📄 Ficha</button>
                <button class="btn btn-edit" onclick="abrirEditar(${Number(c.id)})" style="padding: 3px 6px; font-size: 11px;">Editar</button>
                <button class="btn btn-danger" onclick="eliminarCosto(${Number(c.id)})" style="padding: 3px 6px; font-size: 11px;">✕</button>
            </td>
        `;
        tablaBody.appendChild(fila);
    });
}


// 2. AUTOMATIZACIÓN DE CÁLCULO AL SELECCIONAR ORDEN

async function alSeleccionarOrden() {
    const ordenId = selectOrden.value;
    if (!ordenId) {
        boxCalculoAuto.style.display = "none";
        inputTotalMpd.value = "0.00";
        inputTotalMod.value = "0.00";
        inputTotalCif.value = "0.00";
        recalcularPreviews();
        return;
    }

    try {
        const res = await fetch(`${API_URL}?action=calcular_reales&orden_id=${ordenId}`);
        const resJson = await res.json();
        if (resJson.exito && resJson.data) {
            const d = resJson.data;
            cantidadOrdenSeleccionada = parseInt(d.orden.cantidad_a_producir || 1);

            inputTotalMpd.value = parseFloat(d.total_mpd).toFixed(2);
            inputTotalMod.value = parseFloat(d.total_mod).toFixed(2);
            inputTotalCif.value = parseFloat(d.total_cif).toFixed(2);

            detalleCalculoAuto.innerHTML = `
                Lote de <strong>${cantidadOrdenSeleccionada} prendas</strong> (${escapeHtml(d.orden.prenda_nombre)}):
                Insumos reales consumidos: <strong>Bs. ${parseFloat(d.total_mpd).toFixed(2)}</strong> |
                Mano de obra acumulada: <strong>Bs. ${parseFloat(d.total_mod).toFixed(2)}</strong> |
                CIF registrados: <strong>Bs. ${parseFloat(d.total_cif).toFixed(2)}</strong>
            `;
            boxCalculoAuto.style.display = "block";

            recalcularPreviews();
        }
    } catch (e) {
        console.error("Error al calcular costos automáticos:", e);
    }
}

function recalcularPreviews() {
    const mpd = parseFloat(inputTotalMpd.value) || 0;
    const mod = parseFloat(inputTotalMod.value) || 0;
    const cif = parseFloat(inputTotalCif.value) || 0;
    const margen = parseFloat(inputMargen.value) || 0;

    const total = mpd + mod + cif;
    const cant = cantidadOrdenSeleccionada > 0 ? cantidadOrdenSeleccionada : 1;
    const unitario = total / cant;
    const precioSugerido = unitario * (1 + (margen / 100));

    previewCostoTotal.textContent = total.toFixed(2) + " Bs.";
    previewCostoUnitario.textContent = unitario.toFixed(2) + " Bs.";
    previewPrecioVenta.textContent = precioSugerido.toFixed(2) + " Bs.";
}


// 3. MODAL DE LIQUIDACIÓN

function abrirNuevo() {
    modalTitulo.textContent = "⚡ Liquidar Costos de Producción";
    costosForm.reset();
    document.getElementById("costoId").value = "";
    selectOrden.disabled = false;
    boxCalculoAuto.style.display = "none";
    inputMargen.value = "30.00";
    formError.textContent = "";
    cantidadOrdenSeleccionada = 1;
    recalcularPreviews();
    modalOverlay.style.display = "flex";
}

function abrirEditar(id) {
    const costo = listaCostos.find(c => c.id == id);
    if (!costo) return;

    modalTitulo.textContent = `Editar Liquidación - Orden #${costo.numero_orden}`;
    document.getElementById("costoId").value = costo.id;
    selectOrden.value = costo.orden_id;
    selectOrden.disabled = true;

    inputTotalMpd.value = parseFloat(costo.total_mpd).toFixed(2);
    inputTotalMod.value = parseFloat(costo.total_mod).toFixed(2);
    inputTotalCif.value = parseFloat(costo.total_cif).toFixed(2);
    inputMargen.value = parseFloat(costo.margen_utilidad_pct).toFixed(2);

    cantidadOrdenSeleccionada = parseInt(costo.cantidad || 1);
    boxCalculoAuto.style.display = "none";
    formError.textContent = "";
    recalcularPreviews();
    modalOverlay.style.display = "flex";
}

function cerrarModal() {
    modalOverlay.style.display = "none";
    selectOrden.disabled = false;
}

costosForm.addEventListener("submit", async function(ev) {
    ev.preventDefault();
    formError.textContent = "";

    const payload = {
        orden_id: selectOrden.value,
        total_mpd: Number(inputTotalMpd.value),
        total_mod: Number(inputTotalMod.value),
        total_cif: Number(inputTotalCif.value),
        margen_utilidad_pct: Number(inputMargen.value)
    };

    if (!payload.orden_id) {
        formError.textContent = "Seleccione una orden de producción.";
        return;
    }

    try {
        const res = await fetchConCsrf(API_URL, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload)
        });

        const data = await res.json();
        if (data.exito) {
            cerrarModal();
            alert("✅ " + data.mensaje);
            await cargarCostos();
        } else {
            formError.textContent = data.error || "Ocurrió un error al guardar.";
        }
    } catch (e) {
        formError.textContent = "Error de conexión al servidor.";
    }
});

async function eliminarCosto(id) {
    const registro = listaCostos.find(item => Number(item.id) === Number(id));
    const numero = registro ? registro.numero_orden : "seleccionada";
    if (!confirm(`¿Eliminar la liquidación de costos de la Orden ${numero}?`)) return;
    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar&id=${id}`, { method: "POST" });
        const data = await res.json();
        if (data.exito) {
            await cargarCostos();
        } else {
            alert(data.error || "No se pudo eliminar.");
        }
    } catch (e) {
        alert("Error de red.");
    }
}


// 4. GESTIÓN DE CIF (COSTOS INDIRECTOS DETALLADOS)

async function abrirModalCif() {
    const ordenId = selectOrden.value;
    if (!ordenId) {
        alert("Por favor seleccione primero una orden de producción en el formulario.");
        return;
    }
    await cargarTablaCif(ordenId);
    modalCifOverlay.style.display = "flex";
}

async function cargarTablaCif(ordenId) {
    tablaCifBody.innerHTML = '<tr><td colspan="3" style="text-align: center;">Cargando CIF...</td></tr>';
    try {
        const res = await fetch(`${API_URL}?action=cif&orden_id=${ordenId}`);
        const resJson = await res.json();
        const items = resJson.data || [];

        tablaCifBody.innerHTML = "";
        if (items.length === 0) {
            mensajeCifVacio.style.display = "block";
            return;
        }

        mensajeCifVacio.style.display = "none";
        let sumaCif = 0;

        items.forEach(c => {
            const m = parseFloat(c.monto);
            sumaCif += m;
            const tr = document.createElement("tr");
            tr.innerHTML = `
                <td><strong>${escapeHtml(c.concepto)}</strong></td>
                <td style="text-align: right; font-weight: bold; color: #ca8a04;">Bs. ${m.toFixed(2)}</td>
                <td style="text-align: center;">
                    <button type="button" class="btn btn-danger" style="padding: 2px 6px; font-size: 11px;" onclick="eliminarCifItem(${Number(c.id)})">Quitar</button>
                </td>
            `;
            tablaCifBody.appendChild(tr);
        });

        inputTotalCif.value = sumaCif.toFixed(2);
        recalcularPreviews();
    } catch (e) {
        tablaCifBody.innerHTML = '<tr><td colspan="3" style="text-align: center; color: red;">Error al cargar CIF.</td></tr>';
    }
}

async function agregarCifItem(e) {
    e.preventDefault();
    const ordenId = selectOrden.value;
    const concepto = inputConceptoCif.value.trim();
    const monto = parseFloat(inputMontoCif.value) || 0;

    if (!ordenId || !concepto || monto <= 0) return;

    try {
        const res = await fetchConCsrf(`${API_URL}?action=agregar_cif`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ orden_id: ordenId, concepto, monto })
        });
        const data = await res.json();
        if (data.exito) {
            formAgregarCif.reset();
            await cargarTablaCif(ordenId);
        } else {
            alert(data.error || "No se pudo agregar el gasto.");
        }
    } catch (e) {
        alert("Error de conexión al agregar CIF.");
    }
}

window.eliminarCifItem = async function(id) {
    const ordenId = selectOrden.value;
    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar_cif`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ id })
        });
        const data = await res.json();
        if (data.exito) {
            await cargarTablaCif(ordenId);
        }
    } catch (e) {
        alert("Error de red.");
    }
};


// 5. MODAL DE FICHA TÉCNICA Y HOJA DE COSTOS COMPLETA

window.abrirFichaCostos = async function(ordenId) {
    fichaContenido.innerHTML = '<p style="text-align: center; padding: 30px;">Generando hoja de costos de fabricación...</p>';
    modalFichaOverlay.style.display = "flex";

    try {
        const res = await fetch(`${API_URL}?action=ficha&orden_id=${ordenId}`);
        const resJson = await res.json();
        const data = resJson.data;

        if (!data || !data.cabecera) {
            fichaContenido.innerHTML = '<p style="color: red; text-align: center;">No se encontraron datos para esta orden.</p>';
            return;
        }

        const cab = data.cabecera;
        fichaTitulo.textContent = `📄 Hoja de Costos - Orden #${cab.numero_orden}`;
        fichaSubtitulo.textContent = `Prenda: ${cab.prenda_nombre} (Talla: ${cab.talla} - Color: ${cab.color}) | Cantidad Producida: ${cab.cantidad_a_producir} unidades`;

        // Renderizar tablas
        let html = `
            <!-- 1. MATERIA PRIMA DIRECTA -->
            <div style="margin-bottom: 20px;">
                <h4 style="color: #059669; margin-bottom: 8px; border-bottom: 2px solid #a7f3d0; padding-bottom: 4px;">
                    1. Materia Prima Directa (MPD)
                </h4>
                <table class="data-table" style="font-size: 12px; margin-bottom: 6px;">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Insumo</th>
                            <th style="text-align: right;">Cantidad Usada</th>
                            <th>Unidad</th>
                            <th style="text-align: right;">Costo Unit.</th>
                            <th style="text-align: right;">Subtotal (Bs.)</th>
                        </tr>
                    </thead>
                    <tbody>
        `;

        let subtotalMpd = 0;
        if (data.insumos_mpd && data.insumos_mpd.length > 0) {
            data.insumos_mpd.forEach(i => {
                const sub = parseFloat(i.subtotal);
                subtotalMpd += sub;
                html += `
                    <tr>
                        <td><code>${escapeHtml(i.codigo_mp)}</code></td>
                        <td>${escapeHtml(i.nombre_mp)}</td>
                        <td style="text-align: right; font-weight: bold;">${parseFloat(i.cantidad_usada).toFixed(2)}</td>
                        <td>${escapeHtml(i.unidad)}</td>
                        <td style="text-align: right;">Bs. ${parseFloat(i.costo_unitario_aplicado).toFixed(2)}</td>
                        <td style="text-align: right; font-weight: bold;">Bs. ${sub.toFixed(2)}</td>
                    </tr>
                `;
            });
        } else {
            html += `<tr><td colspan="6" style="text-align: center; color: #94a3b8;">Sin insumos asignados</td></tr>`;
        }

        html += `
                    </tbody>
                </table>
                <div style="text-align: right; font-weight: bold; color: #059669;">
                    Subtotal MPD: Bs. ${subtotalMpd.toFixed(2)}
                </div>
            </div>

            <!-- 2. MANO DE OBRA DIRECTA -->
            <div style="margin-bottom: 20px;">
                <h4 style="color: #2563eb; margin-bottom: 8px; border-bottom: 2px solid #bfdbfe; padding-bottom: 4px;">
                    2. Mano de Obra Directa (MOD)
                </h4>
                <table class="data-table" style="font-size: 12px; margin-bottom: 6px;">
                    <thead>
                        <tr>
                            <th>Operario</th>
                            <th>Operación Realizada</th>
                            <th>Modalidad</th>
                            <th style="text-align: right;">Horas/Prendas</th>
                            <th style="text-align: right;">Subtotal (Bs.)</th>
                        </tr>
                    </thead>
                    <tbody>
        `;

        let subtotalMod = 0;
        if (data.mano_obra && data.mano_obra.length > 0) {
            data.mano_obra.forEach(m => {
                const c = parseFloat(m.costo_aplicado);
                subtotalMod += c;
                const cantDesc = m.tipo_pago === 'por_hora' ? `${parseFloat(m.horas_trabajadas).toFixed(1)} hrs` : `${m.piezas_completadas} pzas`;
                html += `
                    <tr>
                        <td>${escapeHtml(m.operario_nombre)}</td>
                        <td>${escapeHtml(m.operacion_realizada)}</td>
                        <td><span class="badge">${escapeHtml(m.tipo_pago)}</span></td>
                        <td style="text-align: right;">${escapeHtml(cantDesc)}</td>
                        <td style="text-align: right; font-weight: bold;">Bs. ${c.toFixed(2)}</td>
                    </tr>
                `;
            });
        } else {
            html += `<tr><td colspan="5" style="text-align: center; color: #94a3b8;">Sin registros de mano de obra</td></tr>`;
        }

        html += `
                    </tbody>
                </table>
                <div style="text-align: right; font-weight: bold; color: #2563eb;">
                    Subtotal MOD: Bs. ${subtotalMod.toFixed(2)}
                </div>
            </div>

            <!-- 3. COSTOS INDIRECTOS DE FABRICACIÓN -->
            <div style="margin-bottom: 20px;">
                <h4 style="color: #ca8a04; margin-bottom: 8px; border-bottom: 2px solid #fde68a; padding-bottom: 4px;">
                    3. Costos Indirectos de Fabricación (CIF)
                </h4>
                <table class="data-table" style="font-size: 12px; margin-bottom: 6px;">
                    <thead>
                        <tr>
                            <th>Concepto</th>
                            <th style="text-align: right;">Monto (Bs.)</th>
                        </tr>
                    </thead>
                    <tbody>
        `;

        let subtotalCif = 0;
        if (data.cif_items && data.cif_items.length > 0) {
            data.cif_items.forEach(cf => {
                const monto = parseFloat(cf.monto);
                subtotalCif += monto;
                html += `
                    <tr>
                        <td>${escapeHtml(cf.concepto)}</td>
                        <td style="text-align: right; font-weight: bold;">Bs. ${monto.toFixed(2)}</td>
                    </tr>
                `;
            });
        } else {
            html += `<tr><td colspan="2" style="text-align: center; color: #94a3b8;">Sin costos indirectos asignados</td></tr>`;
        }

        html += `
                    </tbody>
                </table>
                <div style="text-align: right; font-weight: bold; color: #ca8a04;">
                    Subtotal CIF: Bs. ${subtotalCif.toFixed(2)}
                </div>
            </div>

            <!-- 4. CONSOLIDACIÓN Y LIQUIDACIÓN FINAL -->
            <div style="background-color: #f8fafc; border: 2px solid #e2e8f0; border-radius: 8px; padding: 15px; margin-top: 15px;">
                <h4 style="margin-bottom: 12px; color: #1e293b;">📊 Liquidación Final y Fijación de Precios</h4>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; text-align: center;">
                    <div style="background: white; padding: 10px; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                        <small style="color: #64748b; display: block;">Costo Total Fabricación</small>
                        <strong style="font-size: 16px; color: #1e293b;">Bs. ${parseFloat(cab.costo_total_fabricacion || (subtotalMpd + subtotalMod + subtotalCif)).toFixed(2)}</strong>
                    </div>
                    <div style="background: white; padding: 10px; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                        <small style="color: #64748b; display: block;">Costo Unitario Real</small>
                        <strong style="font-size: 18px; color: #dc2626;">Bs. ${parseFloat(cab.costo_unitario || 0).toFixed(2)}</strong>
                    </div>
                    <div style="background: white; padding: 10px; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                        <small style="color: #64748b; display: block;">Margen de Utilidad</small>
                        <strong style="font-size: 16px; color: #2563eb;">${parseFloat(cab.margen_utilidad_pct || 30).toFixed(1)}%</strong>
                    </div>
                    <div style="background: white; padding: 10px; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                        <small style="color: #64748b; display: block;">Precio Venta Sugerido</small>
                        <strong style="font-size: 18px; color: #16a34a;">Bs. ${parseFloat(cab.precio_venta_calculado || 0).toFixed(2)}</strong>
                    </div>
                </div>
            </div>
        `;

        fichaContenido.innerHTML = html;
    } catch (e) {
        fichaContenido.innerHTML = '<p style="color: red; text-align: center;">Error al cargar ficha de costos.</p>';
    }
};


// FUNCIONES GLOBALES DE IMPRESIÓN


/**
 * imprimirListadoCostos — Imprime el listado general de la tabla de costos.
 * Activa la clase 'modo-imprimir-listado' en body para que el CSS
 * oculte el modal de ficha y muestre solo el membrete + tabla + firmas generales.
 */
window.imprimirListadoCostos = function () {
    // Poner fecha en membrete
    const ahora = new Date();
    const opts  = { day: "2-digit", month: "long", year: "numeric" };
    const el = document.getElementById("printFechaCostos");
    if (el) el.textContent = "Fecha de impresión: " +
        ahora.toLocaleDateString("es-BO", opts) + " — " +
        ahora.toLocaleTimeString("es-BO", { hour: "2-digit", minute: "2-digit" });

    // Asegurarse de que el modal de ficha está cerrado
    const fichaModal = document.getElementById("modalFichaOverlay");
    if (fichaModal) fichaModal.style.display = "none";

    // Marcar modo para CSS
    document.body.classList.add("modo-imprimir-listado");
    document.body.classList.remove("modo-imprimir-ficha");

    window.print();

    // Limpiar modo después de imprimir
    document.body.classList.remove("modo-imprimir-listado");
};

/**
 * imprimirFichaCostos — Imprime la ficha técnica individual.
 * Activa 'modo-imprimir-ficha' para que el CSS muestre solo el modal de ficha.
 */
window.imprimirFichaCostos = function () {
    const ahora = new Date();
    const opts  = { day: "2-digit", month: "long", year: "numeric" };
    const el = document.getElementById("printFechaFicha");
    if (el) el.textContent = "Fecha de impresión: " +
        ahora.toLocaleDateString("es-BO", opts) + " — " +
        ahora.toLocaleTimeString("es-BO", { hour: "2-digit", minute: "2-digit" });

    document.body.classList.add("modo-imprimir-ficha");
    document.body.classList.remove("modo-imprimir-listado");

    window.print();

    document.body.classList.remove("modo-imprimir-ficha");
};
