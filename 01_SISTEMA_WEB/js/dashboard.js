// js/dashboard.js
// Carga métricas en tiempo real, actividad reciente y gráficos interactivos

async function cargarMetricasDashboard() {
    try {
        const res = await fetch("controllers/DashboardController.php");
        const data = await res.json();

        if (data.success) {
            // ── Actualizar contadores KPI ──
            const kpiMP = document.getElementById("kpiMateriaPrima");
            if (kpiMP) kpiMP.textContent = data.total_mp;

            const kpiCritico = document.getElementById("kpiStockCritico");
            if (kpiCritico) {
                kpiCritico.textContent = data.stock_critico > 0 ? `${data.stock_critico} con stock bajo` : "Stock óptimo";
                if (data.stock_critico > 0) kpiCritico.classList.add("alerta-critica");
            }

            const kpiProd = document.getElementById("kpiProductos");
            if (kpiProd) kpiProd.textContent = data.total_productos;

            const kpiOrdenes = document.getElementById("kpiOrdenes");
            if (kpiOrdenes) kpiOrdenes.textContent = data.ordenes_activas;

            const kpiPersonal = document.getElementById("kpiEmpleados");
            if (kpiPersonal) kpiPersonal.textContent = data.total_empleados;

            // ── Renderizar tabla de órdenes recientes ──
            const tbody = document.getElementById("tablaOrdenesRecientes");
            if (tbody && Array.isArray(data.ultimas_ordenes)) {
                tbody.innerHTML = "";
                if (data.ultimas_ordenes.length === 0) {
                    tbody.innerHTML = `<tr><td colspan="5" style="text-align: center; color: #888;">No hay órdenes registradas aún.</td></tr>`;
                } else {
                    data.ultimas_ordenes.forEach(o => {
                        const tr = document.createElement("tr");
                        tr.innerHTML = `
                            <td><strong>${escapeHtml(o.numero_orden)}</strong></td>
                            <td>${escapeHtml(o.prenda)} <span class="badge">${escapeHtml(o.talla)}</span></td>
                            <td><strong>${escapeHtml(o.cantidad)} und.</strong></td>
                            <td>${escapeHtml(o.fecha_inicio)}</td>
                            <td><span class="badge badge-estado-${escapeHtml(o.estado)}">${escapeHtml(formatearEstado(o.estado))}</span></td>
                        `;
                        tbody.appendChild(tr);
                    });
                }
            }

            // ── GRÁFICOS INTERACTIVOS (Chart.js) ──
            if (typeof Chart !== "undefined") {
                renderizarGraficoOrdenes(data.grafico_ordenes);
                renderizarGraficoCostos(data.grafico_costos);
                renderizarGraficoInsumos(data.top_insumos);
            }
        }
    } catch (e) {
        console.warn("No se pudieron cargar las métricas en tiempo real:", e);
    }
}


// GRÁFICO 1: Flujo de Producción (Barras verticales)

function renderizarGraficoOrdenes(datos) {
    const ctx = document.getElementById("chartOrdenes");
    if (!ctx || !datos) return;

    new Chart(ctx, {
        type: "bar",
        data: {
            labels: ["Pendiente", "En Corte", "En Costura", "En Acabados", "Terminado", "Cancelado"],
            datasets: [{
                label: "Órdenes",
                data: [
                    parseInt(datos.pendiente) || 0,
                    parseInt(datos.en_corte) || 0,
                    parseInt(datos.en_costura) || 0,
                    parseInt(datos.en_acabados) || 0,
                    parseInt(datos.terminado) || 0,
                    parseInt(datos.cancelado) || 0
                ],
                backgroundColor: [
                    "#fbbf24",  // Pendiente - amarillo
                    "#818cf8",  // En Corte - indigo
                    "#e879f9",  // En Costura - fucsia
                    "#fb923c",  // En Acabados - naranja
                    "#4ade80",  // Terminado - verde
                    "#f87171"   // Cancelado - rojo
                ],
                borderColor: [
                    "#d97706",
                    "#6366f1",
                    "#c026d3",
                    "#ea580c",
                    "#16a34a",
                    "#dc2626"
                ],
                borderWidth: 2,
                borderRadius: 6,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: "#1e293b",
                    titleFont: { size: 13 },
                    bodyFont: { size: 12 },
                    padding: 10,
                    cornerRadius: 6,
                    callbacks: {
                        label: ctx => `${ctx.parsed.y} orden(es)`
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1,
                        font: { size: 11 },
                        color: "#64748b"
                    },
                    grid: { color: "#f1f5f9" }
                },
                x: {
                    ticks: {
                        font: { size: 11, weight: "bold" },
                        color: "#334155"
                    },
                    grid: { display: false }
                }
            }
        }
    });
}


