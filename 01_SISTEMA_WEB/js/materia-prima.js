// js/materia-prima.js (versión conectada al backend PHP)

const API_URL = "../controllers/MateriaprimaController.php";
const API_PROVEEDORES = "../controllers/ProveedorController.php";

const tablaBody = document.getElementById("tablaBody");
const mensajeVacio = document.getElementById("mensajeVacio");
const modalOverlay = document.getElementById("modalOverlay");
const modalTitulo = document.getElementById("modalTitulo");
const materiaPrimaForm = document.getElementById("materiaPrimaForm");
const formError = document.getElementById("formError");
const buscarMateria = document.getElementById("buscarMateria");
const btnNuevo = document.getElementById("btnNuevo");
const btnCancelar = document.getElementById("btnCancelar");
const btnCerrarSesion = document.getElementById("btnCerrarSesion");
const selectProveedor = document.getElementById("proveedor");

let listaMaterias = [];

const usuarioActivo = document.getElementById("usuarioActivo");
if (usuarioActivo) {
    usuarioActivo.textContent = "Usuario: " + obtenerUsuarioActivo();
}
if (btnCerrarSesion) {
    btnCerrarSesion.addEventListener("click", cerrarSesion);
}

// 1. CARGAR PROVEEDORES DINÁMICOS
async function cargarProveedores() {
    if (!selectProveedor) return;
    try {
        const res = await fetch(`${API_PROVEEDORES}?action=listar`);
        const data = await res.json();
        if (Array.isArray(data)) {
            selectProveedor.innerHTML = '<option value="">Seleccionar proveedor</option>';
            data.forEach(p => {
                selectProveedor.innerHTML += `<option value="${Number(p.id)}">${escapeHtml(p.razon_social)}</option>`;
            });
        }
    } catch (e) {
        console.warn("No se pudieron cargar proveedores dinámicos:", e);
    }
}

// 2. CARGAR MATERIAS PRIMAS DESDE MYSQL
async function cargarMateriasPrimas() {
    try {
        const res = await fetch(`${API_URL}?action=listar`);
        const data = await res.json();
        if (Array.isArray(data)) {
            listaMaterias = data;
        } else {
            console.error("Error devuelto por la API:", data);
            listaMaterias = [];
        }
        renderizarTabla();
    } catch (err) {
        console.error("Error al cargar datos:", err);
        listaMaterias = [];
        renderizarTabla();
    }
}

// 3. RENDERIZAR LA TABLA
function renderizarTabla() {
    const textoBusqueda = buscarMateria ? buscarMateria.value.trim().toLowerCase() : "";
    tablaBody.innerHTML = "";

    const filtrados = listaMaterias.filter(m => 
        String(m.codigo || "").toLowerCase().includes(textoBusqueda) ||
        String(m.nombre || "").toLowerCase().includes(textoBusqueda) ||
        String(m.tipo || "").toLowerCase().includes(textoBusqueda) ||
        String(m.proveedorNombre || "").toLowerCase().includes(textoBusqueda)
    );

    if (filtrados.length === 0) {
        mensajeVacio.style.display = "block";
        return;
    }
    mensajeVacio.style.display = "none";

    filtrados.forEach(m => {
        const fila = document.createElement("tr");
        const claseStock = Number(m.stock) <= Number(m.stockMinimo) ? "stock-bajo" : "";

        fila.innerHTML = `
            <td>${Number(m.id)}</td>
            <td><strong>${escapeHtml(m.codigo)}</strong></td>
            <td>${escapeHtml(m.nombre)}</td>
            <td>${escapeHtml(m.tipo)}</td>
            <td>${escapeHtml(m.unidad)}</td>
            <td class="${claseStock}">${escapeHtml(m.stock)}</td>
            <td>${escapeHtml(m.stockMinimo)}</td>
            <td>Bs. ${Number(m.precio).toFixed(2)}</td>
            <td>${escapeHtml(m.proveedorNombre)}</td>
            <td><span class="badge ${m.estado === 'Activo' ? 'badge-activo' : 'badge-inactivo'}">${escapeHtml(m.estado)}</span></td>
            <td class="actions-cell">
                <a href="kardex.html?materia_prima_id=${Number(m.id)}" class="btn" style="padding: 4px 8px; font-size: 11px; background-color: #0284c7; color: white; border: none; text-decoration: none; border-radius: 4px; display: inline-block;">📋 Kardex</a>
                <button class="btn btn-edit" onclick="abrirEditar(${Number(m.id)})">Editar</button>
                <button class="btn btn-danger" onclick="eliminarMateriaPrima(${Number(m.id)})">Eliminar</button>
            </td>
        `;
        tablaBody.appendChild(fila);
    });
}

