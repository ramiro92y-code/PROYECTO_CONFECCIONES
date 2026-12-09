// js/proveedores.js

const API_URL = "../controllers/ProveedorController.php";

const tablaBody = document.getElementById("tablaBody");
const mensajeVacio = document.getElementById("mensajeVacio");
const modalOverlay = document.getElementById("modalOverlay");
const modalTitulo = document.getElementById("modalTitulo");
const proveedorForm = document.getElementById("proveedorForm");
const formError = document.getElementById("formError");
const buscarProveedor = document.getElementById("buscarProveedor");
const btnNuevo = document.getElementById("btnNuevo");
const btnCancelar = document.getElementById("btnCancelar");
const btnCerrarSesion = document.getElementById("btnCerrarSesion");

let listaProveedores = [];

const usuarioActivo = document.getElementById("usuarioActivo");
if (usuarioActivo) {
    usuarioActivo.textContent = "Usuario: " + obtenerUsuarioActivo();
}
if (btnCerrarSesion) {
    btnCerrarSesion.addEventListener("click", cerrarSesion);
}

async function cargarProveedores() {
    try {
        const res = await fetch(`${API_URL}?action=listar`);
        const data = await res.json();
        if (Array.isArray(data)) {
            listaProveedores = data;
        } else {
            console.error(data);
            listaProveedores = [];
        }
        renderizarTabla();
    } catch (err) {
        console.error("Error al cargar proveedores:", err);
        listaProveedores = [];
        renderizarTabla();
    }
}

function renderizarTabla() {
    const texto = buscarProveedor ? buscarProveedor.value.trim().toLowerCase() : "";
    tablaBody.innerHTML = "";

    const filtrados = listaProveedores.filter(p => 
        String(p.razon_social || "").toLowerCase().includes(texto) ||
        String(p.nit_ci || "").toLowerCase().includes(texto) ||
        String(p.telefono || "").toLowerCase().includes(texto) ||
        String(p.email || "").toLowerCase().includes(texto)
    );

    if (filtrados.length === 0) {
        mensajeVacio.style.display = "block";
        return;
    }
    mensajeVacio.style.display = "none";

    filtrados.forEach(p => {
        const fila = document.createElement("tr");
        fila.innerHTML = `
            <td>${Number(p.id)}</td>
            <td><strong>${escapeHtml(p.razon_social)}</strong></td>
            <td>${escapeHtml(p.nit_ci)}</td>
            <td>${escapeHtml(p.telefono || '-')}</td>
            <td>${escapeHtml(p.email || '-')}</td>
            <td>${escapeHtml(p.direccion || '-')}</td>
            <td><span class="badge ${p.estado === 'Activo' ? 'badge-activo' : 'badge-inactivo'}">${escapeHtml(p.estado)}</span></td>
            <td class="actions-cell">
                <button class="btn btn-edit" onclick="abrirEditar(${Number(p.id)})">Editar</button>
                <button class="btn btn-danger" onclick="eliminarProveedor(${Number(p.id)})">Eliminar</button>
            </td>
        `;
        tablaBody.appendChild(fila);
    });
}

proveedorForm.addEventListener("submit", async function(e) {
    e.preventDefault();
    formError.textContent = "";

    const payload = {
        id: document.getElementById("proveedorId").value,
        razon_social: document.getElementById("razon_social").value.trim(),
        nit_ci: document.getElementById("nit_ci").value.trim(),
        telefono: document.getElementById("telefono").value.trim(),
        email: document.getElementById("email").value.trim(),
        direccion: document.getElementById("direccion").value.trim(),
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
            cargarProveedores();
        } else {
            formError.textContent = data.error || "Ocurrió un error al guardar.";
        }
    } catch (err) {
        formError.textContent = "Error de conexión con el servidor.";
    }
});

async function eliminarProveedor(id) {
    const registro = listaProveedores.find(item => Number(item.id) === Number(id));
    const nombre = registro ? registro.razon_social : "este proveedor";
    if (!confirm(`¿Está seguro de eliminar al proveedor "${nombre}"?`)) return;

    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar&id=${id}`, { method: "POST" });
        if (res.ok) {
            cargarProveedores();
        } else {
            const data = await res.json();
            alert(data.error || "No se pudo eliminar el proveedor.");
        }
    } catch (err) {
        alert("Error de conexión al eliminar.");
    }
}

function abrirModal() { modalOverlay.classList.add("active"); }
function cerrarModal() {
    modalOverlay.classList.remove("active");
    proveedorForm.reset();
    document.getElementById("proveedorId").value = "";
    formError.textContent = "";
}

btnNuevo.addEventListener("click", () => {
    modalTitulo.textContent = "Nuevo Proveedor";
    document.getElementById("proveedorId").value = "";
    formError.textContent = "";
    proveedorForm.reset();
    abrirModal();
});

btnCancelar.addEventListener("click", cerrarModal);

function abrirEditar(id) {
    const p = listaProveedores.find(item => Number(item.id) === Number(id));
    if (!p) return;

    modalTitulo.textContent = "Editar Proveedor";
    document.getElementById("proveedorId").value = p.id;
    document.getElementById("razon_social").value = p.razon_social;
    document.getElementById("nit_ci").value = p.nit_ci;
    document.getElementById("telefono").value = p.telefono || "";
    document.getElementById("email").value = p.email || "";
    document.getElementById("direccion").value = p.direccion || "";
    document.getElementById("estado").value = p.estado;
    formError.textContent = "";
    abrirModal();
}

if (buscarProveedor) {
    buscarProveedor.addEventListener("input", renderizarTabla);
}
modalOverlay.addEventListener("click", e => { if (e.target === modalOverlay) cerrarModal(); });

cargarProveedores();

