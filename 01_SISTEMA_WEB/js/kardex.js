// js/kardex.js - Gestión interactiva de Kardex y Movimientos de Inventario
document.addEventListener("DOMContentLoaded", () => {

    let todosLosMovimientos = [];
    let todasLasMaterias = [];

    // Elementos del DOM
    const tablaKardexBody = document.getElementById("tablaKardexBody");
    const mensajeVacioKardex = document.getElementById("mensajeVacioKardex");
    const contadorRegistros = document.getElementById("contadorRegistros");

    // KPIs
    const kpiTotalMovimientos = document.getElementById("kpiTotalMovimientos");
    const kpiValorInventario = document.getElementById("kpiValorInventario");
    const kpiTotalEntradas = document.getElementById("kpiTotalEntradas");
    const kpiTotalSalidas = document.getElementById("kpiTotalSalidas");

    // Filtros
    const buscador = document.getElementById("buscador");
    const filtroMateriaPrima = document.getElementById("filtroMateriaPrima");
    const filtroTipoMovimiento = document.getElementById("filtroTipoMovimiento");
    const btnLimpiarFiltros = document.getElementById("btnLimpiarFiltros");
    const btnExportarCsv = document.getElementById("btnExportarCsv");

    // Modal
    const modalOverlayKardex = document.getElementById("modalOverlayKardex");
    const btnNuevoMovimiento = document.getElementById("btnNuevoMovimiento");
    const btnCancelarKardex = document.getElementById("btnCancelarKardex");
    const formKardex = document.getElementById("formKardex");
    const modalMateriaPrima = document.getElementById("modalMateriaPrima");
    const modalTipoMovimiento = document.getElementById("modalTipoMovimiento");
    const modalCantidad = document.getElementById("modalCantidad");
    const modalCostoUnitario = document.getElementById("modalCostoUnitario");
    const modalSubtotalPreview = document.getElementById("modalSubtotalPreview");
    const modalMotivo = document.getElementById("modalMotivo");
    const stockInfoPreview = document.getElementById("stockInfoPreview");
    const formKardexError = document.getElementById("formKardexError");

    // 1. Cargar datos iniciales
    init();

    async function init() {
        await cargarMateriasPrimas();
        await cargarMovimientos();
        await cargarResumen();

        // Verificar si la URL trae un filtro por materia prima (?materia_prima_id=X)
        const urlParams = new URLSearchParams(window.location.search);
        const mpIdUrl = urlParams.get("materia_prima_id");
        if (mpIdUrl) {
            filtroMateriaPrima.value = mpIdUrl;
            aplicarFiltros();
        }
    }

    // 2. Obtener lista de materias primas para selects
    async function cargarMateriasPrimas() {
        try {
            const resp = await fetch("../controllers/MateriaprimaController.php?action=listar");
            const data = await resp.json();
            todasLasMaterias = Array.isArray(data) ? data : [];

            // Llenar select de filtro
            filtroMateriaPrima.innerHTML = '<option value="">Todas las materias primas</option>';
            todasLasMaterias.forEach(mp => {
                const opt = document.createElement("option");
                opt.value = mp.id;
                opt.textContent = `[${mp.codigo}] ${mp.nombre} (Stock: ${parseFloat(mp.stock).toFixed(2)} ${mp.unidad})`;
                filtroMateriaPrima.appendChild(opt);
            });

            // Llenar select del modal
            modalMateriaPrima.innerHTML = '<option value="">Seleccione un insumo...</option>';
            todasLasMaterias.forEach(mp => {
                const opt = document.createElement("option");
                opt.value = mp.id;
                opt.textContent = `[${mp.codigo}] ${mp.nombre} - Stock: ${parseFloat(mp.stock).toFixed(2)} ${mp.unidad}`;
                opt.dataset.stock = mp.stock;
                opt.dataset.precio = mp.precio;
                opt.dataset.unidad = mp.unidad;
                opt.dataset.nombre = mp.nombre;
                modalMateriaPrima.appendChild(opt);
            });
        } catch (err) {
            console.error("Error al cargar materias primas:", err);
        }
    }

    // 3. Obtener lista de movimientos
    async function cargarMovimientos() {
        try {
            const resp = await fetch("../controllers/KardexController.php?action=listar");
            const res = await resp.json();

            if (res.exito && Array.isArray(res.data)) {
                todosLosMovimientos = res.data;
                aplicarFiltros();
            } else {
                todosLosMovimientos = [];
                renderTabla([]);
            }
        } catch (err) {
            console.error("Error al cargar movimientos de Kardex:", err);
            renderTabla([]);
        }
    }

    // 4. Obtener métricas KPI
    async function cargarResumen() {
        try {
            const resp = await fetch("../controllers/KardexController.php?action=resumen");
            const res = await resp.json();

            if (res.exito && res.data) {
                const d = res.data;
                kpiTotalMovimientos.textContent = d.total_movimientos;
                kpiValorInventario.textContent = parseFloat(d.valor_inventario_bs).toFixed(2) + " Bs.";
                kpiTotalEntradas.textContent = parseFloat(d.total_entradas_bs).toFixed(2) + " Bs.";
                kpiTotalSalidas.textContent = parseFloat(d.total_salidas_cant).toFixed(2);
            }
        } catch (err) {
            console.error("Error al cargar resumen:", err);
        }
    }

    // 5. Renderizar tabla de movimientos
    function renderTabla(movimientos) {
        tablaKardexBody.innerHTML = "";

        if (movimientos.length === 0) {
            mensajeVacioKardex.style.display = "block";
            contadorRegistros.textContent = "0 movimientos mostrados";
            return;
        }

        mensajeVacioKardex.style.display = "none";
        contadorRegistros.textContent = `${movimientos.length} de ${todosLosMovimientos.length} movimientos`;

        movimientos.forEach(m => {
            const tr = document.createElement("tr");

            // Formatear tipo de movimiento con badge
            let badgeClass = "badge-kardex-ajuste";
            let tipoLabel = m.tipo_movimiento;

            if (m.tipo_movimiento === "entrada_compra") {
                badgeClass = "badge-kardex-entrada";
                tipoLabel = "📥 Entrada Compra";
            } else if (m.tipo_movimiento === "salida_produccion") {
                badgeClass = "badge-kardex-salida";
                tipoLabel = "📤 Salida Taller";
            } else if (m.tipo_movimiento === "ajuste_positivo") {
                badgeClass = "badge-kardex-ajuste";
                tipoLabel = "➕ Ajuste (+)";
            } else if (m.tipo_movimiento === "ajuste_negativo") {
                badgeClass = "badge-kardex-salida";
                tipoLabel = "➖ Ajuste (-)";
            } else if (m.tipo_movimiento === "devolucion") {
                badgeClass = "badge-kardex-devolucion";
                tipoLabel = "🔄 Devolución";
            }

            const cant = parseFloat(m.cantidad).toFixed(2);
            const costo = parseFloat(m.costo_unitario).toFixed(2);
            const subtotal = parseFloat(m.subtotal).toFixed(2);

            tr.innerHTML = `
                <td style="text-align: center; font-weight: bold; background-color: rgba(241, 245, 249, 0.5); border-right: 2px solid #cbd5e1;"><strong>#${Number(m.id)}</strong></td>
                <td style="white-space: nowrap;"><span style="color: #334155; font-size: 12px; font-weight: 500;">📅 ${escapeHtml(formatearFecha(m.fecha_movimiento))}</span></td>
                <td><code style="background-color: #f1f5f9; padding: 3px 8px; border-radius: 4px; border: 1px solid #cbd5e1; font-weight: bold; color: #0f172a;">${escapeHtml(m.codigo_mp)}</code></td>
                <td><strong>${escapeHtml(m.nombre_mp)}</strong> <br><small style="color: #64748b;">${escapeHtml(m.categoria || 'Insumo')}</small></td>
                <td><span class="badge ${badgeClass}">${tipoLabel}</span></td>
                <td style="text-align: right; font-weight: bold; font-variant-numeric: tabular-nums;">${cant}</td>
                <td style="text-align: center;"><span style="color: #64748b; font-weight: 500;">${escapeHtml(m.unidad || 'Und')}</span></td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">${costo} Bs.</td>
                <td style="text-align: right; font-weight: bold; color: #0f172a; font-variant-numeric: tabular-nums; background-color: rgba(241, 245, 249, 0.45);">${subtotal} Bs.</td>
                <td>${m.motivo ? escapeHtml(m.motivo) : '<span style="color: #94a3b8;">Sin motivo</span>'}</td>
                <td><small style="color: #334155; font-weight: 500;">👤 ${escapeHtml(m.usuario_nombre)}</small></td>
            `;

            tablaKardexBody.appendChild(tr);
        });
    }

    // 6. Aplicar filtros combinados
    function aplicarFiltros() {
        const query = buscador.value.toLowerCase().trim();
        const mpSeleccionada = filtroMateriaPrima.value;
        const tipoSeleccionado = filtroTipoMovimiento.value;

        const filtrados = todosLosMovimientos.filter(m => {
            // Filtro por Materia Prima
            if (mpSeleccionada && m.materia_prima_id != mpSeleccionada) {
                return false;
            }

            // Filtro por Tipo de Movimiento
            if (tipoSeleccionado && tipoSeleccionado !== "todos" && m.tipo_movimiento !== tipoSeleccionado) {
                return false;
            }

            // Filtro por texto
            if (query) {
                const matchCodigo = m.codigo_mp && m.codigo_mp.toLowerCase().includes(query);
                const matchNombre = m.nombre_mp && m.nombre_mp.toLowerCase().includes(query);
                const matchMotivo = m.motivo && m.motivo.toLowerCase().includes(query);
                const matchUsuario = m.usuario_nombre && m.usuario_nombre.toLowerCase().includes(query);
                if (!matchCodigo && !matchNombre && !matchMotivo && !matchUsuario) {
                    return false;
                }
            }

            return true;
        });

        renderTabla(filtrados);
    }

    // 7. Event listeners de filtros
    buscador.addEventListener("input", aplicarFiltros);
    filtroMateriaPrima.addEventListener("change", aplicarFiltros);
    filtroTipoMovimiento.addEventListener("change", aplicarFiltros);

    btnLimpiarFiltros.addEventListener("click", () => {
        buscador.value = "";
        filtroMateriaPrima.value = "";
        filtroTipoMovimiento.value = "todos";
        aplicarFiltros();
    });

    // 8. Lógica del Modal
    btnNuevoMovimiento.addEventListener("click", () => {
        formKardex.reset();
        formKardexError.style.display = "none";
        stockInfoPreview.textContent = "";
        modalSubtotalPreview.value = "0.00 Bs.";
        modalOverlayKardex.style.display = "flex";
    });

    btnCancelarKardex.addEventListener("click", () => {
        modalOverlayKardex.style.display = "none";
    });

    modalOverlayKardex.addEventListener("click", (e) => {
        if (e.target === modalOverlayKardex) {
            modalOverlayKardex.style.display = "none";
        }
    });

    // Al seleccionar materia prima en el modal
    modalMateriaPrima.addEventListener("change", () => {
        const selectedOpt = modalMateriaPrima.selectedOptions[0];
        if (selectedOpt && selectedOpt.value) {
            const stock = parseFloat(selectedOpt.dataset.stock || 0).toFixed(2);
            const precio = parseFloat(selectedOpt.dataset.precio || 0).toFixed(2);
            const unidad = selectedOpt.dataset.unidad || "";

            stockInfoPreview.textContent = `Stock actual disponible en almacén: ${stock} ${unidad}`;
            modalCostoUnitario.value = precio;
            calcularSubtotalModal();
        } else {
            stockInfoPreview.textContent = "";
            modalCostoUnitario.value = "";
            modalSubtotalPreview.value = "0.00 Bs.";
        }
    });

    modalCantidad.addEventListener("input", calcularSubtotalModal);
    modalCostoUnitario.addEventListener("input", calcularSubtotalModal);

    function calcularSubtotalModal() {
        const cant = parseFloat(modalCantidad.value) || 0;
        const costo = parseFloat(modalCostoUnitario.value) || 0;
        const subtotal = cant * costo;
        modalSubtotalPreview.value = subtotal.toFixed(2) + " Bs.";
    }

    // Enviar formulario de nuevo movimiento
    formKardex.addEventListener("submit", async (e) => {
        e.preventDefault();
        formKardexError.style.display = "none";

        const mpId = modalMateriaPrima.value;
        const tipo = modalTipoMovimiento.value;
        const cant = parseFloat(modalCantidad.value);
        const costo = parseFloat(modalCostoUnitario.value) || 0;
        const motivo = modalMotivo.value.trim();

        if (!mpId || !tipo || !cant || cant <= 0) {
            mostrarErrorModal("Por favor complete todos los campos obligatorios.");
            return;
        }

        // Validación en frontend para salidas
        const selectedOpt = modalMateriaPrima.selectedOptions[0];
        const stockActual = parseFloat(selectedOpt?.dataset.stock || 0);

        if ((tipo === "salida_produccion" || tipo === "ajuste_negativo") && cant > stockActual) {
            mostrarErrorModal(`Stock insuficiente. Disponible: ${stockActual.toFixed(2)}, Intentando retirar: ${cant.toFixed(2)}`);
            return;
        }

        const payload = {
            materia_prima_id: parseInt(mpId),
            tipo_movimiento: tipo,
            cantidad: cant,
            costo_unitario: costo,
            motivo: motivo
        };

        try {
            const btnSubmit = formKardex.querySelector("button[type='submit']");
            btnSubmit.disabled = true;
            btnSubmit.textContent = "Registrando...";

            const resp = await fetchConCsrf("../controllers/KardexController.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify(payload)
            });

            const data = await resp.json();
            btnSubmit.disabled = false;
            btnSubmit.textContent = "Registrar en Kardex";

            if (data.exito) {
                modalOverlayKardex.style.display = "none";
                alert("✅ " + data.mensaje);
                // Recargar materias primas para refrescar stocks
                await cargarMateriasPrimas();
                await cargarMovimientos();
                await cargarResumen();
            } else {
                mostrarErrorModal(data.error || "Ocurrió un error al registrar el movimiento.");
            }
        } catch (err) {
            mostrarErrorModal("Error de conexión al servidor: " + err.message);
            const btnSubmit = formKardex.querySelector("button[type='submit']");
            btnSubmit.disabled = false;
            btnSubmit.textContent = "Registrar en Kardex";
        }
    });

    function mostrarErrorModal(msg) {
        formKardexError.textContent = msg;
        formKardexError.style.display = "block";
    }

    // 9. Imprimir Kardex con membrete, tabla filtrada y firmas
    const btnImprimirKardex = document.getElementById("btnImprimirKardex");
    if (btnImprimirKardex) {
        btnImprimirKardex.addEventListener("click", () => {
            // 1. Escribir fecha y hora exactas en el membrete
            const ahora = new Date();
            const opts = { day: "2-digit", month: "long", year: "numeric" };
            const fecha = ahora.toLocaleDateString("es-BO", opts);
            const hora  = ahora.toLocaleTimeString("es-BO", { hour: "2-digit", minute: "2-digit" });
            const el = document.getElementById("printFechaKardex");
            if (el) el.textContent = "Fecha de impresión: " + fecha + " — " + hora;

            // 2. Indicar filtros activos en el membrete
            const info = document.getElementById("printFiltrosInfo");
            if (info) {
                const partes = [];
                const q = document.getElementById("buscador")?.value.trim();
                const mp = document.getElementById("filtroMateriaPrima");
                const tipo = document.getElementById("filtroTipoMovimiento");
                if (q) partes.push("Búsqueda: «" + q + "»");
                if (mp && mp.value) partes.push("Insumo: " + mp.selectedOptions[0].textContent);
                if (tipo && tipo.value && tipo.value !== "todos") partes.push("Tipo: " + tipo.selectedOptions[0].textContent);
                const cont = document.getElementById("contadorRegistros")?.textContent || "";
                if (cont) partes.push(cont);
                info.textContent = partes.length ? "Filtros aplicados — " + partes.join(" | ") : "Sin filtros — Todos los movimientos";
            }

            // 3. Lanzar diálogo de impresión
            window.print();
        });
    }

    // 10. Exportar a CSV
    btnExportarCsv.addEventListener("click", () => {
        if (todosLosMovimientos.length === 0) {
            alert("No hay movimientos registrados para exportar.");
            return;
        }

        let csvContent = "\uFEFF"; // BOM para caracteres especiales en Excel
        csvContent += "ID,Fecha,Codigo_Insumo,Materia_Prima,Categoria,Tipo_Movimiento,Cantidad,Unidad,Costo_Unitario_Bs,Subtotal_Bs,Motivo,Responsable\r\n";

        todosLosMovimientos.forEach(m => {
            const fila = [
                m.id,
                `"${m.fecha_movimiento}"`,
                `"${m.codigo_mp}"`,
                `"${(m.nombre_mp || '').replace(/"/g, '""')}"`,
                `"${m.categoria || ''}"`,
                `"${m.tipo_movimiento}"`,
                parseFloat(m.cantidad).toFixed(2),
                `"${m.unidad || ''}"`,
                parseFloat(m.costo_unitario).toFixed(2),
                parseFloat(m.subtotal).toFixed(2),
                `"${(m.motivo || '').replace(/"/g, '""')}"`,
                `"${(m.usuario_nombre || '').replace(/"/g, '""')}"`
            ];
            csvContent += fila.join(",") + "\r\n";
        });

        const blob = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
        const url = URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.href = url;
        const fechaActual = new Date().toISOString().split("T")[0];
        a.download = `Kardex_Inventario_Confecciones_${fechaActual}.csv`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    });

    function formatearFecha(fechaStr) {
        if (!fechaStr) return "-";
        const f = new Date(fechaStr);
        if (isNaN(f.getTime())) return fechaStr;
        return f.toLocaleString("es-BO", {
            day: "2-digit",
            month: "2-digit",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit"
        });
    }

});