// GRÁFICO 2: Distribución de Costos (Dona)

function renderizarGraficoCostos(datos) {
    const ctx = document.getElementById("chartCostos");
    if (!ctx || !datos) return;

    const mpd = parseFloat(datos.total_mpd) || 0;
    const mod = parseFloat(datos.total_mod) || 0;
    const cif = parseFloat(datos.total_cif) || 0;
    const total = mpd + mod + cif;

    // Si no hay datos de costos, mostrar gráfico informativo
    const sinDatos = total === 0;
    const valores = sinDatos ? [1, 1, 1] : [mpd, mod, cif];

    new Chart(ctx, {
        type: "doughnut",
        data: {
            labels: [
                "Materia Prima (MPD)",
                "Mano de Obra (MOD)",
                "Costos Indirectos (CIF)"
            ],
            datasets: [{
                data: valores,
                backgroundColor: sinDatos
                    ? ["#e2e8f0", "#e2e8f0", "#e2e8f0"]
                    : ["#3b82f6", "#10b981", "#f59e0b"],
                borderColor: sinDatos
                    ? ["#cbd5e1", "#cbd5e1", "#cbd5e1"]
                    : ["#2563eb", "#059669", "#d97706"],
                borderWidth: 2,
                hoverOffset: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "60%",
            plugins: {
                legend: {
                    position: "bottom",
                    labels: {
                        font: { size: 11, weight: "bold" },
                        color: "#334155",
                        padding: 15,
                        usePointStyle: true,
                        pointStyleWidth: 12
                    }
                },
                tooltip: {
                    backgroundColor: "#1e293b",
                    titleFont: { size: 13 },
                    bodyFont: { size: 12 },
                    padding: 10,
                    cornerRadius: 6,
                    callbacks: {
                        label: function(context) {
                            if (sinDatos) return "Sin liquidaciones aún";
                            const valor = context.parsed;
                            const pct = ((valor / total) * 100).toFixed(1);
                            return ` Bs. ${valor.toFixed(2)} (${pct}%)`;
                        }
                    }
                }
            }
        }
    });
}


// GRÁFICO 3: Top 5 Insumos Valorizados (Barras horizontales)

function renderizarGraficoInsumos(insumos) {
    const ctx = document.getElementById("chartInsumos");
    if (!ctx) return;

    const sinDatos = !insumos || insumos.length === 0;
    const nombres = sinDatos ? ["Sin insumos registrados"] : insumos.map(i => i.nombre);
    const valores = sinDatos ? [0] : insumos.map(i => parseFloat(i.valor) || 0);

    // Colores degradados para las barras
    const colores = ["#3b82f6", "#8b5cf6", "#06b6d4", "#f59e0b", "#ef4444"];
    const bordes = ["#2563eb", "#7c3aed", "#0891b2", "#d97706", "#dc2626"];

    new Chart(ctx, {
        type: "bar",
        data: {
            labels: nombres,
            datasets: [{
                label: "Valor en Almacén (Bs.)",
                data: valores,
                backgroundColor: colores.slice(0, nombres.length),
                borderColor: bordes.slice(0, nombres.length),
                borderWidth: 2,
                borderRadius: 6,
                borderSkipped: false
            }]
        },
        options: {
            indexAxis: "y",
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: "#1e293b",
                    titleFont: { size: 13 },
                    bodyFont: { size: 12 },
                    padding: 10,
                    cornerRadius: 6,
                    callbacks: {
                        label: ctx => ` Bs. ${ctx.parsed.x.toFixed(2)}`
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: {
                        font: { size: 11 },
                        color: "#64748b",
                        callback: v => `Bs. ${v}`
                    },
                    grid: { color: "#f1f5f9" }
                },
                y: {
                    ticks: {
                        font: { size: 11, weight: "bold" },
                        color: "#334155"
                    },
                    grid: { display: false }
                }
            }
        }
    });
}

function formatearEstado(estado) {
    const mapa = {
        'pendiente': 'Pendiente',
        'en_corte': 'En Corte',
        'en_costura': 'En Costura',
        'en_acabados': 'En Acabados',
        'terminado': 'Terminado',
        'cancelado': 'Cancelado'
    };
    return mapa[estado] || estado;
}

document.addEventListener("DOMContentLoaded", cargarMetricasDashboard);