// 4. GUARDAR (CREAR O EDITAR)
materiaPrimaForm.addEventListener("submit", async function(e) {
    e.preventDefault();
    formError.textContent = "";

    const payload = {
        id: document.getElementById("materiaId").value,
        codigo: document.getElementById("codigo").value.trim().toUpperCase(),
        nombre: document.getElementById("nombre").value.trim(),
        tipo: document.getElementById("tipo").value,
        unidad: document.getElementById("unidad").value,
        stock: Number(document.getElementById("stock").value),
        stockMinimo: Number(document.getElementById("stockMinimo").value),
        precio: Number(document.getElementById("precio").value),
        proveedorId: document.getElementById("proveedor").value,
        estado: document.getElementById("estado").value
    };

    try {
        const res = await fetchConCsrf(API_URL, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload)
        });

        const data = await res.json();
        if (res.ok) {
            cerrarModal();
            cargarMateriasPrimas();
        } else {
            formError.textContent = data.error || "Ocurrió un error al guardar.";
        }
    } catch (err) {
        formError.textContent = "Error de conexión con el servidor.";
    }
});

// 5. ELIMINAR
async function eliminarMateriaPrima(id) {
    const registro = listaMaterias.find(item => Number(item.id) === Number(id));
    const nombre = registro ? registro.nombre : "este registro";
    if (!confirm(`¿Está seguro de eliminar "${nombre}"?`)) return;

    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar&id=${id}`, { method: "POST" });
        if (res.ok) {
            cargarMateriasPrimas();
        } else {
            const data = await res.json();
            alert(data.error || "Error al eliminar el registro.");
        }
    } catch (err) {
        alert("Error de conexión al eliminar.");
    }
}

// 6. MODALES Y EVENTOS
function abrirModal() { modalOverlay.classList.add("active"); }
function cerrarModal() {
    modalOverlay.classList.remove("active");
    materiaPrimaForm.reset();
    document.getElementById("materiaId").value = "";
    formError.textContent = "";
}

btnNuevo.addEventListener("click", () => {
    modalTitulo.textContent = "Nueva Materia Prima";
    document.getElementById("materiaId").value = "";
    formError.textContent = "";
    materiaPrimaForm.reset();
    abrirModal();
});

btnCancelar.addEventListener("click", cerrarModal);

function abrirEditar(id) {
    const m = listaMaterias.find(item => Number(item.id) === Number(id));
    if (!m) return;

    modalTitulo.textContent = "Editar Materia Prima";
    document.getElementById("materiaId").value = m.id;
    document.getElementById("codigo").value = m.codigo;
    document.getElementById("nombre").value = m.nombre;
    document.getElementById("tipo").value = m.tipo;
    document.getElementById("unidad").value = m.unidad;
    document.getElementById("stock").value = m.stock;
    document.getElementById("stockMinimo").value = m.stockMinimo;
    document.getElementById("precio").value = m.precio;
    document.getElementById("proveedor").value = m.proveedorId || "";
    document.getElementById("estado").value = m.estado;
    formError.textContent = "";
    abrirModal();
}

if (buscarMateria) {
    buscarMateria.addEventListener("input", renderizarTabla);
}
modalOverlay.addEventListener("click", e => { if (e.target === modalOverlay) cerrarModal(); });

// Inicializar
cargarProveedores();
cargarMateriasPrimas();
